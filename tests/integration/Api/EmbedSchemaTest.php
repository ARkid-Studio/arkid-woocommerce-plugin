<?php
/**
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Tests\Integration\Api;

use Arkid\CatalogueLink\Api\CatalogProductDto;
use Arkid\CatalogueLink\Api\Client;
use Arkid\CatalogueLink\Api\EmbedDto;
use Arkid\CatalogueLink\Api\EnvironmentDto;
use Arkid\CatalogueLink\Api\StatsDto;
use Arkid\CatalogueLink\Frontend\IframeFactory;
use Arkid\CatalogueLink\Settings\Options;
use Arkid\CatalogueLink\Support\Url;
use Arkid\CatalogueLink\Tests\Integration\TestCase;

/**
 * Pins the ARkid API contract against a payload recorded from the live service.
 *
 * `tests/fixtures/api/*.json` are verbatim responses from
 * `https://catalogue.arkid.app/api/ecom/embed`, captured with a real key. This
 * suite never touches the network: it replays them, so it runs in CI and under
 * QIT's network isolation.
 *
 * It guards OUR side of the contract — that the DTO still reads a real payload
 * correctly. `LiveApiContractTest` guards the SERVER's side, and is opt-in.
 */
final class EmbedSchemaTest extends TestCase {

	/** Every field EmbedDto promises. */
	private const DTO_STRINGS = array(
		'embed_id',
		'product_name',
		'brand_name',
		'image',
		'embed_url',
		'embedder_url',
		'created',
		'modified',
		'edit_url',
		'analytics_url',
		'internal_note',
		'buybutton_url',
		'cta_url',
		'author_name',
		'type',
	);

	private const DTO_INTS = array( 'row_number', 'views' );

	/**
	 * @return array<string, mixed>
	 */
	public static function fixture( string $name ): array {
		$path = dirname( __DIR__, 2 ) . '/fixtures/api/' . $name . '.json';
		$json = file_get_contents( $path );
		$data = json_decode( (string) $json, true );

		if ( ! is_array( $data ) ) {
			throw new \RuntimeException( "Unreadable fixture: {$path}" );
		}

		return $data;
	}

	private function client(): Client {
		return new Client( 'fixture-key' );
	}

	public function test_the_recorded_list_payload_parses_into_dtos(): void {
		$this->stub_http( '/api/ecom/embed', self::fixture( 'embed-list' ) );

		$embeds = $this->client()->list_embeds();

		$this->assertCount( 6, $embeds );
		$this->assertContainsOnlyInstancesOf( EmbedDto::class, $embeds );
	}

	/**
	 * Field-by-field, against a row captured from the live API. If ARkid renames
	 * or retypes anything, this is what goes red.
	 */
	public function test_every_dto_field_is_read_from_the_real_payload(): void {
		$this->stub_http( '/api/ecom/embed', self::fixture( 'embed-list' ) );

		$embeds = $this->client()->list_embeds();
		$first  = $embeds[0];

		$this->assertSame( '0af0878e-61df-11f0-f6a5-59a3f4f8cd3e', $first->embed_id );
		$this->assertSame( 6, $first->row_number );
		$this->assertSame( 'Product Demo', $first->product_name );
		$this->assertSame( 'ARkid Studio', $first->brand_name );
		$this->assertSame( 'https://cloud.arkid.app/covers/aDemo_c.webp', $first->image );
		$this->assertSame( 'https://catalogue.arkid.app/embed/CvCHjmHfEfD2pVmj9PjNPg?source=magento', $first->embed_url );
		$this->assertSame( '2025-07-16 02:51:43', $first->created );
		$this->assertSame( '2025-07-16 02:52:36', $first->modified );
		$this->assertSame( 'https://catalogue.arkid.app/configure/edit/CvCHjmHfEfD2pVmj9PjNPg', $first->edit_url );
		$this->assertSame( 'https://catalogue.arkid.app/analytics/CvCHjmHfEfD2pVmj9PjNPg', $first->analytics_url );
		$this->assertSame( 22, $first->views );
		$this->assertSame( 'E-Commerce Test User', $first->author_name );
		$this->assertSame( 'pdp', $first->type );
		$this->assertSame( array( array( 'name' => 'Demo', 'rgb' => '#000000' ) ), $first->colors );
		$this->assertSame( array( array( 'name' => 'Online' ) ), $first->tags );
	}

	public function test_the_single_embed_endpoint_returns_a_bare_object_not_a_wrapper(): void {
		$single = self::fixture( 'embed-single' );

		// list_embeds() unwraps `data`; get_embed() must NOT, so a regression
		// that wrapped this response would silently produce an empty DTO.
		$this->assertArrayNotHasKey( 'data', $single );
		$this->assertArrayHasKey( 'embed_id', $single );

		$this->stub_http( '/api/ecom/embed/', $single );

		$dto = $this->client()->get_embed( '0af0878e-61df-11f0-f6a5-59a3f4f8cd3e' );

		$this->assertSame( '0af0878e-61df-11f0-f6a5-59a3f4f8cd3e', $dto->embed_id );
		$this->assertSame( 'Product Demo', $dto->product_name );
	}

