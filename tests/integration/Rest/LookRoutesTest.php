<?php
/**
 * The REST routes that change how a viewer looks: its colours, its background
 * colours and its environment.
 *
 * ARkid is stubbed by method and path, so a PUT is never mistaken for the read
 * that comes before it, and the requests the routes make can be read back.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Tests\Integration\Rest;

use Arkid\CatalogueLink\Settings\ApiKey;
use Arkid\CatalogueLink\Settings\Options;
use Arkid\CatalogueLink\Tests\Integration\TestCase;

final class LookRoutesTest extends TestCase {

	private const EMBED = '0af0878e-61df-11f0-f6a5-59a3f4f8cd3e';
	private const RED   = 'acdff9b4-5e37-11f0-8d1e-3b6c2a9f0e11';
	private const GREEN = 'acdff9b5-5e37-11f0-8d1e-3b6c2a9f0e12';
	private const BLUE  = 'acdff9b6-5e37-11f0-8d1e-3b6c2a9f0e13';

	/**
	 * What reached ARkid: method, path, query and decoded JSON body.
	 *
	 * @var array<int, array{method: string, path: string, query: array<string, string>, body: array<string, mixed>}>
	 */
	private array $sent = array();

	/**
	 * The viewer as ARkid has it.
	 *
	 * @var array<string, mixed>
	 */
	private array $viewer = array();

	/**
	 * What ARkid answers to a write, in place of the viewer with the body applied.
	 *
	 * @var array{status: int, body: array<string, mixed>, headers: array<string, string>}|null
	 */
	private ?array $write_answer = null;

	/**
	 * The status ARkid answers the read of the viewer with.
	 */
	private int $read_status = 200;

	public function set_up(): void {
		parent::set_up();

		$this->sent         = array();
		$this->write_answer = null;
		$this->read_status  = 200;
		$this->viewer       = $this->make_viewer();

		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->set_api_key( 'test-key' );

		// After the base class, whose filter fails a request nobody stubbed: a filter
		// gets what the one before answered and may replace it.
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
		unset( $_GET['_locale'] );
		parent::tear_down();
	}

	/**
	 * @param array<string, mixed> $overrides
	 *
	 * @return array<string, mixed>
	 */
	private function make_viewer( array $overrides = array() ): array {
		return array_merge(
			$this->embed_payload( self::EMBED, 'https://catalogue.arkid.app/embed/CvCHjmHfEfD2pVmj9PjNPg' ),
			array(
				'colors'               => array(
					array(
						'variant_id' => self::RED,
						'name'       => 'Red',
						'rgb'        => '#ff0000',
						'enabled'    => true,
					),
					array(
						'variant_id' => self::GREEN,
						'name'       => 'Green',
						'rgb'        => '#00ff00',
						'enabled'    => true,
					),
					array(
						'variant_id' => self::BLUE,
						'name'       => 'Blue',
						'rgb'        => '#0000ff',
						'enabled'    => false,
					),
				),
				'variants'             => array( self::RED, self::GREEN ),
				'color_a'              => '#ffffff',
				'color_b'              => '#e0e0e0',
				'environment'          => 'env1',
				'can_edit'             => true,
				'colors_editable'      => true,
				'environment_editable' => true,
			),
			$overrides
		);
	}

	/**
	 * @param mixed                $preempt
	 * @param array<string, mixed> $args
	 *
	 * @return array<string, mixed>|false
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
							'environment' => 'env1',
							'name'        => 'Floor',
							'group'       => '2D Environments',
						),
						array(
							'environment' => 'env9',
							'name'        => 'Radial',
							'group'       => '3D Environments',
						),
					),
				)
			);
		}

		if ( 'PUT' === $method ) {
			if ( null !== $this->write_answer ) {
				return $this->reply( $this->write_answer['status'], $this->write_answer['body'], $this->write_answer['headers'] );
			}

			return $this->reply( 200, $this->applied( is_array( $body ) ? $body : array() ) );
		}

		if ( 200 === $this->read_status ) {
			return $this->reply( 200, $this->viewer );
		}

		// ARkid says a bad key in the field `auth`, and anything else it cannot find in the id.
		return $this->reply(
			$this->read_status,
			array( 'errors' => 403 === $this->read_status ? array( 'auth' => 'Missing or invalid API key.' ) : array( 'embed_id' => 'Not found.' ) )
		);
	}

	/**
	 * The viewer after ARkid has applied a body, as its own update does.
	 *
	 * @param array<string, mixed> $body
	 *
	 * @return array<string, mixed>
	 */
	private function applied( array $body ): array {
		$viewer = $this->viewer;
		foreach ( array( 'color_a', 'color_b', 'environment' ) as $field ) {
			if ( isset( $body[ $field ] ) ) {
				$viewer[ $field ] = $body[ $field ];
			}
		}
		if ( isset( $body['variants'] ) && is_array( $body['variants'] ) ) {
			$viewer['variants'] = $body['variants'];
			foreach ( $viewer['colors'] as $i => $color ) {
				$viewer['colors'][ $i ]['enabled'] = in_array( $color['variant_id'], $body['variants'], true );
			}
		}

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
	private function call( array $params, string $method = 'POST', string $id = self::EMBED ): \WP_REST_Response {
		$request = new \WP_REST_Request( $method, '/arkid-catalogue-link/v1/embeds/' . $id );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( (string) wp_json_encode( $params ) );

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

	public function test_changing_the_colours_sets_the_variants_in_order_and_answers_with_the_viewer_as_saved(): void {
		$response = $this->call( array( 'variants' => array( self::GREEN, self::BLUE ) ) );
		$data     = $this->data( $response );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'GET', 'PUT' ), array_column( $this->sent, 'method' ), 'The viewer is read, then written.' );
		$this->assertSame( '/api/ecom/embed/' . self::EMBED, $this->sent[1]['path'] );
		$this->assertSame( array( 'variants' => array( self::GREEN, self::BLUE ) ), $this->sent[1]['body'], 'Only what was asked for goes to ARkid.' );
		$this->assertSame( array( false, true, true ), array_column( $data['all_colors'], 'enabled' ) );
		$this->assertSame( array( self::GREEN, self::BLUE ), $data['variants'] );
	}

	/**
	 * Some hosts and firewalls refuse PUT, so the script posts; the other verbs
	 * are the same route.
	 */
	public function test_post_put_and_patch_are_the_same_route(): void {
		foreach ( array( 'POST', 'PUT', 'PATCH' ) as $method ) {
			$this->sent = array();
			$response   = $this->call( array( 'color_a' => '#112233' ), $method );

			$this->assertSame( 200, $response->get_status(), $method );
			$this->assertSame( 'PUT', $this->writes()[0]['method'], 'ARkid takes a PUT, whichever verb the browser used.' );
			$this->assertSame( array( 'color_a' => '#112233' ), $this->writes()[0]['body'], $method );
		}
	}

	/**
	 * The route takes every id the client does, or an id the client would send to
	 * ARkid would be a 404 from WordPress before it reached the plugin.
	 */
	public function test_the_route_takes_the_id_of_a_viewer_address_as_the_client_does(): void {
		$id = 'rSHxXnFkEe_9W4cTHP6E0A';

		$write = $this->call( array( 'color_a' => '#112233' ), 'POST', $id );
		$this->assertSame( 200, $write->get_status() );
		$this->assertSame( '/api/ecom/embed/' . $id, $this->writes()[0]['path'] );

		$read = rest_do_request( new \WP_REST_Request( 'GET', '/arkid-catalogue-link/v1/embeds/' . $id ) );
		$this->assertSame( 200, $read->get_status() );
	}

	public function test_the_read_of_a_viewer_by_id_still_works_beside_the_write(): void {
		$request  = new \WP_REST_Request( 'GET', '/arkid-catalogue-link/v1/embeds/' . self::EMBED );
		$response = rest_do_request( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( self::EMBED, $this->data( $response )['embed_id'] );
		$this->assertSame( array(), $this->writes() );
	}

	public function test_colours_and_environment_are_sent_in_one_write_and_in_the_form_ARkid_stores(): void {
		$response = $this->call(
			array(
				'color_a'     => '#A1B2C3',
				'color_b'     => '#000000',
				'environment' => 'env9',
			)
		);

		$this->assertSame( 200, $response->get_status() );
		$this->assertCount( 1, $this->writes() );
		$this->assertSame(
			array(
				'color_a'     => '#a1b2c3',
				'color_b'     => '#000000',
				'environment' => 'env9',
			),
			$this->writes()[0]['body'],
			'A colour goes in lower case, the form ARkid answers with.'
		);
	}

	public function test_a_field_that_is_not_one_of_the_look_is_never_sent_on(): void {
		$this->call(
			array(
				'color_a'      => '#112233',
				'name'         => 'Renamed',
				'embedder_url' => 'https://evil.example/',
				'product_id'   => self::RED,
			)
		);

		$this->assertSame( array( 'color_a' => '#112233' ), $this->writes()[0]['body'] );
	}

	public function test_only_what_differs_is_sent(): void {
		$this->call(
			array(
				'color_a'     => '#FFFFFF',
				'color_b'     => '#123456',
				'environment' => 'env1',
				'variants'    => array( self::RED, self::GREEN ),
			)
		);

		$this->assertSame( array( 'color_b' => '#123456' ), $this->writes()[0]['body'], 'The other three are what the viewer has already.' );
	}

	public function test_a_change_that_changes_nothing_asks_ARkid_for_nothing(): void {
		$response = $this->call( array( 'color_a' => '#ffffff', 'variants' => array( strtoupper( self::RED ), self::GREEN ) ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( self::EMBED, $this->data( $response )['embed_id'] );
		$this->assertSame( array(), $this->writes() );
	}

	/**
	 * An environment the configurator no longer offers must survive a save of
	 * something else, and a form that sends it back unchanged must not be refused
	 * for it.
	 */
	public function test_an_environment_the_viewer_has_but_ARkid_no_longer_offers_is_left_alone(): void {
		$this->viewer['environment'] = 'env77';

		$response = $this->call( array( 'environment' => 'env77', 'color_b' => '#010203' ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'color_b' => '#010203' ), $this->writes()[0]['body'] );
		$this->assertNotContains( '/api/ecom/environment', array_column( $this->sent, 'path' ), 'Nothing about the environment changed, so it is not looked up.' );
	}

	public function test_a_colour_that_is_not_of_this_viewer_is_refused_before_ARkid_is_asked_to_write(): void {
		$response = $this->call( array( 'variants' => array( self::RED, 'bbbbbbbb-5e37-11f0-8d1e-3b6c2a9f0e99' ) ) );

		$this->assertSame( 422, $response->get_status() );
		$this->assertSame( array( 'variants' ), array_keys( $this->errors( $response ) ) );
		$this->assertSame( array(), $this->writes() );
	}

	/**
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function bad_values(): array {
		return array(
			'a colour of three digits'  => array( array( 'color_a' => '#fff' ), 'color_a' ),
			'a colour name'             => array( array( 'color_b' => 'red' ), 'color_b' ),
			'a colour with a newline'   => array( array( 'color_a' => "#aabbcc\n" ), 'color_a' ),
			'a colour that is a style'  => array( array( 'color_a' => '#aabbcc;x:y' ), 'color_a' ),
			'a colour that is a number' => array( array( 'color_a' => 123456 ), 'color_a' ),
			'an environment with a slash' => array( array( 'environment' => '../env1' ), 'environment' ),
			'a long environment'        => array( array( 'environment' => str_repeat( 'a', 33 ) ), 'environment' ),
			'no colours at all'         => array( array( 'variants' => array() ), 'variants' ),
			'variants that are an object' => array( array( 'variants' => array( 'a' => self::RED ) ), 'variants' ),
			'a variant that is no id'   => array( array( 'variants' => array( 'red' ) ), 'variants' ),
			'a variant that is a number' => array( array( 'variants' => array( 7 ) ), 'variants' ),
			'a colour twice'            => array( array( 'variants' => array( self::RED, strtoupper( self::RED ) ) ), 'variants' ),
			'colours as text that are no ids' => array( array( 'variants' => 'red,green' ), 'variants' ),
			'colours as empty text'     => array( array( 'variants' => '' ), 'variants' ),
		);
	}

	/**
	 * @dataProvider bad_values
	 *
	 * @param array<string, mixed> $params
	 */
	public function test_a_value_ARkid_would_refuse_is_refused_before_anything_is_sent( array $params, string $field ): void {
		$response = $this->call( $params );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'rest_invalid_param', $this->data( $response )['code'] );
		$this->assertStringContainsString( $field, $this->data( $response )['message'] );
		$this->assertSame( array(), $this->sent, 'No request at all, not even the read of the viewer.' );
	}

	public function test_a_request_for_more_colours_than_a_product_can_have_is_refused_unread(): void {
		$ids = array();
		for ( $i = 0; $i < 101; $i++ ) {
			$ids[] = sprintf( 'acdff9b4-5e37-11f0-8d1e-%012x', $i );
		}

		$response = $this->call( array( 'variants' => $ids ) );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( array(), $this->sent );
	}

	public function test_an_environment_ARkid_does_not_offer_is_refused(): void {
		$response = $this->call( array( 'environment' => 'env404' ) );

		$this->assertSame( 422, $response->get_status() );
		$this->assertSame( array( 'environment' ), array_keys( $this->errors( $response ) ) );
		$this->assertSame( array(), $this->writes() );
	}

	public function test_the_environments_are_asked_for_in_the_language_of_the_user(): void {
		switch_to_locale( 'de_DE' );
		$this->call( array( 'environment' => 'env9' ) );
		restore_current_locale();

		$environment_requests = array_values( array_filter( $this->sent, static fn( array $request ): bool => str_ends_with( $request['path'], '/environment' ) ) );
		$this->assertCount( 1, $environment_requests );
		$this->assertSame( 'de', $environment_requests[0]['query']['lang'] );
		$this->assertSame( 'woocommerce', $environment_requests[0]['query']['source'] );
	}

	public function test_a_viewer_whose_design_fixes_the_colours_does_not_take_them(): void {
		$this->viewer['colors_editable'] = false;

		$response = $this->call( array( 'color_a' => '#010101', 'color_b' => '#020202', 'variants' => array( self::RED ) ) );

		$this->assertSame( 422, $response->get_status() );
		$this->assertSame( array( 'color_a', 'color_b' ), array_keys( $this->errors( $response ) ), 'The colours to show are not background colours: they are fine.' );
		$this->assertSame( array(), $this->writes() );
	}

	public function test_a_viewer_whose_design_fixes_the_colours_still_takes_the_colours_to_show(): void {
		$this->viewer['colors_editable'] = false;

		$this->assertSame( 200, $this->call( array( 'variants' => array( self::RED ) ) )->get_status() );
	}

	public function test_a_viewer_whose_design_fixes_the_environment_does_not_take_one(): void {
		$this->viewer['environment_editable'] = false;

		$response = $this->call( array( 'environment' => 'env9' ) );

		$this->assertSame( 422, $response->get_status() );
		$this->assertSame( array( 'environment' ), array_keys( $this->errors( $response ) ) );
		$this->assertSame( array(), $this->writes() );
	}

	public function test_a_viewer_the_key_may_not_change_is_not_written_to(): void {
		$this->viewer['can_edit'] = false;

		$response = $this->call( array( 'color_a' => '#010101' ) );

		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( 'arkid_catalogue_link_not_editable', $this->data( $response )['code'] );
		$this->assertStringContainsString( 'link it to products', $this->data( $response )['message'] );
		$this->assertSame( array(), $this->writes() );
	}

	public function test_what_ARkid_says_about_the_data_is_passed_on_as_plain_text(): void {
		$this->write_answer = array(
			'status'  => 422,
			'body'    => array(
				'errors' => array(
					'color_a' => 'Set by the <b>product\'s</b> skin.',
					'variants' => 'Not a variant of the product: x.',
				),
			),
			'headers' => array(),
		);

		$response = $this->call( array( 'color_a' => '#010101' ) );

		$this->assertSame( 422, $response->get_status() );
		$this->assertSame(
			array(
				'color_a'  => 'Set by the product\'s skin.',
				'variants' => 'Not a variant of the product: x.',
			),
			$this->errors( $response ),
			'Plain text, as the routes that create a viewer give it: whoever reads the answer gets no markup.'
		);
		$this->assertSame( 'Set by the product\'s skin. Not a variant of the product: x.', $this->data( $response )['message'] );
	}

	public function test_what_ARkid_says_in_a_refusal_is_plain_text_of_a_length_a_message_can_have(): void {
		$this->write_answer = array(
			'status'  => 403,
			'body'    => array( 'errors' => array( 'plan' => "Your plan allows 10 products.\n<a href=\"https://evil.example/\">Upgrade</a><script>alert(1)</script>" . str_repeat( ' long', 200 ) ) ),
			'headers' => array(),
		);

		$data = $this->data( $this->call( array( 'color_a' => '#010101' ) ) );

		$this->assertSame( 'arkid_catalogue_link_refused', $data['code'] );
		$this->assertStringStartsWith( 'Your plan allows 10 products. Upgrade long', $data['message'] );
		$this->assertStringNotContainsString( '<', $data['message'] );
		$this->assertStringNotContainsString( 'alert', $data['message'] );
		$this->assertLessThanOrEqual( 300, mb_strlen( $data['message'] ) );
		$this->assertSame( $data['message'], $data['data']['errors']['plan'] );
	}

	public function test_a_refusal_of_the_key_is_not_read_as_a_bad_key(): void {
		$this->write_answer = array(
			'status'  => 403,
			'body'    => array( 'errors' => array( 'auth' => 'The user of this API key may not do this.' ) ),
			'headers' => array(),
		);

		$response = $this->call( array( 'color_a' => '#010101' ) );

		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( 'arkid_catalogue_link_refused', $this->data( $response )['code'] );
		$this->assertSame( 'The user of this API key may not do this.', $this->data( $response )['message'] );
	}

	public function test_too_many_requests_say_when_to_try_again(): void {
		$this->write_answer = array(
			'status'  => 429,
			'body'    => array(),
			'headers' => array( 'retry-after' => '30' ),
		);

		$response = $this->call( array( 'color_a' => '#010101' ) );
		$data     = $this->data( $response );

		$this->assertSame( 429, $response->get_status() );
		$this->assertSame( 30, $data['data']['retry_after'] );
		$this->assertStringContainsString( 'too many requests', $data['message'] );
	}

	public function test_a_viewer_ARkid_does_not_have_is_a_404_and_a_bad_key_a_401(): void {
		$this->read_status = 404;
		$this->assertSame( 404, $this->call( array( 'color_a' => '#010101' ) )->get_status() );

		$this->read_status = 403;
		$response          = $this->call( array( 'color_a' => '#010101' ) );
		$this->assertSame( 401, $response->get_status(), 'ARkid answers a rejected key with a 403 that says so, as everywhere else.' );

		$this->read_status = 503;
		$this->assertSame( 502, $this->call( array( 'color_a' => '#010101' ) )->get_status() );
	}

	public function test_nothing_to_change_is_a_400(): void {
		$response = $this->call( array( 'name' => 'Renamed' ) );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'arkid_catalogue_link_nothing_to_change', $this->data( $response )['code'] );
		$this->assertSame( array(), $this->sent );
	}

	public function test_without_an_api_key_nothing_is_asked_and_the_answer_says_so(): void {
		delete_option( ApiKey::SETTING );

		$response = $this->call( array( 'color_a' => '#010101' ) );

		$this->assertSame( 412, $response->get_status() );
		$this->assertSame( array(), $this->sent );
	}

	public function test_a_path_that_is_not_a_viewer_id_is_no_route(): void {
		$this->assertSame( 404, $this->call( array( 'color_a' => '#010101' ), 'POST', 'a%2Fb' )->get_status() );
		$this->assertSame( 404, $this->call( array( 'color_a' => '#010101' ), 'POST', str_repeat( 'a', 65 ) )->get_status() );
		$this->assertSame( array(), $this->sent );
	}

	public function test_a_visitor_may_not_write(): void {
		wp_set_current_user( 0 );

		$response = $this->call( array( 'color_a' => '#010101' ) );

		$this->assertSame( 401, $response->get_status() );
		$this->assertSame( array(), $this->sent );
	}

	public function test_someone_without_the_capability_may_not_write(): void {
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$response = $this->call( array( 'color_a' => '#010101' ) );

		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( array(), $this->sent );
	}

	public function test_the_write_capability_filter_decides_who_may_change_a_look(): void {
		add_filter( 'arkid_catalogue_link_write_capability', static fn(): string => 'manage_options' );
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );

		$this->assertSame( 403, $this->call( array( 'color_a' => '#010101' ) )->get_status() );
		$this->assertSame( 403, rest_do_request( new \WP_REST_Request( 'GET', '/arkid-catalogue-link/v1/environments' ) )->get_status() );

		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertSame( 200, $this->call( array( 'color_a' => '#010101' ) )->get_status() );
	}

	public function test_a_filter_that_answers_no_capability_locks_the_write_for_everyone(): void {
		add_filter( 'arkid_catalogue_link_write_capability', static fn() => null );

		$this->assertSame( 403, $this->call( array( 'color_a' => '#010101' ) )->get_status() );
	}

	public function test_the_environments_are_listed_with_their_groups(): void {
		$response = rest_do_request( new \WP_REST_Request( 'GET', '/arkid-catalogue-link/v1/environments' ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame(
			array(
				array(
					'environment' => 'env1',
					'name'        => 'Floor',
					'group'       => '2D Environments',
				),
				array(
					'environment' => 'env9',
					'name'        => 'Radial',
					'group'       => '3D Environments',
				),
			),
			$response->get_data()
		);
	}

	public function test_the_environments_of_a_site_in_german_are_asked_for_in_german(): void {
		switch_to_locale( 'de_DE' );
		rest_do_request( new \WP_REST_Request( 'GET', '/arkid-catalogue-link/v1/environments' ) );
		restore_current_locale();

		$this->assertSame( 'de', $this->sent[0]['query']['lang'] );
	}

	public function test_the_environments_need_an_api_key_and_the_write_capability(): void {
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$this->assertSame( 403, rest_do_request( new \WP_REST_Request( 'GET', '/arkid-catalogue-link/v1/environments' ) )->get_status() );

		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		delete_option( ApiKey::SETTING );
		$this->assertSame( 412, rest_do_request( new \WP_REST_Request( 'GET', '/arkid-catalogue-link/v1/environments' ) )->get_status() );
	}
}
