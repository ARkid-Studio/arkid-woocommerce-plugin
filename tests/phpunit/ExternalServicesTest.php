<?php
/**
 * The "External services" section of readme.txt, held to what the code does.
 *
 * WordPress.org and the WooCommerce Marketplace publish that section as the
 * plugin's statement of what it sends where. This runs every method of the API
 * client against a recording stub and compares the requests that went out with
 * the section: the endpoints, the query parameters, the fields of a write, the
 * user name, and every ARkid host the code names. A request that is added, or a
 * parameter, or a host, fails here until the readme says so. The moments at
 * which a request is made are held to the readme by
 * `tests/integration/ExternalServicesRequestsTest.php`.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Tests;

use Arkid\CatalogueLink\Api\Client;
use Arkid\CatalogueLink\Api\EmbedInput;
use Arkid\CatalogueLink\Support\Url;
use Arkid\CatalogueLink\Tests\Api\Fixtures\ApiFixture;
use Arkid\CatalogueLink\Tests\Api\Fixtures\FakeWpError;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/Api/Fixtures/FakeWpError.php';
require_once __DIR__ . '/Api/Fixtures/wp-json-encode-stub.php';

final class ExternalServicesTest extends TestCase {

	private const UUID = '761023ba-4d2e-11f1-fc62-e0c83dd5547a';

	/**
	 * What the client sent, one entry per request.
	 *
	 * @var array<int, array{method: string, url: string, path: string, query: array<string, string>, headers: array<string, string>, body: array<string, mixed>|null}>
	 */
	private array $sent = array();

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();

		$this->sent = array();
		Functions\stubs(
			array(
				'wp_remote_retrieve_response_code' => static fn( $r ): int => is_array( $r ) ? (int) ( $r['response']['code'] ?? 0 ) : 0,
				'wp_remote_retrieve_body'          => static fn( $r ): string => is_array( $r ) ? (string) ( $r['body'] ?? '' ) : '',
				'wp_remote_retrieve_header'        => static fn( $r, string $name ) => is_array( $r ) ? ( $r['headers'][ $name ] ?? '' ) : '',
				'is_wp_error'                      => static fn( $thing ): bool => $thing instanceof FakeWpError,
				'esc_html'                         => static fn( string $s ): string => htmlspecialchars( $s, ENT_QUOTES ),
			)
		);
		Functions\when( 'wp_remote_get' )->alias(
			fn( string $url, array $args ): array => $this->answer( 'GET', $url, $args )
		);
		Functions\when( 'wp_remote_request' )->alias(
			fn( string $url, array $args ): array => $this->answer( is_string( $args['method'] ?? null ) ? $args['method'] : 'GET', $url, $args )
		);
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * Record a request and answer it as ARkid would.
	 *
	 * @param array<string, mixed> $args
	 *
	 * @return array<string, mixed>
	 */
	private function answer( string $method, string $url, array $args ): array {
		$parts = parse_url( $url ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- No WordPress here; the URL is the plugin's own.
		$query = array();
		parse_str( is_array( $parts ) ? ( $parts['query'] ?? '' ) : '', $query );
		$path = is_array( $parts ) ? ( $parts['path'] ?? '' ) : '';

		$headers = is_array( $args['headers'] ?? null ) ? $args['headers'] : array();
		$body    = is_string( $args['body'] ?? null ) ? json_decode( $args['body'], true ) : null;

		$this->sent[] = array(
			'method'  => $method,
			'url'     => $url,
			'path'    => $path,
			'query'   => array_map( 'strval', $query ),
			'headers' => array_map( 'strval', $headers ),
			'body'    => is_array( $body ) ? $body : null,
		);

		$embed = array(
			'embed_id'   => 'abc',
			'row_number' => 1,
			'embed_url'  => 'https://catalogue.arkid.app/embed/abc',
		);
		if ( 1 === preg_match( '#^/api/ecom/embed$#', $path ) ) {
			$answer = 'POST' === $method ? $embed : array( 'data' => array( $embed ) );
		} elseif ( 1 === preg_match( '#^/api/ecom/embed/#', $path ) ) {
			$answer = $embed;
		} elseif ( 1 === preg_match( '#^/api/ecom/product/#', $path ) ) {
			$products = ApiFixture::load( 'product-list' )['data'];
			$answer   = is_array( $products ) && is_array( $products[0] ?? null ) ? $products[0] : array();
		} elseif ( 1 === preg_match( '#^/api/ecom/product$#', $path ) ) {
			$answer = ApiFixture::load( 'product-list' );
		} elseif ( 1 === preg_match( '#^/api/ecom/environment$#', $path ) ) {
			$answer = ApiFixture::load( 'environment-list' );
		} else {
			$answer = ApiFixture::load( 'stats' );
		}

		return array(
			'headers'  => array(),
			'body'     => (string) json_encode( $answer ), // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- No WordPress here.
			'response' => array( 'code' => 'POST' === $method ? 201 : 200 ),
		);
	}

	/**
	 * One call for each public method of the client. A method that is not here
	 * fails `test_every_method_of_the_client_is_run_here`.
	 *
	 * @return array<string, callable(Client): mixed>
	 */
	private function calls(): array {
		$whole = new EmbedInput(
			product_id: self::UUID,
			name: 'A note',
			color_a: '#112233',
			color_b: '#445566',
			environment: 'env2',
			variants: array( self::UUID ),
			embedder_url: 'https://example.com/product/'
		);
		$edit  = new EmbedInput(
			name: 'A note',
			color_a: '#112233',
			color_b: '#445566',
			environment: 'env2',
			variants: array( self::UUID ),
			embedder_url: 'https://example.com/product/'
		);

		return array(
			'get_embed'         => static fn( Client $c ) => $c->get_embed( 'abc' ),
			'list_embeds'       => static fn( Client $c ) => $c->list_embeds(),
			'create_embed'      => static fn( Client $c ) => $c->create_embed( $whole ),
			'update_embed'      => static fn( Client $c ) => $c->update_embed( 'abc', $edit ),
			'list_products'     => static fn( Client $c ) => $c->list_products(),
			'get_product'       => static fn( Client $c ) => $c->get_product( self::UUID ),
			'list_environments' => static fn( Client $c ) => $c->list_environments( 'de_DE' ),
			'stats'             => static fn( Client $c ) => $c->stats( 7 ),
		);
	}

	private function run_every_call(): void {
		$client = new Client( 'a-key' );
		foreach ( $this->calls() as $call ) {
			$call( $client );
		}
	}

	/**
	 * The text of the section, as the readme has it.
	 */
	private static function section(): string {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- The plugin's own readme.
		$readme = file_get_contents( dirname( __DIR__, 2 ) . '/readme.txt' );
		self::assertIsString( $readme );
		self::assertSame( 1, preg_match( '/^== External services ==\s*$(.*?)(?=^== )/ms', $readme, $m ), 'readme.txt has no "External services" section.' );

		return $m[1];
	}

	/**
	 * The requests the readme lists, as "GET embed/{id}": a method and a path, in code.
	 *
	 * @return array<int, string>
	 */
	private static function documented(): array {
		preg_match_all( '/`(GET|POST|PUT|PATCH|DELETE) ([a-z]+(?:\/\{id\})?)`/', self::section(), $found );

		$requests = array();
		foreach ( $found[1] as $i => $method ) {
			$requests[] = $method . ' ' . $found[2][ $i ];
		}

		return array_values( array_unique( $requests ) );
	}

	/**
	 * @return array<int, string>
	 */
	private function requested(): array {
		$out = array();
		foreach ( $this->sent as $request ) {
			$this->assertSame( 1, preg_match( '#^/api/ecom/(embed|product|environment|stats)(/[^/]+)?$#', $request['path'], $m ), 'Not an endpoint of the ecom API: ' . $request['path'] );
			$out[] = $request['method'] . ' ' . $m[1] . ( isset( $m[2] ) && '' !== $m[2] ? '/{id}' : '' );
		}

		return array_values( array_unique( $out ) );
	}

	public function test_every_method_of_the_client_is_run_here(): void {
		$public = array();
		foreach ( ( new \ReflectionClass( Client::class ) )->getMethods( \ReflectionMethod::IS_PUBLIC ) as $method ) {
			if ( ! $method->isStatic() && ! $method->isConstructor() ) {
				$public[] = $method->getName();
			}
		}

		$this->assertEqualsCanonicalizing(
			$public,
			array_keys( $this->calls() ),
			'A method of Client was added or removed. Run it in calls() and describe the request in the External services section of readme.txt.'
		);
	}

	public function test_the_readme_lists_the_requests_the_client_makes_and_no_other(): void {
		$this->run_every_call();

		$sent       = $this->requested();
		$documented = self::documented();
		sort( $sent );
		sort( $documented );

		$this->assertNotSame( array(), $documented, 'No request is listed in the External services section.' );
		$this->assertSame(
			$sent,
			$documented,
			'The requests of Client and the ones readme.txt lists under External services differ.'
		);
	}

	public function test_the_readme_names_the_address_every_request_goes_to(): void {
		$this->run_every_call();

		$this->assertStringContainsString( 'https://catalogue.arkid.app/api/ecom/', self::section() );
		foreach ( $this->sent as $request ) {
			$this->assertStringStartsWith( 'https://catalogue.arkid.app/api/ecom/', $request['url'] );
		}
	}

	public function test_the_readme_names_every_query_parameter(): void {
		$this->run_every_call();

		$keys = array();
		foreach ( $this->sent as $request ) {
			$keys = array_merge( $keys, array_keys( $request['query'] ) );
		}
		$keys = array_unique( $keys );

		$this->assertEqualsCanonicalizing( array( 'source', 'lang', 'days' ), $keys, 'A query parameter was added or removed.' );
		foreach ( $keys as $key ) {
			$this->assertStringContainsString( '`' . $key, self::section(), 'The External services section does not name the parameter ' . $key . '.' );
		}
		$this->assertStringContainsString( '`source=woocommerce`', self::section() );
	}

	public function test_the_readme_names_every_field_of_a_write(): void {
		$this->run_every_call();

		$fields = array();
		foreach ( $this->sent as $request ) {
			if ( null !== $request['body'] ) {
				$fields = array_merge( $fields, array_keys( $request['body'] ) );
			}
		}
		$input = array();
		foreach ( ( new \ReflectionMethod( EmbedInput::class, '__construct' ) )->getParameters() as $parameter ) {
			$input[] = $parameter->getName();
		}

		$this->assertEqualsCanonicalizing( $input, array_unique( $fields ), 'EmbedInput has a field no write sends, or a write sends a field it does not have.' );
		foreach ( $input as $field ) {
			$this->assertStringContainsString( '`' . $field . '`', self::section(), 'The External services section does not name the field ' . $field . ' of a write.' );
		}
	}

	public function test_only_writes_carry_a_body_and_only_these_methods_write(): void {
		$this->run_every_call();

		foreach ( $this->sent as $request ) {
			$this->assertSame( in_array( $request['method'], array( 'POST', 'PUT' ), true ), null !== $request['body'], $request['method'] . ' ' . $request['path'] );
		}
		$this->assertEqualsCanonicalizing( array( 'GET', 'POST', 'PUT' ), array_unique( array_column( $this->sent, 'method' ) ) );
	}

	public function test_the_user_name_and_the_user_agent_are_what_the_readme_says(): void {
		$this->run_every_call();

		$section = self::section();
		$this->assertStringContainsString( '`woocommerce`', $section );
		$this->assertStringContainsString( 'User-Agent', $section );
		foreach ( $this->sent as $request ) {
			$decoded = base64_decode( substr( $request['headers']['Authorization'] ?? '', 6 ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
			$this->assertSame( 'woocommerce:a-key', $decoded );
		}
	}

	/**
	 * What the plugin sends for every field is in the body of a request, never in
	 * its address: a key or a page address in a URL would end up in server logs.
	 */
	public function test_nothing_but_the_documented_parameters_is_in_a_url(): void {
		$this->run_every_call();

		foreach ( $this->sent as $request ) {
			$this->assertStringNotContainsString( 'a-key', $request['url'] );
			$this->assertStringNotContainsString( 'example.com', $request['url'] );
		}
	}

	/**
	 * Every ARkid host the code names is in the section, so a new one is disclosed
	 * before it is shipped.
	 */
	public function test_every_arkid_host_in_the_code_is_in_the_readme(): void {
		$root  = dirname( __DIR__, 2 );
		$hosts = array();
		foreach ( array( 'includes', 'src' ) as $dir ) {
			$files = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $root . '/' . $dir, \FilesystemIterator::SKIP_DOTS ) );
			foreach ( $files as $file ) {
				if ( ! $file instanceof \SplFileInfo || ! in_array( $file->getExtension(), array( 'php', 'js', 'json', 'scss' ), true ) || str_contains( $file->getPathname(), '/test/' ) ) {
					continue;
				}
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- The plugin's own sources.
				$code = (string) file_get_contents( $file->getPathname() );
				if ( preg_match_all( '/(?:[a-z0-9-]+\.)*arkid\.app/i', $code, $found ) > 0 ) {
					foreach ( $found[0] as $host ) {
						$hosts[ strtolower( $host ) ][] = substr( $file->getPathname(), strlen( $root ) + 1 );
					}
				}
			}
		}

		$this->assertArrayHasKey( 'catalogue.arkid.app', $hosts );
		foreach ( $hosts as $host => $files ) {
			$this->assertStringContainsString( $host, self::section(), $host . ' is named in ' . implode( ', ', array_unique( $files ) ) . ' but not in the External services section of readme.txt.' );
		}
		$this->assertStringContainsString( 'cloud.arkid.app', self::section(), 'Preview images come from cloud.arkid.app.' );
	}

	/**
	 * The one list of the hosts a picture may come from is the one the section names,
	 * in its words, and the section no longer says that a picture can come from
	 * anywhere.
	 */
	public function test_the_section_names_the_hosts_a_picture_may_come_from(): void {
		$hosts = Url::THUMBNAIL_HOSTS;
		$last  = array_pop( $hosts );

		$this->assertStringContainsString( 'only from ' . implode( ', ', $hosts ) . ' or ' . $last . ':', self::section(), 'Url::THUMBNAIL_HOSTS and "Preview images" in readme.txt must name the same hosts.' );
		$this->assertStringNotContainsString( 'unless ARkid has stored a full address', self::section(), 'Url::thumbnail() (UrlTest) keeps a picture to those hosts, so none comes from another.' );
	}

	/**
	 * The one place that talks HTTP is the client: nothing else in the plugin
	 * may send a request that the tests above would not see.
	 */
	public function test_only_the_client_makes_outbound_requests(): void {
		$root  = dirname( __DIR__, 2 );
		$files = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $root . '/includes', \FilesystemIterator::SKIP_DOTS ) );
		foreach ( $files as $file ) {
			if ( ! $file instanceof \SplFileInfo || 'php' !== $file->getExtension() || str_ends_with( $file->getPathname(), '/Api/Client.php' ) ) {
				continue;
			}
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- The plugin's own sources.
			$code = (string) file_get_contents( $file->getPathname() );
			// Comments say "wp_remote_get()" in words; the code never calls any of these.
			$code = (string) preg_replace( '~/\*.*?\*/|//[^\n]*~s', '', $code );
			$this->assertSame(
				0,
				preg_match( '/\b(wp_remote_\w+|wp_safe_remote_\w+|wp_http_\w+|download_url|curl_\w+|fsockopen|stream_socket_client|WP_Http|Requests::)\b|file_get_contents\(\s*[\'"]https?:|fopen\(\s*[\'"]https?:/', $code, $m ),
				substr( $file->getPathname(), strlen( $root ) + 1 ) . ' makes an outbound request (' . ( $m[0] ?? '' ) . '). Requests go through Api\Client, and are described in readme.txt.'
			);
		}
	}

	/**
	 * A script in the browser talks to the plugin's REST routes and to nothing
	 * else: the API key never leaves the server, and ARkid never sees the browser
	 * of a store manager except through the viewer's own frame.
	 */
	public function test_no_script_names_an_address_to_call(): void {
		$root  = dirname( __DIR__, 2 );
		$files = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $root . '/src', \FilesystemIterator::SKIP_DOTS ) );
		foreach ( $files as $file ) {
			if ( ! $file instanceof \SplFileInfo || 'js' !== $file->getExtension() || str_contains( $file->getPathname(), '/test/' ) ) {
				continue;
			}
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- The plugin's own sources.
			$code = (string) file_get_contents( $file->getPathname() );
			$code = (string) preg_replace( '~/\*.*?\*/|(?<![:\w])//[^\n]*~s', '', $code );
			preg_match_all( '#https?://[A-Za-z0-9.-]+#', $code, $found );
			foreach ( $found[0] as $address ) {
				$this->assertContains( $address, array( 'http://www.w3.org', 'https://schemas.wp.org' ), substr( $file->getPathname(), strlen( $root ) + 1 ) . ' names ' . $address . '. A script calls the plugin\'s REST routes (their address comes from PHP), nothing else.' );
			}
		}
	}

	/**
	 * WordPress.org shows the Description tab from the Description and from every
	 * section it has no tab for, and cuts it at 2,500 words; the Plugin Check of
	 * the Store gates warns about it. External services is one of those sections,
	 * so it competes with the description for the room. The changelog and the FAQ
	 * have 5,000 words each.
	 */
	public function test_the_readme_fits_what_wordpress_org_shows_of_it(): void {
		$shown = self::words( 'Description' ) + self::words( 'External services' ) + self::words( 'Source code' );

		$this->assertLessThanOrEqual( 2500, $shown, 'The Description tab is cut at 2,500 words: shorten it, or move a text to the FAQ.' );
		$this->assertLessThanOrEqual( 5000, self::words( 'Changelog' ), 'The Changelog tab is cut at 5,000 words.' );
		$this->assertLessThanOrEqual( 5000, self::words( 'Frequently Asked Questions' ), 'The FAQ tab is cut at 5,000 words.' );
	}

	/**
	 * The words of a section of readme.txt, counted the way the WordPress.org
	 * parser does: pieces between white space.
	 */
	private static function words( string $name ): int {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- The plugin's own readme.
		$readme = file_get_contents( dirname( __DIR__, 2 ) . '/readme.txt' );
		self::assertIsString( $readme );

		$parts = preg_split( '/^==\s*(.+?)\s*==\s*$/m', $readme, -1, PREG_SPLIT_DELIM_CAPTURE );
		self::assertIsArray( $parts );
		$last = count( $parts ) - 1;
		for ( $i = 1; $i < $last; $i += 2 ) {
			if ( $name === $parts[ $i ] ) {
				return count( (array) preg_split( '/\s+/', trim( $parts[ $i + 1 ] ), -1, PREG_SPLIT_NO_EMPTY ) );
			}
		}

		self::fail( "readme.txt has no \"$name\" section." );
	}
}
