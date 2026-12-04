<?php
/**
 * Which addresses may be sent to ARkid as the page of a viewer.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Tests\Cron;

use Arkid\CatalogueLink\Cron\FillEmbedderUrl;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/Frontend/wp-parse-url-stub.php';

final class FillEmbedderUrlTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\when( 'wp_parse_url' )->alias(
			static fn( string $url, int $component = -1 ) => wp_parse_url_stub( $url, $component )
		);
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * Each address after the scheme, so that every one is tried with `http` and `https`.
	 *
	 * @param array<int, string> $rests
	 *
	 * @return array<string, array{0: string}>
	 */
	private static function with_both_schemes( array $rests ): array {
		$cases = array();
		foreach ( array( 'http', 'https' ) as $scheme ) {
			foreach ( $rests as $rest ) {
				$cases[ $scheme . '://' . $rest ] = array( $scheme . '://' . $rest );
			}
		}

		return $cases;
	}

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function addresses_that_are_sent(): array {
		return self::with_both_schemes(
			array(
				'example.com/product/chair/',
				'example.com',
				'example.com/?product=chair',
				'Shop.Example.co.uk/shop/chair/?x=1&y=2#top',
				'bücher.example/produkt/stuhl/',
				// The word is in the name or the path, not the host.
				'localhost.example.com/p/',
				'mylocalhost.com/p/',
				'127.example.com/p/',
				'example.com/localhost/',
				'example.com/127.0.0.1/',
				// A colon, an at sign or an address after the host is not a port or a user name.
				'example.com/p:80/',
				'example.com/p@localhost/',
				'example.com/?next=http://localhost:8080/',
				'example.com/#x:80',
				// Close to loopback, and not.
				'126.255.255.255/p/',
				'128.0.0.1/p/',
				'203.0.113.9/p/',
				'[2001:db8::1]/p/',
				'[::2]/p/',
				'[::ffff:128.0.0.1]/p/',
			)
		);
	}

	/**
	 * @dataProvider addresses_that_are_sent
	 */
	public function test_an_address_that_others_can_open_is_sent( string $url ): void {
		$this->assertTrue( FillEmbedderUrl::is_sendable( $url ) );
	}

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function addresses_on_this_machine(): array {
		return self::with_both_schemes(
			array(
				'localhost/p/',
				'localhost',
				'localhost?x=1',
				'LOCALHOST/p/',
				'LocalHost/p/',
				'localhost./p/',
				'shop.localhost/p/',
				'Shop.LOCALHOST/p/',
				'a.b.localhost/p/',
				'127.0.0.1/p/',
				'127.0.0.1',
				'127.0.0.2/p/',
				'127.1.2.3/p/',
				'127.255.255.255/p/',
				'[::1]/p/',
				'[::1]',
				'[0:0:0:0:0:0:0:1]/p/',
				'[0000:0000:0000:0000:0000:0000:0000:0001]/p/',
				'[::ffff:127.0.0.1]/p/',
				'[::ffff:7f01:203]/p/',
			)
		);
	}

	/**
	 * @dataProvider addresses_on_this_machine
	 */
	public function test_an_address_on_this_machine_is_not_sent( string $url ): void {
		$this->assertFalse( FillEmbedderUrl::is_sendable( $url ) );
	}

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function addresses_with_a_port(): array {
		return self::with_both_schemes(
			array(
				'example.com:8443/p/',
				'example.com:8443',
				'example.com:443/p/',
				'example.com:80/p/',
				'example.com:80',
				'example.com:0/p/',
				'example.com:65535/p/',
				'example.com:99999/p/',
				// An empty port is a port that is there.
				'example.com:/p/',
				'example.com:?x=1',
				'sub.example.com:8080/p/?x=1',
				'203.0.113.9:8080/p/',
				'[2001:db8::1]:8443/p/',
				'[2001:db8::1]:443/p/',
				'localhost:8888/p/',
				'127.0.0.1:8080/p/',
				'[::1]:8080/p/',
			)
		);
	}

	/**
	 * @dataProvider addresses_with_a_port
	 */
	public function test_an_address_with_a_port_is_not_sent_whatever_the_port( string $url ): void {
		$this->assertFalse( FillEmbedderUrl::is_sendable( $url ) );
	}

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function addresses_with_a_user_name(): array {
		return self::with_both_schemes(
			array(
				'user:secret@example.com/p/',
				'user@example.com/p/',
				':secret@example.com/p/',
				'@example.com/p/',
				// The host is the one after the last at sign, which a browser also takes.
				'localhost@example.com/p/',
				'localhost:80@example.com/p/',
				'127.0.0.1@example.com/p/',
				'example.com@localhost/p/',
				'example.com:80@localhost/p/',
				'user:secret@localhost:8888/p/',
				// A browser reads the backslash as a slash, and this parser does not.
				'example.com\\@localhost/p/',
				'localhost\\@example.com/p/',
			)
		);
	}

	/**
	 * @dataProvider addresses_with_a_user_name
	 */
	public function test_an_address_with_a_user_name_or_password_is_not_sent( string $url ): void {
		$this->assertFalse( FillEmbedderUrl::is_sendable( $url ) );
	}

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function addresses_arkid_does_not_take(): array {
		return array(
			'ftp'                 => array( 'ftp://example.com/p/' ),
			'javascript'          => array( 'javascript:alert(1)' ),
			'data'                => array( 'data:text/html,x' ),
			'mailto'              => array( 'mailto:a@example.com' ),
			'protocol-relative'   => array( '//example.com/p/' ),
			'no scheme'           => array( 'example.com/p/' ),
			'a path'              => array( '/p/' ),
			'empty'               => array( '' ),
			'only the scheme'     => array( 'https://' ),
			'no host'             => array( 'https:///p/' ),
			'a query and no host' => array( 'https://?x=1' ),
			'a space in the host' => array( 'https://exa mple.com/' ),
			'a space in the path' => array( 'https://example.com/a b' ),
			'a line break'        => array( "https://example.com/\np" ),
			'511 characters'      => array( 'https://example.com/' . str_repeat( 'a', 491 ) ),
		);
	}

	/**
	 * @dataProvider addresses_arkid_does_not_take
	 */
	public function test_an_address_arkid_does_not_take_is_not_sent( string $url ): void {
		$this->assertFalse( FillEmbedderUrl::is_sendable( $url ) );
	}

	public function test_an_address_of_510_characters_is_sent(): void {
		$url = 'https://example.com/' . str_repeat( 'a', 490 );

		$this->assertSame( 510, strlen( $url ) );
		$this->assertTrue( FillEmbedderUrl::is_sendable( $url ) );
	}

	/**
	 * Private networks and the names `.test` and `.local` are not refused: the
	 * owner asked for localhost, loopback and a port, and nothing more. A shop on
	 * one of them still has to be a production site to send anything.
	 */
	public function test_private_networks_and_the_names_test_and_local_are_not_looked_at(): void {
		foreach ( array( 'http://shop.test/p/', 'http://shop.local/p/', 'http://10.0.0.5/p/', 'http://192.168.1.20/p/', 'http://[fd00::1]/p/' ) as $url ) {
			$this->assertTrue( FillEmbedderUrl::is_sendable( $url ), $url );
		}
	}
}
