<?php
/**
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Tests\Matching;

use Arkid\CatalogueLink\Matching\Candidate;
use Arkid\CatalogueLink\Matching\Suggester;
use PHPUnit\Framework\TestCase;

/**
 * The viewer picker puts the viewers whose names match a product first.
 */
final class SuggesterRankingTest extends TestCase {

	/**
	 * @return array<int, string> The ids of the candidates, in the order given.
	 */
	private function ids( array $candidates ): array {
		return array_map( static fn( Candidate $c ): string => $c->id, $candidates );
	}

	private function suggester(): Suggester {
		return new Suggester(
			array(
				new Candidate( 'e-lamp', 'Lumina', 'Floor Lamp' ),
				new Candidate( 'e-tower', 'Felix', 'Learning Tower' ),
				new Candidate( 'e-chair', 'Felix', 'Highchair' ),
				new Candidate( 'e-tower-2', 'Felix', 'Learning Tower Natural' ),
			),
			array( new Candidate( 'p-tower', 'Felix', 'Learning Tower' ) )
		);
	}

	public function test_the_closest_viewer_comes_first(): void {
		$ranked = $this->suggester()->ranked_embeds( 'Learning Tower', 'Felix' );

		$this->assertSame( 'e-tower', $ranked[0]->id );
		$this->assertContains( 'e-tower-2', $this->ids( $ranked ) );
		$this->assertNotContains( 'e-lamp', $this->ids( $ranked ) );
		$this->assertNotContains( 'e-chair', $this->ids( $ranked ) );
	}

	public function test_a_product_nothing_matches_has_no_suggested_viewer(): void {
		$this->assertSame( array(), $this->suggester()->ranked_embeds( 'Garden Hose', '' ) );
	}

	public function test_the_closest_catalogue_product_comes_first_and_the_viewers_do_not_count(): void {
		$suggester = new Suggester(
			array( new Candidate( 'e-tower', 'Felix', 'Learning Tower' ) ),
			array(
				new Candidate( 'p-lamp', 'Lumina', 'Floor Lamp' ),
				new Candidate( 'p-tower-2', 'Felix', 'Learning Tower Natural' ),
				new Candidate( 'p-tower', 'Felix', 'Learning Tower' ),
			)
		);

		$ranked = $suggester->ranked_catalog( 'Learning Tower', 'Felix' );

		$this->assertSame( 'p-tower', $ranked[0]->id );
		$this->assertSame( array( 'p-tower', 'p-tower-2' ), $this->ids( $ranked ) );
		$this->assertSame( array(), $suggester->ranked_catalog( 'Garden Hose', '' ) );
	}

	public function test_the_ranking_ignores_the_catalogue(): void {
		$only_catalogue = new Suggester( array(), array( new Candidate( 'p-tower', 'Felix', 'Learning Tower' ) ) );

		$this->assertSame( array(), $only_catalogue->ranked_embeds( 'Learning Tower', 'Felix' ) );
	}
}