	/**
	 * The recorded payload must keep carrying every field the DTO reads. A
	 * fixture edited down to "just the interesting bits" would make the suite
	 * pass while proving nothing.
	 */
	public function test_the_fixture_still_carries_every_field_the_dto_reads(): void {
		$rows = self::fixture( 'embed-list' )['data'];

		foreach ( $rows as $index => $row ) {
			foreach ( self::DTO_STRINGS as $field ) {
				$this->assertArrayHasKey( $field, $row, "row {$index} is missing {$field}" );
				$this->assertIsString( $row[ $field ], "row {$index}: {$field} is not a string" );
			}
			foreach ( self::DTO_INTS as $field ) {
				$this->assertArrayHasKey( $field, $row, "row {$index} is missing {$field}" );
				$this->assertIsInt( $row[ $field ], "row {$index}: {$field} is not an int" );
			}
			$this->assertIsArray( $row['colors'] );
			foreach ( $row['colors'] as $color ) {
				$this->assertIsBool( $color['enabled'] ?? null, "row {$index}: a colour has no enabled flag" );
			}
			$this->assertIsArray( $row['tags'] );
		}
	}

	/**
	 * The API lists every colour of the product and flags the ones the viewer
	 * shows. "Oak only?" shows one of its product's eleven.
	 */
	public function test_only_the_enabled_colors_of_the_real_payload_are_kept(): void {
		$this->stub_http( '/api/ecom/embed', self::fixture( 'embed-list' ) );

		$oak_only = $this->client()->list_embeds()[1];

		$this->assertSame( 'Oak only?', $oak_only->internal_note );
		$this->assertSame( array( array( 'name' => 'Eiche', 'rgb' => '#ab681f' ) ), $oak_only->colors );
	}

	/**
	 * What the DTO used to throw away: the product, the enabled variants in
	 * display order, the look and the edit flags. Read off a payload recorded
	 * from the live API.
	 */
	public function test_the_recorded_payload_keeps_the_look_the_variants_and_the_edit_flags(): void {
		$this->stub_http( '/api/ecom/embed', self::fixture( 'embed-list' ) );

		$felix = $this->client()->list_embeds()[3];

		$this->assertSame( 'ad21f15e-7164-11ef-fd5b-87131cfe84d0', $felix->embed_id );
		$this->assertSame( '3c9e1f02-7db1-11ef-9b4a-6e2d1c0f7a31', $felix->product_id );
		$this->assertSame( '#f4efe8', $felix->color_a );
		$this->assertSame( '#d9cfc1', $felix->color_b );
		$this->assertSame( 'env1', $felix->environment );
		$this->assertTrue( $felix->can_edit );
		$this->assertTrue( $felix->colors_editable );
		$this->assertTrue( $felix->environment_editable );
		$this->assertCount( 11, $felix->variants );
		$this->assertSame( '3c9e2a10-7db1-11ef-b1c4-5f0a6e7d8c01', $felix->variants[0] );
	}

	/**
	 * "Oak only?" shows one of the eleven colours of its product. The other ten
	 * must still be there, with their ids, for the dots to be built on.
	 */
	public function test_a_viewer_with_one_shown_colour_still_lists_all_eleven(): void {
		$this->stub_http( '/api/ecom/embed', self::fixture( 'embed-list' ) );

		$oak_only = $this->client()->list_embeds()[1];

		$this->assertCount( 11, $oak_only->all_colors );
		$this->assertCount( 1, $oak_only->shown_colors() );
		$this->assertSame( 'Eiche', $oak_only->shown_colors()[0]['name'] );
		$this->assertSame( array( '3c9e2a10-7db1-11ef-b1c4-5f0a6e7d8c03' ), $oak_only->variants );
		$this->assertSame(
			$oak_only->variants,
			array_column( $oak_only->shown_colors(), 'variant_id' ),
			'The variants list and the enabled colours name the same viewers.'
		);
		$this->assertSame( array( array( 'name' => 'Eiche', 'rgb' => '#ab681f' ) ), $oak_only->colors );
	}

