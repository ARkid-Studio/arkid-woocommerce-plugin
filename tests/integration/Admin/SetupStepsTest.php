<?php
/**
 * The checklist of the three steps, on the Overview and on the settings tab.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Tests\Integration\Admin;

use Arkid\CatalogueLink\Admin\SetupSteps;
use Arkid\CatalogueLink\Blocks\EmbedBlock;
use Arkid\CatalogueLink\Tests\Integration\TestCase;

final class SetupStepsTest extends TestCase {

	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function test_the_steps_are_done_one_by_one_and_complete_when_all_are(): void {
		$this->assertFalse( ( new SetupSteps( false, 'below_product', false, 0 ) )->is_complete() );
		$this->assertFalse( ( new SetupSteps( true, 'below_product', false, 3 ) )->is_complete(), 'where viewers appear was never chosen' );
		$this->assertFalse( ( new SetupSteps( true, 'below_product', true, 0 ) )->is_complete(), 'no product shows a viewer' );
		$this->assertFalse( ( new SetupSteps( false, 'below_product', true, 3 ) )->is_complete(), 'not connected' );
		$this->assertTrue( ( new SetupSteps( true, 'below_product', true, 1 ) )->is_complete() );
	}

	public function test_a_consent_gate_that_hides_every_viewer_leaves_the_second_step_to_do(): void {
		$hidden = new SetupSteps( true, 'below_product', true, 1, null, false, false, null, true );

		$this->assertFalse( $hidden->is_complete() );
		$html = html_entity_decode( $hidden->render(), ENT_QUOTES );
		$this->assertSame( 2, substr_count( $html, '>Done<' ) );
		$this->assertSame( 1, substr_count( $html, '>To do<' ) );
		$this->assertStringContainsString( 'No visitor sees a viewer yet: "Require visitor consent" is on, and the WP Consent API plugin that asks for it is not active.', $html );
		$this->assertStringContainsString( 'section=arkid-catalogue-link#woocommerce_arkid-catalogue-link_require_consent">Open the consent setting<', $html );

		$on_settings = html_entity_decode( ( new SetupSteps( true, 'below_product', true, 1, null, false, true, null, true ) )->render(), ENT_QUOTES );
		$this->assertStringContainsString( 'href="#woocommerce_arkid-catalogue-link_require_consent"', $on_settings, 'the field is on the same page' );

		$shown = new SetupSteps( true, 'below_product', true, 1, null, false, false, null, false );
		$this->assertTrue( $shown->is_complete() );
		$this->assertStringNotContainsString( 'No visitor sees a viewer yet', $shown->render() );
	}

	public function test_a_step_is_done_in_words_as_well_as_in_looks(): void {
		$html = ( new SetupSteps( true, 'below_product', false, 0 ) )->render();

		$this->assertSame( 1, substr_count( $html, '>Done<' ) );
		$this->assertSame( 2, substr_count( $html, '>To do<' ) );
		$this->assertStringContainsString( 'arkid-catalogue-link__step arkid-catalogue-link__item is-done', $html );
	}

	public function test_the_second_step_names_where_viewers_appear_now(): void {
		$html = ( new SetupSteps( true, 'button_only', true, 0 ) )->render();

		$this->assertStringContainsString( 'Viewers appear: Button only (View in 3D).', $html );
	}

	public function test_the_second_step_says_where_to_place_the_viewers_when_none_is_a_position(): void {
		$html = ( new SetupSteps( true, 'none', true, 0 ) )->render();

		$this->assertStringContainsString( 'Viewers appear where you place the ARkid product viewer block or the [arkid_viewer] shortcode.', $html );
		$this->assertStringNotContainsString( 'Viewers appear: None', $html );
	}

	public function test_off_the_settings_tab_the_links_go_there(): void {
		$html = html_entity_decode( ( new SetupSteps( false, 'below_product', false, 0 ) )->render(), ENT_QUOTES );

		$this->assertStringContainsString( 'Add your API key in Settings → Connectors.', $html );
		$this->assertStringContainsString( 'href="' . admin_url( 'options-connectors.php' ) . '">Open Connectors<', $html );
		$this->assertStringContainsString( 'section=arkid-catalogue-link#woocommerce_arkid-catalogue-link_default_position', $html );
		$this->assertStringContainsString( 'href="https://catalogue.arkid.app/settings/developer"', $html );
	}

	public function test_on_the_settings_tab_the_links_stay_on_the_page(): void {
		$html = html_entity_decode( ( new SetupSteps( false, 'below_product', false, 0, null, false, true ) )->render(), ENT_QUOTES );

		$this->assertStringContainsString( 'Add your API key in Settings → Connectors.', $html );
		$this->assertStringContainsString( 'href="#woocommerce_arkid-catalogue-link_default_position"', $html );
		$this->assertStringNotContainsString( 'Open settings', $html );
	}

	public function test_someone_who_may_not_open_connectors_is_not_offered_the_link(): void {
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );

		$html = ( new SetupSteps( false, 'below_product', false, 0 ) )->render();

		$this->assertStringNotContainsString( 'options-connectors.php', $html );
		$this->assertStringContainsString( 'Add your API key in Settings → Connectors.', $html );
		$this->assertStringContainsString( 'href="https://catalogue.arkid.app/settings/developer"', $html );
	}

	public function test_the_third_step_counts_the_products_and_offers_the_matches(): void {
		$none = html_entity_decode( ( new SetupSteps( true, 'below_product', true, 1 ) )->render(), ENT_QUOTES );
		$this->assertStringContainsString( '1 product shows a viewer.', $none );
		$this->assertStringContainsString( 'Open the products', $none );
		$this->assertStringNotContainsString( 'may have a viewer', $none );

		$some = html_entity_decode( ( new SetupSteps( true, 'below_product', true, 4, 12 ) )->render(), ENT_QUOTES );
		$this->assertStringContainsString( '4 products show a viewer.', $some );
		$this->assertStringContainsString( '12 more may have a viewer in your account.', $some );
		$this->assertStringContainsString( 'edit.php?post_type=product&arkid=match', $some );
		$this->assertStringNotContainsString( 'Open the products', $some );

		$cut = html_entity_decode( ( new SetupSteps( true, 'below_product', true, 4, 2000, true ) )->render(), ENT_QUOTES );
		$this->assertStringContainsString( '2,000+ more may have a viewer', $cut );
	}

	public function test_an_account_without_viewers_is_told_to_add_one_here_by_whoever_may(): void {
		$html = html_entity_decode( ( new SetupSteps( true, 'below_product', true, 0, null, false, false, 0 ) )->render(), ENT_QUOTES );

		$this->assertStringContainsString( 'Your ARkid account has no viewers yet. Add one, then link it to a product.', $html );
		$this->assertStringContainsString( 'href="' . admin_url( 'admin.php?page=arkid-viewers' ) . '">Add a viewer</a>', $html );
		$this->assertStringNotContainsString( 'Create one in ARkid', $html );
		$this->assertStringNotContainsString( 'Open the products', $html );
	}

	public function test_an_account_without_viewers_is_sent_to_ARkid_by_whoever_may_not_add_one(): void {
		add_filter( 'arkid_catalogue_link_write_capability', static fn(): string => 'a_capability_nobody_has' );
		$html = html_entity_decode( ( new SetupSteps( true, 'below_product', true, 0, null, false, false, 0 ) )->render(), ENT_QUOTES );
		remove_all_filters( 'arkid_catalogue_link_write_capability' );

		$this->assertStringContainsString( 'Your ARkid account has no viewers yet. Create one in ARkid, then link it to a product.', $html );
		$this->assertStringContainsString( 'href="https://catalogue.arkid.app/"', $html );
		$this->assertStringContainsString( 'target="_blank" rel="noopener"', $html );
		$this->assertStringNotContainsString( 'Open the products', $html );
	}

	public function test_that_is_only_said_where_it_is_known_and_where_nothing_is_live(): void {
		$unknown = ( new SetupSteps( true, 'below_product', true, 0 ) )->render();
		$this->assertStringNotContainsString( 'no viewers yet', $unknown, 'not knowing is not none' );

		$some = ( new SetupSteps( true, 'below_product', true, 2, null, false, false, 0 ) )->render();
		$this->assertStringNotContainsString( 'no viewers yet', $some, 'products that show a viewer say that it exists' );
	}

	public function test_a_person_who_may_not_open_the_settings_gets_no_link_to_them(): void {
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$html = ( new SetupSteps( false, 'below_product', false, 0 ) )->render();

		$this->assertStringNotContainsString( 'wc-settings', $html );
		$this->assertStringContainsString( 'Get your API key', $html );
	}

	public function test_the_site_editor_is_offered_only_where_there_is_a_block_to_put_in_it(): void {
		$registered = \WP_Block_Type_Registry::get_instance()->is_registered( EmbedBlock::NAME );
		$expected   = $registered && wp_is_block_theme();

		$html = ( new SetupSteps( true, 'below_product', true, 1 ) )->render();

		$this->assertSame( $expected, str_contains( $html, 'site-editor.php' ) );

		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );
		$this->assertStringNotContainsString( 'site-editor.php', ( new SetupSteps( true, 'below_product', true, 1 ) )->render(), 'a shop manager may not edit the theme' );
	}
}
