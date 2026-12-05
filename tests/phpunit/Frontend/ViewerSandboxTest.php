<?php
/**
 * The sandbox of the frames that show the viewer: one list in PHP and one in the
 * scripts, and no other file that lists a token.
 *
 * The owner's list is the six tokens ARkid sets on its own embed code. The
 * storefront builds a frame in PHP (`IframeFactory`) and in a script (the dialog),
 * and wp-admin builds two in scripts (the preview and the preview of "Edit look").
 * `src/storefront` is a bundle of its own, so a script cannot read the PHP
 * constant: this test fails when the two lists differ, or when a file lists the
 * tokens itself.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Tests\Frontend;

use Arkid\CatalogueLink\Frontend\IframeFactory;
use PHPUnit\Framework\TestCase;

final class ViewerSandboxTest extends TestCase {

	/**
	 * Every keyword of the HTML `sandbox` attribute.
	 */
	private const KEYWORD = '/(?<![\w-])allow-(?:same-origin|scripts|forms|popups(?:-to-escape-sandbox)?|top-navigation(?:-by-user-activation|-to-custom-protocols)?|downloads|modals|orientation-lock|pointer-lock|presentation|storage-access-by-user-activation)(?![\w-])/';

	/**
	 * What the owner decided, in his order.
	 *
	 * @var array<int, string>
	 */
	private const SIX = array(
		'allow-same-origin',
		'allow-scripts',
		'allow-top-navigation-by-user-activation',
		'allow-downloads',
		'allow-popups',
		'allow-popups-to-escape-sandbox',
	);

	private static function read( string $path ): string {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- The plugin's own file.
		$source = file_get_contents( dirname( __DIR__, 3 ) . '/' . $path );
		self::assertIsString( $source, $path . ' cannot be read.' );

		return $source;
	}

	/**
	 * The files of a directory of the plugin with an extension, below the root of
	 * the plugin, sorted. The tests of the scripts are left out.
	 *
	 * @return array<int, string>
	 */
	private static function sources( string $directory, string $extension ): array {
		$root  = dirname( __DIR__, 3 );
		$paths = array();

		$files = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $root . '/' . $directory, \FilesystemIterator::SKIP_DOTS ) );
		foreach ( $files as $file ) {
			$path = substr( $file->getPathname(), strlen( $root ) + 1 );
			if ( $file->getExtension() === $extension && ! str_contains( $path, '/test/' ) ) {
				$paths[] = $path;
			}
		}
		sort( $paths );

		return $paths;
	}

	public function test_the_sandbox_is_the_six_tokens_of_arkid_in_order(): void {
		$this->assertSame( self::SIX, explode( ' ', IframeFactory::SANDBOX ) );
	}

	public function test_the_scripts_hold_the_same_list(): void {
		$this->assertSame(
			1,
			preg_match( "/export const VIEWER_SANDBOX =\s*'([^']*)';/", self::read( 'src/shared/viewer-sandbox.js' ), $constant ),
			'The scripts have no VIEWER_SANDBOX.'
		);
		$this->assertSame( IframeFactory::SANDBOX, $constant[1], 'The sandbox of the scripts is not the one of PHP.' );
	}

	/**
	 * A frame with a list of its own is how the lists drift apart: the markup of
	 * a frame, a script or a template takes the constant, never the tokens.
	 */
	public function test_no_other_file_lists_a_token(): void {
		$listing = array();
		foreach ( array_merge( self::sources( 'includes', 'php' ), self::sources( 'src', 'js' ) ) as $path ) {
			if ( 1 === preg_match( self::KEYWORD, self::read( $path ) ) ) {
				$listing[] = $path;
			}
		}

		$this->assertSame(
			array( 'includes/Frontend/IframeFactory.php', 'src/shared/viewer-sandbox.js' ),
			$listing,
			'A file lists the tokens of the sandbox itself.'
		);
	}

	/**
	 * A new frame has to be added here, with its sandbox from the one list.
	 */
	public function test_every_frame_takes_its_sandbox_from_the_one_list(): void {
		$php = array();
		foreach ( self::sources( 'includes', 'php' ) as $path ) {
			if ( str_contains( self::read( $path ), '<iframe' ) ) {
				$php[] = $path;
			}
		}
		$this->assertSame( array( 'includes/Frontend/IframeFactory.php' ), $php, 'A file builds a frame that this test does not know.' );

		$scripts = array();
		foreach ( self::sources( 'src', 'js' ) as $path ) {
			$source = self::read( $path );
			if ( str_contains( $source, "createElement('iframe')" ) || str_contains( $source, '<iframe' ) ) {
				$scripts[] = $path;
				$this->assertSame(
					1,
					preg_match( '/(?<![\w])(?:VIEWER_SANDBOX|viewerSandbox\()/', $source ),
					$path . ' builds a frame without the sandbox of the one list.'
				);
			}
		}
		$this->assertSame(
			array( 'src/admin/look/LookPreview.js', 'src/admin/preview-dialog.js', 'src/storefront/index.js' ),
			$scripts,
			'A script builds a frame that this test does not know.'
		);
	}

	/**
	 * The dialog of the storefront is printed by PHP, and its host carries the
	 * list a host may narrow.
	 */
	public function test_the_dialog_of_the_storefront_hands_the_list_to_its_script(): void {
		$modal = self::read( 'includes/Frontend/Modal.php' );

		$this->assertStringContainsString( 'data-iframe-sandbox="<?php echo esc_attr( IframeFactory::SANDBOX ); ?>"', $modal );
		$this->assertSame( 0, preg_match( self::KEYWORD, $modal ), 'The dialog lists a token itself.' );
	}

	/**
	 * The developer documentation names the six tokens, each as a word of its own.
	 * The sentences for a reader of the readme and of the privacy text are held to
	 * the same constant by `PrivacyPolicyTest`.
	 */
	public function test_the_architecture_names_every_token(): void {
		$architecture = self::read( 'docs/architecture.md' );

		foreach ( explode( ' ', IframeFactory::SANDBOX ) as $token ) {
			$this->assertSame(
				1,
				preg_match( '/(?<![\w-])' . preg_quote( $token, '/' ) . '(?![\w-])/', $architecture ),
				'docs/architecture.md does not name ' . $token . '.'
			);
		}
		$this->assertSame( 1, preg_match( '/allow-forms/', $architecture ), 'docs/architecture.md should say that allow-forms is not given.' );
	}
}
