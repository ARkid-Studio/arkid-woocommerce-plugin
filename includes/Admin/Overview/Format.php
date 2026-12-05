<?php
/**
 * How the Overview writes numbers, times and changes.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Admin\Overview;

defined( 'ABSPATH' ) || exit;

final class Format {

	/** What stands where there is nothing to say: no time, no base to compare with. */
	public const DASH = '–';

	/**
	 * A time as "48 s", "2 min" or "1 min 12 s", or a dash for none.
	 */
	public static function duration( float $seconds ): string {
		$whole = (int) floor( $seconds + 0.5 );
		if ( $whole <= 0 ) {
			return self::DASH;
		}

		$rest = $whole % 60;
		if ( $whole < 60 ) {
			return self::seconds( $rest );
		}

		$minutes = sprintf(
			/* translators: %s: a number of minutes */
			_x( '%s min', 'a duration in minutes', 'arkid-catalogue-link' ),
			number_format_i18n( intdiv( $whole, 60 ) )
		);

		return 0 === $rest ? $minutes : $minutes . ' ' . self::seconds( $rest );
	}

	private static function seconds( int $seconds ): string {
		return sprintf(
			/* translators: %s: a number of seconds */
			_x( '%s s', 'a duration in seconds', 'arkid-catalogue-link' ),
			number_format_i18n( $seconds )
		);
	}

	/**
	 * A whole number of percent with its sign: "+12%", "−8%", "0%".
	 */
	public static function signed_percent( int $percent ): string {
		$sign = $percent > 0 ? '+' : ( $percent < 0 ? '−' : '' );

		return $sign . number_format_i18n( abs( $percent ) ) . '%';
	}

	/**
	 * Share of `$part` in `$whole`, in whole percent, rounded half up as
	 * JavaScript's `Math.round` does; null when there is no whole.
	 */
	public static function share( int $part, int $whole ): ?int {
		return $whole > 0 ? (int) floor( ( $part / $whole ) * 100 + 0.5 ) : null;
	}

	/**
	 * "Last 30 days".
	 */
	public static function period( int $days ): string {
		return sprintf(
			/* translators: %s: a number of days */
			_n( 'Last %s day', 'Last %s days', $days, 'arkid-catalogue-link' ),
			number_format_i18n( $days )
		);
	}

	/**
	 * "vs the previous 30 days".
	 */
	public static function versus_previous( int $days ): string {
		return sprintf(
			/* translators: %s: a number of days */
			_n( 'vs the previous %s day', 'vs the previous %s days', $days, 'arkid-catalogue-link' ),
			number_format_i18n( $days )
		);
	}
}
