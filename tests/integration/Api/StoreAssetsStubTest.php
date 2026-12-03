<?php
/**
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Tests\Integration\Api;

use Arkid\CatalogueLink\Api\Client;
use Arkid\CatalogueLink\Api\EmbedInput;
use Arkid\CatalogueLink\Api\NotFoundException;
use Arkid\CatalogueLink\Api\ValidationException;
use Arkid\CatalogueLink\Tests\Integration\TestCase;

/**
 * The API stub that draws the WordPress.org screenshots speaks the contract.
 *
 * `tests/store-assets/mu-plugins/arkid-assets-api-stub.php` is test
 * infrastructure, but a screenshot of a screen that failed to load is a picture
 * nobody checks until it is published. So the plugin's own `Client` reads every
 * endpoint of the stub, with the payload the pipeline builds, and gets the
 * viewers, products, environments and statistics a merchant's screen needs.
 *
 * The stub is copied next to a payload in a scratch folder, as
 * `tests/store-assets/global-setup.js` installs it, and answers instead of the
 * base class's own stand-in for the network.
 */
final class StoreAssetsStubTest extends TestCase {

	private string $dir = '';

	private Client $client;

	/** @var array<int, array<string, mixed>> */
	private array $embeds = array();

	/** @var array<int, array<string, mixed>> */
	private array $products = array();

	public function set_up(): void {
		parent::set_up();

		$this->embeds       = $this->fixture( 'embed-list' );
		$this->products     = $this->fixture( 'product-list' );
		$environments       = $this->fixture( 'environment-list' );
		$this->dir          = trailingslashit( get_temp_dir() ) . 'arkid-assets-stub-' . wp_generate_password( 8, false );
		$this->client       = new Client( 'a-key-the-stub-never-checks' );
		$payload            = array(
			'embeds'       => $this->embeds,
			'products'     => $this->products,
			'environments' => $environments,
		);
		$stub               = dirname( __DIR__, 2 ) . '/store-assets/mu-plugins/arkid-assets-api-stub.php';
		$this->assertDirectoryDoesNotExist( $this->dir );
		mkdir( $this->dir );
		copy( $stub, $this->dir . '/arkid-assets-api-stub.php' );
		file_put_contents( $this->dir . '/arkid-assets-api-stub.json', (string) wp_json_encode( $payload ) );

		// The stub answers where the base class would have refused.
		remove_filter( 'pre_http_request', array( $this, 'intercept_http' ), 10 );
		require $this->dir . '/arkid-assets-api-stub.php';
	}

	public function tear_down(): void {
		foreach ( (array) glob( $this->dir . '/*' ) as $file ) {
			unlink( (string) $file );
		}
		rmdir( $this->dir );
		parent::tear_down();
	}

	public function test_the_viewers_come_back_as_recorded(): void {
		$listed = $this->client->list_embeds();

		$this->assertSame( array_column( $this->embeds, 'embed_id' ), array_map( static fn( $embed ): string => $embed->embed_id, $listed ) );

		$one = $this->client->get_embed( (string) $this->embeds[0]['embed_id'] );
		$this->assertSame( $this->embeds[0]['product_name'], $one->product_name );
		$this->assertSame( $this->embeds[0]['embed_url'], $one->embed_url );
	}

	public function test_a_viewer_that_is_not_there_is_not_found(): void {
		$this->expectException( NotFoundException::class );

		$this->client->get_embed( '00000000-0000-0000-0000-000000000000' );
	}

	public function test_a_put_answers_with_the_look_it_was_given_and_keeps_nothing(): void {
		// A viewer with many colours, of which one is to be shown.
		$id    = (string) $this->embeds[1]['embed_id'];
		$shown = array( (string) $this->embeds[1]['colors'][0]['variant_id'] );

		$put = $this->client->update_embed( $id, new EmbedInput( null, null, '#112233', null, 'env0', $shown ) );

		$this->assertSame( '#112233', $put->color_a );
		$this->assertSame( 'env0', $put->environment );
		$this->assertSame( $shown, $put->variants );
		$this->assertCount( 1, $put->shown_colors() );

		// The next read is the recording again.
		$read = $this->client->get_embed( $id );
		$this->assertSame( $this->embeds[1]['color_a'], $read->color_a );
		$this->assertSame( $this->embeds[1]['environment'], $read->environment );
		$this->assertSame( $this->embeds[1]['variants'], $read->variants );
	}

	public function test_a_post_answers_with_the_viewer_of_the_product_and_keeps_nothing(): void {
		$product = $this->products[1];
		$first   = (string) $product['variants'][0]['variant_id'];

		$made = $this->client->create_embed( new EmbedInput( (string) $product['product_id'], 'A note', '#fafafa', null, null, array( $first ) ) );

		$this->assertSame( $product['name'], $made->product_name );
		$this->assertSame( $product['brand_name'], $made->brand_name );
		$this->assertSame( 'A note', $made->internal_note );
		$this->assertSame( '#fafafa', $made->color_a );
		$this->assertSame( $product['color_b'], $made->color_b );
		$this->assertSame( array( $first ), $made->variants );
		$this->assertStringStartsWith( 'https://catalogue.arkid.app/embed/' . $made->embed_id, $made->embed_url );
		$this->assertCount( count( $this->embeds ), $this->client->list_embeds() );
	}

