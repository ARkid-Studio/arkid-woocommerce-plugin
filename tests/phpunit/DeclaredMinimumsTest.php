<?php
/**
 * The minimum versions the plugin declares, held to each other.
 *
 * The minimum of PHP, WordPress and WooCommerce is written in the header of the
 * plugin file, in readme.txt, in a constant, and, for PHP, in composer.json and in
 * the configuration of the tools. A minimum that was raised in some of them and
 * not in the others is either a claim the code does not keep or a check that
 * holds the code to the old one, and nothing else tells. The header of the plugin
 * file is what the others are held to.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Tests;

use PHPUnit\Framework\TestCase;

final class DeclaredMinimumsTest extends TestCase {

	public function test_the_minimum_php_is_the_same_wherever_it_is_stated(): void {
		$php = $this->header( 'arkid-catalogue-link.php', 'Requires PHP' );

		$this->assertMatchesRegularExpression( '/^\d+\.\d+$/', $php, 'The header of the plugin file has no minimum PHP.' );
		$this->assertSame( $php, $this->header( 'readme.txt', 'Requires PHP' ), 'readme.txt' );
		$this->assertSame( $php, $this->constant( 'ARKID_CATALOGUE_LINK_MIN_PHP' ), 'ARKID_CATALOGUE_LINK_MIN_PHP' );

		$composer = $this->json( 'composer.json' );
		$this->assertSame( ">=$php", $composer['require']['php'] ?? null, 'composer.json: require.php' );
		$this->assertSame( $php, $composer['config']['platform']['php'] ?? null, 'composer.json: config.platform.php, which the lock and PHPStan resolve for' );

		$this->assertSame( "$php-", $this->phpcs_config( 'testVersion' ), 'phpcs.xml.dist: testVersion, which PHPCompatibilityWP checks the code against' );
		$this->assertSame( $php, $this->json( '.wp-env.json' )['phpVersion'] ?? null, '.wp-env.json: phpVersion' );
		$this->assertStringContainsString( "| PHP | $php |", $this->read( 'README.md' ), 'README.md: the requirements table' );
	}

	/**
	 * PHPStan analyses for the PHP version of `config.platform.php` unless
	 * `phpVersion` is set, so a value in phpstan.neon.dist would be a second place
	 * for the minimum, which nothing holds to the first.
	 */
	public function test_phpstan_takes_its_php_version_from_composer_json(): void {
		$this->assertStringNotContainsString( 'phpVersion', $this->read( 'phpstan.neon.dist' ) );
	}

	public function test_the_minimum_woocommerce_is_the_same_wherever_it_is_stated(): void {
		$woocommerce = $this->header( 'arkid-catalogue-link.php', 'WC requires at least' );

		$this->assertMatchesRegularExpression( '/^\d+\.\d+$/', $woocommerce, 'The header of the plugin file has no minimum WooCommerce.' );
		$this->assertSame( $woocommerce, $this->header( 'readme.txt', 'WC requires at least' ), 'readme.txt' );
		$this->assertSame( $woocommerce, $this->constant( 'ARKID_CATALOGUE_LINK_MIN_WC' ), 'ARKID_CATALOGUE_LINK_MIN_WC' );
		$this->assertStringContainsString( "| WooCommerce | $woocommerce |", $this->read( 'README.md' ), 'README.md: the requirements table' );
	}

	public function test_the_minimum_wordpress_is_the_same_wherever_it_is_stated(): void {
		$wordpress = $this->header( 'arkid-catalogue-link.php', 'Requires at least' );

		$this->assertMatchesRegularExpression( '/^\d+\.\d+$/', $wordpress, 'The header of the plugin file has no minimum WordPress.' );
		$this->assertSame( $wordpress, $this->header( 'readme.txt', 'Requires at least' ), 'readme.txt' );
		$this->assertSame( $wordpress, $this->constant( 'ARKID_CATALOGUE_LINK_MIN_WP' ), 'ARKID_CATALOGUE_LINK_MIN_WP' );
		$this->assertSame( $wordpress, $this->phpcs_config( 'minimum_supported_wp_version' ), 'phpcs.xml.dist: minimum_supported_wp_version' );
		$this->assertStringContainsString( "| WordPress | $wordpress |", $this->read( 'README.md' ), 'README.md: the requirements table' );
	}

	/**
	 * The value of a line of a header: ` * Name: value` in the plugin file, and
	 * `Name: value` in readme.txt.
	 */
	private function header( string $file, string $name ): string {
		$found = preg_match( '/^(?: \* )?' . preg_quote( $name, '/' ) . ':[ \t]*(\S+)/m', $this->read( $file ), $match );

		$this->assertSame( 1, $found, "$file has no $name." );

		return $match[1];
	}

	private function constant( string $name ): string {
		$found = preg_match( '/^const ' . preg_quote( $name, '/' ) . "\s*=\s*'([^']+)';/m", $this->read( 'arkid-catalogue-link.php' ), $match );

		$this->assertSame( 1, $found, "arkid-catalogue-link.php does not define $name." );

		return $match[1];
	}

	private function phpcs_config( string $name ): string {
		$found = preg_match( '/<config name="' . preg_quote( $name, '/' ) . '" value="([^"]+)"\/>/', $this->read( 'phpcs.xml.dist' ), $match );

		$this->assertSame( 1, $found, "phpcs.xml.dist does not set $name." );

		return $match[1];
	}

	/**
	 * @return array<string, mixed>
	 */
	private function json( string $file ): array {
		$data = json_decode( $this->read( $file ), true );

		$this->assertIsArray( $data, "$file is no JSON object." );

		return $data;
	}

	private function read( string $file ): string {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- The plugin's own file.
		$text = file_get_contents( dirname( __DIR__, 2 ) . '/' . $file );

		$this->assertIsString( $text, "$file cannot be read." );

		return $text;
	}
}
