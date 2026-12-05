<?php
/**
 * The button that opens the dialog that creates a viewer from the ARkid catalogue.
 *
 * One place for the places that have it (the viewer list and the Overview, which
 * make a viewer for no product in particular, and the product edit screen, which
 * makes one for its product), so that they offer it to the same people and give
 * the script the same attributes. The dialog is mounted by `src/admin/create/`
 * when the button is pressed; nothing of it is in the page until then. The
 * Products list's own dialog has its button in `LinkDialog`.
 *
 * Creating a viewer can count against the plan of the ARkid account, which is why
 * who sees the button is who may write at all (`Support\Capabilities`).
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Admin;

use Arkid\CatalogueLink\Support\Capabilities;

defined( 'ABSPATH' ) || exit;

final class CreateButton {

	public const CLASS_NAME = 'arkid-catalogue-link__create-viewer';

	/** A viewer that no product asked for: the viewer list reloads once one was made. */
	public const MODE_NONE = 'none';

	/** A viewer for the product being edited, chosen in its picker and linked when the product is saved. */
	public const MODE_METABOX = 'metabox';

	/**
	 * The whole button, or '' for someone who may not create viewers.
	 *
	 * @param string $label        What it says.
	 * @param string $mode         `MODE_NONE` or `MODE_METABOX`.
	 * @param string $class_names  What it is dressed as, for example `page-title-action`.
	 * @param int    $product_id   The product the viewer is for, 0 for none.
	 * @param string $product_name Names the product in the dialog's title.
	 */
	public static function button( string $label, string $mode, string $class_names, int $product_id = 0, string $product_name = '' ): string {
		if ( ! Capabilities::can_write() ) {
			return '';
		}

		$attributes = sprintf( 'data-mode="%s"', esc_attr( $mode ) );
		if ( self::MODE_NONE === $mode ) {
			$attributes .= ' data-after="reload"';
		}
		if ( $product_id > 0 ) {
			$attributes .= sprintf( ' data-product-id="%1$d" data-product-name="%2$s"', $product_id, esc_attr( $product_name ) );
		}

		return sprintf(
			'<button type="button" class="%1$s %2$s" aria-haspopup="dialog" %3$s>%4$s</button>',
			esc_attr( self::CLASS_NAME ),
			esc_attr( $class_names ),
			$attributes,
			esc_html( $label )
		);
	}
}
