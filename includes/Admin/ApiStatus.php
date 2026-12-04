<?php
/**
 * The one notice every ARkid screen shows when ARkid cannot be asked: the
 * viewers list, the Overview, the Products list and the product's meta box.
 *
 * A key that is missing or rejected is the one problem the merchant can fix
 * from the screen they are on, so it says so in the same words and with the same
 * ways out everywhere: the settings, where to find the key, and ARkid's support.
 * A failure that is not about the key (no connection, a 5xx) is a plain warning
 * with the reason ARkid's API gave.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Admin;

use Arkid\CatalogueLink\Api\AuthException;
use Arkid\CatalogueLink\Settings\IntegrationSettings;

defined( 'ABSPATH' ) || exit;

final class ApiStatus {

	/** No API key is saved. */
	public const MISSING = 'missing';

	/** ARkid did not accept the saved key. */
	public const REJECTED = 'rejected';

	/** ARkid could not be reached, or answered with something that is not about the key. */
	public const UNREACHABLE = 'unreachable';

	/** Where the notice stands: in a page's own content, in a narrow box, or among the admin notices. */
	public const IN_PAGE       = 'page';
	public const COMPACT       = 'compact';
	public const ADMIN_NOTICES = 'notices';

	public const SUPPORT_EMAIL = 'support@arkid.app';

	/** Where a merchant finds their key. */
	public const KEY_URL = 'https://catalogue.arkid.app/settings/developer';

	/** ARkid's own app, where a merchant manages their account. */
	public const CATALOGUE_URL = 'https://catalogue.arkid.app/';

	/**
	 * What a failed request says about the key.
	 */
	public static function kind_of( \Throwable $failure ): string {
		return $failure instanceof AuthException ? self::REJECTED : self::UNREACHABLE;
	}

	/**
	 * WooCommerce → Settings → Integration → ARkid Catalogue Link.
	 */
	public static function settings_url(): string {
		return admin_url( 'admin.php?page=wc-settings&tab=integration&section=' . IntegrationSettings::ID );
	}

	/**
	 * Settings → Connectors, where WordPress keeps the API key.
	 */
	public static function connectors_url(): string {
		return admin_url( 'options-connectors.php' );
	}

	/**
	 * Where a key is put right: Connectors for whoever may open it, which is an
	 * administrator, and for a store manager the integration settings, which say
	 * where the key is kept and who can change it.
	 */
	public static function key_url(): string {
		return current_user_can( 'manage_options' ) ? self::connectors_url() : self::settings_url();
	}

	/**
	 * The notice, as HTML.
	 *
	 * The ways out are links to the settings, which only a store manager may open,
	 * so someone who may not get the words without them.
	 *
	 * `inline` keeps WordPress's script from moving the notice to the top of the
	 * page, which it does to every other notice it finds in `.wrap`.
	 *
	 * @param string $kind   `MISSING`, `REJECTED` or `UNREACHABLE`.
	 * @param string $detail What ARkid's API said, for `UNREACHABLE`, or a line to add after the message. Escaped here.
	 * @param string $style  `IN_PAGE`, `COMPACT` (a narrow place: the product's meta box) or `ADMIN_NOTICES` (printed on `admin_notices`, where WordPress places it).
	 */
	public static function render( string $kind, string $detail = '', string $style = self::IN_PAGE ): string {
		// No key yet is a first step and not a failure.
		$class = self::MISSING === $kind ? 'notice-warning' : 'notice-error';

		[ $heading, $message ] = match ( $kind ) {
			self::MISSING  => array(
				__( 'Connect your ARkid account', 'arkid-catalogue-link' ),
				__( 'No API key is saved yet, so ARkid cannot be asked for your viewers.', 'arkid-catalogue-link' ),
			),
			self::REJECTED => array(
				__( 'Check your API key', 'arkid-catalogue-link' ),
				__( 'The API key was rejected. Check it under Settings → Connectors.', 'arkid-catalogue-link' ),
			),
			default        => array(
				__( 'ARkid could not be reached', 'arkid-catalogue-link' ),
				'' === $detail
					? __( 'ARkid did not answer. Reload the page to try again.', 'arkid-catalogue-link' )
					: sprintf(
						/* translators: %s: error message */
						__( 'Could not reach the ARkid API: %s', 'arkid-catalogue-link' ),
						$detail
					),
			),
		};

		$extra = self::UNREACHABLE === $kind ? '' : $detail;

		$html = sprintf(
			'<div class="notice %1$s%2$s arkid-catalogue-link__api-status%3$s" data-status="%4$s"><p class="arkid-catalogue-link__api-status-text"><strong>%5$s</strong></p><p class="arkid-catalogue-link__api-status-text">%6$s</p>',
			esc_attr( $class ),
			self::ADMIN_NOTICES === $style ? '' : ' inline',
			self::COMPACT === $style ? ' arkid-catalogue-link__api-status--compact' : '',
			esc_attr( $kind ),
			esc_html( $heading ),
			esc_html( $message )
		);
		if ( '' !== $extra ) {
			$html .= '<p class="arkid-catalogue-link__api-status-text">' . esc_html( $extra ) . '</p>';
		}

		return $html . self::actions( $kind ) . '</div>';
	}

	/**
	 * Print the notice.
	 *
	 * @param string $kind   See `render()`.
	 * @param string $detail See `render()`.
	 * @param string $style  See `render()`.
	 */
	public static function print( string $kind, string $detail = '', string $style = self::IN_PAGE ): void {
		echo self::render( $kind, $detail, $style ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped piece by piece in render().
	}

	/**
	 * The row of ways out, or '' when the person has none to use.
	 */
	private static function actions( string $kind ): string {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return '';
		}

		$links = array();
		if ( self::UNREACHABLE !== $kind ) {
			$links[] = sprintf(
				'<a class="button button-primary" href="%s">%s</a>',
				esc_url( self::key_url() ),
				current_user_can( 'manage_options' ) ? esc_html__( 'Open Connectors', 'arkid-catalogue-link' ) : esc_html__( 'Open settings', 'arkid-catalogue-link' )
			);
			$links[] = sprintf(
				'<a class="button" href="%1$s" target="_blank" rel="noopener">%2$s<span class="screen-reader-text"> %3$s</span></a>',
				esc_url( self::KEY_URL ),
				esc_html__( 'Get your API key', 'arkid-catalogue-link' ),
				esc_html__( '(opens in a new tab)', 'arkid-catalogue-link' )
			);
		}
		$links[] = sprintf(
			'<a href="mailto:%1$s">%2$s</a>',
			esc_attr( self::SUPPORT_EMAIL ),
			esc_html__( 'Contact ARkid support', 'arkid-catalogue-link' )
		);

		return '<p class="arkid-catalogue-link__api-status-actions">' . implode( ' ', $links ) . '</p>';
	}
}
