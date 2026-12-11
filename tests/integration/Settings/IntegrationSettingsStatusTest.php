<?php
/**
 * The settings tab: the state of the connection, the three steps, where the API
 * key is kept (and that its value is never printed), and what is never saved.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Tests\Integration\Settings;

use Arkid\CatalogueLink\Settings\ApiKey;
use Arkid\CatalogueLink\Settings\IntegrationSettings;
use Arkid\CatalogueLink\Settings\Options;
use Arkid\CatalogueLink\Tests\Integration\TestCase;

final class IntegrationSettingsStatusTest extends TestCase {

	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		self::forget_messages();
	}

	public function tear_down(): void {
		delete_option( Options::OPTION_KEY );
		$_POST = array();
		self::forget_messages();
		parent::tear_down();
	}

	/**
	 * WooCommerce keeps what a save says in two static lists.
	 */
	private static function forget_messages(): void {
		foreach ( array( 'messages', 'errors' ) as $list ) {
			$property = new \ReflectionProperty( \WC_Admin_Settings::class, $list );
			$property->setValue( null, array() );
		}
	}

	private function settings_html(): string {
		$settings = new IntegrationSettings();

		return $this->render( array( $settings, 'admin_options' ) );
	}

	/**
	 * @return array<int, string>
	 */
	private function calls_to( string $path ): array {
		return array_values( array_filter( $this->http_calls, static fn( string $url ): bool => str_contains( $url, $path ) ) );
	}

	public function test_without_a_key_it_says_not_connected_and_asks_nothing(): void {
		$html = $this->settings_html();

		$this->assertSame( array(), $this->http_calls );
		$this->assertStringContainsString( 'data-status="missing"', $html );
		$this->assertStringContainsString( '>Not connected<', $html );
		$this->assertStringContainsString( 'Add your API key in Settings → Connectors to load your viewers.', $html );
	}

	public function test_a_key_arkid_accepts_is_connected_and_counts_the_viewers(): void {
		$this->set_api_key( 'good-key' );
		$this->stub_http( '/api/ecom/embed', array( 'data' => array( $this->embed_payload( 'a' ), $this->embed_payload( 'b' ), $this->embed_payload( 'c' ) ) ) );

		$html = $this->settings_html();

		$this->assertStringContainsString( 'data-status="connected"', $html );
		$this->assertStringContainsString( '>Connected<', $html );
		$this->assertStringContainsString( '3 viewers in your ARkid account.', $html );
		$this->assertStringContainsString( 'arkid-catalogue-link__badge--ok', $html );
	}

	public function test_one_viewer_is_not_viewers(): void {
		$this->set_api_key( 'good-key' );
		$this->stub_http( '/api/ecom/embed', array( 'data' => array( $this->embed_payload( 'a' ) ) ) );

		$this->assertStringContainsString( '1 viewer in your ARkid account.', $this->settings_html() );
	}

	public function test_a_key_arkid_rejects_says_so(): void {
		$this->set_api_key( 'bad-key' );
		$this->stub_http_status( '/api/ecom/embed', 403 );

		$html = $this->settings_html();

		$this->assertStringContainsString( 'data-status="rejected"', $html );
		$this->assertStringContainsString( '>API key rejected<', $html );
		$this->assertStringContainsString( 'ARkid did not accept this key. Check that you copied all of it.', $html );
	}

	public function test_an_arkid_that_does_not_answer_says_why_and_is_not_blamed_on_the_key(): void {
		$this->set_api_key( 'good-key' );
		$this->stub_http_status( '/api/ecom/embed', 503 );

		$html = $this->settings_html();

		$this->assertStringContainsString( 'data-status="unreachable"', $html );
		$this->assertStringContainsString( '>Not reachable<', $html );
		$this->assertStringContainsString( 'Could not reach the ARkid API: Unexpected ARkid API status 503.', $html );
		$this->assertStringNotContainsString( 'did not accept this key', $html );
	}

	public function test_an_answer_that_cannot_be_read_does_not_take_the_page_down(): void {
		$this->set_api_key( 'good-key' );
		$this->stub_http( '/api/ecom/embed', array( 'data' => 'not a list' ) );

		$html = $this->settings_html();

		$this->assertStringContainsString( 'woocommerce_arkid-catalogue-link_arkid_key', $html, 'the key can still be fixed' );
		$this->assertStringContainsString( 'data-status="connected"', $html, 'a list with nothing in it' );
	}

	public function test_the_state_is_asked_once_however_many_fields_show_it(): void {
		$this->set_api_key( 'good-key' );
		$this->stub_http( '/api/ecom/embed', array( 'data' => array() ) );

		$this->settings_html();

		$this->assertCount( 1, $this->calls_to( '/api/ecom/embed' ), 'the status and the steps share one answer' );
	}

	public function test_the_ways_to_get_a_key_and_to_ask_for_help_are_there_whatever_the_state(): void {
		$html = $this->settings_html();

		$this->assertStringContainsString( 'href="https://catalogue.arkid.app/settings/developer"', $html );
		$this->assertStringContainsString( 'href="mailto:support@arkid.app"', $html );
		$this->assertStringContainsString( '(opens in a new tab)', $html );
	}

	public function test_the_row_does_not_borrow_the_classes_of_woocommerces_own_messages(): void {
		$this->set_api_key( 'good-key' );
		$this->stub_http( '/api/ecom/embed', array( 'data' => array() ) );

		$html = $this->settings_html();

		$this->assertStringNotContainsString( 'notice-success', $html );
		$this->assertStringNotContainsString( 'class="updated', $html, 'a save is confirmed by one message, not two' );
	}

	public function test_the_status_and_the_steps_come_before_the_key_and_the_settings_after(): void {
		$html = $this->settings_html();

		$status = (int) strpos( $html, 'arkid-catalogue-link__connection' );
		$steps  = (int) strpos( $html, 'arkid-catalogue-link__setup' );
		$key    = (int) strpos( $html, 'woocommerce_arkid-catalogue-link_arkid_key' );
		$place  = (int) strpos( $html, 'id="woocommerce_arkid-catalogue-link_default_position"' );

		$this->assertGreaterThan( 0, $status );
		$this->assertLessThan( $steps, $status );
		$this->assertLessThan( $key, $steps );
		$this->assertLessThan( $place, $key );
	}

	public function test_the_steps_say_what_is_done_on_this_page(): void {
		$this->set_api_key( 'good-key' );
		update_option(
			Options::OPTION_KEY,
			array(
				'default_position' => 'above_product',
				'require_consent'  => 'no',
			)
		);
		$this->stub_http( '/api/ecom/embed', array( 'data' => array( $this->embed_payload( 'abc-123' ) ) ) );
		$this->make_product_with_embed( 'abc-123' );

		$html = $this->settings_html();

		$this->assertStringContainsString( 'Set up ARkid', $html );
		$this->assertSame( 3, substr_count( $html, 'arkid-catalogue-link__badge--ok">Done<' ) );
		$this->assertStringContainsString( 'Viewers appear: Above product.', $html );
		$this->assertStringContainsString( '1 product shows a viewer.', $html );
		$this->assertStringContainsString( 'href="#woocommerce_arkid-catalogue-link_default_position"', $html, 'the field is on this page' );
	}

	/**
	 * The consent gate is on until it is turned off, and without the WP Consent API
	 * it hides every viewer: the second step stays to do and says why, with a link
	 * to the field on this page.
	 */
	public function test_the_steps_say_when_the_consent_gate_hides_every_viewer(): void {
		$this->set_api_key( 'good-key' );
		update_option( Options::OPTION_KEY, array( 'default_position' => 'above_product' ) );
		$this->stub_http( '/api/ecom/embed', array( 'data' => array( $this->embed_payload( 'abc-123' ) ) ) );
		$this->make_product_with_embed( 'abc-123' );

		$html = html_entity_decode( $this->settings_html(), ENT_QUOTES );

		$this->assertSame( 2, substr_count( $html, 'arkid-catalogue-link__badge--ok">Done<' ), 'connected, and a product has a viewer' );
		$this->assertStringContainsString( 'No visitor sees a viewer yet: "Require visitor consent" is on, and the WP Consent API plugin that asks for it is not active.', $html );
		$this->assertStringContainsString( 'href="#woocommerce_arkid-catalogue-link_require_consent"', $html );
	}

	public function test_an_account_without_viewers_is_told_where_to_make_one(): void {
		$this->set_api_key( 'good-key' );
		$this->stub_http( '/api/ecom/embed', array( 'data' => array() ) );

		$this->assertStringContainsString( 'Your ARkid account has no viewers yet.', $this->settings_html() );
	}

	public function test_a_product_whose_viewer_the_account_does_not_list_is_not_counted_as_showing_one(): void {
		$this->set_api_key( 'good-key' );
		$this->stub_http( '/api/ecom/embed', array( 'data' => array( $this->embed_payload( 'other' ) ) ) );
		$this->make_product_with_embed( 'abc-123' );

		$this->assertStringContainsString( '0 products show a viewer.', $this->settings_html() );
	}

	// Where the key is kept, and that its value is never shown.

	private function key_row( string $html ): string {
		$this->assertSame( 1, preg_match( '#<p class="arkid-catalogue-link__key"[^>]*>.*?</p>#s', $html, $match ), 'the row says where the key is kept' );

		return $match[0];
	}

	public function test_the_key_is_not_a_field_of_this_form(): void {
		$settings = new IntegrationSettings();

		$this->assertArrayNotHasKey( 'api_key', $settings->form_fields );
		$this->assertFalse( method_exists( $settings, 'generate_password_with_reveal_html' ) );
		$this->assertStringNotContainsString( 'type="password"', $this->settings_html() );
		$this->assertStringNotContainsString( 'name="woocommerce_arkid-catalogue-link_api_key"', $this->settings_html() );
	}

	public function test_no_key_says_so_and_points_to_connectors(): void {
		$html = $this->settings_html();

		$this->assertStringContainsString( 'data-source="none"', $html );
		$this->assertStringContainsString( 'No API key is set. Add it in Settings → Connectors.', $this->key_row( $html ) );
		$this->assertStringContainsString( 'href="' . admin_url( 'options-connectors.php' ) . '"', $html );
	}

	public function test_a_key_of_the_connector_is_named_and_not_printed(): void {
		$this->set_api_key( 'secret-connector-value' );
		$this->stub_http( '/api/ecom/embed', array( 'data' => array() ) );

		$html = $this->settings_html();

		$this->assertStringContainsString( 'data-source="connector"', $html );
		$this->assertStringContainsString( 'The API key is set in Settings → Connectors.', $this->key_row( $html ) );
		$this->assertStringContainsString( 'WordPress stores the key in your database as plain text', $html );
		$this->assertStringNotContainsString( 'secret-connector-value', $html );
		$this->assertStringNotContainsString( 'secret-connector', $html, 'not a part of it either' );
	}

	public function test_a_key_of_wp_config_is_named_and_not_printed(): void {
		define( 'ARKID_TEST_KEY_CONSTANT_FOR_THE_ROW', 'secret-constant-value' );
		$settings = new IntegrationSettings( new ApiKey( 'ARKID_TEST_KEY_CONSTANT_FOR_THE_ROW' ) );
		$this->stub_http( '/api/ecom/embed', array( 'data' => array() ) );

		$html = $this->render( array( $settings, 'admin_options' ) );

		$this->assertStringContainsString( 'data-source="constant"', $html );
		$this->assertStringContainsString( 'The API key is set in wp-config.php (ARKID_API_KEY).', $this->key_row( $html ) );
		$this->assertStringNotContainsString( 'secret-constant-value', $html );
		$this->assertStringNotContainsString( 'Open Connectors', $html, 'the constant wins, so Connectors has nothing to change' );
		$this->assertStringNotContainsString( 'stores the key in your database', $html, 'it is not in the database' );
		$this->assertStringContainsString( 'data-status="connected"', $html, 'and it is the key that is asked with' );
	}

	public function test_a_key_that_an_earlier_build_kept_is_named_and_not_printed(): void {
		update_option( Options::OPTION_KEY, array( 'api_key' => 'secret-legacy-value' ) );
		$this->stub_http( '/api/ecom/embed', array( 'data' => array() ) );

		$html = $this->settings_html();

		$this->assertStringContainsString( 'data-source="legacy"', $html );
		$this->assertStringContainsString( 'still in the settings of an earlier version', $this->key_row( $html ) );
		$this->assertStringNotContainsString( 'secret-legacy-value', $html );
		$this->assertStringContainsString( 'data-status="connected"', $html, 'it still works until it has been moved' );
	}

	public function test_the_value_of_the_key_is_in_no_state_of_the_page(): void {
		foreach ( array( 403, 503 ) as $status ) {
			$this->http_calls = array();
			$this->set_api_key( 'secret-for-' . $status );
			$this->stub_http_status( '/api/ecom/embed', $status );

			$this->assertStringNotContainsString( 'secret-for-' . $status, $this->settings_html(), 'status ' . $status );
		}
	}

	public function test_someone_who_may_not_open_connectors_is_not_offered_the_link(): void {
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );
		$this->assertFalse( current_user_can( 'manage_options' ) );

		$html = $this->settings_html();

		$this->assertStringNotContainsString( 'options-connectors.php', $html );
		$this->assertStringContainsString( 'Only an administrator can open Connectors.', $html );
	}

	// What saving does.

	public function test_the_rows_that_only_show_something_are_not_saved_as_settings(): void {
		$integration = new IntegrationSettings();
		$_POST       = array(
			'woocommerce_arkid-catalogue-link_default_position' => 'below_product',
			'woocommerce_arkid-catalogue-link_button_text'      => '',
			'woocommerce_arkid-catalogue-link_arkid_status'     => 'forged',
			'woocommerce_arkid-catalogue-link_arkid_steps'      => 'forged',
			'woocommerce_arkid-catalogue-link_arkid_key'        => 'forged',
		);

		$integration->process_admin_options();

		$saved = get_option( Options::OPTION_KEY );
		$this->assertIsArray( $saved );
		$this->assertSame( 'below_product', $saved['default_position'] );
		$this->assertArrayNotHasKey( 'arkid_status', $saved );
		$this->assertArrayNotHasKey( 'arkid_steps', $saved );
		$this->assertArrayNotHasKey( 'arkid_key', $saved );
	}

	public function test_a_key_posted_to_this_form_is_not_taken(): void {
		$integration = new IntegrationSettings();
		$_POST       = array(
			'woocommerce_arkid-catalogue-link_api_key'          => 'posted-key',
			'woocommerce_arkid-catalogue-link_default_position' => 'below_product',
			'woocommerce_arkid-catalogue-link_button_text'      => '',
		);

		$integration->process_admin_options();

		$saved = get_option( Options::OPTION_KEY );
		$this->assertIsArray( $saved );
		$this->assertArrayNotHasKey( 'api_key', $saved );
		$this->assertSame( '', ( new ApiKey() )->value() );
		$this->assertSame( array(), $this->http_calls, 'and nothing was asked about it' );
	}

	public function test_saving_the_settings_asks_nothing_and_says_nothing_of_a_key(): void {
		$this->set_api_key( 'good-key' );
		$integration = new IntegrationSettings();
		$_POST       = array(
			'woocommerce_arkid-catalogue-link_default_position' => 'below_product',
			'woocommerce_arkid-catalogue-link_button_text'      => '',
		);

		$integration->process_admin_options();

		$this->assertSame( array(), $this->http_calls );
		$this->assertSame( '', $this->render( array( \WC_Admin_Settings::class, 'show_messages' ) ) );
	}
}
