<?php
/**
 * Who may change what an ARkid viewer is linked to.
 *
 * One place for the capability of every write the plugin makes: to a product's
 * link (the product edit screen, the Products list and the REST routes they
 * use), to the look of a viewer, which is shared by every product that shows
 * it and so is not a write to any one product, and to the account itself: a new
 * viewer can count against its plan. A site that wants stricter
 * control (only administrators may link, say) changes it with one filter
 * instead of one per screen.
 *
 * | Action                               | Needs                                              |
 * | ------------------------------------ | -------------------------------------------------- |
 * | See the ARkid parts of the list      | `manage_woocommerce`                               |
 * | Search the viewers (picker)          | `manage_woocommerce`, or the write capability      |
 * | Preview a viewer                     | `manage_woocommerce`                               |
 * | Link, replace, unlink, set position  | the write capability, and `edit_post` on the product |
 * | Change a viewer's colours, background colours or environment | the write capability       |
 * | Create a viewer from the ARkid catalogue (it can count against the plan) | the write capability |
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Support;

defined( 'ABSPATH' ) || exit;

final class Capabilities {

	/** What may write, until a site says otherwise: the capability of a store manager. */
	public const DEFAULT_WRITE = 'manage_woocommerce';

	/**
	 * The capability that may link, replace and unlink viewers, and change how
	 * a viewer looks.
	 *
	 * A filter that answers anything but a capability name (a bug, or a callback
	 * meant for another hook) leaves nobody able to write, rather than everybody
	 * who could before: a stricter rule that failed must not become a looser one.
	 */
	public static function write(): string {
		/**
		 * Filters the capability that may link, replace and unlink ARkid viewers,
		 * change their colours, background colours and environment, and create new
		 * ones from the ARkid catalogue.
		 *
		 * To link a viewer the person also needs permission to edit the product
		 * itself.
		 *
		 * @param string $capability The capability. Default `manage_woocommerce`.
		 */
		return self::usable( apply_filters( 'arkid_catalogue_link_write_capability', self::DEFAULT_WRITE ) );
	}

	/**
	 * What a filter answered, as a capability name; 'do_not_allow', which nobody
	 * has, for anything that is none.
	 */
	private static function usable( mixed $answer ): string {
		return is_string( $answer ) && '' !== trim( $answer ) ? trim( $answer ) : 'do_not_allow';
	}

	/**
	 * Whether the current user may change the link of a product, or, with no
	 * product, may write at all.
	 *
	 * @param int $product_id The product, 0 for none in particular.
	 */
	public static function can_write( int $product_id = 0 ): bool {
		if ( ! current_user_can( self::write() ) ) {
			return false;
		}

		return 0 === $product_id || current_user_can( 'edit_post', $product_id );
	}

	/**
	 * Whether the current user may read the account's viewers, which the picker
	 * does: a store manager, or whoever may write.
	 */
	public static function can_read(): bool {
		return current_user_can( 'manage_woocommerce' ) || current_user_can( self::write() );
	}
}
