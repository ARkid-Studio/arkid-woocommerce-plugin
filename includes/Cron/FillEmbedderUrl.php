<?php
/**
 * Tells ARkid which product page shows a viewer, when the merchant has asked it to.
 *
 * ARkid keeps a page address for each viewer (`embedder_url`): the QR code of the
 * viewer opens it, and it says where the viewer is used. A viewer made in the ARkid
 * app has none until someone types it. With the setting "Product page address" on
 * (it is off), the page of a product that shows a viewer that has no address yet
 * is sent to ARkid. ARkid keeps the first address it gets, so a viewer that is
 * shown on several products keeps the first page, and a viewer that already has an
 * address is never written to.
 *
 * It is the one place the plugin sends the address of the site, which is why it is
 * opt-in and the "External services" text says so, and why it does nothing on a
 * site that is not a production site: a copy for staging or development that uses
 * the live API key would otherwise write an address that is gone tomorrow into the
 * live account. For the same reason it sends no address on `localhost` or with a
 * port (see `is_sendable()`): a shop that is online answers on its own name, and
 * the first address ARkid gets is the one it keeps.
 *
 * It runs in the background (Action Scheduler, as the refresh of a product does),
 * so saving a product never waits for it, and a failure is logged and stops there:
 * the link it follows has been saved already.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Cron;

use Arkid\CatalogueLink\Api\ApiException;
use Arkid\CatalogueLink\Api\ClientFactory;
use Arkid\CatalogueLink\Api\EmbedDto;
use Arkid\CatalogueLink\Api\EmbedInput;
use Arkid\CatalogueLink\Links\EmbedLookup;
use Arkid\CatalogueLink\PostMeta;
use Arkid\CatalogueLink\Settings\Options;

defined( 'ABSPATH' ) || exit;

class FillEmbedderUrl {

	/** Per-product worker. */
	public const HOOK = 'arkid_catalogue_link_fill_embedder_url';

	/** What WooCommerce's log files are named after. */
	public const LOG_SOURCE = 'arkid-catalogue-link';

	/** The longest address ARkid takes. */
	private const URL_MAX = 510;

	private readonly EmbedLookup $lookup;

	public function __construct(
		private readonly ClientFactory $api,
		private readonly Options $options
	) {
		$this->lookup = new EmbedLookup( $api );
	}

	public function register(): void {
		add_action( self::HOOK, array( $this, 'fill' ), 10, 1 );
	}

	/**
	 * Whether this site may tell ARkid its addresses: it is a production site.
	 *
	 * WordPress takes a site for a production site unless `WP_ENVIRONMENT_TYPE`
	 * says otherwise, so a staging copy that was not told is not told apart.
	 */
	public static function is_production_site(): bool {
		/**
		 * Filters the environment types of a site that may send ARkid its product page
		 * addresses (see `wp_get_environment_type()`). Only `production` by default:
		 * the address that ARkid keeps is the first one it gets.
		 *
		 * @param array<int, string> $types The environment types.
		 */
		return in_array( wp_get_environment_type(), self::names( apply_filters( 'arkid_catalogue_link_embedder_url_environments', array( 'production' ) ) ), true );
	}

	/**
	 * What a filter answered, as a list of names: nothing at all for an answer that
	 * is not a list, which allows no environment rather than every one.
	 *
	 * @return array<int, string>
	 */
	private static function names( mixed $answer ): array {
		return is_array( $answer ) ? array_values( array_filter( $answer, 'is_string' ) ) : array();
	}

	/**
	 * Queue the page of a product to be sent, if there is something to send: the
	 * setting is on, this is a production site, and the viewer has no address yet
	 * and may be changed. What is known about the viewer here may be old, so the
	 * worker asks again.
	 *
	 * @param int      $product_id The product that shows the viewer.
	 * @param EmbedDto $embed      The viewer, as ARkid just said.
	 */
	public static function queue_for( int $product_id, EmbedDto $embed ): void {
		if ( ! ( new Options() )->fill_embedder_url() || ! self::is_production_site() ) {
			return;
		}
		if ( ! $embed->can_edit || '' !== trim( $embed->embedder_url ) ) {
			return;
		}
		if ( ! function_exists( 'as_enqueue_async_action' ) || ! function_exists( 'as_has_scheduled_action' ) ) {
			return;
		}

		$args = array( 'product_id' => $product_id );
		if ( as_has_scheduled_action( self::HOOK, $args, RefreshEmbeds::GROUP ) ) {
			return;
		}

		as_enqueue_async_action( self::HOOK, $args, RefreshEmbeds::GROUP );
	}

	/**
	 * Worker: send the page of one product to the viewer it shows.
	 */
	public function fill( int $product_id ): void {
		if ( ! $this->options->fill_embedder_url() || ! self::is_production_site() ) {
			return;
		}

		$embed_id = PostMeta::embed_id( $product_id );
		$url      = self::page_of( $product_id );
		$client   = $this->api->create();
		if ( '' === $embed_id || '' === $url || null === $client ) {
			return;
		}

		$lookup = $this->lookup->find( $embed_id );
		if ( null === $lookup->embed ) {
			// A viewer ARkid does not have, and a key it does not accept, are told to
			// the merchant where they matter; only a failure to ask is new.
			if ( $lookup->is_unavailable() && ! $lookup->key_rejected ) {
				self::log( sprintf( 'Could not read viewer %1$s to send it the page of product %2$d.', $embed_id, $product_id ) );
			}
			return;
		}

		// Another product, or the merchant, may have given it an address meanwhile,
		// and a different viewer may have been chosen for this product.
		if ( ! $lookup->embed->can_edit || '' !== trim( $lookup->embed->embedder_url ) || ! $this->is_still_selected( $product_id, $embed_id ) ) {
			return;
		}

		try {
			$client->update_embed( $embed_id, new EmbedInput( embedder_url: $url ) );
		} catch ( ApiException $e ) {
			self::log( sprintf( 'Could not send the page of product %1$d to viewer %2$s: %3$s', $product_id, $embed_id, $e->getMessage() ) );
		}
	}

	/**
	 * The address of a product's page, or '' when it has none that may be sent: the
	 * product is not published or has a password, or `is_sendable()` refuses the
	 * address. The one place that decides, and the job asks it when it runs.
	 */
	public static function page_of( int $product_id ): string {
		$post = get_post( $product_id );
		if ( ! $post instanceof \WP_Post || PostMeta::POST_TYPE !== $post->post_type || 'publish' !== $post->post_status || '' !== $post->post_password ) {
			return '';
		}

		$url = get_permalink( $post );

		return self::is_sendable( $url ) ? $url : '';
	}

	/**
	 * Whether an address may go to ARkid, which keeps the first one it gets: an
	 * `http(s)` address of at most 510 characters that other people can open.
	 *
	 * Refused: `localhost`, a name ending in `.localhost`, a loopback address
	 * (`127.0.0.0/8`, `::1`), the address `0.0.0.0/8` or `::` that means this
	 * machine, any port (a development copy runs on one), a user name or password,
	 * and a host that a browser would read differently from this plugin: one with a
	 * character that is no part of a name, or one whose last part is a number that
	 * is not written as four decimal parts (`127.1`, `2130706433`, `0x7f.0.0.1`).
	 * `.test`, `.local` and private networks are not looked at.
	 */
	public static function is_sendable( string $url ): bool {
		if ( 1 !== preg_match( '~^https?://([^/?#\s]+)\S*$~iD', $url, $found ) || mb_strlen( $url ) > self::URL_MAX ) {
			return false;
		}

		// The part before the path is the host and nothing else: a port or a user name
		// makes it differ, and so does an address that two parsers read differently.
		$host = wp_parse_url( $url, PHP_URL_HOST );
		if ( ! is_string( $host ) || 0 !== strcasecmp( $host, $found[1] ) ) {
			return false;
		}

		$ascii = self::ascii_host( $host );

		return null !== $ascii && ! self::is_on_this_machine( $ascii );
	}

	/**
	 * The host as a browser reads it, in ASCII, or null when no browser would open
	 * it as written: a character that is no part of a name or an address, such as a
	 * percent sign or a backslash, which a browser decodes or reads as a slash.
	 *
	 * A name in another script goes through IDNA as a browser does it, which turns
	 * the full-width `ｌｏｃａｌｈｏｓｔ` and `localhost。` into `localhost` and
	 * `localhost.`. Without ext-intl it is judged as it is written.
	 */
	private static function ascii_host( string $host ): ?string {
		if ( 1 === preg_match( '~^\[[0-9a-f:.]+\]$~iD', $host ) ) {
			return false === filter_var( substr( $host, 1, -1 ), FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ? null : $host;
		}
		if ( 1 !== preg_match( '~^[a-z0-9._\x80-\xff-]+$~iD', $host ) ) {
			return null;
		}
		if ( 1 !== preg_match( '~[\x80-\xff]~', $host ) || ! function_exists( 'idn_to_ascii' ) ) {
			return $host;
		}

		$ascii = idn_to_ascii( $host, IDNA_NONTRANSITIONAL_TO_ASCII, INTL_IDNA_VARIANT_UTS46 );

		return false === $ascii ? null : $ascii;
	}

	/**
	 * Whether a host, as `ascii_host()` gives it (an IPv6 address in brackets), can
	 * only be reached from the machine it is named on, or is written in a way that
	 * this plugin does not judge.
	 */
	private static function is_on_this_machine( string $host ): bool {
		if ( 1 === preg_match( '~(?:^|\.)localhost\.?$~iD', $host ) ) {
			return true;
		}

		if ( 1 === preg_match( '~^\[(.+)\]$~D', $host, $found ) ) {
			$packed = inet_pton( $found[1] );
			if ( false === $packed || 16 !== strlen( $packed ) ) {
				return true;
			}
			// An IPv6 address is this machine when it is :: or ::1, or when it holds an
			// IPv4 address that is (::ffff:127.0.0.1).
			if ( str_starts_with( $packed, str_repeat( "\0", 10 ) . "\xff\xff" ) ) {
				return self::is_ipv4_of_this_machine( substr( $packed, 12 ) );
			}

			return str_repeat( "\0", 15 ) === substr( $packed, 0, 15 ) && ord( $packed[15] ) <= 1;
		}

		// A browser reads a host that ends in a number as an IPv4 address, whatever
		// the spelling. Only four decimal parts are told apart here, so every other
		// spelling is refused: 127.1 and 2130706433 are this machine, and a name never
		// ends in a number.
		if ( 1 === preg_match( '~(?:^|\.)(?:\d+|0x[0-9a-f]*)\.?$~iD', $host ) ) {
			$packed = false === filter_var( $host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ? false : inet_pton( $host );

			return false === $packed || self::is_ipv4_of_this_machine( $packed );
		}

		return false;
	}

	/**
	 * Whether an IPv4 address, as four bytes, is a loopback address (`127.0.0.0/8`)
	 * or in `0.0.0.0/8`, which a machine takes for itself.
	 */
	private static function is_ipv4_of_this_machine( string $packed ): bool {
		return in_array( ord( $packed[0] ), array( 0, 127 ), true );
	}

	/**
	 * Whether `$embed_id` is still the product's viewer. Asking ARkid takes a
	 * moment, and the merchant may have chosen another viewer in it: the page of
	 * this product must not go to the old one.
	 */
	private function is_still_selected( int $product_id, string $embed_id ): bool {
		wp_cache_delete( $product_id, 'post_meta' );

		return PostMeta::embed_id( $product_id ) === $embed_id;
	}

	/**
	 * Say what went wrong in WooCommerce's log (WooCommerce → Status → Logs). A
	 * failure here is for the merchant or the support to find, never to stop a save.
	 */
	private static function log( string $message ): void {
		if ( function_exists( 'wc_get_logger' ) ) {
			wc_get_logger()->warning( $message, array( 'source' => self::LOG_SOURCE ) );
		}
	}
}
