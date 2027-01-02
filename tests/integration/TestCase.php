<?php
/**
 * Shared base for integration tests.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Tests\Integration;

use Arkid\CatalogueLink\Settings\ApiKey;
use Arkid\CatalogueLink\Settings\Options;
use WP_UnitTestCase;

abstract class TestCase extends WP_UnitTestCase {

	/**
	 * Outbound HTTP requests observed during the test.
	 *
	 * @var array<int, string>
	 */
	protected array $http_calls = array();

	/**
	 * Canned responses keyed by a substring of the URL.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	protected array $http_responses = array();

	public function set_up(): void {
		parent::set_up();

		$this->http_calls     = array();
		$this->http_responses = array();

		// Nothing in this suite may reach the network. An un-stubbed request
		// fails the test rather than silently depending on catalogue.arkid.app
		// being up — which would also break under QIT's network isolation.
		add_filter( 'pre_http_request', array( $this, 'intercept_http' ), 10, 3 );
	}

	public function tear_down(): void {
		remove_filter( 'pre_http_request', array( $this, 'intercept_http' ), 10 );
		parent::tear_down();
	}

	/**
	 * Show viewers as a store does that turned "Require visitor consent" off.
	 *
	 * The gate is on until a merchant turns it off, and this suite has no WP
	 * Consent API to give consent with, so a test of what the storefront shows
	 * would see nothing. This leaves the setting off wherever a test has not saved
	 * it: a test that saves it, `yes` or `no`, still gets what it saved, and a test
	 * that saves other settings keeps the gate off. WP_UnitTestCase takes the
	 * filters away again after each test.
	 */
	protected function load_viewers_without_consent(): void {
		$off = static fn( $value ): array => ( is_array( $value ) ? $value : array() ) + array( 'require_consent' => 'no' );

		add_filter( 'option_' . Options::OPTION_KEY, $off );
		add_filter( 'default_option_' . Options::OPTION_KEY, $off );
	}

	/**
	 * Set the API key the way the Connectors screen does, without what the plugin
	 * does when that happens (it queues a full re-sync): a test that is not about
	 * the key does not want that job in its way.
	 */
	protected function set_api_key( string $key ): void {
		global $wp_filter;

		$names = array( 'add_option_' . ApiKey::SETTING, 'update_option_' . ApiKey::SETTING );
		$saved = array();
		foreach ( $names as $name ) {
			if ( isset( $wp_filter[ $name ] ) ) {
				$saved[ $name ] = clone $wp_filter[ $name ];
			}
			remove_all_actions( $name );
		}

		update_option( ApiKey::SETTING, $key );

		foreach ( $saved as $name => $hook ) {
			$wp_filter[ $name ] = $hook;
		}
	}

	/**
	 * @param mixed                $preempt
	 * @param array<string, mixed> $args
	 *
	 * @return array<string, mixed>|\WP_Error
	 */
	public function intercept_http( $preempt, $args, string $url ) {
		$this->http_calls[] = $url;

		foreach ( $this->http_responses as $needle => $response ) {
			if ( str_contains( $url, $needle ) ) {
				return $response;
			}
		}

		return new \WP_Error(
			'arkid_test_unstubbed_http',
			sprintf( 'Un-stubbed outbound request to %s. Stub it with stub_http().', $url )
		);
	}

	/**
	 * @param array<string, mixed>|list<array<string, mixed>> $body
	 */
	protected function stub_http( string $url_contains, array $body, int $status = 200 ): void {
		$this->http_responses[ $url_contains ] = array(
			'headers'  => array(),
			'body'     => (string) wp_json_encode( $body ),
			'response' => array(
				'code'    => $status,
				'message' => '',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	protected function stub_http_status( string $url_contains, int $status ): void {
		$this->http_responses[ $url_contains ] = array(
			'headers'  => array(),
			'body'     => '',
			'response' => array(
				'code'    => $status,
				'message' => '',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	/**
	 * For a test that needs what `npm run build` makes: skips where the plugin was
	 * not built, and fails where the run says it must have been.
	 *
	 * A checkout that has not built is a reason to skip. CI builds, and sets
	 * ARKID_REQUIRE_BUILD to say so: a build step that stops working would
	 * otherwise turn these tests into skips that nobody reads, and what they
	 * check would go unchecked while the run stays green.
	 *
	 * @param string ...$files Paths from the plugin directory, such as `build/index.asset.php`.
	 */
	protected function require_build( string ...$files ): void {
		foreach ( $files as $file ) {
			if ( file_exists( ARKID_CATALOGUE_LINK_PATH . $file ) ) {
				continue;
			}

			$message = sprintf( '%s is missing: run `npm run build`.', $file );
			if ( '1' === getenv( 'ARKID_REQUIRE_BUILD' ) ) {
				$this->fail( $message );
			}
			$this->markTestSkipped( $message );
		}
	}

	/**
	 * Run the pending jobs of a hook the way Action Scheduler does, oldest first.
	 *
	 * @return int How many there were.
	 */
	protected function run_pending_actions( string $hook ): int {
		$ids = as_get_scheduled_actions(
			array(
				'hook'     => $hook,
				'status'   => \ActionScheduler_Store::STATUS_PENDING,
				'per_page' => -1,
				'orderby'  => 'date',
				'order'    => 'ASC',
			),
			'ids'
		);
		foreach ( $ids as $id ) {
			\ActionScheduler::runner()->process_action( $id );
		}

		return count( $ids );
	}

	/**
	 * The key has no row: it was deleted, not stored empty.
	 *
	 * Not `array() === get_post_meta( $id, $key )`: the plugin registers its keys
	 * with a default of '', which get_post_meta() returns for a key without a row,
	 * so an absent key and an empty one read the same.
	 */
	protected function assert_meta_not_stored( int $product_id, string $key ): void {
		$this->assertFalse(
			metadata_exists( 'post', $product_id, $key ),
			sprintf( '%s must be deleted, not stored empty.', $key )
		);
	}

	/**
	 * Capture output from the many render methods that echo rather than return.
	 *
	 * phpunit.xml sets beStrictAboutOutputDuringTests, so any test that calls one
	 * of those without capturing is marked risky and fails the suite.
	 */
	protected function render( callable $fn ): string {
		ob_start();
		$fn();
		return (string) ob_get_clean();
	}

	/**
	 * A published product with the four ARkid meta keys populated.
	 *
	 * @return int Product ID.
	 */
	protected function make_product_with_embed(
		string $embed_id = 'abc-123',
		string $position = '',
		string $embed_url = 'https://catalogue.arkid.app/e/abc-123'
	): int {
		$product_id = (int) self::factory()->post->create(
			array(
				'post_type'   => 'product',
				'post_status' => 'publish',
				'post_title'  => 'Test Chair',
			)
		);

		update_post_meta( $product_id, '_arkid_embed_id', $embed_id );
		update_post_meta( $product_id, '_arkid_embed_url', $embed_url );
		update_post_meta( $product_id, '_arkid_embed_image', 'https://catalogue.arkid.app/img/abc-123.jpg' );
		if ( '' !== $position ) {
			update_post_meta( $product_id, '_arkid_embed_position', $position );
		}

		return $product_id;
	}

	/**
	 * A well-formed embed payload as the ARkid API would return it.
	 *
	 * @return array<string, mixed>
	 */
	protected function embed_payload( string $embed_id = 'abc-123', string $url = 'https://catalogue.arkid.app/e/abc-123' ): array {
		return array(
			'embed_id'     => $embed_id,
			'row_number'   => 7,
			'product_name' => 'Test Chair',
			'brand_name'   => 'ARkid',
			'image'        => 'https://catalogue.arkid.app/img/' . $embed_id . '.jpg',
			'embed_url'    => $url,
			'created'      => '2026-01-01',
			'type'         => 'model',
		);
	}
}
