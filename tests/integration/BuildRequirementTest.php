<?php
/**
 * What a test that needs the build does where there is none.
 *
 * The enqueue and the block registration are checked against the files that
 * `npm run build` makes. Where the plugin was not built the test skips, so a
 * checkout without Node can run the suite; where the run says it must have been
 * built (CI), a missing file fails the test, so a step that stopped building does
 * not turn them into skips that nobody reads.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Tests\Integration;

use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\SkippedTest;

final class BuildRequirementTest extends TestCase {

	/**
	 * What the environment said before the test.
	 *
	 * @var string|false
	 */
	private $required;

	public function set_up(): void {
		parent::set_up();

		$this->required = getenv( 'ARKID_REQUIRE_BUILD' );
	}

	public function tear_down(): void {
		putenv( false === $this->required ? 'ARKID_REQUIRE_BUILD' : 'ARKID_REQUIRE_BUILD=' . $this->required );

		parent::tear_down();
	}

	public function test_a_missing_build_skips_the_test_where_the_build_is_not_required(): void {
		putenv( 'ARKID_REQUIRE_BUILD' );

		$this->assertSame( 'skipped', $this->outcome( 'build/not-made.asset.php' ) );
	}

	public function test_a_missing_build_fails_the_test_where_the_build_is_required(): void {
		putenv( 'ARKID_REQUIRE_BUILD=1' );

		$this->assertSame( 'failed', $this->outcome( 'build/not-made.asset.php' ) );
	}

	public function test_one_missing_file_among_those_that_are_there_is_enough(): void {
		putenv( 'ARKID_REQUIRE_BUILD=1' );

		$this->assertSame( 'failed', $this->outcome( 'arkid-catalogue-link.php', 'build/not-made.asset.php' ) );
	}

	public function test_files_that_are_there_let_the_test_go_on(): void {
		putenv( 'ARKID_REQUIRE_BUILD=1' );

		$this->assertSame( 'passed', $this->outcome( 'arkid-catalogue-link.php', 'readme.txt' ) );
	}

	/**
	 * How `require_build()` ends the test: a skip is also an assertion failure to
	 * PHPUnit, so the skip is caught first.
	 */
	private function outcome( string ...$files ): string {
		try {
			$this->require_build( ...$files );
		} catch ( SkippedTest $e ) {
			return 'skipped';
		} catch ( AssertionFailedError $e ) {
			return 'failed';
		}

		return 'passed';
	}
}
