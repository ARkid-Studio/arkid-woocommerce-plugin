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
 * which read the three workflows that run on pull requests or on the default branch.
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
		);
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
	 * Whether the env of the job, which every step of it has, sets the variable to
	 * 1, and no other place in the job sets it again.
	 */
	private function requires_the_build( string $job ): bool {
		$in_the_env_of_the_job = 1 === preg_match( "/^    env:\R(?:(?:      .*)?\R)*?      ARKID_REQUIRE_BUILD: '1'\R/m", $job );
		$set_once              = 1 === preg_match_all( '/^\s*ARKID_REQUIRE_BUILD:/m', $job );

		return $in_the_env_of_the_job && $set_once;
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
