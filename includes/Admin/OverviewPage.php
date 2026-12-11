<?php
/**
 * Admin page: WooCommerce → ARkid Overview.
 *
 * The start page of the plugin: how the viewers are used (impressions,
 * interactions and AR sessions with their change from the period before, a
 * trend, the busiest viewers, the brands and products of the catalogue the
 * account has not used yet), how far the shop is (the coverage and what needs
 * attention), and the three steps to get a viewer on a product page.
 *
 * It is made of what `GET /api/ecom/stats` and the shop's own database say, and
 * of the plugin's own words. Each source stands alone: when ARkid cannot give the
 * statistics, the counts of the shop and the steps are still there, and the page
 * says what is missing.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Admin;

use Arkid\CatalogueLink\Admin\Overview\Format;
use Arkid\CatalogueLink\Admin\Overview\Health;
use Arkid\CatalogueLink\Admin\Overview\HealthCards;
use Arkid\CatalogueLink\Admin\Overview\StatsCards;
use Arkid\CatalogueLink\Admin\Overview\TrendChart;
use Arkid\CatalogueLink\Api\AuthException;
use Arkid\CatalogueLink\Api\StatsDto;
use Arkid\CatalogueLink\Frontend\Consent;
use Arkid\CatalogueLink\Frontend\IframeFactory;
use Arkid\CatalogueLink\Links\AccountData;
use Arkid\CatalogueLink\Links\MatchResult;
use Arkid\CatalogueLink\Links\ProductMatches;
use Arkid\CatalogueLink\Links\ProductStates;
use Arkid\CatalogueLink\Settings\Options;

defined( 'ABSPATH' ) || exit;

class OverviewPage {

	public const MENU_SLUG = 'arkid-overview';

	/** The query variable of the period. */
	public const QUERY_DAYS = 'days';

	public function __construct(
		private readonly Options $options,
		private readonly AccountData $account,
		private readonly ProductStates $states,
		private readonly ProductMatches $matches
	) {}

	public function register(): void {
		// Before the viewers list (60), so that the menu reads Overview, Viewers.
		add_action( 'admin_menu', array( $this, 'register_menu' ), 59 );
	}

	public function register_menu(): void {
		add_submenu_page(
			'woocommerce',
			__( 'ARkid Overview', 'arkid-catalogue-link' ),
			__( 'ARkid Overview', 'arkid-catalogue-link' ),
			'manage_woocommerce',
			self::MENU_SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * The period the address asks for: 7, 30 or 90 days, and 30 for anything else.
	 */
	public static function requested_days(): int {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only period in the query string.
		$value = isset( $_GET[ self::QUERY_DAYS ] ) && is_string( $_GET[ self::QUERY_DAYS ] )
			? absint( wp_unslash( $_GET[ self::QUERY_DAYS ] ) )
			: StatsDto::DEFAULT_PERIOD;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		return StatsDto::normalize_period( $value );
	}

	public function render(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$days    = self::requested_days();
		$missing = ! $this->account->is_configured();
		$health  = new Health( $this->account, $this->states, $this->matches );

		// Each source is asked on its own, and what fails is left out and said so.
		$embeds  = $missing ? null : $this->account->embeds();
		$stats   = null === $embeds ? null : $this->account->stats( $days );
		$matches = null === $embeds ? null : $health->matches();

		?>
		<div class="wrap arkid-catalogue-link__overview">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'ARkid Overview', 'arkid-catalogue-link' ); ?></h1>
			<?php if ( null !== $embeds ) : ?>
				<?php echo CreateButton::button( __( 'Add viewer', 'arkid-catalogue-link' ), CreateButton::MODE_NONE, 'page-title-action' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped attribute by attribute in CreateButton. ?>
			<?php endif; ?>
			<a href="<?php echo esc_url( $this->url( $days ) ); ?>" class="page-title-action">
				<?php esc_html_e( 'Refresh', 'arkid-catalogue-link' ); ?>
			</a>
			<hr class="wp-header-end" />

			<?php
			PageTabs::print( self::MENU_SLUG );
			$this->print_connection_problem( $missing, $embeds );
			$this->print_band( $health, $missing, null === $embeds ? null : count( $embeds ), $matches );
			$this->print_steps( $health, null !== $embeds, $matches, null === $embeds ? null : count( $embeds ) );

			if ( null !== $embeds ) {
				$this->print_period_form( $days );
				$this->print_source_problems( null === $stats, null === $matches );
				$this->print_cards( $stats, $embeds, $health );
			} elseif ( $health->attention() > 0 ) {
				// The shop's own counts do not need ARkid.
				$this->print_row( array( ( new HealthCards( $health ) )->attention( false ) ) );
			}
			?>
		</div>
		<?php
	}

	/**
	 * The address of the page for a period.
	 */
	private function url( int $days ): string {
		return add_query_arg(
			array(
				'page'          => self::MENU_SLUG,
				self::QUERY_DAYS => $days,
			),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * The notice for an account that cannot be read: no key, a key ARkid does not
	 * accept, or no answer.
	 *
	 * @param array<int, \Arkid\CatalogueLink\Api\EmbedDto>|null $embeds
	 */
	private function print_connection_problem( bool $missing, ?array $embeds ): void {
		if ( $missing ) {
			ApiStatus::print( ApiStatus::MISSING );
			return;
		}
		if ( null !== $embeds ) {
			return;
		}

		$failure = $this->account->failure( AccountData::SOURCE_EMBEDS );
		if ( null !== $failure ) {
			ApiStatus::print( ApiStatus::kind_of( $failure ), $failure->getMessage() );
		}
	}

	/**
	 * The band at the top: whether the account is connected, and how many
	 * products show a viewer.
	 *
	 * @param int|null         $viewers How many viewers the account has, null when that is not known.
	 * @param MatchResult|null $matches The products that may have a viewer, null when that is not known.
	 */
	private function print_band( Health $health, bool $missing, ?int $viewers, ?MatchResult $matches ): void {
		$live = $health->live();

		if ( $missing ) {
			$chip = '<span class="arkid-catalogue-link__badge arkid-catalogue-link__badge--warning">' . esc_html__( 'Not connected', 'arkid-catalogue-link' ) . '</span>';
		} elseif ( null === $viewers ) {
			$rejected = $this->account->failure( AccountData::SOURCE_EMBEDS ) instanceof AuthException;
			$chip     = '<span class="arkid-catalogue-link__badge arkid-catalogue-link__badge--error">' . esc_html( $rejected ? __( 'API key rejected', 'arkid-catalogue-link' ) : __( 'Not reachable', 'arkid-catalogue-link' ) ) . '</span>';
		} else {
			$chip = '<span class="arkid-catalogue-link__badge arkid-catalogue-link__badge--ok">' . esc_html__( 'Connected', 'arkid-catalogue-link' ) . '</span>';
		}

		$headline = 0 === $live
			? __( 'No product shows a viewer yet', 'arkid-catalogue-link' )
			: sprintf(
				/* translators: %s: how many products show a viewer */
				_n( '%s product shows a 3D viewer', '%s products show a 3D viewer', $live, 'arkid-catalogue-link' ),
				number_format_i18n( $live )
			);

		$detail = '';
		if ( null !== $viewers ) {
			$detail = sprintf(
				/* translators: %s: how many viewers the ARkid account has */
				_n( '%s viewer in your ARkid account', '%s viewers in your ARkid account', $viewers, 'arkid-catalogue-link' ),
				number_format_i18n( $viewers )
			);
		}

		$actions = '';
		if ( null !== $matches && array() !== $matches->ids ) {
			$actions .= sprintf(
				'<a class="button button-primary" href="%1$s">%2$s</a> ',
				esc_url( HealthCards::products_url( ProductListViews::STATE_MATCH ) ),
				esc_html(
					sprintf(
						/* translators: %s: how many products may have a viewer, for example "12" or "2,000+" */
						_n( 'Review %s match', 'Review %s matches', count( $matches->ids ), 'arkid-catalogue-link' ),
						number_format_i18n( count( $matches->ids ) ) . ( $matches->truncated ? '+' : '' )
					)
				)
			);
		}
		if ( null !== $viewers ) {
			$actions .= sprintf( '<a class="button" href="%s">%s</a>', esc_url( admin_url( 'admin.php?page=' . ViewersPage::MENU_SLUG ) ), esc_html__( 'All viewers', 'arkid-catalogue-link' ) );
		}

		printf(
			'<div class="postbox arkid-catalogue-link__card arkid-catalogue-link__band"><div class="inside"><p>%1$s</p><h2 class="arkid-catalogue-link__band-title">%2$s</h2>%3$s%4$s</div></div>',
			$chip, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
			esc_html( $headline ),
			'' === $detail ? '' : '<p class="description">' . esc_html( $detail ) . '</p>',
			'' === $actions ? '' : '<p>' . $actions . '</p>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
		);
	}

	/**
	 * The checklist, until every step is done.
	 */
	private function print_steps( Health $health, bool $connected, ?MatchResult $matches, ?int $viewers ): void {
		$steps = new SetupSteps(
			$connected,
			$this->options->default_position(),
			$this->options->has_position(),
			$health->live(),
			null === $matches ? null : count( $matches->ids ),
			null !== $matches && $matches->truncated,
			false,
			$viewers,
			( new Consent( $this->options ) )->hides_every_viewer()
		);

		if ( ! $steps->is_complete() ) {
			$this->print_html( $steps->render() );
		}
	}

	/**
	 * The choice of period: a form that sends the page's own address.
	 */
	private function print_period_form( int $days ): void {
		$options = '';
		foreach ( StatsDto::PERIODS as $period ) {
			$options .= sprintf(
				'<option value="%1$d"%2$s>%3$s</option>',
				$period,
				selected( $days, $period, false ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Core's helper returns a fixed attribute.
				esc_html( Format::period( $period ) )
			);
		}

		printf(
			'<form method="get" class="arkid-catalogue-link__period" action="%1$s"><input type="hidden" name="page" value="%2$s" /><label for="arkid-catalogue-link-period">%3$s</label> <select name="%4$s" id="arkid-catalogue-link-period">%5$s</select> <button type="submit" class="button arkid-catalogue-link__period-apply">%6$s</button></form>',
			esc_url( admin_url( 'admin.php' ) ),
			esc_attr( self::MENU_SLUG ),
			esc_html__( 'Period', 'arkid-catalogue-link' ),
			esc_attr( self::QUERY_DAYS ),
			$options, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above.
			esc_html__( 'Apply', 'arkid-catalogue-link' )
		);
	}

	/**
	 * What to say when a source of the page could not be read: the rest of the
	 * page is there, and a key that is no longer valid is told as it is everywhere.
	 *
	 * @param bool $stats_missing   Whether the statistics could not be read.
	 * @param bool $catalog_missing Whether the catalogue could not be read, which leaves out the matches.
	 */
	private function print_source_problems( bool $stats_missing, bool $catalog_missing ): void {
		if ( $stats_missing ) {
			if ( $this->account->failure( AccountData::SOURCE_STATS ) instanceof AuthException ) {
				ApiStatus::print( ApiStatus::REJECTED );
			} else {
				printf(
					'<div class="notice notice-info inline"><p>%s</p></div>',
					esc_html__( 'ARkid could not give your statistics right now, so the figures, the trend and the lists of brands and products are left out. The rest of this page does not depend on them. Reload the page to try again.', 'arkid-catalogue-link' )
				);
			}
		}

		if ( $catalog_missing && null !== $this->account->failure( AccountData::SOURCE_CATALOG ) ) {
			printf(
				'<div class="notice notice-info inline"><p>%s</p></div>',
				esc_html__( 'ARkid could not give its catalogue right now, so the products that may have a viewer are not counted. Reload the page to try again.', 'arkid-catalogue-link' )
			);
		}
	}

	/**
	 * The cards, in rows. A card whose source failed is left out and the row
	 * closes up.
	 *
	 * @param StatsDto|null                                 $stats  The statistics, null when they could not be read.
	 * @param array<int, \Arkid\CatalogueLink\Api\EmbedDto> $embeds The viewers of the account.
	 */
	private function print_cards( ?StatsDto $stats, array $embeds, Health $health ): void {
		$health_cards = new HealthCards( $health );
		$cards        = null === $stats ? null : new StatsCards( $stats, $embeds, $health->product_counts(), new IframeFactory( $this->options ) );

		if ( null !== $cards ) {
			$this->print_html( $cards->kpis() );
		}

		$this->print_row(
			array(
				null === $stats ? '' : '<div class="postbox arkid-catalogue-link__card"><div class="inside">' . ( new TrendChart( $stats ) )->render() . '</div></div>',
				$health_cards->coverage(),
			)
		);
		$this->print_row( array( $cards?->top_viewers() ?? '', $cards?->unused_brands() ?? '' ), true );
		$this->print_row( array( $cards?->latest_products() ?? '', $health_cards->attention( true ) ) );
	}

	/**
	 * A row of cards, nothing at all when it has none.
	 *
	 * @param array<int, string> $cards HTML of each card, '' for one that is left out.
	 * @param bool               $even  Whether the cards are as wide as each other, as against a wide one and a narrow one.
	 */
	private function print_row( array $cards, bool $even = false ): void {
		$cards = array_values( array_filter( $cards, static fn( string $html ): bool => '' !== $html ) );
		if ( array() === $cards ) {
			return;
		}

		echo '<div class="arkid-catalogue-link__row' . ( $even ? ' arkid-catalogue-link__row--even' : '' ) . '">';
		foreach ( $cards as $html ) {
			$this->print_html( $html );
		}
		echo '</div>';
	}

	/**
	 * Print HTML that was escaped where it was made.
	 */
	private function print_html( string $html ): void {
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped piece by piece by the class that made it.
	}
}
