<?php
/**
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Tests\Integration\Cron;

use Arkid\CatalogueLink\Api\ClientFactory;
use Arkid\CatalogueLink\Cron\FillEmbedderUrl;
use Arkid\CatalogueLink\Cron\RefreshEmbeds;
use Arkid\CatalogueLink\Links\LinkState;
use Arkid\CatalogueLink\PostMeta;
use Arkid\CatalogueLink\Settings\ApiKey;
use Arkid\CatalogueLink\Settings\Options;
use Arkid\CatalogueLink\Tests\Integration\TestCase;

final class RefreshEmbedsTest extends TestCase {

	private function job(): RefreshEmbeds {
		return new RefreshEmbeds( new ClientFactory( new ApiKey() ) );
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

	public function test_a_worker_refreshes_one_product_with_one_request(): void {
		$product_id = $this->make_product_with_embed( 'abc-123', '', 'https://catalogue.arkid.app/e/stale' );
		$this->stub_http(
			'/api/ecom/embed/',
			$this->embed_payload( 'abc-123', 'https://catalogue.arkid.app/e/fresh' )
		);

		$this->job()->refresh_product( $product_id );

		$this->assertSame( 'https://catalogue.arkid.app/e/fresh', PostMeta::embed_url( $product_id ) );
		$this->assertCount( 1, $this->http_calls, 'A worker must make exactly one request.' );
	}

	public function test_the_dispatcher_makes_no_http_calls_of_its_own(): void {
		$this->make_product_with_embed( 'abc-123' );
		$this->make_product_with_embed( 'def-456' );

		$this->job()->sweep();

		$this->assertSame(
			array(),
			$this->http_calls,
			'The dispatcher only enqueues; a blocking call per product in one action is what made this time out.'
		);
	}

	public function test_the_dispatcher_enqueues_one_action_per_product(): void {
		$first  = $this->make_product_with_embed( 'abc-123' );
		$second = $this->make_product_with_embed( 'def-456' );

		$this->job()->sweep();

		foreach ( array( $first, $second ) as $product_id ) {
			$this->assertTrue(
				(bool) as_has_scheduled_action(
					RefreshEmbeds::HOOK_PRODUCT,
					array( 'product_id' => $product_id ),
					RefreshEmbeds::GROUP
				),
				"Product {$product_id} should have its own refresh action."
			);
		}
	}

	public function test_products_without_a_viewer_are_not_swept(): void {
		self::factory()->post->create( array( 'post_type' => 'product' ) );
		// An empty meta value is the registered default, so an EXISTS-style query
		// would sweep this product and burn a request on it.
		$empty = (int) self::factory()->post->create( array( 'post_type' => 'product' ) );
		update_post_meta( $empty, PostMeta::KEY_EMBED_ID, '' );

		$with_viewer = $this->make_product_with_embed( 'abc-123' );

		$this->job()->sweep();

		$this->assertTrue(
			(bool) as_has_scheduled_action( RefreshEmbeds::HOOK_PRODUCT, array( 'product_id' => $with_viewer ), RefreshEmbeds::GROUP )
		);
		$this->assertFalse(
			(bool) as_has_scheduled_action( RefreshEmbeds::HOOK_PRODUCT, array( 'product_id' => $empty ), RefreshEmbeds::GROUP )
		);
	}

	public function test_trashed_products_are_not_swept(): void {
		$trashed = $this->make_product_with_embed( 'abc-123' );
		wp_trash_post( $trashed );

		$this->job()->sweep();

		$this->assertFalse(
			(bool) as_has_scheduled_action( RefreshEmbeds::HOOK_PRODUCT, array( 'product_id' => $trashed ), RefreshEmbeds::GROUP )
		);
	}

	public function test_a_removed_embed_stops_rendering_but_keeps_the_selection(): void {
		$product_id = $this->make_product_with_embed( 'gone-404' );
		$this->stub_http_status( '/api/ecom/embed/', 404 );

		$this->job()->refresh_product( $product_id );

		$this->assertSame( '', PostMeta::embed_url( $product_id ), 'A deleted embed must stop rendering.' );
		$this->assertSame(
			'gone-404',
			PostMeta::embed_id( $product_id ),
			'The selection is kept so it heals if ARkid restores the embed.'
		);
	}

	/**
	 * The status is what lets the editor and the list screens tell "deleted"
	 * from "never synced" without asking ARkid.
	 */
	public function test_a_removed_embed_is_remembered_as_missing(): void {
		$product_id = $this->make_product_with_embed( 'gone-404' );
		$this->stub_http_status( '/api/ecom/embed/', 404 );

		$this->job()->refresh_product( $product_id );

		$this->assertSame( PostMeta::STATUS_MISSING, PostMeta::status( $product_id ) );
		$this->assertSame( LinkState::Missing, LinkState::of_product( $product_id ) );
	}

	public function test_a_removed_embed_keeps_the_position_override(): void {
		$product_id = $this->make_product_with_embed( 'gone-404', 'button_only' );
		$this->stub_http_status( '/api/ecom/embed/', 404 );

		$this->job()->refresh_product( $product_id );

		$this->assertSame( 'button_only', PostMeta::position( $product_id ) );
	}

	/**
	 * Heals by itself, as the comment on the 404 branch promises: ARkid restores
	 * the viewer, the next sweep finds it, and the product shows it again.
	 */
	public function test_a_restored_embed_stops_being_missing(): void {
		$product_id = $this->make_product_with_embed( 'back-777' );
		$this->stub_http_status( '/api/ecom/embed/', 404 );
		$this->job()->refresh_product( $product_id );
		$this->assertSame( PostMeta::STATUS_MISSING, PostMeta::status( $product_id ), 'Precondition.' );

		$this->stub_http( '/api/ecom/embed/', $this->embed_payload( 'back-777', 'https://catalogue.arkid.app/e/back-777' ) );
		$this->job()->refresh_product( $product_id );

		$this->assertSame( '', PostMeta::status( $product_id ) );
		$this->assertSame( array(), get_post_meta( $product_id, PostMeta::KEY_STATUS ) );
		$this->assertSame( 'https://catalogue.arkid.app/e/back-777', PostMeta::embed_url( $product_id ) );
		$this->assertSame( LinkState::Linked, LinkState::of_product( $product_id ) );
	}

	/**
	 * Only a live 404 may say missing. A bad key answers 403 and an outage 5xx;
	 * neither is evidence against the viewer.
	 *
	 * @dataProvider answers_that_are_not_a_404
	 */
	public function test_only_a_404_marks_a_viewer_missing( int $status ): void {
		$product_id = $this->make_product_with_embed( 'abc-123', '', 'https://catalogue.arkid.app/e/keep-me' );
		$this->stub_http_status( '/api/ecom/embed/', $status );

		$this->job()->refresh_product( $product_id );

		$this->assertSame( '', PostMeta::status( $product_id ) );
		$this->assertSame( 'https://catalogue.arkid.app/e/keep-me', PostMeta::embed_url( $product_id ) );
	}

	/**
	 * @return array<string, array{int}>
	 */
	public static function answers_that_are_not_a_404(): array {
		return array(
			'unauthorised'     => array( 401 ),
			'forbidden'        => array( 403 ),
			'payment required' => array( 402 ),
			'unprocessable'    => array( 422 ),
			'too many'         => array( 429 ),
			'server error'     => array( 500 ),
			'unavailable'      => array( 503 ),
		);
	}

	public function test_an_outage_does_not_clear_a_missing_status_either(): void {
		$product_id = $this->make_product_with_embed( 'gone-404' );
		$this->stub_http_status( '/api/ecom/embed/', 404 );
		$this->job()->refresh_product( $product_id );

		$this->stub_http_status( '/api/ecom/embed/', 503 );
		$this->job()->refresh_product( $product_id );

		$this->assertSame( PostMeta::STATUS_MISSING, PostMeta::status( $product_id ), 'Not knowing is not the same as found.' );
	}

	/**
	 * Another request saves a different viewer while this one waits for ARkid,
	 * straight into the database as a second PHP process would, so this
	 * process's own meta cache still holds the old id.
	 */
	private function select_another_viewer_while_arkid_is_asked( int $product_id, string $embed_id ): void {
		add_filter(
			'pre_http_request',
			static function ( $preempt ) use ( $product_id, $embed_id ) {
				global $wpdb;
				$wpdb->update(
					$wpdb->postmeta,
					array( 'meta_value' => $embed_id ),
					array(
						'post_id'  => $product_id,
						'meta_key' => PostMeta::KEY_EMBED_ID,
					)
				);
				$wpdb->update(
					$wpdb->postmeta,
					array( 'meta_value' => 'https://catalogue.arkid.app/e/' . $embed_id ),
					array(
						'post_id'  => $product_id,
						'meta_key' => PostMeta::KEY_EMBED_URL,
					)
				);
				return $preempt;
			},
			5
		);
	}

	/**
	 * The question to ARkid takes up to a few seconds. A 404 about the viewer
	 * that WAS selected must not blank the one that is, nor flag it missing.
	 */
	public function test_a_404_about_a_viewer_no_longer_selected_is_not_written_under_the_new_one(): void {
		$product_id = $this->make_product_with_embed( 'old-111', '', 'https://catalogue.arkid.app/e/old-111' );
		$this->stub_http_status( '/api/ecom/embed/', 404 );
		$this->select_another_viewer_while_arkid_is_asked( $product_id, 'new-222' );

		$this->job()->refresh_product( $product_id );

		wp_cache_delete( $product_id, 'post_meta' );
		$this->assertSame( 'new-222', PostMeta::embed_id( $product_id ) );
		$this->assertSame( 'https://catalogue.arkid.app/e/new-222', PostMeta::embed_url( $product_id ), 'The new viewer keeps rendering.' );
		$this->assertSame( '', PostMeta::status( $product_id ), 'The verdict on the old viewer says nothing about the new one.' );
	}

	/**
	 * Same for a found viewer: writing it would put the old id back over the
	 * merchant's new choice.
	 */
	public function test_an_answer_about_a_viewer_no_longer_selected_does_not_put_its_id_back(): void {
		$product_id = $this->make_product_with_embed( 'old-111', '', 'https://catalogue.arkid.app/e/old-111' );
		$this->stub_http( '/api/ecom/embed/', $this->embed_payload( 'old-111', 'https://catalogue.arkid.app/e/old-111-fresh' ) );
		$this->select_another_viewer_while_arkid_is_asked( $product_id, 'new-222' );

		$this->job()->refresh_product( $product_id );

		wp_cache_delete( $product_id, 'post_meta' );
		$this->assertSame( 'new-222', PostMeta::embed_id( $product_id ) );
		$this->assertSame( 'https://catalogue.arkid.app/e/new-222', PostMeta::embed_url( $product_id ) );
	}

	public function test_a_rejected_api_key_does_not_wipe_snapshots(): void {
		$product_id = $this->make_product_with_embed( 'abc-123', '', 'https://catalogue.arkid.app/e/keep-me' );
		$this->stub_http_status( '/api/ecom/embed/', 401 );

		$this->job()->refresh_product( $product_id );

		$this->assertSame(
			'https://catalogue.arkid.app/e/keep-me',
			PostMeta::embed_url( $product_id ),
			'One bad credential must not empty every product in the store.'
		);
	}

	public function test_a_transient_failure_leaves_the_snapshot_alone(): void {
		$product_id = $this->make_product_with_embed( 'abc-123', '', 'https://catalogue.arkid.app/e/keep-me' );
		$this->stub_http_status( '/api/ecom/embed/', 503 );

		$this->job()->refresh_product( $product_id );

		$this->assertSame( 'https://catalogue.arkid.app/e/keep-me', PostMeta::embed_url( $product_id ) );
	}

	public function test_without_an_api_key_nothing_is_swept_or_requested(): void {
		delete_option( ApiKey::SETTING );
		$product_id = $this->make_product_with_embed( 'abc-123' );

		$this->job()->sweep();
		$this->job()->refresh_product( $product_id );

		$this->assertSame( array(), $this->http_calls );
	}

	public function test_scheduling_the_recurring_sweep_is_idempotent(): void {
		$job = $this->job();
		$job->maybe_schedule();
		$job->maybe_schedule();

		$this->assertTrue( (bool) as_has_scheduled_action( RefreshEmbeds::HOOK_SWEEP, array(), RefreshEmbeds::GROUP ) );
	}

	/**
	 * Action Scheduler's `as_unschedule_all_actions()` with a hook, a group and
	 * empty args cancels only actions whose args are exactly `array()`. The
	 * per-product workers carry `array( 'product_id' => N )`, so cancelling the
	 * way the deactivation hook used to left every one of them pending.
	 */
	public function test_deactivation_cancels_pending_per_product_tasks(): void {
		$args = array( 'product_id' => 123 );
		as_enqueue_async_action( RefreshEmbeds::HOOK_PRODUCT, $args, RefreshEmbeds::GROUP );
		$this->assertNotFalse(
			as_next_scheduled_action( RefreshEmbeds::HOOK_PRODUCT, $args, RefreshEmbeds::GROUP ),
			'Precondition: the worker is queued.'
		);

		do_action( 'deactivate_' . plugin_basename( ARKID_CATALOGUE_LINK_FILE ) );

		$this->assertFalse(
			as_next_scheduled_action( RefreshEmbeds::HOOK_PRODUCT, $args, RefreshEmbeds::GROUP )
		);
	}

	/**
	 * Uninstalling cancels the pending address fills, so deactivating must too:
	 * a site that opted in and switches the plugin off would keep a dead action.
	 */
	public function test_deactivation_cancels_pending_address_fills(): void {
		$args = array( 'product_id' => 123 );
		as_enqueue_async_action( FillEmbedderUrl::HOOK, $args, RefreshEmbeds::GROUP );
		$this->assertNotFalse(
			as_next_scheduled_action( FillEmbedderUrl::HOOK, $args, RefreshEmbeds::GROUP ),
			'Precondition: the fill is queued.'
		);

		do_action( 'deactivate_' . plugin_basename( ARKID_CATALOGUE_LINK_FILE ) );

		$this->assertFalse(
			as_next_scheduled_action( FillEmbedderUrl::HOOK, $args, RefreshEmbeds::GROUP )
		);
	}
}
