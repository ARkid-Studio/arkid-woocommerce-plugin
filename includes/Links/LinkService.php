<?php
/**
 * Links a viewer to a product, and takes it off again.
 *
 * The one place that writes a product's link. The product edit screen, the
 * Products list and the REST routes they use all come here, so they cannot
 * disagree about what a link is:
 *
 *  - ARkid is asked about the viewer once. A viewer it has is stored whole
 *    (address, thumbnail), and what the storefront renders from.
 *  - A viewer it says does not exist (404) is kept as the merchant's choice and
 *    flagged missing; nothing is left to render under it.
 *  - When ARkid cannot be asked, the choice is kept without a snapshot, because
 *    a snapshot of a different viewer must never sit under a new id, and a
 *    refresh is queued.
 *
 * A viewer that ARkid has is also offered the page of the product, in the
 * background, when the merchant has turned that on (`Cron\FillEmbedderUrl`).
 *
 * Unlinking removes the viewer and keeps the position override. It is the
 * merchant's own setting, not part of the link, and it survives a re-link.
 *
 * The caller has checked who may do this (`Support\Capabilities`) and a nonce
 * where there is a form; this class only writes.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Links;

use Arkid\CatalogueLink\Api\ClientFactory;
use Arkid\CatalogueLink\Cron\FillEmbedderUrl;
use Arkid\CatalogueLink\Cron\RefreshEmbeds;
use Arkid\CatalogueLink\PostMeta;

defined( 'ABSPATH' ) || exit;

class LinkService {

	private readonly EmbedLookup $lookup;

	public function __construct( ClientFactory $api ) {
		$this->lookup = new EmbedLookup( $api );
	}

	/**
	 * Link a viewer to a product, replacing the one it has.
	 *
	 * @param int         $product_id The product.
	 * @param string      $embed_id   The viewer; a valid id (`PostMeta::sanitize_embed_id()`).
	 * @param string|null $position   The position override to store, '' for the site default; null keeps the product's.
	 *
	 * @throws \InvalidArgumentException When the id is not one a viewer can have.
	 */
	public function link( int $product_id, string $embed_id, ?string $position = null ): LinkResult {
		if ( '' === $embed_id || PostMeta::sanitize_embed_id( $embed_id ) !== $embed_id ) {
			throw new \InvalidArgumentException( 'Not a viewer id.' );
		}

		$previous_id       = PostMeta::embed_id( $product_id );
		$previous_position = PostMeta::position( $product_id );
		$position          = null === $position ? $previous_position : PostMeta::sanitize_position( $position );

		$lookup = $this->lookup->find( $embed_id );

		if ( null !== $lookup->embed ) {
			PostMeta::write( $product_id, $lookup->embed, $position );
			FillEmbedderUrl::queue_for( $product_id, $lookup->embed );
		} elseif ( $lookup->is_not_found() ) {
			$this->save_missing( $product_id, $embed_id, $position );
		} else {
			$this->save_unverified( $product_id, $embed_id, $position );
		}

		return new LinkResult(
			$product_id,
			PostMeta::embed_id( $product_id ),
			$position,
			LinkState::of_product( $product_id ),
			$previous_id,
			$previous_position,
			$lookup->embed
		);
	}

	/**
	 * Take the viewer off a product.
	 *
	 * @param int         $product_id The product.
	 * @param string|null $position   The position override to store, '' for the site default; null keeps the product's.
	 */
	public function unlink( int $product_id, ?string $position = null ): LinkResult {
		$previous_id       = PostMeta::embed_id( $product_id );
		$previous_position = PostMeta::position( $product_id );
		$position          = null === $position ? $previous_position : PostMeta::sanitize_position( $position );

		PostMeta::write( $product_id, null, $position );

		return new LinkResult(
			$product_id,
			'',
			$position,
			LinkState::None,
			$previous_id,
			$previous_position
		);
	}

	/**
	 * Save path for a viewer that ARkid says does not exist.
	 *
	 * The merchant's choice is kept, so the editor can show which viewer it was
	 * and offer to replace it, but nothing is left to render under it: not the
	 * previous viewer's snapshot, and not this id's own, which ARkid has just
	 * disowned. A retry is queued because a viewer created a moment ago may not
	 * be visible to the API yet; it heals the link if so.
	 */
	private function save_missing( int $product_id, string $embed_id, string $position ): void {
		update_post_meta( $product_id, PostMeta::KEY_EMBED_ID, $embed_id );
		PostMeta::mark_missing( $product_id );
		PostMeta::write_position( $product_id, $position );
		$this->queue_refresh( $product_id );
	}

	/**
	 * Save path for when ARkid couldn't be reached.
	 *
	 * The snapshot meta (url + image) describes a specific embed, so it must
	 * never be left describing a DIFFERENT embed than the stored id — that
	 * combination makes the storefront render the previous viewer under the new
	 * id. Keep the merchant's selection either way, but drop the snapshot when
	 * we can't vouch for it, and queue a retry. What ARkid last said about the
	 * previous viewer (that it is missing) says nothing about a different one,
	 * so it goes too; for the same one it still stands.
	 */
	private function save_unverified( int $product_id, string $embed_id, string $position ): void {
		$is_same_embed = PostMeta::embed_id( $product_id ) === $embed_id;

		update_post_meta( $product_id, PostMeta::KEY_EMBED_ID, $embed_id );

		if ( ! $is_same_embed ) {
			delete_post_meta( $product_id, PostMeta::KEY_EMBED_URL );
			delete_post_meta( $product_id, PostMeta::KEY_EMBED_IMAGE );
			PostMeta::clear_status( $product_id );
		}

		PostMeta::write_position( $product_id, $position );
		$this->queue_refresh( $product_id );
	}

	private function queue_refresh( int $product_id ): void {
		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action(
				RefreshEmbeds::HOOK_PRODUCT,
				array( 'product_id' => $product_id ),
				RefreshEmbeds::GROUP
			);
		}
	}
}
