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
	}

	public function test_the_checkbox_is_on_the_settings_screen(): void {
		$html = $this->render( array( new IntegrationSettings(), 'generate_settings_html' ) );

		$this->assertMatchesRegularExpression( '/<input[^>]*type="checkbox"[^>]*name="woocommerce_arkid-catalogue-link_fill_embedder_url"/', $html );
	}
}
