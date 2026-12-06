<?php
/**
 * The CI workflow, held to what the rest of the repository relies on it for.
 *
 * A step that is a script cannot be tried on a developer's machine, so a mistake
 * in it shows when CI runs it first. The tests of the version step take the
 * script out of ci.yml, so the file that is tested is the file that runs, and run
 * it on a small tree of its own. They need bash and node, as the runners have.
 * Where either is missing they skip themselves, so the suite runs on any machine,
 * and fail on CI, where a skip would let the step go unchecked with the run green.
 * The others read the file, and so do the tests of which events start which job,
 * which read the three workflows that run on pull requests or on the default branch,
 * and those of the test matrix: which PHP, WordPress and WooCommerce it runs on,
 * what GitHub calls each leg, that CONTRIBUTING.md lists the legs by those names,
 * which leg runs the multisite tests, and that the oldest and the newest legs are
 * the versions the plugin declares, the minimum PHP among them. The QIT job is
 * read for the steps that it runs with its secret set and with it not set.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Tests;

use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\SkippedTest;
use PHPUnit\Framework\TestCase;

final class CiWorkflowTest extends TestCase {

	/**
	 * The events a workflow can start on, as the tests name them. A push is two
	 * events, because the trigger of a workflow may name the branches it starts on.
	 */
	private const EVENTS = array( 'pull_request', 'push to main', 'push to a feature branch', 'workflow_dispatch', 'schedule' );

	/**
	 * The directory of the tree the step runs in.
	 *
	 * @var string
	 */
	private string $dir = '';

	/**
	 * What the environment said about CI before the test.
	 *
	 * @var string|false
	 */
	private string|false $ci = false;

	protected function setUp(): void {
		parent::setUp();

		$this->ci = getenv( 'CI' );
	}

	protected function tearDown(): void {
		$this->set_ci( $this->ci );

		if ( '' !== $this->dir ) {
			$this->remove( $this->dir );
		}

		parent::tearDown();
	}

	public function test_the_version_step_passes_when_every_version_agrees(): void {
		$this->tree( '2.0.0', array( 'a' => '2.0.0', 'b' => '2.0.0' ) );

		$result = $this->run_step( 'Version consistency' );

		$this->assertSame( 0, $result['status'], $result['output'] );
		$this->assertStringContainsString( 'src/blocks/a/block.json=2.0.0', $result['output'] );
		$this->assertStringContainsString( 'src/blocks/b/block.json=2.0.0', $result['output'] );
	}

	public function test_the_version_step_names_the_block_that_is_at_another_version(): void {
		$this->tree( '2.0.0', array( 'a' => '2.0.0', 'b' => '1.9.0' ) );

		$result = $this->run_step( 'Version consistency' );

		$this->assertSame( 1, $result['status'], $result['output'] );
		$this->assertStringContainsString( '::error::version mismatch: src/blocks/b/block.json is 1.9.0, not 2.0.0', $result['output'] );
	}

	public function test_the_version_step_names_the_file_that_is_at_another_version(): void {
		$this->tree( '2.0.0', array( 'a' => '2.0.0' ), '1.0.0' );

		$result = $this->run_step( 'Version consistency' );

		$this->assertSame( 1, $result['status'], $result['output'] );
		$this->assertStringContainsString( '::error::version mismatch: 1.0.0 != 2.0.0', $result['output'] );
	}

	/**
	 * `ls` of a glob that matches nothing fails, and under `set -e` that ended the
	 * step before the test that was to say why: the step failed all the same, with
	 * the message of ls and without the annotation that names the cause.
	 */
	public function test_the_version_step_says_so_when_there_is_no_block_at_all(): void {
		$this->tree( '2.0.0', array() );

		$result = $this->run_step( 'Version consistency' );

		$this->assertSame( 1, $result['status'], $result['output'] );
		$this->assertStringContainsString( '::error::no block.json found under src/blocks', $result['output'] );
	}

	/**
	 * Some integration tests read what `npm run build` makes (how the admin
	 * scripts are enqueued, how the block is registered) and skip where there is
	 * none. A job that never built them skipped them in every leg and said so only
	 * in the skip count of a log. The job builds first, and says that the build is
	 * required, which makes the tests fail instead of skip when it is missing.
	 */
	public function test_every_integration_leg_builds_the_plugin_and_requires_the_build(): void {
		$job = $this->job( 'integration' );

		$this->assertTrue( $this->requires_the_build( $job ), "The env of the job has to set ARKID_REQUIRE_BUILD to '1', once: without it a missing build skips the tests that need it." );

		$this->assertSame( 1, preg_match( '/^      - run: npm run build$/m', $job, $build, PREG_OFFSET_CAPTURE ), 'Every leg builds: the step has no condition.' );
		$tests = strpos( $job, 'run: composer test:integration' );
		$this->assertNotFalse( $tests );
		$this->assertLessThan( $tests, $build[0][1], 'The build is made before the tests that read it.' );
	}

	/**
	 * What counts as the build being required: the variable is set to 1 in the env
	 * of the job, which every step has, and nothing sets it again.
	 *
	 * The text has to be a setting and not a mention of it. A comment that names
	 * the variable, or a step that sets it in an env of its own, which the steps
	 * after it do not see, would leave the tests free to skip, and a search for the
	 * string finds all of them.
	 *
	 * @dataProvider integration_jobs
	 */
	public function test_the_build_is_required_by_the_env_of_the_job_and_by_nothing_else( string $job, bool $required ): void {
		$this->assertSame( $required, $this->requires_the_build( $job ) );
	}

	/**
	 * @return array<string, array{string, bool}>
	 */
	public static function integration_jobs(): array {
		$steps = "    steps:\n      - name: Provision\n        run: true\n";

		return array(
			'set in the env of the job'        => array( "    env:\n      ARKID_REQUIRE_BUILD: '1'\n$steps", true ),
			'set after a comment in the env'   => array( "    env:\n      # Why.\n\n      ARKID_REQUIRE_BUILD: '1'\n$steps", true ),
			'set after other variables'        => array( "    env:\n      OTHER: 'x'\n      ARKID_REQUIRE_BUILD: '1'\n$steps", true ),
			'only named in a comment'          => array( "    env:\n      # ARKID_REQUIRE_BUILD: '1'\n$steps", false ),
			'not set at all'                   => array( "    env:\n      OTHER: 'x'\n$steps", false ),
			'no env at all'                    => array( $steps, false ),
			'set to another value'             => array( "    env:\n      ARKID_REQUIRE_BUILD: '0'\n$steps", false ),
			'set only in the env of one step'  => array( "$steps        env:\n          ARKID_REQUIRE_BUILD: '1'\n", false ),
			'set in the env of another block'  => array( "    strategy:\n      env:\n        ARKID_REQUIRE_BUILD: '1'\n$steps", false ),
			'set again by a step'              => array( "    env:\n      ARKID_REQUIRE_BUILD: '1'\n$steps        env:\n          ARKID_REQUIRE_BUILD: ''\n", false ),
		);
	}

	/**
	 * The unit job has no setup-node and uses the Node that the runner image has.
	 * An image without it would skip the four tests of the version step in every
	 * leg, and the run would stay green with the step unchecked.
	 *
	 * @dataProvider environments
	 *
	 * @param string|null $ci      What CI is set to, or null where it is not set.
	 * @param string      $outcome How the test ends where bash or node is missing.
	 */
	public function test_a_missing_tool_fails_the_test_on_ci_and_skips_it_elsewhere( ?string $ci, string $outcome ): void {
		$this->set_ci( $ci );

		$this->assertSame( $outcome, $this->ending_without_tools() );
	}

	/**
	 * @return array<string, array{string|null, string}>
	 */
	public static function environments(): array {
		return array(
			'GitHub Actions'  => array( 'true', 'failed' ),
			'CI set to 1'     => array( '1', 'failed' ),
			'CI is not set'   => array( null, 'skipped' ),
			'CI set to false' => array( 'false', 'skipped' ),
			'CI is empty'     => array( '', 'skipped' ),
		);
	}

	/**
	 * A heavy job never runs on a pull request or on a push to a feature branch,
	 * so that a pull request pays for the cheap jobs only. It runs on demand, and
	 * on the events listed for it: a push to main for the jobs that are cheap
	 * enough to run on every merge, the weekly schedule for QIT, which is not. The
	 * test holds it to that list on each of the events in EVENTS, so a job that
	 * gains an event shows up as a failure and is a decision.
	 *
	 * What starts a job is the trigger of its workflow and the `if` of the job.
	 * The trigger is read from the line that sets it, so a comment that names it
	 * does not count, and a workflow that starts on an event outside EVENTS fails
	 * the test, since the test cannot say which of its jobs that event starts.
	 *
	 * @dataProvider heavy_jobs
	 *
	 * @param array<int, string> $runs_on The events that start it.
	 */
	public function test_a_heavy_job_runs_on_demand_and_on_its_own_events_and_never_on_a_pull_request( string $file, string $job, array $runs_on ): void {
		foreach ( self::EVENTS as $event ) {
			$expected = in_array( $event, $runs_on, true );

			$this->assertSame( $expected, $this->runs_on( $file, $job, $event ), "The $job job of $file " . ( $expected ? 'has to run' : 'must not run' ) . " on $event." );
		}
	}

	/**
	 * @return array<string, array{string, string, array<int, string>}>
	 */
	public static function heavy_jobs(): array {
		return array(
			'end-to-end'   => array( 'ci.yml', 'e2e', array( 'push to main', 'workflow_dispatch' ) ),
			'store assets' => array( 'store-assets.yml', 'assets', array( 'push to main', 'workflow_dispatch' ) ),
			'QIT'          => array( 'store-gates.yml', 'qit', array( 'workflow_dispatch', 'schedule' ) ),
		);
	}

	/**
	 * What stays cheap stays on a pull request. A heavy job is kept off it by an
	 * `if` of its own, so these jobs have to start without one that holds them back.
	 *
	 * @dataProvider cheap_jobs
	 */
	public function test_a_cheap_job_runs_on_a_pull_request( string $file, string $job ): void {
		$this->assertTrue( $this->runs_on( $file, $job, 'pull_request' ), "The $job job of $file has to run on a pull request." );
	}

	/**
	 * @return array<string, array{string, string}>
	 */
	public static function cheap_jobs(): array {
		return array(
			'static analysis' => array( 'ci.yml', 'static' ),
			'unit'            => array( 'ci.yml', 'unit' ),
			'integration'     => array( 'ci.yml', 'integration' ),
			'JavaScript'      => array( 'ci.yml', 'js' ),
			'translations'    => array( 'ci.yml', 'translations' ),
			'Plugin Check'    => array( 'store-gates.yml', 'plugin-check' ),
			'release zip'     => array( 'store-gates.yml', 'package' ),
		);
	}

	/**
	 * The PHP versions of the unit job, which start at the declared minimum; a leg
	 * more or less is a decision, so the list is pinned. All of 8.3 to 8.6 are
	 * releases (setup-php installs a release of 8.6), so no leg may fail without
	 * failing the run: no `continue-on-error`, no flag in the matrix or in the name
	 * of the check, as a comment does not count.
	 */
	public function test_the_unit_job_runs_on_php_8_3_to_8_6_and_no_leg_may_fail(): void {
		$job = $this->job( 'unit' );

		$this->assertSame( array( '8.3', '8.4', '8.5', '8.6' ), $this->matrix_list( $job, 'php' ) );
		$this->assertSame( array( 'true' ), $this->matrix_list( $job, 'intl' ) );
		$this->assertSame(
			array(
				array(
					'php'  => '8.3',
					'intl' => false,
				),
			),
			$this->matrix_include( $job ),
			'The one leg beyond the list is the one without intl, on the minimum.'
		);
		$this->assertDoesNotMatchRegularExpression( '/continue-on-error|experimental/', $this->without_comments( $job ), 'A unit leg that fails has to fail the run: every PHP of the matrix is a release.' );
	}

	/**
	 * What GitHub shows for each leg, which is what a required check is named by:
	 * the name of the job with the matrix put in. The list is pinned, so that a
	 * leg that is renamed, added or dropped is a decision.
	 */
	public function test_the_legs_are_named_by_what_they_run(): void {
		$this->assertSame(
			array(
				'Unit (PHP 8.3, with intl)',
				'Unit (PHP 8.4, with intl)',
				'Unit (PHP 8.5, with intl)',
				'Unit (PHP 8.6, with intl)',
				'Unit (PHP 8.3, without intl)',
			),
			$this->leg_names( 'unit' )
		);
		$this->assertSame(
			array(
				'Integration (WP 7.1 / WC 11.0)',
				'Integration (WP 7.1 / WC 10.9)',
				'Integration (WP 7.0 / WC 11.0)',
				'Integration (WP 7.0 / WC 10.9)',
				'Integration (WP nightly / WC latest)',
			),
			$this->leg_names( 'integration' )
		);
	}

	/**
	 * CONTRIBUTING.md says which checks a pull request shows and which PHP each one
	 * runs on. The table is held to the workflow in both directions: every leg is in
	 * it, by the name GitHub shows and under its PHP, and no row names a leg that is
	 * not in the workflow.
	 */
	public function test_contributing_lists_every_leg_by_its_name_under_its_php_and_no_other(): void {
		$legs = array();
		foreach ( array( 'unit', 'integration' ) as $id ) {
			$job = $this->job( $id );
			$all = $this->legs_of( $job );
			foreach ( $this->names_of( $job, $all ) as $index => $name ) {
				$legs[ $name ] = (string) $all[ $index ]['php'];
			}
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- The plugin's own file.
		$text = file_get_contents( dirname( __DIR__, 2 ) . '/CONTRIBUTING.md' );
		$this->assertIsString( $text, 'CONTRIBUTING.md cannot be read.' );
		$listed = $this->legs_listed_in( $text );

		$this->assertEqualsCanonicalizing( array_keys( $legs ), array_keys( $listed ), 'The legs of the table in CONTRIBUTING.md are the legs of the workflow.' );
		foreach ( $legs as $name => $php ) {
			$this->assertContains( $php, $listed[ $name ], "CONTRIBUTING.md lists $name under PHP " . implode( ', ', $listed[ $name ] ) . ", and the workflow runs it on $php." );
		}
	}

	/**
	 * How the legs are read from CONTRIBUTING.md: a row of the table whose job is
	 * Unit or Integration, with the PHP versions of its second cell and every name
	 * in backticks in its third. The same name in a sentence is not a row.
	 *
	 * @dataProvider contributing_tables
	 *
	 * @param array<string, array<int, string>> $expected
	 */
	public function test_the_legs_listed_in_contributing_are_read_from_the_rows_of_its_table( string $text, array $expected ): void {
		$this->assertSame( $expected, $this->legs_listed_in( $text ) );
	}

	/**
	 * @return array<string, array{string, array<string, array<int, string>>}>
	 */
	public static function contributing_tables(): array {
		$header = "| Job | PHP | Name of the check on GitHub |\n| --- | --- | --- |\n";

		return array(
			'one name'                    => array( $header . "| Unit | 8.3 | `Unit (PHP 8.3, with intl)` |\n", array( 'Unit (PHP 8.3, with intl)' => array( '8.3' ) ) ),
			'two names in a row'          => array( "| Unit | 8.3 | `Unit (PHP 8.3, with intl)` and `Unit (PHP 8.3, without intl)` |\n", array( 'Unit (PHP 8.3, with intl)' => array( '8.3' ), 'Unit (PHP 8.3, without intl)' => array( '8.3' ) ) ),
			'several PHP in a row'        => array( "| Unit | 8.4, 8.5 | `Unit (PHP 8.4, with intl)`, `Unit (PHP 8.5, with intl)` |\n", array( 'Unit (PHP 8.4, with intl)' => array( '8.4', '8.5' ), 'Unit (PHP 8.5, with intl)' => array( '8.4', '8.5' ) ) ),
			'a name and a remark'         => array( "| Integration | 8.3 | `Integration (WP 7.0 / WC 10.9)`, the oldest pair |\n", array( 'Integration (WP 7.0 / WC 10.9)' => array( '8.3' ) ) ),
			'a name in a sentence'        => array( "Run `Unit (PHP 8.3, with intl)` first.\n", array() ),
			'a row of another job'        => array( "| Static | 8.3 | `Unit (PHP 8.3, with intl)` |\n", array() ),
			'the head and the rule only'  => array( $header, array() ),
			'a name that is not a leg'    => array( "| Unit | 8.3 | `Static analysis` |\n", array() ),
		);
	}

	/**
	 * Two legs with one name cannot be told apart in a list of checks, and a
	 * required check named by it would be satisfied by either.
	 *
	 * @dataProvider jobs_with_legs
	 */
	public function test_no_two_legs_of_a_job_have_the_same_name( string $job ): void {
		$names = $this->leg_names( $job );

		$this->assertSame( $names, array_values( array_unique( $names ) ) );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function jobs_with_legs(): array {
		return array(
			'unit'        => array( 'unit' ),
			'integration' => array( 'integration' ),
		);
	}

	/**
	 * How the name of a leg is made, on text of a job. The reader knows the
	 * expressions the workflow uses and no others, and fails on any other, so that
	 * a name written in a way it cannot follow is not read wrongly.
	 *
	 * @dataProvider job_names
	 *
	 * @param array<int, array<string, string|bool>> $legs
	 * @param array<int, string>                     $expected
	 */
	public function test_the_name_of_a_leg_is_read_from_the_name_of_the_job( string $name, array $legs, array $expected ): void {
		$this->assertSame( $expected, $this->names_of( "    name: $name\n", $legs ) );
	}

	/**
	 * @return array<string, array{string, array<int, array<string, string|bool>>, array<int, string>}>
	 */
	public static function job_names(): array {
		$unit = "Unit (PHP \${{ matrix.php }}, \${{ matrix.intl && 'with' || 'without' }} intl)";

		return array(
			'with intl'              => array(
				$unit,
				array(
					array(
						'php'  => '8.3',
						'intl' => true,
					),
				),
				array( 'Unit (PHP 8.3, with intl)' ),
			),
			'without intl'           => array(
				$unit,
				array(
					array(
						'php'  => '8.3',
						'intl' => false,
					),
				),
				array( 'Unit (PHP 8.3, without intl)' ),
			),
			'one name for each leg'  => array(
				'Integration (WP ${{ matrix.wp }} / WC ${{ matrix.wc }})',
				array(
					array(
						'wp' => '7.0',
						'wc' => '10.9',
					),
					array(
						'wp' => 'nightly',
						'wc' => 'latest',
					),
				),
				array( 'Integration (WP 7.0 / WC 10.9)', 'Integration (WP nightly / WC latest)' ),
			),
			'no expression at all'   => array(
				'Static analysis',
				array(
					array(
						'php' => '8.3',
					),
				),
				array( 'Static analysis' ),
			),
		);
	}

	/**
	 * A name with an expression that the reader does not know fails, and does not
	 * pass as text.
	 */
	public function test_a_name_with_an_expression_that_is_not_known_fails_the_reading_of_the_legs(): void {
		$this->expectException( AssertionFailedError::class );

		$this->names_of(
			"    name: Unit (PHP \${{ matrix.php }}\${{ matrix.experimental && ', experimental' || '' }})\n",
			array(
				array(
					'php' => '8.3',
				),
			)
		);
	}

	/**
	 * The minimum PHP is a leg of the unit job with `ext-intl` and without it: a
	 * minimum install is tested the way it may be set up. The list of legs is
	 * pinned above; this test follows the minimum, so that a raised minimum which
	 * leaves the legs behind fails here and not only on the list.
	 */
	public function test_the_minimum_php_runs_the_unit_job_with_and_without_intl(): void {
		$this->assertSame( array( true, false ), $this->intl_states_on( $this->job( 'unit' ), $this->declared( 'arkid-catalogue-link.php', 'Requires PHP' ) ) );
	}

	/**
	 * How the states of `intl` that a PHP runs with are read from the text of a
	 * job: the list of PHP versions with the list of `intl`, and the entries of
	 * `include` that name the PHP. A comment that names a leg is not a leg.
	 *
	 * @dataProvider unit_jobs
	 *
	 * @param array<int, bool> $expected
	 */
	public function test_the_states_of_intl_on_a_php_are_read_from_the_matrix( string $job, array $expected ): void {
		$this->assertSame( $expected, $this->intl_states_on( $job, '8.3' ) );
	}

	/**
	 * @return array<string, array{string, array<int, bool>}>
	 */
	public static function unit_jobs(): array {
		$matrix = static fn ( string $php, string $entries ): string => "        php: [$php]\n        intl: [true]\n        include:\n$entries";
		$entry  = static fn ( string $php, string $intl ): string => "          - { php: '$php', intl: $intl }\n";

		return array(
			'in the list and in include'     => array( $matrix( "'8.3', '8.4'", $entry( '8.3', 'false' ) ), array( true, false ) ),
			'in the list only'               => array( $matrix( "'8.3', '8.4'", $entry( '8.4', 'false' ) ), array( true ) ),
			'in include only'                => array( $matrix( "'8.4'", $entry( '8.3', 'false' ) ), array( false ) ),
			'another PHP has the include'    => array( $matrix( "'8.3'", $entry( '8.4', 'false' ) ), array( true ) ),
			'named by a comment only'        => array( $matrix( "'8.4'", '          # ' . ltrim( $entry( '8.3', 'false' ) ) . $entry( '8.4', 'false' ) ), array() ),
			'not at all'                     => array( $matrix( "'8.4', '8.5'", $entry( '8.4', 'false' ) ), array() ),
			'an include that says intl true' => array( $matrix( "'8.4'", $entry( '8.3', 'true' ) ), array( true ) ),
		);
	}

	/**
	 * The oldest integration leg is the minimum of all three: the oldest WordPress
	 * and WooCommerce the plugin declares, on the PHP it declares. The list of legs
	 * is pinned above; this test follows the headers.
	 */
	public function test_the_oldest_integration_leg_runs_on_the_minimum_php(): void {
		$wordpress   = $this->declared( 'arkid-catalogue-link.php', 'Requires at least' );
		$woocommerce = $this->declared( 'arkid-catalogue-link.php', 'WC requires at least' );
		$minimum     = $this->declared( 'arkid-catalogue-link.php', 'Requires PHP' );

		$this->assertSame( array( $minimum ), $this->php_of_leg( $this->job( 'integration' ), $wordpress, $woocommerce ) );
	}

	/**
	 * Which PHP runs the leg of a WordPress and a WooCommerce, read from the text of
	 * a job. A leg that is not there reads as no PHP at all, and so does a name in a
	 * comment.
	 *
	 * @dataProvider integration_legs
	 *
	 * @param array<int, string> $expected
	 */
	public function test_the_php_of_a_leg_is_read_from_the_include_list( string $entries, array $expected ): void {
		$job = "    strategy:\n      matrix:\n        include:\n$entries";

		$this->assertSame( $expected, $this->php_of_leg( $job, '7.0', '10.9' ) );
	}

	/**
	 * @return array<string, array{string, array<int, string>}>
	 */
	public static function integration_legs(): array {
		return array(
			'one leg'                 => array( "          - { wp: '7.0', wc: '10.9', php: '8.3' }\n", array( '8.3' ) ),
			'among others'            => array( "          - { wp: '7.1', wc: '11.0', php: '8.4' }\n          - { wp: '7.0', wc: '10.9', php: '8.3' }\n", array( '8.3' ) ),
			'with a flag'             => array( "          - { wp: '7.0', wc: '10.9', php: '8.3', experimental: true }\n", array( '8.3' ) ),
			'two legs of the pair'    => array( "          - { wp: '7.0', wc: '10.9', php: '8.3' }\n          - { wp: '7.0', wc: '10.9', php: '8.4' }\n", array( '8.3', '8.4' ) ),
			'another WooCommerce'     => array( "          - { wp: '7.0', wc: '11.0', php: '8.3' }\n", array() ),
			'another WordPress'       => array( "          - { wp: '7.1', wc: '10.9', php: '8.3' }\n", array() ),
			'named by a comment only' => array( "          # - { wp: '7.0', wc: '10.9', php: '8.3' }\n", array() ),
		);
	}

	/**
	 * The ini of the unit job is named, because the suite is green on PHP 8.6 only
	 * under production's error levels, which leave deprecations out; CONTRIBUTING.md
	 * says why.
	 */
	public function test_the_unit_job_names_the_production_ini(): void {
		$this->assertSame( 1, preg_match( '/^          ini-file: production$/m', $this->job( 'unit' ) ) );
	}

	/**
	 * The WordPress, WooCommerce and PHP of each integration leg. PHP 8.6 runs with
	 * the nightly WordPress and the latest WooCommerce only, for the reason the
	 * workflow gives, and that leg is the one that may fail.
	 */
	public function test_the_integration_job_runs_these_legs_and_only_the_nightly_one_may_fail(): void {
		$job = $this->job( 'integration' );

		$this->assertSame(
			array(
				array(
					'wp'  => '7.1',
					'wc'  => '11.0',
					'php' => '8.4',
				),
				array(
					'wp'  => '7.1',
					'wc'  => '10.9',
					'php' => '8.5',
				),
				array(
					'wp'  => '7.0',
					'wc'  => '11.0',
					'php' => '8.5',
				),
				array(
					'wp'  => '7.0',
					'wc'  => '10.9',
					'php' => '8.3',
				),
				array(
					'wp'           => 'nightly',
					'wc'           => 'latest',
					'php'          => '8.6',
					'experimental' => true,
				),
			),
			$this->matrix_include( $job )
		);
		$this->assertTrue( $this->may_fail( $job ), 'The job has to let an experimental leg fail without failing the run.' );
	}

	/**
	 * The matrix is what backs the compatibility claims of the headers: its oldest
	 * WordPress and WooCommerce are the ones the plugin says it needs, in one leg,
	 * and its newest are the ones it says it was tested up to. The legs that may
	 * fail back nothing.
	 */
	public function test_the_oldest_and_the_newest_of_the_integration_legs_are_what_the_plugin_declares(): void {
		$legs        = array_filter( $this->matrix_include( $this->job( 'integration' ) ), static fn ( array $leg ): bool => empty( $leg['experimental'] ) );
		$wordpress   = array_column( $legs, 'wp' );
		$woocommerce = array_column( $legs, 'wc' );
		usort( $wordpress, 'version_compare' );
		usort( $woocommerce, 'version_compare' );

		$oldest_wordpress   = $this->declared( 'arkid-catalogue-link.php', 'Requires at least' );
		$oldest_woocommerce = $this->declared( 'arkid-catalogue-link.php', 'WC requires at least' );

		$this->assertSame( $oldest_wordpress, reset( $wordpress ), 'The oldest WordPress of the legs is the `Requires at least`.' );
		$this->assertSame( $oldest_woocommerce, reset( $woocommerce ), 'The oldest WooCommerce of the legs is the `WC requires at least`.' );
		$this->assertContains( array( $oldest_wordpress, $oldest_woocommerce ), array_map( static fn ( array $leg ): array => array( $leg['wp'], $leg['wc'] ), array_values( $legs ) ), 'The oldest WordPress and the oldest WooCommerce run together in one leg.' );
		$this->assertSame( $this->declared( 'readme.txt', 'Tested up to' ), end( $wordpress ), 'The newest WordPress of the legs is the `Tested up to`.' );
		$this->assertSame( $this->declared( 'arkid-catalogue-link.php', 'WC tested up to' ), end( $woocommerce ), 'The newest WooCommerce of the legs is the `WC tested up to`.' );
	}

	/**
	 * The multisite tests are a step with a condition on the matrix. A condition
	 * that no leg meets leaves the step in the file and never runs it, and so does a
	 * bump of the legs (the workflow asks for the 7.x legs to follow `Tested up to`)
	 * that leaves the condition behind, with every other test green. The step runs
	 * on one leg, which may not fail, and that is the newest pair that the plugin
	 * says it was tested up to.
	 */
	public function test_the_multisite_run_is_one_leg_and_it_is_the_newest_pair_the_plugin_is_tested_up_to(): void {
		$legs = $this->legs_that_run_multisite( $this->job( 'integration' ) );

		$this->assertCount( 1, $legs, 'The multisite step has to run on exactly one leg of the matrix.' );
		$this->assertEmpty( $legs[0]['experimental'] ?? false, 'A leg that may fail cannot back the multisite run.' );
		$this->assertSame(
			array( $this->declared( 'readme.txt', 'Tested up to' ), $this->declared( 'arkid-catalogue-link.php', 'WC tested up to' ) ),
			array( $legs[0]['wp'] ?? null, $legs[0]['wc'] ?? null ),
			'The multisite run is on the newest WordPress and the newest WooCommerce of the plugin.'
		);
	}

	/**
	 * Which legs the multisite step runs on, read from its condition: the step is
	 * the one that sets `WP_TESTS_MULTISITE`, and its `if` is read at the indent of
	 * the keys of the step. No condition is every leg; a comment or a script that
	 * spells one is not a condition.
	 *
	 * @dataProvider multisite_steps
	 *
	 * @param array<int, string> $expected The WordPress and WooCommerce of each leg.
	 */
	public function test_the_legs_of_the_multisite_run_are_read_from_the_condition_of_its_step( string $steps, array $expected ): void {
		$legs = $this->legs_that_run_multisite( $this->multisite_job( $steps ) );

		$this->assertSame( $expected, array_map( static fn ( array $leg ): string => "{$leg['wp']} / {$leg['wc']}", $legs ) );
	}

	/**
	 * @return array<string, array{string, array<int, string>}>
	 */
	public static function multisite_steps(): array {
		$step = static fn ( string $keys ): string => "      - name: Integration tests (multisite)\n$keys        env:\n          WP_TESTS_MULTISITE: '1'\n        run: composer test:integration\n";

		return array(
			'the pair'                         => array( $step( "        if: matrix.wp == '7.1' && matrix.wc == '11.0'\n" ), array( '7.1 / 11.0' ) ),
			'one value of the pair'            => array( $step( "        if: matrix.wp == '7.1'\n" ), array( '7.1 / 11.0', '7.1 / 10.9' ) ),
			'the if first'                    => array( "      - if: matrix.wc == '11.0'\n        name: Multisite\n        env:\n          WP_TESTS_MULTISITE: '1'\n", array( '7.1 / 11.0', '7.0 / 11.0' ) ),
			'a pair that no leg is'            => array( $step( "        if: matrix.wp == '7.0' && matrix.wc == '10.9'\n" ), array() ),
			'no condition'                     => array( $step( '' ), array( '7.1 / 11.0', '7.1 / 10.9', '7.0 / 11.0' ) ),
			'a condition named by a comment'   => array( $step( "        # if: matrix.wp == '7.1'\n" ), array( '7.1 / 11.0', '7.1 / 10.9', '7.0 / 11.0' ) ),
			'a condition in a script'          => array( "      - name: Integration tests (multisite)\n        env:\n          WP_TESTS_MULTISITE: '1'\n        run: |\n          echo \"if: matrix.wp == '7.1'\"\n", array( '7.1 / 11.0', '7.1 / 10.9', '7.0 / 11.0' ) ),
			'another step runs on every leg'   => array( "      - name: Integration tests\n        run: composer test:integration\n" . $step( "        if: matrix.wp == '7.1' && matrix.wc == '11.0'\n" ), array( '7.1 / 11.0' ) ),
		);
	}

	/**
	 * A condition that is not a test of the matrix against a quoted value, or a
	 * job that does not have exactly one multisite step, fails the reading: it
	 * cannot be told here which leg would run.
	 *
	 * @dataProvider multisite_steps_that_cannot_be_read
	 */
	public function test_a_multisite_step_that_cannot_be_read_fails_the_reading_of_its_legs( string $steps ): void {
		$this->expectException( AssertionFailedError::class );

		$this->legs_that_run_multisite( $this->multisite_job( $steps ) );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function multisite_steps_that_cannot_be_read(): array {
		$step = static fn ( string $condition ): string => "      - name: Integration tests (multisite)\n        if: $condition\n        env:\n          WP_TESTS_MULTISITE: '1'\n";

		return array(
			'another event'              => array( $step( "github.event_name == 'push'" ) ),
			'a test that is not equal'   => array( $step( "matrix.wp != '7.1'" ) ),
			'a test of either'           => array( $step( "matrix.wp == '7.1' || matrix.wc == '11.0'" ) ),
			'a flag'                     => array( $step( 'matrix.experimental' ) ),
			'a negated flag'             => array( $step( '!matrix.experimental' ) ),
			'a second term that is bad'  => array( $step( "matrix.wp == '9.9' && matrix.wc != '11.0'" ) ),
			'no multisite step'          => array( "      - name: Integration tests\n        run: composer test:integration\n" ),
			'two multisite steps'        => array( $step( "matrix.wp == '7.1'" ) . $step( "matrix.wp == '7.0'" ) ),
			'the variable set to 0'      => array( "      - name: Integration tests\n        env:\n          WP_TESTS_MULTISITE: '0'\n" ),
		);
	}

	public function test_no_test_leg_runs_on_a_php_below_the_declared_minimum(): void {
		$minimum  = $this->declared( 'arkid-catalogue-link.php', 'Requires PHP' );
		$unit     = $this->job( 'unit' );
		$versions = array_merge(
			$this->matrix_list( $unit, 'php' ),
			array_column( $this->matrix_include( $unit ), 'php' ),
			array_column( $this->matrix_include( $this->job( 'integration' ) ), 'php' )
		);

		foreach ( array_unique( $versions ) as $version ) {
			$this->assertTrue( version_compare( (string) $version, $minimum, '>=' ), "A leg runs on PHP $version, below the minimum $minimum." );
		}
	}

	/**
	 * The jobs outside the matrix that run on the minimum say so by the version
	 * they set up, so that a raised minimum moves them too and a job does not check
	 * a PHP below the minimum.
	 *
	 * @dataProvider jobs_on_the_minimum
	 */
	public function test_a_job_that_runs_on_the_minimum_sets_up_that_php( string $file, string $job ): void {
		preg_match_all( "/^ +php-version: '([\d.]+)'$/m", $this->job( $job, $file ), $found );

		$this->assertSame( array( $this->declared( 'arkid-catalogue-link.php', 'Requires PHP' ) ), $found[1], "The $job job of $file sets up one PHP, the minimum." );
	}

	/**
	 * @return array<string, array{string, string}>
	 */
	public static function jobs_on_the_minimum(): array {
		return array(
			'static analysis' => array( 'ci.yml', 'static' ),
			'release'         => array( 'release.yml', 'release' ),
			'Plugin Check'    => array( 'store-gates.yml', 'plugin-check' ),
			'release zip'     => array( 'store-gates.yml', 'package' ),
			'QIT'             => array( 'store-gates.yml', 'qit' ),
		);
	}

	/**
	 * QIT never runs on a pull request, so the release zip would not be built on
	 * one. The package job is the check that builds it: it starts on the events of
	 * Plugin Check, runs the script that the release job and QIT run, and, since any
	 * pull request starts it, asks for no secret and keeps nothing.
	 */
	public function test_the_package_job_builds_the_release_zip_on_a_pull_request_and_needs_no_secret(): void {
		$on = array( 'pull_request', 'workflow_dispatch', 'schedule' );
		foreach ( self::EVENTS as $event ) {
			$expected = in_array( $event, $on, true );

			$this->assertSame( $expected, $this->runs_on( 'store-gates.yml', 'package', $event ), 'The package job ' . ( $expected ? 'has to run' : 'must not run' ) . " on $event." );
		}

		$job = $this->job( 'package', 'store-gates.yml' );

		$this->assertSame( 1, preg_match( '/^ +npm run plugin-zip$/m', $job ), 'The job builds the zip with the script of the release job.' );
		$this->assertSame( 1, preg_match( '/^ +tools: composer:v2, wp-cli$/m', $job ), 'The zip script refuses to start without wp-cli.' );
		$this->assertStringNotContainsString( 'secrets.', $job, 'A pull request runs the job, so it cannot hold a secret.' );
		$this->assertStringNotContainsString( 'upload-artifact', $job, 'The job checks that the zip builds and keeps nothing.' );
	}

	/**
	 * While the secret is not set QIT is skipped, and the job costs the seconds of
	 * one step that says so. The conditions of the steps read the user secret from
	 * the env of the job, where a step can see it, and a job-level `if` cannot read
	 * a secret at all. Every step but the notice has to wait for it, the checkout
	 * and the build of the zip included: a step that runs without it costs minutes,
	 * or fails, for a run that cannot use its result.
	 */
	public function test_without_the_qit_secret_the_job_runs_one_step_and_it_says_that_qit_is_skipped(): void {
		$job    = $this->job( 'qit', 'store-gates.yml' );
		$steps  = $this->steps( $job );
		$notice = $steps[0];

		$this->assertSame( array( $this->step_label( $notice ) ), $this->steps_that_run( $job, false ), 'The first step says that QIT is skipped, and no other step runs without the secret.' );
		$this->assertStringContainsString( '::notice', $notice );
		$this->assertStringContainsString( 'QIT is skipped because', $notice );
		$this->assertStringContainsString( 'is not set', $notice );
		$this->assertStringNotContainsString( '$', $notice, 'The notice says that the secret is not set, and does not print it.' );
	}

	/**
	 * With the secret set the job is what it was: the notice is silent and every
	 * other step runs, in the order of the file.
	 */
	public function test_with_the_qit_secret_every_step_runs_but_the_notice(): void {
		$job    = $this->job( 'qit', 'store-gates.yml' );
		$labels = array_map( fn ( string $step ): string => $this->step_label( $step ), $this->steps( $job ) );

		$this->assertGreaterThan( 1, count( $labels ) );
		$this->assertSame( array_slice( $labels, 1 ), $this->steps_that_run( $job, true ) );
	}

	/**
	 * What counts as a secret being in the env of the QIT job: the env of the job,
	 * which every step has, takes it from the secret of the same name, and no other
	 * place in the job sets it again. A step that sets it in an env of its own
	 * leaves the conditions of the other steps blind to it.
	 *
	 * @dataProvider qit_jobs_by_env
	 */
	public function test_a_qit_secret_is_set_by_the_env_of_the_job_and_by_nothing_else( string $job, bool $set ): void {
		$this->assertSame( $set, $this->sets_the_secret_in_the_env_of_the_job( $job, 'QIT_PARTNER_USER' ) );
	}

	/**
	 * @return array<string, array{string, bool}>
	 */
	public static function qit_jobs_by_env(): array {
		$secret = '${{ secrets.QIT_PARTNER_USER }}';
		$steps  = "    steps:\n      - name: Authenticate\n        run: true\n";

		return array(
			'set in the env of the job'       => array( "    env:\n      QIT_PARTNER_USER: $secret\n$steps", true ),
			'set after other variables'       => array( "    env:\n      OTHER: 'x'\n      QIT_PARTNER_USER: $secret\n$steps", true ),
			'set after a comment'             => array( "    env:\n      # Why.\n\n      QIT_PARTNER_USER: $secret\n$steps", true ),
			'only named in a comment'         => array( "    env:\n      # QIT_PARTNER_USER: $secret\n$steps", false ),
			'not set at all'                  => array( "    env:\n      OTHER: 'x'\n$steps", false ),
			'no env at all'                   => array( $steps, false ),
			'set to a value'                  => array( "    env:\n      QIT_PARTNER_USER: 'yes'\n$steps", false ),
			'taken from another secret'       => array( "    env:\n      QIT_PARTNER_USER: \${{ secrets.OTHER }}\n$steps", false ),
			'set only in the env of one step' => array( "$steps        env:\n          QIT_PARTNER_USER: $secret\n", false ),
			'set again by a step'             => array( "    env:\n      QIT_PARTNER_USER: $secret\n$steps        env:\n          QIT_PARTNER_USER: $secret\n", false ),
		);
	}

	/**
	 * The user name is not the secret to keep from the build: the conditions of
	 * every step read it, so the env of the job has it. The password is read by one
	 * step, and the steps that build the zip run the scripts of the repository and
	 * of its dependencies, which could read it from the env of the job.
	 */
	public function test_the_qit_job_has_the_user_name_in_its_env_and_the_password_in_the_step_that_signs_in(): void {
		$job = $this->job( 'qit', 'store-gates.yml' );

		$this->assertTrue( $this->sets_the_secret_in_the_env_of_the_job( $job, 'QIT_PARTNER_USER' ), 'The conditions of the steps read QIT_PARTNER_USER from the env of the job.' );
		$this->assertTrue( $this->sets_the_secret_in_the_env_of_one_step( $job, 'QIT_PARTNER_PASSWORD', 'Authenticate QIT' ), 'Only the step that authenticates has QIT_PARTNER_PASSWORD, in its own env.' );
	}

	/**
	 * What counts as a secret that one step alone has: that step takes it from the
	 * secret of the same name in its own env, and no other place in the job, the env
	 * of the job included, sets it.
	 *
	 * @dataProvider qit_jobs_by_step_env
	 */
	public function test_a_qit_secret_is_set_by_the_env_of_one_step_and_by_nothing_else( string $job, bool $set ): void {
		$this->assertSame( $set, $this->sets_the_secret_in_the_env_of_one_step( $job, 'QIT_PARTNER_PASSWORD', 'Authenticate' ) );
	}

	/**
	 * @return array<string, array{string, bool}>
	 */
	public static function qit_jobs_by_step_env(): array {
		$secret    = '${{ secrets.QIT_PARTNER_PASSWORD }}';
		$job_env   = "    env:\n      QIT_PARTNER_PASSWORD: $secret\n";
		$step      = "      - name: Authenticate\n        env:\n          QIT_PARTNER_PASSWORD: $secret\n        run: true\n";
		$other     = "      - name: Build\n        run: true\n";
		$other_env = "      - name: Build\n        env:\n          QIT_PARTNER_PASSWORD: $secret\n        run: true\n";

		return array(
			'in the env of the step'            => array( "    steps:\n$step", true ),
			'after another step'                => array( "    steps:\n$other$step", true ),
			'after other variables'             => array( "    steps:\n      - name: Authenticate\n        env:\n          OTHER: 'x'\n          QIT_PARTNER_PASSWORD: $secret\n        run: true\n", true ),
			'in the env of the job'             => array( "{$job_env}    steps:\n$step", false ),
			'in the env of the job only'        => array( "{$job_env}    steps:\n      - name: Authenticate\n        run: true\n", false ),
			'in the env of another step'        => array( "    steps:\n$other_env$step", false ),
			'in the env of another step only'   => array( "    steps:\n$other_env      - name: Authenticate\n        run: true\n", false ),
			'only named in a comment'           => array( "    steps:\n      - name: Authenticate\n        env:\n          # QIT_PARTNER_PASSWORD: $secret\n        run: true\n", false ),
			'taken from another secret'         => array( "    steps:\n      - name: Authenticate\n        env:\n          QIT_PARTNER_PASSWORD: \${{ secrets.OTHER }}\n        run: true\n", false ),
			'set to a value'                    => array( "    steps:\n      - name: Authenticate\n        env:\n          QIT_PARTNER_PASSWORD: 'x'\n        run: true\n", false ),
			'not set at all'                    => array( "    steps:\n      - name: Authenticate\n        run: true\n", false ),
		);
	}

	/**
	 * The test of the steps reads the condition of each one, so that a step without
	 * a guard fails it by name. It reads the `if` at the indent of the keys of the
	 * step and nowhere else: a comment, a `with:` and a script that spell a guard
	 * do not give a step one.
	 *
	 * @dataProvider qit_steps
	 *
	 * @param array<int, string> $without_secret What runs with the secret not set.
	 * @param array<int, string> $with_secret    What runs with the secret set.
	 */
	public function test_the_steps_that_run_are_read_from_the_condition_of_each_step( string $steps, array $without_secret, array $with_secret ): void {
		$job = "    steps:\n$steps";

		$this->assertSame( $without_secret, $this->steps_that_run( $job, false ), 'With the secret not set.' );
		$this->assertSame( $with_secret, $this->steps_that_run( $job, true ), 'With the secret set.' );
	}

	/**
	 * @return array<string, array{string, array<int, string>, array<int, string>}>
	 */
	public static function qit_steps(): array {
		$guard = "env.QIT_PARTNER_USER != ''";

		return array(
			'guarded, the if first'             => array( "      - if: $guard\n        uses: a/b@1\n", array(), array( 'a/b@1' ) ),
			'guarded, the if after the name'    => array( "      - name: Build\n        if: $guard\n        run: true\n", array(), array( 'Build' ) ),
			'the notice, guarded the other way' => array( "      - name: Say\n        if: env.QIT_PARTNER_USER == ''\n        run: true\n", array( 'Say' ), array() ),
			'not guarded'                       => array( "      - name: Build\n        run: true\n", array( 'Build' ), array( 'Build' ) ),
			'a guard named by a comment'        => array( "      - name: A\n        if: $guard\n        run: true\n\n      # if: $guard\n      - name: B\n        run: true\n", array( 'B' ), array( 'A', 'B' ) ),
			'a guard in the with of a step'     => array( "      - name: Build\n        with:\n          if: $guard\n", array( 'Build' ), array( 'Build' ) ),
			'a guard in a script'               => array( "      - name: Build\n        run: |\n          echo \"if: $guard\"\n", array( 'Build' ), array( 'Build' ) ),
		);
	}

	/**
	 * A condition that is not a test of the user secret against an empty string
	 * fails the test, since it cannot be told here what it does.
	 */
	public function test_a_condition_on_something_else_fails_the_reading_of_the_qit_steps(): void {
		$this->expectException( AssertionFailedError::class );

		$this->steps_that_run( "    steps:\n      - if: github.event_name == 'schedule'\n        run: true\n", true );
	}

	/**
	 * Whether a job of a workflow starts on an event: the workflow has the trigger,
	 * and the `if` of the job, which GitHub evaluates for that event, holds.
	 */
	private function runs_on( string $file, string $job, string $event ): bool {
		return $this->triggered_by( $file, $event ) && $this->condition_holds( $this->job( $job, $file ), $event );
	}

	/**
	 * Whether the `on:` of a workflow names the event. The test knows the events
	 * of EVENTS only, so a workflow that has a trigger for another one fails here,
	 * for every job it has, and not only for the job that someone had in mind.
	 */
	private function triggered_by( string $file, string $event ): bool {
		$triggers = $this->triggers( $file );

		$known   = array_map( fn ( string $known_event ): string => $this->event_name( $known_event ), self::EVENTS );
		$unknown = array_diff( array_keys( $triggers ), $known );
		$this->assertSame( array(), array_values( $unknown ), "$file starts on an event that this test does not know, so it cannot say which jobs that event starts. Add the event to EVENTS and decide which jobs may run on it." );

		$name = $this->event_name( $event );
		if ( ! isset( $triggers[ $name ] ) ) {
			return false;
		}
		if ( 'push' !== $name ) {
			return true;
		}

		// With no branch filter a push to any branch starts the workflow.
		$main_only = 1 === preg_match( '/^    branches: \[main\]$/m', $triggers['push'] );
		$this->assertTrue( $main_only || ! str_contains( $triggers['push'], 'branches' ), "The push trigger of $file filters branches in a way this test cannot read." );

		return 'push to main' === $event || ! $main_only;
	}

	/**
	 * The triggers of a workflow, by the name of the event, each with the lines
	 * under it. The `on:` block runs to the next key at the left margin. Blank
	 * lines and comments in it are skipped, and a line that is neither a trigger at
	 * two spaces nor under one at four fails the test, so that a trigger written in
	 * a shape this reader does not know is not left out unseen.
	 *
	 * @return array<string, string>
	 */
	private function triggers( string $file ): array {
		$lines = preg_split( '/\R/', $this->workflow( $file ) );
		$this->assertIsArray( $lines );
		$start = array_search( 'on:', $lines, true );
		$this->assertNotFalse( $start, "$file has no on: block." );

		$triggers = array();
		$name     = '';
		foreach ( array_slice( $lines, $start + 1 ) as $line ) {
			if ( '' !== $line && ' ' !== $line[0] && '#' !== $line[0] ) {
				break;
			}
			if ( '' === trim( $line ) || 1 === preg_match( '/^\s*#/', $line ) ) {
				continue;
			}
			if ( 1 === preg_match( '/^  ([\w-]+):[ ]*(?:#.*)?$/', $line, $key ) ) {
				$name              = $key[1];
				$triggers[ $name ] = '';
				continue;
			}

			$this->assertTrue( '' !== $name && str_starts_with( $line, '    ' ), "$file has a line in on: that this test cannot read as a trigger or as part of one: $line" );
			$triggers[ $name ] .= $line . "\n";
		}

		return $triggers;
	}

	/**
	 * What GitHub calls the event in `github.event_name`, which does not say on
	 * which branch a push was made.
	 */
	private function event_name( string $event ): string {
		return str_starts_with( $event, 'push' ) ? 'push' : $event;
	}

	/**
	 * Whether the `if` of a job, at the indent of the job, holds for the event. A
	 * job without one starts. A condition other than a test of the name of the
	 * event fails the test, since it cannot be told here what it does.
	 */
	private function condition_holds( string $job, string $event ): bool {
		if ( 0 === preg_match( '/^    if: (.*)$/m', $job, $found ) ) {
			return true;
		}

		$this->assertSame( 1, preg_match( '/^github\.event_name (==|!=) \'(\w+)\'$/', trim( $found[1] ), $parts ), "This test reads one line, github.event_name == or != 'name', and cannot tell what this condition of the job does: {$found[1]}" );
		$name = $this->event_name( $event );

		return '==' === $parts[1] ? $name === $parts[2] : $name !== $parts[2];
	}

	/**
	 * The steps of a job, each with its own lines. A step starts at a `- ` six
	 * spaces in, the indent of the list under `steps:`; what comes before the first
	 * one is a comment and is left out.
	 *
	 * @return array<int, string>
	 */
	private function steps( string $job ): array {
		$this->assertSame( 1, preg_match( '/^    steps:\R(.*)\z/ms', $job, $found ), 'The job has no steps list at the indent this test reads.' );

		$steps = preg_split( '/^(?=      - )/m', $found[1], -1, PREG_SPLIT_NO_EMPTY );
		$this->assertIsArray( $steps );

		return array_values( array_filter( $steps, static fn ( string $step ): bool => str_starts_with( $step, '      - ' ) ) );
	}

	/**
	 * What names a step: its name, or what it uses or runs.
	 */
	private function step_label( string $step ): string {
		return 1 === preg_match( '/^(?:      - |        )(?:name|uses|run): (.+)$/m', $step, $found ) ? trim( $found[1] ) : trim( (string) strtok( $step, "\n" ) );
	}

	/**
	 * The steps of a job that run when the QIT secret is set, or not set, by label.
	 * A step without an `if` runs either way. The `if` is read at the indent of the
	 * keys of the step, and has to be a test of the user secret against an empty
	 * string, which is all that the QIT job says, or the test fails: it cannot be
	 * told here what another condition does.
	 *
	 * @return array<int, string>
	 */
	private function steps_that_run( string $job, bool $secret_is_set ): array {
		$ran = array();
		foreach ( $this->steps( $job ) as $step ) {
			if ( 1 === preg_match( '/^(?:      - |        )if: (.*)$/m', $step, $condition ) ) {
				$this->assertSame( 1, preg_match( '/^env\.QIT_PARTNER_USER (==|!=) \'\'$/', trim( $condition[1] ), $parts ), "This test reads a test of env.QIT_PARTNER_USER against an empty string, and cannot tell what this condition does: {$condition[1]}" );
				if ( ( '!=' === $parts[1] ) !== $secret_is_set ) {
					continue;
				}
			}

			$ran[] = $this->step_label( $step );
		}

		return $ran;
	}

	/**
	 * Whether the env of the job, which every step of it has, takes the variable
	 * from the secret of the same name, and no other place in the job sets it again.
	 */
	private function sets_the_secret_in_the_env_of_the_job( string $job, string $name ): bool {
		$name                  = preg_quote( $name, '/' );
		$in_the_env_of_the_job = 1 === preg_match( '/^    env:\R(?:(?:      .*)?\R)*?      ' . $name . ': \$\{\{ secrets\.' . $name . ' \}\}\R/m', $job );
		$set_once              = 1 === preg_match_all( '/^\s*' . $name . ':/m', $job );

		return $in_the_env_of_the_job && $set_once;
	}

	/**
	 * Whether the step with this label, and no other part of the job, takes the
	 * variable from the secret of the same name in its own env. The env of the job
	 * is a part of the job: a secret set there is seen by every step.
	 */
	private function sets_the_secret_in_the_env_of_one_step( string $job, string $name, string $label ): bool {
		$quoted = preg_quote( $name, '/' );
		$holds  = array_filter(
			$this->steps( $job ),
			fn ( string $step ): bool => 1 === preg_match( '/^        env:\R(?:(?:          .*)?\R)*?          ' . $quoted . ': \$\{\{ secrets\.' . $quoted . ' \}\}\R/m', $step )
		);
		$set_once = 1 === preg_match_all( '/^\s*' . $quoted . ':/m', $job );

		return $set_once && array( $label ) === array_map( fn ( string $step ): string => $this->step_label( $step ), array_values( $holds ) );
	}

	/**
	 * Whether the env of the job, which every step of it has, sets the variable to
	 * 1, and no other place in the job sets it again.
	 */
	private function requires_the_build( string $job ): bool {
		$in_the_env_of_the_job = 1 === preg_match( "/^    env:\R(?:(?:      .*)?\R)*?      ARKID_REQUIRE_BUILD: '1'\R/m", $job );
		$set_once              = 1 === preg_match_all( '/^\s*ARKID_REQUIRE_BUILD:/m', $job );

		return $in_the_env_of_the_job && $set_once;
	}

	/**
	 * The text without the lines that are only a comment, so that a mention of a
	 * setting is not read as the setting.
	 */
	private function without_comments( string $text ): string {
		return (string) preg_replace( '/^[ \t]*#.*\R/m', '', $text );
	}

	/**
	 * Whether the matrix of a job marks a leg as experimental, and the job lets
	 * such a leg fail without failing the run.
	 */
	private function may_fail( string $job ): bool {
		return 1 === preg_match( '/^    continue-on-error: \$\{\{ matrix\.experimental \|\| false \}\}$/m', $job );
	}

	/**
	 * The values of a list of the matrix, such as `php: ['8.4', '8.5']`.
	 *
	 * @return array<int, string>
	 */
	private function matrix_list( string $job, string $key ): array {
		$this->assertSame( 1, preg_match( '/^        ' . preg_quote( $key, '/' ) . ': \[(.*)\]$/m', $job, $found ), "The matrix of the job has no list $key that this test can read." );

		return array_map( static fn ( string $item ): string => trim( $item, " '" ), explode( ',', $found[1] ) );
	}

	/**
	 * The `include:` list of the matrix of a job: a flow mapping for each entry,
	 * such as `- { php: '8.6', experimental: true }`. Comments and blank lines
	 * between the entries are skipped; a line of another shape ends the list.
	 *
	 * @return array<int, array<string, string|bool>>
	 */
	private function matrix_include( string $job ): array {
		$entries = $this->include_entries( $job );

		$this->assertNotSame( array(), $entries, 'The matrix of the job has no include list that this test can read.' );

		return $entries;
	}

	/**
	 * The entries of the `include:` list, as `matrix_include()` reads them, and no
	 * entry where there is no list.
	 *
	 * @return array<int, array<string, string|bool>>
	 */
	private function include_entries( string $job ): array {
		$entries = array();
		$inside  = false;
		foreach ( (array) preg_split( '/\R/', $job ) as $line ) {
			$line = (string) $line;
			if ( 1 === preg_match( '/^        include:$/', $line ) ) {
				$inside = true;
				continue;
			}
			if ( ! $inside || 1 === preg_match( '/^\s*(?:#.*)?$/', $line ) ) {
				continue;
			}
			if ( 1 !== preg_match( '/^          - \{ (.+) \}$/', $line, $found ) ) {
				break;
			}

			$entries[] = $this->flow_mapping( $found[1] );
		}

		return $entries;
	}

	/**
	 * The legs of a job, as GitHub makes them from its matrix: every combination of
	 * the lists, in which an `include` entry that overwrites none of the values of
	 * the list is added to the combination it fits, and an entry that fits none
	 * is a leg of its own. A job with no list has one leg for each entry.
	 *
	 * @return array<int, array<string, string|bool>>
	 */
	private function legs_of( string $job ): array {
		$lists = array();
		foreach ( (array) preg_split( '/\R/', $this->without_comments( $job ) ) as $line ) {
			if ( 1 === preg_match( '/^        (\w+): \[(.*)\]$/', (string) $line, $found ) ) {
				$lists[ $found[1] ] = array_map(
					static function ( string $item ): string|bool {
						$item = trim( $item, " '" );

						return match ( $item ) {
							'true'  => true,
							'false' => false,
							default => $item,
						};
					},
					explode( ',', $found[2] )
				);
			}
		}

		$combinations = array() === $lists ? array() : array( array() );
		foreach ( $lists as $key => $values ) {
			$next = array();
			foreach ( $combinations as $combination ) {
				foreach ( $values as $value ) {
					$next[] = $combination + array( $key => $value );
				}
			}
			$combinations = $next;
		}

		$added = array();
		foreach ( $this->include_entries( $job ) as $entry ) {
			$fits = false;
			foreach ( $combinations as $index => $combination ) {
				$overwrites = array_filter(
					array_keys( $lists ),
					static fn ( string $key ): bool => array_key_exists( $key, $entry ) && $entry[ $key ] !== $combination[ $key ]
				);
				if ( array() === $overwrites ) {
					$combinations[ $index ] = $entry + $combination;
					$fits                   = true;
				}
			}
			if ( ! $fits ) {
				$added[] = $entry;
			}
		}

		return array_merge( $combinations, $added );
	}

	/**
	 * What GitHub shows for each leg of a job: the name of the job with the matrix
	 * put in.
	 *
	 * @return array<int, string>
	 */
	private function leg_names( string $id ): array {
		$job = $this->job( $id );

		return $this->names_of( $job, $this->legs_of( $job ) );
	}

	/**
	 * The name of the job, put in for each leg. The expressions are the ones the
	 * workflow uses: a value of the matrix, and `with` or `without` by a flag of
	 * the matrix. Any other expression fails the test.
	 *
	 * @param array<int, array<string, string|bool>> $legs
	 *
	 * @return array<int, string>
	 */
	private function names_of( string $job, array $legs ): array {
		$this->assertSame( 1, preg_match( '/^    name: (.+)$/m', $job, $found ), 'The job has no name that this test can read.' );

		$names = array();
		foreach ( $legs as $leg ) {
			$names[] = (string) preg_replace_callback(
				'/\$\{\{ (.+?) \}\}/',
				function ( array $expression ) use ( $leg ): string {
					if ( 1 === preg_match( '/^matrix\.(\w+)$/', $expression[1], $key ) ) {
						$this->assertArrayHasKey( $key[1], $leg, "The name uses {$expression[0]}, which this leg does not have." );

						return is_bool( $leg[ $key[1] ] ) ? ( $leg[ $key[1] ] ? 'true' : 'false' ) : $leg[ $key[1] ];
					}
					if ( 1 === preg_match( "/^matrix\.(\w+) && 'with' \|\| 'without'$/", $expression[1], $key ) ) {
						$this->assertArrayHasKey( $key[1], $leg, "The name uses {$expression[0]}, which this leg does not have." );

						return $leg[ $key[1] ] ? 'with' : 'without';
					}

					$this->fail( "An expression in a name that this test cannot read: {$expression[0]}" );
				},
				$found[1]
			);
		}

		return $names;
	}

	/**
	 * The legs that CONTRIBUTING.md lists, by the name GitHub shows, each with the
	 * PHP versions of its row. A row is a line of the table whose job is Unit or
	 * Integration, and its names are the ones in backticks in its third cell.
	 *
	 * @return array<string, array<int, string>>
	 */
	private function legs_listed_in( string $text ): array {
		$listed = array();
		foreach ( (array) preg_split( '/\R/', $text ) as $line ) {
			if ( 1 !== preg_match( '/^\| (?:Unit|Integration) \| ([\d.]+(?:, [\d.]+)*) \| (.+) \|$/', (string) $line, $row ) ) {
				continue;
			}

			preg_match_all( '/`((?:Unit|Integration) \([^`]+\))`/', $row[2], $names );
			foreach ( $names[1] as $name ) {
				$this->assertArrayNotHasKey( $name, $listed, "$name is listed twice." );
				$listed[ $name ] = explode( ', ', $row[1] );
			}
		}

		return $listed;
	}

	/**
	 * The legs of the integration matrix that its multisite step runs on. The step
	 * is the one that sets `WP_TESTS_MULTISITE` to 1 in its env, and a job has
	 * exactly one. Its `if`, at the indent of the keys of the step, is one or more
	 * tests of the matrix against a quoted value, joined by `&&`; any other
	 * condition fails the test, since it cannot be told here what it does. A step
	 * without an `if` runs on every leg.
	 *
	 * @return array<int, array<string, string|bool>>
	 */
	private function legs_that_run_multisite( string $job ): array {
		$steps = array_values(
			array_filter(
				$this->steps( $job ),
				static fn ( string $step ): bool => 1 === preg_match( "/^        env:\R(?:(?:          .*)?\R)*?          WP_TESTS_MULTISITE: '1'\R/m", $step )
			)
		);
		$this->assertCount( 1, $steps, "Exactly one step of the job sets WP_TESTS_MULTISITE to '1' in its env." );

		$tests = array();
		if ( 1 === preg_match( '/^(?:      - |        )if: (.*)$/m', $steps[0], $condition ) ) {
			foreach ( explode( ' && ', trim( $condition[1] ) ) as $term ) {
				$this->assertSame( 1, preg_match( "/^matrix\.(\w+) == '([^']*)'\$/", $term, $parts ), "This test reads tests of the matrix, matrix.wp == '7.1', joined by &&, and cannot tell what this condition does: {$condition[1]}" );
				$tests[ $parts[1] ] = $parts[2];
			}
		}

		return array_values(
			array_filter(
				$this->legs_of( $job ),
				static function ( array $leg ) use ( $tests ): bool {
					foreach ( $tests as $key => $value ) {
						if ( ( $leg[ $key ] ?? null ) !== $value ) {
							return false;
						}
					}

					return true;
				}
			)
		);
	}

	/**
	 * A job with a matrix of three legs and the steps it is given. The pair
	 * 7.0 / 10.9 is not a leg of it, so that a condition can name a pair of values
	 * that no leg is.
	 */
	private function multisite_job( string $steps ): string {
		return "    strategy:\n      matrix:\n        include:\n          - { wp: '7.1', wc: '11.0', php: '8.4' }\n          - { wp: '7.1', wc: '10.9', php: '8.5' }\n          - { wp: '7.0', wc: '11.0', php: '8.5' }\n    steps:\n$steps";
	}

	/**
	 * The states of `intl` that the unit job runs a PHP with, in the order of its
	 * legs.
	 *
	 * @return array<int, bool>
	 */
	private function intl_states_on( string $job, string $php ): array {
		$states = array();
		foreach ( $this->legs_of( $job ) as $leg ) {
			if ( ( $leg['php'] ?? null ) === $php && is_bool( $leg['intl'] ?? null ) ) {
				$states[] = $leg['intl'];
			}
		}

		return $states;
	}

	/**
	 * The PHP of each leg that runs a WordPress and a WooCommerce.
	 *
	 * @return array<int, string>
	 */
	private function php_of_leg( string $job, string $wp, string $wc ): array {
		$versions = array();
		foreach ( $this->legs_of( $job ) as $leg ) {
			if ( ( $leg['wp'] ?? null ) === $wp && ( $leg['wc'] ?? null ) === $wc && is_string( $leg['php'] ?? null ) ) {
				$versions[] = $leg['php'];
			}
		}

		return $versions;
	}

	/**
	 * The pairs of `php: '8.6', experimental: true`: a quoted string, or true or
	 * false. Anything else fails the test, so that an entry in a shape this reader
	 * does not know is not read wrongly.
	 *
	 * @return array<string, string|bool>
	 */
	private function flow_mapping( string $text ): array {
		$pairs = array();
		foreach ( explode( ',', $text ) as $pair ) {
			$this->assertSame( 1, preg_match( "/^\s*(\w+): (?:'([^']*)'|(true|false))\s*\$/", $pair, $found ), "A pair of a matrix entry that this test cannot read: $pair" );

			$pairs[ $found[1] ] = isset( $found[3] ) ? 'true' === $found[3] : $found[2];
		}

		return $pairs;
	}

	/**
	 * What the plugin declares: the value of a header line of the plugin file or of
	 * readme.txt.
	 */
	private function declared( string $file, string $name ): string {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- The plugin's own file.
		$text = file_get_contents( dirname( __DIR__, 2 ) . '/' . $file );
		$this->assertIsString( $text, "$file cannot be read." );
		$this->assertSame( 1, preg_match( '/^(?: \* )?' . preg_quote( $name, '/' ) . ':[ \t]*(\S+)/m', $text, $found ), "$file has no $name." );

		return $found[1];
	}

	/**
	 * The text of one job of a workflow, from its key to the next job.
	 */
	private function job( string $id, string $file = 'ci.yml' ): string {
		$this->assertSame( 1, preg_match( '/^  ' . preg_quote( $id, '/' ) . ':\R(.*?)(?=^  [\w-]+:\R|\z)/ms', $this->workflow( $file ), $found ), "$file has no job $id." );

		return $found[1];
	}

	/**
	 * Makes the tree the version step reads: the plugin file, package.json,
	 * readme.txt and a block.json for each of the blocks.
	 *
	 * @param array<string, string> $blocks  The version of each block, by name.
	 * @param string                $package The version of package.json, where it differs.
	 */
	private function tree( string $version, array $blocks, string $package = '' ): void {
		$this->dir = sys_get_temp_dir() . '/arkid-ci-' . bin2hex( random_bytes( 6 ) );

		$files = array(
			'arkid-catalogue-link.php' => "<?php\n/**\n * Plugin Name: Test\n * Version: $version\n */\nconst ARKID_CATALOGUE_LINK_VERSION  = '$version';\n",
			'package.json'             => '{"version":"' . ( '' !== $package ? $package : $version ) . '"}',
			'readme.txt'               => "=== Test ===\nStable tag: $version\n",
		);
		foreach ( $blocks as $name => $block_version ) {
			$files[ "src/blocks/$name/block.json" ] = '{"version":"' . $block_version . '"}';
		}

		foreach ( $files as $path => $contents ) {
			// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_mkdir, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A scratch directory of the test.
			if ( ! is_dir( dirname( "$this->dir/$path" ) ) ) {
				mkdir( dirname( "$this->dir/$path" ), 0700, true );
			}
			file_put_contents( "$this->dir/$path", $contents );
			// phpcs:enable WordPress.WP.AlternativeFunctions.file_system_operations_mkdir, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
	}

	/**
	 * Runs the script of one step of ci.yml in the tree.
	 *
	 * @return array{status: int, output: string}
	 */
	private function run_step( string $name ): array {
		$this->assertNotSame( '', $this->dir, 'The test has to make its tree first.' );

		$matched = preg_match( '/^( +)- name: ' . preg_quote( $name, '/' ) . '\R\1  run: \|\R((?:(?:\1    .*)?\R)+)/m', $this->workflow(), $found );
		$this->assertSame( 1, $matched, "ci.yml has no step named $name that runs a script." );
		$script = (string) preg_replace( '/^' . $found[1] . '    /m', '', $found[2] );

		$result = $this->bash( $script, $this->dir );
		if ( null === $result ) {
			$this->without_tools();
		}

		return $result;
	}

	/**
	 * How a test ends that has no tool to run its script with: a skip is also an
	 * assertion failure to PHPUnit, so the skip is caught first.
	 */
	private function ending_without_tools(): string {
		try {
			$this->without_tools();
		} catch ( SkippedTest ) {
			return 'skipped';
		} catch ( AssertionFailedError ) {
			return 'failed';
		}
	}

	/**
	 * Sets CI for the test, or removes it.
	 *
	 * @param string|false|null $value Null or false to remove it.
	 */
	private function set_ci( string|false|null $value ): void {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv -- The environment of the test, put back after it.
		putenv( is_string( $value ) ? "CI=$value" : 'CI' );
	}

	/**
	 * Ends a test that cannot run its script because bash or node is missing.
	 *
	 * A machine without them skips, and runs the rest of the suite. CI sets CI and
	 * its runners have both, so there a missing one is a fault of the runner, which
	 * is told and not skipped.
	 */
	private function without_tools(): never {
		$message = 'This test needs bash and node, which the runners of CI have.';
		if ( in_array( getenv( 'CI' ), array( 'true', '1' ), true ) ) {
			$this->fail( $message );
		}

		$this->markTestSkipped( $message );
	}

	/**
	 * @return array{status: int, output: string}|null Null where there is no bash with node.
	 */
	private function bash( string $script, string $dir ): ?array {
		if ( ! function_exists( 'proc_open' ) ) {
			return null;
		}

		$run = static function ( string $command, string $cwd ): ?array {
			$process = proc_open( // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_open -- A test runs the script of the workflow, with a list and not a shell command line.
				array( 'bash', '-c', $command ),
				array(
					1 => array( 'pipe', 'w' ),
					2 => array( 'redirect', 1 ),
				),
				$pipes,
				$cwd
			);
			if ( ! is_resource( $process ) ) {
				return null;
			}

			$output = (string) stream_get_contents( $pipes[1] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_stream_get_contents -- A pipe of a process, not a file or a URL.
			fclose( $pipes[1] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- A pipe of a process.

			return array(
				'status' => proc_close( $process ),
				'output' => $output,
			);
		};

		$probe = $run( 'command -v node', $dir );
		if ( null === $probe || 0 !== $probe['status'] ) {
			return null;
		}

		return $run( $script, $dir );
	}

	private function workflow( string $file = 'ci.yml' ): string {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- The plugin's own file.
		$text = file_get_contents( dirname( __DIR__, 2 ) . '/.github/workflows/' . $file );
		$this->assertIsString( $text, "$file cannot be read." );

		return $text;
	}

	private function remove( string $path ): void {
		if ( is_dir( $path ) ) {
			foreach ( (array) scandir( $path ) as $entry ) {
				if ( '.' !== $entry && '..' !== $entry ) {
					$this->remove( "$path/$entry" );
				}
			}
			rmdir( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- The scratch directory of the test.
		} elseif ( file_exists( $path ) ) {
			unlink( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- The scratch directory of the test.
		}
	}
}
