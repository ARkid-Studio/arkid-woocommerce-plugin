<?php
/**
 * What reaches ARkid when, held to what the readme's "External services" says.
 *
 * `readme.txt` lists the moments a request is made. This reads each of them back
 * from the code: it does what a person does in wp-admin (opens a screen, clicks a
 * colour, creates a viewer) with ARkid stubbed by method and path, and compares
 * the requests that went out with the list below. A screen that starts asking for
 * more, or a route that asks for something else, fails here until the list and
 * the readme say so. `tests/phpunit/ExternalServicesTest.php` holds the other
 * half: the endpoints, parameters and hosts.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Tests\Integration;

use Arkid\CatalogueLink\Admin\MetaBox;
use Arkid\CatalogueLink\Admin\OverviewPage;
use Arkid\CatalogueLink\Admin\ProductListViews;
use Arkid\CatalogueLink\Admin\ViewersPage;
use Arkid\CatalogueLink\Api\ClientFactory;
use Arkid\CatalogueLink\Cron\FillEmbedderUrl;
use Arkid\CatalogueLink\Cron\RefreshEmbeds;
use Arkid\CatalogueLink\Links\AccountData;
use Arkid\CatalogueLink\Links\ProductMatches;
use Arkid\CatalogueLink\Links\ProductScan;
use Arkid\CatalogueLink\Links\ProductStates;
use Arkid\CatalogueLink\Settings\IntegrationSettings;
use Arkid\CatalogueLink\Settings\Options;

final class ExternalServicesRequestsTest extends TestCase {

	private const EMBED   = 'e2e-viewer';
	private const OTHER   = 'other-viewer';
	private const SHOP    = 'https://shop.example';
	private const PRODUCT = '761023ba-4d2e-11f1-fc62-e0c83dd5547a';

	private const COLOR_ONE = 'acdff9b4-5e37-11f0-8d1e-3b6c2a9f0e11';
	private const COLOR_TWO = 'acdff9b5-5e37-11f0-8d1e-3b6c2a9f0e12';

	/**
	 * What reached ARkid in the scenario that is running, as "METHOD path?query".
	 *
	 * @var array<int, string>
	 */
	private array $sent = array();

	/**
	 * The page addresses among what was sent, in the order they went.
	 *
	 * @var array<int, string>
	 */
	private array $addresses = array();

	public function set_up(): void {
		parent::set_up();

		$this->sent      = array();
		$this->addresses = array();
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		update_option( Options::OPTION_KEY, array( 'api_key' => 'test-key' ) );

		// After the base class, whose filter fails a request nobody stubbed.
		add_filter( 'pre_http_request', array( $this, 'answer_as_arkid' ), 20, 3 );

		global $wp_rest_server;
		$wp_rest_server = new \WP_REST_Server();
		do_action( 'rest_api_init', $wp_rest_server );
	}

	public function tear_down(): void {
		global $wp_rest_server;
		$wp_rest_server = null;
		remove_filter( 'pre_http_request', array( $this, 'answer_as_arkid' ), 20 );
		remove_all_filters( 'pre_option_home' );
		remove_all_filters( 'arkid_catalogue_link_embedder_url_environments' );
		delete_option( Options::OPTION_KEY );
		$_GET     = array();
		$_REQUEST = array();
		unset( $GLOBALS['hook_suffix'] );
		set_current_screen( 'front' );
		parent::tear_down();
	}

	/**
	 * Answer every endpoint of the API from the recordings, and write down what was asked.
	 *
	 * @param mixed                $preempt
	 * @param array<string, mixed> $args
	 *
	 * @return array<string, mixed>|false|\WP_Error
	 */
	public function answer_as_arkid( $preempt, $args, string $url ) {
		if ( ! str_contains( $url, 'catalogue.arkid.app' ) ) {
			return $preempt;
		}

		$method = strtoupper( is_string( $args['method'] ?? null ) ? $args['method'] : 'GET' );
		$path   = (string) wp_parse_url( $url, PHP_URL_PATH );
		$query  = array();
		wp_parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
		unset( $query['source'] );

		$this->sent[] = $method . ' ' . substr( $path, strlen( '/api/ecom' ) ) . ( array() === $query ? '' : '?' . http_build_query( $query ) );

		$status = 200;
		$body   = array();
		if ( 1 === preg_match( '#^/api/ecom/embed/([^/]+)$#', $path, $m ) ) {
			$body = array_merge( $this->recording( 'embed-single' ), array( 'embed_id' => rawurldecode( $m[1] ) ) );
			// Two colours, so that hiding one is a change.
			$body['colors']   = array(
				array(
					'variant_id' => self::COLOR_ONE,
					'name'       => 'One',
					'rgb'        => '#112233',
					'enabled'    => true,
				),
				array(
					'variant_id' => self::COLOR_TWO,
					'name'       => 'Two',
					'rgb'        => '#445566',
					'enabled'    => true,
				),
			);
			$body['variants'] = array( self::COLOR_ONE, self::COLOR_TWO );
			if ( 'PUT' === $method ) {
				$sent = json_decode( (string) ( $args['body'] ?? '' ), true );
				$body = array_merge( $body, is_array( $sent ) ? $sent : array() );
				if ( is_array( $sent ) && is_string( $sent['embedder_url'] ?? null ) ) {
					$this->addresses[] = $sent['embedder_url'];
				}
			}
		} elseif ( '/api/ecom/embed' === $path ) {
			$body   = 'POST' === $method ? $this->recording( 'embed-single' ) : $this->recording( 'embed-list' );
			$status = 'POST' === $method ? 201 : 200;
		} elseif ( 1 === preg_match( '#^/api/ecom/product/([^/]+)$#', $path, $m ) ) {
			$body = $this->catalogue_product( rawurldecode( $m[1] ) );
		} elseif ( '/api/ecom/product' === $path ) {
			$body = $this->recording( 'product-list' );
		} elseif ( '/api/ecom/environment' === $path ) {
			$body = $this->recording( 'environment-list' );
		} elseif ( '/api/ecom/stats' === $path ) {
			$body = $this->recording( 'stats' );
		}

		return array(
			'headers'  => array(),
			'body'     => (string) wp_json_encode( $body ),
			'response' => array(
				'code'    => $status,
				'message' => '',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	private function recording( string $name ): array {
		$json = file_get_contents( __DIR__ . '/../fixtures/api/' . $name . '.json' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local fixture.
		$data = is_string( $json ) ? json_decode( $json, true ) : null;
		$this->assertIsArray( $data );

		/** @var array<string, mixed> $data */
		return $data;
	}

	/**
	 * @return array<string, mixed>
	 */
	private function catalogue_product( string $id ): array {
		$rows = $this->recording( 'product-list' )['data'] ?? array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			if ( is_array( $row ) && ( $row['product_id'] ?? null ) === $id ) {
				return $row;
			}
		}

		$this->fail( 'The recorded catalogue has no product ' . $id );
	}

	/**
	 * What reached ARkid while `$do` ran.
	 *
	 * @return array<int, string>
	 */
	private function asked( callable $do ): array {
		$this->sent = array();
		$do();

		return $this->sent;
	}

	/**
	 * @param array<string, mixed> $params
	 */
	private function rest( string $method, string $route, array $params = array() ): \WP_REST_Response {
		$request = new \WP_REST_Request( $method, '/arkid-catalogue-link/v1' . $route );
		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}

		return rest_do_request( $request );
	}

	/**
	 * A product with a viewer that is stored, as a link leaves it.
	 */
	private function linked_product(): int {
		return $this->make_product_with_embed( self::EMBED, '', 'https://catalogue.arkid.app/embed/' . self::EMBED . '?source=woocommerce' );
	}

	private function on_screen( string $hook ): void {
		$GLOBALS['hook_suffix'] = $hook;
		set_current_screen( $hook );
	}

	/**
	 * Every moment a request is made, with what it asks for. The readme names the
	 * same moments; change one and the other together.
	 *
	 * @return array<string, array{0: string, 1: array<int, string>}>
	 */
	public static function moments(): array {
		return array(
			'the settings tab, with a key saved'                  => array( 'settings', array( 'GET /embed' ) ),
			'the Overview'                                        => array( 'overview', array( 'GET /embed', 'GET /stats?days=30', 'GET /product' ) ),
			'the Overview, for another period'                    => array( 'overview-7', array( 'GET /embed', 'GET /stats?days=7', 'GET /stats?days=30', 'GET /product' ) ),
			'the viewers list'                                    => array( 'viewers', array( 'GET /embed', 'GET /stats?days=30' ) ),
			'the Products list'                                   => array( 'products', array( 'GET /embed', 'GET /product' ) ),
			'a product that has a viewer'                         => array( 'product-with-viewer', array( 'GET /embed/' . self::EMBED ) ),
			'a product that has none'                             => array( 'product-without-viewer', array() ),
			'the picker, opened or searched'                      => array( 'picker', array( 'GET /embed' ) ),
			'the brands of the picker'                            => array( 'brands', array( 'GET /embed' ) ),
			'a link'                                              => array( 'link', array( 'GET /embed/' . self::EMBED ) ),
			'a replaced viewer'                                   => array( 'replace', array( 'GET /embed/' . self::OTHER ) ),
			'an unlink'                                           => array( 'unlink', array() ),
			'the products of the catalogue'                       => array( 'catalogue', array( 'GET /product' ) ),
			'one product of the catalogue'                        => array( 'catalogue-one', array( 'GET /product/' . self::PRODUCT ) ),
			'the environments'                                    => array( 'environments', array( 'GET /environment?lang=en' ) ),
			'a colour dot'                                        => array( 'dot', array( 'GET /embed/' . self::EMBED, 'PUT /embed/' . self::EMBED ) ),
			'a changed look'                                      => array( 'look', array( 'GET /embed/' . self::EMBED, 'GET /environment?lang=en', 'PUT /embed/' . self::EMBED ) ),
			'a new viewer'                                        => array( 'create', array( 'GET /product/' . self::PRODUCT, 'GET /environment?lang=en', 'POST /embed' ) ),
			'a product saved with a viewer'                       => array( 'product-save', array( 'GET /embed/' . self::EMBED ) ),
			'a changed API key, saved'                            => array( 'key-save', array( 'GET /embed' ) ),
			'the daily refresh of one product'                    => array( 'refresh', array( 'GET /embed/' . self::EMBED ) ),
			'a product page address, sent to a viewer without one' => array( 'page-address', array( 'GET /embed/' . self::EMBED, 'PUT /embed/' . self::EMBED ) ),
		);
	}

	/**
	 * @dataProvider moments
	 *
	 * @param array<int, string> $expected
	 */
	public function test_each_moment_asks_arkid_for_what_the_readme_says( string $moment, array $expected ): void {
		$sent = $this->asked( fn() => $this->do_moment( $moment ) );

		// What is asked, and how often; the order is the screen's own business.
		sort( $sent );
		sort( $expected );
		$this->assertSame( $expected, $sent );
	}

	/**
	 * The moments after which a page address may go to ARkid, with what each asks
	 * when the address is sent (its own requests, then the read and the write of
	 * the job) and when it is not (its own requests alone, the first column of
	 * the table above).
	 *
	 * @return array<string, array{0: string, 1: array<int, string>, 2: array<int, string>, 3: int}> The moment, what it asks when the address is sent, what it asks otherwise, and the jobs it queues.
	 */
	public static function moments_that_may_send_an_address(): array {
		$job = array( 'GET /embed/' . self::EMBED, 'PUT /embed/' . self::EMBED );

		return array(
			'a link'                        => array( 'link', array_merge( array( 'GET /embed/' . self::EMBED ), $job ), array( 'GET /embed/' . self::EMBED ), 1 ),
			'a replaced viewer'             => array( 'replace', array( 'GET /embed/' . self::OTHER, 'GET /embed/' . self::OTHER, 'PUT /embed/' . self::OTHER ), array( 'GET /embed/' . self::OTHER ), 1 ),
			'a product saved with a viewer' => array( 'product-save', array_merge( array( 'GET /embed/' . self::EMBED ), $job ), array( 'GET /embed/' . self::EMBED ), 1 ),
			'the daily refresh'             => array( 'refresh', array_merge( array( 'GET /embed/' . self::EMBED ), $job ), array( 'GET /embed/' . self::EMBED ), 1 ),
			'a colour dot'                  => array( 'dot', array( 'GET /embed/' . self::EMBED, 'PUT /embed/' . self::EMBED ), array( 'GET /embed/' . self::EMBED, 'PUT /embed/' . self::EMBED ), 0 ),
			'a changed look'                => array( 'look', array( 'GET /embed/' . self::EMBED, 'GET /environment?lang=en', 'PUT /embed/' . self::EMBED ), array( 'GET /embed/' . self::EMBED, 'GET /environment?lang=en', 'PUT /embed/' . self::EMBED ), 0 ),
		);
	}

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function sites_that_are_not_named(): array {
		return array(
			'localhost'                 => array( 'http://localhost' ),
			'localhost with a port'     => array( 'http://localhost:8888' ),
			'a name under .localhost'   => array( 'https://shop.localhost' ),
			'a loopback address'        => array( 'http://127.0.0.1' ),
			'the IPv6 loopback address' => array( 'http://[::1]' ),
			'a name with a port'        => array( 'https://shop.example:8443' ),
		);
	}

	/**
	 * A moment, then the jobs it queued, run by Action Scheduler.
	 *
	 * @return array{0: array<int, string>, 1: int} What was asked, and how many jobs ran.
	 */
	private function moment_and_its_jobs( string $moment ): array {
		$this->addresses = array();
		$jobs            = 0;
		$asked           = $this->asked(
			function () use ( $moment, &$jobs ): void {
				$this->do_moment( $moment );
				$jobs = $this->run_pending_actions( FillEmbedderUrl::HOOK );
			}
		);

		return array( $asked, $jobs );
	}

	private function site_is( string $address ): void {
		remove_all_filters( 'pre_option_home' );
		add_filter( 'pre_option_home', static fn(): string => $address );
	}

	private function turn_on_page_address(): void {
		$settings = get_option( Options::OPTION_KEY );
		update_option( Options::OPTION_KEY, array_merge( is_array( $settings ) ? $settings : array(), array( 'fill_embedder_url' => 'yes' ) ) );
		add_filter( 'arkid_catalogue_link_embedder_url_environments', static fn(): array => array( wp_get_environment_type() ) );
	}

	/**
	 * @dataProvider moments_that_may_send_an_address
	 *
	 * @param array<int, string> $with_address
	 * @param array<int, string> $without
	 */
	public function test_a_moment_that_queues_the_page_address_sends_it_from_a_shop_that_has_one( string $moment, array $with_address, array $without, int $queues ): void {
		$this->turn_on_page_address();
		$this->site_is( self::SHOP );

		list( $asked, $jobs ) = $this->moment_and_its_jobs( $moment );

		$this->assertSame( $queues, $jobs );
		$this->assertCount( $queues, $this->addresses );
		foreach ( $this->addresses as $address ) {
			$this->assertStringStartsWith( self::SHOP . '/', $address );
		}
		sort( $asked );
		sort( $with_address );
		$this->assertSame( $with_address, $asked );
	}

	/**
	 * The decision is made in one place, where the job reads the page of the
	 * product, so it holds after every moment that queues one. The jobs are
	 * queued all the same and run, and ask ARkid for nothing.
	 *
	 * @dataProvider moments_that_may_send_an_address
	 *
	 * @param array<int, string> $with_address
	 * @param array<int, string> $without
	 */
	public function test_no_moment_sends_an_address_from_a_site_that_cannot_be_named( string $moment, array $with_address, array $without, int $queues ): void {
		$this->turn_on_page_address();

		foreach ( self::sites_that_are_not_named() as $name => list( $site ) ) {
			$this->site_is( $site );

			list( $asked, $jobs ) = $this->moment_and_its_jobs( $moment );

			$this->assertSame( $queues, $jobs, $name . ': the job runs.' );
			$this->assertSame( array(), $this->addresses, $name . ': no address is sent.' );
			sort( $asked );
			sort( $without );
			$this->assertSame( $without, $asked, $name . ': ARkid is asked what the moment asks with the setting off.' );
		}
	}

	/**
	 * Without a key nothing is asked, whatever is opened.
	 */
	public function test_without_a_key_no_moment_asks_anything(): void {
		delete_option( Options::OPTION_KEY );

		foreach ( array( 'settings', 'overview', 'viewers', 'products', 'product-with-viewer', 'picker', 'brands' ) as $moment ) {
			$this->assertSame( array(), $this->asked( fn() => $this->do_moment( $moment ) ), $moment );
		}
	}

	private function do_moment( string $moment ): void {
		$options = new Options();
		$api     = new ClientFactory( $options );

		switch ( $moment ) {
			case 'settings':
				$this->render( array( new IntegrationSettings(), 'admin_options' ) );
				break;

			case 'overview':
			case 'overview-7':
				$this->on_screen( 'woocommerce_page_arkid-overview' );
				$_GET     = 'overview-7' === $moment ? array( OverviewPage::QUERY_DAYS => '7' ) : array();
				$_REQUEST = $_GET;
				$account  = new AccountData( $api );
				$page     = new OverviewPage( $options, $account, new ProductStates(), new ProductMatches( new ProductScan(), $account ) );
				$this->render( array( $page, 'render' ) );
				break;

			case 'viewers':
				$this->on_screen( 'woocommerce_page_arkid-viewers' );
				$this->render( array( new ViewersPage( $options, new AccountData( $api ) ), 'render' ) );
				break;

			case 'products':
				$this->on_screen( 'edit-product' );
				$account = new AccountData( $api );
				$views   = new ProductListViews( $account, new ProductStates(), new ProductMatches( new ProductScan(), $account ) );
				$this->linked_product();
				$views->add_views( array() );
				$this->render( fn() => $views->print_dropdowns( 'product', 'top' ) );
				$this->render( array( $views, 'notice' ) );
				break;

			case 'product-with-viewer':
			case 'product-without-viewer':
				$id   = 'product-with-viewer' === $moment ? $this->linked_product() : (int) self::factory()->post->create( array( 'post_type' => 'product' ) );
				$post = get_post( $id );
				$this->assertInstanceOf( \WP_Post::class, $post );
				$this->render( fn() => ( new MetaBox( $options, $api ) )->render( $post ) );
				break;

			case 'picker':
				$this->rest( 'GET', '/embeds', array( 'search' => 'tower' ) );
				break;

			case 'brands':
				$this->rest( 'GET', '/brands' );
				break;

			case 'link':
				$this->rest( 'POST', '/products/' . $this->product_id() . '/link', array( 'embed_id' => self::EMBED ) );
				break;

			case 'replace':
				$this->rest( 'POST', '/products/' . $this->linked_product() . '/link', array( 'embed_id' => self::OTHER ) );
				break;

			case 'unlink':
				$this->rest( 'POST', '/products/' . $this->linked_product() . '/unlink' );
				break;

			case 'catalogue':
				$this->rest( 'GET', '/catalogue' );
				break;

			case 'catalogue-one':
				$this->rest( 'GET', '/catalogue/' . self::PRODUCT );
				break;

			case 'environments':
				$this->rest( 'GET', '/environments' );
				break;

			case 'dot':
				$this->rest( 'PUT', '/embeds/' . self::EMBED, array( 'variants' => array( self::COLOR_ONE ) ) );
				break;

			case 'look':
				$this->rest(
					'PUT',
					'/embeds/' . self::EMBED,
					array(
						'color_a'     => '#112233',
						'environment' => 'env2',
					)
				);
				break;

			case 'create':
				$this->rest(
					'POST',
					'/embeds',
					array(
						'product_id'  => self::PRODUCT,
						'environment' => 'env2',
					)
				);
				break;

			case 'product-save':
				$id = $this->product_id();
				$_POST = array(
					'arkid_catalogue_link_metabox_nonce' => wp_create_nonce( 'arkid_catalogue_link_metabox' ),
					'arkid_catalogue_link_embed_id'      => self::EMBED,
					'arkid_catalogue_link_position'      => '',
				);
				( new MetaBox( $options, $api ) )->save( $id, get_post( $id ) );
				$_POST = array();
				break;

			case 'key-save':
				update_option( Options::OPTION_KEY, array( 'api_key' => 'OLD-KEY' ) );
				$settings = new IntegrationSettings();
				$_POST    = array(
					'woocommerce_arkid-catalogue-link_api_key'          => 'NEW-KEY',
					'woocommerce_arkid-catalogue-link_default_position' => 'below_product',
					'woocommerce_arkid-catalogue-link_button_text'      => '',
				);
				$settings->process_admin_options();
				$settings->on_settings_saved();
				$_POST = array();
				break;

			case 'refresh':
				( new RefreshEmbeds( $api ) )->refresh_product( $this->linked_product() );
				break;

			case 'page-address':
				$this->queue_page_address();
				break;

			default:
				$this->fail( 'Unknown moment ' . $moment );
		}
	}

	private function product_id(): int {
		return (int) self::factory()->post->create( array( 'post_type' => 'product' ) );
	}

	/**
	 * The worker that sends the page of a product to a viewer that has none: the
	 * setting on, a production site, a published product, on a shop with an address.
	 */
	private function queue_page_address(): void {
		$this->turn_on_page_address();
		$this->site_is( self::SHOP );

		$options = new Options();
		( new FillEmbedderUrl( new ClientFactory( $options ), $options ) )->fill( $this->linked_product() );
	}
}
