<?php
/**
 * The trend of the account's traffic over the period: a line for each of
 * impressions, interactions and AR sessions, with the period before it dashed,
 * the period's key figures, and the same numbers as a table.
 *
 * Drawn on the server as inline SVG, so that no chart library is loaded and the
 * chart is part of the page when the script is not. The script only makes it a
 * toggle: it shows one series at a time (see `src/admin/overview.js`).
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Admin\Overview;

use Arkid\CatalogueLink\Api\StatsDto;
use Arkid\CatalogueLink\Api\StatsSeries;

defined( 'ABSPATH' ) || exit;

final class TrendChart {

	/** The series, in the order of the toggle. */
	public const SERIES = array( 'impressions', 'interactions', 'ar' );

	/** The plot's own coordinates; the SVG scales them to the card. */
	public const WIDTH  = 600;
	public const HEIGHT = 180;

	/** Room above the highest point, so the stroke is not cut off. */
	public const TOP = 10;

	public function __construct( private readonly StatsDto $stats ) {}

	/**
	 * What a series is called.
	 *
	 * @param string $series One of `SERIES`.
	 */
	public static function label( string $series ): string {
		return match ( $series ) {
			'interactions' => __( 'Interactions', 'arkid-catalogue-link' ),
			'ar'           => __( 'AR sessions', 'arkid-catalogue-link' ),
			default        => __( 'Impressions', 'arkid-catalogue-link' ),
		};
	}

	/**
	 * One series of the answer.
	 *
	 * @param string $series One of `SERIES`.
	 */
	public static function series_of( StatsDto $stats, string $series ): StatsSeries {
		return match ( $series ) {
			'interactions' => $stats->interactions,
			'ar'           => $stats->ar,
			default        => $stats->impressions,
		};
	}

	/**
	 * A line through the values, eased between neighbours: the curve ARkid's own
	 * statistics draw. `$max` is the value at the top of the plot.
	 *
	 * @param array<int, int> $values One value for each day, oldest first.
	 * @param int             $max    The highest value of the plot; at least 1.
	 *
	 * @return string The `d` attribute of a path, '' without values.
	 */
	public static function line_path( array $values, int $max ): string {
		$values = array_values( $values );
		$count  = count( $values );
		if ( 0 === $count ) {
			return '';
		}

		$max  = max( 1, $max );
		$step = $count > 1 ? self::WIDTH / ( $count - 1 ) : 0;
		$y    = static fn( int $value ): float => self::HEIGHT - ( $value / $max ) * ( self::HEIGHT - self::TOP );

		$path = 'M0 ' . self::coordinate( $y( $values[0] ) );
		for ( $i = 1; $i < $count; $i++ ) {
			$from  = ( $i - 1 ) * $step;
			$to    = $i * $step;
			$half  = $step / 2;
			$path .= sprintf(
				' C%1$s %2$s %3$s %4$s %5$s %6$s',
				self::coordinate( $from + $half ),
				self::coordinate( $y( $values[ $i - 1 ] ) ),
				self::coordinate( $to - $half ),
				self::coordinate( $y( $values[ $i ] ) ),
				self::coordinate( $to ),
				self::coordinate( $y( $values[ $i ] ) )
			);
		}

		return $path;
	}

	/**
	 * A coordinate with at most two decimals, always with a point: a path must
	 * not read a locale's decimal comma.
	 */
	private static function coordinate( float $value ): string {
		$text = rtrim( rtrim( sprintf( '%.2F', $value ), '0' ), '.' );

		return '' === $text || '-0' === $text ? '0' : $text;
	}

	/**
	 * The value at the top of the plot of a series: the highest of the period and
	 * the one before, so that the two lines can be compared.
	 */
	public static function top_of( StatsSeries $series ): int {
		return max( array_merge( array( 1 ), $series->series, $series->before_series ) );
	}

	/**
	 * The key figures of a series for its panel.
	 *
	 * @param string $series One of `SERIES`.
	 *
	 * @return array<int, array{label: string, value: string, tone: string}> `tone` is 'up', 'down' or ''.
	 */
	public function figures( string $series ): array {
		$data   = self::series_of( $this->stats, $series );
		$days   = $this->days();
		$change = $data->percent_change();
		$rate   = Format::share( $this->stats->interactions->total, $this->stats->impressions->total );
		$peak   = self::peak( $data->series );

		return array(
			array(
				'label' => Format::period( $days ),
				'value' => number_format_i18n( $data->total ),
				'tone'  => '',
			),
			array(
				'label' => __( 'Daily average', 'arkid-catalogue-link' ),
				'value' => number_format_i18n( (int) floor( $data->total / $days + 0.5 ) ),
				'tone'  => '',
			),
			array(
				'label' => __( 'vs previous period', 'arkid-catalogue-link' ),
				'value' => null === $change ? Format::DASH : Format::signed_percent( $change ),
				'tone'  => null === $change || 0 === $change ? '' : ( $change > 0 ? 'up' : 'down' ),
			),
			array(
				'label' => __( 'Interaction rate', 'arkid-catalogue-link' ),
				'value' => null === $rate ? Format::DASH : $rate . '%',
				'tone'  => '',
			),
			array(
				'label' => __( 'Peak day', 'arkid-catalogue-link' ),
				'value' => $data->total > 0 && null !== $peak
					? sprintf(
						/* translators: 1: the number of events on the busiest day, 2: that day, for example "Mar 3" */
						__( '%1$s on %2$s', 'arkid-catalogue-link' ),
						number_format_i18n( $data->series[ $peak ] ),
						$this->day_label( $peak )
					)
					: Format::DASH,
				'tone'  => '',
			),
		);
	}

	/**
	 * The index of the busiest day, the first when several are, or null for none.
	 *
	 * @param array<int, int> $values
	 */
	public static function peak( array $values ): ?int {
		$values = array_values( $values );
		if ( array() === $values ) {
			return null;
		}
		$index = array_search( max( $values ), $values, true );

		return false === $index ? null : $index;
	}

	/**
	 * The number of days the period covers.
	 */
	private function days(): int {
		return max( 1, $this->stats->days > 0 ? $this->stats->days : count( $this->stats->dates ) );
	}

	/**
	 * A day of the period as it is read on an axis: "Mar 3".
	 *
	 * The dates are calendar days, so they are written in UTC, the same whatever
	 * zone the site is in.
	 */
	private function day_label( int $index ): string {
		$date = $this->stats->dates[ $index ] ?? '';
		$time = '' === $date ? false : \DateTimeImmutable::createFromFormat( '!Y-m-d', substr( $date, 0, 10 ), new \DateTimeZone( 'UTC' ) );
		if ( false === $time ) {
			return $date;
		}

		$text = wp_date(
			_x( 'M j', 'a day on the axis of the trend chart, in PHP date format', 'arkid-catalogue-link' ),
			$time->getTimestamp(),
			new \DateTimeZone( 'UTC' )
		);

		return false === $text ? $date : $text;
	}

	/**
	 * The chart as HTML: a title, the toggle, and one panel for each series.
	 */
	public function render(): string {
		$buttons = '';
		$panels  = '';
		foreach ( self::SERIES as $position => $series ) {
			$buttons .= sprintf(
				'<button type="button" class="button arkid-catalogue-link__trend-mode" data-series="%1$s" aria-pressed="%2$s">%3$s</button>',
				esc_attr( $series ),
				0 === $position ? 'true' : 'false',
				esc_html( self::label( $series ) )
			);
			$panels .= $this->panel( $series );
		}

		return sprintf(
			'<div class="arkid-catalogue-link__trend" data-arkid-trend>'
			. '<div class="arkid-catalogue-link__card-head"><h2 class="arkid-catalogue-link__card-title">%1$s</h2>'
			// Shown by the script: without it every series is on the page, one under the other.
			. '<div class="arkid-catalogue-link__trend-modes" role="group" aria-label="%2$s" hidden>%3$s</div></div>%4$s</div>',
			esc_html__( 'Trend', 'arkid-catalogue-link' ),
			esc_attr__( 'Series to show', 'arkid-catalogue-link' ),
			$buttons,
			$panels
		);
	}

	private function panel( string $series ): string {
		$data  = self::series_of( $this->stats, $series );
		$days  = $this->days();
		$top   = self::top_of( $data );
		$line  = self::line_path( $data->series, $top );
		$prior = self::line_path( $data->before_series, $top );
		$label = self::label( $series );
		$id    = 'arkid-trend-' . $series;

		$summary = sprintf(
			/* translators: 1: what is counted, for example "Impressions", 2: the total, 3: the period, for example "Last 30 days" */
			__( '%1$s: %2$s. %3$s.', 'arkid-catalogue-link' ),
			$label,
			number_format_i18n( $data->total ),
			Format::period( $days )
		);

		$grid = '';
		foreach ( array( 0.25, 0.5, 0.75, 1 ) as $share ) {
			$y     = self::coordinate( self::HEIGHT - $share * ( self::HEIGHT - self::TOP ) );
			$grid .= sprintf( '<line class="arkid-catalogue-link__trend-grid" x1="0" x2="%1$d" y1="%2$s" y2="%2$s" />', self::WIDTH, $y );
		}
		$grid .= sprintf( '<line class="arkid-catalogue-link__trend-grid" x1="0" x2="%1$d" y1="%2$d" y2="%2$d" />', self::WIDTH, self::HEIGHT );

		$paths = '';
		if ( '' !== $line ) {
			$paths .= sprintf( '<path class="arkid-catalogue-link__trend-area" d="%s" />', esc_attr( $line . sprintf( ' L%d %d L0 %d Z', self::WIDTH, self::HEIGHT, self::HEIGHT ) ) );
		}
		if ( '' !== $prior ) {
			$paths .= sprintf( '<path class="arkid-catalogue-link__trend-prior" d="%s" />', esc_attr( $prior ) );
		}
		if ( '' !== $line ) {
			$paths .= sprintf( '<path class="arkid-catalogue-link__trend-line" d="%s" />', esc_attr( $line ) );
		}

		$figures = '';
		foreach ( $this->figures( $series ) as $figure ) {
			$figures .= sprintf(
				'<div><dt class="arkid-catalogue-link__trend-figure-label">%1$s</dt><dd class="arkid-catalogue-link__trend-figure-value%2$s">%3$s</dd></div>',
				esc_html( $figure['label'] ),
				'' === $figure['tone'] ? '' : ' arkid-catalogue-link__change-' . esc_attr( $figure['tone'] ),
				esc_html( $figure['value'] )
			);
		}

		return sprintf(
			'<div class="arkid-catalogue-link__trend-panel" data-series="%1$s">'
			. '<h3 class="arkid-catalogue-link__trend-title">%2$s</h3>'
			. '<p class="arkid-catalogue-link__trend-legend"><span><i class="arkid-catalogue-link__trend-key is-period"></i>%3$s</span> <span><i class="arkid-catalogue-link__trend-key is-prior"></i>%4$s</span></p>'
			. '<svg class="arkid-catalogue-link__trend-plot" viewBox="0 0 %5$d %6$d" preserveAspectRatio="none" role="img" focusable="false" aria-labelledby="%7$s-title">'
			. '<title id="%7$s-title">%8$s</title>%9$s%10$s</svg>'
			. '<div class="arkid-catalogue-link__trend-axis" aria-hidden="true">%11$s</div>'
			. '<dl class="arkid-catalogue-link__trend-figures">%12$s</dl>'
			. '<details class="arkid-catalogue-link__trend-data"><summary>%13$s</summary>%14$s</details>'
			. '</div>',
			esc_attr( $series ),
			esc_html( $label ),
			esc_html( Format::period( $days ) ),
			esc_html(
				sprintf(
					/* translators: %s: a number of days */
					_n( 'The %s day before', 'The %s days before', $days, 'arkid-catalogue-link' ),
					number_format_i18n( $days )
				)
			),
			self::WIDTH,
			self::HEIGHT,
			esc_attr( $id ),
			esc_html( $summary ),
			$grid,
			$paths,
			$this->axis(),
			$figures,
			esc_html__( 'Show the numbers as a table', 'arkid-catalogue-link' ),
			$this->table( $series )
		);
	}

	/**
	 * Five dates along the bottom of the plot.
	 */
	private function axis(): string {
		$last = count( $this->stats->dates ) - 1;
		if ( $last < 0 ) {
			return '';
		}

		$html = '';
		foreach ( array( 0, 0.25, 0.5, 0.75, 1 ) as $share ) {
			$html .= '<span>' . esc_html( $this->day_label( (int) round( $share * $last ) ) ) . '</span>';
		}

		return $html;
	}

	/**
	 * The numbers of the plot, for whoever cannot read a drawing.
	 */
	private function table( string $series ): string {
		$data = self::series_of( $this->stats, $series );

		$rows = '';
		foreach ( array_values( $data->series ) as $index => $value ) {
			$before = array_values( $data->before_series )[ $index ] ?? null;
			$rows  .= sprintf(
				'<tr><th scope="row">%1$s</th><td>%2$s</td><td>%3$s</td></tr>',
				esc_html( isset( $this->stats->dates[ $index ] ) ? $this->day_label( $index ) : (string) ( $index + 1 ) ),
				esc_html( number_format_i18n( $value ) ),
				esc_html( null === $before ? Format::DASH : number_format_i18n( $before ) )
			);
		}

		return sprintf(
			'<table class="widefat striped arkid-catalogue-link__trend-table"><caption class="screen-reader-text">%1$s</caption><thead><tr><th scope="col">%2$s</th><th scope="col">%3$s</th><th scope="col">%4$s</th></tr></thead><tbody>%5$s</tbody></table>',
			esc_html( self::label( $series ) ),
			esc_html__( 'Day', 'arkid-catalogue-link' ),
			esc_html( Format::period( $this->days() ) ),
			esc_html__( 'Previous period', 'arkid-catalogue-link' ),
			$rows
		);
	}
}
