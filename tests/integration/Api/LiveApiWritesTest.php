<?php
/**
 * The plugin's client and its own checks of a write, against the live ARkid API.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Tests\Integration\Api;

use Arkid\CatalogueLink\Api\EmbedInput;
use Arkid\CatalogueLink\Api\NotFoundException;
use Arkid\CatalogueLink\Api\TransportException;
use Arkid\CatalogueLink\Api\ValidationException;

/**
 * What the plugin sends is what ARkid accepts, and what ARkid answers is what
 * the plugin reads. Only with the public fixture test key (see LiveApiTestCase):
 * ARkid stores nothing for it, so a write is answered but never read back, and
 * these tests say what the answer holds and never expect a later read to show it.
 *
 * Two kinds of test. The first runs the plugin's `Client` and checks the typed
 * answer. The second sends the same values to ARkid without the plugin's own
 * checks (`EmbedInput::errors()`) and compares the two verdicts, field by
 * field, in both directions: a value the plugin refuses that ARkid accepts
 * would shut a merchant out of something that works, and one that ARkid refuses
 * and the plugin lets through only costs a request and is reported by ARkid's
 * own message.
 *
 * @group live-api
 */
final class LiveApiWritesTest extends LiveApiTestCase {

	private const NO_SUCH_UUID = '00000000-0000-1000-8000-000000000000';

	public function test_a_look_is_written_and_the_answer_holds_it(): void {
		$viewer = $this->plain_viewer();
		$ids    = array_column( $viewer->all_colors, 'variant_id' );

		$answer = $this->client()->update_embed(
			$viewer->embed_id,
			new EmbedInput(
				color_a:     '#ABCDEF',
				color_b:     '#102030',
				environment: 'env0',
				variants:    array_slice( array_reverse( $ids ), 0, 2 )
			)
		);

		// Lower case, as the plugin sends it and as ARkid keeps it.
		$this->assertSame( '#abcdef', $answer->color_a );
		$this->assertSame( '#102030', $answer->color_b );
		$this->assertSame( 'env0', $answer->environment );
		$this->assertSame( array_slice( array_reverse( $ids ), 0, 2 ), array_slice( $answer->variants, 0, 2 ) );
		$this->assertCount( 2, $answer->variants );
		$this->assertCount( 2, $answer->colors, 'The viewer shows the two colours that were asked for.' );
		$this->assertCount( count( $ids ), $answer->all_colors, 'Every colour of the product is still listed, shown or not.' );
		$this->assertTrue( $answer->can_edit );
		$this->assertSame( $viewer->embed_id, $answer->embed_id );

		$put = $this->sent( 'PUT' )[0];
		$this->assertSame( '/api/ecom/embed/' . $viewer->embed_id, $put['path'] );
		$this->assertSame( 'source=woocommerce', $put['query'] );
		$this->assertSame(
			array(
				'color_a'     => '#abcdef',
				'color_b'     => '#102030',
				'environment' => 'env0',
				'variants'    => array_slice( array_reverse( $ids ), 0, 2 ),
			),
			$put['sent']
		);
		$this->assertSame( 200, $put['status'] );
	}

	public function test_a_write_is_answered_but_never_readable_afterwards(): void {
		$viewer = $this->plain_viewer();

		$answer = $this->client()->update_embed( $viewer->embed_id, new EmbedInput( color_a: '#123456', environment: 'env0' ) );
		$this->assertSame( '#123456', $answer->color_a );

		// What the plugin must not rely on with this key: the fixtures stay as they were.
		$again = $this->client()->get_embed( $viewer->embed_id );
		$this->assertSame( $viewer->color_a, $again->color_a );
		$this->assertSame( $viewer->environment, $again->environment );
	}

	public function test_a_page_address_is_written_trimmed_and_an_address_that_is_there_is_kept(): void {
		$viewer = $this->plain_viewer();

		$answer = $this->client()->update_embed( $viewer->embed_id, new EmbedInput( embedder_url: "  https://shop.example/p/1\n" ) );
		$this->assertSame( 'https://shop.example/p/1', $answer->embedder_url );
		$this->assertSame( array( 'embedder_url' => 'https://shop.example/p/1' ), $this->sent( 'PUT' )[0]['sent'] );

		$addressed = $this->addressed_viewer();
		$kept      = $this->client()->update_embed( $addressed->embed_id, new EmbedInput( embedder_url: 'https://other.example/p/2' ) );
		$this->assertSame( $addressed->embedder_url, $kept->embedder_url, 'ARkid keeps the page address a viewer already has.' );
	}

