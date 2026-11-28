<?php
/**
 * Admin asset enqueue.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Admin;

use Arkid\CatalogueLink\Frontend\IframeFactory;
use Arkid\CatalogueLink\Settings\IntegrationSettings;
use Arkid\CatalogueLink\Support\Capabilities;

defined( 'ABSPATH' ) || exit;

class Assets {

	private const HANDLE = 'arkid-catalogue-link-admin';

	/** The script and the style of the dialog that edits a viewer's look. */
	private const LOOK_HANDLE = 'arkid-catalogue-link-look';

	/**
	 * Whether the screen being built opens viewer previews, and so needs the dialog.
	 *
	 * @var bool
	 */
	private bool $needs_preview_dialog = false;

	/**
	 * Whether the screen being built has the row actions that open the link dialog.
	 *
	 * @var bool
	 */
	private bool $needs_link_dialog = false;

	public function __construct( private readonly IframeFactory $iframes ) {}

	public function register(): void {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'admin_footer', array( $this, 'print_preview_dialog' ) );
	}

	/**
	 * Print the preview dialog on the screens that open it. Empty until a button
	 * is clicked, so it costs a few elements, not a request.
	 */
	public function print_preview_dialog(): void {
		if ( $this->needs_preview_dialog ) {
			PreviewDialog::render();
		}
		if ( $this->needs_link_dialog ) {
			LinkDialog::render();
		}
	}

	public function enqueue( string $hook_suffix ): void {
		if ( ! $this->is_relevant_screen( $hook_suffix ) ) {
			return;
		}

		$script_path = 'build/index.js';
		$style_path  = 'build/index.css';
		$asset_path  = ARKID_CATALOGUE_LINK_PATH . 'build/index.asset.php';

		if ( ! file_exists( $asset_path ) ) {
			return;
		}

		/** @var array{dependencies: array<int, non-empty-string>, version: string} $asset */
		$asset = require $asset_path;

		$dependencies = array_unique(
			array_merge(
				$asset['dependencies'],
				array( 'jquery', 'select2', 'wc-enhanced-select', 'wp-a11y' )
			)
		);

		wp_enqueue_style( 'woocommerce_admin_styles' );

		wp_enqueue_style(
			self::HANDLE,
			ARKID_CATALOGUE_LINK_URL . $style_path,
			array(),
			file_exists( ARKID_CATALOGUE_LINK_PATH . $style_path )
				? (string) filemtime( ARKID_CATALOGUE_LINK_PATH . $style_path )
				: ARKID_CATALOGUE_LINK_VERSION
		);

		wp_enqueue_script(
			self::HANDLE,
			ARKID_CATALOGUE_LINK_URL . $script_path,
			array_values( $dependencies ),
			$asset['version'],
			true
		);

		$this->needs_preview_dialog = $this->is_preview_screen( $hook_suffix );
		$this->needs_link_dialog    = 'edit.php' === $hook_suffix && ProductListActions::is_active();

		wp_localize_script( self::HANDLE, 'arkidCatalogueLinkAdmin', $this->script_data() );

		$this->enqueue_look( $hook_suffix );
	}

	/**
	 * The dialogs that edit a viewer's look and create a viewer: a React script of
	 * its own, with the stylesheet of the components it is made of.
	 *
	 * Only on the screens that have an "Edit look" or a "Create new viewer" button,
	 * and only for someone who may change viewers. Every other screen of wp-admin,
	 * and the settings of the plugin itself, carry nothing of it. The dialogs are
	 * not mounted until a button is clicked, so the page only pays for the files.
	 */
	private function enqueue_look( string $hook_suffix ): void {
		if ( ! $this->has_look_button( $hook_suffix ) || ! Capabilities::can_write() ) {
			return;
		}

		$asset_path = ARKID_CATALOGUE_LINK_PATH . 'build/admin-look.asset.php';
		if ( ! file_exists( $asset_path ) ) {
			return;
		}

		/** @var array{dependencies: array<int, non-empty-string>, version: string} $asset */
		$asset = require $asset_path;

		// WordPress registers it with the block editor's packages; `wp-components`
		// is not on a classic screen unless something asks for it.
		wp_enqueue_style( 'wp-components' );

		wp_enqueue_style(
			self::LOOK_HANDLE,
			ARKID_CATALOGUE_LINK_URL . 'build/admin-look.css',
			array( 'wp-components' ),
			$asset['version']
		);
		wp_style_add_data( self::LOOK_HANDLE, 'rtl', 'replace' );

		wp_enqueue_script(
			self::LOOK_HANDLE,
			ARKID_CATALOGUE_LINK_URL . 'build/admin-look.js',
			// The admin script first: it prints the settings the dialog reads.
			array_values( array_unique( array_merge( $asset['dependencies'], array( self::HANDLE ) ) ) ),
			$asset['version'],
			true
		);

		// The strings of a script that WordPress loads come from a JSON file of its
		// own, named after the md5 of the script's path in the plugin
		// (`build/admin-look.js`), which `wp i18n make-json` writes for every .po file
		// that cites that path. Moving the entry breaks that name, and with it the
		// translations: `AssetsTest` checks it.
		wp_set_script_translations( self::LOOK_HANDLE, 'arkid-catalogue-link', ARKID_CATALOGUE_LINK_PATH . 'languages' );
	}

	/**
	 * The screens with an "Edit look" or a "Create new viewer" button: the viewers
	 * list, the Overview, the Products list and the product edit screen.
	 */
	private function has_look_button( string $hook_suffix ): bool {
		if ( 'woocommerce_page_' . ViewersPage::MENU_SLUG === $hook_suffix || 'woocommerce_page_' . OverviewPage::MENU_SLUG === $hook_suffix ) {
			return true;
		}

		if ( $this->is_products_list( $hook_suffix ) ) {
			return true;
		}

		if ( in_array( $hook_suffix, array( 'post.php', 'post-new.php' ), true ) ) {
			$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

			return null !== $screen && 'product' === $screen->post_type;
		}

		return false;
	}

	/**
	 * What the admin script is told: where the picker's REST route is, the nonce
	 * for it, the hosts a viewer may be loaded from, and its translated strings.
	 *
	 * @return array<string, mixed>
	 */
	public function script_data(): array {
		return array(
			'restUrl'      => esc_url_raw( rest_url( 'arkid-catalogue-link/v1/embeds' ) ),
			'brandsUrl'    => esc_url_raw( rest_url( 'arkid-catalogue-link/v1/brands' ) ),
			'productsUrl'  => esc_url_raw( rest_url( 'arkid-catalogue-link/v1/products' ) ),
			'nonce'        => wp_create_nonce( 'wp_rest' ),
			// Where a script gets a new REST nonce once its own has expired, which
			// WordPress's own scripts do too (`wp.apiFetch.nonceEndpoint`).
			'nonceUrl'     => esc_url_raw( admin_url( 'admin-ajax.php?action=rest-nonce' ) ),
			// Seconds a nonce is certain to be honoured. The script renews its own
			// before then, so that a save made as the page is left, which cannot wait
			// for a renewal, does not meet an expired one.
			'nonceTtl'     => self::nonce_ttl(),
			// Whether the person may change viewers: the dots the script draws are
			// buttons only then. The routes check it again.
			'canWrite'     => Capabilities::can_write(),
			// The one list the server checks viewer addresses against; the preview
			// checks the same, so the two cannot disagree.
			'allowedHosts' => $this->iframes->allowed_hosts(),
			'i18n'         => array(
				'searchPlaceholder'      => __( 'Search viewers…', 'arkid-catalogue-link' ),
				'reveal'                 => __( 'Reveal', 'arkid-catalogue-link' ),
				'hide'                   => __( 'Hide', 'arkid-catalogue-link' ),
				'noResults'              => __( 'No viewers found.', 'arkid-catalogue-link' ),
				'searching'              => __( 'Searching…', 'arkid-catalogue-link' ),
				'loadError'              => __( 'Could not load viewers.', 'arkid-catalogue-link' ),
				/* translators: %s: product name */
				'viewerFrameTitle'       => __( '%s 3D viewer', 'arkid-catalogue-link' ),
				'viewerFrameTitleNoName' => __( '3D viewer', 'arkid-catalogue-link' ),
				/* translators: %s: colour name */
				'colorShown'             => __( '%s: shown', 'arkid-catalogue-link' ),
				/* translators: %s: colour name */
				'colorHidden'            => __( '%s: hidden', 'arkid-catalogue-link' ),
				'colorShownAction'       => ColorDots::action_label( '%s', true ),
				'colorHiddenAction'      => ColorDots::action_label( '%s', false ),
				'colorsGroup'            => ColorDots::group_label( '' ),
				'colorsGroupNamed'       => ColorDots::group_label( '%s' ),
				'colorsSaved'            => __( 'Colours saved.', 'arkid-catalogue-link' ),
				'colorsSaveFailed'       => __( 'The colours could not be saved, so they are back as they were.', 'arkid-catalogue-link' ),
				'lastColor'              => __( 'A viewer has to show at least one colour.', 'arkid-catalogue-link' ),
				'suggested'              => __( 'Suggested', 'arkid-catalogue-link' ),
				// The Products list's row actions, the dialog and the notices.
				'linkViewer'             => ProductListActions::link_label( false ),
				'changeViewer'           => ProductListActions::link_label( true ),
				'unlinkViewer'           => __( 'Unlink viewer', 'arkid-catalogue-link' ),
				'linkTitle'              => ProductListActions::link_title( false, '%s' ),
				'changeTitle'            => ProductListActions::link_title( true, '%s' ),
				'unlinkTitle'            => ProductListActions::unlink_title( '%s' ),
				'saving'                 => __( 'Saving…', 'arkid-catalogue-link' ),
				/* translators: %s: product name */
				'linked'                 => __( 'Viewer linked to “%s”.', 'arkid-catalogue-link' ),
				/* translators: %s: product name */
				'linkedNotSynced'        => __( 'Viewer linked to “%s”, but ARkid could not be reached to check it. The product page shows it once it has synced.', 'arkid-catalogue-link' ),
				/* translators: %s: product name */
				'linkedMissing'          => __( 'Viewer linked to “%s”, but it no longer exists in your ARkid account, so the product page shows nothing.', 'arkid-catalogue-link' ),
				/* translators: %s: product name */
				'unlinked'               => __( 'Viewer unlinked from “%s”.', 'arkid-catalogue-link' ),
				/* translators: %s: product name */
				'undone'                 => __( 'The change to “%s” was undone.', 'arkid-catalogue-link' ),
				'undo'                   => __( 'Undo', 'arkid-catalogue-link' ),
				'dismissNotice'          => __( 'Dismiss this notice.', 'arkid-catalogue-link' ),
				/* translators: %s: product name */
				'createdLinked'          => __( 'Viewer created and linked to “%s”.', 'arkid-catalogue-link' ),
				'linkFailed'             => __( 'The viewer could not be linked.', 'arkid-catalogue-link' ),
				'unlinkFailed'           => __( 'The viewer could not be unlinked.', 'arkid-catalogue-link' ),
				'undoFailed'             => __( 'The change could not be undone.', 'arkid-catalogue-link' ),
				// The Overview's trend chart.
				/* translators: %s: what the chart shows, for example "Interactions" */
				'showingSeries'          => __( 'Showing %s.', 'arkid-catalogue-link' ),
			),
		);
	}

	/**
	 * How long a REST nonce is certain to be valid, in seconds.
	 *
	 * WordPress honours a nonce for between half of its `nonce_life` and the whole
	 * of it (a day by default), because it counts in ticks of half that life and
	 * accepts the current tick and the one before. Half is what a script can rely
	 * on. Zero, for a filter that returns something else, tells the script to leave
	 * the renewal to the refusal.
	 */
	private static function nonce_ttl(): int {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own filter, asked what WordPress asks when it checks a `wp_rest` nonce (`wp_nonce_tick()`); the plugin does not add a hook of its own.
		$life = apply_filters( 'nonce_life', DAY_IN_SECONDS, 'wp_rest' );

		return is_numeric( $life ) ? max( 0, intdiv( (int) $life, 2 ) ) : 0;
	}

	/**
	 * The screens with a "Preview" button: the Overview, the viewers list, the
	 * product edit screen and the Products list.
	 */
	private function is_preview_screen( string $hook_suffix ): bool {
		if ( self::is_arkid_page( $hook_suffix ) ) {
			return true;
		}

		if ( $this->is_products_list( $hook_suffix ) ) {
			return true;
		}

		if ( in_array( $hook_suffix, array( 'post.php', 'post-new.php' ), true ) ) {
			$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

			return null !== $screen && 'product' === $screen->post_type;
		}

		return false;
	}

	/**
	 * The Overview and the viewers list: both have viewers to preview and both
	 * have a script of their own to run.
	 */
	private static function is_arkid_page( string $hook_suffix ): bool {
		return in_array(
			$hook_suffix,
			array(
				'woocommerce_page_' . OverviewPage::MENU_SLUG,
				'woocommerce_page_' . ViewersPage::MENU_SLUG,
			),
			true
		);
	}

	/**
	 * The Products list, for the people who see the ARkid column on it.
	 */
	private function is_products_list( string $hook_suffix ): bool {
		return 'edit.php' === $hook_suffix
			&& ProductListFilter::is_products_list()
			&& current_user_can( 'manage_woocommerce' );
	}

	private function is_relevant_screen( string $hook_suffix ): bool {
		// The Products list: the column's styles and its preview button.
		if ( $this->is_products_list( $hook_suffix ) ) {
			return true;
		}

		// Product edit screens.
		if ( in_array( $hook_suffix, array( 'post.php', 'post-new.php' ), true ) ) {
			$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
			if ( null !== $screen && 'product' === $screen->post_type ) {
				return true;
			}
		}

		// The Overview and the viewers list.
		if ( self::is_arkid_page( $hook_suffix ) ) {
			return true;
		}

		// WC settings → Integration → ARkid (for the reveal toggle).
		if ( 'woocommerce_page_wc-settings' === $hook_suffix ) {
			// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only screen detection.
			$tab     = isset( $_GET['tab'] ) && is_string( $_GET['tab'] )
				? sanitize_text_field( wp_unslash( $_GET['tab'] ) )
				: '';
			$section = isset( $_GET['section'] ) && is_string( $_GET['section'] )
				? sanitize_text_field( wp_unslash( $_GET['section'] ) )
				: '';
			// phpcs:enable WordPress.Security.NonceVerification.Recommended
			if ( 'integration' === $tab && IntegrationSettings::ID === $section ) {
				return true;
			}
		}

		return false;
	}
}
