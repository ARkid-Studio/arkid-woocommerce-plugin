<?php
/**
 * Whether a viewer was placed by hand for a product, so that a position does not
 * show a second one.
 *
 * The block and the shortcode stand wherever the merchant put them, and a
 * position (above the product, in the gallery, a button after Add to cart) fires
 * from a hook of its own. Three things tell one from the other, in the order they
 * can be known:
 *
 *  - a block theme's template (and the template parts, patterns and synced
 *    patterns in it) holds the block, which is known before anything renders;
 *  - the product's own description or short description holds the block or the
 *    shortcode, which is known from the product;
 *  - the block or shortcode has already rendered for the product (`note()`), which
 *    catches whatever the two above cannot see, for a position that fires later.
 *
 * What none of them can see (a shortcode printed by a theme function, a widget)
 * is why "None" is a position: that is the setting that cannot show a viewer
 * twice.
 *
 * Only a block or shortcode that shows a viewer counts. A button that scrolls to
 * the next viewer needs one to scroll to, so it never stands in for a position.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Frontend;

use Arkid\CatalogueLink\Blocks\ProductViewerBlock;

defined( 'ABSPATH' ) || exit;

final class ExplicitPlacements {

	/** How deep a template part may hold a pattern that holds a template part, and so on. */
	private const MAX_DEPTH = 6;

	/**
	 * The blocks that repeat what is inside them for each post of a loop: the Query
	 * Loop's and the Product Collection's. Their block renders for the products of
	 * the loop, not for the one on display, so it takes nothing from that product's
	 * position.
	 */
	private const LOOP_BLOCKS = array( 'core/post-template', 'woocommerce/product-template' );

	/**
	 * Products the block or the shortcode has rendered a viewer for.
	 *
	 * @var array<int, true>
	 */
	private array $rendered = array();

	/**
	 * Whether a product's own content holds one, by product.
	 *
	 * @var array<int, bool>
	 */
	private array $in_content = array();

	/**
	 * The template whose answer `$in_template` is.
	 *
	 * @var string
	 */
	private string $scanned_template = '';

	/**
	 * Whether that template holds one.
	 *
	 * @var bool
	 */
	private bool $in_template = false;

	/**
	 * Remember that a viewer was placed by hand for a product.
	 */
	public function note( int $product_id ): void {
		$this->rendered[ $product_id ] = true;
	}

	/**
	 * Whether a viewer was, or will be, placed by hand for the product.
	 */
	public function covers( int $product_id ): bool {
		return isset( $this->rendered[ $product_id ] )
			|| $this->content_holds_one( $product_id )
			|| $this->template_holds_one();
	}

	private function content_holds_one( int $product_id ): bool {
		if ( ! isset( $this->in_content[ $product_id ] ) ) {
			$this->in_content[ $product_id ] = $this->text_holds_one( get_post_field( 'post_content', $product_id ), $product_id )
				|| $this->text_holds_one( get_post_field( 'post_excerpt', $product_id ), $product_id );
		}

		return $this->in_content[ $product_id ];
	}

	/**
	 * Whether the block theme's current template holds the block. The template is
	 * set before any block of it renders, and is empty on a classic theme.
	 */
	private function template_holds_one(): bool {
		$template = $GLOBALS['_wp_current_template_content'] ?? '';
		if ( ! is_string( $template ) || '' === $template ) {
			return false;
		}

		if ( $template !== $this->scanned_template ) {
			$this->scanned_template = $template;
			$seen                   = array();
			$this->in_template      = $this->blocks_hold_one( parse_blocks( $template ), 0, $seen );
		}

		return $this->in_template;
	}

	private function text_holds_one( string $text, int $product_id ): bool {
		if ( '' === $text ) {
			return false;
		}

		if ( str_contains( $text, 'wp:' . ProductViewerBlock::NAME ) ) {
			$seen = array();
			if ( $this->blocks_hold_one( parse_blocks( $text ), 0, $seen ) ) {
				return true;
			}
		}

		return str_contains( $text, '[' . ViewerShortcode::TAG ) && $this->shortcode_holds_one( $text, $product_id );
	}

	private function shortcode_holds_one( string $text, int $product_id ): bool {
		if ( 1 > (int) preg_match_all( '/' . get_shortcode_regex( array( ViewerShortcode::TAG ) ) . '/', $text, $matches, PREG_SET_ORDER ) ) {
			return false;
		}

		foreach ( $matches as $match ) {
			// `[[arkid_viewer]]` is the shortcode written out, not used.
			if ( '[' === $match[1] && ']' === $match[6] ) {
				continue;
			}

			// An empty string, not an array, when there is nothing to parse; `??` reads
			// a missing key of either the same way.
			$atts = shortcode_parse_atts( $match[3] );
			$for  = absint( $atts['product'] ?? 0 );

			if ( ( 0 === $for || $product_id === $for ) && ProductViewer::shows_viewer( ProductViewer::sanitize_mode( $atts['mode'] ?? '' ) ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether any of the blocks, or what they pull in, is the block in a mode that
	 * shows a viewer. What a loop repeats is left out: see `LOOP_BLOCKS`.
	 *
	 * @param array<mixed>        $blocks The parsed blocks.
	 * @param int                 $depth  How many references deep this is.
	 * @param array<string, true> $seen   The references followed so far, so that two that point at each other end.
	 */
	private function blocks_hold_one( array $blocks, int $depth, array &$seen ): bool {
		foreach ( $blocks as $block ) {
			if ( ! is_array( $block ) ) {
				continue;
			}

			$name  = isset( $block['blockName'] ) && is_string( $block['blockName'] ) ? $block['blockName'] : '';
			$attrs = isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : array();

			if ( ProductViewerBlock::NAME === $name && ProductViewer::shows_viewer( ProductViewer::sanitize_mode( $attrs['mode'] ?? '' ) ) ) {
				return true;
			}

			$inner = isset( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) && ! in_array( $name, self::LOOP_BLOCKS, true ) ? $block['innerBlocks'] : array();
			if ( array() !== $inner && $this->blocks_hold_one( $inner, $depth, $seen ) ) {
				return true;
			}

			if ( $depth < self::MAX_DEPTH ) {
				$referenced = $this->referenced_content( $name, $attrs, $seen );
				if ( '' !== $referenced && $this->blocks_hold_one( parse_blocks( $referenced ), $depth + 1, $seen ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * The markup a template part, a pattern or a synced pattern stands for, or ''.
	 * Each is read once: a reference that was followed is not followed again.
	 *
	 * @param array<string, mixed> $attrs
	 * @param array<string, true>  $seen
	 */
	private function referenced_content( string $name, array $attrs, array &$seen ): string {
		$key     = '';
		$content = '';

		if ( 'core/template-part' === $name && isset( $attrs['slug'] ) && is_string( $attrs['slug'] ) && '' !== $attrs['slug'] ) {
			$theme = isset( $attrs['theme'] ) && is_string( $attrs['theme'] ) ? $attrs['theme'] : get_stylesheet();
			$key   = 'part:' . $theme . '//' . $attrs['slug'];
			if ( ! isset( $seen[ $key ] ) ) {
				$part    = get_block_template( $theme . '//' . $attrs['slug'], 'wp_template_part' );
				$content = $part instanceof \WP_Block_Template ? $part->content : '';
			}
		} elseif ( 'core/block' === $name && isset( $attrs['ref'] ) && is_numeric( $attrs['ref'] ) ) {
			$key = 'block:' . (int) $attrs['ref'];
			if ( ! isset( $seen[ $key ] ) ) {
				$post    = get_post( (int) $attrs['ref'] );
				$content = $post instanceof \WP_Post && 'wp_block' === $post->post_type && 'publish' === $post->post_status ? $post->post_content : '';
			}
		} elseif ( 'core/pattern' === $name && isset( $attrs['slug'] ) && is_string( $attrs['slug'] ) && '' !== $attrs['slug'] ) {
			$key = 'pattern:' . $attrs['slug'];
			if ( ! isset( $seen[ $key ] ) ) {
				$pattern = \WP_Block_Patterns_Registry::get_instance()->get_registered( $attrs['slug'] );
				$content = is_array( $pattern ) && isset( $pattern['content'] ) && is_string( $pattern['content'] ) ? $pattern['content'] : '';
			}
		}

		if ( '' !== $key ) {
			$seen[ $key ] = true;
		}

		return $content;
	}
}
