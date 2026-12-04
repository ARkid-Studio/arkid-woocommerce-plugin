<?php
/**
 * The cards of the Overview that come from ARkid's statistics: the key figures,
 * the busiest viewers, the brands without a viewer yet and the newest products
 * of the catalogue.
 *
 * Everything in them is data of the merchant's own account (numbers, names,
 * pictures), shown as text and as images from ARkid's cloud host; none of it is
 * HTML, and nothing in them links anywhere but into wp-admin.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Admin\Overview;

use Arkid\CatalogueLink\Admin\PreviewButton;
use Arkid\CatalogueLink\Admin\ViewersPage;
use Arkid\CatalogueLink\Api\EmbedDto;
use Arkid\CatalogueLink\Api\StatsDto;
use Arkid\CatalogueLink\Api\StatsSeries;
use Arkid\CatalogueLink\Frontend\IframeFactory;
use Arkid\CatalogueLink\Links\ProductLinks;
use Arkid\CatalogueLink\PostMeta;
use Arkid\CatalogueLink\Support\Url;

defined( 'ABSPATH' ) || exit;

final class StatsCards {

	/** How many viewers the ranking lists. */
	public const TOP = 5;

	/**
	 * @param array<int, EmbedDto>     $embeds         The viewers of the account.
	 * @param array<int|string, int>   $product_counts How many products show each viewer, by lower-case viewer id.
	 */
	public function __construct(
		private readonly StatsDto $stats,
		private readonly array $embeds,
		private readonly array $product_counts,
		private readonly IframeFactory $iframes
	) {}

	/**
	 * The viewers with the most interactions in the period.
	 *
	 * ARkid's list holds every viewer that was viewed in the period, and may name
	 * one the account no longer has: those are left out, as are the viewers that
	 * nobody interacted with. Ties go to the viewer with more impressions, then to
	 * the one with the lower number.
	 *
	 * @param array<int, EmbedDto> $embeds The viewers of the account.
	 *
	 * @return array<int, array{embed: EmbedDto, interactions: int, impressions: int}>
	 */
	public static function rank( StatsDto $stats, array $embeds, int $limit = self::TOP ): array {
		$by_id = array();
		foreach ( $embeds as $embed ) {
			$by_id[ ProductLinks::key( $embed->embed_id ) ] = $embed;
		}

		$ranked = array();
		foreach ( $stats->embeds as $row ) {
			$embed = $by_id[ ProductLinks::key( $row['embed_id'] ) ] ?? null;
			if ( null === $embed || $row['interactions'] <= 0 ) {
				continue;
			}
			$ranked[] = array(
				'embed'        => $embed,
				'interactions' => $row['interactions'],
				'impressions'  => $row['impressions'],
			);
		}

		usort(
			$ranked,
			static fn( array $a, array $b ): int => array( $b['interactions'], $b['impressions'], $a['embed']->row_number )
				<=> array( $a['interactions'], $a['impressions'], $b['embed']->row_number )
		);

		return array_slice( $ranked, 0, max( 0, $limit ) );
	}

	/**
	 * The key figures: three counts with their change from the period before, and
	 * how long a shopper spends with a viewer and in AR.
	 */
	public function kpis(): string {
		$days  = max( 1, $this->stats->days );
		$cards = '';
		foreach ( TrendChart::SERIES as $series ) {
			$data   = TrendChart::series_of( $this->stats, $series );
			$cards .= $this->kpi( TrendChart::label( $series ), number_format_i18n( $data->total ), $this->change( $data, $days ) );
		}

		$cards .= $this->kpi(
			__( 'Average interaction time', 'arkid-catalogue-link' ),
			Format::duration( $this->stats->avg_interaction_seconds ),
			esc_html__( 'per shopper who interacts', 'arkid-catalogue-link' )
		);
		// An older API does not send the time in AR, and a card without a number would say nothing.
		if ( null !== $this->stats->avg_ar_seconds ) {
			$cards .= $this->kpi(
				__( 'Average AR session', 'arkid-catalogue-link' ),
				Format::duration( $this->stats->avg_ar_seconds ),
				esc_html__( 'per AR session', 'arkid-catalogue-link' )
			);
		}

		return '<div class="arkid-catalogue-link__kpis">' . $cards . '</div>';
	}

	/**
	 * @param string $label The name of the figure.
	 * @param string $value The figure, as text.
	 * @param string $note  What stands under it, as HTML that is already escaped.
	 */
	private function kpi( string $label, string $value, string $note ): string {
		return sprintf(
			'<div class="postbox arkid-catalogue-link__card arkid-catalogue-link__kpi"><div class="inside"><p class="arkid-catalogue-link__kpi-label">%1$s</p><p class="arkid-catalogue-link__kpi-value">%2$s</p><p class="arkid-catalogue-link__kpi-note">%3$s</p></div></div>',
			esc_html( $label ),
			esc_html( $value ),
			$note
		);
	}

	/**
	 * How the period compares with the one before it, in words and with an arrow,
	 * so that the direction is never told by a colour alone. HTML, escaped.
	 */
	private function change( StatsSeries $data, int $days ): string {
		$change = $data->percent_change();
		if ( null === $change ) {
			return esc_html__( 'No data for the period before', 'arkid-catalogue-link' );
		}

		$versus = esc_html( Format::versus_previous( $days ) );
		if ( 0 === $change ) {
			return '<strong>0%</strong> ' . $versus;
		}

		return sprintf(
			'<strong class="%1$s"><span aria-hidden="true">%2$s</span><span class="screen-reader-text">%3$s </span>%4$s</strong> %5$s',
			$change > 0 ? 'arkid-catalogue-link__change-up' : 'arkid-catalogue-link__change-down',
			$change > 0 ? '↑' : '↓',
			esc_html( $change > 0 ? __( 'Up', 'arkid-catalogue-link' ) : __( 'Down', 'arkid-catalogue-link' ) ),
			esc_html( number_format_i18n( abs( $change ) ) . '%' ),
			$versus
		);
	}

	/**
	 * The ranking of the viewers by interactions.
	 */
	public function top_viewers(): string {
		$ranked = self::rank( $this->stats, $this->embeds );
		$days   = max( 1, $this->stats->days );

		$head = sprintf(
			'<div class="postbox-header"><h2 class="hndle">%1$s</h2><a class="arkid-catalogue-link__card-link" href="%2$s">%3$s</a></div>',
			esc_html__( 'Top viewers', 'arkid-catalogue-link' ),
			esc_url( admin_url( 'admin.php?page=' . ViewersPage::MENU_SLUG . '&orderby=interactions&order=desc' ) ),
			esc_html__( 'All viewers', 'arkid-catalogue-link' )
		);

		if ( array() === $ranked ) {
			$body = '<p class="description">' . esc_html__( 'No viewer has had an interaction in this period yet.', 'arkid-catalogue-link' ) . '</p>';
		} else {
			$top  = max( 1, $ranked[0]['interactions'] );
			$body = '<ol class="arkid-catalogue-link__ranking">';
			foreach ( $ranked as $index => $row ) {
				$body .= $this->ranked_item( $index + 1, $row['embed'], $row['interactions'], $top );
			}
			$body .= '</ol>';
		}

		$note = sprintf(
			/* translators: %s: a number of days */
			_n( 'Interactions in the last %s day.', 'Interactions in the last %s days.', $days, 'arkid-catalogue-link' ),
			number_format_i18n( $days )
		);

		return '<div class="postbox arkid-catalogue-link__card">' . $head . '<div class="inside">' . $body . '<p class="description">' . esc_html( $note ) . '</p></div></div>';
	}

	private function ranked_item( int $rank, EmbedDto $embed, int $interactions, int $top ): string {
		$name     = '' === $embed->product_name ? $embed->embed_id : $embed->product_name;
		$label    = trim( $embed->brand_name . ' ' . $embed->product_name );
		$preview  = PreviewButton::attributes( $this->iframes, $embed->embed_url, '' === $label ? $embed->embed_id : $label, $embed->edit_url, $embed->analytics_url );
		$products = $this->product_counts[ ProductLinks::key( $embed->embed_id ) ] ?? 0;

		$title = '' === $preview
			? esc_html( $name )
			: sprintf(
				'<button type="button" class="button-link arkid-catalogue-link__preview" aria-haspopup="dialog" aria-label="%1$s" %2$s>%3$s</button>',
				esc_attr(
					sprintf(
						/* translators: %s: product name */
						__( 'Preview %s', 'arkid-catalogue-link' ),
						$name
					)
				),
				$preview, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped attribute by attribute in PreviewButton::attributes().
				esc_html( $name )
			);

		$shown_on = esc_html__( 'Not shown on a product', 'arkid-catalogue-link' );
		$url      = ProductLinks::products_url( $embed->embed_id );
		if ( $products > 0 && '' !== $url ) {
			$shown_on = sprintf(
				'<a href="%1$s">%2$s</a>',
				esc_url( $url ),
				esc_html(
					sprintf(
						/* translators: %s: how many products show the viewer */
						_n( 'Shown on %s product', 'Shown on %s products', $products, 'arkid-catalogue-link' ),
						number_format_i18n( $products )
					)
				)
			);
		}

		return sprintf(
			'<li class="arkid-catalogue-link__item"><span class="arkid-catalogue-link__rank">%1$s</span>%2$s<div class="arkid-catalogue-link__grow"><p class="arkid-catalogue-link__item-title">%3$s%4$s</p><div class="arkid-catalogue-link__bar" aria-hidden="true"><span style="inline-size:%5$s%%"></span></div><p class="description">%6$s</p></div><strong class="arkid-catalogue-link__figure">%7$s</strong></li>',
			esc_html( number_format_i18n( $rank ) ),
			self::image( $embed->image, 'arkid-catalogue-link__avatar' ),
			$title, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
			'' === $embed->brand_name ? '' : ' <span class="description">' . esc_html( $embed->brand_name ) . '</span>',
			esc_attr( (string) round( $interactions / $top * 100, 1 ) ),
			$shown_on, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
			esc_html( number_format_i18n( $interactions ) )
		);
	}

	/**
	 * The brands of ARkid's catalogue that the account has no viewer of, each with
	 * a way to look for that brand's products in the shop.
	 */
	public function unused_brands(): string {
		$head = '<div class="postbox-header"><h2 class="hndle">' . esc_html__( 'Brands without a viewer', 'arkid-catalogue-link' ) . '</h2></div>';
		$lead = '<p class="description">' . esc_html__( 'Brands in the ARkid catalogue with 3D models of products you may sell.', 'arkid-catalogue-link' ) . '</p>';

		if ( array() === $this->stats->unused_brands ) {
			return '<div class="postbox arkid-catalogue-link__card">' . $head . '<div class="inside">' . $lead . '<p>' . esc_html__( 'Every brand you can use has a viewer already.', 'arkid-catalogue-link' ) . '</p></div></div>';
		}

		$items = '';
		foreach ( $this->stats->unused_brands as $brand ) {
			if ( '' === $brand['name'] ) {
				continue;
			}
			$logo   = Url::thumbnail( $brand['logo'] );
			$items .= sprintf(
				'<li class="arkid-catalogue-link__item">%1$s<div class="arkid-catalogue-link__grow"><p class="arkid-catalogue-link__item-title">%2$s</p><p class="description">%3$s</p></div><a class="button" href="%4$s" aria-label="%5$s">%6$s</a></li>',
				'' === $logo
					? '<span class="arkid-catalogue-link__initials" aria-hidden="true">' . esc_html( self::initials( $brand['name'] ) ) . '</span>'
					: self::image( $logo, 'arkid-catalogue-link__logo' ),
				esc_html( $brand['name'] ),
				esc_html(
					sprintf(
						/* translators: %s: a number of 3D models */
						_n( '%s model', '%s models', $brand['products'], 'arkid-catalogue-link' ),
						number_format_i18n( $brand['products'] )
					)
				),
				esc_url( self::search_url( $brand['name'] ) ),
				esc_attr(
					sprintf(
						/* translators: %s: a brand name */
						__( 'Find products of %s', 'arkid-catalogue-link' ),
						$brand['name']
					)
				),
				esc_html__( 'Find products', 'arkid-catalogue-link' )
			);
		}

		return '<div class="postbox arkid-catalogue-link__card">' . $head . '<div class="inside">' . $lead . '<ul class="arkid-catalogue-link__list">' . $items . '</ul></div></div>';
	}

	/**
	 * The newest products of the catalogue, and whether the account has made a
	 * viewer of each.
	 */
	public function latest_products(): string {
		if ( array() === $this->stats->latest_products ) {
			return '';
		}

		$items = '';
		foreach ( $this->stats->latest_products as $product ) {
			$badges = '';
			if ( '' !== $product['type'] && 'pdp' !== $product['type'] ) {
				$badges .= '<span class="arkid-catalogue-link__badge">' . esc_html( strtoupper( $product['type'] ) ) . '</span> ';
			}
			if ( $product['embedded'] ) {
				$badges .= '<span class="arkid-catalogue-link__badge arkid-catalogue-link__badge--ok">' . esc_html__( 'Viewer created', 'arkid-catalogue-link' ) . '</span>';
			}

			$items .= sprintf(
				'<li class="arkid-catalogue-link__model">%1$s<div><p class="description arkid-catalogue-link__line">%2$s</p><p class="arkid-catalogue-link__item-title">%3$s</p><p class="arkid-catalogue-link__line">%4$s</p></div></li>',
				self::image( $product['image'], 'arkid-catalogue-link__model-image' ),
				esc_html( $product['brand_name'] ),
				esc_html( $product['name'] ),
				$badges // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
			);
		}

		return '<div class="postbox arkid-catalogue-link__card"><div class="postbox-header"><h2 class="hndle">'
			. esc_html__( 'Latest products in the catalogue', 'arkid-catalogue-link' )
			. '</h2></div><div class="inside"><ul class="arkid-catalogue-link__models">' . $items . '</ul></div></div>';
	}

	/**
	 * A picture from ARkid, or nothing when its address is not https on one of
	 * ARkid's hosts.
	 */
	private static function image( string $url, string $css_class ): string {
		$url = Url::thumbnail( $url );

		return '' === $url
			? ''
			: sprintf( '<img class="%1$s" src="%2$s" alt="" width="40" height="40" loading="lazy" />', esc_attr( $css_class ), esc_url( $url ) );
	}

	/**
	 * The first letters of a brand, for the circle that stands where it has no logo.
	 */
	private static function initials( string $name ): string {
		// Two characters as a person counts them, whether or not mbstring is installed.
		return 1 === preg_match( '/^\X{1,2}/u', $name, $found ) ? $found[0] : '';
	}

	/**
	 * The Products list searched for a brand.
	 */
	public static function search_url( string $brand ): string {
		return admin_url(
			'edit.php?' . http_build_query(
				array(
					'post_type' => PostMeta::POST_TYPE,
					's'         => $brand,
				),
				'',
				'&',
				PHP_QUERY_RFC3986
			)
		);
	}
}
