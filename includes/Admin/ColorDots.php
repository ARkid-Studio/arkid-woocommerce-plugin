<?php
/**
 * The colours of a viewer, as a row of dots.
 *
 * One dot per colour of the product, in display order. A colour the viewer
 * shows is a filled dot; one it does not show keeps its own colour but is struck
 * through. Each dot says its state in words as well, so the state is never carried
 * by colour or by the stripe alone.
 *
 * For someone who may change the viewer the dots are buttons: pressed is shown,
 * not pressed is hidden. `src/admin/dots-editor.js` saves the clicks. Everyone
 * else gets pictures that say the same.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Admin;

use Arkid\CatalogueLink\Api\EmbedDto;

defined( 'ABSPATH' ) || exit;

final class ColorDots {

	/**
	 * The dots of a viewer, or '' when its product has no colours.
	 *
	 * The result is HTML, escaped here.
	 *
	 * @param EmbedDto $embed     The viewer.
	 * @param bool     $may_write Whether the current user may change viewers (`Support\Capabilities`). The dots are buttons only if the API key may change this viewer as well.
	 */
	public static function render( EmbedDto $embed, bool $may_write = false ): string {
		return self::render_colors( $embed->all_colors, $embed->embed_id, $may_write && $embed->can_edit, trim( $embed->brand_name . ' ' . $embed->product_name ) );
	}

	/**
	 * @param array<int, array{variant_id: string, name: string, rgb: string, enabled: bool}> $colors
	 * @param string $embed_id    The viewer the dots belong to: every row of dots for it on a page changes together.
	 * @param bool   $interactive Whether the dots are buttons. They are not without the id of the viewer and of each colour, which a save needs.
	 * @param string $name        Names the viewer, so that the row of buttons is told apart from the others on the page.
	 */
	public static function render_colors( array $colors, string $embed_id = '', bool $interactive = false, string $name = '' ): string {
		if ( array() === $colors ) {
			return '';
		}

		$interactive = $interactive && '' !== $embed_id && array() === array_filter( $colors, static fn( array $color ): bool => '' === $color['variant_id'] );

		$dots = '';
		foreach ( $colors as $color ) {
			$rgb   = self::css_color( $color['rgb'] );
			$style = '' === $rgb ? '' : ' style="--arkid-dot:' . esc_attr( $rgb ) . '"';
			$class = 'arkid-catalogue-link__dot' . ( $color['enabled'] ? '' : ' is-hidden' );
			$state = $color['enabled'] ? 'shown' : 'hidden';

			if ( $interactive ) {
				// A button has its name, the colour's, and says on or off with aria-pressed.
				$dots .= sprintf(
					'<button type="button" class="%1$s" data-interactive data-state="%2$s" data-variant-id="%3$s" data-name="%4$s" aria-pressed="%5$s" aria-label="%4$s" title="%6$s"%7$s></button>',
					esc_attr( $class ),
					esc_attr( $state ),
					esc_attr( $color['variant_id'] ),
					esc_attr( $color['name'] ),
					$color['enabled'] ? 'true' : 'false',
					esc_attr( self::action_label( $color['name'], $color['enabled'] ) ),
					$style
				);
				continue;
			}

			$label = self::label( $color['name'], $color['enabled'] );
			$dots .= sprintf(
				'<span class="%1$s" role="img" data-state="%2$s" data-variant-id="%3$s" data-name="%4$s"%5$s title="%6$s" aria-label="%6$s"></span>',
				esc_attr( $class ),
				esc_attr( $state ),
				esc_attr( $color['variant_id'] ),
				esc_attr( $color['name'] ),
				$style,
				esc_attr( $label )
			);
		}

		return sprintf(
			'<span class="arkid-catalogue-link__dots"%1$s%2$s>%3$s</span>',
			'' === $embed_id ? '' : ' data-embed-id="' . esc_attr( $embed_id ) . '"',
			$interactive ? ' role="group" aria-label="' . esc_attr( self::group_label( $name ) ) . '"' : '',
			$dots
		);
	}

	/**
	 * What a row of dots that are buttons is called: "Colours of Felix Tower", or
	 * "Colours" without a name.
	 */
	public static function group_label( string $name ): string {
		if ( '' === $name ) {
			return __( 'Colours', 'arkid-catalogue-link' );
		}

		/* translators: %s: the name of a viewer */
		return sprintf( __( 'Colours of %s', 'arkid-catalogue-link' ), $name );
	}

	/**
	 * What a dot says about its colour, for the tooltip and the screen reader.
	 */
	public static function label( string $name, bool $shown ): string {
		if ( $shown ) {
			/* translators: %s: colour name */
			return sprintf( __( '%s: shown', 'arkid-catalogue-link' ), $name );
		}

		/* translators: %s: colour name */
		return sprintf( __( '%s: hidden', 'arkid-catalogue-link' ), $name );
	}

	/**
	 * What a dot that is a button says, for the tooltip: its state and what a
	 * click does.
	 */
	public static function action_label( string $name, bool $shown ): string {
		if ( $shown ) {
			/* translators: %s: colour name */
			return sprintf( __( '%s: shown. Click to hide it.', 'arkid-catalogue-link' ), $name );
		}

		/* translators: %s: colour name */
		return sprintf( __( '%s: hidden. Click to show it.', 'arkid-catalogue-link' ), $name );
	}

	/**
	 * A colour that is safe to put in a style attribute, or '' for anything else.
	 *
	 * ARkid sends `#rrggbb`. Nothing but a hex colour is accepted, so a value
	 * cannot carry a second declaration or a URL into the style.
	 */
	public static function css_color( string $rgb ): string {
		$rgb = trim( $rgb );

		return 1 === preg_match( '/^#(?:[0-9a-f]{3}|[0-9a-f]{6})$/Di', $rgb ) ? strtolower( $rgb ) : '';
	}
}
