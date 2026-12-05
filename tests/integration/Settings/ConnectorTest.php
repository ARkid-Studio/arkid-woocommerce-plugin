<?php
/**
 * ARkid as a connector of WordPress (Settings → Connectors): what is registered,
 * what WordPress does with the key, and what the plugin does when the key changes.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Tests\Integration\Settings;

use Arkid\CatalogueLink\Admin\ApiStatus;
use Arkid\CatalogueLink\Cron\RefreshEmbeds;
use Arkid\CatalogueLink\Settings\ApiKey;
use Arkid\CatalogueLink\Settings\Connector;
use Arkid\CatalogueLink\Settings\Options;
use Arkid\CatalogueLink\Tests\Integration\TestCase;

final class ConnectorTest extends TestCase {

	public function set_up(): void {
		parent::set_up();
		as_unschedule_all_actions( RefreshEmbeds::HOOK_SWEEP );
	}

	public function tear_down(): void {
		as_unschedule_all_actions( RefreshEmbeds::HOOK_SWEEP );
		delete_option( Options::OPTION_KEY );
		parent::tear_down();
	}

	private function full_sweep_is_queued(): bool {
		return (bool) as_has_scheduled_action( RefreshEmbeds::HOOK_SWEEP, array( 'after_id' => 0 ), RefreshEmbeds::GROUP );
	}

	/**
	 * @return array<string, mixed>
	 */
	private function connector(): array {
		$connector = wp_get_connector( ApiKey::CONNECTOR_ID );
		$this->assertIsArray( $connector, 'ARkid is in the registry of connectors' );

		return $connector;
	}

	/**
	 * What a browser gets: the answer after the filters that WordPress runs on it,
	 * which is where the key is masked. `rest_do_request()` stops before them.
	 */
	private function settings_response( \WP_REST_Request $request ): \WP_REST_Response {
		$response = rest_do_request( $request );

		$filtered = apply_filters( 'rest_post_dispatch', $response, rest_get_server(), $request );
		$this->assertInstanceOf( \WP_REST_Response::class, $filtered );

		return $filtered;
	}

	// What is registered.

	public function test_arkid_is_a_connector_that_takes_an_api_key(): void {
		$connector = $this->connector();

		$this->assertTrue( wp_is_connector_registered( ApiKey::CONNECTOR_ID ) );
		$this->assertSame( 'ARkid', $connector['name'] );
		$this->assertSame( Connector::TYPE, $connector['type'] );
		$this->assertNotSame( '', $connector['description'] );
		$this->assertSame( 'api_key', $connector['authentication']['method'] );
		$this->assertSame( ApiStatus::KEY_URL, $connector['authentication']['credentials_url'] );
		$this->assertSame( ApiKey::SETTING, $connector['authentication']['setting_name'] );
		$this->assertSame( ApiKey::CONSTANT, $connector['authentication']['constant_name'] );
	}

	/**
	 * WordPress would take an environment variable of that name before the
	 * constant. ARKID_API_KEY is set in the environment of this repository's tests
	 * and dev containers, for their own use: a site must not pick it up.
	 */
	public function test_the_connector_has_no_environment_variable(): void {
		$this->assertArrayNotHasKey( 'env_var_name', $this->connector()['authentication'] );
	}

	public function test_the_plugin_is_named_by_its_main_file_and_is_active(): void {
		$plugin = $this->connector()['plugin'];

		$this->assertSame( plugin_basename( ARKID_CATALOGUE_LINK_FILE ), $plugin['file'] );
		$this->assertStringEndsWith( 'arkid-catalogue-link.php', $plugin['file'] );
		$this->assertTrue( (bool) call_user_func( $plugin['is_active'] ) );
	}

	public function test_wordpress_registers_the_setting_that_holds_the_key(): void {
		$settings = get_registered_settings();

		$this->assertArrayHasKey( ApiKey::SETTING, $settings );
		$this->assertTrue( (bool) $settings[ ApiKey::SETTING ]['show_in_rest'], 'the Connectors screen saves it over REST' );
	}

	public function test_a_registry_that_is_not_there_does_not_stop_the_plugin(): void {
		$connector = new Connector();

		$connector->add( null );
		$connector->add( new \stdClass() );

		$this->assertSame( 'ARkid', $this->connector()['name'], 'and the registry it has is left as it was' );
	}

	public function test_a_connector_that_is_registered_is_not_registered_again(): void {
		$registry = \WP_Connector_Registry::get_instance();
		$this->assertInstanceOf( \WP_Connector_Registry::class, $registry );

		( new Connector() )->add( $registry );

		$this->assertSame( 'ARkid', $this->connector()['name'] );
	}

	// What WordPress does with the key.

	public function test_the_rest_answer_masks_the_key(): void {
		$this->set_api_key( 'secret-key-0123456789' );
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$response = $this->settings_response( new \WP_REST_Request( 'GET', '/wp/v2/settings' ) );

		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertIsArray( $data );
		$this->assertArrayHasKey( ApiKey::SETTING, $data );
		$this->assertNotSame( 'secret-key-0123456789', $data[ ApiKey::SETTING ] );
		$this->assertStringNotContainsString( 'secret-key-0123456789', (string) wp_json_encode( $data ) );
	}

	public function test_the_key_saved_on_the_connectors_screen_is_the_key_of_the_plugin(): void {
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$request = new \WP_REST_Request( 'POST', '/wp/v2/settings' );
		$request->set_body_params( array( ApiKey::SETTING => 'saved-in-connectors' ) );
		$response = $this->settings_response( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'saved-in-connectors', ( new ApiKey() )->value() );
		$this->assertSame( ApiKey::SOURCE_CONNECTOR, ( new ApiKey() )->source() );
	}

	public function test_a_shop_manager_cannot_save_the_key_there(): void {
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );

		$request = new \WP_REST_Request( 'POST', '/wp/v2/settings' );
		$request->set_body_params( array( ApiKey::SETTING => 'saved-by-a-manager' ) );
		$response = $this->settings_response( $request );

		$this->assertGreaterThanOrEqual( 400, $response->get_status() );
		$this->assertSame( '', ( new ApiKey() )->value() );
	}

	// What the plugin does when the key changes.

	public function test_a_new_key_queues_a_full_resync(): void {
		update_option( ApiKey::SETTING, 'NEW-KEY' );

		$this->assertTrue( $this->full_sweep_is_queued(), 'A new key may point at a different ARkid account, so every snapshot must be re-checked.' );
	}

	public function test_a_changed_key_queues_a_full_resync(): void {
		$this->set_api_key( 'OLD-KEY' );
		$this->assertFalse( $this->full_sweep_is_queued() );

		update_option( ApiKey::SETTING, 'NEW-KEY' );

		$this->assertTrue( $this->full_sweep_is_queued() );
	}

	public function test_saving_the_same_key_again_queues_nothing(): void {
		$this->set_api_key( 'SAME-KEY' );

		update_option( ApiKey::SETTING, 'SAME-KEY' );

		$this->assertFalse( $this->full_sweep_is_queued() );
	}

	public function test_a_removed_key_leaves_nothing_to_re_sync_from(): void {
		$this->set_api_key( 'OLD-KEY' );

		update_option( ApiKey::SETTING, '' );

		$this->assertFalse( $this->full_sweep_is_queued() );
		$this->assertSame( ApiKey::SOURCE_NONE, ( new ApiKey() )->source() );
	}

	public function test_nothing_is_asked_when_the_key_changes(): void {
		update_option( ApiKey::SETTING, 'NEW-KEY' );

		$this->assertSame( array(), $this->http_calls );
	}

	/**
	 * The old copy stays the key until the setting has a value, and "Remove" on the
	 * Connectors screen must not bring it back.
	 */
	public function test_a_key_chosen_in_connectors_takes_the_old_copy_away(): void {
		update_option(
			Options::OPTION_KEY,
			array(
				'api_key'          => 'from-the-old-settings',
				'default_position' => 'below_product',
			)
		);

		update_option( ApiKey::SETTING, 'chosen-in-connectors' );

		$this->assertSame( array( 'default_position' => 'below_product' ), get_option( Options::OPTION_KEY ) );
		$this->assertSame( 'chosen-in-connectors', ( new ApiKey() )->value() );

		update_option( ApiKey::SETTING, '' );

		$this->assertSame( '', ( new ApiKey() )->value(), 'removed, and not back from the old settings' );
	}

	public function test_a_removed_key_takes_the_old_copy_away_too(): void {
		$this->set_api_key( 'OLD-KEY' );
		update_option( Options::OPTION_KEY, array( 'api_key' => 'from-the-old-settings' ) );

		update_option( ApiKey::SETTING, '' );

		$this->assertSame( '', ( new ApiKey() )->value() );
	}

	// Where the key comes from.

	public function test_the_constant_is_the_key_and_the_setting_is_not_asked(): void {
		define( 'ARKID_TEST_KEY_CONSTANT_FOR_THE_CONNECTOR', 'from-wp-config' );
		$this->set_api_key( 'from-the-database' );

		$key = new ApiKey( 'ARKID_TEST_KEY_CONSTANT_FOR_THE_CONNECTOR' );

		$this->assertSame( 'from-wp-config', $key->value() );
		$this->assertSame( ApiKey::SOURCE_CONSTANT, $key->source() );
	}

	/**
	 * Core would read the variable if the connector named it.
	 */
	public function test_an_environment_variable_of_the_same_name_is_not_the_key(): void {
		$before = getenv( ApiKey::CONSTANT );
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv -- The point of the test.
		putenv( ApiKey::CONSTANT . '=from-the-environment' );

		try {
			$this->assertSame( '', ( new ApiKey() )->value() );
			$this->assertSame( ApiKey::SOURCE_NONE, ( new ApiKey() )->source() );
		} finally {
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv -- Puts back what the test changed.
			putenv( false === $before ? ApiKey::CONSTANT : ApiKey::CONSTANT . '=' . $before );
		}
	}
}
