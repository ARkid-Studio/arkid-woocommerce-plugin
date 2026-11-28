<?php
/**
 * The dialog of the Products list in which a viewer is linked to a product.
 *
 * One `<dialog>` per screen, empty of any product until "Link viewer" or "Change
 * viewer" opens it: `src/admin/link-dialog.js` fills in the product's name and
 * the viewer it starts with, and sends the choice to the plugin's REST route.
 * The picker is the same selectWoo picker the product edit screen has; its
 * dropdown is kept inside the dialog, because a dialog opened with `showModal()`
 * is in the browser's top layer and would hide a dropdown that sits on the page
 * under it. "Create new viewer" closes it and opens the dialog that creates a
 * viewer (`src/admin/create/`) for the same product, for the same reason.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Admin;

defined( 'ABSPATH' ) || exit;

final class LinkDialog {

	public const ID = 'arkid-catalogue-link-link-dialog';

	/**
	 * Print the dialog.
	 */
	public static function render(): void {
		$id = self::ID;
		?>
		<dialog id="<?php echo esc_attr( $id ); ?>" class="arkid-catalogue-link__admin-dialog arkid-catalogue-link__link-dialog" aria-labelledby="<?php echo esc_attr( $id ); ?>-title">
			<form class="arkid-catalogue-link__link-form" novalidate>
				<div class="arkid-catalogue-link__admin-dialog-header">
					<h2 id="<?php echo esc_attr( $id ); ?>-title" class="arkid-catalogue-link__admin-dialog-title" data-role="title"></h2>
					<button type="button" class="arkid-catalogue-link__admin-dialog-dismiss" data-role="dismiss">
						<span class="dashicons dashicons-no-alt" aria-hidden="true"></span>
						<span class="screen-reader-text"><?php esc_html_e( 'Close', 'arkid-catalogue-link' ); ?></span>
					</button>
				</div>
				<div class="arkid-catalogue-link__link-dialog-body">
					<p class="arkid-catalogue-link__brand-filter" hidden>
						<label for="<?php echo esc_attr( $id ); ?>-brand"><?php esc_html_e( 'Brand', 'arkid-catalogue-link' ); ?></label>
						<select id="<?php echo esc_attr( $id ); ?>-brand" class="arkid-catalogue-link__brand-select">
							<option value=""><?php esc_html_e( 'All brands', 'arkid-catalogue-link' ); ?></option>
						</select>
					</p>
					<p>
						<label for="<?php echo esc_attr( $id ); ?>-viewer"><?php esc_html_e( 'Viewer', 'arkid-catalogue-link' ); ?></label>
						<select
							id="<?php echo esc_attr( $id ); ?>-viewer"
							class="arkid-catalogue-link__embed-picker"
							data-placeholder="<?php esc_attr_e( 'Search viewers…', 'arkid-catalogue-link' ); ?>"
							data-rest-url="<?php echo esc_attr( rest_url( 'arkid-catalogue-link/v1/embeds' ) ); ?>"
							data-rest-nonce="<?php echo esc_attr( wp_create_nonce( 'wp_rest' ) ); ?>"
						></select>
					</p>
					<?php // The viewer is not in the list: make one. The dialog that does it takes this one's place. ?>
					<p class="arkid-catalogue-link__link-create description">
						<?php esc_html_e( 'Not in the list?', 'arkid-catalogue-link' ); ?>
						<button type="button" class="button-link" aria-haspopup="dialog" data-role="create"><?php esc_html_e( 'Create new viewer', 'arkid-catalogue-link' ); ?></button>
					</p>
					<?php // Announced as it changes: "Saving…" while the request runs. ?>
					<p class="arkid-catalogue-link__link-status" data-role="status" role="status" aria-live="polite"></p>
					<div class="notice notice-error inline arkid-catalogue-link__link-error" data-role="error" role="alert" hidden><p></p></div>
				</div>
				<div class="arkid-catalogue-link__admin-dialog-footer">
					<button type="button" class="button" data-role="cancel"><?php esc_html_e( 'Cancel', 'arkid-catalogue-link' ); ?></button>
					<button type="submit" class="button button-primary" data-role="confirm" disabled></button>
				</div>
			</form>
		</dialog>
		<?php
	}
}
