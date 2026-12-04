<?php

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Tests\Support;

use Arkid\CatalogueLink\Support\Url;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__ ) . '/Frontend/wp-parse-url-stub.php';

final class UrlTest extends TestCase {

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

	public function test_an_https_url_is_kept(): void {
		$this->assertSame(
			'https://catalogue.arkid.app/configure/edit/abc?x=1',
			Url::https( 'https://catalogue.arkid.app/configure/edit/abc?x=1' )
		);
	}

	/**
	 * `https()` is for the links of ARkid's API (the edit and analytics pages of a
	 * viewer) and checks the scheme only. A picture is held to the hosts of
	 * `thumbnail()`.
	 */
	public function test_the_host_of_a_link_is_not_checked(): void {
		$this->assertSame( 'https://cdn.example/a.webp', Url::https( 'https://cdn.example/a.webp' ) );
	}

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function not_https(): array {
		return array(
			'http'            => array( 'http://catalogue.arkid.app/x' ),
			'javascript'      => array( 'javascript:alert(1)' ),
			'data'            => array( 'data:text/html;base64,PHNjcmlwdD4=' ),
			'protocol-relative' => array( '//catalogue.arkid.app/x' ),
			'relative'        => array( '/wp-admin/' ),
			'no host'         => array( 'https:///path' ),
			'ftp'             => array( 'ftp://catalogue.arkid.app/x' ),
			'empty'           => array( '' ),
		);
	}

	/**
	 * `esc_url()` lets all of these through except `javascript:`; links and images
	 * from ARkid's API must be https.
	 *
	 * @dataProvider not_https
	 */
	public function test_anything_else_is_dropped( string $url ): void {
		$this->assertSame( '', Url::https( $url ) );
	}

	/**
	 * The vectors PHP and JavaScript are both held to.
	 *
	 * @return array{hosts: array<int, string>, accepted: array<int, array{url: string, why: string}>, refused: array<int, array{url: string, why: string}>}
	 */
	private static function thumbnail_file(): array {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local test fixture, not a remote URL.
		$json = file_get_contents( dirname( __DIR__, 2 ) . '/fixtures/urls/thumbnail-vectors.json' );
		$data = is_string( $json ) ? json_decode( $json, true ) : null;
		self::assertIsArray( $data, 'The vectors of thumbnail addresses are unreadable.' );

		/** @var array{hosts: array<int, string>, accepted: array<int, array{url: string, why: string}>, refused: array<int, array{url: string, why: string}>} $data */
		return $data;
	}

	/**
	 * @return array<string, array{0: string, 1: bool}>
	 */
	public static function thumbnail_vectors(): array {
		$file  = self::thumbnail_file();
		$cases = array();
		foreach ( array(
			'accepted' => true,
			'refused'  => false,
		) as $kind => $kept ) {
			foreach ( $file[ $kind ] as $number => $vector ) {
				$cases[ sprintf( '%s %02d: %s', $kind, $number, $vector['why'] ) ] = array( $vector['url'], $kept );
			}
		}

		return $cases;
	}

	/**
	 * What `isThumbnailUrl()` answers to the same file, in
	 * `src/shared/test/viewer-url.js`.
	 *
	 * @dataProvider thumbnail_vectors
	 */
	public function test_a_picture_is_kept_or_dropped_as_the_shared_vectors_say( string $url, bool $kept ): void {
		$this->assertSame( $kept ? trim( $url, " \t\n\v\r" ) : '', Url::thumbnail( $url ) );
	}

	public function test_the_vectors_name_the_hosts_the_constant_names(): void {
		$this->assertSame( self::thumbnail_file()['hosts'], Url::THUMBNAIL_HOSTS );
		$this->assertSame(
			array( 'cloud.arkid.app', 'catalogue.arkid.app', 'arkid.app' ),
			Url::THUMBNAIL_HOSTS,
			'The owner named these three. A fourth is his decision, and the readme and the privacy text name it too.'
		);
		foreach ( Url::THUMBNAIL_HOSTS as $host ) {
			$this->assertMatchesRegularExpression( '/^[a-z0-9]+(\.[a-z0-9-]+)+$/D', $host, 'A bare lower-case host: the comparison is exact.' );
		}
	}

	public function test_a_picture_is_returned_as_it_came_in_the_case_it_had(): void {
		$this->assertSame(
			'https://Cloud.ARKID.app/Covers/A_c.WEBP?V=2',
			Url::thumbnail( 'https://Cloud.ARKID.app/Covers/A_c.WEBP?V=2' ),
			'Only the host is compared without regard to case.'
		);
	}

	/**
	 * A name with a dot after it is the same machine to DNS and another origin to a
	 * browser, and ARkid never sends one, so it is the address of a stranger.
	 */
	public function test_a_host_with_a_trailing_dot_is_not_on_the_list(): void {
		foreach ( Url::THUMBNAIL_HOSTS as $host ) {
			$this->assertSame( 'https://' . $host . '/a.webp', Url::thumbnail( 'https://' . $host . '/a.webp' ) );
			$this->assertSame( '', Url::thumbnail( 'https://' . $host . './a.webp' ), $host . '.' );
			$this->assertSame( '', Url::thumbnail( 'https://' . $host . '.' ), $host . '. and nothing else' );
		}
	}

	/**
	 * A browser takes `:443` off an https address, so it is the same origin; any
	 * other port is another service on the host, which ARkid does not use for pictures.
	 */
	public function test_only_the_port_of_https_is_accepted(): void {
		$this->assertSame( 'https://arkid.app:443/a.png', Url::thumbnail( 'https://arkid.app:443/a.png' ) );
		foreach ( array( '80', '444', '8443', '0443', '4430', '' ) as $port ) {
			$this->assertSame( '', Url::thumbnail( 'https://arkid.app:' . $port . '/a.png' ), 'port "' . $port . '"' );
		}
	}

	/**
	 * `Url::https()` let a picture from any host through; the same addresses are
	 * what `thumbnail()` refuses.
	 */
	public function test_an_address_the_link_check_accepts_can_still_be_no_picture(): void {
		foreach ( array( 'https://cdn.example/a.webp', 'https://evil.arkid.app/a.webp', 'https://arkid.app.evil.com/a.webp' ) as $url ) {
			$this->assertSame( $url, Url::https( $url ) );
			$this->assertSame( '', Url::thumbnail( $url ) );
		}
	}
}
