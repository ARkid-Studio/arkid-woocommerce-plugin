<?php
/**
 * The plugin's REST routes and its background work that write to ARkid, against
 * the live API.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Tests\Integration\Api;

use Arkid\CatalogueLink\Api\EmbedDto;
use Arkid\CatalogueLink\Cron\FillEmbedderUrl;
use Arkid\CatalogueLink\Cron\RefreshEmbeds;
use Arkid\CatalogueLink\PostMeta;
use Arkid\CatalogueLink\Rest\CreateRoutes;
use Arkid\CatalogueLink\Settings\Options;

/**
 * Every write the plugin makes, driven the way the screens drive it (the
 * browser posts to a route of the plugin, never to ARkid) and answered by the
 * live API, which answers the public fixture test key from fixtures (see
 * LiveApiTestCase). So each test says what was sent and what came back, and
 * none expects a later read to show a write.
 *
 * What the key cannot show: a 403 ("may not do this"), 402 (plan) and 429 (rate
 * limit) never come, because every fixture viewer may be changed and the key
 * may create. Those answers are tested with stubs only.
 *
 * @group live-api
 */
final class LiveRestWritesTest extends LiveApiTestCase {

	private const BASE = '/arkid-catalogue-link/v1';

	public function set_up(): void {
		parent::set_up();

		if ( 'production' !== wp_get_environment_type() ) {
			$this->markTestSkipped( 'The page address is sent from a production site only, and this is a ' . wp_get_environment_type() . ' site.' );
		}

		// The test site is localhost, whose address the plugin never sends: put the
		// shop at a name of its own, so that the page address is a real one to send.
		add_filter( 'pre_option_home', static fn(): string => 'https://shop.example' );

		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		update_option(
			Options::OPTION_KEY,
			array(
				'api_key'           => $this->api_key,
				'fill_embedder_url' => 'yes',
			)
		);

		global $wp_rest_server;
		$wp_rest_server = new \WP_REST_Server();
		do_action( 'rest_api_init', $wp_rest_server );
	}

	public function tear_down(): void {
		global $wp_rest_server;
		$wp_rest_server = null;
		as_unschedule_all_actions( FillEmbedderUrl::HOOK );
		as_unschedule_all_actions( RefreshEmbeds::HOOK_PRODUCT );
		remove_all_filters( 'http_request_args' );
		remove_all_filters( 'pre_option_home' );
		parent::tear_down();
	}

	/**
	 * What a route answered: the status and the data.
	 *
	 * @param array<string, mixed> $params
	 *
	 * @return array{0: int, 1: array<int|string, mixed>}
	 */
	private function rest( string $method, string $path, array $params = array() ): array {
		$request = new \WP_REST_Request( $method, self::BASE . $path );
		if ( 'GET' === $method ) {
			$request->set_query_params( $params );
		} else {
			$request->set_header( 'Content-Type', 'application/json' );
			$request->set_body( (string) wp_json_encode( $params ) );
		}
		$response = rest_do_request( $request );
		$data     = $response->get_data();

		return array( $response->get_status(), is_array( $data ) ? $data : array() );
	}

	private function product( string $title = 'Fame stroller', string $status = 'publish' ): int {
		return (int) self::factory()->post->create(
			array(
				'post_type'   => 'product',
				'post_status' => $status,
				'post_title'  => $title,
			)
		);
	}

	/**
	 * Fixture viewers that may be changed and have no page address, most colours first.
	 *
	 * @return array<int, EmbedDto>
	 */
	private function plain_viewers(): array {
		$viewers = array_values(
			array_filter(
				$this->client()->list_embeds(),
				static fn( EmbedDto $e ): bool => $e->can_edit && '' === $e->embedder_url
			)
		);
		usort( $viewers, static fn( EmbedDto $a, EmbedDto $b ): int => count( $b->all_colors ) <=> count( $a->all_colors ) );
		if ( count( $viewers ) < 2 ) {
			$this->markTestSkipped( 'The fixture account has fewer than two viewers without a page address.' );
		}

		return $viewers;
	}

