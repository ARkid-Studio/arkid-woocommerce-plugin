<?php
/**
 * The "Edit look" button: where a viewer's look is changed in wp-admin.
 *
 * One place for the places that have it (the viewers list, the product edit
 * screen and the Products list), so that they offer it to the same people and
 * give the script the same attributes. The button opens the dialog that
 * `src/admin/look/` mounts; nothing of it is in the page until then.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Admin;

use Arkid\CatalogueLink\Support\Capabilities;

defined( 'ABSPATH' ) || exit;

final class LookButton {

	public const CLASS_NAME = 'arkid-catalogue-link__edit-look';

	public static function label(): string {
		return __( 'Edit look', 'arkid-catalogue-link' );
	}

	/**
	 * The data attributes the script reads, escaped and without a leading space,
	 * or '' for a viewer without an id or for someone who may not change viewers.
	 *
	 * @param string $name Names the viewer in the dialog's title.
	 */
	public static function attributes( string $embed_id, string $name ): string {
		if ( '' === $embed_id || ! Capabilities::can_write() ) {
			return '';
		}

		return sprintf(
			'data-embed-id="%1$s" data-product-name="%2$s"',
			esc_attr( $embed_id ),
			esc_attr( $name )
		);
	}

	/**
	 * The whole button of a row, or '' when there is none to show.
	 *
	 * @param string $name Names the viewer, in the dialog's title and in the button's own name.
	 */
	public static function button( string $embed_id, string $name ): string {
		$attributes = self::attributes( $embed_id, $name );
		if ( '' === $attributes ) {
			return '';
		}

		return sprintf(
			'<button type="button" class="button-link %1$s" aria-haspopup="dialog" aria-label="%2$s" %3$s>%4$s</button>',
			esc_attr( self::CLASS_NAME ),
			esc_attr(
				sprintf(
					/* translators: %s: the name of a viewer */
					__( 'Edit look of %s', 'arkid-catalogue-link' ),
					$name
				)
			),
			$attributes,
			esc_html( self::label() )
		);
	}
}
