<?php
/**
 * The row actions of the Products list: link, change and unlink a viewer.
 *
 * "Link viewer" (or "Change viewer", for a product that has one) opens the
 * dialog of `Admin\LinkDialog`; "Unlink viewer" takes the viewer off at once and
 * says so with an undo. Both are buttons that the script of the list reads, and
 * both end in a POST to the plugin's REST routes with the REST nonce: nothing
 * here changes anything by being followed as a link.
 *
 * They show to store managers whom `Support\Capabilities` lets write the link of
 * that product, in the rows of the Products list (and of a row that Quick Edit
 * builds again). The product's viewer, and the viewer its name matches, are read
 * from the account the page already reads for its column.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Admin;

use Arkid\CatalogueLink\Links\AccountData;
use Arkid\CatalogueLink\Links\ProductScan;
use Arkid\CatalogueLink\PostMeta;
use Arkid\CatalogueLink\Support\Capabilities;

defined( 'ABSPATH' ) || exit;

final class ProductListActions {

	/** The key of the row action: its class in the list's markup. */
	public const ACTION = 'arkid';

	public function __construct( private readonly AccountData $account ) {}

	public function register(): void {
		add_filter( 'post_row_actions', array( $this, 'add_actions' ), 10, 2 );
	}

	/**
	 * Whether the Products list being built carries the row actions, and so needs
	 * the dialog and the script, for this person: they see the list's ARkid column
	 * and may write.
	 */
	public static function is_active(): bool {
		return ProductListFilter::is_products_list() && current_user_can( 'manage_woocommerce' ) && Capabilities::can_write();
	}

	/**
	 * Add the actions to a product's row.
	 *
	 * @param mixed $actions The row's actions, by class.
	 * @param mixed $post    The product.
	 *
	 * @return mixed
	 */
	public function add_actions( $actions, $post ) {
		if ( ! is_array( $actions ) || ! $post instanceof \WP_Post || PostMeta::POST_TYPE !== $post->post_type || 'trash' === $post->post_status ) {
			return $actions;
		}
		// Not tied to the screen: Quick Edit builds a product's row again in an Ajax
		// request that has none, and the row must keep its actions. The filter is
		// only ever applied to the rows of a list of posts.
		if ( ! current_user_can( 'manage_woocommerce' ) || ! Capabilities::can_write( $post->ID ) ) {
			return $actions;
		}

		$html = $this->buttons( $post );
		if ( '' !== $html ) {
			$actions[ self::ACTION ] = $html;
		}

		return $actions;
	}

	/**
	 * The buttons of one product's row.
	 *
	 * The unlink button is always there, hidden for a product without a viewer,
	 * so that the script shows it when one is linked from the list without having
	 * to build it, with the separator the list puts between actions inside it.
	 */
	private function buttons( \WP_Post $post ): string {
		$embed_id = PostMeta::embed_id( $post->ID );
		$linked   = '' !== $embed_id;
		$title    = ProductScan::title( $post->post_title );

		// Without a key there is nothing to choose from; a viewer can still be taken off.
		if ( ! $linked && ! $this->account->is_configured() ) {
			return '';
		}

		$html = '';
		if ( $this->account->is_configured() ) {
			$html .= sprintf(
				'<button type="button" class="button-link arkid-catalogue-link__link-action" aria-haspopup="dialog" aria-label="%1$s" data-product-id="%2$d" data-product-title="%3$s" data-embed-id="%4$s" data-embed-label="%5$s" data-suggested-id="%6$s" data-suggested-label="%7$s">%8$s</button>',
				esc_attr( self::link_title( $linked, $title ) ),
				$post->ID,
				esc_attr( $title ),
				esc_attr( $embed_id ),
				esc_attr( $linked ? $this->label_of( $embed_id ) : '' ),
				esc_attr( $linked ? '' : $this->suggested_id( $post->ID ) ),
				esc_attr( $linked ? '' : $this->suggested_label( $post->ID ) ),
				esc_html( self::link_label( $linked ) )
			);
		}

		$html .= sprintf(
			'<span class="arkid-catalogue-link__unlink-wrap"%1$s>%2$s<button type="button" class="button-link arkid-catalogue-link__unlink-action" aria-label="%3$s" data-product-id="%4$d" data-product-title="%5$s">%6$s</button></span>',
			$linked ? '' : ' hidden',
			'' === $html ? '' : ' | ',
			esc_attr( self::unlink_title( $title ) ),
			$post->ID,
			esc_attr( $title ),
			esc_html__( 'Unlink viewer', 'arkid-catalogue-link' )
		);

		return $html;
	}

	/**
	 * What the link button says: the same words the script uses when it changes
	 * them after an action.
	 */
	public static function link_label( bool $linked ): string {
		return $linked ? __( 'Change viewer', 'arkid-catalogue-link' ) : __( 'Link viewer', 'arkid-catalogue-link' );
	}

	/**
	 * What the link button is called for a screen reader, and what the dialog is
	 * headed with: the product, so that the rows can be told apart. The words the
	 * button shows (`link_label()`) come first and whole, because an accessible
	 * name has to contain its visible label (WCAG 2.5.3).
	 */
	public static function link_title( bool $linked, string $title ): string {
		if ( $linked ) {
			/* translators: %s: product name */
			return sprintf( __( 'Change viewer of “%s”', 'arkid-catalogue-link' ), $title );
		}

		/* translators: %s: product name */
		return sprintf( __( 'Link viewer to “%s”', 'arkid-catalogue-link' ), $title );
	}

	/**
	 * What the unlink button is called for a screen reader; it starts with the
	 * words the button shows, "Unlink viewer".
	 */
	public static function unlink_title( string $title ): string {
		/* translators: %s: product name */
		return sprintf( __( 'Unlink viewer from “%s”', 'arkid-catalogue-link' ), $title );
	}

	/**
	 * The viewer the product has, as the picker names it; its id when the account
	 * does not say.
	 */
	private function label_of( string $embed_id ): string {
		$embed = $this->account->embed( $embed_id );
		$label = null === $embed ? '' : $embed->picker_label();

		return '' === $label ? $embed_id : $label;
	}

	/**
	 * The viewer the product's name matches best, or ''. The dialog starts with it
	 * chosen, as the list's column suggests it.
	 */
	private function suggested_id( int $product_id ): string {
		$suggestion = $this->account->suggestion( $product_id );

		return null === $suggestion || null === $suggestion->embed ? '' : PostMeta::sanitize_embed_id( $suggestion->embed->id );
	}

	private function suggested_label( int $product_id ): string {
		$id = $this->suggested_id( $product_id );

		return '' === $id ? '' : $this->label_of( $id );
	}
}
