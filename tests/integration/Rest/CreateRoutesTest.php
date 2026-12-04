<?php
/**
 * The REST routes that create a viewer from a product of ARkid's catalogue.
 *
 * ARkid is stubbed by method and path, so a POST is never mistaken for a read
 * and the requests the routes make can be read back. Nothing here reaches the
 * network.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Tests\Integration\Rest;

use Arkid\CatalogueLink\Rest\CreateRoutes;
use Arkid\CatalogueLink\Settings\ApiKey;
use Arkid\CatalogueLink\Settings\Options;
use Arkid\CatalogueLink\Tests\Integration\TestCase;

final class CreateRoutesTest extends TestCase {

	private const FAME  = '761023ba-4d2e-11f1-fc62-e0c83dd5547a';
	private const DEMO  = 'acdff6e6-5e37-11f0-a2c2-350d5a7f4e75';
	private const TOWER = '3c9e1f02-7db1-11ef-9b4a-6e2d1c0f7a31';
	private const COPPER = '887054d4-4d59-11f1-45ee-903d874f4ba7';
	private const MOON   = '8dae23b3-4d59-11f1-88ee-7e3b4ee7b7d2';
	private const SAPPHIRE = '8daecb0e-4d59-11f1-4785-e26872ddafc6';

	/**
	 * What reached ARkid: method, path, query and decoded JSON body.
	 *
	 * @var array<int, array{method: string, path: string, query: array<string, string>, body: array<string, mixed>}>
	 */
	private array $sent = array();

	/**
	 * The products of the catalogue as ARkid lists them.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $catalogue = array();

	/**
	 * What ARkid answers to the create, in place of the viewer it would make.
	 *
	 * `raw` is the body as it is, for an answer that is not JSON.
	 *
	 * @var array{status: int, body: array<string, mixed>, headers: array<string, string>, raw?: string}|null
	 */
	private ?array $create_answer = null;

	/**
	 * Whether the create fails before ARkid answers, as a timeout does.
	 */
	private bool $create_unreachable = false;

	/**
	 * The status ARkid answers the read of a product with, when it is not 200.
	 */
	private int $product_status = 200;

	public function set_up(): void {
		parent::set_up();

		$this->sent               = array();
		$this->create_answer      = null;
		$this->create_unreachable = false;
		$this->product_status     = 200;
		$this->catalogue          = $this->fixture();

		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->set_api_key( 'test-key' );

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
		remove_all_filters( 'arkid_catalogue_link_write_capability' );
		delete_option( Options::OPTION_KEY );
		delete_option( ApiKey::SETTING );
		parent::tear_down();
	}

	/**
	 * The catalogue as the recording of the API has it.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function fixture(): array {
		$json = file_get_contents( dirname( __DIR__, 2 ) . '/fixtures/api/product-list.json' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local fixture.
		$data = is_string( $json ) ? json_decode( $json, true ) : null;
		$this->assertIsArray( $data );
		$this->assertIsArray( $data['data'] );

		/** @var array<int, array<string, mixed>> $rows */
		$rows = $data['data'];

		return $rows;
	}

	/**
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
		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
		$body = json_decode( is_string( $args['body'] ?? null ) ? $args['body'] : '', true );

		$this->sent[] = array(
			'method' => $method,
			'path'   => $path,
			/** @phpstan-ignore-next-line */
			'query'  => array_map( 'strval', $query ),
			'body'   => is_array( $body ) ? $body : array(),
		);

		if ( str_ends_with( $path, '/api/ecom/environment' ) ) {
			return $this->reply(
				200,
				array(
					'data' => array(
						array(
							'environment' => 'env9',
							'name'        => 'Floor',
							'group'       => '3D Environments',
						),
						array(
							'environment' => 'env0',
							'name'        => 'None',
							'group'       => 'No Environment',
						),
					),
				)
			);
		}

		if ( 'POST' === $method && str_ends_with( $path, '/api/ecom/embed' ) ) {
			if ( $this->create_unreachable ) {
				return new \WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out after 10001 milliseconds with 0 bytes received' );
			}
			if ( null !== $this->create_answer ) {
				$answer = $this->reply( $this->create_answer['status'], $this->create_answer['body'], $this->create_answer['headers'] );
				if ( isset( $this->create_answer['raw'] ) ) {
					$answer['body'] = $this->create_answer['raw'];
				}

				return $answer;
			}

			return $this->reply( 201, $this->created( is_array( $body ) ? $body : array() ) );
		}

		if ( 1 === preg_match( '#/api/ecom/product/([^/]+)$#', $path, $m ) ) {
			if ( 200 !== $this->product_status ) {
				return $this->reply( $this->product_status, array( 'errors' => array( 'product_id' => 'Not found.' ) ) );
			}
			foreach ( $this->catalogue as $row ) {
				if ( $row['product_id'] === $m[1] ) {
					return $this->reply( 200, $row );
				}
			}

			return $this->reply( 404, array( 'errors' => array( 'product_id' => 'Not found.' ) ) );
		}

		if ( str_ends_with( $path, '/api/ecom/product' ) ) {
			return $this->reply( 200, array( 'data' => $this->catalogue ) );
		}

		if ( str_ends_with( $path, '/api/ecom/embed' ) ) {
			return $this->reply( 200, array( 'data' => array( $this->embed_payload( 'viewer-1' ) ) ) );
		}

		return $this->reply( 404, array( 'errors' => array( 'path' => 'Not found.' ) ) );
	}

	/**
	 * The viewer ARkid makes of a create: the account's defaults, with the body applied.
	 *
	 * @param array<string, mixed> $body
	 *
	 * @return array<string, mixed>
	 */
	private function created( array $body ): array {
		$viewer = array_merge(
			$this->embed_payload( 'f0000000-0000-11f1-0000-000000000001', 'https://catalogue.arkid.app/embed/new' ),
			array(
				'product_id'           => $body['product_id'] ?? '',
				'internal_note'        => $body['name'] ?? '',
				'color_a'              => $body['color_a'] ?? '#ffffff',
				'color_b'              => $body['color_b'] ?? '#ededed',
				'environment'          => $body['environment'] ?? 'env9',
				'variants'             => $body['variants'] ?? array(),
				'can_edit'             => true,
				'colors_editable'      => true,
				'environment_editable' => true,
			)
		);

		return $viewer;
	}

	/**
	 * @param array<string, mixed>  $body
	 * @param array<string, string> $headers
	 *
	 * @return array<string, mixed>
	 */
	private function reply( int $status, array $body, array $headers = array() ): array {
		return array(
			'headers'  => $headers,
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
	 * @param array<string, mixed> $params
	 */
	private function post( array $params ): \WP_REST_Response {
		$request = new \WP_REST_Request( 'POST', '/arkid-catalogue-link/v1/embeds' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( (string) wp_json_encode( $params ) );

		return rest_do_request( $request );
	}

	/**
	 * @param array<string, mixed> $params
	 */
	private function get( string $route, array $params = array() ): \WP_REST_Response {
		$request = new \WP_REST_Request( 'GET', '/arkid-catalogue-link/v1' . $route );
		$request->set_query_params( $params );

		return rest_do_request( $request );
	}

	/**
	 * @return array<string, mixed>
	 */
	private function data( \WP_REST_Response $response ): array {
		$data = $response->get_data();
		$this->assertIsArray( $data );

		return $data;
	}

	/**
	 * The writes that reached ARkid.
	 *
	 * @return array<int, array{method: string, path: string, query: array<string, string>, body: array<string, mixed>}>
	 */
	private function writes(): array {
		return array_values( array_filter( $this->sent, static fn( array $request ): bool => 'GET' !== $request['method'] ) );
	}

	/**
	 * What the error answer says about each field.
	 *
	 * @return array<string, string>
	 */
	private function errors( \WP_REST_Response $response ): array {
		$data = $this->data( $response );
		$this->assertIsArray( $data['data'] ?? null );
		$this->assertIsArray( $data['data']['errors'] ?? null );

		return $data['data']['errors'];
	}

	private function product( string $title ): int {
		return (int) self::factory()->post->create(
			array(
				'post_type'   => 'product',
				'post_status' => 'publish',
				'post_title'  => $title,
			)
		);
	}

	// The catalogue.

	public function test_the_catalogue_is_listed_light_in_the_order_of_the_api(): void {
		$response = $this->get( '/catalogue' );
		$data     = $this->data( $response );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'GET' ), array_column( $this->sent, 'method' ) );
		$this->assertSame( '/api/ecom/product', $this->sent[0]['path'] );
		$this->assertCount( 6, $data['products'] );
		$this->assertSame( array( self::DEMO, self::FAME ), array_slice( array_column( $data['products'], 'product_id' ), 0, 2 ) );
		$this->assertSame(
			array( 'product_id', 'name', 'brand_name', 'type', 'image', 'suggested' ),
			array_keys( $data['products'][0] ),
			'The colours come with the one product that is chosen, not with all of them.'
		);
		$this->assertSame( '', $data['suggested_id'] );
		$this->assertSame( array( false ), array_values( array_unique( array_column( $data['products'], 'suggested' ) ) ) );
	}

	public function test_the_products_whose_names_match_a_shop_product_come_first_and_are_flagged(): void {
		$shop = $this->product( 'Felix Learning Tower' );

		$data = $this->data( $this->get( '/catalogue', array( 'for_product' => $shop ) ) );

		$this->assertSame( self::TOWER, $data['products'][0]['product_id'] );
		$this->assertTrue( $data['products'][0]['suggested'] );
		$this->assertSame( self::TOWER, $data['suggested_id'] );
		$this->assertCount( 6, $data['products'], 'Suggesting orders the catalogue; it never narrows it.' );
		$this->assertContains( false, array_column( $data['products'], 'suggested' ) );
	}

	public function test_a_shop_product_nothing_matches_gets_the_plain_list(): void {
		$shop = $this->product( 'Garden Hose' );

		$data = $this->data( $this->get( '/catalogue', array( 'for_product' => $shop ) ) );

		$this->assertSame( '', $data['suggested_id'] );
		$this->assertSame( self::DEMO, $data['products'][0]['product_id'] );
	}

	public function test_a_picture_that_is_not_https_is_not_passed_on(): void {
		$this->catalogue[0]['image'] = 'http://cloud.arkid.app/covers/x.webp';
		$this->catalogue[1]['image'] = 'javascript:alert(1)';

		$data = $this->data( $this->get( '/catalogue' ) );

		$this->assertSame( '', $data['products'][0]['image'] );
		$this->assertSame( '', $data['products'][1]['image'] );
		$this->assertStringStartsWith( 'https://cloud.arkid.app/', $data['products'][2]['image'] );
	}

	public function test_a_picture_from_a_host_that_is_not_arkids_is_not_passed_on(): void {
		$this->catalogue[0]['image'] = 'https://tracker.example/covers/x.webp';
		$this->catalogue[1]['image'] = 'https://evil.arkid.app/covers/x.webp';

		$data = $this->data( $this->get( '/catalogue' ) );

		$this->assertSame( '', $data['products'][0]['image'] );
		$this->assertSame( '', $data['products'][1]['image'] );
		$this->assertStringStartsWith( 'https://cloud.arkid.app/', $data['products'][2]['image'] );
	}

	public function test_a_shop_product_that_is_not_one_is_a_404(): void {
		$post = (int) self::factory()->post->create( array( 'post_type' => 'post' ) );

		$this->assertSame( 404, $this->get( '/catalogue', array( 'for_product' => $post ) )->get_status() );
		$this->assertSame( 404, $this->get( '/catalogue', array( 'for_product' => 999999 ) )->get_status() );
		$this->assertSame( array(), $this->sent, 'ARkid is not asked for a product that does not exist.' );
	}

	public function test_a_product_the_person_may_not_edit_is_not_matched(): void {
		$shop = $this->product( 'Felix Learning Tower' );
		// May write, may not edit this product: the capability says whose.
		add_filter( 'arkid_catalogue_link_write_capability', static fn(): string => 'read' );
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'subscriber' ) ) );

		$this->assertSame( 403, $this->get( '/catalogue', array( 'for_product' => $shop ) )->get_status() );
		$this->assertSame( array(), $this->sent );
	}

	public function test_one_product_is_read_whole_and_a_picture_that_is_not_https_is_dropped(): void {
		$this->catalogue[1]['image'] = 'http://cloud.arkid.app/covers/x.webp';

		$response = $this->get( '/catalogue/' . self::FAME );
		$data     = $this->data( $response );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( '/api/ecom/product/' . self::FAME, $this->sent[0]['path'] );
		$this->assertSame( self::FAME, $data['product_id'] );
		$this->assertCount( 6, $data['variants'] );
		$this->assertSame( '#ffffff', $data['color_a'] );
		$this->assertTrue( $data['colors_editable'] );
		$this->assertSame( '', $data['image'] );
	}

	public function test_one_product_is_read_whole_without_a_picture_from_a_host_that_is_not_arkids(): void {
		$this->catalogue[1]['image'] = 'https://cloud.arkid.app.evil.com/covers/x.webp';

		$data = $this->data( $this->get( '/catalogue/' . self::FAME ) );

		$this->assertSame( self::FAME, $data['product_id'] );
		$this->assertSame( '', $data['image'] );
	}

	public function test_a_product_the_catalogue_does_not_have_is_a_404_and_a_path_that_is_no_id_is_no_route(): void {
		$this->assertSame( 404, $this->get( '/catalogue/f0000000-0000-11f1-0000-0000000000ff' )->get_status() );
		$this->assertSame( 404, $this->get( '/catalogue/not-an-id' )->get_status() );
		$this->assertSame( 404, $this->get( '/catalogue/..%2Fembed' )->get_status() );
		$this->assertCount( 1, $this->sent, 'Only the first was asked of ARkid.' );
	}

	// Creating.

	public function test_a_viewer_is_created_under_the_name_of_the_plugin_with_the_colours_in_their_order(): void {
		$response = $this->post(
			array(
				'product_id' => self::FAME,
				'variants'   => array( self::SAPPHIRE, self::COPPER ),
				'color_a'    => '#A1B2C3',
				'color_b'    => '#000000',
			)
		);
		$data     = $this->data( $response );

		$this->assertSame( 201, $response->get_status() );
		$this->assertSame( array( 'GET', 'POST' ), array_column( $this->sent, 'method' ), 'The product is read, then the viewer is made.' );
		$this->assertSame( '/api/ecom/embed', $this->sent[1]['path'] );
		$this->assertSame( 'woocommerce', $this->sent[1]['query']['source'], 'ARkid marks the viewer as made by this shop system from the source.' );
		$this->assertSame(
			array(
				'product_id' => self::FAME,
				'name'       => 'Created via WooCommerce extension',
				'color_a'    => '#a1b2c3',
				'color_b'    => '#000000',
				'variants'   => array( self::SAPPHIRE, self::COPPER ),
			),
			$this->sent[1]['body'],
			'A colour goes in lower case, as ARkid stores it, and only what the form set goes along.'
		);
		$this->assertSame( 'f0000000-0000-11f1-0000-000000000001', $data['embed']['embed_id'] );
		$this->assertSame( 'Created via WooCommerce extension', $data['embed']['internal_note'] );
		$this->assertNotSame( '', $data['label'] );
	}

	public function test_without_a_choice_of_colours_the_viewer_shows_all_of_them_in_the_order_of_the_product(): void {
		$this->assertSame( 201, $this->post( array( 'product_id' => self::FAME ) )->get_status() );

		$body = $this->writes()[0]['body'];
		$this->assertSame( array( 'product_id', 'name', 'variants' ), array_keys( $body ) );
		$this->assertCount( 6, $body['variants'] );
		$this->assertSame( self::COPPER, $body['variants'][0] );
		$this->assertSame( self::MOON, $body['variants'][1] );
	}

	public function test_the_name_is_the_pluginss_whatever_the_request_says_and_unknown_fields_are_not_forwarded(): void {
		$this->post(
			array(
				'product_id'   => self::FAME,
				'name'         => 'Mine',
				'embedder_url' => 'https://example.com/',
				'organisation' => 'x',
			)
		);

		$this->assertSame(
			array( 'product_id', 'name', 'variants' ),
			array_keys( $this->writes()[0]['body'] )
		);
		$this->assertSame( CreateRoutes::CREATED_NAME, $this->writes()[0]['body']['name'] );
	}

	public function test_an_environment_ARkid_offers_is_sent(): void {
		$this->assertSame( 201, $this->post( array( 'product_id' => self::FAME, 'environment' => 'env0' ) )->get_status() );

		$this->assertSame( 'env0', $this->writes()[0]['body']['environment'] );
	}

	public function test_an_environment_ARkid_does_not_offer_is_refused_before_anything_is_created(): void {
		$response = $this->post( array( 'product_id' => self::FAME, 'environment' => 'env5' ) );

		$this->assertSame( 422, $response->get_status() );
		$this->assertSame( array( 'environment' => 'That is not an environment ARkid offers.' ), $this->errors( $response ) );
		$this->assertSame( array(), $this->writes() );
	}

	public function test_an_environment_that_is_the_products_own_needs_no_list(): void {
		$this->assertSame( 201, $this->post( array( 'product_id' => self::FAME, 'environment' => 'env9' ) )->get_status() );

		$this->assertNotContains( '/api/ecom/environment', array_column( $this->sent, 'path' ) );
	}

	public function test_a_colour_that_is_not_one_of_the_product_is_refused(): void {
		$response = $this->post( array( 'product_id' => self::FAME, 'variants' => array( self::COPPER, self::DEMO ) ) );

		$this->assertSame( 422, $response->get_status() );
		$this->assertSame( array( 'variants' => 'That is not a colour of this product.' ), $this->errors( $response ) );
		$this->assertSame( array(), $this->writes() );
	}

	public function test_a_product_without_colours_cannot_be_made_into_a_viewer(): void {
		$this->catalogue[1]['variants'] = array();

		$response = $this->post( array( 'product_id' => self::FAME ) );

		$this->assertSame( 422, $response->get_status() );
		$this->assertArrayHasKey( 'variants', $this->errors( $response ) );
		$this->assertSame( array(), $this->writes() );
	}

	public function test_what_the_design_of_the_product_fixes_is_never_set(): void {
		$this->catalogue[1]['colors_editable']      = false;
		$this->catalogue[1]['environment_editable'] = false;

		// What the form shows as it is: the defaults go in the request, and not on to ARkid.
		$response = $this->post(
			array(
				'product_id'  => self::FAME,
				'color_a'     => '#FFFFFF',
				'color_b'     => '#ededed',
				'environment' => 'env9',
			)
		);

		$this->assertSame( 201, $response->get_status() );
		$this->assertSame( array( 'product_id', 'name', 'variants' ), array_keys( $this->writes()[0]['body'] ) );
	}

	public function test_a_change_of_what_the_design_fixes_is_refused(): void {
		$this->catalogue[1]['colors_editable']      = false;
		$this->catalogue[1]['environment_editable'] = false;

		$response = $this->post(
			array(
				'product_id'  => self::FAME,
				'color_a'     => '#010101',
				'environment' => 'env0',
			)
		);

		$this->assertSame( 422, $response->get_status() );
		$this->assertSame(
			array(
				'color_a'     => 'Set by the design of the viewer.',
				'environment' => 'Set by the design of the viewer.',
			),
			$this->errors( $response )
		);
		$this->assertSame( array(), $this->writes() );
	}

	/**
	 * @dataProvider invalid_requests
	 *
	 * @param array<string, mixed> $params
	 */
	public function test_a_request_that_is_not_valid_is_refused_before_ARkid_is_asked( array $params ): void {
		$response = $this->post( $params );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( array(), $this->sent );
	}

	/**
	 * @return array<string, array{array<string, mixed>}>
	 */
	public static function invalid_requests(): array {
		return array(
			'no product'         => array( array() ),
			'not a uuid'         => array( array( 'product_id' => 'not-a-product' ) ),
			'a path'             => array( array( 'product_id' => '../embed' ) ),
			'a list'             => array( array( 'product_id' => array( self::FAME ) ) ),
			'a short colour'     => array( array( 'product_id' => self::FAME, 'color_a' => '#fff' ) ),
			'a word as a colour' => array( array( 'product_id' => self::FAME, 'color_b' => 'red' ) ),
			'a bad environment'  => array( array( 'product_id' => self::FAME, 'environment' => 'a b' ) ),
			'empty colours'      => array( array( 'product_id' => self::FAME, 'variants' => array() ) ),
			'colours twice'      => array( array( 'product_id' => self::FAME, 'variants' => array( self::COPPER, self::COPPER ) ) ),
			'colours not uuids'  => array( array( 'product_id' => self::FAME, 'variants' => array( 'red' ) ) ),
		);
	}

	// What ARkid says.

	public function test_a_product_the_catalogue_does_not_have_creates_nothing(): void {
		$this->product_status = 404;

		$response = $this->post( array( 'product_id' => self::FAME ) );

		$this->assertSame( 404, $response->get_status() );
		$this->assertSame( 'arkid_catalogue_link_not_found', $this->data( $response )['code'] );
		$this->assertSame( array(), $this->writes() );
	}

	public function test_a_plan_that_has_no_room_says_so_and_what_ARkid_said_is_plain_text(): void {
		$this->create_answer = array(
			'status'  => 402,
			'body'    => array( 'errors' => array( 'plan' => "Your plan allows 10 products.\n<a href=\"https://evil.example/\">Upgrade now</a><script>alert(1)</script>" ) ),
			'headers' => array(),
		);

		$response = $this->post( array( 'product_id' => self::FAME ) );
		$data     = $this->data( $response );

		$this->assertSame( 402, $response->get_status() );
		$this->assertSame( 'arkid_catalogue_link_refused', $data['code'] );
		$this->assertStringStartsWith( 'Your ARkid plan does not allow another viewer.', $data['message'] );
		$this->assertStringContainsString( 'ARkid says: Your plan allows 10 products. Upgrade now', $data['message'] );
		$this->assertStringNotContainsString( '<', $data['message'] );
		$this->assertStringNotContainsString( 'alert', $data['message'], 'A script is not text, and goes with its tags.' );
		$this->assertSame( 'Your plan allows 10 products. Upgrade now', $data['data']['errors']['plan'] );
	}

	public function test_what_ARkid_says_is_cut_to_a_length_a_message_can_have(): void {
		$this->create_answer = array(
			'status'  => 403,
			'body'    => array( 'errors' => array( 'plan' => str_repeat( 'long ', 200 ) ) ),
			'headers' => array(),
		);

		$data = $this->data( $this->post( array( 'product_id' => self::FAME ) ) );

		$this->assertLessThanOrEqual( 300, mb_strlen( $data['data']['errors']['plan'] ) );
		$this->assertStringEndsWith( '…', $data['data']['errors']['plan'] );
	}

	public function test_a_key_that_may_not_write_is_refused_not_rejected(): void {
		$this->create_answer = array(
			'status'  => 403,
			'body'    => array( 'errors' => array( 'auth' => 'The user of this API key may not do this.' ) ),
			'headers' => array(),
		);

		$response = $this->post( array( 'product_id' => self::FAME ) );
		$data     = $this->data( $response );

		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( 'arkid_catalogue_link_refused', $data['code'], 'Not "check your API key": the key is fine and may not do this.' );
		$this->assertStringContainsString( 'needs the permission to write', $data['message'] );
	}

	public function test_a_bad_key_is_a_401(): void {
		$this->create_answer = array(
			'status'  => 403,
			'body'    => array( 'errors' => array( 'auth' => 'Missing or invalid API key.' ) ),
			'headers' => array(),
		);

		$this->assertSame( 401, $this->post( array( 'product_id' => self::FAME ) )->get_status() );
	}

	public function test_too_many_requests_say_when_to_try_again(): void {
		$this->create_answer = array(
			'status'  => 429,
			'body'    => array(),
			'headers' => array( 'retry-after' => '30' ),
		);

		$response = $this->post( array( 'product_id' => self::FAME ) );
		$data     = $this->data( $response );

		$this->assertSame( 429, $response->get_status() );
		$this->assertSame( 30, $data['data']['retry_after'] );
		$this->assertStringContainsString( 'too many requests', $data['message'] );
	}

	public function test_what_ARkid_finds_wrong_with_the_data_is_passed_on_field_by_field_as_text(): void {
		$this->create_answer = array(
			'status'  => 422,
			'body'    => array(
				'errors' => array(
					'color_a'  => 'Set by the <b>product\'s</b> skin.',
					'variants' => 'Not a variant of the product: x.',
				),
			),
			'headers' => array(),
		);

		$response = $this->post( array( 'product_id' => self::FAME ) );

		$this->assertSame( 422, $response->get_status() );
		$this->assertSame(
			array(
				'color_a'  => 'Set by the product\'s skin.',
				'variants' => 'Not a variant of the product: x.',
			),
			$this->errors( $response )
		);
	}

	/**
	 * A create whose answer is lost may have been saved by ARkid, which has no
	 * idempotency key: the route must not say "try again" as it does for a read.
	 *
	 * @return array<string, array{0: callable(self): void}>
	 */
	public static function lost_answers(): array {
		return array(
			'a timeout'                  => array(
				static function ( self $test ): void {
					$test->create_unreachable = true;
				},
			),
			'a 5xx'                      => array(
				static function ( self $test ): void {
					$test->create_answer = array(
						'status'  => 503,
						'body'    => array(),
						'headers' => array(),
					);
				},
			),
			'a 201 that is not readable' => array(
				static function ( self $test ): void {
					$test->create_answer = array(
						'status'  => 201,
						'body'    => array(),
						'headers' => array(),
						'raw'     => '<html>Bad gateway</html>',
					);
				},
			),
		);
	}

	/**
	 * @dataProvider lost_answers
	 */
	public function test_a_create_whose_answer_is_lost_says_the_viewer_may_exist_and_where_to_look( callable $lose ): void {
		$lose( $this );

		$response = $this->post( array( 'product_id' => self::FAME ) );
		$data     = $this->data( $response );

		$this->assertSame( 502, $response->get_status() );
		$this->assertSame( 'arkid_catalogue_link_create_unconfirmed', $data['code'] );
		$this->assertIsString( $data['message'] );
		$this->assertStringContainsString( 'may have been created', $data['message'] );
		$this->assertStringContainsString( 'WooCommerce → ARkid Viewers', $data['message'] );
		$this->assertStringNotContainsString( 'Try again in a moment', $data['message'] );
		$this->assertCount( 1, $this->writes(), 'The create was sent once, and the route does not send it again.' );
	}

	public function test_an_outage_before_the_create_is_a_plain_try_again_because_nothing_was_asked_to_make_anything(): void {
		$this->product_status = 503;

		$response = $this->post( array( 'product_id' => self::FAME ) );
		$data     = $this->data( $response );

		$this->assertSame( 502, $response->get_status() );
		$this->assertSame( 'arkid_catalogue_link_transport', $data['code'] );
		$this->assertIsString( $data['message'] );
		$this->assertStringContainsString( 'Try again in a moment', $data['message'] );
		$this->assertSame( array(), $this->writes() );
	}

	// Who may.

	public function test_without_an_api_key_nothing_is_asked_and_the_answer_says_so(): void {
		delete_option( ApiKey::SETTING );

		$this->assertSame( 412, $this->post( array( 'product_id' => self::FAME ) )->get_status() );
		$this->assertSame( 412, $this->get( '/catalogue' )->get_status() );
		$this->assertSame( array(), $this->sent );
	}

	public function test_a_visitor_may_not_create_or_browse(): void {
		wp_set_current_user( 0 );

		$this->assertSame( 401, $this->post( array( 'product_id' => self::FAME ) )->get_status() );
		$this->assertSame( 401, $this->get( '/catalogue' )->get_status() );
		$this->assertSame( 401, $this->get( '/catalogue/' . self::FAME )->get_status() );
		$this->assertSame( array(), $this->sent );
	}

	public function test_someone_without_the_capability_may_not_create(): void {
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$this->assertSame( 403, $this->post( array( 'product_id' => self::FAME ) )->get_status() );
		$this->assertSame( 403, $this->get( '/catalogue' )->get_status() );
		$this->assertSame( array(), $this->sent );
	}

	public function test_the_write_capability_filter_decides_who_may_create(): void {
		add_filter( 'arkid_catalogue_link_write_capability', static fn(): string => 'manage_options' );
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );

		$this->assertSame( 403, $this->post( array( 'product_id' => self::FAME ) )->get_status() );

		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertSame( 201, $this->post( array( 'product_id' => self::FAME ) )->get_status() );
	}

	public function test_the_viewers_are_still_listed_beside_the_create(): void {
		$response = $this->get( '/embeds' );

		$this->assertSame( 200, $response->get_status() );
		$this->assertCount( 1, $response->get_data() );
	}
}
