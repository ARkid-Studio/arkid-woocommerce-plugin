<?php

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Tests\Admin\Overview;

use Arkid\CatalogueLink\Admin\Overview\Format;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

final class FormatTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\stubs(
			array(
				'_x'                 => static fn( string $s ): string => $s,
				'_n'                 => static fn( string $one, string $many, int $n ): string => 1 === $n ? $one : $many,
				'number_format_i18n' => static fn( $n ): string => number_format( (float) $n ),
			)
		);
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * @return array<string, array{float, string}>
	 */
	public static function durations(): array {
		return array(
			'none'                  => array( 0.0, '–' ),
			'less than half second' => array( 0.4, '–' ),
			'half a second'         => array( 0.5, '1 s' ),
			'seconds'               => array( 48.0, '48 s' ),
			'rounded'               => array( 12.5, '13 s' ),
			'almost a minute'       => array( 59.4, '59 s' ),
			'rounds to a minute'    => array( 59.6, '1 min' ),
			'a minute'              => array( 60.0, '1 min' ),
			'minutes and seconds'   => array( 72.4, '1 min 12 s' ),
			'an hour'               => array( 3600.0, '60 min' ),
			'negative'              => array( -5.0, '–' ),
		);
	}

	/**
	 * @dataProvider durations
	 */
	public function test_a_time_is_written_the_way_a_person_says_it( float $seconds, string $expected ): void {
		$this->assertSame( $expected, Format::duration( $seconds ) );
	}

	public function test_a_percent_has_its_sign(): void {
		$this->assertSame( '+12%', Format::signed_percent( 12 ) );
		$this->assertSame( '−8%', Format::signed_percent( -8 ) );
		$this->assertSame( '0%', Format::signed_percent( 0 ) );
		$this->assertSame( '+1,200%', Format::signed_percent( 1200 ) );
	}

	public function test_a_share_rounds_half_up_and_needs_a_whole(): void {
		$this->assertSame( 3, Format::share( 5, 200 ) );
		$this->assertSame( 33, Format::share( 1, 3 ) );
		$this->assertSame( 100, Format::share( 7, 7 ) );
		$this->assertSame( 0, Format::share( 0, 10 ) );
		$this->assertNull( Format::share( 5, 0 ) );
	}

	public function test_a_period_is_named_in_the_singular_and_the_plural(): void {
		$this->assertSame( 'Last 30 days', Format::period( 30 ) );
		$this->assertSame( 'Last 1 day', Format::period( 1 ) );
		$this->assertSame( 'vs the previous 7 days', Format::versus_previous( 7 ) );
	}
}
