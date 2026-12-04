<?php
/**
 * The viewer picker's reads: filters by brand and type, the brands themselves,
 * and the viewers that match a product's name first.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Tests\Integration\Rest;

use Arkid\CatalogueLink\PostMeta;
use Arkid\CatalogueLink\Settings\ApiKey;
use Arkid\CatalogueLink\Settings\Options;
use Arkid\CatalogueLink\Tests\Integration\TestCase;

final class ControllerPickerTest extends TestCase {

	private const ROUTE = '/arkid-catalogue-link/v1/embeds';

	public function set_up(): void {
		parent::set_up();

		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		global $wp_rest_server;
		$wp_rest_server = new \WP_REST_Server();
		do_action( 'rest_api_init', $wp_rest_server );

		$this->set_api_key( 'test-key' );

		$this->stub_list(
			array(
				array( 'Felix', 'Highchair', 'pdp' ),
				array( 'Müller Möbel', 'Straßenlampe', 'pdp' ),
				array( 'Felix', 'Learning Tower', 'exp' ),
				array( 'Felix', 'Learning Tower Natural', 'pdp' ),
				array( 'Ørsted Design', 'Sofa', 'asm' ),
				array( '', 'Unbranded', 'pdp' ),
			)
		);
	}

	public function tear_down(): void {
		global $wp_rest_server;
		$wp_rest_server = null;
		delete_option( Options::OPTION_KEY );
		delete_option( ApiKey::SETTING );
		parent::tear_down();
	}

	/**
	 * @param array<int, array{0: string, 1: string, 2: string, 3?: string}> $rows brand, product, type, and the id of the catalogue product the viewer is made from, if the test cares.
	 */
	private function stub_list( array $rows ): void {
		$data = array();
		foreach ( $rows as $index => $row ) {
			$payload                 = $this->embed_payload( 'embed-' . ( $index + 1 ) );
			$payload['row_number']   = $index + 1;
			$payload['brand_name']   = $row[0];
			$payload['product_name'] = $row[1];
			$payload['type']         = $row[2];
			$payload['product_id']   = $row[3] ?? '';
			$data[]                  = $payload;
		}

		$this->stub_http( '/api/ecom/embed', array( 'data' => $data ) );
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

	/**
	 * @param array<string, mixed> $params
	 */
	private function get( string $route, array $params = array() ): \WP_REST_Response {
		$request = new \WP_REST_Request( 'GET', $route );
		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}

		return rest_do_request( $request );
	}

	/**
	 * @param array<string, mixed> $params
	 *
	 * @return array<int, int> Row numbers of the viewers listed, in order.
	 */
	private function rows( array $params = array() ): array {
		$response = $this->get( self::ROUTE, $params );
		$this->assertSame( 200, $response->get_status() );

		$rows = array();
		foreach ( (array) $response->get_data() as $item ) {
			$this->assertIsArray( $item );
			$embed  = $item['embed'] ?? array();
			$rows[] = is_array( $embed ) ? (int) ( $embed['row_number'] ?? 0 ) : 0;
		}

		return $rows;
	}

	/**
	 * @param array<string, mixed> $params
	 *
	 * @return array<int, int> Row numbers of the viewers flagged as suggested.
	 */
	private function suggested( array $params ): array {
		$suggested = array();
		foreach ( (array) $this->get( self::ROUTE, $params )->get_data() as $item ) {
			$this->assertIsArray( $item );
			$this->assertIsBool( $item['suggested'] );
			if ( $item['suggested'] ) {
				$embed       = $item['embed'];
				$suggested[] = is_array( $embed ) ? (int) $embed['row_number'] : 0;
			}
		}

		return $suggested;
	}

	public function test_a_brand_narrows_the_list_to_its_viewers(): void {
		$this->assertSame( array( 1, 3, 4 ), $this->rows( array( 'brand' => 'Felix' ) ) );
		$this->assertSame( array( 2 ), $this->rows( array( 'brand' => 'Müller Möbel' ) ) );
	}

	public function test_a_brand_is_found_without_its_accents_or_capitals(): void {
		$this->assertSame( array( 2 ), $this->rows( array( 'brand' => 'muller mobel' ) ) );
		$this->assertSame( array( 5 ), $this->rows( array( 'brand' => 'ørsted design' ) ) );
		$this->assertSame( array( 1, 3, 4 ), $this->rows( array( 'brand' => 'FELIX' ) ) );
	}

	/**
	 * The brand dropdown sends back the name the account has, character for
	 * character. `sanitize_text_field()` would take "%Be" out of "50%Beef Co" as
	 * if it were a percent-encoded octet, and the brand would match nothing.
	 */
	public function test_a_brand_with_a_percent_sign_is_found_as_the_dropdown_sent_it(): void {
		$this->stub_list(
			array(
				array( '50%Beef Co', 'Grill', 'pdp' ),
				array( 'Felix', 'Highchair', 'pdp' ),
			)
		);

		$this->assertSame( array( 1 ), $this->rows( array( 'brand' => '50%Beef Co' ) ) );
		$this->assertSame( array( 1 ), $this->rows( array( 'search' => '50%Beef' ) ), 'A search is not cut either.' );
		$this->assertSame( array( '50%Beef Co', 'Felix' ), (array) $this->get( '/arkid-catalogue-link/v1/brands' )->get_data() );
	}

	public function test_a_brand_that_no_viewer_has_lists_nothing(): void {
		$this->assertSame( array(), $this->rows( array( 'brand' => 'Nobody' ) ) );
	}

	public function test_a_type_narrows_the_list_to_that_type(): void {
		$this->assertSame( array( 3 ), $this->rows( array( 'type' => 'exp' ) ) );
		$this->assertSame( array( 1, 2, 4, 6 ), $this->rows( array( 'type' => 'PDP' ) ) );
	}

	public function test_brand_type_and_search_work_together(): void {
		$this->assertSame( array( 3, 4 ), $this->rows( array( 'brand' => 'Felix', 'search' => 'learning' ) ) );
		$this->assertSame( array( 4 ), $this->rows( array( 'brand' => 'Felix', 'search' => 'learning', 'type' => 'pdp' ) ) );
		$this->assertSame( array(), $this->rows( array( 'brand' => 'Felix', 'search' => 'lampe' ) ) );
	}

	/**
	 * @dataProvider bad_filters
	 *
	 * @param array<string, mixed> $params
	 */
	public function test_a_filter_that_is_not_valid_is_refused( array $params ): void {
		$this->assertSame( 400, $this->get( self::ROUTE, $params )->get_status() );
	}

	/**
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function bad_filters(): array {
		return array(
			'a type with a space'          => array( array( 'type' => 'a b' ) ),
			'a type that is a tag'         => array( array( 'type' => '<b>' ) ),
			'a type that is too long'      => array( array( 'type' => str_repeat( 'a', 33 ) ) ),
			'a product that is not a number' => array( array( 'for_product' => 'abc' ) ),
			'a negative product'           => array( array( 'for_product' => -4 ) ),
			'a brand that is too long'     => array( array( 'brand' => str_repeat( 'a', 201 ) ) ),
			'a search that is too long'    => array( array( 'search' => str_repeat( 'a', 201 ) ) ),
		);
	}

	public function test_the_viewers_that_match_a_product_come_first_and_are_flagged(): void {
		$id = $this->product( 'Felix Learning Tower' );

		$this->assertSame( array( 3, 4, 1, 2, 5, 6 ), $this->rows( array( 'for_product' => $id ) ) );
		$this->assertSame( array( 3, 4 ), $this->suggested( array( 'for_product' => $id ) ) );
	}

	public function test_without_a_product_nothing_is_suggested_and_the_order_is_the_accounts(): void {
		$this->assertSame( array( 1, 2, 3, 4, 5, 6 ), $this->rows() );
		$this->assertSame( array(), $this->suggested( array() ) );
		$this->assertSame( array(), $this->suggested( array( 'for_product' => 0 ) ) );
	}

	public function test_a_product_nothing_matches_gets_the_plain_list(): void {
		$id = $this->product( 'Garden Hose' );

		$this->assertSame( array( 1, 2, 3, 4, 5, 6 ), $this->rows( array( 'for_product' => $id ) ) );
		$this->assertSame( array(), $this->suggested( array( 'for_product' => $id ) ) );
	}

	/**
	 * A brand filter changes what is listed, not which viewers match the product:
	 * those stay suggested wherever they are, and come first among what is left.
	 */
	public function test_suggestions_survive_a_filter_and_the_search(): void {
		$id = $this->product( 'Felix Learning Tower' );

		$this->assertSame( array( 3, 4, 1 ), $this->rows( array( 'for_product' => $id, 'brand' => 'Felix' ) ) );
		$this->assertSame( array( 3, 4 ), $this->suggested( array( 'for_product' => $id, 'brand' => 'Felix' ) ) );
		$this->assertSame( array( 1 ), $this->rows( array( 'for_product' => $id, 'search' => 'highchair' ) ) );
		$this->assertSame( array(), $this->suggested( array( 'for_product' => $id, 'search' => 'highchair' ) ), 'The viewer that is listed does not match.' );
		$this->assertSame( array( 3 ), $this->rows( array( 'for_product' => $id, 'type' => 'exp' ) ) );
	}

	public function test_a_product_is_matched_with_its_brand(): void {
		if ( ! taxonomy_exists( 'product_brand' ) ) {
			$this->markTestSkipped( 'This WooCommerce has no brand taxonomy.' );
		}
		$id = $this->product( 'Learning Tower' );
		wp_set_object_terms( $id, array( 'Felix' ), 'product_brand' );

		$this->assertContains( 3, $this->suggested( array( 'for_product' => $id ) ) );
	}

	/**
	 * Viewers of one catalogue product, such as a product page and an experience
	 * of the same chair, carry the same names, so a product that matches one of
	 * them by name matches the other. They are suggested together without a name
	 * match only for a product that already has a viewer: its other viewers of
	 * that catalogue product are suggested, whatever the shop calls the product.
	 */
	private function stub_twin_list(): void {
		$this->stub_list(
			array(
				array( 'Felix', 'Highchair', 'pdp', 'prod-chair' ),
				array( 'Müller Möbel', 'Straßenlampe', 'pdp', 'prod-lamp' ),
				array( 'Felix', 'Learning Tower', 'exp', 'prod-tower' ),
				array( 'Felix', 'Learning Tower Natural', 'pdp', 'prod-tower-natural' ),
				array( 'Ørsted Design', 'Sofa', 'asm', 'prod-sofa' ),
				array( '', 'Unbranded', 'pdp', '' ),
				array( 'Felix', 'Learning Tower', 'pdp', 'PROD-TOWER' ),
			)
		);
	}

	private function product_with_viewer( string $title, string $embed_id ): int {
		$id = $this->product( $title );
		update_post_meta( $id, PostMeta::KEY_EMBED_ID, $embed_id );

		return $id;
	}

	public function test_the_other_viewers_of_the_linked_viewers_product_are_suggested_too(): void {
		$this->stub_twin_list();
		$id = $this->product_with_viewer( 'Garden Hose', 'embed-3' );

		$this->assertSame( array( 3, 7, 1, 2, 4, 5, 6 ), $this->rows( array( 'for_product' => $id ) ) );
		$this->assertSame( array( 3, 7 ), $this->suggested( array( 'for_product' => $id ) ), 'The viewer the product has, and its twin of the other type.' );
	}

	public function test_a_name_match_comes_before_the_viewers_of_the_linked_product(): void {
		$this->stub_twin_list();
		$id = $this->product_with_viewer( 'Felix Highchair', 'embed-3' );

		$this->assertSame( array( 1, 3, 7, 2, 4, 5, 6 ), $this->rows( array( 'for_product' => $id ) ) );
		$this->assertSame( array( 1, 3, 7 ), $this->suggested( array( 'for_product' => $id ) ) );
	}

	public function test_a_viewer_that_matches_by_name_and_by_product_is_suggested_once(): void {
		$this->stub_twin_list();
		$id = $this->product_with_viewer( 'Felix Learning Tower', 'embed-7' );

		$rows = $this->rows( array( 'for_product' => $id ) );

		$this->assertSame( array( 1, 2, 3, 4, 5, 6, 7 ), $this->sorted( $rows ), 'Every viewer is listed once.' );
		$this->assertSame( array( 3, 4, 7 ), $this->sorted( $this->suggested( array( 'for_product' => $id ) ) ) );
		$this->assertSame( array( 3, 4, 7 ), $this->sorted( array_slice( $rows, 0, 3 ) ), 'The suggested ones come first.' );
	}

	/**
	 * @param array<int, int> $numbers
	 *
	 * @return array<int, int>
	 */
	private function sorted( array $numbers ): array {
		sort( $numbers );

		return $numbers;
	}

	public function test_a_filter_does_not_change_which_viewers_of_the_linked_product_are_suggested(): void {
		$this->stub_twin_list();
		$id = $this->product_with_viewer( 'Garden Hose', 'embed-3' );

		$this->assertSame( array( 3, 7, 1, 4 ), $this->rows( array( 'for_product' => $id, 'brand' => 'Felix' ) ) );
		$this->assertSame( array( 3, 7 ), $this->suggested( array( 'for_product' => $id, 'brand' => 'Felix' ) ) );
		$this->assertSame( array( 7, 4 ), $this->rows( array( 'for_product' => $id, 'type' => 'pdp', 'search' => 'tower' ) ) );
		$this->assertSame( array( 7 ), $this->suggested( array( 'for_product' => $id, 'type' => 'pdp', 'search' => 'tower' ) ) );
	}

	public function test_a_linked_viewer_that_is_gone_or_has_no_product_suggests_nothing_more(): void {
		$this->stub_twin_list();

		$gone = $this->product_with_viewer( 'Garden Hose', 'embed-deleted' );
		$this->assertSame( array(), $this->suggested( array( 'for_product' => $gone ) ) );

		$bare = $this->product_with_viewer( 'Garden Hose', 'embed-6' );
		$this->assertSame( array(), $this->suggested( array( 'for_product' => $bare ) ), 'A viewer without a product id has no twins; another viewer without one is not one.' );

		$none = $this->product( 'Garden Hose' );
		$this->assertSame( array(), $this->suggested( array( 'for_product' => $none ) ) );
	}

	public function test_the_viewer_ids_of_the_link_are_compared_without_regard_to_case(): void {
		$this->stub_twin_list();
		$id = $this->product_with_viewer( 'Garden Hose', 'EMBED-3' );

		$this->assertSame( array( 3, 7 ), $this->suggested( array( 'for_product' => $id ) ) );
	}

	public function test_a_product_that_does_not_exist_is_refused(): void {
		$this->assertSame( 404, $this->get( self::ROUTE, array( 'for_product' => 99999 ) )->get_status() );
		$this->assertSame( array(), $this->http_calls );
	}

	public function test_a_post_that_is_not_a_product_is_refused(): void {
		$post = (int) self::factory()->post->create( array( 'post_type' => 'post' ) );

		$this->assertSame( 404, $this->get( self::ROUTE, array( 'for_product' => $post ) )->get_status() );
	}

	public function test_a_product_one_may_not_edit_is_refused(): void {
		$id = $this->product( 'Felix Learning Tower' );
		add_filter(
			'map_meta_cap',
			static fn( array $caps, string $cap, int $user, array $args ): array => 'edit_post' === $cap && ( $args[0] ?? 0 ) === $id ? array( 'do_not_allow' ) : $caps,
			10,
			4
		);

		$this->assertSame( 403, $this->get( self::ROUTE, array( 'for_product' => $id ) )->get_status() );
		$this->assertSame( array(), $this->http_calls, 'The product is checked before ARkid is asked.' );
	}

	public function test_the_brands_are_listed_once_each_in_reading_order(): void {
		$response = $this->get( '/arkid-catalogue-link/v1/brands' );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'Felix', 'Müller Möbel', 'Ørsted Design' ), $response->get_data() );
	}

	public function test_the_brands_route_is_for_store_managers_and_needs_a_key(): void {
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( 403, $this->get( '/arkid-catalogue-link/v1/brands' )->get_status() );

		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->get( '/arkid-catalogue-link/v1/brands' )->get_status() );

		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		delete_option( ApiKey::SETTING );
		$this->assertSame( 412, $this->get( '/arkid-catalogue-link/v1/brands' )->get_status() );
	}

	public function test_the_brands_route_says_when_arkid_cannot_be_reached(): void {
		$this->stub_http_status( '/api/ecom/embed', 503 );

		$this->assertSame( 502, $this->get( '/arkid-catalogue-link/v1/brands' )->get_status() );
	}

	public function test_the_brands_route_is_not_taken_for_a_viewer_called_brands(): void {
		$this->http_responses = array();
		$this->stub_http( '/api/ecom/embed/brands', $this->embed_payload( 'brands', 'https://catalogue.arkid.app/e/brands' ) );

		$one = $this->get( '/arkid-catalogue-link/v1/embeds/brands' );

		$this->assertSame( 200, $one->get_status() );
		$this->assertSame( 'brands', ( (array) $one->get_data() )['embed_id'] );
	}
}
