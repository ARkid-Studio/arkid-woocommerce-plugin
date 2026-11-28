<?php
/**
 * What a link or an unlink left a product with, and what it had before.
 *
 * The "before" is what an undo needs: the viewer and the position override the
 * product had when the action began.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Links;

use Arkid\CatalogueLink\Api\EmbedDto;

defined( 'ABSPATH' ) || exit;

final class LinkResult {

	/**
	 * @param int           $product_id        The product.
	 * @param string        $embed_id          The viewer it has selected now, '' for none.
	 * @param string        $position          Its position override now, '' for the site default.
	 * @param LinkState     $state             The state of the link now, as stored.
	 * @param string        $previous_embed_id The viewer it had selected before, '' for none.
	 * @param string        $previous_position The position override it had before.
	 * @param EmbedDto|null $embed             What ARkid said about the viewer, when it answered.
	 */
	public function __construct(
		public readonly int $product_id,
		public readonly string $embed_id,
		public readonly string $position,
		public readonly LinkState $state,
		public readonly string $previous_embed_id,
		public readonly string $previous_position,
		public readonly ?EmbedDto $embed = null
	) {}

	public function is_linked(): bool {
		return '' !== $this->embed_id;
	}

	/**
	 * Whether the product had a viewer before, which an undo can put back.
	 */
	public function had_viewer(): bool {
		return '' !== $this->previous_embed_id;
	}
}