	public function test_an_empty_write_is_a_no_op_the_plugin_can_send(): void {
		$viewer = $this->plain_viewer();

		$answer = $this->client()->update_embed( $viewer->embed_id, new EmbedInput() );

		$this->assertSame( array(), $this->sent( 'PUT' )[0]['sent'] );
		$this->assertSame( $viewer->color_a, $answer->color_a );
		$this->assertSame( $viewer->modified, $answer->modified, 'A write that changes nothing does not move `modified`.' );
	}

	public function test_a_viewer_is_created_from_a_catalogue_product_and_the_answer_parses(): void {
		$product = null;
		foreach ( $this->client()->list_products() as $candidate ) {
			if ( count( $candidate->variants ) >= 2 ) {
				$product = $candidate;
				break;
			}
		}
		$this->assertNotNull( $product, 'The fixture catalogue has a product with two colours.' );
		$ids = $product->variant_ids();

		$minimal = $this->client()->create_embed( new EmbedInput( product_id: $product->product_id ) );
		$this->assertSame( $product->product_id, $minimal->product_id );
		$this->assertMatchesRegularExpression( '/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/', $minimal->embed_id );
		$this->assertTrue( $minimal->can_edit );
		$this->assertCount( count( $ids ), $minimal->colors, 'Without `variants` a viewer shows every colour, as the configurator does.' );
		$this->assertSame( $product->color_a, $minimal->color_a );
		$this->assertSame( $product->environment, $minimal->environment );
		$this->assertStringStartsWith( 'https://catalogue.arkid.app/embed/', $minimal->embed_url );
		$this->assertStringContainsString( 'source=woocommerce', $minimal->embed_url );

		$full = $this->client()->create_embed(
			new EmbedInput(
				product_id:   strtoupper( $product->product_id ),
				name:         'Created via WooCommerce extension',
				color_a:      '#101010',
				color_b:      '#202020',
				environment:  'env0',
				variants:     array( $ids[1], $ids[0] ),
				embedder_url: 'https://shop.example/p/2'
			)
		);
		$this->assertSame( array( $ids[1], $ids[0] ), array_slice( $full->variants, 0, 2 ) );
		$this->assertSame( '#101010', $full->color_a );
		$this->assertSame( '#202020', $full->color_b );
		$this->assertSame( 'env0', $full->environment );
		$this->assertSame( 'https://shop.example/p/2', $full->embedder_url );
		$this->assertSame( 'Created via WooCommerce extension', $full->internal_note );

		$post = $this->sent( 'POST' )[1];
		$this->assertSame( 201, $post['status'] );
		$this->assertSame( strtolower( $product->product_id ), $post['sent']['product_id'], 'The id goes out in lower case.' );

		// Made for this key and stored nowhere: the plugin must cope with a viewer
		// it has just been told about and cannot ask for again.
		$this->expectException( NotFoundException::class );
		$this->client()->get_embed( $full->embed_id );
	}

	/**
	 * The refusals the plugin turns into a ValidationException with the field
	 * and the words ARkid used. The values pass the plugin's own check, so they
	 * reach ARkid.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function refusals_of_arkid(): array {
		return array(
			'an environment that does not exist' => array( array( 'environment' => 'nope' ), 'environment' ),
			'a colour that is not the product\'s' => array( array( 'variants' => array( self::NO_SUCH_UUID ) ), 'variants' ),
		);
	}

	/**
	 * @dataProvider refusals_of_arkid
	 *
	 * @param array<string, mixed> $fields The fields.
	 */
	public function test_a_422_of_arkid_reaches_the_caller_per_field(array $fields, string $field): void {
		$viewer = $this->plain_viewer();

		try {
			$this->client()->update_embed( $viewer->embed_id, new EmbedInput( ...$fields ) );
			$this->fail( 'ARkid was expected to refuse.' );
		} catch ( ValidationException $e ) {
			$this->assertSame( 422, $e->status() );
			$this->assertSame( array( $field ), array_keys( $e->errors() ) );
			$this->assertNotSame( '', $e->error_for( $field ) );
		}

		$this->assertSame( 422, $this->sent( 'PUT' )[0]['status'], 'It was ARkid that refused, not the plugin.' );
	}