	public function test_a_viewer_is_created_through_the_route_from_a_product_of_the_catalogue(): void {
		[ $status, $catalogue ] = $this->rest( 'GET', '/catalogue', array( 'for_product' => $this->product( 'Fame - New Generation' ) ) );
		$this->assertSame( 200, $status );

		$fame = null;
		foreach ( $catalogue['products'] as $row ) {
			if ( str_starts_with( $row['name'], 'Fame' ) ) {
				$fame = $row;
			}
		}
		$this->assertIsArray( $fame );
		$this->assertTrue( $fame['suggested'], 'The product of the shop that is named like it is offered first.' );
		$this->assertSame( $fame['product_id'], $catalogue['suggested_id'] );

		[ $status, $one ] = $this->rest( 'GET', '/catalogue/' . $fame['product_id'] );
		$this->assertSame( 200, $status );
		$ids = array_column( $one['variants'], 'variant_id' );
		$this->assertGreaterThanOrEqual( 3, count( $ids ) );

		// What the dialog sends for a viewer with two of the colours, in its own order.
		[ $status, $made ] = $this->rest(
			'POST',
			'/embeds',
			array(
				'product_id'  => $fame['product_id'],
				'variants'    => array( $ids[1], $ids[0] ),
				'color_a'     => '#ABCDEF',
				'color_b'     => '#102030',
				'environment' => 'env0',
			)
		);

		$this->assertSame( 201, $status );
		$this->assertMatchesRegularExpression( '/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/', $made['embed']['embed_id'] );
		$this->assertSame( '#abcdef', $made['embed']['color_a'] );
		$this->assertSame( '#102030', $made['embed']['color_b'] );
		$this->assertSame( 'env0', $made['embed']['environment'] );
		$this->assertSame( array( $ids[1], $ids[0] ), array_slice( $made['embed']['variants'], 0, 2 ) );
		$this->assertCount( 2, $made['embed']['colors'] );
		$this->assertSame( CreateRoutes::CREATED_NAME, $made['embed']['internal_note'] );
		$this->assertNotSame( '', $made['label'] );

		$post = $this->sent( 'POST' )[0];
		$this->assertSame( 201, $post['status'] );
		$this->assertSame(
			array(
				'product_id'  => $fame['product_id'],
				'name'        => CreateRoutes::CREATED_NAME,
				'color_a'     => '#abcdef',
				'color_b'     => '#102030',
				'environment' => 'env0',
				'variants'    => array( $ids[1], $ids[0] ),
			),
			$post['sent']
		);

		// The fixture key stores nothing, so the viewer that was just made is not
		// there to read. The plugin links it all the same, and says it is missing.
		$linked = $this->product();
		[ $status, $link ] = $this->rest( 'POST', '/products/' . $linked . '/link', array( 'embed_id' => $made['embed']['embed_id'] ) );
		$this->assertSame( 200, $status );
		$this->assertSame( 'missing', $link['state'] );
		$this->assertSame( $made['embed']['embed_id'], PostMeta::embed_id( $linked ) );
	}

	public function test_a_viewer_is_created_with_nothing_but_the_product(): void {
		[ , $catalogue ] = $this->rest( 'GET', '/catalogue' );
		$product         = $catalogue['products'][0];

		[ $status, $made ] = $this->rest( 'POST', '/embeds', array( 'product_id' => strtoupper( $product['product_id'] ) ) );

		$this->assertSame( 201, $status );
		$this->assertSame( $product['product_id'], $made['embed']['product_id'] );
		$this->assertSame(
			array( 'product_id', 'name', 'variants' ),
			array_keys( $this->sent( 'POST' )[0]['sent'] ),
			'Without a look of its own the viewer is made with the product\'s, and shows every colour.'
		);
	}