	public function test_a_post_for_a_product_the_catalogue_does_not_list_is_refused(): void {
		$this->expectException( ValidationException::class );

		$this->client->create_embed( new EmbedInput( '00000000-0000-4000-8000-000000000000' ) );
	}

	public function test_the_products_and_environments_come_back(): void {
		$listed = $this->client->list_products();
		$this->assertSame( array_column( $this->products, 'product_id' ), array_map( static fn( $product ): string => $product->product_id, $listed ) );

		$product = $this->client->get_product( (string) $this->products[0]['product_id'] );
		$this->assertSame( $this->products[0]['name'], $product->name );

		$environments = $this->client->list_environments();
		$this->assertCount( count( $this->fixture( 'environment-list' ) ), $environments );
	}

	public function test_a_product_that_is_not_listed_is_not_found(): void {
		$this->expectException( NotFoundException::class );

		$this->client->get_product( '00000000-0000-4000-8000-000000000000' );
	}

	/**
	 * @return array<string, array{int}>
	 */
	public static function periods(): array {
		return array(
			'a week'    => array( 7 ),
			'a month'   => array( 30 ),
			'a quarter' => array( 90 ),
		);
	}

	/**
	 * @dataProvider periods
	 */
	public function test_the_statistics_cover_the_period_that_was_asked_and_the_one_before( int $days ): void {
		$stats = $this->client->stats( $days );

		$this->assertSame( $days, $stats->days );
		$this->assertCount( $days, $stats->dates );
		$this->assertSame( gmdate( 'Y-m-d', time() - DAY_IN_SECONDS ), $stats->dates[ $days - 1 ] );
		foreach ( array( $stats->impressions, $stats->interactions, $stats->ar ) as $series ) {
			$this->assertCount( $days, $series->series );
			$this->assertCount( $days, $series->before_series );
			$this->assertSame( array_sum( $series->series ), $series->total );
			$this->assertSame( array_sum( $series->before_series ), $series->before );
			$this->assertGreaterThan( 0, $series->total );
		}
		// What a shopper does with a viewer is less than what is shown of it.
		$this->assertLessThan( $stats->impressions->total, $stats->interactions->total );
		$this->assertLessThan( $stats->interactions->total, $stats->ar->total );
	}

	public function test_a_short_period_is_the_end_of_a_long_one(): void {
		$week    = $this->client->stats( 7 )->impressions->series;
		$quarter = $this->client->stats( 90 )->impressions->series;

		$this->assertSame( $week, array_slice( $quarter, -7 ) );
	}

	public function test_each_viewer_has_the_share_of_the_traffic_its_views_are_of_the_total(): void {
		$stats  = $this->client->stats( 30 );
		$shared = 0;
		foreach ( $stats->embeds as $row ) {
			$shared += $row['impressions'];
		}

		$viewed = array_filter( array_column( $this->embeds, 'views' ) );
		$this->assertCount( count( $viewed ), $stats->embeds );
		$this->assertLessThanOrEqual( $stats->impressions->total, $shared );
		// Whole numbers of a share are cut down, never up, so the sum is within one of each viewer.
		$this->assertGreaterThan( $stats->impressions->total - count( $viewed ), $shared );
	}

	public function test_the_overview_has_brands_without_a_logo_and_the_latest_products(): void {
		$stats = $this->client->stats( 30 );

		$this->assertNotEmpty( $stats->unused_brands );
		foreach ( $stats->unused_brands as $brand ) {
			// A made-up brand has no logo; a third party's must never be drawn.
			$this->assertSame( '', $brand['logo'] );
		}
		$this->assertNotEmpty( $stats->latest_products );
	}

	/**
	 * @return array<string, array{string, string, string}>
	 */
	public static function refused(): array {
		return array(
			'a delete of the viewers'  => array( 'DELETE', 'embed', 'GET, HEAD, POST' ),
			'a post to a viewer'       => array( 'POST', 'embed/abc', 'GET, HEAD, PUT' ),
			'a put without a viewer'   => array( 'PUT', 'embed', 'GET, HEAD, POST' ),
			'a post to the products'   => array( 'POST', 'product', 'GET, HEAD' ),
			'a put to the environment' => array( 'PUT', 'environment', 'GET, HEAD' ),
			'a post to the statistics' => array( 'POST', 'stats', 'GET, HEAD' ),
		);
	}

	/**
	 * @dataProvider refused
	 */
	public function test_a_method_the_endpoint_does_not_offer_is_answered_405( string $method, string $path, string $allow ): void {
		$reply = wp_remote_request( 'https://catalogue.arkid.app/api/ecom/' . $path, array( 'method' => $method ) );

		$this->assertSame( 405, wp_remote_retrieve_response_code( $reply ) );
		$this->assertSame( $allow, wp_remote_retrieve_header( $reply, 'allow' ) );
	}

	public function test_a_path_it_does_not_know_is_not_found(): void {
		$reply = wp_remote_get( 'https://catalogue.arkid.app/api/ecom/nothing' );

		$this->assertSame( 404, wp_remote_retrieve_response_code( $reply ) );
	}

	/**
	 * @return array<int, array<string, mixed>>
	 */
	private function fixture( string $name ): array {
		$raw = json_decode( (string) file_get_contents( dirname( __DIR__, 2 ) . '/fixtures/api/' . $name . '.json' ), true );

		return is_array( $raw ) && is_array( $raw['data'] ?? null ) ? $raw['data'] : array();
	}
}