	public function test_the_list_of_environments_in_the_answer_is_the_list_arkid_offers(): void {
		$viewer = $this->plain_viewer();

		[ , $answer ] = $this->raw( 'PUT', 'embed/' . $viewer->embed_id, array( 'environment' => 'nope' ) );
		$said         = (string) ( $answer['errors']['environment'] ?? '' );
		$this->assertStringStartsWith( 'One of ', $said );
		$named = array_map( 'trim', explode( ',', substr( $said, strlen( 'One of ' ), -1 ) ) );
		$offered      = array_map( static fn( $e ): string => $e->environment, $this->client()->list_environments( 'en_US' ) );

		$this->assertEqualsCanonicalizing( $offered, $named, 'What the environment list offers is what a write accepts.' );
	}

	/**
	 * Every field's refusal as ARkid says it when the plugin's check is switched
	 * off: the answer the plugin would turn into a message if one of its checks
	 * ever let the value through. The request is the plugin's own, with one field
	 * of its body replaced on the way out.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function bodies_the_plugin_would_not_send(): array {
		return array(
			'a colour in three digits'     => array( array( 'color_a' => '#abc' ), 'color_a' ),
			'a background that is a word'  => array( array( 'color_b' => 'red' ), 'color_b' ),
			'no variants'                  => array( array( 'variants' => array() ), 'variants' ),
			'an address that is a script'  => array( array( 'embedder_url' => 'javascript:alert(1)' ), 'embedder_url' ),
			'a field of the viewer'        => array( array( 'embed_id' => self::NO_SUCH_UUID ), 'embed_id' ),
			'a field nobody knows'         => array( array( 'foo' => 1 ), 'foo' ),
		);
	}

	/**
	 * @dataProvider bodies_the_plugin_would_not_send
	 *
	 * @param array<string, mixed> $replace The field that replaces the body.
	 */
	public function test_the_client_reads_a_422_of_arkid_it_was_not_expecting(array $replace, string $field): void {
		$viewer = $this->plain_viewer();

		// Replaces the body on its way out, after the plugin's own check.
		$swap = static function ( array $args ) use ( $replace ): array {
			if ( is_string( $args['body'] ?? null ) && 'PUT' === ( $args['method'] ?? '' ) ) {
				$args['body'] = (string) wp_json_encode( $replace );
			}
			return $args;
		};
		add_filter( 'http_request_args', $swap );

		try {
			$this->client()->update_embed( $viewer->embed_id, new EmbedInput( color_a: '#112233' ) );
			$this->fail( 'ARkid was expected to refuse.' );
		} catch ( ValidationException $e ) {
			$this->assertSame( 422, $e->status() );
			$this->assertArrayHasKey( $field, $e->errors() );
			$this->assertNotSame( '', $e->error_for( $field ) );
		} finally {
			remove_filter( 'http_request_args', $swap );
		}
	}

	public function test_a_body_that_is_not_json_is_a_415_the_client_does_not_mistake_for_a_refusal(): void {
		$viewer = $this->plain_viewer();

		$wrong_type = static function ( array $args ): array {
			if ( 'PUT' === ( $args['method'] ?? '' ) ) {
				$args['headers']['Content-Type'] = 'application/x-www-form-urlencoded';
			}
			return $args;
		};
		add_filter( 'http_request_args', $wrong_type );

		try {
			$this->client()->update_embed( $viewer->embed_id, new EmbedInput( color_a: '#112233' ) );
			$this->fail( 'ARkid was expected to refuse.' );
		} catch ( TransportException $e ) {
			$this->assertSame( 415, $e->getCode() );
		} finally {
			remove_filter( 'http_request_args', $wrong_type );
		}

		$this->assertSame( array( 'body' ), array_keys( $this->sent( 'PUT' )[0]['body']['errors'] ) );
	}

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function ids_of_no_viewer(): array {
		return array(
			'a UUID that no viewer has'  => array( self::NO_SUCH_UUID ),
			'a word'                     => array( 'xyz' ),
			'22 characters of no viewer' => array( 'AAAAAAAAAAAAAAAAAAAAAA' ),
		);
	}

