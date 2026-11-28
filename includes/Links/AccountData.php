<?php
/**
 * What the screens of wp-admin need to know about the ARkid account: its viewers,
 * the products of the catalogue and its traffic.
 *
 * Read from ARkid when first asked, once per request: the viewer names of a page
 * of products, the counts of its views and the suggestions all share one list, as
 * every list screen asks. Nothing is kept between requests, so what the screen
 * shows is what ARkid says now; and when ARkid cannot answer, the screen still
 * renders, with `error()` to say why. A storefront request never makes one.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Links;

use Arkid\CatalogueLink\Api\ApiException;
use Arkid\CatalogueLink\Api\AuthException;
use Arkid\CatalogueLink\Api\CatalogProductDto;
use Arkid\CatalogueLink\Api\ClientFactory;
use Arkid\CatalogueLink\Api\EmbedDto;
use Arkid\CatalogueLink\Api\StatsDto;
use Arkid\CatalogueLink\Matching\Candidate;
use Arkid\CatalogueLink\Matching\Suggester;
use Arkid\CatalogueLink\Matching\Suggestion;

defined( 'ABSPATH' ) || exit;

class AccountData {

	/** What can fail separately: `failure()` says which. */
	public const SOURCE_EMBEDS  = 'embeds';
	public const SOURCE_CATALOG = 'catalog';
	public const SOURCE_STATS   = 'stats';

	private bool $embeds_read = false;

	/**
	 * @var array<int, EmbedDto>|null
	 */
	private ?array $embeds = null;

	private bool $catalog_read = false;

	/**
	 * @var array<int, CatalogProductDto>|null
	 */
	private ?array $catalog = null;

	private ?string $error = null;

	private bool $key_rejected = false;

	/**
	 * What went wrong with each source, for the screens that say so per source.
	 *
	 * @var array<string, \Throwable>
	 */
	private array $failures = array();

	/**
	 * The traffic of each period that was asked for, by days; a period ARkid could
	 * not answer for, or that was not asked for after another failed, is kept as
	 * null, so that it is not asked for twice.
	 *
	 * @var array<int, StatsDto|null>
	 */
	private array $stats = array();

	private ?Suggester $suggester = null;

	/**
	 * What was suggested for each product that was asked about, by product id; a
	 * product with no suggestion is kept as null.
	 *
	 * @var array<int, Suggestion|null>
	 */
	private array $suggestions = array();

	/**
	 * @var array<string, EmbedDto>|null
	 */
	private ?array $by_id = null;

	public function __construct( private readonly ClientFactory $api ) {}

	/**
	 * Whether there is an API key to ask with.
	 */
	public function is_configured(): bool {
		return null !== $this->api->create();
	}

	/**
	 * The viewers of the account, or null when ARkid could not be asked (see `error()`).
	 *
	 * @return array<int, EmbedDto>|null
	 */
	public function embeds(): ?array {
		if ( ! $this->embeds_read ) {
			$this->embeds_read = true;
			$client            = $this->api->create();
			if ( null !== $client ) {
				try {
					$this->embeds = $client->list_embeds();
				} catch ( \Throwable $e ) {
					// Whatever goes wrong while asking must not take the Products list down.
					$this->fail( self::SOURCE_EMBEDS, $e );
				}
			}
		}

		return $this->embeds;
	}

	/**
	 * Whether the viewers of the account are known: ARkid was asked, and answered.
	 */
	public function has_embeds(): bool {
		return null !== $this->embeds();
	}

	/**
	 * The products of ARkid's catalogue, or null when ARkid could not be asked, or
	 * when the viewers could not be, which makes a second try pointless.
	 *
	 * @return array<int, CatalogProductDto>|null
	 */
	public function catalog(): ?array {
		if ( ! $this->catalog_read ) {
			$this->catalog_read = true;
			if ( null === $this->embeds() ) {
				return null;
			}
			$client = $this->api->create();
			if ( null !== $client ) {
				try {
					$this->catalog = $client->list_products();
				} catch ( \Throwable $e ) {
					$this->fail( self::SOURCE_CATALOG, $e );
				}
			}
		}

		return $this->catalog;
	}

	/**
	 * Whether both lists were read: what a count of matches needs.
	 */
	public function is_complete(): bool {
		return $this->has_embeds() && null !== $this->catalog();
	}

	/**
	 * The traffic of the account over the last `$days` days (7, 30 or 90), or null
	 * when ARkid could not say, or when the viewers could not be read, which makes
	 * another try pointless. Asked for once per period and request.
	 *
	 * Once ARkid has failed to give the traffic of one period, it is not asked for
	 * another in the same request: a period is no reason for it to fail, and the
	 * screen would only wait for the same failure again.
	 */
	public function stats( int $days ): ?StatsDto {
		$days = StatsDto::normalize_period( $days );
		if ( array_key_exists( $days, $this->stats ) ) {
			return $this->stats[ $days ];
		}

		$this->stats[ $days ] = null;
		if ( null === $this->embeds() || isset( $this->failures[ self::SOURCE_STATS ] ) ) {
			return null;
		}
		$client = $this->api->create();
		if ( null !== $client ) {
			try {
				$this->stats[ $days ] = $client->stats( $days );
			} catch ( \Throwable $e ) {
				// The traffic is a nicety: what the screen has without it still shows.
				$this->fail( self::SOURCE_STATS, $e );
			}
		}

		return $this->stats[ $days ];
	}

	/**
	 * What went wrong, for a notice; null when nothing did, or when there is no key.
	 */
	public function error(): ?string {
		return $this->error;
	}

	/**
	 * What went wrong asking for one of the sources, or null when nothing did. The
	 * screens that show each source on its own say which one failed.
	 *
	 * @param string $source One of the `SOURCE_*`.
	 */
	public function failure( string $source ): ?\Throwable {
		return $this->failures[ $source ] ?? null;
	}

	/**
	 * Whether ARkid said that the API key is not valid, which no other failure
	 * says and which only the merchant can fix.
	 */
	public function key_rejected(): bool {
		return $this->key_rejected;
	}

	/**
	 * The ids of the viewers the account lists, or null when that is not known:
	 * what tells a link to a deleted viewer from one that is fine.
	 *
	 * @return array<int, string>|null
	 */
	public function embed_ids(): ?array {
		$embeds = $this->embeds();

		return null === $embeds ? null : array_map( static fn( EmbedDto $embed ): string => $embed->embed_id, $embeds );
	}

	/**
	 * The viewer of the account with an id, compared without regard to case, or
	 * null when there is none or the account is not known.
	 */
	public function embed( string $embed_id ): ?EmbedDto {
		if ( null === $this->by_id ) {
			$this->by_id = array();
			foreach ( $this->embeds() ?? array() as $embed ) {
				$this->by_id[ ProductLinks::key( $embed->embed_id ) ] = $embed;
			}
		}

		return $this->by_id[ ProductLinks::key( $embed_id ) ] ?? null;
	}

	/**
	 * Suggests viewers and catalogue products for names; null when not even the
	 * viewers are known. When only the catalogue could not be read, it suggests
	 * from the viewers alone.
	 */
	public function suggester(): ?Suggester {
		if ( null === $this->suggester ) {
			$embeds = $this->embeds();
			if ( null === $embeds ) {
				return null;
			}
			$this->suggester = new Suggester(
				array_map( Candidate::of_embed( ... ), $embeds ),
				array_map( Candidate::of_product( ... ), $this->catalog() ?? array() )
			);
		}

		return $this->suggester;
	}

	/**
	 * The viewer and the catalogue product that match a shop product's name, or
	 * null when none does or when the account is not known. Worked out once per
	 * product: the column and the row actions of the list both ask.
	 */
	public function suggestion( int $product_id ): ?Suggestion {
		if ( ! array_key_exists( $product_id, $this->suggestions ) ) {
			$suggester = $this->suggester();

			$this->suggestions[ $product_id ] = null === $suggester
				? null
				: $suggester->suggest(
					ProductScan::title( get_post_field( 'post_title', $product_id ) ),
					ProductScan::brand_of( $product_id )
				);
		}

		return $this->suggestions[ $product_id ];
	}

	private function fail( string $source, \Throwable $failure ): void {
		$this->failures[ $source ] = $failure;
		$this->error               = self::explain( $failure );
		$this->key_rejected        = $this->key_rejected || $failure instanceof AuthException;
	}

	/**
	 * A failure in words for the merchant.
	 */
	private static function explain( \Throwable $failure ): string {
		if ( $failure instanceof AuthException ) {
			return __( 'The API key was rejected. Update it in the integration settings.', 'arkid-catalogue-link' );
		}
		if ( $failure instanceof ApiException ) {
			return sprintf(
				/* translators: %s: error message */
				__( 'Could not reach the ARkid API: %s', 'arkid-catalogue-link' ),
				$failure->getMessage()
			);
		}

		return __( 'ARkid could not be asked for its viewers.', 'arkid-catalogue-link' );
	}
}