	public function test_what_the_dialog_does_not_get_right_is_refused_before_a_viewer_is_made(): void {
		[ , $catalogue ] = $this->rest( 'GET', '/catalogue' );
		$id              = $catalogue['products'][0]['product_id'];

		[ $status, $bad ] = $this->rest( 'POST', '/embeds', array( 'product_id' => $id, 'color_a' => '#abc' ) );
		$this->assertSame( 400, $status, 'WordPress refuses a colour of three digits before the route runs.' );
		$this->assertSame( 'rest_invalid_param', $bad['code'] );

		[ $status, $bad ] = $this->rest( 'POST', '/embeds', array( 'product_id' => $id, 'environment' => 'nope' ) );
		$this->assertSame( 422, $status );
		$this->assertSame( array( 'environment' => 'That is not an environment ARkid offers.' ), $bad['data']['errors'] );

		[ $status, $bad ] = $this->rest( 'POST', '/embeds', array( 'product_id' => $id, 'variants' => array( '00000000-0000-1000-8000-000000000000' ) ) );
		$this->assertSame( 422, $status );
		$this->assertSame( array( 'variants' => 'That is not a colour of this product.' ), $bad['data']['errors'] );

		[ $status ] = $this->rest( 'POST', '/embeds', array( 'product_id' => 'abc' ) );
		$this->assertSame( 400, $status );

		[ $status, $bad ] = $this->rest( 'POST', '/embeds', array( 'product_id' => '00000000-0000-1000-8000-000000000000' ) );
		$this->assertSame( 404, $status, 'A product of no catalogue is told from one that is there before a viewer is made.' );
		$this->assertSame( 'arkid_catalogue_link_not_found', $bad['code'] );

		$this->assertSame( array(), $this->sent( 'POST' ), 'Nothing was sent that makes a viewer.' );
	}

	public function test_arkids_own_refusal_of_a_new_viewer_reaches_the_dialog_per_field(): void {
		[ , $catalogue ] = $this->rest( 'GET', '/catalogue' );
		$id              = $catalogue['products'][0]['product_id'];

		// A colour ARkid takes no more than the plugin does, set after the plugin's own check.
		add_filter(
			'http_request_args',
			static function ( array $args ): array {
				if ( 'POST' === ( $args['method'] ?? '' ) ) {
					$body            = json_decode( (string) $args['body'], true );
					$body['color_a'] = 'red';
					$args['body']    = (string) wp_json_encode( $body );
				}
				return $args;
			}
		);

		[ $status, $bad ] = $this->rest( 'POST', '/embeds', array( 'product_id' => $id, 'color_a' => '#112233' ) );

		$this->assertSame( 422, $status );
		$this->assertSame( array( 'color_a' => 'A color as #RRGGBB.' ), $bad['data']['errors'] );
		$this->assertSame( 'A color as #RRGGBB.', $bad['message'] );
		$this->assertSame( 422, $this->sent( 'POST' )[0]['status'], 'It was ARkid that refused.' );
	}

	public function test_the_look_of_a_viewer_is_changed_through_the_route_with_only_what_differs(): void {
		$viewer = $this->plain_viewers()[0];
		$ids    = array_column( $viewer->all_colors, 'variant_id' );
		$wanted = array_slice( array_reverse( $ids ), 0, 2 );

		[ $status, $saved ] = $this->rest(
			'POST',
			'/embeds/' . $viewer->embed_id,
			array(
				'variants'    => $wanted,
				'color_a'     => '#ABCDEF',
				'color_b'     => $viewer->color_b,
				'environment' => 'env0',
			)
		);

		$this->assertSame( 200, $status );
		$this->assertSame( '#abcdef', $saved['color_a'] );
		$this->assertSame( 'env0', $saved['environment'] );
		$this->assertSame( $wanted, array_slice( $saved['variants'], 0, 2 ) );
		$this->assertCount( 2, $saved['colors'] );
		$this->assertCount( count( $ids ), $saved['all_colors'] );

		$this->assertCount( 1, $this->sent( 'PUT' ) );
		$this->assertSame(
			array(
				'color_a'     => '#abcdef',
				'environment' => 'env0',
				'variants'    => $wanted,
			),
			$this->sent( 'PUT' )[0]['sent'],
			'The background that was not changed is not sent.'
		);
	}

	public function test_a_colour_dot_is_one_write_of_the_colours_and_nothing_else(): void {
		$viewer = $this->plain_viewers()[0];
		$ids    = array_column( $viewer->all_colors, 'variant_id' );

		[ $status, $saved ] = $this->rest( 'POST', '/embeds/' . $viewer->embed_id, array( 'variants' => array_slice( $ids, 1 ) ) );

		$this->assertSame( 200, $status );
		$this->assertSame( array_slice( $ids, 1 ), $saved['variants'] );
		$this->assertSame( array( 'variants' => array_slice( $ids, 1 ) ), $this->sent( 'PUT' )[0]['sent'] );
	}

