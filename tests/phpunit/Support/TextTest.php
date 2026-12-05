<?php

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Tests\Support;

use Arkid\CatalogueLink\Support\Text;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

/**
 * `remove_accents()` is WordPress core and is stubbed here with the few letters
 * the cases use. The integration suite runs the same helpers on the real one.
 */
final class TextTest extends TestCase {

	/**
	 * The oldest Unicode the table may be of: that of mbstring on PHP 8.5, the
	 * second newest PHP of the unit matrix. Only the newest PHP may know more than
	 * the table; the list of unassigned code points would excuse an older table on
	 * every leg.
	 */
	private const OLDEST_UNICODE_OF_THE_TABLE = '17.0';

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();

		Functions\when( 'get_user_locale' )->justReturn( 'en_US' );
		Functions\when( 'remove_accents' )->alias(
			static function ( string $text, string $locale = '' ): string {
				if ( 'en_US' !== $locale ) {
					return '[locale-dependent fold]' . $text;
				}

				return strtr(
					$text,
					array(
						'ä' => 'a',
						'Ä' => 'A',
						'ö' => 'o',
						'ü' => 'u',
						'Ü' => 'U',
						'ß' => 's', // As core does outside German sites; Text::fold() handles it first.
						'é' => 'e',
					)
				);
			}
		);
	}

	protected function tearDown(): void {
		Text::force_lower_table( false );
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * @dataProvider lower_cases
	 */
	public function test_lower_handles_non_ascii_letters( string $input, string $expected ): void {
		$this->assertSame( $expected, Text::lower( $input ) );
	}

	/**
	 * Hosts without mbstring lower-case with a table, and must give the same.
	 *
	 * @dataProvider lower_cases
	 */
	public function test_lower_with_the_table_gives_the_same( string $input, string $expected ): void {
		$this->assertSame( $expected, Text::lower_with_table( $input ) );

		Text::force_lower_table( true );
		$this->assertSame( $expected, Text::lower( $input ) );
	}

	/**
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function lower_cases(): array {
		return array(
			'ascii'                      => array( 'Felix Learning', 'felix learning' ),
			'german umlauts'             => array( 'ÄPFEL ÖL ÜBER', 'äpfel öl über' ),
			'polish'                     => array( 'ŁÓDŹ', 'łódź' ),
			'danish'                     => array( 'ÆBLE ØL ÅR', 'æble øl år' ),
			'cyrillic'                   => array( 'МОСКВА', 'москва' ),
			'greek'                      => array( 'ΑΒΓ Σ', 'αβγ σ' ),
			'armenian and georgian'      => array( 'ԱԲԳ ᲐᲑᲒ', 'աբգ აბგ' ),
			'titlecase letter'           => array( 'ǅ', 'ǆ' ),
			'capital sharp s'            => array( 'STRAẞE', 'straße' ),
			'dotted capital i'           => array( 'İSTANBUL', "i\u{307}stanbul" ),
			'kelvin, ohm, angstrom'      => array( "\u{212A}\u{2126}\u{212B}", "k\u{3C9}\u{E5}" ),
			'roman numerals and circles' => array( 'Ⅷ Ⓐ', 'ⅷ ⓐ' ),
			'fullwidth latin'            => array( 'ＡＢＣ', 'ａｂｃ' ),
			'deseret, outside the bmp'   => array( "\u{10400}", "\u{10428}" ),
			'adlam, outside the bmp'     => array( "\u{1E900}", "\u{1E922}" ),
			'cjk unchanged'              => array( '日本語ブランド', '日本語ブランド' ),
			'digits and symbols'         => array( '5 × 3 - Ⅻ', '5 × 3 - ⅻ' ),
			'empty'                      => array( '', '' ),
		);
	}

	public function test_lower_uses_the_table_when_asked_to_and_says_so(): void {
		Text::force_lower_table( true );

		$this->assertFalse( Text::has_mbstring() );
		$this->assertSame( 'über', Text::lower( 'ÜBER' ) );

		Text::force_lower_table( false );
		$this->assertSame( function_exists( 'mb_strtolower' ), Text::has_mbstring() );
		$this->assertSame( 'über', Text::lower( 'ÜBER' ) );
	}

	/**
	 * A byte that is no UTF-8 stays where `mb_strtolower()` makes a "?" of it.
	 */
	public function test_lower_with_the_table_leaves_bytes_it_does_not_know_alone(): void {
		$this->assertSame( "caf\xC9 abc", Text::lower_with_table( "CAF\xC9 ABC" ) );
		$this->assertSame( "\xC3\xC4\xD6", Text::lower_with_table( "\xC3\xC4\xD6" ) );
	}

	/**
	 * The table is JavaScript's `toLowerCase()` of the Unicode that its header names,
	 * and mbstring's is that of its PHP: 15.0 or older on 8.3, 16.0 on 8.4, 17.0 on
	 * 8.5 and 18.0 on 8.6. So the table must give every lower-case that mbstring
	 * gives, except for a character that its Unicode has not assigned, which only a
	 * newer mbstring knows. It may give more only for the characters that an older
	 * mbstring is too old to know.
	 *
	 * Block by block, so that all of Unicode is compared in a fraction of a second;
	 * a block that differs is then taken apart. A capital sigma is left out of the
	 * blocks, which mbstring lower-cases by what stands next to it.
	 */
	public function test_the_table_lower_cases_every_character_as_mb_strtolower_does(): void {
		if ( ! function_exists( 'mb_strtolower' ) ) {
			$this->markTestSkipped( 'mbstring is not loaded: nothing to compare with.' );
		}

		$unassigned = self::unassigned()['ranges'];
		$missing    = array();
		$invented   = array();
		for ( $first = 0; $first <= 0x10FFFF; $first += 4096 ) {
			$block = '';
			for ( $code_point = $first; $code_point < $first + 4096 && $code_point <= 0x10FFFF; $code_point++ ) {
				if ( ( $code_point >= 0xD800 && $code_point <= 0xDFFF ) || 0x3A3 === $code_point ) {
					continue;
				}
				$block .= mb_chr( $code_point, 'UTF-8' );
			}
			if ( mb_strtolower( $block, 'UTF-8' ) === Text::lower_with_table( $block ) ) {
				continue;
			}

			foreach ( mb_str_split( $block, 1, 'UTF-8' ) as $char ) {
				$by_mbstring = mb_strtolower( $char, 'UTF-8' );
				$by_table    = Text::lower_with_table( $char );
				if ( $by_mbstring === $by_table ) {
					continue;
				}
				if ( $char === $by_table ) {
					// A newer mbstring knows what the table's Unicode has not assigned yet.
					if ( ! self::is_in( $unassigned, (int) mb_ord( $char, 'UTF-8' ) ) ) {
						$missing[] = sprintf( 'U+%04X', mb_ord( $char, 'UTF-8' ) );
					}
				} elseif ( $char === $by_mbstring ) {
					$invented[ mb_ord( $char, 'UTF-8' ) ] = $char;
				} else {
					$missing[] = sprintf( 'U+%04X is %s, should be %s', mb_ord( $char, 'UTF-8' ), bin2hex( $by_table ), bin2hex( $by_mbstring ) );
				}
			}
		}

		$this->assertSame( array(), $missing, 'characters of the table\'s Unicode that mb_strtolower() lower-cases and the table does not, or lower-cases differently' );

		// What the table lower-cases and mbstring does not has to be a character
		// that mbstring's Unicode is too old for. Without ICU the age is not known.
		if ( class_exists( '\IntlChar' ) ) {
			$old = array();
			foreach ( $invented as $code_point => $char ) {
				$age = \IntlChar::charAge( $code_point );
				if ( array( 0, 0, 0, 0 ) !== $age && $age <= array( 15, 1, 0, 0 ) ) {
					$old[] = sprintf( 'U+%04X', $code_point );
				}
			}
			$this->assertSame( array(), $old, 'characters of Unicode 15.1 or older that only the table lower-cases' );
		}
	}

	/**
	 * What lets a character pass in the test above is a file the generator made, so
	 * the file has to be of the table's Unicode, and has to agree with the table: a
	 * character that the table lower-cases is one that its Unicode has assigned.
	 */
	public function test_the_unassigned_code_points_are_those_of_the_unicode_of_the_table(): void {
		$unassigned = self::unassigned();
		$this->assertSame( self::unicode_of_the_table(), $unassigned['unicode'], 'tests/fixtures/unicode/unassigned.json is of another Unicode than the table: make it again, with --unassigned and the Node of the table.' );

		$table    = require dirname( __DIR__, 3 ) . '/includes/Support/lowercase-table.php';
		$assigned = array();
		foreach ( array_keys( $table ) as $char ) {
			if ( self::is_in( $unassigned['ranges'], (int) mb_ord( (string) $char, 'UTF-8' ) ) ) {
				$assigned[] = sprintf( 'U+%04X', mb_ord( (string) $char, 'UTF-8' ) );
			}
		}

		$this->assertSame( array(), $assigned, 'characters that the table lower-cases and the list calls unassigned' );
	}

	/**
	 * The two tests above are relative to the Unicode of the table, so a table made
	 * with an older Node, and the list made with it, would pass on every PHP.
	 */
	public function test_the_table_is_not_older_than_the_mbstring_of_the_second_newest_php(): void {
		$this->assertTrue(
			version_compare( self::unicode_of_the_table(), self::OLDEST_UNICODE_OF_THE_TABLE, '>=' ),
			sprintf( 'The table is of Unicode %s, older than %s: make it with a Node that has at least that, and the list of unassigned code points with it.', self::unicode_of_the_table(), self::OLDEST_UNICODE_OF_THE_TABLE )
		);
	}

	/**
	 * `mb_strtolower()` gives these two by full case mapping and the table by the
	 * entries of `toLowerCase()`; they are the characters of more than one code point.
	 */
	public function test_the_table_has_the_one_lower_case_of_two_code_points(): void {
		$this->assertSame( "i\u{307}", Text::lower_with_table( "\u{130}" ) );
		$this->assertSame( 'σ', Text::lower_with_table( 'Σ' ), 'a capital sigma alone is the small one; the final sigma is NameMatcher\'s to place' );
	}

	public function test_fold_removes_accents_with_a_locale_independent_table(): void {
		$this->assertSame( 'muller strasse cafe', Text::fold( 'Müller Straße Café' ) );
	}

	public function test_fold_is_case_insensitive(): void {
		$this->assertSame( Text::fold( 'ÜBER' ), Text::fold( 'über' ) );
	}

	/**
	 * WordPress composes "u" + U+0308 into "ü" only when ext-intl is loaded, and its
	 * accent table knows the composed letter only. The stub above is no better, so
	 * this is the host without intl.
	 */
	public function test_fold_removes_combining_accents_on_any_host(): void {
		$this->assertSame( 'muller', Text::fold( "Mu\u{0308}ller" ) );
		$this->assertSame( 'cafe', Text::fold( "Cafe\u{0301}" ) );
		$this->assertSame( Text::fold( 'Müller' ), Text::fold( "Mu\u{0308}ller" ) );
	}

	public function test_fold_keeps_kana_voicing_marks(): void {
		// U+3099 is a combining mark, but it is part of the letter: が is not か.
		$this->assertSame( "か\u{3099}", Text::fold( "か\u{3099}" ) );
		$this->assertNotSame( Text::fold( 'か' ), Text::fold( 'が' ) );
	}

	/**
	 * @dataProvider word_cases
	 *
	 * @param array<int, string> $expected
	 */
	public function test_words( string $query, array $expected ): void {
		$this->assertSame( $expected, Text::words( $query ) );
	}

	/**
	 * @return array<string, array{0: string, 1: array<int, string>}>
	 */
	public static function word_cases(): array {
		return array(
			'one word'                 => array( 'Felix', array( 'felix' ) ),
			'two words'                => array( 'felix learning', array( 'felix', 'learning' ) ),
			'extra white space'        => array( "  felix \t  learning \n", array( 'felix', 'learning' ) ),
			'folded'                   => array( 'Müller STRAßE', array( 'muller', 'strasse' ) ),
			'duplicates collapse'      => array( 'tower Tower TOWER', array( 'tower' ) ),
			'no-break space separates' => array( "felix\u{00A0}tower", array( 'felix', 'tower' ) ),
			'ideographic space'        => array( "商品\u{3000}ブランド", array( '商品', 'ブランド' ) ),
			'empty'                    => array( '', array() ),
			'only white space'         => array( " \t\n ", array() ),
		);
	}

	public function test_words_survives_a_query_that_is_not_valid_utf8(): void {
		$words = Text::words( "felix \xB1\x31 tower" );

		$this->assertCount( 3, $words );
		$this->assertSame( 'felix', $words[0] );
		$this->assertSame( 'tower', $words[2] );
	}

	/**
	 * `strcmp()` ordered "Zebra" before "apple" and "Äpfel" after "Zebra".
	 *
	 * Holds with and without ext-intl: no two names here differ only by case or accent.
	 */
	public function test_compare_sorts_case_insensitively_and_by_letter(): void {
		$names = array( 'Zebra', 'apple', 'Äpfel', 'Banana' );

		usort( $names, array( Text::class, 'compare' ) );

		$this->assertSame( array( 'Äpfel', 'apple', 'Banana', 'Zebra' ), $names );
	}

	/**
	 * ICU breaks ties between "apfel" and "Äpfel" (unaccented first); the fallback
	 * treats them as equal and the caller's row-number tie-break decides.
	 */
	public function test_compare_breaks_accent_ties_with_icu(): void {
		if ( ! class_exists( '\Collator' ) ) {
			$this->markTestSkipped( 'ext-intl is not available.' );
		}

		$names = array( 'Äpfel', 'apple', 'apfel' );

		usort( $names, array( Text::class, 'compare' ) );

		$this->assertSame( array( 'apfel', 'Äpfel', 'apple' ), $names );
	}

	public function test_compare_orders_numbers_naturally(): void {
		$names = array( 'Chair 10', 'Chair 2', 'Chair 1' );

		usort( $names, array( Text::class, 'compare' ) );

		$this->assertSame( array( 'Chair 1', 'Chair 2', 'Chair 10' ), $names );
	}

	public function test_compare_returns_zero_for_equal_names(): void {
		$this->assertSame( 0, Text::compare( 'Felix', 'Felix' ) );
	}

	public function test_compare_follows_the_collation_of_the_user_locale(): void {
		if ( ! class_exists( '\Collator' ) ) {
			$this->markTestSkipped( 'ext-intl is not available.' );
		}

		// Swedish sorts "Å" after "Z"; German sorts it with "A".
		Functions\when( 'get_user_locale' )->justReturn( 'sv_SE' );
		$this->assertGreaterThan( 0, Text::compare( 'Åland', 'Zebra' ) );

		Functions\when( 'get_user_locale' )->justReturn( 'de_DE' );
		$this->assertLessThan( 0, Text::compare( 'Åland', 'Zebra' ) );
	}

	/**
	 * The path hosts without ext-intl take.
	 *
	 * @dataProvider folded_comparison_cases
	 */
	public function test_compare_folded( string $a, string $b, int $expected_sign ): void {
		$this->assertSame( $expected_sign, Text::compare_folded( $a, $b ) <=> 0 );
	}

	/**
	 * @return array<string, array{0: string, 1: string, 2: int}>
	 */
	public static function folded_comparison_cases(): array {
		return array(
			'case is ignored'      => array( 'apple', 'Zebra', -1 ),
			'case, reversed'       => array( 'Zebra', 'apple', 1 ),
			'accent is ignored'    => array( 'Äpfel', 'Zebra', -1 ),
			'accent sorts as base' => array( 'Äpfel', 'Apfel', 0 ),
			'natural numbers'      => array( 'Chair 2', 'Chair 10', -1 ),
		);
	}

	/**
	 * The Unicode that the header of the table names, such as "17.0".
	 */
	private static function unicode_of_the_table(): string {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- The plugin's own file.
		$source = file_get_contents( dirname( __DIR__, 3 ) . '/includes/Support/lowercase-table.php' );
		self::assertIsString( $source );
		self::assertSame( 1, preg_match( '/^ \* bin\/generate-lowercase-table\.js from Node \S+, Unicode (\d+\.\d+)\.$/m', $source, $found ), 'The header of the table does not name its Unicode.' );

		return $found[1];
	}

	/**
	 * The Unicode of the table, and the code points that it has not assigned (from
	 * `bin/generate-lowercase-table.js --unassigned`), as pairs of the first and the
	 * last of each run.
	 *
	 * @return array{unicode: string, ranges: array<int, array{0: int, 1: int}>}
	 */
	private static function unassigned(): array {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local test fixture, not a remote URL.
		$json = file_get_contents( dirname( __DIR__, 2 ) . '/fixtures/unicode/unassigned.json' );
		$data = is_string( $json ) ? json_decode( $json, true ) : null;
		self::assertIsArray( $data, 'The list of unassigned code points is unreadable.' );
		self::assertIsString( $data['unicode'] ?? null );
		self::assertIsArray( $data['unassigned'] ?? null );

		$ranges = array();
		foreach ( $data['unassigned'] as $run ) {
			$bounds   = explode( '..', (string) $run );
			$ranges[] = array( (int) hexdec( $bounds[0] ), (int) hexdec( $bounds[1] ?? $bounds[0] ) );
		}

		return array(
			'unicode' => $data['unicode'],
			'ranges'  => $ranges,
		);
	}

	/**
	 * @param array<int, array{0: int, 1: int}> $ranges
	 */
	private static function is_in( array $ranges, int $code_point ): bool {
		foreach ( $ranges as [ $first, $last ] ) {
			if ( $code_point >= $first && $code_point <= $last ) {
				return true;
			}
		}

		return false;
	}
}
