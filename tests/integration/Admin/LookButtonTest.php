<?php
/**
 * The "Edit look" button, and where the three screens put it.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Tests\Integration\Admin;

use Arkid\CatalogueLink\Admin\LookButton;
use Arkid\CatalogueLink\Admin\MetaBox;
use Arkid\CatalogueLink\Admin\ProductListColumns;
use Arkid\CatalogueLink\Admin\ViewersListTable;
use Arkid\CatalogueLink\Api\ClientFactory;
use Arkid\CatalogueLink\Api\EmbedDto;
use Arkid\CatalogueLink\Frontend\IframeFactory;
use Arkid\CatalogueLink\Links\AccountData;
use Arkid\CatalogueLink\Settings\ApiKey;
use Arkid\CatalogueLink\Settings\Options;
use Arkid\CatalogueLink\Tests\Integration\TestCase;

final class LookButtonTest extends TestCase {

	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->set_api_key( 'test-key' );
	}

	public function tear_down(): void {
		remove_all_filters( 'arkid_catalogue_link_write_capability' );
		delete_option( Options::OPTION_KEY );
		delete_option( ApiKey::SETTING );
		parent::tear_down();
	}

	private function embed(): EmbedDto {
		return EmbedDto::from_array(
			array_merge(
				$this->embed_payload( 'abc-123' ),
				array(
					'brand_name'   => 'Felix',
					'product_name' => 'Learning Tower',
					'embed_url'    => 'https://catalogue.arkid.app/embed/xyz?source=woocommerce',
				)
			)
		);
	}

	private function stricter(): void {
		add_filter( 'arkid_catalogue_link_write_capability', static fn(): string => 'do_not_allow' );
	}

	// ---- The button ----------------------------------------------------------

	public function test_the_button_names_the_viewer_for_the_script_and_for_a_screen_reader(): void {
		$html = LookButton::button( 'abc-123', 'Felix Learning Tower' );

		$this->assertStringContainsString( 'type="button"', $html );
		$this->assertStringContainsString( 'class="button-link arkid-catalogue-link__edit-look"', $html );
		$this->assertStringContainsString( 'aria-haspopup="dialog"', $html );
		$this->assertStringContainsString( 'data-embed-id="abc-123"', $html );
		$this->assertStringContainsString( 'data-product-name="Felix Learning Tower"', $html );
		$this->assertStringContainsString( 'aria-label="Edit look of Felix Learning Tower"', $html, 'Every row has one, so each says whose it is.' );
		$this->assertStringContainsString( '>Edit look</button>', $html );
	}

	public function test_what_arkid_calls_the_viewer_cannot_leave_the_attributes(): void {
		$html = LookButton::button( 'a"><script>x</script>', '"><img src=x onerror=alert(1)>' );

		$this->assertStringNotContainsString( '<script', $html );
		$this->assertStringNotContainsString( '<img', $html );
	}

	public function test_there_is_no_button_for_a_viewer_without_an_id(): void {
		$this->assertSame( '', LookButton::button( '', 'Name' ) );
		$this->assertSame( '', LookButton::attributes( '', 'Name' ) );
	}

	public function test_there_is_no_button_for_someone_who_may_not_change_viewers(): void {
		$this->stricter();

		$this->assertSame( '', LookButton::button( 'abc-123', 'Name' ) );
		$this->assertSame( '', LookButton::attributes( 'abc-123', 'Name' ) );
	}

	// ---- The viewers list ----------------------------------------------------

	private function table( EmbedDto $embed ): ViewersListTable {
		return new ViewersListTable( array( $embed ), array(), null, new IframeFactory( new Options() ) );
	}

	public function test_the_viewers_list_has_it_between_the_preview_and_the_links_into_arkid(): void {
		$embed = EmbedDto::from_array(
			array_merge(
				$this->embed_payload( 'abc-123' ),
				array(
					'brand_name'    => 'Felix',
					'product_name'  => 'Learning Tower',
					'embed_url'     => 'https://catalogue.arkid.app/embed/xyz?source=woocommerce',
					'edit_url'      => 'https://catalogue.arkid.app/configure/edit/xyz',
					'analytics_url' => 'https://catalogue.arkid.app/analytics/xyz',
				)
			)
		);

		$html = $this->table( $embed )->column_actions( $embed );

		$preview = strpos( $html, '>Preview<' );
		$look    = strpos( $html, '>Edit look<' );
		$edit    = strpos( $html, '>Edit</a>' );
		$this->assertNotFalse( $preview );
		$this->assertNotFalse( $look );
		$this->assertLessThan( $look, $preview );
		$this->assertLessThan( $edit, $look );
		$this->assertStringContainsString( 'data-embed-id="abc-123"', $html );
		$this->assertStringContainsString( 'data-product-name="Felix Learning Tower"', $html );
	}

	public function test_the_viewers_list_has_none_for_someone_who_may_not_change_viewers(): void {
		$this->stricter();
		$embed = $this->embed();

		$this->assertStringNotContainsString( 'Edit look', $this->table( $embed )->column_actions( $embed ) );
	}

	// ---- The Products list ---------------------------------------------------

	private function cell( EmbedDto $embed ): string {
		$id = (int) self::factory()->post->create(
			array(
				'post_type'   => 'product',
				'post_status' => 'publish',
				'post_title'  => 'Fame stroller',
			)
		);
		update_post_meta( $id, '_arkid_embed_id', 'abc-123' );
		update_post_meta( $id, '_arkid_embed_url', 'https://catalogue.arkid.app/embed/xyz?source=woocommerce' );

		$column = new ProductListColumns( new AccountData( new ClientFactory( new ApiKey() ) ), new IframeFactory( new Options() ) );

		return $column->cell( $id, $embed, false );
	}

	public function test_the_cell_of_the_products_list_has_it_after_the_colours(): void {
		$html = $this->cell( $this->embed() );

		$this->assertStringContainsString( 'data-embed-id="abc-123"', $html );
		$this->assertStringContainsString( 'aria-label="Edit look of Felix Learning Tower"', $html );
	}

	public function test_the_cell_has_none_for_someone_who_may_not_change_viewers(): void {
		$this->stricter();

		$this->assertStringNotContainsString( 'Edit look', $this->cell( $this->embed() ) );
	}

	// ---- The product edit screen ---------------------------------------------

	private function box( int $product_id ): string {
		return $this->render( fn() => ( new MetaBox( new Options(), new ClientFactory( new ApiKey() ) ) )->render( get_post( $product_id ) ) );
	}

	public function test_the_meta_box_has_it_for_the_viewer_of_the_product(): void {
		$product_id = $this->make_product_with_embed( 'abc-123' );
		$this->stub_http(
			'/api/ecom/embed/',
			array_merge(
				$this->embed_payload( 'abc-123' ),
				array(
					'brand_name'   => 'Felix',
					'product_name' => 'Learning Tower',
				)
			)
		);

		$html = $this->box( $product_id );

		$this->assertMatchesRegularExpression( '/<button\s+type="button"\s+class="button-link arkid-catalogue-link__edit-look"\s+aria-haspopup="dialog"\s+data-embed-id="abc-123" data-product-name="Felix Learning Tower"\s*>\s*Edit look\s*<\/button>/', $html );
	}

	public function test_the_meta_box_keeps_it_hidden_until_there_is_a_viewer(): void {
		$product_id = (int) self::factory()->post->create( array( 'post_type' => 'product' ) );

		$html = $this->box( $product_id );

		$this->assertMatchesRegularExpression( '/<button[^>]*arkid-catalogue-link__edit-look[^>]*\bhidden\b/', $html, 'The script shows it when a viewer is picked.' );
		$this->assertStringNotContainsString( 'data-embed-id', $html );
	}

	public function test_the_meta_box_has_none_when_arkid_could_not_say_which_viewer_it_is(): void {
		$product_id = $this->make_product_with_embed( 'abc-123' );
		$this->stub_http_status( '/api/ecom/embed/', 503 );

		$this->assertMatchesRegularExpression( '/<button[^>]*arkid-catalogue-link__edit-look[^>]*\bhidden\b/', $this->box( $product_id ) );
	}

	public function test_the_meta_box_of_someone_who_may_not_write_has_none(): void {
		$product_id = $this->make_product_with_embed( 'abc-123' );
		$this->stub_http( '/api/ecom/embed/', $this->embed_payload( 'abc-123' ) );
		$this->stricter();

		$this->assertStringNotContainsString( 'edit-look', $this->box( $product_id ) );
	}
}