	/**
	 * Every colour of every recorded row has the four keys the dots need, and
	 * the enabled ones are exactly the row's `variants`.
	 */
	public function test_in_every_recorded_row_the_enabled_colours_are_the_variants(): void {
		$this->stub_http( '/api/ecom/embed', self::fixture( 'embed-list' ) );

		foreach ( $this->client()->list_embeds() as $embed ) {
			$enabled = array_column( $embed->shown_colors(), 'variant_id' );
			$this->assertSame( $embed->variants, $enabled, "{$embed->embed_id}: variants and enabled colours differ" );
			foreach ( $embed->all_colors as $color ) {
				$this->assertNotSame( '', $color['variant_id'] );
				$this->assertNotSame( '', $color['name'] );
				$this->assertMatchesRegularExpression( '/^#[0-9a-f]{6}$/', $color['rgb'] );
			}
		}
	}

	public function test_the_picker_payload_keeps_its_shape_and_gains_the_full_colour_list(): void {
		$this->stub_http( '/api/ecom/embed', self::fixture( 'embed-list' ) );

		$payload = $this->client()->list_embeds()[1]->to_array();

		$this->assertSame( array( array( 'name' => 'Eiche', 'rgb' => '#ab681f' ) ), $payload['colors'] );
		$this->assertCount( 11, $payload['all_colors'] );
		$this->assertArrayNotHasKey( 'embed_code', $payload );
	}

	/**
	 * Modelled on the demo data of ARkid's test key (`EcomProduct::fixtureList()`),
	 * not recorded from an account: the live account's products are not ours to
	 * commit. The shape is the one `View\EcomEmbed::product()` answers.
	 */
	public function test_the_catalogue_products_parse(): void {
		$this->stub_http( '/api/ecom/product', self::fixture( 'product-list' ) );

		$products = $this->client()->list_products();

		$this->assertCount( 6, $products );
		$this->assertContainsOnlyInstancesOf( CatalogProductDto::class, $products );
		foreach ( $products as $product ) {
			$this->assertMatchesRegularExpression( '/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/', $product->product_id );
			$this->assertNotEmpty( $product->variants );
			$this->assertStringStartsWith( 'https://cloud.arkid.app/', $product->image );
		}
	}

	public function test_the_environments_parse_and_carry_the_language_asked_for(): void {
		$this->stub_http( '/api/ecom/environment', self::fixture( 'environment-list' ) );

		$environments = $this->client()->list_environments( 'de_DE' );

		$this->assertCount( 15, $environments );
		$this->assertContainsOnlyInstancesOf( EnvironmentDto::class, $environments );
		$this->assertSame(
			'https://catalogue.arkid.app/api/ecom/environment?source=woocommerce&lang=de',
			$this->http_calls[0]
		);
	}

	public function test_the_statistics_parse_and_ask_for_the_period(): void {
		$this->stub_http( '/api/ecom/stats', self::fixture( 'stats' ) );

		$stats = $this->client()->stats( 90 );

		$this->assertInstanceOf( StatsDto::class, $stats );
		$this->assertSame( 'https://catalogue.arkid.app/api/ecom/stats?source=woocommerce&days=90', $this->http_calls[0] );
		$this->assertSame( -6, $stats->impressions->percent_change() );
		$this->assertCount( count( $stats->dates ), $stats->impressions->series );
		$this->assertCount( count( $stats->dates ), $stats->interactions->before_series );
		$this->assertCount( count( $stats->dates ), $stats->ar->series );
		$this->assertSame( 14.5, $stats->avg_interaction_seconds );
	}

	/**
	 * Through the real WordPress HTTP API, not the unit stubs: a write is sent as
	 * JSON with the method and headers ARkid needs.
	 */
	public function test_a_write_goes_through_wordpress_as_json_with_the_right_method(): void {
		$sent = null;
		add_filter(
			'pre_http_request',
			static function ( $preempt, array $args, string $url ) use ( &$sent ) {
				$sent = array( $args, $url );
				return array(
					'headers'  => array(),
					'body'     => (string) wp_json_encode( array( 'embed_id' => 'abc-123', 'color_a' => '#000000' ) ),
					'response' => array( 'code' => 200, 'message' => 'OK' ),
					'cookies'  => array(),
					'filename' => null,
				);
			},
			20, // After the base class's catch-all, which ignores what came before it.
			3
		);

		$embed = $this->client()->update_embed( 'abc-123', new \Arkid\CatalogueLink\Api\EmbedInput( color_a: '#000000' ) );

		$this->assertSame( '#000000', $embed->color_a );
		$this->assertIsArray( $sent );
		$this->assertSame( 'PUT', $sent[0]['method'] );
		$this->assertSame( 'https://catalogue.arkid.app/api/ecom/embed/abc-123?source=woocommerce', $sent[1] );
		$this->assertSame( '{"color_a":"#000000"}', $sent[0]['body'] );
		$this->assertSame( 'application/json', $sent[0]['headers']['Content-Type'] );
		$this->assertSame( 10, $sent[0]['timeout'] );
	}

