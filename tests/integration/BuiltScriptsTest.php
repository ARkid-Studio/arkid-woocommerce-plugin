<?php
/**
 * The scripts that `npm run build` makes, against the WordPress they run in.
 *
 * Each `*.asset.php` lists the script handles its bundle needs. The build turns
 * the `@wordpress/*` imports into those handles, so which handles a bundle names
 * depends on the build tools, and a handle that this WordPress does not register
 * keeps the script from loading: the build is green and the block editor is
 * blank. The check runs on every WordPress the suite runs on.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Tests\Integration;

final class BuiltScriptsTest extends TestCase {

	/**
	 * The bundles the plugin loads. Any other `*.asset.php` in the build is
	 * checked too.
	 */
	private const BUNDLES = array(
		'build/index.asset.php',
		'build/admin-look.asset.php',
		'build/storefront.asset.php',
		'build/blocks/embed/index.asset.php',
		'build/blocks/product-viewer/index.asset.php',
	);

	public function test_every_script_a_bundle_needs_is_registered_by_wordpress(): void {
		$this->require_build( ...self::BUNDLES );

		$checked = 0;
		foreach ( $this->asset_files() as $file ) {
			$asset = require ARKID_CATALOGUE_LINK_PATH . $file;
			$this->assertIsArray( $asset['dependencies'], $file . ' lists no dependencies.' );

			foreach ( $asset['dependencies'] as $handle ) {
				$this->assertTrue(
					wp_script_is( $handle, 'registered' ),
					sprintf(
						'%1$s needs the script "%2$s", which WordPress %3$s does not register. See "Deliberate pins" in CONTRIBUTING.md.',
						$file,
						$handle,
						get_bloginfo( 'version' )
					)
				);
				++$checked;
			}
		}

		$this->assertGreaterThan( 0, $checked, 'No bundle names a dependency, so the check looked at nothing.' );
	}

	/**
	 * @return list<string> Paths from the plugin directory, such as `build/index.asset.php`.
	 */
	private function asset_files(): array {
		$files    = array();
		$build    = ARKID_CATALOGUE_LINK_PATH . 'build';
		$iterator = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $build, \FilesystemIterator::SKIP_DOTS ) );

		foreach ( $iterator as $file ) {
			if ( str_ends_with( $file->getFilename(), '.asset.php' ) ) {
				$files[] = substr( $file->getPathname(), strlen( ARKID_CATALOGUE_LINK_PATH ) );
			}
		}
		sort( $files );

		return $files;
	}
}
