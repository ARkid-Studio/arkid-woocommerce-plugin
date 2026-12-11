<?php
/**
 * Typed read-only accessor over the plugin's settings option.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Settings;

defined( 'ABSPATH' ) || exit;

final class Options {

	public const POSITION_FIRST_IMAGE   = 'first_image';
	public const POSITION_LAST_IMAGE    = 'last_image';
	public const POSITION_ABOVE_PRODUCT = 'above_product';
	public const POSITION_BELOW_PRODUCT = 'below_product';
	public const POSITION_BUTTON_ONLY   = 'button_only';

	/**
	 * Nothing is placed automatically: the viewer shows where the ARkid product
	 * viewer block or the `[arkid_viewer]` shortcode is put. It is the way to use
	 * either without ever showing a viewer twice.
	 */
	public const POSITION_NONE = 'none';

	/** Position used when no per-product override is set. */
	public const DEFAULT_POSITION = self::POSITION_BELOW_PRODUCT;

	/** The trigger of "Button only" keeps its own outline, whatever the theme does to buttons. */
	public const BUTTON_STYLE_OUTLINE = 'outline';

	/** The trigger of "Button only" is a button of the theme: WooCommerce's and the block themes' button classes. */
	public const BUTTON_STYLE_THEME = 'theme';

	public const DEFAULT_BUTTON_STYLE = self::BUTTON_STYLE_OUTLINE;

	public const OPTION_KEY = 'woocommerce_arkid-catalogue-link_settings';

	/**
	 * Default text shown on the standalone "View in 3D" button.
	 *
	 * Localized: returned in the visitor's locale on the storefront,
	 * the admin's locale in settings UI. The merchant can override
	 * the value per store; their saved value is then used verbatim.
	 */
	public static function default_button_text(): string {
		return __( 'See in 3D & AR', 'arkid-catalogue-link' );
	}

	/**
	 * @return array<int, string>
	 */
	public static function positions(): array {
		return array(
			self::POSITION_FIRST_IMAGE,
			self::POSITION_LAST_IMAGE,
			self::POSITION_ABOVE_PRODUCT,
			self::POSITION_BELOW_PRODUCT,
			self::POSITION_BUTTON_ONLY,
			self::POSITION_NONE,
		);
	}

	/**
	 * @return array<int, string>
	 */
	public static function button_styles(): array {
		return array(
			self::BUTTON_STYLE_OUTLINE,
			self::BUTTON_STYLE_THEME,
		);
	}

	public function default_position(): string {
		$value = $this->raw( 'default_position' );
		return is_string( $value ) && in_array( $value, self::positions(), true )
			? $value
			: self::DEFAULT_POSITION;
	}

	/**
	 * Whether a position was saved, that is whether the settings were saved at
	 * least once, as against the default that applies until then.
	 */
	public function has_position(): bool {
		$value = $this->raw( 'default_position' );
		return is_string( $value ) && in_array( $value, self::positions(), true );
	}

	/**
	 * Whether the viewer waits for the visitor's marketing consent. On until the
	 * merchant turns it off: only a saved `no` turns it off, so a store that never
	 * saved the settings, or holds anything else, asks for consent.
	 */
	public function require_consent(): bool {
		return 'no' !== $this->raw( 'require_consent' );
	}

	/**
	 * Whether the address of a product page may be sent to ARkid, for a viewer that
	 * has no page address yet. Off until the merchant turns it on.
	 */
	public function fill_embedder_url(): bool {
		return 'yes' === $this->raw( 'fill_embedder_url' );
	}

	/**
	 * How the standalone button looks: `BUTTON_STYLE_*`. An unknown saved value is
	 * the default, the look every store had before there was a choice.
	 */
	public function button_style(): string {
		$value = $this->raw( 'button_style' );
		return is_string( $value ) && in_array( $value, self::button_styles(), true )
			? $value
			: self::DEFAULT_BUTTON_STYLE;
	}

	public function button_text(): string {
		$value = $this->raw( 'button_text' );
		$value = is_string( $value ) ? trim( $value ) : '';
		return '' !== $value ? $value : self::default_button_text();
	}

	/**
	 * @return mixed
	 */
	private function raw( string $key ) {
		$option = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $option ) ) {
			return null;
		}
		return $option[ $key ] ?? null;
	}
}
