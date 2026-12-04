<?php
/**
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Tests\Integration\Api;

use Arkid\CatalogueLink\Api\Client;
use Arkid\CatalogueLink\Support\Url;
use WP_UnitTestCase;

/**
 * Calls the REAL ARkid API and checks it still matches the recorded fixtures.
 * It only reads. What the plugin writes is checked in LiveApiWritesTest and
 * LiveRestWritesTest, with the public fixture test key alone.
 *
 * With them, this is all that touches the network, so it is opt-in twice over:
 * it carries `@group live-api`, which phpunit-integration.xml.dist excludes by
 * default, AND it skips itself unless ARKID_API_KEY is set. CI and QIT therefore
 * never run it, and no key is ever committed.
 *
 *     ARKID_API_KEY=… composer test:contract
 *
 * EmbedSchemaTest checks that OUR parser still reads a real payload. This checks
 * that ARkid still SENDS one — the two fail for different reasons and both
 * matter. It deliberately asserts shape, never values: the account's viewers
 * change, the contract shouldn't.
 *
 * @group live-api
 */
final class LiveApiContractTest extends WP_UnitTestCase {

	private string $api_key = '';

	public function set_up(): void {
		parent::set_up();

		$key = is_string( getenv( 'ARKID_API_KEY' ) ) ? trim( (string) getenv( 'ARKID_API_KEY' ) ) : '';

		if ( '' === $key ) {
			$this->markTestSkipped( 'Set ARKID_API_KEY to run the live API contract check.' );
		}

		// `.env` is committed public-key encrypted; `.env.keys` is not. Without
		// the private key dotenvx passes the ciphertext through VERBATIM rather
		// than failing, so the variable is set but useless. Left unchecked that
		// turns "you don't have the key" into a 403 and a red suite.
		if ( str_starts_with( $key, 'encrypted:' ) ) {
			$this->markTestSkipped(
				'ARKID_API_KEY is still encrypted — .env.keys is missing, so dotenvx could not decrypt it.'
			);
		}

		$this->api_key = $key;
	}

	/**
	 * @return array<string, string> field => expected PHP type
	 */
	private function contract(): array {
		$recorded = EmbedSchemaTest::fixture( 'embed-list' )['data'][0];

		$types = array();
		foreach ( $recorded as $field => $value ) {
			$types[ $field ] = get_debug_type( $value );
		}

		return $types;
	}

