<?php
/**
 * Admin notices.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Admin;

use Arkid\CatalogueLink\Api\ClientFactory;

defined( 'ABSPATH' ) || exit;

class Notices {

	/** The `admin-post.php` action, and the nonce action, of "Don't show this again". */
	public const DISMISS_ACTION = 'arkid_catalogue_link_dismiss_key_notice';

	/** The user meta that holds that the person dismissed the notice. Removed on uninstall. */
	public const DISMISSED_META = 'arkid_catalogue_link_key_notice_dismissed';

	public function __construct( private readonly ClientFactory $api ) {}

	public function register(): void {
		add_action( 'admin_notices', array( $this, 'maybe_render_missing_key_notice' ) );
		add_action( 'admin_post_' . self::DISMISS_ACTION, array( $this, 'handle_dismiss' ) );
	}

	public function maybe_render_missing_key_notice(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		if ( $this->api->has_key() ) {
			return;
		}
		if ( ! $this->is_asked_for_here() ) {
			return;
		}
		if ( self::is_dismissed() ) {
			return;
		}

		printf(
			'<div class="notice notice-warning"><p><strong>%1$s</strong> %2$s</p><p><a href="%3$s">%4$s</a></p></div>',
			esc_html__( 'ARkid Catalogue Link', 'arkid-catalogue-link' ),
			wp_kses_post(
				sprintf(
					/* translators: %s: link to the place where the API key is entered */
					__( 'is enabled but no API key is set. %s', 'arkid-catalogue-link' ),
					'<a href="' . esc_url( ApiStatus::key_url() ) . '">' .
					esc_html__( 'Enter your API key', 'arkid-catalogue-link' ) .
					'</a>'
				)
			),
			esc_url( self::dismiss_url() ),
			esc_html__( 'Don\'t show this again', 'arkid-catalogue-link' )
		);
	}

	/**
	 * Whether the person looking has dismissed the notice.
	 */
	public static function is_dismissed(): bool {
		$dismissed = get_user_meta( get_current_user_id(), self::DISMISSED_META, true );

		return is_string( $dismissed ) && '' !== $dismissed;
	}

	/**
	 * The address of "Don't show this again": `admin-post.php`, with a nonce for
	 * the person it is shown to.
	 */
	public static function dismiss_url(): string {
		return wp_nonce_url( admin_url( 'admin-post.php?action=' . self::DISMISS_ACTION ), self::DISMISS_ACTION );
	}

	/**
	 * `admin-post.php`: dismiss the notice, then go back to the screen it was on.
	 */
	public function handle_dismiss(): void {
		wp_safe_redirect( $this->dismiss() );
		exit;
	}

	/**
	 * Dismiss the notice for the person who asked, for good, and say where to go
	 * back to.
	 *
	 * The request must carry the nonce of the link, so that no other page can
	 * make a browser dismiss it, and come from someone the notice is shown to.
	 * Either failing ends the request (`wp_die()`) and changes nothing.
	 */
	public function dismiss(): string {
		check_admin_referer( self::DISMISS_ACTION );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die(
				esc_html__( 'Sorry, you are not allowed to dismiss this notice.', 'arkid-catalogue-link' ),
				'',
				array( 'response' => 403 )
			);
		}

		update_user_meta( get_current_user_id(), self::DISMISSED_META, '1' );

		$back = wp_get_referer();

		return is_string( $back ) && '' !== $back ? $back : admin_url( 'plugins.php' );
	}

	/**
	 * Whether this is a screen to ask for the key on.
	 *
	 * Not on every screen of wp-admin: WordPress.org asks plugins not to put a
	 * notice on screens that have nothing to do with them, and to let it be
	 * dismissed. It is where the merchant has just switched the plugin on
	 * (Plugins) and where its column and its row actions are (the Products list),
	 * until the key is set or the person dismisses it. The other screens of ARkid,
	 * the settings and the product's own edit screen say it in their own content
	 * (`ApiStatus`), where it cannot be dismissed because they cannot work without it.
	 */
	private function is_asked_for_here(): bool {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( null === $screen ) {
			return false;
		}

		return in_array( $screen->id, array( 'plugins', 'edit-product' ), true );
	}
}
