<?php
/**
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Tests\Integration;

use Arkid\CatalogueLink\Api\EmbedDto;
use Arkid\CatalogueLink\PostMeta;
use Arkid\CatalogueLink\Support\Url;

final class PostMetaTest extends TestCase {

	private function embed( string $embed_id = 'new-999' ): EmbedDto {
		return EmbedDto::from_array( $this->embed_payload( $embed_id, 'https://catalogue.arkid.app/e/' . $embed_id ) );
	}

	public function test_clearing_the_link_keeps_the_position_that_is_passed_along(): void {
		$product_id = $this->make_product_with_embed( 'abc-123', 'above_product' );

		PostMeta::write( $product_id, null, 'above_product' );

		$this->assertSame( '', PostMeta::embed_id( $product_id ) );
		$this->assertSame( '', PostMeta::embed_url( $product_id ) );
		$this->assertSame( '', PostMeta::embed_image( $product_id ) );
		$this->assertSame( 'above_product', PostMeta::position( $product_id ) );
	}

	public function test_an_empty_position_removes_the_override(): void {
		$product_id = $this->make_product_with_embed( 'abc-123', 'above_product' );

		PostMeta::write( $product_id, null, '' );

		$this->assertSame( '', PostMeta::embed_id( $product_id ) );
		$this->assertSame( '', PostMeta::position( $product_id ) );
		$this->assertSame( array(), get_post_meta( $product_id, PostMeta::KEY_POSITION ), 'The key is deleted, not stored empty.' );
	}

	public function test_writing_a_link_stores_the_snapshot_and_the_position(): void {
		$product_id = (int) self::factory()->post->create( array( 'post_type' => 'product' ) );

		PostMeta::write( $product_id, $this->embed(), 'button_only' );

		$this->assertSame( 'new-999', PostMeta::embed_id( $product_id ) );
		$this->assertSame( 'https://catalogue.arkid.app/e/new-999', PostMeta::embed_url( $product_id ) );
		$this->assertSame( 'button_only', PostMeta::position( $product_id ) );
	}

	public function test_an_unknown_position_is_never_stored(): void {
		$product_id = (int) self::factory()->post->create( array( 'post_type' => 'product' ) );

		PostMeta::write_position( $product_id, 'sideways' );

		$this->assertSame( array(), get_post_meta( $product_id, PostMeta::KEY_POSITION ) );
	}

	public function test_marking_a_link_missing_drops_the_snapshot_but_keeps_the_choice(): void {
		$product_id = $this->make_product_with_embed( 'gone-404', 'above_product' );

		PostMeta::mark_missing( $product_id );

		$this->assertSame( PostMeta::STATUS_MISSING, PostMeta::status( $product_id ) );
		$this->assertSame( 'gone-404', PostMeta::embed_id( $product_id ) );
		$this->assertSame( 'above_product', PostMeta::position( $product_id ) );
		$this->assertSame( '', PostMeta::embed_url( $product_id ) );
		$this->assertSame( '', PostMeta::embed_image( $product_id ) );
	}

	public function test_linking_a_viewer_clears_the_missing_status(): void {
		$product_id = $this->make_product_with_embed( 'gone-404' );
		PostMeta::mark_missing( $product_id );

		PostMeta::write( $product_id, $this->embed(), '' );

		$this->assertSame( '', PostMeta::status( $product_id ) );
		$this->assertSame( array(), get_post_meta( $product_id, PostMeta::KEY_STATUS ) );
	}

	public function test_unlinking_clears_the_missing_status(): void {
		$product_id = $this->make_product_with_embed( 'gone-404' );
		PostMeta::mark_missing( $product_id );

		PostMeta::write( $product_id, null, '' );

		$this->assertSame( array(), get_post_meta( $product_id, PostMeta::KEY_STATUS ) );
	}

	public function test_only_the_known_status_is_ever_stored_or_read(): void {
		$product_id = $this->make_product_with_embed( 'abc-123' );

		update_post_meta( $product_id, PostMeta::KEY_STATUS, 'something-else' );

		$this->assertSame( '', PostMeta::status( $product_id ), 'An unknown value is no status.' );
		$this->assertSame( '', PostMeta::sanitize_status( 'something-else' ) );
		$this->assertSame( '', PostMeta::sanitize_status( array( 'missing' ) ) );
		$this->assertSame( PostMeta::STATUS_MISSING, PostMeta::sanitize_status( 'missing' ) );
	}

	public function test_the_status_key_is_registered_and_not_exposed_over_rest(): void {
		// The test case unregisters every meta key after each test.
		( new PostMeta() )->register_meta_keys();
		$registered = get_registered_meta_keys( 'post', 'product' );

		$this->assertArrayHasKey( PostMeta::KEY_STATUS, $registered );
		$this->assertFalse( $registered[ PostMeta::KEY_STATUS ]['show_in_rest'] );
	}

	/**
	 * The storefront loads the thumbnail, so it is an https address on one of
	 * ARkid's hosts or nothing.
	 *
	 * @dataProvider provide_thumbnails_that_are_not_https_on_an_arkid_host
	 */
	public function test_a_thumbnail_that_is_not_https_on_an_arkid_host_is_neither_stored_nor_read( string $image ): void {
		$product_id = (int) self::factory()->post->create( array( 'post_type' => 'product' ) );

		$payload          = $this->embed_payload( 'new-999', 'https://catalogue.arkid.app/e/new-999' );
		$payload['image'] = $image;
		PostMeta::write( $product_id, EmbedDto::from_array( $payload ), '' );
		$this->assertSame( '', get_post_meta( $product_id, PostMeta::KEY_EMBED_IMAGE, true ), 'Not stored.' );

		update_post_meta( $product_id, PostMeta::KEY_EMBED_IMAGE, $image );
		$this->assertSame( '', PostMeta::embed_image( $product_id ), 'Not read, whatever was stored by hand.' );
	}

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function provide_thumbnails_that_are_not_https_on_an_arkid_host(): array {
		return array(
			'plain http'           => array( 'http://tracker.example/pixel.gif' ),
			'plain http on ARkid'  => array( 'http://cloud.arkid.app/covers/a.jpg' ),
			'a script scheme'      => array( 'javascript:alert(1)' ),
			'a data address'       => array( 'data:image/gif;base64,R0lGODlhAQABAAAAACw=' ),
			'no host'              => array( 'https:///covers/a.jpg' ),
			'a relative path'      => array( '/wp-content/uploads/a.jpg' ),
			'another host'         => array( 'https://tracker.example/pixel.gif' ),
			'a subdomain of ARkid' => array( 'https://evil.arkid.app/covers/a.jpg' ),
			'a host ARkid is in'   => array( 'https://arkid.app.evil.com/covers/a.jpg' ),
			'a user name'          => array( 'https://cloud.arkid.app@evil.com/covers/a.jpg' ),
		);
	}

	/**
	 * Every host of the list, in any case.
	 */
	public function test_a_thumbnail_on_each_listed_host_is_stored_and_read(): void {
		$product_id = (int) self::factory()->post->create( array( 'post_type' => 'product' ) );

		foreach ( Url::THUMBNAIL_HOSTS as $host ) {
			$image            = 'https://' . strtoupper( $host ) . '/covers/a.jpg';
			$payload          = $this->embed_payload( 'new-999', 'https://catalogue.arkid.app/e/new-999' );
			$payload['image'] = $image;

			PostMeta::write( $product_id, EmbedDto::from_array( $payload ), '' );

			$this->assertSame( $image, get_post_meta( $product_id, PostMeta::KEY_EMBED_IMAGE, true ), $host . ' stored' );
			$this->assertSame( $image, PostMeta::embed_image( $product_id ), $host . ' read' );
		}
	}

	/**
	 * A site that stored a picture from another host before the list was this one
	 * does not show it: the value is checked when it is read, not only when it is
	 * written.
	 */
	public function test_a_thumbnail_stored_before_the_host_list_is_not_shown_afterwards(): void {
		$product_id = $this->make_product_with_embed();
		update_post_meta( $product_id, PostMeta::KEY_EMBED_IMAGE, 'https://cdn.example/covers/old.jpg' );

		$this->assertSame( '', PostMeta::embed_image( $product_id ) );
	}

	public function test_an_https_thumbnail_is_stored_and_read(): void {
		$product_id = (int) self::factory()->post->create( array( 'post_type' => 'product' ) );

		PostMeta::write( $product_id, $this->embed(), '' );

		$this->assertSame( 'https://catalogue.arkid.app/img/new-999.jpg', PostMeta::embed_image( $product_id ) );
	}
}