	/**
	 * @dataProvider ids_of_no_viewer
	 */
	public function test_a_write_to_a_viewer_that_does_not_exist_is_a_404_the_client_names(string $id): void {
		try {
			$this->client()->update_embed( $id, new EmbedInput( color_a: '#111111' ) );
			$this->fail( 'ARkid was expected to answer 404.' );
		} catch ( NotFoundException $e ) {
			$this->assertSame( 404, $e->status() );
			$this->assertSame( 'Viewer not found (HTTP 404).', $e->getMessage() );
		}

		$this->assertSame( 404, $this->sent( 'PUT' )[0]['status'], 'It was ARkid that answered, not the plugin.' );
	}

	public function test_a_viewer_of_no_product_is_a_422_on_create(): void {
		try {
			$this->client()->create_embed( new EmbedInput( product_id: self::NO_SUCH_UUID ) );
			$this->fail( 'ARkid was expected to refuse.' );
		} catch ( ValidationException $e ) {
			$this->assertSame( 'Not a product the API lists for this organisation.', $e->error_for( 'product_id' ) );
		}
	}

	/**
	 * What ARkid says to a PUT of one field, and what the plugin's `EmbedInput`
	 * says to the same value. `both` accept it, `neither` does, `arkid` only
	 * ARkid refuses it (the plugin cannot know it: the list of environments, a
	 * colour of the product), and the routes that call the client close that gap
	 * (see LiveRestWritesTest). A value that the plugin refuses and ARkid takes
	 * does not appear, and the test fails if one ever does.
	 *
	 * @return array<string, array{0: string, 1: mixed, 2: string}> Field, value, who refuses.
	 */
	public static function verdicts(): array {
		$cases = array();

		foreach ( array( 'color_a', 'color_b' ) as $field ) {
			foreach ( array( '#112233', '#ABCDEF', '#abcdef', '#000000', '#FfFfFf' ) as $value ) {
				$cases[ "$field $value" ] = array( $field, $value, 'both' );
			}
			foreach ( array( '#abc', '#12345', '#1234567', '#12345g', '112233', 'red', '', ' #112233', '#112233 ', "#112233\n", "\n#112233", '#１２３４５６', 'rgb(1,2,3)' ) as $value ) {
				$cases[ "$field " . wp_json_encode( $value ) ] = array( $field, $value, 'neither' );
			}
		}

		foreach ( array( 'env1', 'env2', 'env3', 'env9', 'env10', 'env11', 'env12', 'env13', 'env0', 'env4', 'env6', 'env8', 'env14', 'env15', 'env17' ) as $value ) {
			$cases[ "environment $value" ] = array( 'environment', $value, 'both' );
		}
		foreach ( array( 'nope', 'env99', 'ENV9', 'env', '9' ) as $value ) {
			$cases[ "environment $value" ] = array( 'environment', $value, 'arkid' );
		}
		foreach ( array( '', 'env 9', 'env9 ', 'env.9', str_repeat( 'e', 33 ) ) as $value ) {
			$cases[ 'environment ' . wp_json_encode( $value ) ] = array( 'environment', $value, 'neither' );
		}

		$long   = static fn( int $length, string $pad = 'a' ): string => 'https://a.example/' . str_repeat( $pad, $length - 18 );
		$urls_ok = array(
			'https://shop.example/p/1',
			'http://shop.example',
			'HTTPS://SHOP.EXAMPLE/X',
			'  https://shop.example/p/1  ',
			"\thttps://shop.example/\n",
			'https://shop.example/ü?x=1&y=2#z',
			$long( 510 ),
			$long( 510, 'ü' ),
			'https://localhost:8888/product/chair/',
		);
		foreach ( $urls_ok as $value ) {
			$cases[ 'embedder_url ' . mb_substr( (string) wp_json_encode( $value ), 0, 60 ) . ' (' . mb_strlen( $value ) . ')' ] = array( 'embedder_url', $value, 'both' );
		}
		$urls_bad = array(
			$long( 511 ),
			$long( 511, 'ü' ),
			'ftp://shop.example/x',
			'javascript:alert(1)',
			'data:text/html,x',
			'https://',
			'https:// x',
			'https://a b',
			"https://a.example/\nb",
			'//shop.example',
			'shop.example/p',
			'',
			'   ',
			'mailto:a@b.example',
		);
		foreach ( $urls_bad as $value ) {
			$cases[ 'embedder_url ' . mb_substr( (string) wp_json_encode( $value ), 0, 60 ) . ' (' . mb_strlen( $value ) . ')' ] = array( 'embedder_url', $value, 'neither' );
		}

		foreach ( array( 'x', '', str_repeat( 'a', 255 ), str_repeat( 'ü', 255 ), 'Created via WooCommerce extension' ) as $value ) {
			$cases[ 'name ' . mb_strlen( $value ) . ' ' . mb_substr( $value, 0, 12 ) ] = array( 'name', $value, 'both' );
		}
		foreach ( array( str_repeat( 'a', 256 ), str_repeat( 'ü', 256 ) ) as $value ) {
			$cases[ 'name ' . mb_strlen( $value ) . ' ' . mb_substr( $value, 0, 12 ) ] = array( 'name', $value, 'neither' );
		}

		$cases['product_id on an update'] = array( 'product_id', self::NO_SUCH_UUID, 'neither' );

		return $cases;
	}

