<?php
/**
 * The check of the release payload, bin/check-release-payload.php.
 *
 * WordPress.org's review turned down a zip whose vendor/ held the dev tools:
 * phpunit, php_codesniffer, wp-coding-standards, phpcompatibility and
 * php-parser. The release script runs the check on the folder it is about to
 * zip, and these tests run it on small payloads of their own, one as the script
 * stages it and the others with what the review found, or something like it.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Tests;

use PHPUnit\Framework\TestCase;

final class ReleasePayloadTest extends TestCase {

	private const SCRIPT = __DIR__ . '/../../bin/check-release-payload.php';

	private const LOCK = __DIR__ . '/../../composer.lock';

	/**
	 * The scratch directory of the test, which holds the payload.
	 *
	 * @var string
	 */
	private string $dir = '';

	protected function setUp(): void {
		parent::setUp();

		if ( '' === PHP_BINARY || ! function_exists( 'proc_open' ) ) {
			$this->markTestSkipped( 'There is no PHP binary to run, or this PHP may not start one.' );
		}

		$this->dir = sys_get_temp_dir() . '/arkid-payload-' . bin2hex( random_bytes( 6 ) );
		$this->payload();
	}

	protected function tearDown(): void {
		if ( '' !== $this->dir && is_dir( $this->dir ) ) {
			$files = new \RecursiveIteratorIterator(
				new \RecursiveDirectoryIterator( $this->dir, \FilesystemIterator::SKIP_DOTS ),
				\RecursiveIteratorIterator::CHILD_FIRST
			);
			// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_rmdir, WordPress.WP.AlternativeFunctions.unlink_unlink -- A scratch directory of the test.
			foreach ( $files as $file ) {
				$file->isDir() ? rmdir( $file->getPathname() ) : unlink( $file->getPathname() );
			}
			rmdir( $this->dir );
			// phpcs:enable WordPress.WP.AlternativeFunctions.file_system_operations_rmdir, WordPress.WP.AlternativeFunctions.unlink_unlink
		}

		parent::tearDown();
	}

	public function test_a_payload_as_the_release_script_stages_it_passes(): void {
		[ $code, $output ] = $this->check();

		$this->assertSame( 0, $code, $output );
		$this->assertStringContainsString( 'Payload checked', $output );
	}

	/**
	 * @dataProvider dev_tools_the_review_found
	 */
	public function test_a_dev_dependency_in_vendor_fails_the_build( string $package ): void {
		$this->put( "vendor/$package/composer.json", '{}' );

		[ $code, $output ] = $this->check();

		$this->assertSame( 1, $code );
		$this->assertStringContainsString( "vendor/$package is a dev dependency.", $output );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function dev_tools_the_review_found(): array {
		return array(
			'phpunit'             => array( 'phpunit/phpunit' ),
			'php_codesniffer'     => array( 'squizlabs/php_codesniffer' ),
			'wpcs'                => array( 'wp-coding-standards/wpcs' ),
			'phpcompatibility'    => array( 'phpcompatibility/php-compatibility' ),
			'php-parser'          => array( 'nikic/php-parser' ),
			'the phpstan plugin'  => array( 'szepeviktor/phpstan-wordpress' ),
			'the QIT command'     => array( 'woocommerce/qit-cli' ),
			'the WordPress stubs' => array( 'php-stubs/wordpress-stubs' ),
		);
	}

	public function test_a_folder_in_vendor_that_no_runtime_dependency_has_fails_the_build(): void {
		$this->put( 'vendor/bin/phpunit', '' );

		[ $code, $output ] = $this->check();

		$this->assertSame( 1, $code );
		$this->assertStringContainsString( 'vendor/bin is not the autoloader or a runtime dependency.', $output );
	}

	/**
	 * Composer's own record says whether the dev packages were installed, even
	 * when their folders were taken out afterwards.
	 */
	public function test_a_vendor_installed_with_the_dev_dependencies_fails_the_build(): void {
		$this->put( 'vendor/composer/installed.json', '{"packages":[],"dev":true,"dev-package-names":["phpunit/phpunit"]}' );

		[ $code, $output ] = $this->check();

		$this->assertSame( 1, $code );
		$this->assertStringContainsString( 'installed with the dev dependencies', $output );
		$this->assertStringContainsString( 'names dev packages', $output );
	}

	public function test_a_vendor_that_composer_did_not_make_fails_the_build(): void {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- A scratch directory of the test.
		unlink( "$this->dir/vendor/composer/installed.json" );

		[ $code, $output ] = $this->check();

		$this->assertSame( 1, $code );
		$this->assertStringContainsString( 'installed.json is missing', $output );
	}

	/**
	 * @dataProvider files_that_are_not_part_of_a_release
	 */
	public function test_anything_else_fails_the_build( string $path, string $reason ): void {
		$this->put( $path, '' );

		[ $code, $output ] = $this->check();

		$this->assertSame( 1, $code );
		$this->assertStringContainsString( $reason, $output );
	}

	/**
	 * @return array<string, array{string, string}>
	 */
	public static function files_that_are_not_part_of_a_release(): array {
		return array(
			'the unit tests'       => array( 'tests/phpunit/OptionsTest.php', 'tests is not part of a release.' ),
			'the sources'          => array( 'src/index.js', 'src is not part of a release.' ),
			'node modules'         => array( 'node_modules/react/index.js', 'node_modules is not part of a release.' ),
			'the release scripts'  => array( 'bin/build-plugin-zip.sh', 'bin is not part of a release.' ),
			'a dev config'         => array( 'phpcs.xml.dist', 'phpcs.xml.dist is not part of a release.' ),
			'the lock file'        => array( 'composer.lock', 'composer.lock is not part of a release.' ),
			'tests deeper down'    => array( 'includes/Admin/tests/Fixture.php', 'includes/Admin/tests/ is not part of a release.' ),
			'a git folder in deps' => array( 'vendor/composer/.git/HEAD', 'vendor/composer/.git/ is not part of a release.' ),
			'a phpunit config'     => array( 'includes/phpunit.xml.dist', 'includes/phpunit.xml.dist is not part of a release.' ),
			'a zip'                => array( 'build/old.zip', 'build/old.zip is not part of a release.' ),
		);
	}

	public function test_a_payload_without_what_runs_on_a_site_fails_the_build(): void {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- A scratch directory of the test.
		unlink( "$this->dir/uninstall.php" );

		[ $code, $output ] = $this->check();

		$this->assertSame( 1, $code );
		$this->assertStringContainsString( 'uninstall.php is missing.', $output );
	}

	/**
	 * The release script runs the check on the folder it zips, after it is staged.
	 */
	public function test_the_release_script_checks_the_payload_before_it_zips_it(): void {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A file of this repository.
		$script = (string) file_get_contents( __DIR__ . '/../../bin/build-plugin-zip.sh' );

		$check = strpos( $script, 'bin/check-release-payload.php" "${PAYLOAD}"' );
		$zip   = strpos( $script, 'zip -qr' );
		$this->assertNotFalse( $check, 'the script runs the check on the payload' );
		$this->assertNotFalse( $zip );
		$this->assertLessThan( $zip, $check, 'and before it zips it' );
		$this->assertStringContainsString( '--no-dev', $script );
		$this->assertDoesNotMatchRegularExpression( '/cp -rp vendor/', $script, 'vendor/ is installed into the payload, never copied from the working tree' );
	}

	/**
	 * A payload as bin/build-plugin-zip.sh stages it, in small.
	 */
	private function payload(): void {
		foreach ( array( 'arkid-catalogue-link.php', 'uninstall.php', 'readme.txt', 'license.txt', 'composer.json' ) as $file ) {
			$this->put( $file, '' );
		}
		$this->put( 'assets/arkid-icon.svg', '<svg/>' );
		$this->put( 'build/index.js', '' );
		$this->put( 'includes/Plugin.php', '<?php' );
		$this->put( 'languages/arkid-catalogue-link.pot', '' );
		$this->put( 'vendor/autoload.php', '<?php' );
		$this->put( 'vendor/composer/autoload_real.php', '<?php' );
		$this->put( 'vendor/composer/installed.json', '{"packages":[],"dev":false,"dev-package-names":[]}' );
	}

	private function put( string $path, string $contents ): void {
		// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_mkdir, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A scratch directory of the test.
		if ( ! is_dir( dirname( "$this->dir/$path" ) ) ) {
			mkdir( dirname( "$this->dir/$path" ), 0700, true );
		}
		file_put_contents( "$this->dir/$path", $contents );
		// phpcs:enable WordPress.WP.AlternativeFunctions.file_system_operations_mkdir, WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
	}

	/**
	 * Runs the check on the payload.
	 *
	 * @return array{0: int, 1: string} The exit code, and what it printed.
	 */
	private function check(): array {
		$process = proc_open( // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_open -- A test starts the PHP it runs in, with a list and not a shell command.
			array( PHP_BINARY, self::SCRIPT, $this->dir, self::LOCK ),
			array(
				1 => array( 'pipe', 'w' ),
				2 => array( 'pipe', 'w' ),
			),
			$pipes
		);
		$this->assertIsResource( $process );

		// phpcs:disable WordPress.WP.AlternativeFunctions.file_get_contents_stream_get_contents -- Pipes of a process, not files or URLs.
		$output = (string) stream_get_contents( $pipes[1] ) . (string) stream_get_contents( $pipes[2] );
		// phpcs:enable WordPress.WP.AlternativeFunctions.file_get_contents_stream_get_contents
		fclose( $pipes[1] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Pipes of a process.
		fclose( $pipes[2] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Pipes of a process.

		return array( proc_close( $process ), $output );
	}
}
