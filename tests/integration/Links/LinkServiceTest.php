<?php
/**
 * The one place that writes a product's link.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Tests\Integration\Links;

use Arkid\CatalogueLink\Api\ClientFactory;
use Arkid\CatalogueLink\Links\LinkService;
use Arkid\CatalogueLink\Links\LinkState;
use Arkid\CatalogueLink\PostMeta;
use Arkid\CatalogueLink\Settings\ApiKey;
use Arkid\CatalogueLink\Settings\Options;
use Arkid\CatalogueLink\Tests\Integration\TestCase;

final class LinkServiceTest extends TestCase {

	private function service(): LinkService {
		return new LinkService( new ClientFactory( new ApiKey() ) );
	}

	public function set_up(): void {
		parent::set_up();
		$this->set_api_key( 'test-key' );
	}

	public function tear_down(): void {
		delete_option( Options::OPTION_KEY );
		delete_option( ApiKey::SETTING );
		parent::tear_down();
	}

	private function product(): int {
		return (int) self::factory()->post->create( array( 'post_type' => 'product' ) );
	}

	private function has_retry( int $product_id ): bool {
		return (bool) as_has_scheduled_action(
			'arkid_catalogue_link_refresh_product',
			array( 'product_id' => $product_id ),
			'arkid-catalogue-link'
		);
	}

	public function test_a_viewer_ARkid_has_is_stored_whole(): void {
		$id = $this->product();
		$this->stub_http( '/api/ecom/embed/', $this->embed_payload( 'new-999', 'https://catalogue.arkid.app/e/new-999' ) );

		$result = $this->service()->link( $id, 'new-999', 'below_product' );

		$this->assertSame( 'new-999', PostMeta::embed_id( $id ) );
		$this->assertSame( 'https://catalogue.arkid.app/e/new-999', PostMeta::embed_url( $id ) );
		$this->assertSame( 'https://catalogue.arkid.app/img/new-999.jpg', PostMeta::embed_image( $id ) );
		$this->assertSame( 'below_product', PostMeta::position( $id ) );
		$this->assertSame( LinkState::Linked, $result->state );
		$this->assertSame( 'new-999', $result->embed_id );
		$this->assertSame( 'below_product', $result->position );
		$this->assertNotNull( $result->embed );
		$this->assertTrue( $result->is_linked() );
		$this->assertSame( '', $result->previous_embed_id );
		$this->assertFalse( $this->has_retry( $id ), 'Nothing is left to retry.' );
	}

	public function test_the_answer_remembers_what_the_product_had_before(): void {
		$id = $this->make_product_with_embed( 'old-111', 'above_product' );
		$this->stub_http( '/api/ecom/embed/', $this->embed_payload( 'new-999', 'https://catalogue.arkid.app/e/new-999' ) );

		$result = $this->service()->link( $id, 'new-999' );

		$this->assertSame( 'old-111', $result->previous_embed_id );
		$this->assertSame( 'above_product', $result->previous_position );
	}

	/**
	 * A link without a position says nothing about it: the override is the
	 * merchant's own, and linking from the Products list must not wipe it.
	 */
	public function test_linking_without_a_position_keeps_the_override(): void {
		$id = $this->make_product_with_embed( 'old-111', 'button_only' );
		$this->stub_http( '/api/ecom/embed/', $this->embed_payload( 'new-999', 'https://catalogue.arkid.app/e/new-999' ) );

		$result = $this->service()->link( $id, 'new-999' );

		$this->assertSame( 'button_only', PostMeta::position( $id ) );
		$this->assertSame( 'button_only', $result->position );
	}

	public function test_an_empty_position_is_a_choice_too_it_removes_the_override(): void {
		$id = $this->make_product_with_embed( 'old-111', 'button_only' );
		$this->stub_http( '/api/ecom/embed/', $this->embed_payload( 'new-999', 'https://catalogue.arkid.app/e/new-999' ) );

		$this->service()->link( $id, 'new-999', '' );

		$this->assertSame( '', PostMeta::position( $id ) );
	}

	public function test_an_unknown_position_is_not_stored(): void {
		$id = $this->product();
		$this->stub_http( '/api/ecom/embed/', $this->embed_payload( 'new-999', 'https://catalogue.arkid.app/e/new-999' ) );

		$result = $this->service()->link( $id, 'new-999', 'sideways' );

		$this->assertSame( '', PostMeta::position( $id ) );
		$this->assertSame( '', $result->position );
	}

	/**
	 * @dataProvider not_viewer_ids
	 */
	public function test_something_that_cannot_be_a_viewer_id_is_refused( string $embed_id ): void {
		$id = $this->make_product_with_embed( 'old-111' );

		try {
			$this->service()->link( $id, $embed_id );
			$this->fail( 'A link to ' . $embed_id . ' was written.' );
		} catch ( \InvalidArgumentException $e ) {
			$this->assertSame( 'old-111', PostMeta::embed_id( $id ), 'The product is untouched.' );
			$this->assertSame( array(), $this->http_calls, 'ARkid is not even asked.' );
		}
	}

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function not_viewer_ids(): array {
		return array(
			'empty'     => array( '' ),
			'a slash'   => array( '../../x' ),
			'a space'   => array( 'abc def' ),
			'too long'  => array( str_repeat( 'a', 65 ) ),
			'a script'  => array( '<script>' ),
		);
	}

	public function test_a_viewer_ARkid_says_does_not_exist_is_kept_flagged_and_renders_nothing(): void {
		$id = $this->make_product_with_embed( 'old-111', 'above_product', 'https://catalogue.arkid.app/e/old-111' );
		$this->stub_http_status( '/api/ecom/embed/', 404 );

		$result = $this->service()->link( $id, 'gone-222' );

		$this->assertSame( 'gone-222', PostMeta::embed_id( $id ), 'The choice is kept.' );
		$this->assertSame( PostMeta::STATUS_MISSING, PostMeta::status( $id ) );
		$this->assertSame( '', PostMeta::embed_url( $id ), 'Nothing is left to render under it.' );
		$this->assertSame( '', PostMeta::embed_image( $id ) );
		$this->assertSame( 'above_product', PostMeta::position( $id ) );
		$this->assertSame( LinkState::Missing, $result->state );
		$this->assertNull( $result->embed );
		$this->assertTrue( $this->has_retry( $id ) );
	}

	public function test_a_viewer_ARkid_cannot_be_asked_about_is_kept_without_a_snapshot_and_retried(): void {
		$id = $this->make_product_with_embed( 'old-111', '', 'https://catalogue.arkid.app/e/old-111' );
		// No stub: the request fails, as with ARkid down.

		$result = $this->service()->link( $id, 'new-222' );

		$this->assertSame( 'new-222', PostMeta::embed_id( $id ) );
		$this->assertSame( '', PostMeta::embed_url( $id ), 'The old viewer\'s snapshot must not sit under the new id.' );
		$this->assertSame( '', PostMeta::embed_image( $id ) );
		$this->assertSame( LinkState::NotSynced, $result->state );
		$this->assertTrue( $this->has_retry( $id ) );
	}

	public function test_a_different_viewer_does_not_inherit_what_ARkid_said_about_the_old_one(): void {
		$id = $this->make_product_with_embed( 'gone-111' );
		PostMeta::mark_missing( $id );

		$this->service()->link( $id, 'new-222' );

		$this->assertSame( '', PostMeta::status( $id ) );
	}

	public function test_the_same_viewer_while_ARkid_is_down_keeps_its_snapshot(): void {
		$id = $this->make_product_with_embed( 'same-333', '', 'https://catalogue.arkid.app/e/same-333' );

		$result = $this->service()->link( $id, 'same-333', 'above_product' );

		$this->assertSame( 'https://catalogue.arkid.app/e/same-333', PostMeta::embed_url( $id ) );
		$this->assertSame( LinkState::Linked, $result->state );
	}

	public function test_unlinking_removes_the_viewer_and_keeps_the_position_override(): void {
		$id = $this->make_product_with_embed( 'abc-123', 'above_product' );

		$result = $this->service()->unlink( $id );

		$this->assertSame( '', PostMeta::embed_id( $id ) );
		$this->assertSame( '', PostMeta::embed_url( $id ) );
		$this->assertSame( '', PostMeta::embed_image( $id ) );
		$this->assertSame( 'above_product', PostMeta::position( $id ), 'The override is the merchant\'s own setting, not part of the link.' );
		$this->assertSame( LinkState::None, $result->state );
		$this->assertFalse( $result->is_linked() );
		$this->assertSame( 'abc-123', $result->previous_embed_id );
		$this->assertSame( 'above_product', $result->previous_position );
		$this->assertSame( array(), $this->http_calls, 'Unlinking asks nobody.' );
	}

	public function test_unlinking_can_store_the_position_of_the_same_save(): void {
		$id = $this->make_product_with_embed( 'abc-123', 'above_product' );

		$this->service()->unlink( $id, 'below_product' );
		$this->assertSame( 'below_product', PostMeta::position( $id ) );

		$this->service()->unlink( $id, '' );
		$this->assertSame( '', PostMeta::position( $id ) );
	}

	public function test_unlinking_clears_a_missing_flag(): void {
		$id = $this->make_product_with_embed( 'gone-111' );
		PostMeta::mark_missing( $id );

		$this->service()->unlink( $id );

		$this->assertSame( '', PostMeta::status( $id ) );
	}

	public function test_unlinking_a_product_without_a_viewer_is_harmless(): void {
		$id = $this->product();

		$result = $this->service()->unlink( $id );

		$this->assertSame( '', $result->previous_embed_id );
		$this->assertSame( LinkState::None, $result->state );
	}

	/**
	 * What an undo does: link what the answer said was there before.
	 */
	public function test_an_unlink_is_undone_by_linking_what_it_says_was_there(): void {
		$id = $this->make_product_with_embed( 'abc-123', 'above_product', 'https://catalogue.arkid.app/e/abc-123' );
		$this->stub_http( '/api/ecom/embed/', $this->embed_payload( 'abc-123', 'https://catalogue.arkid.app/e/abc-123' ) );

		$unlinked = $this->service()->unlink( $id );
		$restored = $this->service()->link( $id, $unlinked->previous_embed_id, $unlinked->previous_position );

		$this->assertSame( 'abc-123', PostMeta::embed_id( $id ) );
		$this->assertSame( 'https://catalogue.arkid.app/e/abc-123', PostMeta::embed_url( $id ) );
		$this->assertSame( 'above_product', PostMeta::position( $id ) );
		$this->assertSame( LinkState::Linked, $restored->state );
	}
}