	public function test_a_save_of_what_the_viewer_already_has_asks_arkid_for_nothing_to_write(): void {
		$viewer = $this->plain_viewers()[0];

		[ $status, $saved ] = $this->rest(
			'POST',
			'/embeds/' . $viewer->embed_id,
			array(
				'color_a'     => strtoupper( $viewer->color_a ),
				'environment' => $viewer->environment,
			)
		);

		$this->assertSame( 200, $status );
		$this->assertSame( $viewer->color_a, $saved['color_a'] );
		$this->assertSame( array(), $this->sent( 'PUT' ) );
	}

	public function test_what_the_viewer_does_not_allow_is_refused_before_arkid_is_asked_to_write(): void {
		$viewer = $this->plain_viewers()[0];
		$path   = '/embeds/' . $viewer->embed_id;

		[ $status, $bad ] = $this->rest( 'POST', $path, array( 'color_a' => '#abc' ) );
		$this->assertSame( 400, $status );

		[ $status, $bad ] = $this->rest( 'POST', $path, array( 'environment' => 'nope' ) );
		$this->assertSame( 422, $status );
		$this->assertSame( array( 'environment' => 'That is not an environment ARkid offers.' ), $bad['data']['errors'] );

		[ $status, $bad ] = $this->rest( 'POST', $path, array( 'variants' => array( '00000000-0000-1000-8000-000000000000' ) ) );
		$this->assertSame( 422, $status );
		$this->assertSame( array( 'variants' => 'That is not a colour of this viewer.' ), $bad['data']['errors'] );

		[ $status, $bad ] = $this->rest( 'POST', $path, array( 'variants' => array() ) );
		$this->assertSame( 400, $status );

		[ $status ] = $this->rest( 'POST', $path, array() );
		$this->assertSame( 400, $status );

		$this->assertSame( array(), $this->sent( 'PUT' ) );
	}

	public function test_a_viewer_of_no_account_is_a_404_with_words_for_it(): void {
		foreach ( array( '00000000-0000-1000-8000-000000000000', 'xyz', 'AAAAAAAAAAAAAAAAAAAAAA' ) as $id ) {
			[ $status, $bad ] = $this->rest( 'POST', '/embeds/' . $id, array( 'color_a' => '#111111' ) );

			$this->assertSame( 404, $status, $id );
			$this->assertSame( 'That viewer does not exist in your ARkid account.', $bad['message'] );
		}

		$this->assertSame( array(), $this->sent( 'PUT' ), 'The viewer is asked for first, so nothing is written to one that is not there.' );
	}

	public function test_arkids_own_refusal_of_a_look_reaches_the_dialog_per_field(): void {
		$viewer = $this->plain_viewers()[0];

		add_filter(
			'http_request_args',
			static function ( array $args ): array {
				if ( 'PUT' === ( $args['method'] ?? '' ) ) {
					$args['body'] = (string) wp_json_encode( array( 'color_b' => 'blue' ) );
				}
				return $args;
			}
		);

		[ $status, $bad ] = $this->rest( 'POST', '/embeds/' . $viewer->embed_id, array( 'color_a' => '#112233' ) );

		$this->assertSame( 422, $status );
		$this->assertSame( array( 'color_b' => 'A color as #RRGGBB.' ), $bad['data']['errors'] );
		$this->assertSame( 422, $this->sent( 'PUT' )[0]['status'] );
	}

	public function test_the_environments_are_listed_in_the_language_of_the_user(): void {
		[ $status, $list ] = $this->rest( 'GET', '/environments' );

		$this->assertSame( 200, $status );
		$this->assertCount( 15, $list );
		$this->assertSame( array( 'environment', 'name', 'group' ), array_keys( $list[0] ) );
		$this->assertSame( 'source=woocommerce&lang=en', $this->exchanges[0]['query'] );
	}