	public function test_the_live_list_endpoint_still_returns_the_recorded_shape(): void {
		$client = new Client( $this->api_key );
		$embeds = $client->list_embeds();

		$this->assertNotEmpty(
			$embeds,
			'The live account returned no embeds — the fixtures cannot be re-verified.'
		);

		// Round-tripping through the DTO proves nothing about unknown fields, so
		// go back to the wire format for the shape comparison.
		$response = wp_remote_get(
			'https://catalogue.arkid.app/api/ecom/embed',
			array(
				'timeout' => 15,
				'headers' => array(
					'Accept'        => 'application/json',
					'Authorization' => 'Basic ' . base64_encode( 'woocommerce:' . $this->api_key ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
				),
			)
		);

		$this->assertNotWPError( $response );
		$this->assertSame( 200, (int) wp_remote_retrieve_response_code( $response ) );

		$payload = json_decode( wp_remote_retrieve_body( $response ), true );

		$this->assertIsArray( $payload );
		$this->assertArrayHasKey( 'data', $payload, 'The list response lost its `data` wrapper.' );
		$this->assertNotEmpty( $payload['data'] );

		$contract = $this->contract();
		$live     = $payload['data'][0];

		foreach ( $contract as $field => $expected_type ) {
			$this->assertArrayHasKey( $field, $live, "The API stopped sending `{$field}`." );
			$this->assertSame(
				$expected_type,
				get_debug_type( $live[ $field ] ),
				"`{$field}` changed type: fixtures record {$expected_type}."
			);
		}

		$added = array_diff( array_keys( $live ), array_keys( $contract ) );
		$this->assertSame(
			array(),
			$added,
			'The API grew field(s): ' . implode( ', ', $added ) . '. Re-record the fixtures.'
		);
	}

	/**
	 * The assumption IframeFactory's allow-list is built on.
	 */
	public function test_every_live_embed_url_is_still_on_the_allow_listed_host(): void {
		$embeds = ( new Client( $this->api_key ) )->list_embeds();

		foreach ( $embeds as $embed ) {
			$host = (string) wp_parse_url( $embed->embed_url, PHP_URL_HOST );

			$this->assertTrue(
				'catalogue.arkid.app' === $host || str_ends_with( $host, '.arkid.app' ),
				"embed_url moved to an un-allow-listed host: {$embed->embed_url}"
			);
		}
	}

	/**
	 * The assumption `Url::THUMBNAIL_HOSTS` is built on. If ARkid serves its pictures
	 * from a new host, the plugin shows none of them until the list names it; this is
	 * where that is found out before a merchant does.
	 */
	public function test_every_live_picture_is_still_on_a_host_the_plugin_loads_pictures_from(): void {
		$client   = new Client( $this->api_key );
		$pictures = array();
		foreach ( $client->list_embeds() as $embed ) {
			$pictures[] = $embed->image;
		}
		foreach ( $client->list_products() as $product ) {
			$pictures[] = $product->image;
		}

		foreach ( array_filter( $pictures ) as $picture ) {
			$this->assertSame( $picture, Url::thumbnail( $picture ), 'A live picture is not on a host of Url::THUMBNAIL_HOSTS: ' . $picture );
		}
	}

	/**
	 * The three endpoints behind the overview and the viewer forms. Reads only.
	 * Their fixtures are modelled on ARkid's demo data, so this is what proves
	 * the live answer still has the keys the DTOs read.
	 */
	public function test_the_live_catalogue_products_still_parse(): void {
		$products = ( new Client( $this->api_key ) )->list_products();

		$this->assertNotEmpty( $products, 'The live account lists no catalogue products.' );
		foreach ( $products as $product ) {
			$this->assertNotSame( '', $product->product_id );
			$this->assertNotSame( '', $product->name );
			$this->assertNotEmpty( $product->variants, "{$product->name} has no variants" );
			$this->assertStringStartsWith( 'https://', $product->image );
		}
	}

	public function test_the_live_environments_still_parse(): void {
		$environments = ( new Client( $this->api_key ) )->list_environments( 'en_US' );

		$this->assertNotEmpty( $environments );
		foreach ( $environments as $environment ) {
			$this->assertMatchesRegularExpression( '/^env[0-9]+$/', $environment->environment );
			$this->assertNotSame( '', $environment->name );
			$this->assertNotSame( '', $environment->group );
		}
	}

	/**
	 * The live answer of the environments, as text, for the language the plugin
	 * sends for a WordPress locale. The call has a long timeout: the API can take
	 * seconds.
	 */
	private function environments_for( string $locale ): string {
		$response = wp_remote_get(
			'https://catalogue.arkid.app/api/ecom/environment?source=woocommerce&lang=' . rawurlencode( Client::api_language( $locale ) ),
			array(
				'timeout' => 30,
				'headers' => array(
					'Accept'        => 'application/json',
					'Authorization' => 'Basic ' . base64_encode( 'woocommerce:' . $this->api_key ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
				),
			)
		);
		$this->assertNotWPError( $response );

		return wp_remote_retrieve_body( $response );
	}

	/**
	 * ARkid does not refuse a `lang` it does not know, it answers in English. So a
	 * code the plugin sends that ARkid has no language for would not fail, it would
	 * show the merchant the environments in the wrong language: this finds it.
	 * It asks with the code the plugin's client gives for each of the eight
	 * locales the plugin is translated into. The Norwegians of WordPress are
	 * checked apart, below.
	 */
	public function test_the_environments_come_in_the_language_of_every_locale_the_plugin_asks_for(): void {
		$english = $this->environments_for( 'en_US' );

		foreach ( array( 'de_DE', 'es_ES', 'it_IT', 'ja', 'ko_KR', 'nl_NL', 'zh_CN', 'zh_HK' ) as $locale ) {
			$this->assertNotSame( $english, $this->environments_for( $locale ), "ARkid answered in English for {$locale}." );
		}
	}

	/**
	 * The plugin sends `nb` and `nn` as WordPress writes them and relies on ARkid
	 * to read both as its `no`. Until ARkid has deployed that (its `lang` is read
	 * through `Locale::languageId()`), it answers them in English, so a Norwegian
	 * admin sees English environment names. The test skips while that is so and
	 * holds ARkid to it from the day it is not: then `nb`, `nn` and `no` must
	 * answer alike, and in Norwegian.
	 */
	public function test_the_two_norwegians_of_wordpress_are_answered_like_no(): void {
		$english   = $this->environments_for( 'en_US' );
		$norwegian = $this->environments_for( 'no' );

		$this->assertNotSame( $english, $norwegian, 'ARkid answered in English for `no`, the Norwegian it has.' );

		if ( $this->environments_for( 'nb_NO' ) === $english ) {
			$this->markTestSkipped( 'ARkid still answers lang=nb in English: its fix of `lang` is not deployed, so a Norwegian admin sees English environment names. This check holds ARkid to the fix once it is.' );
		}

		foreach ( array( 'nb_NO', 'nn_NO' ) as $locale ) {
			$this->assertSame( $norwegian, $this->environments_for( $locale ), "ARkid did not answer {$locale} like `no`." );
		}
	}

	public function test_the_live_statistics_still_carry_the_recorded_keys(): void {
		$response = wp_remote_get(
			'https://catalogue.arkid.app/api/ecom/stats?source=woocommerce&days=7',
			array(
				'timeout' => 15,
				'headers' => array(
					'Accept'        => 'application/json',
					'Authorization' => 'Basic ' . base64_encode( 'woocommerce:' . $this->api_key ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
				),
			)
		);

		$this->assertNotWPError( $response );
		$this->assertSame( 200, (int) wp_remote_retrieve_response_code( $response ) );

		$live     = json_decode( wp_remote_retrieve_body( $response ), true );
		$recorded = EmbedSchemaTest::fixture( 'stats' );

		$this->assertIsArray( $live );
		$this->assertSame( 7, $live['days'] );
		foreach ( array_keys( $recorded ) as $key ) {
			$this->assertArrayHasKey( $key, $live, "The statistics lost `{$key}`." );
		}
		foreach ( array( 'impressions', 'interactions', 'ar' ) as $series ) {
			foreach ( array( 'total', 'before', 'series', 'before_series' ) as $key ) {
				$this->assertArrayHasKey( $key, $live[ $series ], "`{$series}` lost `{$key}`." );
			}
			$this->assertCount( 7, $live[ $series ]['series'] );
			$this->assertCount( 7, $live[ $series ]['before_series'] );
		}
		$this->assertCount( 7, $live['dates'] );
	}

	public function test_a_bad_key_is_still_rejected_as_auth_not_transport(): void {
		$this->expectException( \Arkid\CatalogueLink\Api\AuthException::class );

		( new Client( 'definitely-not-a-valid-key' ) )->list_embeds();
	}
}
