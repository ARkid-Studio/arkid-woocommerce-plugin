<?php
/**
 * Admin notices.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Admin;

use Arkid\CatalogueLink\Settings\IntegrationSettings;
use Arkid\CatalogueLink\Settings\Options;

defined( 'ABSPATH' ) || exit;

class Notices {

	public function __construct( private readonly Options $options ) {}

	public function register(): void {
		add_action( 'admin_notices', array( $this, 'maybe_render_missing_key_notice' ) );
	}

	public function maybe_render_missing_key_notice(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		if ( '' !== $this->options->api_key() ) {
			return;
		}
		if ( ! $this->is_asked_for_here() ) {
			return;
		}

		$settings_url = admin_url(
			'admin.php?page=wc-settings&tab=integration&section=' . IntegrationSettings::ID
		);

		printf(
			'<div class="notice notice-warning"><p><strong>%s</strong> %s</p></div>',
			esc_html__( 'ARkid Catalogue Link', 'arkid-catalogue-link' ),
			wp_kses_post(
				sprintf(
					/* translators: %s: settings page link */
					__( 'is enabled but no API key is set. %s', 'arkid-catalogue-link' ),
					'<a href="' . esc_url( $settings_url ) . '">' .
					esc_html__( 'Enter your API key', 'arkid-catalogue-link' ) .
					'</a>'
				)
			)
		);
	}

	/**
	 * Whether this is a screen to ask for the key on.
	 *
	 * Not on every screen of wp-admin: a notice that cannot be dismissed is a
	 * nag, and WordPress.org asks plugins not to put one on screens that have
	 * nothing to do with them. It is where the merchant has just switched the
	 * plugin on (Plugins) and where its column and its row actions are (the
	 * Products list). The other screens of ARkid, the settings and the product's
	 * own edit screen print a notice of their own (`ApiStatus`).
	 */
	private function is_asked_for_here(): bool {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( null === $screen ) {
			return false;
		}

		return in_array( $screen->id, array( 'plugins', 'edit-product' ), true );
	}
}
