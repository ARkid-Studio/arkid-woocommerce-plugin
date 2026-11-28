<?php
/**
 * The tabs that join the Overview and the viewers list: two admin pages of
 * their own, so that every address that exists keeps meaning what it meant, and
 * one set of tabs on both, so that they read as one place.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Admin;

defined( 'ABSPATH' ) || exit;

final class PageTabs {

	/**
	 * The tabs as HTML.
	 *
	 * @param string $current The slug of the page that is open.
	 */
	public static function render( string $current ): string {
		$tabs = array(
			OverviewPage::MENU_SLUG => __( 'Overview', 'arkid-catalogue-link' ),
			ViewersPage::MENU_SLUG  => __( 'Viewers', 'arkid-catalogue-link' ),
		);

		$html = '';
		foreach ( $tabs as $slug => $label ) {
			$html .= sprintf(
				'<a href="%1$s" class="nav-tab%2$s"%3$s>%4$s</a>',
				esc_url( admin_url( 'admin.php?page=' . $slug ) ),
				$slug === $current ? ' nav-tab-active' : '',
				$slug === $current ? ' aria-current="page"' : '',
				esc_html( $label )
			);
		}

		return sprintf(
			'<nav class="nav-tab-wrapper wp-clearfix" aria-label="%1$s">%2$s</nav>',
			esc_attr__( 'ARkid screens', 'arkid-catalogue-link' ),
			$html
		);
	}

	/**
	 * @param string $current The slug of the page that is open.
	 */
	public static function print( string $current ): void {
		echo self::render( $current ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped piece by piece in render().
	}
}
