<?php
/**
 * The REST routes that link a viewer to a product and take it off again.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Tests\Integration\Rest;

use Arkid\CatalogueLink\PostMeta;
use Arkid\CatalogueLink\Settings\ApiKey;
use Arkid\CatalogueLink\Settings\Options;
use Arkid\CatalogueLink\Tests\Integration\TestCase;

final class ControllerLinkTest extends TestCase {

	private const BASE = '/arkid-catalogue-link/v1/products/';

	public function set_up(): void {
		parent::set_up();

		$this->as_role( 'administrator' );

		global $wp_rest_server;
		$wp_rest_server = new \WP_REST_Server();
		do_action( 'rest_api_init', $wp_rest_server );

		$this->set_api_key( 'test-key' );
	}

	public function tear_down(): void {
		global $wp_rest_server;
		$wp_rest_server = null;
		unset( $GLOBALS['wp_rest_auth_cookie'], $_SERVER['HTTP_X_WP_NONCE'] );
		remove_all_filters( 'arkid_catalogue_link_write_capability' );
		delete_option( Options::OPTION_KEY );
		delete_option( ApiKey::SETTING );
		parent::tear_down();
	}

	private function as_role( string $role ): void {
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => $role ) ) );
	}

	private function product( string $title = 'Fame stroller' ): int {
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
	private function post( string $path, array $params = array() ): \WP_REST_Response {
		$request = new \WP_REST_Request( 'POST', self::BASE . $path );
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

	public function test_linking_stores_the_viewer_and_says_what_was_there_before(): void {
		$id = $this->make_product_with_embed( 'old-111', 'above_product' );
		$this->stub_http( '/api/ecom/embed/', $this->embed_payload( 'new-999', 'https://catalogue.arkid.app/e/new-999' ) );

		$response = $this->post( $id . '/link', array( 'embed_id' => 'new-999' ) );
		$data     = $this->data( $response );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'new-999', PostMeta::embed_id( $id ) );
		$this->assertSame( 'https://catalogue.arkid.app/e/new-999', PostMeta::embed_url( $id ) );
		$this->assertSame( 'above_product', PostMeta::position( $id ), 'A link without a position leaves the override alone.' );

		$this->assertSame( $id, $data['product_id'] );
		$this->assertTrue( $data['linked'] );
		$this->assertSame( 'new-999', $data['embed_id'] );
		$this->assertSame( 'linked', $data['state'] );
		$this->assertSame( '#7 - ARkid - Test Chair - 2026-01-01', $data['label'] );
		$this->assertSame(
			array(
				'embed_id' => 'old-111',
				'position' => 'above_product',
			),
			$data['previous']
		);
	}

	public function test_linking_can_set_the_position_too(): void {
		$id = $this->make_product_with_embed( 'old-111', 'above_product' );
		$this->stub_http( '/api/ecom/embed/', $this->embed_payload( 'new-999', 'https://catalogue.arkid.app/e/new-999' ) );

		$this->post( $id . '/link', array( 'embed_id' => 'new-999', 'position' => 'button_only' ) );
		$this->assertSame( 'button_only', PostMeta::position( $id ) );

		$this->post( $id . '/link', array( 'embed_id' => 'new-999', 'position' => '' ) );
		$this->assertSame( '', PostMeta::position( $id ) );
	}

	/**
	 * "None" is a position like the others, so the routes that take one accept it:
	 * a product whose viewer the block or the shortcode places can be linked and
	 * unlinked from the Products list without losing that choice.
	 */
	public function test_the_position_none_is_accepted_when_linking_and_unlinking(): void {
		$id = $this->make_product_with_embed( 'old-111', 'above_product' );
		$this->stub_http( '/api/ecom/embed/', $this->embed_payload( 'new-999', 'https://catalogue.arkid.app/e/new-999' ) );

		$response = $this->post( $id . '/link', array( 'embed_id' => 'new-999', 'position' => 'none' ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'none', PostMeta::position( $id ) );
		$this->assertSame( 'none', $this->data( $response )['position'] );

		$this->post( $id . '/link', array( 'embed_id' => 'new-999', 'position' => 'button_only' ) );
		$response = $this->post( $id . '/unlink', array( 'position' => 'none' ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'none', PostMeta::position( $id ) );
	}

	public function test_a_viewer_ARkid_does_not_have_is_linked_and_flagged_not_hidden(): void {
		$id = $this->product();
		$this->stub_http_status( '/api/ecom/embed/', 404 );

		$data = $this->data( $this->post( $id . '/link', array( 'embed_id' => 'gone-222' ) ) );

		$this->assertSame( 'missing', $data['state'] );
		$this->assertSame( 'gone-222', PostMeta::embed_id( $id ) );
	}

	public function test_a_viewer_ARkid_cannot_be_asked_about_is_linked_unsynced(): void {
		$id = $this->product();

		$data = $this->data( $this->post( $id . '/link', array( 'embed_id' => 'new-222' ) ) );

		$this->assertSame( 'not_synced', $data['state'] );
		$this->assertSame( 'new-222', PostMeta::embed_id( $id ) );
	}

	public function test_unlinking_removes_the_viewer_keeps_the_position_and_says_how_to_undo(): void {
		$id = $this->make_product_with_embed( 'abc-123', 'button_only' );

		$response = $this->post( $id . '/unlink' );
		$data     = $this->data( $response );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( '', PostMeta::embed_id( $id ) );
		$this->assertSame( 'button_only', PostMeta::position( $id ) );
		$this->assertFalse( $data['linked'] );
		$this->assertSame( 'none', $data['state'] );
		$this->assertSame( 'button_only', $data['position'] );
		$this->assertSame(
			array(
				'embed_id' => 'abc-123',
				'position' => 'button_only',
			),
			$data['previous']
		);
		$this->assertSame( array(), $this->http_calls, 'Unlinking asks ARkid nothing.' );
	}

	public function test_unlinking_needs_no_api_key_but_linking_does(): void {
		delete_option( ApiKey::SETTING );
		$id = $this->make_product_with_embed( 'abc-123' );

		$this->assertSame( 412, $this->post( $id . '/link', array( 'embed_id' => 'new-999' ) )->get_status() );
		$this->assertSame( 'abc-123', PostMeta::embed_id( $id ) );

		$this->assertSame( 200, $this->post( $id . '/unlink' )->get_status() );
		$this->assertSame( '', PostMeta::embed_id( $id ) );
	}

	/**
	 * An unlink followed by what its answer says was there is the undo.
	 */
	public function test_the_answer_of_an_unlink_is_what_undoes_it(): void {
		$id = $this->make_product_with_embed( 'abc-123', 'above_product', 'https://catalogue.arkid.app/e/abc-123' );
		$this->stub_http( '/api/ecom/embed/', $this->embed_payload( 'abc-123', 'https://catalogue.arkid.app/e/abc-123' ) );

		$previous = $this->data( $this->post( $id . '/unlink' ) )['previous'];
		$this->assertIsArray( $previous );
		$this->post( $id . '/link', $previous );

		$this->assertSame( 'abc-123', PostMeta::embed_id( $id ) );
		$this->assertSame( 'above_product', PostMeta::position( $id ) );
		$this->assertSame( 'https://catalogue.arkid.app/e/abc-123', PostMeta::embed_url( $id ) );
	}

	public function test_the_answer_carries_the_products_cell_of_the_list(): void {
		$id = $this->product();
		$this->stub_http( '/api/ecom/embed/new-999', $this->embed_payload( 'new-999', 'https://catalogue.arkid.app/e/new-999' ) );

		$data = $this->data( $this->post( $id . '/link', array( 'embed_id' => 'new-999' ) ) );

		$this->assertIsString( $data['cell'] );
		$this->assertStringContainsString( 'arkid-catalogue-link__cell', $data['cell'] );
		$this->assertStringContainsString( '#7 ARkid Test Chair', $data['cell'] );
		$this->assertStringContainsString( 'Linked</span>', $data['cell'] );
		$this->assertCount( 1, $this->http_calls, 'The viewer was asked for once; the cell asks for nothing more.' );
	}

	/**
	 * The cell of a viewer that was not found or could not be asked about shows
	 * what is stored, and does not ask ARkid a second time.
	 */
	public function test_the_cell_of_a_viewer_that_could_not_be_checked_asks_nothing_more(): void {
		$id = $this->product();

		$data = $this->data( $this->post( $id . '/link', array( 'embed_id' => 'new-222' ) ) );

		$this->assertIsString( $data['cell'] );
		$this->assertStringContainsString( 'new-222', $data['cell'] );
		$this->assertStringContainsString( 'Not synced yet', $data['cell'] );
		$this->assertCount( 1, $this->http_calls );
	}

	public function test_the_cell_of_an_unlinked_product_has_no_viewer_in_it(): void {
		$id = $this->make_product_with_embed( 'abc-123' );

		$data = $this->data( $this->post( $id . '/unlink' ) );

		$this->assertIsString( $data['cell'] );
		$this->assertStringNotContainsString( 'abc-123', $data['cell'] );
		$this->assertStringContainsString( 'No viewer', $data['cell'] );
	}

	/**
	 * @dataProvider bad_requests
	 *
	 * @param array<string, mixed> $params
	 */
	public function test_a_request_that_is_not_valid_is_refused_and_changes_nothing( string $route, array $params ): void {
		$id = $this->make_product_with_embed( 'abc-123', 'above_product' );

		$response = $this->post( $id . '/' . $route, $params );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'abc-123', PostMeta::embed_id( $id ) );
		$this->assertSame( 'above_product', PostMeta::position( $id ) );
		$this->assertSame( array(), $this->http_calls );
	}

	/**
	 * @return array<string, array{0: string, 1: array<string, mixed>}>
	 */
	public static function bad_requests(): array {
		return array(
			'no viewer to link'          => array( 'link', array() ),
			'an empty viewer id'         => array( 'link', array( 'embed_id' => '' ) ),
			'a viewer id with a slash'   => array( 'link', array( 'embed_id' => '../x' ) ),
			'a viewer id of a script'    => array( 'link', array( 'embed_id' => '<script>' ) ),
			'a viewer id that is a list' => array( 'link', array( 'embed_id' => array( 'a' ) ) ),
			'a viewer id too long'       => array( 'link', array( 'embed_id' => str_repeat( 'a', 65 ) ) ),
			'a position of no kind'      => array( 'link', array( 'embed_id' => 'new-999', 'position' => 'sideways' ) ),
			'a position that is a list'  => array( 'link', array( 'embed_id' => 'new-999', 'position' => array( 'x' ) ) ),
			'a position to unlink with'  => array( 'unlink', array( 'position' => 'sideways' ) ),
		);
	}

	public function test_a_product_that_does_not_exist_is_refused(): void {
		$this->assertSame( 403, $this->post( '99999/link', array( 'embed_id' => 'new-999' ) )->get_status() );
		$this->assertSame( 403, $this->post( '99999/unlink' )->get_status() );
		$this->assertSame( array(), $this->http_calls );
	}

	public function test_a_post_that_is_not_a_product_is_refused(): void {
		$post_id = (int) self::factory()->post->create( array( 'post_type' => 'post' ) );

		$this->assertSame( 403, $this->post( $post_id . '/link', array( 'embed_id' => 'new-999' ) )->get_status() );
		$this->assertSame( '', PostMeta::embed_id( $post_id ) );
	}

	/**
	 * @dataProvider routes
	 *
	 * @param array<string, mixed> $params
	 */
	public function test_nobody_who_is_not_logged_in_may_write( string $route, array $params ): void {
		$id = $this->make_product_with_embed( 'abc-123' );
		wp_set_current_user( 0 );

		$response = $this->post( $id . '/' . $route, $params );

		$this->assertSame( 401, $response->get_status() );
		$this->assertSame( 'abc-123', PostMeta::embed_id( $id ) );
		$this->assertSame( array(), $this->http_calls );
	}

	/**
	 * @dataProvider routes
	 *
	 * @param array<string, mixed> $params
	 */
	public function test_a_subscriber_may_not_write( string $route, array $params ): void {
		$id = $this->make_product_with_embed( 'abc-123' );
		$this->as_role( 'subscriber' );

		$this->assertSame( 403, $this->post( $id . '/' . $route, $params )->get_status() );
		$this->assertSame( 'abc-123', PostMeta::embed_id( $id ) );
	}

	/**
	 * An editor edits posts, not the shop's products, and manages nothing of the
	 * store.
	 *
	 * @dataProvider routes
	 *
	 * @param array<string, mixed> $params
	 */
	public function test_an_editor_may_not_write( string $route, array $params ): void {
		$id = $this->make_product_with_embed( 'abc-123' );
		$this->as_role( 'editor' );

		$this->assertSame( 403, $this->post( $id . '/' . $route, $params )->get_status() );
		$this->assertSame( 'abc-123', PostMeta::embed_id( $id ) );
	}

	/**
	 * @dataProvider routes
	 *
	 * @param array<string, mixed> $params
	 */
	public function test_a_shop_manager_may_write( string $route, array $params ): void {
		$id = $this->make_product_with_embed( 'abc-123' );
		$this->stub_http( '/api/ecom/embed/', $this->embed_payload( 'new-999', 'https://catalogue.arkid.app/e/new-999' ) );
		$this->as_role( 'shop_manager' );

		$this->assertSame( 200, $this->post( $id . '/' . $route, $params )->get_status() );
	}

	/**
	 * @return array<string, array{0: string, 1: array<string, mixed>}>
	 */
	public static function routes(): array {
		return array(
			'link'   => array( 'link', array( 'embed_id' => 'new-999' ) ),
			'unlink' => array( 'unlink', array() ),
		);
	}

	/**
	 * Someone who can manage the shop but not edit this product (WordPress says
	 * so per product, for instance of one that belongs to another author on a
	 * site that limits it) may not change its link either.
	 */
	public function test_the_write_also_needs_permission_to_edit_that_product(): void {
		$id = $this->make_product_with_embed( 'abc-123' );
		add_filter(
			'map_meta_cap',
			static fn( array $caps, string $cap, int $user, array $args ): array => 'edit_post' === $cap && ( $args[0] ?? 0 ) === $id ? array( 'do_not_allow' ) : $caps,
			10,
			4
		);

		$this->assertSame( 403, $this->post( $id . '/unlink' )->get_status() );
		$this->assertSame( 'abc-123', PostMeta::embed_id( $id ) );
	}

	public function test_a_site_can_make_the_write_stricter_with_one_filter(): void {
		$id = $this->make_product_with_embed( 'abc-123' );
		add_filter( 'arkid_catalogue_link_write_capability', static fn(): string => 'manage_options' );

		$this->as_role( 'shop_manager' );
		$this->assertSame( 403, $this->post( $id . '/unlink' )->get_status(), 'A shop manager has manage_woocommerce, not manage_options.' );
		$this->assertSame( 'abc-123', PostMeta::embed_id( $id ) );

		$this->as_role( 'administrator' );
		$this->assertSame( 200, $this->post( $id . '/unlink' )->get_status() );
	}

	public function test_a_filter_that_gives_no_capability_locks_every_write(): void {
		$id = $this->make_product_with_embed( 'abc-123' );
		add_filter( 'arkid_catalogue_link_write_capability', static fn(): bool => false );

		$this->assertSame( 403, $this->post( $id . '/unlink' )->get_status() );
		$this->assertSame( 'abc-123', PostMeta::embed_id( $id ) );
	}

	/**
	 * The shop manager that may no longer write still reads: the viewers and the
	 * Products list's ARkid column are for store managers.
	 */
	public function test_reading_stays_with_the_store_manager_when_writing_is_stricter(): void {
		add_filter( 'arkid_catalogue_link_write_capability', static fn(): string => 'manage_options' );
		$this->stub_http( '/api/ecom/embed', array( 'data' => array() ) );
		$this->as_role( 'shop_manager' );

		$this->assertSame( 200, rest_do_request( new \WP_REST_Request( 'GET', '/arkid-catalogue-link/v1/embeds' ) )->get_status() );
	}

	/**
	 * The route is behind WordPress's cookie check: a request from a logged-in
	 * browser that does not carry the REST nonce is treated as anonymous, so a
	 * page of another site cannot make the browser unlink anything.
	 */
	public function test_a_logged_in_browser_without_the_rest_nonce_is_anonymous(): void {
		$id = $this->make_product_with_embed( 'abc-123' );

		$GLOBALS['wp_rest_auth_cookie'] = true;
		unset( $_SERVER['HTTP_X_WP_NONCE'], $_REQUEST['_wpnonce'] );
		$checked = rest_cookie_check_errors( null );

		$this->assertTrue( $checked, 'No nonce: WordPress drops the user.' );
		$this->assertSame( 0, get_current_user_id() );
		$this->assertSame( 401, $this->post( $id . '/unlink' )->get_status() );
		$this->assertSame( 'abc-123', PostMeta::embed_id( $id ) );
	}

	public function test_the_write_routes_take_no_get(): void {
		$id = $this->make_product_with_embed( 'abc-123' );

		foreach ( array( 'link', 'unlink' ) as $route ) {
			$response = rest_do_request( new \WP_REST_Request( 'GET', self::BASE . $id . '/' . $route ) );
			$this->assertSame( 404, $response->get_status() );
		}
		$this->assertSame( 'abc-123', PostMeta::embed_id( $id ) );
	}
}
