<?php
/**
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Tests\Integration\Migrations;

use Arkid\CatalogueLink\Api\ClientFactory;
use Arkid\CatalogueLink\Cron\RefreshEmbeds;
use Arkid\CatalogueLink\Migrations\Migrator;
use Arkid\CatalogueLink\PostMeta;
use Arkid\CatalogueLink\Settings\Options;
use Arkid\CatalogueLink\Tests\Integration\TestCase;

final class MigratorTest extends TestCase {

	public function set_up(): void {
		parent::set_up();
		as_unschedule_all_actions( RefreshEmbeds::HOOK_SWEEP );
		as_unschedule_all_actions( RefreshEmbeds::HOOK_PRODUCT );
	}

	public function tear_down(): void {
		delete_option( Migrator::OPTION_KEY );
		delete_option( 'arkid_catalogue_link_migrating' );
		delete_option( 'arkid_catalogue_link_known_embed_ids' );
		delete_option( Options::OPTION_KEY );
		as_unschedule_all_actions( RefreshEmbeds::HOOK_SWEEP );
		as_unschedule_all_actions( RefreshEmbeds::HOOK_PRODUCT );
		parent::tear_down();
	}

	/**
	 * How many sweeps from the first product are waiting.
	 */
	private function waiting_full_sweeps(): int {
		return count(
			as_get_scheduled_actions(
				array(
					'hook'     => RefreshEmbeds::HOOK_SWEEP,
					'args'     => array( 'after_id' => 0 ),
					'group'    => RefreshEmbeds::GROUP,
					'status'   => \ActionScheduler_Store::STATUS_PENDING,
					'per_page' => -1,
				),
				'ids'
			)
		);
	}

	/**
	 * The regression guard for the original bug: register() added a
	 * plugins_loaded callback at priority 9 while plugins_loaded:10 was already
	 * running, so it landed behind the pointer and never fired. Registering on a
	 * hook that has already run is invisible — nothing errors, the migration
	 * simply never happens.
	 */
	public function test_registers_on_a_hook_that_has_not_run_yet(): void {
		$migrator = new Migrator();
		$migrator->register();

		$this->assertNotFalse(
			has_action( 'init', array( $migrator, 'maybe_migrate' ) ),
			'Migrator must register on init; plugins_loaded has already fired by the time register() is called.'
		);
	}

	public function test_writes_the_version_marker(): void {
		delete_option( Migrator::OPTION_KEY );

		( new Migrator() )->maybe_migrate();

		$this->assertSame( ARKID_CATALOGUE_LINK_VERSION, get_option( Migrator::OPTION_KEY ) );
	}

	public function test_is_idempotent(): void {
		$migrator = new Migrator();
		$migrator->maybe_migrate();
		$migrator->maybe_migrate();

		$this->assertSame( ARKID_CATALOGUE_LINK_VERSION, get_option( Migrator::OPTION_KEY ) );
		$this->assertFalse(
			get_option( 'arkid_catalogue_link_migrating', false ),
			'The migration lock must always be released.'
		);
	}

	public function test_upgrading_from_0_2_0_removes_the_legacy_transient_cache(): void {
		update_option( Migrator::OPTION_KEY, '0.2.0' );
		update_option( 'arkid_catalogue_link_known_embed_ids', array( 'abc-123' ) );
		set_transient( 'arkid_embed_abc-123', array( 'embed_id' => 'abc-123' ), HOUR_IN_SECONDS );
		set_transient( 'arkid_embed_lock_abc-123', '1', 60 );

		( new Migrator() )->maybe_migrate();

		$this->assertFalse( get_transient( 'arkid_embed_abc-123' ) );
		$this->assertFalse( get_transient( 'arkid_embed_lock_abc-123' ) );
		$this->assertFalse( get_option( 'arkid_catalogue_link_known_embed_ids', false ) );
		$this->assertSame( ARKID_CATALOGUE_LINK_VERSION, get_option( Migrator::OPTION_KEY ) );
	}

	public function test_orphaned_transients_outside_the_index_are_swept(): void {
		update_option( Migrator::OPTION_KEY, '0.2.0' );
		// No index entry — this is the row the old flush() would have orphaned.
		set_transient( 'arkid_embed_orphan', array( 'embed_id' => 'orphan' ), HOUR_IN_SECONDS );

		( new Migrator() )->maybe_migrate();
		wp_cache_flush();

		$this->assertFalse( get_transient( 'arkid_embed_orphan' ) );
	}

	public function test_no_rewrite_when_the_version_already_matches(): void {
		update_option( Migrator::OPTION_KEY, ARKID_CATALOGUE_LINK_VERSION );

		$writes = 0;
		add_action(
			'update_option_' . Migrator::OPTION_KEY,
			static function () use ( &$writes ): void {
				++$writes;
			}
		);

		( new Migrator() )->maybe_migrate();

		$this->assertSame( 0, $writes );
	}

	/**
	 * 1.1.0 stores what ARkid said about a link. A site that stored 1.0.0 has
	 * products whose viewer ARkid does not have and nothing saying so, which the
	 * Products list would count as in order until the next daily sweep.
	 */
	public function test_a_site_that_is_older_than_1_1_0_queues_a_sweep_from_the_first_product(): void {
		update_option( Migrator::OPTION_KEY, '1.0.0' );

		( new Migrator( '1.1.0' ) )->maybe_migrate();

		$this->assertSame( 1, $this->waiting_full_sweeps() );
		$this->assertSame( '1.1.0', get_option( Migrator::OPTION_KEY ) );
	}

	public function test_a_site_that_is_at_1_1_0_is_not_swept_again(): void {
		update_option( Migrator::OPTION_KEY, '1.1.0' );

		( new Migrator( '1.2.0' ) )->maybe_migrate();

		$this->assertSame( 0, $this->waiting_full_sweeps() );
		$this->assertSame( '1.2.0', get_option( Migrator::OPTION_KEY ) );
	}

	public function test_a_site_that_skipped_releases_gets_every_step_but_one_sweep(): void {
		update_option( Migrator::OPTION_KEY, '0.2.0' );

		( new Migrator( '1.1.0' ) )->maybe_migrate();

		$this->assertSame( 1, $this->waiting_full_sweeps(), 'the 1.0.0 step and the 1.1.0 step ask for the same sweep' );
	}

	public function test_a_site_that_is_current_is_not_swept(): void {
		update_option( Migrator::OPTION_KEY, ARKID_CATALOGUE_LINK_VERSION );

		( new Migrator() )->maybe_migrate();

		$this->assertSame( 0, $this->waiting_full_sweeps() );
	}

	/**
	 * What the step is for, end to end: a viewer ARkid does not have is found out
	 * by the sweep it queues, and the product says so.
	 */
	public function test_the_queued_sweep_finds_the_viewer_arkid_does_not_have(): void {
		update_option( Options::OPTION_KEY, array( 'api_key' => 'test-key' ) );
		$product_id = $this->make_product_with_embed( 'gone-1' );
		$this->assertSame( '', PostMeta::status( $product_id ), 'nothing is stored about it yet' );
		$this->stub_http_status( '/api/ecom/embed/gone-1', 404 );
		update_option( Migrator::OPTION_KEY, '1.0.0' );

		( new Migrator( '1.1.0' ) )->maybe_migrate();
		$job = new RefreshEmbeds( new ClientFactory( new Options() ) );
		$job->sweep( 0 );

		$this->assertTrue(
			as_has_scheduled_action( RefreshEmbeds::HOOK_PRODUCT, array( 'product_id' => $product_id ), RefreshEmbeds::GROUP ),
			'the sweep queues a task for the product'
		);
		$job->refresh_product( $product_id );

		$this->assertSame( PostMeta::STATUS_MISSING, PostMeta::status( $product_id ) );
	}

	/**
	 * One sweep serves a changed key and a migration that ask in the same minute.
	 */
	public function test_asking_for_a_full_sweep_twice_queues_one(): void {
		RefreshEmbeds::schedule_full_resync();
		RefreshEmbeds::schedule_full_resync();

		$this->assertSame( 1, $this->waiting_full_sweeps() );
	}
}
