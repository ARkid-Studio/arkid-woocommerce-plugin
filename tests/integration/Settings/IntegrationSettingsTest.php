<?php
/**
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Tests\Integration\Settings;

use Arkid\CatalogueLink\Settings\IntegrationSettings;
use Arkid\CatalogueLink\Settings\Options;
use Arkid\CatalogueLink\Tests\Integration\TestCase;

final class IntegrationSettingsTest extends TestCase {

	public function tear_down(): void {
		$_POST = array();
		delete_option( Options::OPTION_KEY );
		parent::tear_down();
	}

	/**
	 * `Options::button_text()` is read for the "Button only" trigger and nowhere
	 * else, so the field description must not promise more. It used to say the
	 * label also applied to the modal-opening button of the last-image position.
	 */
	public function test_the_button_text_description_does_not_claim_the_last_image_button(): void {
		$settings = new IntegrationSettings();

		$field = $settings->get_form_fields()['button_text'] ?? array();
		$this->assertIsArray( $field );
		$description = (string) ( $field['description'] ?? '' );

		$this->assertStringContainsString( '"Button only"', $description );
		$this->assertStringNotContainsStringIgnoringCase( 'last-image', $description );
		$this->assertStringNotContainsStringIgnoringCase( 'last image', $description );
		$this->assertStringNotContainsStringIgnoringCase( 'modal', $description );
	}

	// ---- Visitor consent --------------------------------------------------------

	/**
	 * WordPress.org's review: the viewer reports to ARkid how it is used, so the
	 * consent gate is on until the merchant turns it off, on the form and in what
	 * the storefront reads alike.
	 */
	public function test_the_consent_checkbox_is_on_for_a_site_that_never_saved_the_settings(): void {
		$settings = new IntegrationSettings();

		$this->assertSame( 'yes', $settings->get_option( 'require_consent' ) );
		$this->assertTrue( ( new Options() )->require_consent() );
	}

	public function test_the_consent_checkbox_is_saved_off_and_on(): void {
		$field = 'woocommerce_arkid-catalogue-link_require_consent';

		// An unchecked box is not posted at all.
		$_POST = array();
		( new IntegrationSettings() )->process_admin_options();
		$this->assertFalse( ( new Options() )->require_consent() );

		$_POST = array( $field => '1' );
		( new IntegrationSettings() )->process_admin_options();
		$this->assertTrue( ( new Options() )->require_consent() );
	}

	public function test_the_consent_field_says_when_it_hides_every_viewer(): void {
		$this->assertFalse( function_exists( 'wp_has_consent' ), 'The WP Consent API is not part of this test site.' );

		$description = (string) ( ( new IntegrationSettings() )->get_form_fields()['require_consent']['description'] ?? '' );
		$this->assertStringContainsString( 'On unless you turn it off.', $description );
		$this->assertStringContainsString( 'The WP Consent API plugin is not active, so no visitor sees a viewer.', $description );

		update_option( Options::OPTION_KEY, array( 'require_consent' => 'no' ) );
		$description = (string) ( ( new IntegrationSettings() )->get_form_fields()['require_consent']['description'] ?? '' );
		$this->assertStringNotContainsString( 'no visitor sees a viewer', $description );
	}

	// ---- Sending the address of a product page ---------------------------------

	public function test_the_page_address_checkbox_is_off_for_a_site_that_never_saved_the_settings(): void {
		$settings = new IntegrationSettings();

		$this->assertSame( 'no', $settings->get_option( 'fill_embedder_url' ) );
		$this->assertFalse( ( new Options() )->fill_embedder_url() );
	}

	public function test_the_checkbox_is_saved_on_and_saved_off(): void {
		$field = 'woocommerce_arkid-catalogue-link_fill_embedder_url';

		$_POST = array( $field => '1' );
		( new IntegrationSettings() )->process_admin_options();
		$this->assertTrue( ( new Options() )->fill_embedder_url() );

		// An unchecked box is not posted at all.
		$_POST = array();
		( new IntegrationSettings() )->process_admin_options();
		$this->assertFalse( ( new Options() )->fill_embedder_url() );
	}

	public function test_the_field_says_what_it_sends_in_the_words_of_the_privacy_text(): void {
		$field = ( new IntegrationSettings() )->get_form_fields()['fill_embedder_url'];

		$this->assertIsArray( $field );
		$this->assertSame( 'Product page address', $field['title'] );
		$this->assertStringContainsString( 'once', (string) $field['description'] );
		$this->assertStringContainsString( 'first address', (string) $field['description'] );
		$this->assertStringContainsString( 'only thing that sends the address of your site', (string) $field['description'] );
		$this->assertStringContainsString( 'nothing for an address on localhost or with a port', (string) $field['description'] );
	}

	public function test_the_checkbox_is_on_the_settings_screen(): void {
		$html = $this->render( array( new IntegrationSettings(), 'generate_settings_html' ) );

		$this->assertMatchesRegularExpression( '/<input[^>]*type="checkbox"[^>]*name="woocommerce_arkid-catalogue-link_fill_embedder_url"/', $html );
	}

	// ---- Where a viewer appears, and how the button looks ----------------------

	public function test_none_is_a_position_to_choose_and_says_what_it_leaves_to(): void {
		$fields = ( new IntegrationSettings() )->get_form_fields();
		$field  = $fields['default_position'];

		$this->assertIsArray( $field );
		$this->assertSame( 'None (use the block or shortcode)', $field['options'][ Options::POSITION_NONE ] );
		$this->assertStringContainsString( 'ARkid product viewer block', (string) $field['description'] );
		$this->assertStringContainsString( '[arkid_viewer]', (string) $field['description'] );
		$this->assertSame( array_keys( IntegrationSettings::position_choices() ), Options::positions(), 'Every position can be chosen, and every choice is one.' );
	}

	public function test_the_site_default_can_be_none(): void {
		$_POST = array( 'woocommerce_arkid-catalogue-link_default_position' => 'none' );
		( new IntegrationSettings() )->process_admin_options();

		$this->assertSame( Options::POSITION_NONE, ( new Options() )->default_position() );
	}

	public function test_the_button_style_is_an_outline_until_the_theme_button_is_chosen(): void {
		$settings = new IntegrationSettings();
		$field    = $settings->get_form_fields()['button_style'];

		$this->assertIsArray( $field );
		$this->assertSame( 'select', $field['type'] );
		$this->assertSame( Options::BUTTON_STYLE_OUTLINE, $field['default'] );
		$this->assertSame( array( 'outline', 'theme' ), array_keys( $field['options'] ) );
		$this->assertSame( Options::BUTTON_STYLE_OUTLINE, ( new Options() )->button_style() );

		$_POST = array( 'woocommerce_arkid-catalogue-link_button_style' => 'theme' );
		( new IntegrationSettings() )->process_admin_options();

		$this->assertSame( Options::BUTTON_STYLE_THEME, ( new Options() )->button_style() );
	}

	public function test_a_button_style_that_is_not_one_is_the_outline(): void {
		$_POST = array( 'woocommerce_arkid-catalogue-link_button_style' => 'neon' );
		( new IntegrationSettings() )->process_admin_options();

		$this->assertSame( Options::BUTTON_STYLE_OUTLINE, ( new Options() )->button_style() );
	}

	public function test_the_button_style_is_on_the_settings_screen_after_the_button_text(): void {
		$html = $this->render( array( new IntegrationSettings(), 'generate_settings_html' ) );

		$text  = (int) strpos( $html, 'name="woocommerce_arkid-catalogue-link_button_text"' );
		$style = (int) strpos( $html, 'name="woocommerce_arkid-catalogue-link_button_style"' );

		$this->assertGreaterThan( 0, $text );
		$this->assertGreaterThan( $text, $style );
		$this->assertStringContainsString( 'Theme button', $html );
	}
}
