<?php
/**
 * Free-text search and the brand and type filters over a list of embeds, as the
 * viewer picker uses them.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Support;

use Arkid\CatalogueLink\Api\EmbedDto;

defined( 'ABSPATH' ) || exit;

final class EmbedSearch {

	/**
	 * Keep the embeds that match every word of the query.
	 *
	 * The words are looked up in the label the merchant sees
	 * (`#row - brand - product - created - note`), in any order and across the
	 * separators, so "felix learning" finds "ARkid - Felix - Learning Tower".
	 * Case, accents and non-ASCII letters do not matter. An empty query keeps
	 * everything.
	 *
	 * @param array<int, EmbedDto> $embeds
	 *
	 * @return array<int, EmbedDto>
	 */
	public static function filter( array $embeds, string $query ): array {
		$words = Text::words( $query );
		if ( array() === $words ) {
			return $embeds;
		}

		return array_values(
			array_filter(
				$embeds,
				static function ( EmbedDto $embed ) use ( $words ): bool {
					$label = Text::fold( $embed->picker_label() );
					if ( '' === $label ) {
						// Every word is non-empty, so an embed without a label never matches.
						return false;
					}

					foreach ( $words as $word ) {
						if ( ! str_contains( $label, $word ) ) {
							return false;
						}
					}

					return true;
				}
			)
		);
	}

	/**
	 * Keep the embeds of one brand. The brand is compared the way a search is:
	 * without regard to case, accents or the spacing of a name, so that the
	 * name a dropdown sent back finds the embeds it was taken from. An empty
	 * brand keeps everything.
	 *
	 * @param array<int, EmbedDto> $embeds
	 *
	 * @return array<int, EmbedDto>
	 */
	public static function of_brand( array $embeds, string $brand ): array {
		$wanted = self::key( $brand );
		if ( '' === $wanted ) {
			return $embeds;
		}

		return array_values(
			array_filter(
				$embeds,
				static fn( EmbedDto $embed ): bool => self::key( $embed->brand_name ) === $wanted
			)
		);
	}

	/**
	 * Keep the embeds of one type ("pdp", "exp", "asm"), without regard to case.
	 * An empty type keeps everything.
	 *
	 * @param array<int, EmbedDto> $embeds
	 *
	 * @return array<int, EmbedDto>
	 */
	public static function of_type( array $embeds, string $type ): array {
		$wanted = self::key( $type );
		if ( '' === $wanted ) {
			return $embeds;
		}

		return array_values(
			array_filter(
				$embeds,
				static fn( EmbedDto $embed ): bool => self::key( $embed->type ) === $wanted
			)
		);
	}

	/**
	 * The viewers made from the same catalogue product as one viewer of the list,
	 * that viewer among them, in the order of the list.
	 *
	 * An account can have several viewers of one product (other colours, an
	 * experience next to a product page). They carry the same `product_id`, and
	 * the list says it, so this needs no request for ARkid's catalogue. The id is
	 * compared without regard to case, as viewer ids are. A viewer that is not in
	 * the list, or has no product id, has no such viewers.
	 *
	 * @param array<int, EmbedDto> $embeds   The account's viewers.
	 * @param string               $embed_id The viewer whose product is wanted.
	 *
	 * @return array<int, EmbedDto>
	 */
	public static function of_same_product( array $embeds, string $embed_id ): array {
		$wanted = strtolower( $embed_id );
		if ( '' === $wanted ) {
			return array();
		}

		$product_id = '';
		foreach ( $embeds as $embed ) {
			if ( strtolower( $embed->embed_id ) === $wanted ) {
				$product_id = strtolower( $embed->product_id );
				break;
			}
		}
		if ( '' === $product_id ) {
			return array();
		}

		return array_values(
			array_filter(
				$embeds,
				static fn( EmbedDto $embed ): bool => strtolower( $embed->product_id ) === $product_id
			)
		);
	}

	/**
	 * The brands of the embeds, each once, in the order a person reads them.
	 * Two spellings that differ only in case, accents or spacing are one brand;
	 * the first one found is the one shown.
	 *
	 * @param array<int, EmbedDto> $embeds
	 *
	 * @return array<int, string>
	 */
	public static function brands( array $embeds ): array {
		$brands = array();
		foreach ( $embeds as $embed ) {
			$key = self::key( $embed->brand_name );
			if ( '' !== $key && ! isset( $brands[ $key ] ) ) {
				$brands[ $key ] = trim( (string) preg_replace( '/\s+/u', ' ', $embed->brand_name ) );
			}
		}

		$names = array_values( $brands );
		usort( $names, array( Text::class, 'compare' ) );

		return $names;
	}

	/**
	 * A name as it is compared: folded, with any run of white space as one space.
	 */
	private static function key( string $name ): string {
		return trim( (string) preg_replace( '/\s+/u', ' ', Text::fold( $name ) ) );
	}
}
