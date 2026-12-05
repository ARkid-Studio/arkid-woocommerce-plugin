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
use Arkid\CatalogueLink\Support\Url;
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
		wp_dequeue_script( 'arkid-catalogue-link-look' );
		wp_dequeue_style( 'arkid-catalogue-link-look' );
		wp_dequeue_style( 'wp-components' );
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

	/**
	 * The script shows a picture only from the hosts the server keeps one from, and
	 * no filter widens them: the viewer's list is the merchant's to extend, this one
	 * is ARkid's.
	 */
	public function test_the_admin_script_is_told_the_hosts_a_picture_may_come_from(): void {
		add_filter(
			'arkid_catalogue_link_allowed_embed_hosts',
			static fn( array $hosts ): array => array_merge( $hosts, array( 'viewer.example.com' ) )
		);

		$this->assertSame( Url::THUMBNAIL_HOSTS, $this->assets()->script_data()['thumbnailHosts'] );
		$this->assertSame( array( 'cloud.arkid.app', 'catalogue.arkid.app', 'arkid.app' ), $this->assets()->script_data()['thumbnailHosts'] );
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

	public function test_the_script_is_told_how_long_a_nonce_is_certain_to_last(): void {
		$this->assertSame( DAY_IN_SECONDS / 2, $this->assets()->script_data()['nonceTtl'], 'Half a day by default: WordPress honours a nonce for twelve to twenty-four hours.' );
	}

	public function test_that_time_follows_the_lifespan_a_site_sets_for_nonces(): void {
		$asked = array();
		add_filter(
			'nonce_life',
			static function ( $life, $action ) use ( &$asked ) {
				$asked[] = $action;

				return HOUR_IN_SECONDS * 2;
			},
			10,
			2
		);

		$this->assertSame( HOUR_IN_SECONDS, $this->assets()->script_data()['nonceTtl'] );
		$this->assertSame( array( 'wp_rest' ), array_values( array_unique( $asked ) ), 'It asks what WordPress asks when it checks a REST nonce.' );
	}

	/**
	 * @return array<string, array{mixed, int}>
	 */
	public static function nonce_lifespans(): array {
		return array(
			'an odd number rounds down, to be safe' => array( 3, 1 ),
			'a number as text'                      => array( '7200', 3600 ),
			'one second is half a second'           => array( 1, 0 ),
			'less than none'                        => array( -86400, 0 ),
		);
	}

	/**
	 * @dataProvider nonce_lifespans
	 *
	 * @param mixed $life     What the filter returns.
	 * @param int   $expected What the script is told; zero leaves the renewal to the refusal.
	 */
	public function test_a_lifespan_that_gives_no_time_to_rely_on_leaves_the_renewal_to_the_refusal( $life, int $expected ): void {
		add_filter( 'nonce_life', static fn() => $life );

		$this->assertSame( $expected, $this->assets()->script_data()['nonceTtl'] );
	}

	public function test_the_script_gets_the_words_of_the_clickable_dots(): void {
		$i18n = $this->assets()->script_data()['i18n'];

		$this->assertIsArray( $i18n );
		$this->assertSame( '%s: shown. Click to hide it.', $i18n['colorShownAction'] );
		$this->assertSame( '%s: hidden. Click to show it.', $i18n['colorHiddenAction'] );
		$this->assertSame( 'Colours of %s', $i18n['colorsGroupNamed'] );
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
	 * them are checked where that has been done, and CI has to have done it.
	 */
	private function enqueue_on( string $screen, string $hook_suffix ): Assets {
		$this->require_build( 'build/index.asset.php', 'build/admin-look.asset.php' );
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

		foreach ( array( 'linked', 'createdLinked', 'linkedNotSynced', 'linkedMissing', 'unlinked', 'undone', 'linkTitle', 'changeTitle', 'unlinkTitle' ) as $key ) {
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

	// ---- The dialog that edits a viewer's look ---------------------------------

	/**
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function screens_with_the_look_button(): array {
		return array(
			'the viewers list'      => array( 'woocommerce_page_arkid-viewers', 'woocommerce_page_arkid-viewers' ),
			'the Overview'          => array( 'woocommerce_page_arkid-overview', 'woocommerce_page_arkid-overview' ),
			'the Products list'     => array( 'edit-product', 'edit.php' ),
			'the product edit screen' => array( 'product', 'post.php' ),
			'a new product'         => array( 'product', 'post-new.php' ),
		);
	}

	/**
	 * @dataProvider screens_with_the_look_button
	 */
	public function test_the_look_dialog_is_loaded_on_the_screens_that_open_it( string $screen, string $hook_suffix ): void {
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$this->enqueue_on( $screen, $hook_suffix );

		$this->assertTrue( wp_script_is( 'arkid-catalogue-link-look', 'enqueued' ) );
		$this->assertTrue( wp_style_is( 'arkid-catalogue-link-look', 'enqueued' ) );
		$this->assertTrue( wp_style_is( 'wp-components', 'enqueued' ), 'The controls need the stylesheet of the components, which a classic screen does not load.' );
		$deps = wp_scripts()->registered['arkid-catalogue-link-look']->deps;
		$this->assertContains( 'wp-components', $deps );
		$this->assertContains( 'wp-api-fetch', $deps );
		$this->assertContains( 'wp-i18n', $deps );
		$this->assertContains( 'arkid-catalogue-link-admin', $deps, 'The settings it reads are printed with the admin script.' );
		$this->assertSame( 'replace', wp_styles()->get_data( 'arkid-catalogue-link-look', 'rtl' ) );
	}

	public function test_the_settings_carry_nothing_of_the_look_and_create_dialogs(): void {
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$_GET['tab']     = 'integration';
		$_GET['section'] = 'arkid-catalogue-link';

		$this->enqueue_on( 'woocommerce_page_wc-settings', 'woocommerce_page_wc-settings' );
		unset( $_GET['tab'], $_GET['section'] );

		$this->assertTrue( wp_script_is( 'arkid-catalogue-link-admin', 'enqueued' ), 'The styles of the rows of the settings.' );
		$this->assertFalse( wp_script_is( 'arkid-catalogue-link-look', 'enqueued' ) );
		$this->assertFalse( wp_style_is( 'wp-components', 'enqueued' ) );
	}

	public function test_the_look_dialog_is_not_loaded_for_someone_who_may_not_change_viewers(): void {
		add_filter( 'arkid_catalogue_link_write_capability', static fn(): string => 'manage_options' );
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );

		$this->enqueue_on( 'woocommerce_page_arkid-viewers', 'woocommerce_page_arkid-viewers' );

		$this->assertTrue( wp_script_is( 'arkid-catalogue-link-admin', 'enqueued' ), 'They still see the list.' );
		$this->assertFalse( wp_script_is( 'arkid-catalogue-link-look', 'enqueued' ) );
		$this->assertFalse( wp_style_is( 'wp-components', 'enqueued' ) );
	}

	public function test_the_look_dialog_is_not_loaded_on_the_list_of_another_post_type(): void {
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$this->enqueue_on( 'edit-post', 'edit.php' );

		$this->assertFalse( wp_script_is( 'arkid-catalogue-link-look', 'enqueued' ) );
	}

	/**
	 * WordPress looks for the strings of a script in a JSON file named after the
	 * md5 of the script's path in the plugin; `wp i18n make-json` writes it for the
	 * path a string is cited at in the .po file, `build/admin-look.js`. If the
	 * entry moves, no translation is ever found, and nothing else says so.
	 */
	public function test_the_strings_of_the_look_dialog_are_found_by_the_md5_of_its_path(): void {
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->enqueue_on( 'woocommerce_page_arkid-viewers', 'woocommerce_page_arkid-viewers' );

		$script = wp_scripts()->registered['arkid-catalogue-link-look'];
		$this->assertSame( 'build/admin-look.js', substr( (string) $script->src, strlen( ARKID_CATALOGUE_LINK_URL ) ), 'The path that the file name of the translations is made of.' );
		$this->assertSame( 'arkid-catalogue-link', $script->textdomain );
		$this->assertSame(
			ARKID_CATALOGUE_LINK_PATH . 'languages',
			$script->translations_path,
			'A path of the plugin, so that its own files are found before WordPress.org\'s.'
		);

		$dir = trailingslashit( get_temp_dir() ) . 'arkid-look-' . wp_generate_password( 8, false );
		wp_mkdir_p( $dir );
		$file = $dir . '/arkid-catalogue-link-de_DE-' . md5( 'build/admin-look.js' ) . '.json';
		file_put_contents( // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A scratch file of the test.
			$file,
			(string) wp_json_encode(
				array(
					'translation-revision-date' => '2026-01-01 00:00+0000',
					'generator'                 => 'test',
					'domain'                    => 'messages',
					'locale_data'               => array(
						'messages' => array(
							''       => array(
								'domain'       => 'messages',
								'lang'         => 'de_DE',
								'plural-forms' => 'nplurals=2; plural=n != 1;',
							),
							'Saved.' => array( 'Gespeichert.' ),
						),
					),
				)
			)
		);

		// Where a merchant has it: a folder of the plugin below wp-content/plugins. The
		// checkout the tests run from may be anywhere.
		$script->src = content_url( 'plugins/arkid-catalogue-link/build/admin-look.js' ) . '?ver=1';

		switch_to_locale( 'de_DE' );
		$translations = load_script_textdomain( 'arkid-catalogue-link-look', 'arkid-catalogue-link', $dir );
		restore_current_locale();
		unlink( $file );
		rmdir( $dir );

		$this->assertIsString( $translations );
		$this->assertStringContainsString( 'Gespeichert.', $translations );
	}
}
