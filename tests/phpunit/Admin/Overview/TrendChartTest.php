<?php

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Tests\Admin\Overview;

use Arkid\CatalogueLink\Admin\Overview\TrendChart;
use Arkid\CatalogueLink\Api\StatsDto;
use Arkid\CatalogueLink\Api\StatsSeries;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

final class TrendChartTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\stubs(
			array(
				'__'                 => static fn( string $s ): string => $s,
				'_x'                 => static fn( string $s ): string => $s,
				'_n'                 => static fn( string $one, string $many, int $n ): string => 1 === $n ? $one : $many,
				'number_format_i18n' => static fn( $n ): string => number_format( (float) $n ),
				'wp_date'            => static fn( string $format, int $timestamp ): string => gmdate( 'M j', $timestamp ),
			)
		);
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * The numbers in a path, so that two paths can be compared without caring
	 * how many decimals each writes.
	 *
	 * @return array<int, float>
	 */
	private static function numbers( string $path ): array {
		preg_match_all( '/-?\d+(?:\.\d+)?/', $path, $found );

		return array_map( 'floatval', $found[0] );
	}

	/**
	 * Each case is what the Shopify app's `linePath` (the curve ARkid's own
	 * statistics draw) gives for the values and the top, taken by running that
	 * function.
	 *
	 * @return array<string, array{array<int, int>, int, string}>
	 */
	public static function curves(): array {
		return array(
			'four days'       => array( array( 3, 0, 5, 8 ), 8, 'M0 116.25 C100 116.25 100 180 200 180 C300 180 300 73.75 400 73.75 C500 73.75 500 10 600 10' ),
			'one day'         => array( array( 5 ), 5, 'M0 10' ),
			'no day'          => array( array(), 1, '' ),
			'nothing at all'  => array( array( 0, 0, 0 ), 1, 'M0 180 C150 180 150 180 300 180 C450 180 450 180 600 180' ),
			'seven days'      => array( array( 1, 2, 3, 4, 5, 6, 7 ), 10, 'M0 163 C50 163 50 146 100 146 C150 146 150 129 200 129 C250 129 250 112 300 112 C350 112 350 95 400 95 C450 95 450 78 500 78 C550 78 550 61 600 61' ),
			'two days'        => array( array( 7, 3 ), 7, 'M0 10 C300 10 300 107.14285714285715 600 107.14285714285715' ),
		);
	}

	/**
	 * @dataProvider curves
	 *
	 * @param array<int, int> $values
	 */
	public function test_the_curve_is_the_one_arkid_draws( array $values, int $top, string $expected ): void {
		$path = TrendChart::line_path( $values, $top );

		if ( '' === $expected ) {
			$this->assertSame( '', $path );
			return;
		}
		$this->assertSame( substr( $expected, 0, 1 ), substr( $path, 0, 1 ) );
		$this->assertEqualsWithDelta( self::numbers( $expected ), self::numbers( $path ), 0.01 );
	}

	public function test_a_path_never_writes_a_decimal_comma(): void {
		$previous = setlocale( LC_NUMERIC, '0' );
		setlocale( LC_NUMERIC, 'de_DE.UTF-8', 'de_DE', 'German_Germany' );

		try {
			$path = TrendChart::line_path( array( 7, 3 ), 7 );
		} finally {
			setlocale( LC_NUMERIC, false === $previous ? 'C' : $previous );
		}

		$this->assertStringNotContainsString( ',', $path );
		$this->assertStringContainsString( '107.14', $path );
	}

	public function test_the_top_of_the_plot_fits_both_periods(): void {
		$series = new StatsSeries( 20, 12, array( 5, 20 ), array( 12, 0 ) );

		$this->assertSame( 20, TrendChart::top_of( $series ) );
		$this->assertSame( 12, TrendChart::top_of( new StatsSeries( 0, 12, array( 0, 0 ), array( 12, 0 ) ) ), 'the earlier period can be the higher one' );
		$this->assertSame( 1, TrendChart::top_of( new StatsSeries( 0, 0, array(), array() ) ), 'an empty plot still has a top' );
	}

	public function test_the_peak_is_the_first_busiest_day(): void {
		$this->assertSame( 2, TrendChart::peak( array( 1, 4, 9, 9, 3 ) ) );
		$this->assertSame( 0, TrendChart::peak( array( 0, 0 ) ) );
		$this->assertNull( TrendChart::peak( array() ) );
	}

	/**
	 * @param array<string, mixed> $series
	 */
	private function stats( array $series = array() ): StatsDto {
		return StatsDto::from_array(
			array(
				'days'                    => 7,
				'dates'                   => array( '2026-03-01', '2026-03-02', '2026-03-03', '2026-03-04', '2026-03-05', '2026-03-06', '2026-03-07' ),
				'impressions'             => $series['impressions'] ?? array( 'total' => 700, 'before' => 500, 'series' => array( 100, 100, 100, 150, 100, 100, 50 ), 'before_series' => array( 70, 70, 70, 70, 70, 70, 80 ) ),
				'interactions'            => $series['interactions'] ?? array( 'total' => 140, 'before' => 0, 'series' => array( 20, 20, 20, 20, 20, 20, 20 ), 'before_series' => array() ),
				'ar'                      => array( 'total' => 0, 'before' => 0, 'series' => array( 0, 0, 0, 0, 0, 0, 0 ), 'before_series' => array() ),
				'avg_interaction_seconds' => 10,
			)
		);
	}

	/**
	 * @param array<int, array{label: string, value: string, tone: string}> $figures
	 *
	 * @return array<string, array{value: string, tone: string}>
	 */
	private static function by_label( array $figures ): array {
		$out = array();
		foreach ( $figures as $figure ) {
			$out[ $figure['label'] ] = array(
				'value' => $figure['value'],
				'tone'  => $figure['tone'],
			);
		}

		return $out;
	}

	public function test_the_figures_of_a_series(): void {
		$figures = self::by_label( ( new TrendChart( $this->stats() ) )->figures( 'impressions' ) );

		$this->assertSame( '700', $figures['Last 7 days']['value'] );
		$this->assertSame( '100', $figures['Daily average']['value'] );
		$this->assertSame( array( 'value' => '+40%', 'tone' => 'up' ), $figures['vs previous period'] );
		$this->assertSame( '20%', $figures['Interaction rate']['value'], 'interactions over impressions, whichever series is shown' );
		$this->assertSame( '150 on Mar 4', $figures['Peak day']['value'] );
	}

	public function test_without_a_base_there_is_no_change_to_show(): void {
		$figures = self::by_label( ( new TrendChart( $this->stats() ) )->figures( 'interactions' ) );

		$this->assertSame( array( 'value' => '–', 'tone' => '' ), $figures['vs previous period'] );
	}

	public function test_a_fall_is_down_and_a_series_without_events_has_no_peak(): void {
		$stats   = $this->stats( array( 'impressions' => array( 'total' => 250, 'before' => 500, 'series' => array( 50, 50, 50, 50, 50, 0, 0 ), 'before_series' => array() ) ) );
		$figures = self::by_label( ( new TrendChart( $stats ) )->figures( 'impressions' ) );
		$none    = self::by_label( ( new TrendChart( $stats ) )->figures( 'ar' ) );

		$this->assertSame( array( 'value' => '−50%', 'tone' => 'down' ), $figures['vs previous period'] );
		$this->assertSame( '–', $none['Peak day']['value'] );
		$this->assertSame( '0', $none['Daily average']['value'] );
	}

	public function test_an_answer_without_events_has_no_rate(): void {
		$stats   = StatsDto::from_array( array( 'days' => 30 ) );
		$figures = self::by_label( ( new TrendChart( $stats ) )->figures( 'impressions' ) );

		$this->assertSame( '–', $figures['Interaction rate']['value'] );
		$this->assertSame( '0', $figures['Daily average']['value'], 'no division by zero' );
	}

	public function test_a_rate_rounds_half_up(): void {
		$stats   = $this->stats(
			array(
				'impressions'  => array( 'total' => 200, 'before' => 0, 'series' => array(), 'before_series' => array() ),
				'interactions' => array( 'total' => 5, 'before' => 0, 'series' => array(), 'before_series' => array() ),
			)
		);
		$figures = self::by_label( ( new TrendChart( $stats ) )->figures( 'impressions' ) );

		$this->assertSame( '3%', $figures['Interaction rate']['value'], '2.5% is 3% as Math.round has it' );
	}
}