	/**
	 * @dataProvider verdicts
	 *
	 * @param mixed $value The value of the field.
	 */
	public function test_the_plugin_and_arkid_give_the_same_verdict_on_a_field(string $field, mixed $value, string $who_refuses): void {
		$viewer = $this->plain_viewer();

		$local = ( new EmbedInput( ...array( $field => $value ) ) )->errors( false );
		[ $status, $answer ] = $this->raw( 'PUT', 'embed/' . $viewer->embed_id, array( $field => $value ) );

		$arkid_refuses  = 422 === $status;
		$plugin_refuses = array() !== $local;

		$this->assertContains( $status, array( 200, 422 ), 'ARkid answered ' . $status . ': ' . wp_json_encode( $answer ) );
		$this->assertSame(
			$who_refuses,
			match ( true ) {
				$arkid_refuses && $plugin_refuses => 'neither',
				$arkid_refuses                    => 'arkid',
				$plugin_refuses                   => 'plugin',
				default                           => 'both',
			},
			'`both` accept, `neither` does, `arkid` only ARkid refuses, `plugin` only the plugin refuses. ARkid said ' . wp_json_encode( $answer ) . ', the plugin said ' . wp_json_encode( $local )
		);

		if ( $arkid_refuses && $plugin_refuses ) {
			$this->assertArrayHasKey( $field, $answer['errors'] ?? array(), 'ARkid names the same field.' );
			$this->assertArrayHasKey( $field, $local, 'The plugin names the same field.' );
		}
	}

	/**
	 * The colours of a viewer, as a list of variants.
	 *
	 * @return array<string, array{0: string, 1: string}> Label, what to send (`all`, `first`, `reversed`, `upper`, `empty`, `twice`, `foreign`, `mixed`, `word`, `object`), who refuses.
	 */
	public static function variant_verdicts(): array {
		return array(
			'every colour in order'        => array( 'all', 'both' ),
			'one colour'                   => array( 'first', 'both' ),
			'every colour reversed'        => array( 'reversed', 'both' ),
			'ids in upper case'            => array( 'upper', 'both' ),
			'none'                         => array( 'empty', 'neither' ),
			'one colour twice'             => array( 'twice', 'neither' ),
			'a colour of no product'       => array( 'foreign', 'arkid' ),
			'a colour and one of no product' => array( 'mixed', 'arkid' ),
			'a word'                       => array( 'word', 'neither' ),
			'an object, not a list'        => array( 'object', 'neither' ),
		);
	}