	public function test_a_write_that_arkid_refuses_with_field_errors_surfaces_them(): void {
		$this->stub_http( '/api/ecom/embed/', array( 'errors' => array( 'variants' => 'Not a variant of the product: x.' ) ), 422 );

		try {
			$this->client()->update_embed( 'abc-123', new \Arkid\CatalogueLink\Api\EmbedInput( name: 'n' ) );
			$this->fail( 'A ValidationException was expected.' );
		} catch ( \Arkid\CatalogueLink\Api\ValidationException $e ) {
			$this->assertSame( 'Not a variant of the product: x.', $e->error_for( 'variants' ) );
		}
	}

	/**
	 * The live API also sends `embed_code` — a ready-made <iframe> string. We
	 * deliberately ignore it and build our own element, because the plugin checks
	 * the host, sets a `referrerpolicy` (the recorded one has none) and takes the
	 * sandbox from one constant. Recorded so that the day it becomes the only
	 * source of the URL, this test explains the decision.
	 */
	public function test_the_embed_code_field_is_present_and_deliberately_unused(): void {
		$row = self::fixture( 'embed-list' )['data'][0];

		$this->assertArrayHasKey( 'embed_code', $row );
		$this->assertStringContainsString( '<iframe', $row['embed_code'] );

		$this->assertArrayNotHasKey( 'embed_code', ( new EmbedDto(
			embed_id: '', row_number: 0, product_name: '', brand_name: '', image: '',
			embed_url: '', embedder_url: '', created: '', modified: '', edit_url: '',
			analytics_url: '', internal_note: '', buybutton_url: '', cta_url: '',
			views: 0, author_name: '', type: '', colors: array(), tags: array()
		) )->to_array() );
	}

	/**
	 * The whole reason IframeFactory has a host allow-list. Answered empirically
	 * against the live service: every embed_url is on catalogue.arkid.app.
	 */
	public function test_every_recorded_embed_url_passes_the_host_allow_list(): void {
		$iframe = new IframeFactory( new Options() );

		foreach ( self::fixture( 'embed-list' )['data'] as $row ) {
			$this->assertNotSame(
				'',
				$iframe->viewer_url( $row['embed_url'] ),
				"The allow-list rejected a real embed_url: {$row['embed_url']}"
			);
		}
	}

	/**
	 * Thumbnails come from a DIFFERENT host than viewers. Applying the embed
	 * allow-list to images "for consistency" would blank every thumbnail, so
	 * pin the asymmetry.
	 */
	public function test_thumbnails_are_served_from_a_host_the_allow_list_does_not_cover(): void {
		$iframe = new IframeFactory( new Options() );

		foreach ( self::fixture( 'embed-list' )['data'] as $row ) {
			$this->assertStringStartsWith( 'https://cloud.arkid.app/', $row['image'] );
			$this->assertSame(
				'',
				$iframe->viewer_url( $row['image'] ),
				'Image hosts are intentionally NOT allow-listed — they are not iframe sources.'
			);
		}
	}

	/**
	 * What the host list of the pictures (`Url::THUMBNAIL_HOSTS`) was made from:
	 * every picture in the recordings of the live service is on one of its hosts, so
	 * the list hides none that ARkid sends today. The live drift test reads the same
	 * thing from the service itself.
	 */
	public function test_every_recorded_picture_is_on_a_host_the_plugin_loads_pictures_from(): void {
		$pictures = array( self::fixture( 'embed-single' )['image'] );
		foreach ( array( 'embed-list', 'product-list' ) as $name ) {
			foreach ( self::fixture( $name )['data'] as $row ) {
				$pictures[] = $row['image'];
			}
		}
		foreach ( self::fixture( 'stats' )['latest_products'] as $row ) {
			$pictures[] = $row['image'];
		}

		$this->assertGreaterThan( 5, count( $pictures ) );
		foreach ( $pictures as $picture ) {
			$this->assertSame( $picture, Url::thumbnail( $picture ), 'The picture list rejected a recorded picture: ' . $picture );
		}
	}

	/**
	 * The API writes the `?source=` of the request into embed_url; the recorded
	 * fixtures carry `?source=magento`. add_query_arg replaces rather than
	 * appends, so a stray or stale value never leaves two source parameters.
	 */
	public function test_our_source_parameter_replaces_the_one_the_api_ships(): void {
		$iframe = new IframeFactory( new Options() );

		foreach ( self::fixture( 'embed-list' )['data'] as $row ) {
			$this->assertStringContainsString( 'source=magento', $row['embed_url'] );

			$url = $iframe->viewer_url( $row['embed_url'] );

			$this->assertStringContainsString( 'source=woocommerce', $url );
			$this->assertStringNotContainsString( 'source=magento', $url );
			$this->assertSame( 1, substr_count( $url, 'source=' ), 'Exactly one source parameter.' );
		}
	}
}
