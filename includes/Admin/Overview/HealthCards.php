<?php
/**
 * The two cards of the Overview that say how far the shop is: the coverage meter
 * and "needs attention".
 *
 * Both only say what is known. A match is a name that looks alike, so it is
 * called a possible match and is never counted as live; a count that could not be
 * made is left out and not shown as zero.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Admin\Overview;

use Arkid\CatalogueLink\Admin\ProductListViews;
use Arkid\CatalogueLink\Admin\ViewersListTable;
use Arkid\CatalogueLink\Admin\ViewersPage;
use Arkid\CatalogueLink\PostMeta;

defined( 'ABSPATH' ) || exit;

final class HealthCards {

	public function __construct( private readonly Health $health ) {}

	/**
	 * The products of the shop with the viewers they may have: live, and possible
	 * matches still to review. '' when the matches are not known, which leaves
	 * a meter that would claim more than is known.
	 */
	public function coverage(): string {
		$matches = $this->health->matches();
		if ( null === $matches ) {
			return '';
		}

		$live     = $this->health->live();
		$possible = count( $matches->ids );
		$total    = $live + $possible;
		// The scan stops after a number of products, so there may be more matches than it found.
		$more = $matches->truncated ? '+' : '';

		$lead = 0 === $total
			? esc_html__( 'None of your products has a 3D model in ARkid yet.', 'arkid-catalogue-link' )
			: sprintf(
				/* translators: 1: how many products show a viewer, 2: how many products have or may have one */
				esc_html__( '%1$s of %2$s products with a 3D model show a viewer.', 'arkid-catalogue-link' ),
				'<strong>' . esc_html( number_format_i18n( $live ) ) . '</strong>',
				esc_html( number_format_i18n( $total ) . $more )
			);

		$review = '';
		if ( $possible > 0 ) {
			$review = sprintf(
				'<p><a class="button button-primary" href="%1$s">%2$s</a></p>',
				esc_url( self::products_url( ProductListViews::STATE_MATCH ) ),
				esc_html(
					sprintf(
						/* translators: %s: how many products may have a viewer, for example "12" or "2,000+" */
						_n( 'Review %s match', 'Review %s matches', $possible, 'arkid-catalogue-link' ),
						number_format_i18n( $possible ) . $more
					)
				)
			);
		}

		return sprintf(
			'<div class="postbox arkid-catalogue-link__card"><div class="postbox-header"><h2 class="hndle">%1$s</h2></div><div class="inside"><p class="arkid-catalogue-link__lead">%2$s</p><meter class="arkid-catalogue-link__meter" min="0" max="%3$d" value="%4$d" aria-label="%5$s">%4$d / %3$d</meter><ul class="arkid-catalogue-link__legend"><li class="arkid-catalogue-link__legend-item"><span>%6$s</span> <strong>%7$s</strong></li><li class="arkid-catalogue-link__legend-item"><span>%8$s</span> <strong>%9$s</strong></li></ul>%10$s</div></div>',
			esc_html__( 'Coverage', 'arkid-catalogue-link' ),
			$lead, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
			max( 1, $total ),
			$live,
			esc_attr__( 'Products with a viewer, of the products that have a 3D model', 'arkid-catalogue-link' ),
			esc_html__( 'Live on a product page', 'arkid-catalogue-link' ),
			esc_html( number_format_i18n( $live ) ),
			esc_html__( 'Possible matches to review', 'arkid-catalogue-link' ),
			esc_html( number_format_i18n( $possible ) . $more ),
			$review // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
		);
	}

	/**
	 * What the merchant may want to look at, each with the list that shows it.
	 * When nothing is wrong the card says so; when something could not be counted,
	 * a "nothing" would be a guess and there is no card.
	 *
	 * @param bool $known Whether the account's viewers could be read: without them a "nothing" would be a guess.
	 */
	public function attention( bool $known ): string {
		$items = array();

		$products = $this->health->attention();
		if ( $products > 0 ) {
			$items[] = array(
				$products,
				sprintf(
					/* translators: %s: how many products */
					_n( '%s product has a viewer that its page cannot show.', '%s products have a viewer that their pages cannot show.', $products, 'arkid-catalogue-link' ),
					number_format_i18n( $products )
				),
				self::products_url( ProductListViews::STATE_ATTENTION ),
				__( 'Review these products', 'arkid-catalogue-link' ),
			);
		}

		$quiet = $this->health->quiet_viewers();
		if ( null !== $quiet && $quiet > 0 ) {
			$items[] = array(
				$quiet,
				sprintf(
					/* translators: %s: how many viewers */
					_n( '%s viewer had no interactions in the last 30 days.', '%s viewers had no interactions in the last 30 days.', $quiet, 'arkid-catalogue-link' ),
					number_format_i18n( $quiet )
				),
				self::viewers_url( ViewersListTable::SHOW_QUIET ),
				__( 'See these viewers', 'arkid-catalogue-link' ),
			);
		}

		$unlinked = $this->health->unlinked_viewers();
		if ( null !== $unlinked && $unlinked > 0 ) {
			$items[] = array(
				$unlinked,
				sprintf(
					/* translators: %s: how many viewers */
					_n( '%s viewer is not shown on any product.', '%s viewers are not shown on any product.', $unlinked, 'arkid-catalogue-link' ),
					number_format_i18n( $unlinked )
				),
				self::viewers_url( ViewersListTable::SHOW_UNLINKED ),
				__( 'Link these viewers', 'arkid-catalogue-link' ),
			);
		}

		// Without the statistics the quiet viewers were not counted, so "nothing" is not known.
		if ( array() === $items && ( ! $known || null === $quiet ) ) {
			return '';
		}

		$body = '<p>' . esc_html__( 'Nothing needs your attention.', 'arkid-catalogue-link' ) . '</p>';
		if ( array() !== $items ) {
			$body = '<ul class="arkid-catalogue-link__attention">';
			foreach ( $items as [ , $text, $url, $action ] ) {
				$body .= sprintf(
					'<li class="arkid-catalogue-link__item"><div><p class="arkid-catalogue-link__line">%1$s</p><a href="%2$s">%3$s</a></div></li>',
					esc_html( $text ),
					esc_url( $url ),
					esc_html( $action )
				);
			}
			$body .= '</ul>';
		}

		return '<div class="postbox arkid-catalogue-link__card"><div class="postbox-header"><h2 class="hndle">'
			. esc_html__( 'Needs attention', 'arkid-catalogue-link' )
			. '</h2></div><div class="inside">' . $body . '</div></div>';
	}

	/**
	 * The Products list in one of the ARkid views.
	 *
	 * @param string $state One of `ProductListViews::STATE_*`.
	 */
	public static function products_url( string $state ): string {
		return admin_url(
			'edit.php?' . http_build_query(
				array(
					'post_type'                => PostMeta::POST_TYPE,
					ProductListViews::QUERY_VAR => $state,
				),
				'',
				'&',
				PHP_QUERY_RFC3986
			)
		);
	}

	/**
	 * The viewers list in one of its views.
	 *
	 * @param string $show One of `ViewersListTable::SHOW_*`.
	 */
	public static function viewers_url( string $show ): string {
		return admin_url( 'admin.php?page=' . ViewersPage::MENU_SLUG . '&show=' . rawurlencode( $show ) );
	}
}