	public function test_a_link_to_a_viewer_without_a_page_address_sends_the_page_of_the_product(): void {
		$viewer  = $this->plain_viewers()[0];
		$product = $this->product( 'Fame stroller' );

		[ $status, $link ] = $this->rest( 'POST', '/products/' . $product . '/link', array( 'embed_id' => $viewer->embed_id ) );
		$this->assertSame( 200, $status );
		$this->assertSame( 'linked', $link['state'] );
		$this->assertSame( array(), $this->sent( 'PUT' ), 'The link is saved first and sends nothing itself.' );
		$this->assertTrue( (bool) as_has_scheduled_action( FillEmbedderUrl::HOOK, array( 'product_id' => $product ), RefreshEmbeds::GROUP ) );

		// The background worker, as Action Scheduler runs it.
		do_action( FillEmbedderUrl::HOOK, $product );

		$put = $this->sent( 'PUT' );
		$this->assertCount( 1, $put );
		$this->assertSame( '/api/ecom/embed/' . $viewer->embed_id, $put[0]['path'] );
		$this->assertSame( array( 'embedder_url' => get_permalink( $product ) ), $put[0]['sent'] );
		$this->assertSame( 200, $put[0]['status'] );
		$this->assertSame( get_permalink( $product ), $put[0]['body']['embedder_url'], 'ARkid took the address.' );
	}

	public function test_a_replaced_viewer_is_given_the_page_and_the_one_it_replaces_is_left_alone(): void {
		[ $first, $second ] = $this->plain_viewers();
		$product            = $this->product( 'Fame stroller' );

		$this->rest( 'POST', '/products/' . $product . '/link', array( 'embed_id' => $first->embed_id ) );
		$this->rest( 'POST', '/products/' . $product . '/link', array( 'embed_id' => $second->embed_id ) );
		do_action( FillEmbedderUrl::HOOK, $product );

		$put = $this->sent( 'PUT' );
		$this->assertCount( 1, $put, 'One address is sent, to the viewer the product shows now.' );
		$this->assertSame( '/api/ecom/embed/' . $second->embed_id, $put[0]['path'] );
		$this->assertSame( 200, $put[0]['status'] );
	}

	public function test_a_viewer_that_has_a_page_address_is_never_written_to(): void {
		$addressed = $this->addressed_viewer();
		$product   = $this->product( 'Felix stroller' );

		[ $status, $link ] = $this->rest( 'POST', '/products/' . $product . '/link', array( 'embed_id' => $addressed->embed_id ) );
		$this->assertSame( 200, $status );
		$this->assertSame( 'linked', $link['state'] );
		$this->assertFalse( (bool) as_has_scheduled_action( FillEmbedderUrl::HOOK, array( 'product_id' => $product ), RefreshEmbeds::GROUP ) );

		// Even a worker that is run by hand asks first and sends nothing.
		do_action( FillEmbedderUrl::HOOK, $product );
		$this->assertSame( array(), $this->sent( 'PUT' ) );
	}

	public function test_the_daily_refresh_queues_the_page_of_a_product_whose_viewer_has_none_and_the_worker_sends_it(): void {
		$viewer  = $this->plain_viewers()[0];
		$product = $this->product( 'Fame stroller' );
		update_post_meta( $product, PostMeta::KEY_EMBED_ID, $viewer->embed_id );

		do_action( RefreshEmbeds::HOOK_PRODUCT, $product );

		$this->assertTrue( (bool) as_has_scheduled_action( FillEmbedderUrl::HOOK, array( 'product_id' => $product ), RefreshEmbeds::GROUP ) );
		$this->assertSame( array(), $this->sent( 'PUT' ), 'The refresh only reads.' );

		do_action( FillEmbedderUrl::HOOK, $product );
		$this->assertSame( 200, $this->sent( 'PUT' )[0]['status'] );
		$this->assertSame( array( 'embedder_url' => get_permalink( $product ) ), $this->sent( 'PUT' )[0]['sent'] );
	}

	public function test_a_product_that_is_not_published_sends_no_address(): void {
		$viewer  = $this->plain_viewers()[0];
		$product = $this->product( 'Fame stroller', 'draft' );

		$this->rest( 'POST', '/products/' . $product . '/link', array( 'embed_id' => $viewer->embed_id ) );
		do_action( FillEmbedderUrl::HOOK, $product );

		$this->assertSame( array(), $this->sent( 'PUT' ) );
	}
}
