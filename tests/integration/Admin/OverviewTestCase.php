<?php
/**
 * Shared set-up of the tests of the Overview.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Tests\Integration\Admin;

use Arkid\CatalogueLink\Admin\OverviewPage;
use Arkid\CatalogueLink\Links\ProductMatches;
use Arkid\CatalogueLink\Links\ProductScan;
use Arkid\CatalogueLink\Links\ProductStates;
use Arkid\CatalogueLink\Settings\Options;

abstract class OverviewTestCase extends ProductListTestCase {

	private const HOOK = 'woocommerce_page_arkid-overview';

	public function set_up(): void {
		parent::set_up();
		$GLOBALS['hook_suffix'] = self::HOOK;
		set_current_screen( self::HOOK );
	}

	public function tear_down(): void {
		set_current_screen( 'front' );
		parent::tear_down();
	}

	/**
	 * @param int $scan_limit The most products without a viewer the page compares with ARkid.
	 */
	protected function page( int $scan_limit = ProductScan::LIMIT ): OverviewPage {
		$account = $this->account();

		return new OverviewPage(
			new Options(),
			$account,
			new ProductStates(),
			new ProductMatches( new ProductScan( $scan_limit ), $account )
		);
	}

	protected function page_html( int $scan_limit = ProductScan::LIMIT ): string {
		$page = $this->page( $scan_limit );

		return $this->render( array( $page, 'render' ) );
	}

	/**
	 * The page as text, with the entities that URLs carry decoded.
	 */
	protected function page_text( int $scan_limit = ProductScan::LIMIT ): string {
		return html_entity_decode( $this->page_html( $scan_limit ), ENT_QUOTES );
	}

	/**
	 * One card of the page, from its heading to the next card.
	 */
	protected static function card( string $html, string $heading ): string {
		$start = strpos( $html, '>' . $heading . '<' );
		if ( false === $start ) {
			return '';
		}
		$end = strpos( $html, 'class="postbox', $start );

		return substr( $html, $start, false === $end ? null : $end - $start );
	}

	/**
	 * One series of `GET /stats`.
	 *
	 * @param array<int, int> $series
	 * @param array<int, int> $before_series
	 *
	 * @return array<string, mixed>
	 */
	protected function series( int $total, int $before, array $series = array(), array $before_series = array() ): array {
		return array(
			'total'         => $total,
			'before'        => $before,
			'series'        => $series,
			'before_series' => $before_series,
		);
	}

	/**
	 * An answer of `GET /stats`.
	 *
	 * @param array<string, mixed> $extra Keys that replace the defaults.
	 *
	 * @return array<string, mixed>
	 */
	protected function stats_payload( array $extra = array() ): array {
		return array_merge(
			array(
				'days'                    => 7,
				'dates'                   => array( '2026-03-01', '2026-03-02', '2026-03-03', '2026-03-04', '2026-03-05', '2026-03-06', '2026-03-07' ),
				'impressions'             => $this->series( 700, 500, array( 100, 100, 100, 100, 100, 100, 100 ), array( 70, 70, 70, 70, 70, 70, 80 ) ),
				'interactions'            => $this->series( 140, 0, array( 20, 20, 20, 20, 20, 20, 20 ), array( 0, 0, 0, 0, 0, 0, 0 ) ),
				'ar'                      => $this->series( 14, 28, array( 2, 2, 2, 2, 2, 2, 2 ), array( 4, 4, 4, 4, 4, 4, 4 ) ),
				'avg_interaction_seconds' => 72.4,
				'avg_ar_seconds'          => 45.0,
				'embeds'                  => array(),
				'unused_brands'           => array(),
				'latest_products'         => array(),
			),
			$extra
		);
	}

	/**
	 * Answer the lists and the statistics of the account.
	 *
	 * @param array<int, array<string, mixed>> $viewers
	 * @param array<string, mixed>             $stats
	 * @param array<int, array<string, mixed>> $catalog
	 */
	protected function stub_overview( array $viewers = array(), array $stats = array(), array $catalog = array() ): void {
		$this->stub_account( $viewers, $catalog );
		$this->stub_http( '/api/ecom/stats', $this->stats_payload( $stats ) );
	}
}
