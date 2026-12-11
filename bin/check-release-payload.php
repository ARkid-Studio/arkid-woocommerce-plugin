<?php
/**
 * Check a staged release payload before it is zipped.
 *
 *     php bin/check-release-payload.php <payload dir> <composer.lock>
 *
 * The payload is what merchants install and what WordPress.org reviews, so it
 * must hold what runs on a site and nothing else. WordPress.org's review turned
 * down a zip whose vendor/ held the dev tools (phpunit, php_codesniffer,
 * wp-coding-standards, phpcompatibility, php-parser): this fails the build on
 * that, and on anything else outside the list below, rather than trusting that
 * the step before it did its job.
 *
 * - The top of the payload holds the files and folders that
 *   bin/build-plugin-zip.sh stages, and nothing else.
 * - vendor/ holds Composer's autoloader and the packages composer.lock lists as
 *   `packages` (the plugin's runtime dependencies), and none of the
 *   `packages-dev`. Composer's own record of the install must say it was made
 *   without the dev packages.
 * - No folder of tests, of a VCS or of Node is anywhere in it.
 *
 * Exits 0 when the payload passes, 1 with the reasons when it does not.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

// phpcs:disable WordPress.WP.AlternativeFunctions -- A build script run by the PHP CLI, not by WordPress.
// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Writes to the terminal.

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

/** What bin/build-plugin-zip.sh stages, and so all the top of a payload may hold. */
const ARKID_PAYLOAD_TOP = array(
	'arkid-catalogue-link.php',
	'uninstall.php',
	'readme.txt',
	'license.txt',
	'composer.json',
	'assets',
	'build',
	'includes',
	'languages',
	'vendor',
);

/** Folder names that are not part of a release, wherever they are in the plugin's own files. */
const ARKID_PAYLOAD_FORBIDDEN_DIRS = array( '.git', '.github', 'node_modules', 'tests', 'test', 'bin', 'src', 'docs' );

/** Folder names that are not part of a release inside vendor/ either, where a runtime package may have a src/. */
const ARKID_PAYLOAD_FORBIDDEN_VENDOR_DIRS = array( '.git', '.github', 'node_modules' );

/**
 * The names of the packages of one section of composer.lock.
 *
 * @param array<string, mixed> $lock
 *
 * @return array<int, string>
 */
function arkid_payload_lock_names( array $lock, string $section ): array {
	$names = array();
	foreach ( is_array( $lock[ $section ] ?? null ) ? $lock[ $section ] : array() as $package ) {
		if ( is_array( $package ) && isset( $package['name'] ) && is_string( $package['name'] ) ) {
			$names[] = strtolower( $package['name'] );
		}
	}

	return $names;
}

/**
 * The problems of a payload; none when it may be zipped.
 *
 * @return array<int, string>
 */
function arkid_payload_problems( string $payload, string $lock_file ): array {
	if ( ! is_dir( $payload ) ) {
		return array( "$payload is not a directory." );
	}

	$lock = json_decode( (string) file_get_contents( $lock_file ), true );
	if ( ! is_array( $lock ) ) {
		return array( "$lock_file is not a Composer lock file." );
	}
	$runtime  = arkid_payload_lock_names( $lock, 'packages' );
	$dev_only = array_diff( arkid_payload_lock_names( $lock, 'packages-dev' ), $runtime );

	$problems = array();

	foreach ( array_diff( (array) scandir( $payload ), array( '.', '..' ) ) as $entry ) {
		if ( ! in_array( $entry, ARKID_PAYLOAD_TOP, true ) ) {
			$problems[] = "$entry is not part of a release.";
		}
	}
	foreach ( ARKID_PAYLOAD_TOP as $needed ) {
		if ( ! file_exists( "$payload/$needed" ) ) {
			$problems[] = "$needed is missing.";
		}
	}

	$vendor = "$payload/vendor";
	if ( is_dir( $vendor ) ) {
		$allowed = array( 'autoload.php', 'composer' );
		foreach ( $runtime as $name ) {
			$allowed[] = explode( '/', $name )[0];
		}
		foreach ( array_diff( (array) scandir( $vendor ), array( '.', '..' ) ) as $entry ) {
			if ( ! in_array( strtolower( (string) $entry ), $allowed, true ) ) {
				$problems[] = "vendor/$entry is not the autoloader or a runtime dependency.";
			}
		}
		foreach ( $dev_only as $name ) {
			if ( file_exists( "$vendor/$name" ) ) {
				$problems[] = "vendor/$name is a dev dependency.";
			}
		}
		$record    = "$vendor/composer/installed.json";
		$installed = is_file( $record ) ? json_decode( (string) file_get_contents( $record ), true ) : null;
		if ( ! is_array( $installed ) ) {
			$problems[] = 'vendor/composer/installed.json is missing: vendor/ was not made by composer install.';
		} else {
			if ( false !== ( $installed['dev'] ?? null ) ) {
				$problems[] = 'vendor/ was installed with the dev dependencies (installed.json "dev" is not false): run composer install --no-dev.';
			}
			if ( array() !== ( $installed['dev-package-names'] ?? array() ) ) {
				$problems[] = 'vendor/composer/installed.json names dev packages.';
			}
		}
	}

	$files = new RecursiveIteratorIterator(
		new RecursiveDirectoryIterator( $payload, FilesystemIterator::SKIP_DOTS ),
		RecursiveIteratorIterator::SELF_FIRST
	);
	foreach ( $files as $file ) {
		$relative  = substr( $file->getPathname(), strlen( $payload ) + 1 );
		$name      = $file->getFilename();
		$forbidden = str_starts_with( $relative, 'vendor/' ) ? ARKID_PAYLOAD_FORBIDDEN_VENDOR_DIRS : ARKID_PAYLOAD_FORBIDDEN_DIRS;
		if ( $file->isDir() && in_array( strtolower( $name ), $forbidden, true ) ) {
			$problems[] = "$relative/ is not part of a release.";
		}
		if ( $file->isFile() && ( str_starts_with( $name, 'phpunit.xml' ) || '.DS_Store' === $name || str_ends_with( $name, '.zip' ) ) ) {
			$problems[] = "$relative is not part of a release.";
		}
	}

	return array_values( array_unique( $problems ) );
}

if ( 3 !== $argc ) {
	fwrite( STDERR, "Usage: php bin/check-release-payload.php <payload dir> <composer.lock>\n" );
	exit( 1 );
}

$arkid_problems = arkid_payload_problems( rtrim( $argv[1], '/' ), $argv[2] );
if ( array() !== $arkid_problems ) {
	fwrite( STDERR, "[plugin-zip] The release payload is not what merchants may get:\n  - " . implode( "\n  - ", $arkid_problems ) . "\n" );
	exit( 1 );
}

echo "[plugin-zip] Payload checked: no dev dependencies, tests or tooling.\n";
