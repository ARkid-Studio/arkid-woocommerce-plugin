<?php
/**
 * The "Create new viewer" button, and where the screens put it.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Tests\Integration\Admin;

use Arkid\CatalogueLink\Admin\CreateButton;
use Arkid\CatalogueLink\Admin\LinkDialog;
use Arkid\CatalogueLink\Admin\MetaBox;
use Arkid\CatalogueLink\Admin\ViewersPage;
use Arkid\CatalogueLink\Api\ClientFactory;
use Arkid\CatalogueLink\Links\AccountData;
use Arkid\CatalogueLink\Settings\Options;

final class CreateButtonTest extends OverviewTestCase {

	public function tear_down(): void {
		remove_all_filters( 'arkid_catalogue_link_write_capability' );
		parent::tear_down();
	}

	private function stricter(): void {
		add_filter( 'arkid_catalogue_link_write_capability', static fn(): string => 'do_not_allow' );
	}

	// ---- The button ----------------------------------------------------------

	public function test_the_button_for_a_viewer_of_no_product_reloads_the_list_when_it_is_done(): void {
		$html = CreateButton::button( 'Add viewer', CreateButton::MODE_NONE, 'page-title-action' );

		$this->assertSame(
			'<button type="button" class="arkid-catalogue-link__create-viewer page-title-action" aria-haspopup="dialog" data-mode="none" data-after="reload">Add viewer</button>',
			$html
		);
	}

	public function test_the_button_for_a_product_names_it_for_the_dialog(): void {
		$html = CreateButton::button( 'Create new viewer', CreateButton::MODE_METABOX, 'button-link', 12, 'Fame stroller' );

		$this->assertStringContainsString( 'class="arkid-catalogue-link__create-viewer button-link"', $html );
		$this->assertStringContainsString( 'data-mode="metabox"', $html );
		$this->assertStringContainsString( 'data-product-id="12"', $html );
		$this->assertStringContainsString( 'data-product-name="Fame stroller"', $html );
		$this->assertStringNotContainsString( 'data-after', $html, 'The edit screen is not reloaded: it has a form that is not saved.' );
	}

	public function test_what_a_product_is_called_cannot_leave_the_attributes(): void {
		$html = CreateButton::button( 'x', CreateButton::MODE_METABOX, 'button-link', 12, '"><script>x</script><img src=x onerror=alert(1)>' );

		$this->assertStringNotContainsString( '<script', $html );
		$this->assertStringNotContainsString( '<img', $html );
	}

	public function test_there_is_no_button_for_someone_who_may_not_create_viewers(): void {
		$this->stricter();

		$this->assertSame( '', CreateButton::button( 'Add viewer', CreateButton::MODE_NONE, 'page-title-action' ) );
	}

	// ---- The dialog of the Products list ---------------------------------------

	public function test_the_dialog_of_the_products_list_offers_to_create_a_viewer_in_its_place(): void {
		$html = $this->render( array( LinkDialog::class, 'render' ) );

		$this->assertMatchesRegularExpression( '/<button type="button" class="button-link" aria-haspopup="dialog" data-role="create">Create new viewer<\/button>/', $html );
	}

	// ---- The product edit screen -----------------------------------------------

	private function box( int $product_id ): string {
		return $this->render( fn() => ( new MetaBox( new Options(), new ClientFactory( new Options() ) ) )->render( get_post( $product_id ) ) );
	}

	public function test_the_meta_box_offers_it_for_its_product(): void {
		$product_id = $this->product( 'Fame &amp; Friends stroller' );

		$html = $this->box( $product_id );

		$this->assertMatchesRegularExpression(
			'/<button type="button" class="arkid-catalogue-link__create-viewer button-link" aria-haspopup="dialog" data-mode="metabox" data-product-id="' . $product_id . '" data-product-name="Fame &amp; Friends stroller">Create new viewer<\/button>/',
			$html,
			'Its title as a person reads it, escaped once.'
		);
		$this->assertStringContainsString( 'Not in the list?', $html );
	}

	/**
	 * A new product is not saved yet, and WordPress calls it "Auto Draft": that is
	 * not a name to put in a dialog's heading or to match the catalogue with, and a
	 * viewer made for it is not one to remember for it.
	 */
	public function test_the_meta_box_offers_it_on_a_new_product_without_naming_it(): void {
		$product_id = (int) self::factory()->post->create(
			array(
				'post_type'   => 'product',
				'post_status' => 'auto-draft',
			)
		);

		$html = $this->box( $product_id );

		$this->assertMatchesRegularExpression( '/<button type="button" class="arkid-catalogue-link__create-viewer button-link" aria-haspopup="dialog" data-mode="metabox">Create new viewer<\/button>/', $html );
		$this->assertStringNotContainsString( 'data-product-id', $html );
	}

	public function test_the_meta_box_has_none_without_an_api_key(): void {
		delete_option( Options::OPTION_KEY );

		$this->assertStringNotContainsString( 'create-viewer', $this->box( $this->product( 'Chair' ) ) );
	}

	public function test_the_meta_box_has_none_when_arkid_does_not_accept_the_key(): void {
		$product_id = $this->linked( 'Chair', 'abc-123' );
		$this->stub_http( '/api/ecom/embed/', array( 'errors' => array( 'auth' => 'Missing or invalid API key.' ) ), 403 );

		$html = $this->box( $product_id );

		$this->assertStringContainsString( 'data-status="rejected"', $html, 'The shared key notice says what is wrong.' );
		$this->assertStringNotContainsString( 'create-viewer', $html );
	}

	public function test_the_meta_box_of_someone_who_may_not_write_has_none(): void {
		$product_id = $this->product( 'Chair' );
		$this->stricter();

		$this->assertStringNotContainsString( 'create-viewer', $this->box( $product_id ) );
	}

	// ---- The viewers list and the Overview ---------------------------------------

	private function viewers_page(): string {
		$options = new Options();
		$page    = new ViewersPage( $options, new AccountData( new ClientFactory( $options ) ) );

		return $this->render( array( $page, 'render' ) );
	}

	public function test_the_viewers_list_has_an_add_viewer_button_before_refresh(): void {
		$this->stub_http( '/api/ecom/embed', array( 'data' => array( $this->embed_payload( 'abc-123' ) ) ) );

		$html = $this->viewers_page();

		$add     = strpos( $html, 'data-mode="none" data-after="reload">Add viewer</button>' );
		$refresh = strpos( $html, 'Refresh' );
		$this->assertNotFalse( $add );
		$this->assertNotFalse( $refresh );
		$this->assertLessThan( $refresh, $add );
	}

	public function test_the_viewers_list_has_it_for_an_account_without_viewers_too(): void {
		$this->stub_http( '/api/ecom/embed', array( 'data' => array() ) );

		$this->assertStringContainsString( 'Add viewer</button>', $this->viewers_page() );
	}

	public function test_the_viewers_list_has_none_without_a_key_or_when_arkid_says_no(): void {
		delete_option( Options::OPTION_KEY );
		$this->assertStringNotContainsString( 'Add viewer', $this->viewers_page() );

		update_option( Options::OPTION_KEY, array( 'api_key' => 'test-key' ) );
		$this->stub_http_status( '/api/ecom/embed', 503 );
		$this->assertStringNotContainsString( 'Add viewer', $this->viewers_page() );
	}

	public function test_the_viewers_list_has_none_for_someone_who_may_not_create_viewers(): void {
		$this->stub_http( '/api/ecom/embed', array( 'data' => array() ) );
		$this->stricter();

		$this->assertStringNotContainsString( 'Add viewer', $this->viewers_page() );
	}

	public function test_the_overview_has_an_add_viewer_button_when_the_account_can_be_read(): void {
		$this->stub_overview();

		$html = $this->page_html();

		$this->assertStringContainsString( 'data-mode="none" data-after="reload">Add viewer</button>', $html );
		$this->assertLessThan( (int) strpos( $html, 'Refresh' ), (int) strpos( $html, 'Add viewer</button>' ) );
	}

	public function test_the_overview_has_none_without_a_key_when_arkid_says_no_or_for_someone_who_may_not(): void {
		delete_option( Options::OPTION_KEY );
		$this->assertStringNotContainsString( 'Add viewer', $this->page_html() );

		update_option( Options::OPTION_KEY, array( 'api_key' => 'test-key' ) );
		$this->stub_http_status( '/api/ecom/embed', 503 );
		$this->assertStringNotContainsString( 'Add viewer', $this->page_html() );

		$this->http_responses = array();
		$this->stub_overview();
		$this->stricter();
		$this->assertStringNotContainsString( 'Add viewer', $this->page_html() );
	}
}
