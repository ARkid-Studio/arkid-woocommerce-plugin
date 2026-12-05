<?php

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Tests\Admin\Overview;

use Arkid\CatalogueLink\Admin\Overview\StatsCards;
use Arkid\CatalogueLink\Api\EmbedDto;
use Arkid\CatalogueLink\Api\StatsDto;
use PHPUnit\Framework\TestCase;

/**
 * The ranking of the busiest viewers: what it takes from ARkid's list and what
 * it leaves out.
 */
final class StatsCardsRankTest extends TestCase {

	private static function viewer( string $id, int $row ): EmbedDto {
		return EmbedDto::from_array(
			array(
				'embed_id'   => $id,
				'row_number' => $row,
			)
		);
	}

	/**
	 * @param array<int, array{string, int, int}> $rows Viewer id, impressions, interactions.
	 */
	private static function stats( array $rows ): StatsDto {
		return StatsDto::from_array(
			array(
				'embeds' => array_map(
					static fn( array $row ): array => array(
						'embed_id'     => $row[0],
						'impressions'  => $row[1],
						'interactions' => $row[2],
					),
					$rows
				),
			)
		);
	}

	/**
	 * @param array<int, array{embed: EmbedDto, interactions: int, impressions: int}> $ranked
	 *
	 * @return array<int, string>
	 */
	private static function ids( array $ranked ): array {
		return array_map( static fn( array $row ): string => $row['embed']->embed_id, $ranked );
	}

	public function test_the_viewers_come_in_order_of_interactions(): void {
		$embeds = array( self::viewer( 'a', 1 ), self::viewer( 'b', 2 ), self::viewer( 'c', 3 ) );
		$stats  = self::stats( array( array( 'a', 100, 5 ), array( 'b', 100, 9 ), array( 'c', 100, 7 ) ) );

		$this->assertSame( array( 'b', 'c', 'a' ), self::ids( StatsCards::rank( $stats, $embeds ) ) );
	}

	public function test_a_viewer_the_account_no_longer_has_is_left_out(): void {
		$embeds = array( self::viewer( 'a', 1 ) );
		$stats  = self::stats( array( array( 'deleted', 900, 500 ), array( 'a', 100, 5 ) ) );

		$this->assertSame( array( 'a' ), self::ids( StatsCards::rank( $stats, $embeds ) ) );
	}

	public function test_a_viewer_nobody_interacted_with_is_not_ranked(): void {
		$embeds = array( self::viewer( 'a', 1 ), self::viewer( 'b', 2 ) );
		$stats  = self::stats( array( array( 'a', 1000, 0 ), array( 'b', 10, 1 ) ) );

		$this->assertSame( array( 'b' ), self::ids( StatsCards::rank( $stats, $embeds ) ) );
	}

	public function test_ids_are_compared_without_regard_to_case(): void {
		$embeds = array( self::viewer( 'AbC-1', 1 ) );
		$stats  = self::stats( array( array( 'abc-1', 10, 3 ) ) );

		$this->assertSame( array( 'AbC-1' ), self::ids( StatsCards::rank( $stats, $embeds ) ), 'the account spells it, ARkid may spell it otherwise' );
	}

	public function test_ties_go_to_more_impressions_then_to_the_lower_number(): void {
		$embeds = array( self::viewer( 'a', 3 ), self::viewer( 'b', 2 ), self::viewer( 'c', 1 ), self::viewer( 'd', 4 ) );
		$stats  = self::stats( array( array( 'a', 50, 4 ), array( 'b', 80, 4 ), array( 'c', 50, 4 ), array( 'd', 50, 4 ) ) );

		$this->assertSame( array( 'b', 'c', 'a', 'd' ), self::ids( StatsCards::rank( $stats, $embeds ) ) );
	}

	public function test_at_most_the_top_is_listed(): void {
		$embeds = array();
		$rows   = array();
		for ( $i = 1; $i <= 8; $i++ ) {
			$embeds[] = self::viewer( 'v' . $i, $i );
			$rows[]   = array( 'v' . $i, 10, $i );
		}
		$ranked = StatsCards::rank( self::stats( $rows ), $embeds );

		$this->assertCount( StatsCards::TOP, $ranked );
		$this->assertSame( 'v8', $ranked[0]['embed']->embed_id );
		$this->assertSame( array(), StatsCards::rank( self::stats( $rows ), $embeds, 0 ) );
	}

	public function test_a_row_without_an_id_is_left_out(): void {
		$embeds = array( self::viewer( 'a', 1 ) );

		$this->assertSame( array(), StatsCards::rank( self::stats( array( array( '', 10, 5 ) ) ), $embeds ) );
	}
}
