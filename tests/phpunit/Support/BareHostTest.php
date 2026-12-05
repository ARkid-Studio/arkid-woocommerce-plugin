<?php

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Tests\Support;

use PHPUnit\Framework\TestCase;

/**
 * PHPUnit cannot run without mbstring, so the matcher on a host that has neither
 * mbstring nor intl runs in a process of its own: `php -n` loads no extension.
 * `NameMatcherTest` and `TextTest` hold the tables to the same answers in this
 * process; this is the one that does without the extensions for real.
 *
 * A PHP that has mbstring built in cannot be stripped of it, as the official
 * Docker images are, and then there is nothing to run.
 */
final class BareHostTest extends TestCase {

	public function test_the_matcher_gives_the_vectors_on_a_php_without_mbstring_and_intl(): void {
		if ( '' === PHP_BINARY || ! function_exists( 'proc_open' ) ) {
			$this->markTestSkipped( 'There is no PHP binary to run, or this PHP may not start one.' );
		}

		$process = proc_open( // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_open -- A test starts the PHP it runs in, with a list and not a shell command.
			array( PHP_BINARY, '-n', __DIR__ . '/bare-host.php' ),
			array(
				1 => array( 'pipe', 'w' ),
				2 => array( 'pipe', 'w' ),
			),
			$pipes
		);
		$this->assertIsResource( $process );

		// phpcs:disable WordPress.WP.AlternativeFunctions.file_get_contents_stream_get_contents -- Pipes of a process, not files or URLs.
		$output = (string) stream_get_contents( $pipes[1] );
		$errors = (string) stream_get_contents( $pipes[2] );
		// phpcs:enable WordPress.WP.AlternativeFunctions.file_get_contents_stream_get_contents
		fclose( $pipes[1] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Pipes of a process.
		fclose( $pipes[2] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Pipes of a process.
		proc_close( $process );

		$this->assertSame( '', $errors, 'the process printed errors' );
		/** @var array{mbstring: bool, intl: bool, checked: int, wrong: array<int, string>}|null $report */
		$report = json_decode( $output, true );
		$this->assertIsArray( $report, 'the process printed ' . $output );

		if ( $report['mbstring'] || $report['intl'] ) {
			$this->markTestSkipped( 'This PHP has mbstring or intl built in; `php -n` cannot remove them.' );
		}

		$this->assertGreaterThan( 100, $report['checked'], 'the vectors were read' );
		$this->assertSame( array(), $report['wrong'], 'vectors that a host without mbstring and intl scored differently from the Shopify matcher' );
	}
}
