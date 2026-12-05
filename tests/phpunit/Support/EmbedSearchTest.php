<?php

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Tests\Support;

use Arkid\CatalogueLink\Api\EmbedDto;
use Arkid\CatalogueLink\Support\EmbedSearch;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

final class EmbedSearchTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();

		// Core's remove_accents() is covered by the integration suite.
		Functions\when( 'remove_accents' )->alias(
			static fn( string $text ): string => strtr(
				$text,
				array(
					'ü' => 'u',
					'Ü' => 'U',
					'ß' => 'ss',
				)
			)
		);
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	private function embed( int $row, string $brand, string $product, string $note = '' ): EmbedDto {
		return EmbedDto::from_array(
			array(
				'embed_id'      => 'embed-' . $row,
				'row_number'    => $row,
				'brand_name'    => $brand,
				'product_name'  => $product,
				'created'       => '2026-01-0' . $row . ' 10:00:00',
				'internal_note' => $note,
			)
		);
	}

	/**
	 * @param array<int, EmbedDto> $embeds
	 *
	 * @return array<int, int>
	 */
	private function rows( array $embeds ): array {
		return array_map( static fn( EmbedDto $e ): int => $e->row_number, $embeds );
	}

	/**
	 * @return array<int, EmbedDto>
	 */
	private function catalogue(): array {
		return array(
			$this->embed( 1, 'Felix', 'Learning Tower', 'living room' ),
			$this->embed( 2, 'Felix', 'Highchair' ),
			$this->embed( 3, 'Müller Möbel', 'Straßenlampe' ),
			$this->embed( 4, '日本ブランド', '椅子' ),
		);
	}

	public function test_an_empty_query_keeps_everything(): void {
		$this->assertSame( array( 1, 2, 3, 4 ), $this->rows( EmbedSearch::filter( $this->catalogue(), '' ) ) );
		$this->assertSame( array( 1, 2, 3, 4 ), $this->rows( EmbedSearch::filter( $this->catalogue(), "  \t " ) ) );
	}

	/**
	 * The label is '#row - brand - product - ...', so a query that crossed the
	 * separators matched nothing when it was tested as one contiguous string.
	 */
	public function test_words_match_across_fields(): void {
		$found = EmbedSearch::filter( $this->catalogue(), 'felix learning' );

		$this->assertSame( array( 1 ), $this->rows( $found ) );
	}

	public function test_word_order_does_not_matter(): void {
		$this->assertSame( array( 1 ), $this->rows( EmbedSearch::filter( $this->catalogue(), 'learning felix' ) ) );
	}

	public function test_every_word_must_match(): void {
		$this->assertSame( array(), $this->rows( EmbedSearch::filter( $this->catalogue(), 'felix lamp' ) ) );
	}

	public function test_a_word_can_match_the_note_the_row_number_or_the_date(): void {
		$this->assertSame( array( 1 ), $this->rows( EmbedSearch::filter( $this->catalogue(), 'living' ) ) );
		$this->assertSame( array( 2 ), $this->rows( EmbedSearch::filter( $this->catalogue(), '#2' ) ) );
		$this->assertSame( array( 3 ), $this->rows( EmbedSearch::filter( $this->catalogue(), '2026-01-03' ) ) );
	}

	public function test_it_is_multibyte_safe(): void {
		// strtolower() leaves "Ü" alone, so "ÜBER" never met "über".
		$embeds = array( $this->embed( 5, 'ÜBER Design', 'Sessel' ) );

		$this->assertSame( array( 5 ), $this->rows( EmbedSearch::filter( $embeds, 'über' ) ) );
		$this->assertSame( array( 5 ), $this->rows( EmbedSearch::filter( $embeds, 'ÜBER sessel' ) ) );
	}

	public function test_accents_do_not_matter_in_either_direction(): void {
		$this->assertSame( array( 3 ), $this->rows( EmbedSearch::filter( $this->catalogue(), 'muller' ) ) );
		$this->assertSame( array( 3 ), $this->rows( EmbedSearch::filter( $this->catalogue(), 'Müller strasse' ) ) );
		$this->assertSame( array( 3 ), $this->rows( EmbedSearch::filter( $this->catalogue(), 'straßenlampe' ) ) );
	}

	public function test_cjk_names_match_with_and_without_a_separator(): void {
		$this->assertSame( array( 4 ), $this->rows( EmbedSearch::filter( $this->catalogue(), '椅子' ) ) );
		$this->assertSame( array( 4 ), $this->rows( EmbedSearch::filter( $this->catalogue(), "日本ブランド\u{3000}椅子" ) ) );
	}

	public function test_an_embed_without_a_label_never_matches(): void {
		$blank = EmbedDto::from_array( array( 'embed_id' => 'x' ) );

		$this->assertSame( array(), EmbedSearch::filter( array( $blank ), 'felix' ) );
	}

	public function test_the_result_is_a_list_in_the_original_order(): void {
		$found = EmbedSearch::filter( $this->catalogue(), 'felix' );

		$this->assertSame( array( 0, 1 ), array_keys( $found ) );
		$this->assertSame( array( 1, 2 ), $this->rows( $found ) );
	}

	/**
	 * @return array<int, EmbedDto>
	 */
	private function brand_and_type_catalogue(): array {
		$with_type = static fn( EmbedDto $embed, string $type ): EmbedDto => EmbedDto::from_array( array_merge( $embed->to_array(), array( 'type' => $type ) ) );

		return array(
			$with_type( $this->embed( 1, 'Felix', 'Learning Tower' ), 'pdp' ),
			$with_type( $this->embed( 2, '  felix ', 'Highchair' ), 'exp' ),
			$with_type( $this->embed( 3, 'Müller  Möbel', 'Lampe' ), 'PDP' ),
			$with_type( $this->embed( 4, '', 'No brand' ), '' ),
		);
	}

	public function test_a_brand_filter_keeps_the_embeds_of_that_brand_only(): void {
		$embeds = $this->brand_and_type_catalogue();

		$this->assertSame( array( 1, 2 ), $this->rows( EmbedSearch::of_brand( $embeds, 'Felix' ) ) );
		$this->assertSame( array( 3 ), $this->rows( EmbedSearch::of_brand( $embeds, 'Müller Möbel' ) ) );
		$this->assertSame( array(), $this->rows( EmbedSearch::of_brand( $embeds, 'Fel' ) ), 'A brand is the whole name, not a part of it.' );
	}

	/**
	 * The name a dropdown sends back is the one it was given, however the API
	 * spelled the case, the accents and the spaces.
	 */
	public function test_a_brand_filter_ignores_case_accents_and_spacing(): void {
		$embeds = $this->brand_and_type_catalogue();

		$this->assertSame( array( 1, 2 ), $this->rows( EmbedSearch::of_brand( $embeds, 'FELIX' ) ) );
		$this->assertSame( array( 3 ), $this->rows( EmbedSearch::of_brand( $embeds, 'MÜLLER Möbel' ) ) );
	}

	public function test_an_empty_brand_or_type_keeps_everything(): void {
		$embeds = $this->brand_and_type_catalogue();

		$this->assertSame( array( 1, 2, 3, 4 ), $this->rows( EmbedSearch::of_brand( $embeds, '' ) ) );
		$this->assertSame( array( 1, 2, 3, 4 ), $this->rows( EmbedSearch::of_brand( $embeds, '   ' ) ) );
		$this->assertSame( array( 1, 2, 3, 4 ), $this->rows( EmbedSearch::of_type( $embeds, '' ) ) );
	}

	public function test_a_type_filter_ignores_case(): void {
		$embeds = $this->brand_and_type_catalogue();

		$this->assertSame( array( 1, 3 ), $this->rows( EmbedSearch::of_type( $embeds, 'pdp' ) ) );
		$this->assertSame( array( 2 ), $this->rows( EmbedSearch::of_type( $embeds, 'EXP' ) ) );
		$this->assertSame( array(), $this->rows( EmbedSearch::of_type( $embeds, 'asm' ) ) );
	}

	public function test_the_brands_are_listed_once_each_in_reading_order(): void {
		$embeds = array_merge(
			$this->brand_and_type_catalogue(),
			array( $this->embed( 5, 'acme', 'Anvil' ), $this->embed( 6, 'Ørsted', 'Sofa' ) )
		);

		$this->assertSame( array( 'acme', 'Felix', 'Müller Möbel', 'Ørsted' ), EmbedSearch::brands( $embeds ) );
	}

	public function test_an_account_without_brands_lists_none(): void {
		$this->assertSame( array(), EmbedSearch::brands( array( $this->embed( 1, '', 'No brand' ), $this->embed( 2, '  ', 'Blank' ) ) ) );
		$this->assertSame( array(), EmbedSearch::brands( array() ) );
	}

	/**
	 * @param array<string, string> $fields Overrides of the payload.
	 */
	private function viewer( int $row, string $embed_id, string $product_id, array $fields = array() ): EmbedDto {
		return EmbedDto::from_array(
			array_merge(
				array(
					'embed_id'     => $embed_id,
					'row_number'   => $row,
					'brand_name'   => 'Felix',
					'product_name' => 'Tower ' . $product_id,
					'product_id'   => $product_id,
				),
				$fields
			)
		);
	}

	/**
	 * @return array<int, EmbedDto>
	 */
	private function viewers_of_products(): array {
		return array(
			$this->viewer( 1, 'aaa', 'prod-1' ),
			$this->viewer( 2, 'bbb', 'prod-2' ),
			$this->viewer( 3, 'ccc', 'prod-1' ),
			$this->viewer( 4, 'ddd', '' ),
			$this->viewer( 5, 'eee', 'PROD-1' ),
		);
	}

	public function test_the_viewers_of_one_catalogue_product_are_found_from_one_of_them(): void {
		$embeds = $this->viewers_of_products();

		$this->assertSame( array( 1, 3, 5 ), $this->rows( EmbedSearch::of_same_product( $embeds, 'aaa' ) ), 'The viewer itself is among them, in the list\'s order, whichever it is asked from.' );
		$this->assertSame( array( 1, 3, 5 ), $this->rows( EmbedSearch::of_same_product( $embeds, 'ccc' ) ) );
		$this->assertSame( array( 2 ), $this->rows( EmbedSearch::of_same_product( $embeds, 'bbb' ) ) );
	}

	public function test_a_viewer_id_and_a_product_id_are_compared_without_regard_to_case(): void {
		$embeds = $this->viewers_of_products();

		$this->assertSame( array( 1, 3, 5 ), $this->rows( EmbedSearch::of_same_product( $embeds, 'AAA' ) ) );
		$this->assertSame( array( 1, 3, 5 ), $this->rows( EmbedSearch::of_same_product( $embeds, 'EEE' ) ), 'PROD-1 is prod-1.' );
	}

	public function test_a_viewer_that_is_not_listed_or_has_no_product_has_no_such_viewers(): void {
		$embeds = $this->viewers_of_products();

		$this->assertSame( array(), EmbedSearch::of_same_product( $embeds, 'zzz' ) );
		$this->assertSame( array(), EmbedSearch::of_same_product( $embeds, '' ) );
		$this->assertSame( array(), EmbedSearch::of_same_product( $embeds, 'ddd' ), 'No product id is not a product the other viewers without one share.' );
		$this->assertSame( array(), EmbedSearch::of_same_product( array(), 'aaa' ) );
	}
}
