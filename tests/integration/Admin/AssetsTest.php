<?php
/**
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Tests\Integration\Admin;

use Arkid\CatalogueLink\Admin\Assets;
use Arkid\CatalogueLink\Admin\LinkDialog;
use Arkid\CatalogueLink\Admin\PreviewDialog;
use Arkid\CatalogueLink\Frontend\IframeFactory;
use Arkid\CatalogueLink\Settings\Options;
use Arkid\CatalogueLink\Tests\Integration\TestCase;

final class AssetsTest extends TestCase {

	private function assets(): Assets {
		return new Assets( new IframeFactory( new Options() ) );
	}

	public function tear_down(): void {
		remove_all_filters( 'arkid_catalogue_link_allowed_embed_hosts' );
		remove_all_filters( 'arkid_catalogue_link_write_capability' );
		wp_dequeue_script( 'arkid-catalogue-link-admin' );
		wp_dequeue_style( 'arkid-catalogue-link-admin' );
		unset( $GLOBALS['hook_suffix'] );
		set_current_screen( 'front' );
		parent::tear_down();
	}

	/**
	 * The preview refuses addresses the same way the storefront does, from the
	 * same list.
	 */
	public function test_the_admin_script_is_told_the_hosts_a_viewer_may_load_from(): void {
		$this->assertSame( array( 'catalogue.arkid.app' ), $this->assets()->script_data()['allowedHosts'] );
	}

	public function test_a_host_added_by_the_filter_reaches_the_admin_script_too(): void {
		add_filter(
			'arkid_catalogue_link_allowed_embed_hosts',
			static fn( array $hosts ): array => array_merge( $hosts, array( 'Viewer.Example.com' ) )
		);

		$this->assertSame(
			array( 'catalogue.arkid.app', 'viewer.example.com' ),
			$this->assets()->script_data()['allowedHosts']
		);
	}

	public function test_the_script_gets_the_strings_of_the_preview_and_the_dots_translated(): void {
		$i18n = $this->assets()->script_data()['i18n'];

		$this->assertIsArray( $i18n );
		$this->assertSame( '%s 3D viewer', $i18n['viewerFrameTitle'] );
		$this->assertSame( '%s: shown', $i18n['colorShown'] );
		$this->assertSame( '%s: hidden', $i18n['colorHidden'] );
		$this->assertArrayHasKey( 'searchPlaceholder', $i18n, 'The strings the script already had stay.' );
	}

	public function test_the_script_is_told_whether_the_person_may_change_viewers_and_where_to_renew_its_nonce(): void {
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$data = $this->assets()->script_data();

		$this->assertTrue( $data['canWrite'] );
		$this->assertStringEndsWith( '/wp-admin/admin-ajax.php?action=rest-nonce', $data['nonceUrl'] );

		add_filter( 'arkid_catalogue_link_write_capability', static fn(): string => 'do_not_allow' );
		$this->assertFalse( $this->assets()->script_data()['canWrite'], 'The dots it draws are pictures then.' );
	}

	public function test_the_script_gets_the_words_of_the_clickable_dots(): void {
		$i18n = $this->assets()->script_data()['i18n'];

		$this->assertIsArray( $i18n );
		$this->assertSame( '%s: shown. Click to hide it.', $i18n['colorShownAction'] );
		$this->assertSame( '%s: hidden. Click to show it.', $i18n['colorHiddenAction'] );
		foreach ( array( 'colorsGroup', 'colorsSaved', 'colorsSaveFailed', 'lastColor' ) as $key ) {
			$this->assertNotSame( '', $i18n[ $key ] ?? '', $key );
		}
	}

	public function test_the_dialog_is_empty_and_named(): void {
		$html = $this->render( array( PreviewDialog::class, 'render' ) );

		$this->assertStringContainsString( '<dialog id="arkid-catalogue-link-preview"', $html );
		$this->assertStringContainsString( 'aria-labelledby="arkid-catalogue-link-preview-title"', $html );
		$this->assertStringContainsString( 'role="status"', $html, 'The loading state is announced.' );
		$this->assertStringNotContainsString( '<iframe', $html, 'The viewer is mounted on click, never printed.' );
		$this->assertStringContainsString( 'data-role="close"', $html );
		$this->assertStringContainsString( 'Close preview', $html, 'The icon-only close button has a text name.' );
	}

	public function test_the_dialog_is_only_printed_on_screens_that_open_it(): void {
		$assets = $this->assets();

		$this->assertSame( '', $this->render( array( $assets, 'print_preview_dialog' ) ) );
	}

	/**
	 * The scripts and styles are built by `npm run build`; the screens that load
	 * them are only checked where that has been done.
	 */
	private function enqueue_on( string $screen, string $hook_suffix ): Assets {
		if ( ! file_exists( ARKID_CATALOGUE_LINK_PATH . 'build/index.asset.php' ) ) {
			$this->markTestSkipped( 'The admin script is not built (npm run build).' );
		}
		set_current_screen( $screen );
		$GLOBALS['hook_suffix'] = $hook_suffix;

		$assets = $this->assets();
		$assets->enqueue( $hook_suffix );

		return $assets;
	}

	public function test_the_products_list_gets_the_script_and_the_preview_dialog_for_a_store_manager(): void {
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$assets = $this->enqueue_on( 'edit-product', 'edit.php' );

		$this->assertTrue( wp_script_is( 'arkid-catalogue-link-admin', 'enqueued' ) );
		$this->assertTrue( wp_style_is( 'arkid-catalogue-link-admin', 'enqueued' ) );
		$this->assertStringContainsString( '<dialog id="arkid-catalogue-link-preview"', $this->render( array( $assets, 'print_preview_dialog' ) ) );
	}

	public function test_the_products_list_gets_nothing_for_someone_who_does_not_see_the_column(): void {
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$assets = $this->enqueue_on( 'edit-product', 'edit.php' );

		$this->assertFalse( wp_script_is( 'arkid-catalogue-link-admin', 'enqueued' ) );
		$this->assertSame( '', $this->render( array( $assets, 'print_preview_dialog' ) ) );
	}

	public function test_the_list_of_another_post_type_gets_nothing(): void {
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$assets = $this->enqueue_on( 'edit-post', 'edit.php' );

		$this->assertFalse( wp_script_is( 'arkid-catalogue-link-admin', 'enqueued' ) );
		$this->assertSame( '', $this->render( array( $assets, 'print_preview_dialog' ) ) );
	}

	public function test_the_script_is_told_where_the_routes_of_the_list_actions_and_the_brands_are(): void {
		$data = $this->assets()->script_data();

		$this->assertStringEndsWith( '/arkid-catalogue-link/v1/embeds', $data['restUrl'] );
		$this->assertStringEndsWith( '/arkid-catalogue-link/v1/brands', $data['brandsUrl'] );
		$this->assertStringEndsWith( '/arkid-catalogue-link/v1/products', $data['productsUrl'], 'The script adds {id}/link and {id}/unlink.' );
		$this->assertMatchesRegularExpression( '/^[0-9a-f]{10}$/', $data['nonce'] );
	}

	public function test_the_script_gets_the_words_of_the_list_actions_the_dialog_and_the_notices(): void {
		$i18n = $this->assets()->script_data()['i18n'];

		$this->assertIsArray( $i18n );
		$this->assertSame( 'Suggested', $i18n['suggested'] );
		$this->assertSame( 'Link viewer', $i18n['linkViewer'] );
		$this->assertSame( 'Change viewer', $i18n['changeViewer'] );
		$this->assertSame( 'Link viewer to “%s”', $i18n['linkTitle'] );
		$this->assertSame( 'Change viewer of “%s”', $i18n['changeTitle'] );
		$this->assertSame( 'Undo', $i18n['undo'] );

		foreach ( array( 'linked', 'linkedNotSynced', 'linkedMissing', 'unlinked', 'undone', 'linkTitle', 'changeTitle', 'unlinkTitle' ) as $key ) {
			$this->assertStringContainsString( '%s', $i18n[ $key ], $key . ' has a place for the product\'s name.' );
		}
		foreach ( array( 'saving', 'dismissNotice', 'linkFailed', 'unlinkFailed', 'undoFailed', 'unlinkViewer' ) as $key ) {
			$this->assertNotSame( '', $i18n[ $key ] ?? '', $key );
		}
	}

	public function test_the_link_dialog_is_empty_named_and_has_its_picker_inside(): void {
		$html = $this->render( array( LinkDialog::class, 'render' ) );

		$this->assertStringContainsString( '<dialog id="arkid-catalogue-link-link-dialog"', $html );
		$this->assertStringContainsString( 'aria-labelledby="arkid-catalogue-link-link-dialog-title"', $html );
		$this->assertStringContainsString( 'id="arkid-catalogue-link-link-dialog-title"', $html );
		$this->assertMatchesRegularExpression( '/<label for="arkid-catalogue-link-link-dialog-viewer">Viewer<\/label>\s*<select\s+id="arkid-catalogue-link-link-dialog-viewer"\s+class="arkid-catalogue-link__embed-picker"/', $html );
		$this->assertMatchesRegularExpression( '/<label for="arkid-catalogue-link-link-dialog-brand">Brand<\/label>/', $html );
		$this->assertMatchesRegularExpression( '/<p class="arkid-catalogue-link__brand-filter" hidden>/', $html, 'Shown once the brands are known.' );
		$this->assertStringContainsString( 'data-rest-url="', $html );
		$this->assertStringContainsString( '/arkid-catalogue-link/v1/embeds', $html );
		$this->assertStringContainsString( 'data-rest-nonce="', $html );
		$this->assertStringNotContainsString( 'name="', $html, 'The dialog is not a form that is ever submitted.' );

		// Announced as it changes.
		$this->assertMatchesRegularExpression( '/data-role="status" role="status" aria-live="polite"/', $html );
		$this->assertMatchesRegularExpression( '/class="notice notice-error inline[^"]*" data-role="error" role="alert" hidden/', $html );

		// Nothing to confirm until a viewer is chosen; the icon-only close has a name.
		$this->assertMatchesRegularExpression( '/<button type="submit" class="button button-primary" data-role="confirm" disabled>/', $html );
		$this->assertStringContainsString( 'data-role="cancel"', $html );
		$this->assertMatchesRegularExpression( '/data-role="dismiss">\s*<span class="dashicons dashicons-no-alt" aria-hidden="true"><\/span>\s*<span class="screen-reader-text">Close<\/span>/', $html );
		$this->assertStringNotContainsString( 'data-product-id', $html, 'No product until a row action opens it.' );
	}

	public function test_the_products_list_gets_the_link_dialog_for_a_store_manager(): void {
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$assets = $this->enqueue_on( 'edit-product', 'edit.php' );
		$html   = $this->render( array( $assets, 'print_preview_dialog' ) );

		$this->assertStringContainsString( '<dialog id="arkid-catalogue-link-preview"', $html );
		$this->assertStringContainsString( '<dialog id="arkid-catalogue-link-link-dialog"', $html );
		$this->assertContains( 'wp-a11y', wp_scripts()->registered['arkid-catalogue-link-admin']->deps, 'The notices are announced with wp.a11y.speak.' );
	}

	public function test_the_link_dialog_is_not_printed_for_someone_who_may_not_write_the_link(): void {
		add_filter( 'arkid_catalogue_link_write_capability', static fn(): string => 'manage_options' );
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );

		$assets = $this->enqueue_on( 'edit-product', 'edit.php' );
		$html   = $this->render( array( $assets, 'print_preview_dialog' ) );

		$this->assertTrue( wp_script_is( 'arkid-catalogue-link-admin', 'enqueued' ), 'They still see the list\'s column.' );
		$this->assertStringContainsString( '<dialog id="arkid-catalogue-link-preview"', $html );
		$this->assertStringNotContainsString( 'arkid-catalogue-link-link-dialog', $html );
	}

	public function test_the_link_dialog_is_not_printed_on_the_product_edit_screen_or_the_viewers_list(): void {
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$edit = $this->enqueue_on( 'product', 'post.php' );
		$this->assertStringNotContainsString( 'arkid-catalogue-link-link-dialog', $this->render( array( $edit, 'print_preview_dialog' ) ) );

		$viewers = $this->enqueue_on( 'woocommerce_page_arkid-viewers', 'woocommerce_page_arkid-viewers' );
		$this->assertStringNotContainsString( 'arkid-catalogue-link-link-dialog', $this->render( array( $viewers, 'print_preview_dialog' ) ) );
	}

	public function test_the_overview_gets_the_script_and_the_preview_dialog_but_not_the_link_dialog(): void {
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$assets = $this->enqueue_on( 'woocommerce_page_arkid-overview', 'woocommerce_page_arkid-overview' );

		$this->assertTrue( wp_script_is( 'arkid-catalogue-link-admin', 'enqueued' ) );
		$this->assertTrue( wp_style_is( 'arkid-catalogue-link-admin', 'enqueued' ) );
		$html = $this->render( array( $assets, 'print_preview_dialog' ) );
		$this->assertStringContainsString( '<dialog id="arkid-catalogue-link-preview"', $html, 'the busiest viewers open a preview' );
		$this->assertStringNotContainsString( 'arkid-catalogue-link-link-dialog', $html );
	}

	public function test_the_script_has_the_words_the_trend_toggle_says(): void {
		$i18n = $this->assets()->script_data()['i18n'];

		$this->assertIsArray( $i18n );
		$this->assertSame( 'Showing %s.', $i18n['showingSeries'] );
	}
}
