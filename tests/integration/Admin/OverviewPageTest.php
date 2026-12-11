<?php
/**
 * The Overview: what it shows from ARkid's statistics and from the shop, and how
 * each source fails on its own.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Tests\Integration\Admin;

use Arkid\CatalogueLink\Admin\OverviewPage;
use Arkid\CatalogueLink\Settings\ApiKey;
use Arkid\CatalogueLink\Settings\Options;

final class OverviewPageTest extends OverviewTestCase {

	public function tear_down(): void {
		unset( $_GET['days'] );
		parent::tear_down();
	}

	public function test_the_page_is_a_submenu_of_woocommerce_before_the_viewers_list(): void {
		$page = $this->page();
		$page->register();

		$this->assertSame( 59, has_action( 'admin_menu', array( $page, 'register_menu' ) ) );
		$this->assertSame( 'arkid-overview', OverviewPage::MENU_SLUG );
	}

	public function test_a_user_who_may_not_manage_the_shop_gets_nothing(): void {
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'subscriber' ) ) );

		$this->assertSame( '', $this->page_html() );
		$this->assertSame( array(), $this->http_calls );
	}

	// The key figures.

	public function test_each_count_says_how_it_changed_from_the_period_before(): void {
		$this->stub_overview();

		$html = $this->page_html();

		$impressions = self::card( $html, 'Impressions' );
		$this->assertStringContainsString( '>700<', $html );
		$this->assertStringContainsString( 'arkid-catalogue-link__change-up', $html );
		$this->assertStringContainsString( '40%', $html, 'from 500 to 700' );
		$this->assertStringContainsString( 'vs the previous 7 days', $html );
		$this->assertStringContainsString( 'Up </span>40%', $html, 'the direction is a word too, not an arrow and a colour alone' );
		$this->assertStringContainsString( 'arkid-catalogue-link__change-down', $html, 'AR sessions fell from 28 to 14' );
		$this->assertStringContainsString( 'Down </span>50%', $html );
		$this->assertNotSame( '', $impressions );
	}

	public function test_a_count_with_nothing_before_it_has_no_percentage(): void {
		$this->stub_overview();

		$html = $this->page_html();

		// Interactions: 140 now, 0 before.
		$this->assertStringContainsString( 'No data for the period before', $html );
		$this->assertSame( 1, substr_count( $html, 'No data for the period before' ) );
	}

	public function test_the_times_are_written_as_a_person_says_them(): void {
		$this->stub_overview();

		$html = $this->page_html();

		$this->assertStringContainsString( '1 min 12 s', $html, '72.4 seconds' );
		$this->assertStringContainsString( '45 s', $html );
		$this->assertStringContainsString( 'Average interaction time', $html );
		$this->assertStringContainsString( 'Average AR session', $html );
	}

	public function test_the_ar_time_is_left_out_when_arkid_does_not_send_it(): void {
		$payload = $this->stats_payload();
		unset( $payload['avg_ar_seconds'] );
		$this->stub_account( array() );
		$this->stub_http( '/api/ecom/stats', $payload );

		$html = $this->page_html();

		$this->assertStringNotContainsString( 'Average AR session', $html );
		$this->assertStringContainsString( 'Average interaction time', $html );
	}

	// The period.

	/**
	 * @return array<string, array{mixed, string}>
	 */
	public static function periods(): array {
		return array(
			'seven'      => array( '7', 'days=7' ),
			'thirty'     => array( '30', 'days=30' ),
			'ninety'     => array( '90', 'days=90' ),
			'not listed' => array( '45', 'days=30' ),
			'too long'   => array( '180', 'days=30' ),
			'text'       => array( 'abc', 'days=30' ),
			'negative'   => array( '-7', 'days=7' ),
			'a list'     => array( array( '7' ), 'days=30' ),
			'empty'      => array( '', 'days=30' ),
		);
	}

	/**
	 * @dataProvider periods
	 *
	 * @param mixed $requested What the address says.
	 */
	public function test_the_period_comes_from_the_address_and_is_one_arkid_answers_for( $requested, string $asked ): void {
		$_GET['days'] = $requested;
		$this->stub_overview();

		$this->page_html();

		$this->assertStringContainsString( $asked, $this->calls_to( '/api/ecom/stats' )[0] );
	}

	public function test_without_a_period_it_is_thirty_days(): void {
		$this->stub_overview();

		$html = $this->page_html();

		$this->assertStringContainsString( 'days=30', $this->calls_to( '/api/ecom/stats' )[0] );
		$this->assertStringContainsString( "<option value=\"30\" selected='selected'>Last 30 days</option>", $html );
	}

	public function test_the_period_is_a_form_that_sends_the_page_and_the_choice(): void {
		$_GET['days'] = '90';
		$this->stub_overview();

		$html = $this->page_html();

		$this->assertStringContainsString( 'method="get"', $html );
		$this->assertStringContainsString( '<input type="hidden" name="page" value="arkid-overview" />', $html );
		$this->assertStringContainsString( '<label for="arkid-catalogue-link-period">Period</label>', $html );
		$this->assertStringContainsString( "<option value=\"90\" selected='selected'>Last 90 days</option>", $html );
		$this->assertStringContainsString( '<option value="7">Last 7 days</option>', $html );
		$this->assertStringContainsString( 'arkid-catalogue-link__period-apply', $html, 'the button sends the choice: the select does not' );
	}

	public function test_the_stats_are_asked_once_for_thirty_days_and_twice_for_another_period(): void {
		$this->stub_overview();
		$this->page_html();
		$this->assertCount( 1, $this->calls_to( '/api/ecom/stats' ), 'the quiet viewers use the same 30 days' );

		$this->http_calls = array();
		$_GET['days']     = '7';
		$this->page_html();
		$this->assertCount( 2, $this->calls_to( '/api/ecom/stats' ), 'the viewers list counts quiet viewers over 30 days, so must this' );
		$this->assertCount( 1, $this->calls_to( '/api/ecom/embed' ), 'the viewers are read once' );
	}

	// The trend.

	public function test_the_trend_is_drawn_for_each_series_with_a_text_alternative(): void {
		$this->stub_overview();

		$html = $this->page_html();

		foreach ( array( 'impressions', 'interactions', 'ar' ) as $series ) {
			$this->assertStringContainsString( 'data-series="' . $series . '"', $html );
			$this->assertStringContainsString( 'id="arkid-trend-' . $series . '-title"', $html );
			$this->assertStringContainsString( 'aria-labelledby="arkid-trend-' . $series . '-title"', $html );
		}
		$this->assertSame( 3, substr_count( $html, 'role="img"' ) );
		$this->assertStringContainsString( '<title id="arkid-trend-impressions-title">Impressions: 700. Last 7 days.</title>', $html );
		$this->assertSame( 3, substr_count( $html, '<details class="arkid-catalogue-link__trend-data">' ), 'the numbers as a table, for each' );
		$this->assertStringContainsString( '<th scope="row">Mar 1</th><td>100</td><td>70</td>', $html );
		$this->assertStringContainsString( 'arkid-catalogue-link__trend-prior', $html, 'the period before, as a dashed line' );
	}

	public function test_the_toggle_is_there_for_the_script_to_show_and_the_first_series_is_pressed(): void {
		$this->stub_overview();

		$html = $this->page_html();

		$this->assertStringContainsString( 'role="group" aria-label="Series to show" hidden>', $html, 'hidden until the script runs' );
		$this->assertStringContainsString( 'data-series="impressions" aria-pressed="true"', $html );
		$this->assertStringContainsString( 'data-series="interactions" aria-pressed="false"', $html );
		$this->assertStringContainsString( 'data-series="ar" aria-pressed="false"', $html );
	}

	public function test_a_period_without_any_traffic_still_draws_without_an_error(): void {
		$empty = array( 'total' => 0, 'before' => 0, 'series' => array(), 'before_series' => array() );
		$this->stub_overview( array(), array( 'impressions' => $empty, 'interactions' => $empty, 'ar' => $empty, 'dates' => array() ) );

		$html = $this->page_html();

		$this->assertStringContainsString( 'arkid-catalogue-link__trend', $html );
		$this->assertStringNotContainsString( 'Warning', $html );
		$this->assertStringNotContainsString( 'Fatal', $html );
	}

	// The busiest viewers.

	public function test_the_busiest_viewers_are_those_of_the_account_with_interactions(): void {
		$this->linked( 'Chair', 'v-1' );
		$this->linked( 'Chair twin', 'v-1' );
		$this->stub_overview(
			array(
				$this->viewer( 'v-1', 'Acme', 'Chair', 1 ),
				$this->viewer( 'v-2', 'Acme', 'Table', 2 ),
				$this->viewer( 'v-3', 'Acme', 'Lamp', 3 ),
			),
			array(
				'embeds' => array(
					array( 'embed_id' => 'v-2', 'impressions' => 300, 'interactions' => 50 ),
					array( 'embed_id' => 'v-1', 'impressions' => 400, 'interactions' => 90 ),
					array( 'embed_id' => 'gone', 'impressions' => 900, 'interactions' => 500 ),
					array( 'embed_id' => 'v-3', 'impressions' => 10, 'interactions' => 0 ),
				),
			)
		);

		$card = self::card( $this->page_text(), 'Top viewers' );

		$this->assertLessThan( strpos( $card, '>Table<' ), strpos( $card, '>Chair<' ), 'by interactions' );
		$this->assertStringNotContainsString( 'Lamp', $card, 'no interactions' );
		$this->assertStringNotContainsString( 'gone', $card, 'not in the account' );
		$this->assertStringContainsString( 'Shown on 2 products', $card );
		$this->assertStringContainsString( 'edit.php?post_type=product&arkid_embed=v-1', $card, 'into the Products list, narrowed to the viewer' );
		$this->assertStringContainsString( 'Not shown on a product', $card );
		$this->assertStringContainsString( 'page=arkid-viewers&orderby=interactions&order=desc', $card, 'all viewers, busiest first' );
		$this->assertStringContainsString( 'data-embed-url="https://catalogue.arkid.app/embed/v-1?source=woocommerce"', $card, 'a preview' );
		$this->assertStringContainsString( '<span style="inline-size:100%">', str_replace( '"', '"', $card ) );
	}

	public function test_without_interactions_the_card_says_so(): void {
		$this->stub_overview( array( $this->viewer( 'v-1', 'Acme', 'Chair', 1 ) ) );

		$card = self::card( $this->page_html(), 'Top viewers' );

		$this->assertStringContainsString( 'No viewer has had an interaction in this period yet.', $card );
		$this->assertStringNotContainsString( '<ol', $card );
	}

	// The brands and the products of the catalogue.

	public function test_a_brand_without_a_viewer_leads_to_a_search_for_its_products(): void {
		$this->stub_overview(
			array(),
			array(
				'unused_brands' => array(
					array( 'name' => 'Beta & Co', 'logo' => 'https://cloud.arkid.app/brands/beta.png', 'products' => 12 ),
					array( 'name' => 'Ünï', 'logo' => '', 'products' => 1 ),
				),
			)
		);

		$html = $this->page_html();
		$card = self::card( html_entity_decode( $html, ENT_QUOTES ), 'Brands without a viewer' );

		$this->assertStringContainsString( 'edit.php?post_type=product&s=Beta%20%26%20Co', $card );
		$this->assertStringContainsString( 'aria-label="Find products of Beta &amp; Co"', self::card( $html, 'Brands without a viewer' ), 'its name holds the words that are seen' );
		$this->assertStringContainsString( '12 models', $card );
		$this->assertStringContainsString( '1 model<', $card );
		$this->assertStringContainsString( 'src="https://cloud.arkid.app/brands/beta.png"', $card );
		$this->assertStringContainsString( '>Ün<', $card, 'two letters stand where there is no logo' );
		$this->assertStringContainsString( 's=%C3%9Cn%C3%AF', $card );
	}

	public function test_a_logo_that_is_not_https_is_not_loaded(): void {
		$this->stub_overview( array(), array( 'unused_brands' => array( array( 'name' => 'Acme', 'logo' => 'http://cloud.arkid.app/a.png', 'products' => 3 ) ) ) );

		$card = self::card( $this->page_html(), 'Brands without a viewer' );

		$this->assertStringNotContainsString( 'http://cloud.arkid.app', $card );
		$this->assertStringContainsString( 'arkid-catalogue-link__initials', $card );
	}

	/**
	 * The three pictures of the Overview: the avatar of a busy viewer, the logo of a
	 * brand and the picture of a new product. All go through the one list of hosts.
	 */
	public function test_a_picture_from_a_host_that_is_not_arkids_is_not_loaded(): void {
		$this->linked( 'Chair', 'v-1' );
		$this->stub_overview(
			array( $this->viewer( 'v-1', 'Acme', 'Chair', 1, array( 'image' => 'https://tracker.example/avatar.gif' ) ) ),
			array(
				'embeds'          => array( array( 'embed_id' => 'v-1', 'impressions' => 5, 'interactions' => 5 ) ),
				'unused_brands'   => array( array( 'name' => 'Acme', 'logo' => 'https://tracker.example/logo.gif', 'products' => 3 ) ),
				'latest_products' => array( array( 'product_id' => 'p1', 'name' => 'Lamp X', 'brand_name' => 'Acme', 'type' => 'exp', 'image' => 'https://evil.arkid.app/x.gif', 'created' => '2026-03-01', 'embedded' => false ) ),
			)
		);

		$html = $this->page_html();

		$this->assertStringNotContainsString( 'tracker.example', $html );
		$this->assertStringNotContainsString( 'evil.arkid.app', $html );
		$this->assertStringContainsString( 'arkid-catalogue-link__initials', self::card( $html, 'Brands without a viewer' ), 'the initials stand where the logo is not loaded' );
		$this->assertStringContainsString( 'Lamp X', self::card( $html, 'Latest products in the catalogue' ), 'the name still shows' );
	}

	public function test_without_unused_brands_the_card_says_there_are_none(): void {
		$this->stub_overview();

		$this->assertStringContainsString( 'Every brand you can use has a viewer already.', $this->page_html() );
	}

	public function test_the_latest_products_say_whether_a_viewer_was_made_and_link_nowhere(): void {
		$this->stub_overview(
			array(),
			array(
				'latest_products' => array(
					array( 'product_id' => 'p1', 'name' => 'Lamp X', 'brand_name' => 'Acme', 'type' => 'exp', 'image' => 'https://cloud.arkid.app/x.png', 'created' => '2026-03-01', 'embedded' => true ),
					array( 'product_id' => 'p2', 'name' => 'Chair Y', 'brand_name' => 'Acme', 'type' => 'pdp', 'image' => 'http://cloud.arkid.app/y.png', 'created' => '2026-03-02', 'embedded' => false ),
				),
			)
		);

		$card = self::card( $this->page_html(), 'Latest products in the catalogue' );

		$this->assertStringContainsString( 'Lamp X', $card );
		$this->assertSame( 1, substr_count( $card, 'Viewer created' ), 'only the product that has a viewer' );
		$this->assertStringContainsString( '>EXP<', $card );
		$this->assertStringNotContainsString( '>PDP<', $card, 'the ordinary type is not worth a badge' );
		$this->assertStringContainsString( 'src="https://cloud.arkid.app/x.png"', $card );
		$this->assertStringNotContainsString( 'http://cloud.arkid.app', $card );
		$this->assertStringNotContainsString( '<a ', $card, 'remote data is shown, and sends nobody anywhere' );
	}

	public function test_without_latest_products_there_is_no_card(): void {
		$this->stub_overview();

		$this->assertStringNotContainsString( 'Latest products in the catalogue', $this->page_html() );
	}

	public function test_nothing_from_arkid_is_written_as_html(): void {
		$hostile = '<img src=x onerror=alert(1)>';
		$this->linked( 'Chair', 'v-1' );
		$this->stub_overview(
			array( $this->viewer( 'v-1', $hostile, $hostile, 1 ) ),
			array(
				'embeds'          => array( array( 'embed_id' => 'v-1', 'impressions' => 5, 'interactions' => 5 ) ),
				'unused_brands'   => array( array( 'name' => $hostile, 'logo' => 'javascript:alert(1)', 'products' => 1 ) ),
				'latest_products' => array( array( 'product_id' => 'p', 'name' => $hostile, 'brand_name' => $hostile, 'type' => $hostile, 'image' => 'https://cloud.arkid.app/"onerror="alert(1)', 'created' => '', 'embedded' => true ) ),
			)
		);

		$html = $this->page_html();

		$this->assertStringNotContainsString( '<img src=x', $html );
		$this->assertStringNotContainsString( 'javascript:', $html );
		$this->assertStringNotContainsString( '"onerror="', $html );
		$this->assertStringContainsString( '&lt;img src=x onerror=alert(1)&gt;', $html );
	}

	// The shop's own counts.

	public function test_the_coverage_counts_live_products_and_possible_matches(): void {
		$this->linked( 'Chair', 'v-1' );
		$this->linked( 'Table', 'v-2' );
		$this->product( 'Acme Lamp' );
		$this->product( 'Something nobody makes' );
		$this->stub_overview(
			array( $this->viewer( 'v-1', 'Acme', 'Chair', 1 ), $this->viewer( 'v-2', 'Acme', 'Table', 2 ) ),
			array(),
			array( $this->catalog_product( 'p-lamp', 'Acme', 'Acme Lamp' ) )
		);

		$html = $this->page_text();
		$card = self::card( $html, 'Coverage' );

		$this->assertStringContainsString( '<strong>2</strong> of 3 products with a 3D model show a viewer.', $card );
		$this->assertStringContainsString( 'max="3" value="2"', $card, 'the one without a model is not in the meter' );
		$this->assertStringContainsString( 'Review 1 match', $card );
		$this->assertStringContainsString( 'edit.php?post_type=product&arkid=match', $card );
		$this->assertStringContainsString( 'Possible matches to review', $card, 'a match is a possibility and is never counted as live' );
		$this->assertStringContainsString( '2 products show a 3D viewer', $html, 'the headline' );
		$this->assertStringContainsString( 'Review 1 match', substr( $html, 0, (int) strpos( $html, 'Set up ARkid' ) ), 'and the same call to action at the top' );
	}

	public function test_a_scan_that_was_cut_off_says_there_may_be_more(): void {
		$this->linked( 'Chair', 'v-1' );
		$this->product( 'Acme Lamp' );
		$this->product( 'Acme Lamp Two' );
		$this->product( 'Acme Lamp Three' );
		$this->stub_overview(
			array( $this->viewer( 'v-1', 'Acme', 'Chair', 1 ) ),
			array(),
			array( $this->catalog_product( 'p-lamp', 'Acme', 'Acme Lamp' ), $this->catalog_product( 'p-lamp-two', 'Acme', 'Acme Lamp Two' ), $this->catalog_product( 'p-lamp-three', 'Acme', 'Acme Lamp Three' ) )
		);

		$card = self::card( $this->page_text( 2 ), 'Coverage' );

		$this->assertStringContainsString( 'Review 2+ matches', $card );
		$this->assertStringContainsString( 'of 3+ products', $card );
	}

	public function test_without_any_product_with_a_model_the_meter_is_empty_and_says_so(): void {
		$this->product( 'Plain' );
		$this->stub_overview();

		$card = self::card( $this->page_text(), 'Coverage' );

		$this->assertStringContainsString( 'None of your products has a 3D model in ARkid yet.', $card );
		$this->assertStringContainsString( 'max="1" value="0"', $card );
		$this->assertStringNotContainsString( 'Review', $card );
	}

	public function test_a_product_whose_viewer_the_account_does_not_list_is_not_live(): void {
		$this->linked( 'Chair', 'v-1' );
		$this->linked( 'Orphan', 'deleted' );
		$this->stub_overview( array( $this->viewer( 'v-1', 'Acme', 'Chair', 1 ) ) );

		$html = $this->page_text();

		$this->assertStringContainsString( '1 product shows a 3D viewer', $html );
		$card = self::card( $html, 'Needs attention' );
		$this->assertStringContainsString( '1 product has a viewer that its page cannot show.', $card );
		$this->assertStringContainsString( 'edit.php?post_type=product&arkid=attention', $card );
	}

	public function test_the_attention_card_lists_quiet_and_unlinked_viewers_with_their_lists(): void {
		$this->linked( 'Chair', 'v-1' );
		$this->stub_overview(
			array( $this->viewer( 'v-1', 'Acme', 'Chair', 1 ), $this->viewer( 'v-2', 'Acme', 'Table', 2 ), $this->viewer( 'v-3', 'Acme', 'Lamp', 3 ) ),
			array( 'embeds' => array( array( 'embed_id' => 'v-1', 'impressions' => 9, 'interactions' => 4 ) ) )
		);

		$card = self::card( $this->page_text(), 'Needs attention' );

		$this->assertStringContainsString( '2 viewers had no interactions in the last 30 days.', $card );
		$this->assertStringContainsString( 'page=arkid-viewers&show=quiet', $card );
		$this->assertStringContainsString( '2 viewers are not shown on any product.', $card );
		$this->assertStringContainsString( 'page=arkid-viewers&show=unlinked', $card );
		$this->assertStringNotContainsString( 'cannot show', $card, 'the one product is fine' );
	}

	public function test_quiet_is_counted_over_thirty_days_whatever_period_is_shown(): void {
		$_GET['days'] = '7';
		$this->stub_account( array( $this->viewer( 'v-1', 'Acme', 'Chair', 1 ) ) );
		// After the base class's own, which answers every request that was not stubbed with an error.
		add_filter(
			'pre_http_request',
			function ( $preempt, $args, string $url ) {
				if ( ! str_contains( $url, '/api/ecom/stats' ) ) {
					return $preempt;
				}
				$thirty = str_contains( $url, 'days=30' );
				$body   = $this->stats_payload( array( 'days' => $thirty ? 30 : 7, 'embeds' => $thirty ? array() : array( array( 'embed_id' => 'v-1', 'impressions' => 9, 'interactions' => 4 ) ) ) );

				return array(
					'headers'  => array(),
					'body'     => (string) wp_json_encode( $body ),
					'response' => array( 'code' => 200, 'message' => '' ),
					'cookies'  => array(),
					'filename' => null,
				);
			},
			20,
			3
		);

		$text = $this->page_text();

		$this->assertStringContainsString( '1 viewer had no interactions in the last 30 days.', $text, 'it had interactions in the last 7 days but none in the last 30, in the answers above' );
		$this->assertStringContainsString( 'Interactions in the last 7 days.', $text );
	}

	public function test_when_nothing_needs_attention_the_card_says_so(): void {
		$this->linked( 'Chair', 'v-1' );
		$this->stub_overview(
			array( $this->viewer( 'v-1', 'Acme', 'Chair', 1 ) ),
			array( 'embeds' => array( array( 'embed_id' => 'v-1', 'impressions' => 9, 'interactions' => 4 ) ) )
		);

		$card = self::card( $this->page_html(), 'Needs attention' );

		$this->assertStringContainsString( 'Nothing needs your attention.', $card );
	}

	// Each source fails on its own.

	public function test_when_the_stats_fail_the_rest_of_the_page_is_there(): void {
		$this->linked( 'Chair', 'v-1' );
		$this->product( 'Acme Lamp' );
		$this->stub_account(
			array( $this->viewer( 'v-1', 'Acme', 'Chair', 1 ) ),
			array( $this->catalog_product( 'p-lamp', 'Acme', 'Acme Lamp' ) )
		);
		$this->stub_http_status( '/api/ecom/stats', 503 );

		$html = $this->page_text();

		$this->assertStringContainsString( 'notice-info inline', $html );
		$this->assertStringContainsString( 'ARkid could not give your statistics right now', $html );
		$this->assertStringContainsString( '1 product shows a 3D viewer', $html, 'the shop counts' );
		$this->assertStringContainsString( 'Coverage', $html, 'the coverage needs the lists, not the statistics' );
		$this->assertStringNotContainsString( 'Nothing needs your attention', $html, 'the quiet viewers could not be counted, so nothing is not known' );
		$this->assertStringContainsString( 'Connected', $html, 'the viewers could be read' );
		$this->assertStringNotContainsString( 'arkid-catalogue-link__kpis', $html );
		$this->assertStringNotContainsString( 'arkid-catalogue-link__trend', $html );
		$this->assertStringNotContainsString( 'Top viewers', $html );
		$this->assertStringNotContainsString( 'data-status="unreachable"', $html, 'the account is fine' );
	}

	public function test_when_the_stats_fail_for_the_period_the_page_does_not_wait_again_for_thirty_days(): void {
		$_GET['days'] = '7';
		$this->linked( 'Chair', 'v-1' );
		$this->stub_account( array( $this->viewer( 'v-1', 'Acme', 'Chair', 1 ) ) );
		$this->stub_http_status( '/api/ecom/stats', 503 );

		$html = $this->page_text();

		$this->assertCount( 1, $this->calls_to( '/api/ecom/stats' ), 'a second question to an ARkid that did not answer the first would only be a second wait' );
		$this->assertStringContainsString( 'days=7', $this->calls_to( '/api/ecom/stats' )[0] );
		$this->assertStringContainsString( 'ARkid could not give your statistics right now', $html );
		$this->assertStringNotContainsString( 'Nothing needs your attention', $html, 'the quiet viewers could not be counted' );
	}

	public function test_when_only_the_thirty_days_fail_the_figures_of_the_period_stay(): void {
		$_GET['days'] = '7';
		$this->linked( 'Chair', 'v-1' );
		$this->stub_account( array( $this->viewer( 'v-1', 'Acme', 'Chair', 1 ) ) );
		// The needles name the period: the first that matches answers.
		$this->stub_http_status( 'days=30', 503 );
		$this->stub_http( 'days=7', $this->stats_payload() );

		$html = $this->page_text();

		$this->assertStringContainsString( 'arkid-catalogue-link__kpis', $html );
		$this->assertStringNotContainsString( 'ARkid could not give your statistics', $html, 'the statistics of the period were read' );
		$this->assertStringNotContainsString( 'viewer had no interactions', $html );
		$this->assertStringNotContainsString( 'Nothing needs your attention', $html, 'the quiet viewers could not be counted' );
	}

	public function test_a_rejected_key_on_the_stats_alone_is_the_shared_notice(): void {
		$this->stub_account( array( $this->viewer( 'v-1', 'Acme', 'Chair', 1 ) ) );
		$this->stub_http_status( '/api/ecom/stats', 403 );

		$html = $this->page_html();

		$this->assertStringContainsString( 'data-status="rejected"', $html );
		$this->assertStringNotContainsString( 'arkid-catalogue-link__kpis', $html );
	}

	public function test_when_the_viewers_cannot_be_read_nothing_else_is_asked_and_the_shop_counts_remain(): void {
		$this->linked( 'Chair', 'v-1' );
		$this->product( 'Waiting', 'v-9' );
		$this->stub_http_status( '/api/ecom/embed', 503 );

		$html = $this->page_text();

		$this->assertStringContainsString( 'data-status="unreachable"', $html );
		$this->assertStringContainsString( 'Could not reach the ARkid API', $html );
		$this->assertStringContainsString( 'Not reachable', $html, 'the state of the connection' );
		$this->assertCount( 0, $this->calls_to( '/api/ecom/stats' ), 'no point asking for the statistics of a list that did not load' );
		$this->assertCount( 0, $this->calls_to( '/api/ecom/product' ) );
		$this->assertStringNotContainsString( 'arkid-catalogue-link__kpis', $html );
		$this->assertStringContainsString( 'Needs attention', $html, 'what is stored says that one viewer was never synced' );
		$this->assertStringContainsString( 'Set up ARkid', $html );
	}

	public function test_when_only_the_catalogue_fails_the_coverage_is_left_out_and_the_live_count_stays(): void {
		$this->linked( 'Chair', 'v-1' );
		$this->stub_http( '/api/ecom/embed', array( 'data' => array( $this->viewer( 'v-1', 'Acme', 'Chair', 1 ) ) ) );
		$this->stub_http_status( '/api/ecom/product', 500 );
		$this->stub_http( '/api/ecom/stats', $this->stats_payload() );

		$html = $this->page_text();

		$this->assertStringContainsString( 'ARkid could not give its catalogue right now', $html );
		$this->assertStringNotContainsString( '>Coverage<', $html );
		$this->assertStringContainsString( '1 product shows a 3D viewer', $html );
		$this->assertStringContainsString( 'arkid-catalogue-link__kpis', $html, 'the statistics are fine' );
	}

	public function test_a_rejected_key_is_the_shared_notice_and_says_so_in_the_band(): void {
		$this->stub_http_status( '/api/ecom/embed', 403 );

		$html = $this->page_html();

		$this->assertStringContainsString( 'data-status="rejected"', $html );
		$this->assertStringContainsString( 'Check your API key', $html );
		$this->assertStringContainsString( 'API key rejected', $html );
		$this->assertStringContainsString( 'mailto:support@arkid.app', $html );
		$this->assertCount( 0, $this->calls_to( '/api/ecom/stats' ) );
	}

	public function test_without_a_key_nothing_is_asked_and_the_first_step_is_open(): void {
		delete_option( ApiKey::SETTING );
		$this->product( 'Plain' );

		$html = $this->page_html();

		$this->assertSame( array(), $this->http_calls );
		$this->assertStringContainsString( 'data-status="missing"', $html );
		$this->assertStringContainsString( 'Not connected', $html );
		$this->assertStringContainsString( 'Set up ARkid', $html );
		$this->assertStringContainsString( 'Add your API key in Settings → Connectors.', $html );
		$this->assertStringNotContainsString( 'arkid-catalogue-link__period', $html, 'a period of what' );
		$this->assertStringNotContainsString( 'arkid-catalogue-link__kpis', $html );
	}

	// The three steps.

	public function test_the_steps_stay_until_every_one_is_done_and_say_which_are(): void {
		$this->linked( 'Chair', 'v-1' );
		$this->stub_overview( array( $this->viewer( 'v-1', 'Acme', 'Chair', 1 ) ) );

		$html = $this->page_html();

		$this->assertStringContainsString( 'Set up ARkid', $html );
		$this->assertSame( 2, substr_count( $html, 'arkid-catalogue-link__badge--ok">Done<' ), 'connected, and a product shows a viewer' );
		$this->assertSame( 1, substr_count( $html, '>To do<' ), 'where viewers appear was never chosen' );
	}

	public function test_an_account_without_viewers_starts_with_making_one(): void {
		$this->stub_overview();

		$html = $this->page_text();

		$this->assertStringContainsString( 'Your ARkid account has no viewers yet.', $html );
		$this->assertStringContainsString( '0 viewers in your ARkid account', $html );
		$this->assertStringContainsString( 'No product shows a viewer yet', $html );
	}

	public function test_the_steps_go_away_when_every_one_is_done(): void {
		$this->set_api_key( 'test-key' );
		update_option(
			Options::OPTION_KEY,
			array(
				'default_position' => 'above_product',
				'require_consent'  => 'no',
			)
		);
		$this->linked( 'Chair', 'v-1' );
		$this->stub_overview( array( $this->viewer( 'v-1', 'Acme', 'Chair', 1 ) ) );

		$this->assertStringNotContainsString( 'Set up ARkid', $this->page_html() );
	}

	/**
	 * Every step is done but the consent gate, on until it is turned off, hides
	 * every viewer because the WP Consent API is not there: the checklist stays and
	 * says so, so that the merchant is not left with empty product pages unawares.
	 */
	public function test_the_steps_stay_while_the_consent_gate_hides_every_viewer(): void {
		$this->set_api_key( 'test-key' );
		update_option( Options::OPTION_KEY, array( 'default_position' => 'above_product' ) );
		$this->linked( 'Chair', 'v-1' );
		$this->stub_overview( array( $this->viewer( 'v-1', 'Acme', 'Chair', 1 ) ) );

		$html = html_entity_decode( $this->page_html(), ENT_QUOTES );

		$this->assertStringContainsString( 'Set up ARkid', $html );
		$this->assertStringContainsString( 'No visitor sees a viewer yet', $html );
		$this->assertStringContainsString( 'section=arkid-catalogue-link#woocommerce_arkid-catalogue-link_require_consent', $html );
	}

	// The tabs and the key.

	public function test_the_page_is_the_first_of_two_tabs(): void {
		$this->stub_overview();

		$html = $this->page_html();

		$this->assertStringContainsString( 'page=arkid-overview" class="nav-tab nav-tab-active" aria-current="page"', $html );
		$this->assertStringContainsString( 'page=arkid-viewers" class="nav-tab"', $html );
		$this->assertStringContainsString( '<h1 class="wp-heading-inline">ARkid Overview</h1>', $html );
		$this->assertStringContainsString( '<hr class="wp-header-end" />', $html );
	}

	public function test_the_global_missing_key_notice_is_not_printed_twice_on_this_screen(): void {
		delete_option( ApiKey::SETTING );

		$notices = new \Arkid\CatalogueLink\Admin\Notices( new \Arkid\CatalogueLink\Api\ClientFactory( new ApiKey() ) );
		$out     = $this->render( array( $notices, 'maybe_render_missing_key_notice' ) );

		$this->assertSame( '', $out, 'the page has its own' );
	}

	public function test_the_page_asks_for_nothing_it_does_not_show(): void {
		$this->stub_overview();

		$this->page_html();

		$calls = implode( ' ', $this->http_calls );
		$this->assertStringNotContainsString( '/api/ecom/banner', $calls );
		$this->assertStringNotContainsString( '/api/ecom/intro', $calls );
		$this->assertStringNotContainsString( '/api/ecom/preview', $calls );
		$this->assertStringNotContainsString( '/api/ecom/environment', $calls );
	}
}
