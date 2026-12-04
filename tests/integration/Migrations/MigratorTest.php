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
use Arkid\CatalogueLink\Settings\ApiKey;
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
		delete_option( ApiKey::SETTING );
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
	 * Data that an older build wrote has no stored link status: a product whose
	 * viewer ARkid does not have would count as in order until the next daily
	 * sweep, so the 1.0.0 step queues the sweep at once.
	 */
	public function test_a_site_older_than_1_0_0_queues_a_sweep_from_the_first_product(): void {
		update_option( Migrator::OPTION_KEY, '0.2.0' );

		( new Migrator() )->maybe_migrate();

		$this->assertSame( 1, $this->waiting_full_sweeps() );
		$this->assertSame( ARKID_CATALOGUE_LINK_VERSION, get_option( Migrator::OPTION_KEY ) );
	}

	/**
	 * What a fresh install and an upgrade have after the step.
	 *
	 * @return array<string, mixed>
	 */
	private function state_after_migration(): array {
		return array(
			'version'      => get_option( Migrator::OPTION_KEY ),
			'sweeps'       => $this->waiting_full_sweeps(),
			'legacy_index' => get_option( 'arkid_catalogue_link_known_embed_ids', false ),
			'lock'         => get_option( 'arkid_catalogue_link_migrating', false ),
		);
	}

	public function test_a_fresh_install_and_an_upgrade_end_in_the_same_state(): void {
		delete_option( Migrator::OPTION_KEY );
		( new Migrator() )->maybe_migrate();
		$fresh = $this->state_after_migration();

		as_unschedule_all_actions( RefreshEmbeds::HOOK_SWEEP );
		update_option( Migrator::OPTION_KEY, '0.2.0' );
		update_option( 'arkid_catalogue_link_known_embed_ids', array( 'abc-123' ) );
		( new Migrator() )->maybe_migrate();

		$this->assertSame( $fresh, $this->state_after_migration() );
		$this->assertSame( 1, $fresh['sweeps'] );
	}

	/**
	 * A later release has no step of its own yet, so a site that stored 1.0.0 is
	 * not swept again, and the version it stores moves on.
	 */
	public function test_a_site_that_stored_1_0_0_is_not_swept_by_a_later_release(): void {
		update_option( Migrator::OPTION_KEY, '1.0.0' );

		( new Migrator( '1.0.1' ) )->maybe_migrate();

		$this->assertSame( 0, $this->waiting_full_sweeps() );
		$this->assertSame( '1.0.1', get_option( Migrator::OPTION_KEY ) );
	}

	/**
	 * A site that ran an earlier 1.0.0 stored 1.0.0, which is the code's version,
	 * so the step does not run for it. A developer runs it by deleting the stored
	 * version.
	 */
	public function test_a_site_that_stored_1_0_0_runs_the_step_once_its_version_is_deleted(): void {
		update_option( Migrator::OPTION_KEY, '1.0.0' );
		( new Migrator( '1.0.0' ) )->maybe_migrate();
		$this->assertSame( 0, $this->waiting_full_sweeps(), 'a site at 1.0.0 does not run the 1.0.0 step again' );

		delete_option( Migrator::OPTION_KEY );
		( new Migrator( '1.0.0' ) )->maybe_migrate();

		$this->assertSame( 1, $this->waiting_full_sweeps() );
		$this->assertSame( '1.0.0', get_option( Migrator::OPTION_KEY ) );
	}

	/**
	 * What the readme says of a key in the old place: an update from a version
	 * before 1.0.0 moves it (the tests below), and a site that stored 1.0.0 keeps it
	 * working where it is, until a key is saved on the Connectors screen.
	 */
	public function test_a_site_that_stored_1_0_0_keeps_a_key_of_the_old_settings_working_where_it_is(): void {
		update_option( Options::OPTION_KEY, array( 'api_key' => 'from-the-old-settings' ) );
		update_option( Migrator::OPTION_KEY, '1.0.0' );

		( new Migrator() )->maybe_migrate();

		$key = new ApiKey();
		$this->assertSame( ApiKey::SOURCE_LEGACY, $key->source() );
		$this->assertSame( 'from-the-old-settings', $key->value() );
		$this->assertSame( '', get_option( ApiKey::SETTING ), 'nothing was moved' );
		$this->assertSame( array( 'api_key' => 'from-the-old-settings' ), get_option( Options::OPTION_KEY ) );
	}

	/**
	 * A request that dies before it writes the version runs the step again.
	 */
	public function test_the_step_run_twice_queues_one_sweep(): void {
		update_option( Migrator::OPTION_KEY, '0.2.0' );
		( new Migrator() )->maybe_migrate();
		delete_option( Migrator::OPTION_KEY );
		( new Migrator() )->maybe_migrate();

		$this->assertSame( 1, $this->waiting_full_sweeps() );
		$this->assertSame( ARKID_CATALOGUE_LINK_VERSION, get_option( Migrator::OPTION_KEY ) );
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
		$this->set_api_key( 'test-key' );
		$product_id = $this->make_product_with_embed( 'gone-1' );
		$this->assertSame( '', PostMeta::status( $product_id ), 'nothing is stored about it yet' );
		$this->stub_http_status( '/api/ecom/embed/gone-1', 404 );
		update_option( Migrator::OPTION_KEY, '0.2.0' );

		( new Migrator() )->maybe_migrate();
		$job = new RefreshEmbeds( new ClientFactory( new ApiKey() ) );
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

	/**
	 * Builds before the Connectors screen kept the key among the integration
	 * settings. The step moves it, so that the one place that is read is the one
	 * place that has it.
	 */
	public function test_the_migration_moves_the_old_key_to_the_connectors_setting(): void {
		update_option(
			Options::OPTION_KEY,
			array(
				'api_key'          => 'from-the-old-settings',
				'default_position' => 'below_product',
			)
		);
		update_option( Migrator::OPTION_KEY, '0.2.0' );

		( new Migrator() )->maybe_migrate();

		$this->assertSame( 'from-the-old-settings', get_option( ApiKey::SETTING ) );
		$this->assertSame( array( 'default_position' => 'below_product' ), get_option( Options::OPTION_KEY ), 'the other settings stay, the old key does not' );
		$this->assertSame( ApiKey::SOURCE_CONNECTOR, ( new ApiKey() )->source() );
	}

	public function test_the_migration_keeps_a_key_that_was_already_chosen_in_connectors(): void {
		$this->set_api_key( 'chosen-in-connectors' );
		update_option( Options::OPTION_KEY, array( 'api_key' => 'from-the-old-settings' ) );
		update_option( Migrator::OPTION_KEY, '0.2.0' );

		( new Migrator() )->maybe_migrate();

		$this->assertSame( 'chosen-in-connectors', get_option( ApiKey::SETTING ) );
		$this->assertSame( array(), get_option( Options::OPTION_KEY ) );
	}

	public function test_the_migration_of_a_site_without_a_key_leaves_the_setting_unset(): void {
		update_option( Options::OPTION_KEY, array( 'default_position' => 'below_product' ) );
		update_option( Migrator::OPTION_KEY, '0.2.0' );

		( new Migrator() )->maybe_migrate();

		$this->assertSame( '', get_option( ApiKey::SETTING ) );
		$this->assertSame( ApiKey::SOURCE_NONE, ( new ApiKey() )->source() );
		$this->assertSame( array( 'default_position' => 'below_product' ), get_option( Options::OPTION_KEY ) );
	}

	public function test_running_the_step_again_changes_nothing(): void {
		update_option( Options::OPTION_KEY, array( 'api_key' => 'from-the-old-settings' ) );
		update_option( Migrator::OPTION_KEY, '0.2.0' );
		( new Migrator() )->maybe_migrate();

		update_option( Migrator::OPTION_KEY, '0.2.0' );
		( new Migrator() )->maybe_migrate();

		$this->assertSame( 'from-the-old-settings', get_option( ApiKey::SETTING ) );
		$this->assertSame( array(), get_option( Options::OPTION_KEY ) );
	}
}
