<?php
/**
 * Shared base of the tests that WRITE to the live ARkid API.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Tests\Integration\Api;

use Arkid\CatalogueLink\Api\Client;
use Arkid\CatalogueLink\Api\EmbedDto;
use Arkid\CatalogueLink\Settings\ApiKey;
use Arkid\CatalogueLink\Settings\Options;
use WP_UnitTestCase;

/**
 * A write to ARkid's API changes the account the key belongs to, so these tests
 * send one only with ARkid's public fixture test key. The backend answers every
 * request that carries it from fixtures and stores nothing, which has two
 * consequences the tests rely on: nothing they do outlives the request, and
 * nothing they write can be read back. The key is not committed: the test knows
 * its SHA-256, so a different key, a real one above all, skips the test instead
 * of writing with it.
 *
 *     ARKID_API_KEY=… composer test:contract
 *
 * @group live-api
 */
abstract class LiveApiTestCase extends WP_UnitTestCase {

	/** SHA-256 of the public fixture test key (`EcomEmbed::TEST_API_KEY` in ARkid's backend). */
	private const TEST_KEY_SHA256 = '7c17b6a26f4639618d80b900d819f47fa484a7930761efe1c685fb751d29f866';

	protected string $api_key = '';

	/**
	 * Every exchange with ARkid during the test: method, path, the JSON that was
	 * sent, the status and the JSON that came back.
	 *
	 * @var array<int, array{method: string, path: string, query: string, sent: mixed, status: int, body: mixed}>
	 */
	protected array $exchanges = array();

	public function set_up(): void {
		parent::set_up();

		$key = is_string( getenv( 'ARKID_API_KEY' ) ) ? trim( (string) getenv( 'ARKID_API_KEY' ) ) : '';

		if ( '' === $key || str_starts_with( $key, 'encrypted:' ) ) {
			$this->markTestSkipped( 'Set ARKID_API_KEY to ARkid\'s public fixture test key to run the live write checks.' );
		}
		if ( ! hash_equals( self::TEST_KEY_SHA256, hash( 'sha256', $key ) ) ) {
			$this->markTestSkipped( 'ARKID_API_KEY is not ARkid\'s public fixture test key. A write with any other key would change a real account, so the live write checks do not run with it.' );
		}

		$this->api_key   = $key;
		$this->exchanges = array();
		add_action( 'http_api_debug', array( $this, 'record_exchange' ), 10, 5 );
	}

	public function tear_down(): void {
		remove_action( 'http_api_debug', array( $this, 'record_exchange' ) );
		delete_option( Options::OPTION_KEY );
		delete_option( ApiKey::SETTING );
		parent::tear_down();
	}

	/**
	 * @param mixed                $response The response, or the WP_Error.
	 * @param mixed                $context  `response`.
	 * @param mixed                $class    The transport.
	 * @param array<string, mixed> $args     The request arguments.
	 * @param mixed                $url      The URL.
	 */
	public function record_exchange( $response, $context, $class, $args, $url ): void {
		if ( ! is_string( $url ) || ! str_contains( $url, 'catalogue.arkid.app/api/' ) || is_wp_error( $response ) ) {
			return;
		}

		$sent = is_string( $args['body'] ?? null ) ? json_decode( $args['body'], true ) : null;

		$this->exchanges[] = array(
			'method' => strtoupper( is_string( $args['method'] ?? null ) ? $args['method'] : 'GET' ),
			'path'   => (string) wp_parse_url( $url, PHP_URL_PATH ),
			'query'  => (string) wp_parse_url( $url, PHP_URL_QUERY ),
			'sent'   => $sent,
			'status' => (int) wp_remote_retrieve_response_code( $response ),
			'body'   => json_decode( wp_remote_retrieve_body( $response ), true ),
		);
	}

	/**
	 * What the plugin has sent so far with the given method, newest last.
	 *
	 * @return array<int, array{method: string, path: string, query: string, sent: mixed, status: int, body: mixed}>
	 */
	protected function sent( string $method ): array {
		return array_values( array_filter( $this->exchanges, static fn( array $x ): bool => $x['method'] === $method ) );
	}

	/**
	 * The plugin's own client, with the test key.
	 */
	protected function client(): Client {
		return new Client( $this->api_key );
	}

	/**
	 * A request without the plugin's own checks, to see what ARkid itself says.
	 *
	 * @param array<string, mixed>|string|null $body The JSON body, or a string to send as it is.
	 *
	 * @return array{0: int, 1: array<string, mixed>} The status and the decoded answer.
	 */
	protected function raw( string $method, string $path, array|string|null $body = null, string $type = 'application/json' ): array {
		$args = array(
			'method'      => $method,
			'timeout'     => 20,
			'redirection' => 0,
			'headers'     => array(
				'Accept'        => 'application/json',
				'Authorization' => 'Basic ' . base64_encode( 'woocommerce:' . $this->api_key ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
			),
		);
		if ( null !== $body ) {
			$args['headers']['Content-Type'] = $type;
			$args['body']                    = is_string( $body ) ? $body : (string) wp_json_encode( array() === $body ? new \stdClass() : $body );
		}

		$response = wp_remote_request( 'https://catalogue.arkid.app/api/ecom/' . $path . '?source=woocommerce', $args );
		$this->assertNotWPError( $response );

		$decoded = json_decode( wp_remote_retrieve_body( $response ), true );

		return array( (int) wp_remote_retrieve_response_code( $response ), is_array( $decoded ) ? $decoded : array() );
	}

	/**
	 * The fixture viewer with the most colours that has no page address and may
	 * be changed: the one the write checks change.
	 */
	protected function plain_viewer(): EmbedDto {
		$best = null;
		foreach ( $this->client()->list_embeds() as $embed ) {
			if ( $embed->can_edit && '' === $embed->embedder_url && ( null === $best || count( $embed->all_colors ) > count( $best->all_colors ) ) ) {
				$best = $embed;
			}
		}
		if ( null === $best || count( $best->all_colors ) < 3 ) {
			$this->markTestSkipped( 'The fixture account has no viewer with three colours and no page address any more.' );
		}

		return $best;
	}

	/**
	 * A fixture viewer that already has a page address.
	 */
	protected function addressed_viewer(): EmbedDto {
		foreach ( $this->client()->list_embeds() as $embed ) {
			if ( $embed->can_edit && '' !== $embed->embedder_url ) {
				return $embed;
			}
		}
		$this->markTestSkipped( 'The fixture account has no viewer with a page address any more.' );
	}
}