	/**
	 * @dataProvider variant_verdicts
	 */
	public function test_the_plugin_and_arkid_give_the_same_verdict_on_the_colours(string $kind, string $who_refuses): void {
		$viewer = $this->plain_viewer();
		$ids    = array_column( $viewer->all_colors, 'variant_id' );

		$variants = match ( $kind ) {
			'all'      => $ids,
			'first'    => array( $ids[0] ),
			'reversed' => array_reverse( $ids ),
			'upper'    => array_map( 'strtoupper', $ids ),
			'empty'    => array(),
			'twice'    => array( $ids[0], $ids[0] ),
			'foreign'  => array( self::NO_SUCH_UUID ),
			'mixed'    => array( $ids[0], self::NO_SUCH_UUID ),
			'word'     => array( 'abc' ),
			default    => array( 'a' => $ids[0] ),
		};

		$local = ( new EmbedInput( variants: $variants ) )->errors( false );
		[ $status, $answer ] = $this->raw( 'PUT', 'embed/' . $viewer->embed_id, array( 'variants' => $variants ) );

		$arkid_refuses  = 422 === $status;
		$plugin_refuses = array() !== $local;

		$this->assertSame(
			$who_refuses,
			match ( true ) {
				$arkid_refuses && $plugin_refuses => 'neither',
				$arkid_refuses                    => 'arkid',
				$plugin_refuses                   => 'plugin',
				default                           => 'both',
			},
			'ARkid said ' . wp_json_encode( $answer ) . ', the plugin said ' . wp_json_encode( $local )
		);

		if ( 200 === $status && 'reversed' === $kind ) {
			$this->assertSame( array_reverse( $ids ), $answer['variants'], 'ARkid keeps the order that was sent.' );
		}
	}

	/**
	 * @return array<string, array{0: string, 1: mixed, 2: string}> Label, product, who refuses.
	 */
	public static function product_verdicts(): array {
		return array(
			'a product of the catalogue' => array( 'listed', 'both' ),
			'the same in upper case'     => array( 'upper', 'both' ),
			'a UUID of no product'       => array( 'foreign', 'arkid' ),
			'a word'                     => array( 'word', 'neither' ),
			'the 22 characters of a UUID' => array( 'short', 'neither' ),
			'none'                       => array( 'none', 'neither' ),
		);
	}

	/**
	 * @dataProvider product_verdicts
	 */
	public function test_the_plugin_and_arkid_give_the_same_verdict_on_the_product_of_a_create(string $kind, string $who_refuses): void {
		$listed = $this->client()->list_products()[0]->product_id;

		$product = match ( $kind ) {
			'listed'  => $listed,
			'upper'   => strtoupper( $listed ),
			'foreign' => self::NO_SUCH_UUID,
			'word'    => 'abc',
			'short'   => 'AAAAAAAAAAAAAAAAAAAAAA',
			default   => null,
		};

		$local = ( new EmbedInput( product_id: $product ) )->errors( true );
		[ $status, $answer ] = $this->raw( 'POST', 'embed', null === $product ? array() : array( 'product_id' => $product ) );

		$arkid_refuses  = 422 === $status;
		$plugin_refuses = array() !== $local;

		$this->assertContains( $status, array( 201, 422 ), 'ARkid answered ' . $status . ': ' . wp_json_encode( $answer ) );
		$this->assertSame(
			$who_refuses,
			match ( true ) {
				$arkid_refuses && $plugin_refuses => 'neither',
				$arkid_refuses                    => 'arkid',
				$plugin_refuses                   => 'plugin',
				default                           => 'both',
			},
			'ARkid said ' . wp_json_encode( $answer ) . ', the plugin said ' . wp_json_encode( $local )
		);
	}

	/**
	 * The ids a path takes: the plugin refuses an id before it asks, so that an id
	 * with a slash or a dot never becomes a different path. ARkid answers 404 to
	 * everything that is not one of its ids, so the two agree wherever the plugin
	 * lets an id through, and where the plugin refuses, ARkid has no such viewer.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function ids_for_a_path(): array {
		return array(
			'a UUID'             => array( '6574d6b9-db68-11f1-d179-937dd7b48e22' ),
			'a UUID in capitals' => array( '6574D6B9-DB68-11F1-D179-937DD7B48E22' ),
			'the 22 characters'  => array( 'UaRQxyscOGPd1X8BBTcR53' ),
		);
	}

	/**
	 * @dataProvider ids_for_a_path
	 */
	public function test_every_form_of_a_viewer_id_that_the_plugin_lets_through_is_one_arkid_reads(string $id): void {
		$this->assertSame( '6574d6b9-db68-11f1-d179-937dd7b48e22', $this->client()->get_embed( $id )->embed_id );
	}
}
