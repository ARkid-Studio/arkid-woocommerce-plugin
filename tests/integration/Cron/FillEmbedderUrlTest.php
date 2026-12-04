<?php
/**
 * Sending the page of a product to the viewer it shows, when the merchant asked
 * for it.
 *
 * ARkid is stubbed by method and path, so the read of the viewer is never
 * mistaken for the write, and what reached it can be read back.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Tests\Integration\Cron;

use Arkid\CatalogueLink\Api\ClientFactory;
use Arkid\CatalogueLink\Api\EmbedDto;
use Arkid\CatalogueLink\Cron\FillEmbedderUrl;
use Arkid\CatalogueLink\Cron\RefreshEmbeds;
use Arkid\CatalogueLink\Links\LinkService;
use Arkid\CatalogueLink\PostMeta;
use Arkid\CatalogueLink\Settings\ApiKey;
use Arkid\CatalogueLink\Settings\Options;
use Arkid\CatalogueLink\Tests\Integration\TestCase;

final class FillEmbedderUrlTest extends TestCase {

	private const EMBED = '0af0878e-61df-11f0-f6a5-59a3f4f8cd3e';

	/**
	 * The address the shop answers on in these tests. The test site itself is
	 * `localhost`, which is never sent.
	 */
	private const SHOP = 'https://shop.example';

	/**
	 * What reached ARkid: method, path and decoded JSON body.
	 *
	 * @var array<int, array{method: string, path: string, body: array<string, mixed>}>
	 */
	private array $sent = array();

	/**
	 * The viewer as ARkid has it.
	 *
	 * @var array<string, mixed>
	 */
	private array $viewer = array();

	/**
	 * What ARkid answers the write with.
	 */
	private int $write_status = 200;

	/**
	 * What WooCommerce's log was told.
	 *
	 * @var array<int, array{level: string, message: string, context: array<string, mixed>}>
	 */
	private array $logged = array();

	/**
	 * Run while ARkid is being asked for the viewer, to change what happens meanwhile.
	 */
	private ?\Closure $meanwhile = null;

	public function set_up(): void {
		parent::set_up();

		$this->sent         = array();
		$this->logged       = array();
		$this->write_status = 200;
		$this->meanwhile    = null;
		$this->viewer       = array_merge(
			$this->embed_payload( self::EMBED, 'https://catalogue.arkid.app/embed/CvCHjmHfEfD2pVmj9PjNPg' ),
			array(
				'embedder_url' => '',
				'can_edit'     => true,
			)
		);

		$this->set_api_key( 'test-key' );
		$this->site_is( self::SHOP );
		add_filter( 'pre_http_request', array( $this, 'answer_as_arkid' ), 20, 3 );
		// WooCommerce's logger asks this before it writes, and a filter that answers
		// null keeps the line out of the files of the test site.
		add_filter( 'woocommerce_logger_log_message', array( $this, 'catch_log' ), 10, 3 );
	}

	public function tear_down(): void {
		remove_filter( 'pre_http_request', array( $this, 'answer_as_arkid' ), 20 );
		remove_filter( 'woocommerce_logger_log_message', array( $this, 'catch_log' ), 10 );
		remove_all_filters( 'arkid_catalogue_link_embedder_url_environments' );
		remove_all_filters( 'pre_option_home' );
		delete_option( Options::OPTION_KEY );
		delete_option( ApiKey::SETTING );
		as_unschedule_all_actions( FillEmbedderUrl::HOOK );
		as_unschedule_all_actions( RefreshEmbeds::HOOK_PRODUCT );
		parent::tear_down();
	}

	/**
	 * @param mixed                $message
	 * @param mixed                $level
	 * @param array<string, mixed> $context
	 *
	 * @return null Nothing: WooCommerce then writes no line to the files of the test site.
	 */
	public function catch_log( $message, $level, $context ) {
		$line = array(
			'level'   => is_string( $level ) ? $level : '',
			'message' => is_string( $message ) ? $message : '',
			'context' => $context,
		);
		// WooCommerce asks once for each of its handlers: a line is one line.
		if ( ! in_array( $line, $this->logged, true ) ) {
			$this->logged[] = $line;
		}

		return null;
	}

	/**
	 * @param mixed                $preempt
	 * @param array<string, mixed> $args
	 *
	 * @return array<string, mixed>|false
	 */
	public function answer_as_arkid( $preempt, $args, string $url ) {
		if ( ! str_contains( $url, 'catalogue.arkid.app' ) ) {
			return $preempt;
		}

		$method = strtoupper( is_string( $args['method'] ?? null ) ? $args['method'] : 'GET' );
		$body   = json_decode( is_string( $args['body'] ?? null ) ? $args['body'] : '', true );

		$this->sent[] = array(
			'method' => $method,
			'path'   => (string) wp_parse_url( $url, PHP_URL_PATH ),
			'body'   => is_array( $body ) ? $body : array(),
		);

		if ( 'PUT' === $method ) {
			if ( 200 !== $this->write_status ) {
				return $this->reply( $this->write_status, array( 'errors' => array( 'embedder_url' => 'Refused.' ) ) );
			}

			return $this->reply( 200, array_merge( $this->viewer, is_array( $body ) ? $body : array() ) );
		}

		if ( null !== $this->meanwhile ) {
			( $this->meanwhile )();
		}

		return $this->reply( 200, $this->viewer );
	}

	/**
	 * @param array<string, mixed> $body
	 *
	 * @return array<string, mixed>
	 */
	private function reply( int $status, array $body ): array {
		return array(
			'headers'  => array(),
			'body'     => (string) wp_json_encode( $body ),
			'response' => array(
				'code'    => $status,
				'message' => '',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	/**
	 * Put the shop at an address, which is where the permalink of a product is made.
	 */
	private function site_is( string $address ): void {
		remove_all_filters( 'pre_option_home' );
		add_filter( 'pre_option_home', static fn(): string => $address );
	}

	private function worker(): FillEmbedderUrl {
		return new FillEmbedderUrl( new ClientFactory( new ApiKey() ), new Options() );
	}

	private function turn_on(): void {
		$this->set_api_key( 'test-key' );
		update_option( Options::OPTION_KEY, array( 'fill_embedder_url' => 'yes' ) );
	}

	private function product( string $status = 'publish', string $password = '' ): int {
		$id = (int) self::factory()->post->create(
			array(
				'post_type'     => 'product',
				'post_status'   => $status,
				'post_title'    => 'Test Chair',
				'post_password' => $password,
			)
		);
		update_post_meta( $id, PostMeta::KEY_EMBED_ID, self::EMBED );

		return $id;
	}

	private function queued( int $product_id ): bool {
		return (bool) as_has_scheduled_action( FillEmbedderUrl::HOOK, array( 'product_id' => $product_id ), RefreshEmbeds::GROUP );
	}

	/**
	 * @return array<int, array{method: string, path: string, body: array<string, mixed>}>
	 */
	private function writes(): array {
		return array_values( array_filter( $this->sent, static fn( array $request ): bool => 'GET' !== $request['method'] ) );
	}

	// ---- The setting ---------------------------------------------------------

	public function test_the_page_address_is_not_sent_unless_the_merchant_turned_it_on(): void {
		$this->assertFalse( ( new Options() )->fill_embedder_url() );

		foreach ( array( 'no', '', 'on', '1', true, array( 'yes' ) ) as $value ) {
			update_option( Options::OPTION_KEY, array( 'fill_embedder_url' => $value ) );
			$this->assertFalse( ( new Options() )->fill_embedder_url(), 'Only "yes" is yes: ' . wp_json_encode( $value ) );
		}

		$this->turn_on();
		$this->assertTrue( ( new Options() )->fill_embedder_url() );
	}

	public function test_the_setting_is_a_checkbox_that_is_off_and_says_what_it_sends(): void {
		$field = ( new \Arkid\CatalogueLink\Settings\IntegrationSettings() )->form_fields['fill_embedder_url'];

		$this->assertSame( 'checkbox', $field['type'] );
		$this->assertSame( 'no', $field['default'] );
		$this->assertStringContainsString( 'address of your site', (string) $field['description'] );
		$this->assertStringContainsString( 'WP_ENVIRONMENT_TYPE', (string) $field['description'] );
		$this->assertStringContainsString( 'localhost or with a port', (string) $field['description'] );
	}

	public function test_with_the_setting_off_linking_a_viewer_queues_nothing_and_asks_for_nothing_more(): void {
		$product_id = (int) self::factory()->post->create( array( 'post_type' => 'product', 'post_status' => 'publish' ) );

		( new LinkService( new ClientFactory( new ApiKey() ) ) )->link( $product_id, self::EMBED );

		$this->assertFalse( $this->queued( $product_id ) );
		$this->assertSame( array( 'GET' ), array_column( $this->sent, 'method' ), 'Only the read that linking has always made.' );
	}

	// ---- Queueing ------------------------------------------------------------

	public function test_linking_a_viewer_without_an_address_queues_the_page_of_the_product(): void {
		$this->turn_on();
		$product_id = (int) self::factory()->post->create( array( 'post_type' => 'product', 'post_status' => 'publish' ) );

		( new LinkService( new ClientFactory( new ApiKey() ) ) )->link( $product_id, self::EMBED );

		$this->assertTrue( $this->queued( $product_id ) );
		$this->assertSame( array( 'GET' ), array_column( $this->sent, 'method' ), 'The save waits for no write: it is queued.' );
	}

	public function test_a_viewer_that_has_an_address_is_not_queued_for(): void {
		$this->turn_on();
		$this->viewer['embedder_url'] = 'https://shop.example/first-product/';
		$product_id                   = (int) self::factory()->post->create( array( 'post_type' => 'product', 'post_status' => 'publish' ) );

		( new LinkService( new ClientFactory( new ApiKey() ) ) )->link( $product_id, self::EMBED );

		$this->assertFalse( $this->queued( $product_id ) );
	}

	public function test_a_viewer_of_only_white_space_counts_as_one_without_an_address(): void {
		$this->turn_on();
		$this->viewer['embedder_url'] = "  \n ";
		$product_id                   = (int) self::factory()->post->create( array( 'post_type' => 'product', 'post_status' => 'publish' ) );

		( new LinkService( new ClientFactory( new ApiKey() ) ) )->link( $product_id, self::EMBED );

		$this->assertTrue( $this->queued( $product_id ), 'ARkid counts it as none too.' );
	}

	public function test_a_viewer_the_key_may_not_change_is_not_queued_for(): void {
		$this->turn_on();
		$this->viewer['can_edit'] = false;
		$product_id               = (int) self::factory()->post->create( array( 'post_type' => 'product', 'post_status' => 'publish' ) );

		( new LinkService( new ClientFactory( new ApiKey() ) ) )->link( $product_id, self::EMBED );

		$this->assertFalse( $this->queued( $product_id ) );
	}

	public function test_a_viewer_ARkid_could_not_be_asked_about_is_not_queued_for(): void {
		$this->turn_on();
		$this->viewer = array( 'errors' => array( 'server' => 'down' ) );
		add_filter(
			'pre_http_request',
			fn() => $this->reply( 503, array() ),
			30
		);
		$product_id = (int) self::factory()->post->create( array( 'post_type' => 'product', 'post_status' => 'publish' ) );

		( new LinkService( new ClientFactory( new ApiKey() ) ) )->link( $product_id, self::EMBED );

		$this->assertFalse( $this->queued( $product_id ) );
	}

	public function test_a_product_is_queued_once(): void {
		$this->turn_on();
		$product_id = (int) self::factory()->post->create( array( 'post_type' => 'product', 'post_status' => 'publish' ) );
		$service    = new LinkService( new ClientFactory( new ApiKey() ) );

		$service->link( $product_id, self::EMBED );
		$service->link( $product_id, self::EMBED );

		$actions = as_get_scheduled_actions(
			array(
				'hook'   => FillEmbedderUrl::HOOK,
				'args'   => array( 'product_id' => $product_id ),
				'status' => \ActionScheduler_Store::STATUS_PENDING,
			),
			'ids'
		);
		$this->assertCount( 1, $actions );
	}

	public function test_the_daily_refresh_offers_the_page_of_a_product_that_has_been_published_since(): void {
		$this->turn_on();
		$product_id = $this->product( 'draft' );
		$this->assertFalse( $this->queued( $product_id ) );

		( new RefreshEmbeds( new ClientFactory( new ApiKey() ) ) )->refresh_product( $product_id );

		$this->assertTrue( $this->queued( $product_id ) );
	}

	public function test_a_site_that_is_not_a_production_site_queues_nothing(): void {
		$this->turn_on();
		add_filter( 'arkid_catalogue_link_embedder_url_environments', static fn(): array => array( 'staging' ) );
		$product_id = (int) self::factory()->post->create( array( 'post_type' => 'product', 'post_status' => 'publish' ) );

		( new LinkService( new ClientFactory( new ApiKey() ) ) )->link( $product_id, self::EMBED );

		$this->assertFalse( $this->queued( $product_id ) );
	}

	// ---- The worker ----------------------------------------------------------

	public function test_the_worker_sends_the_page_of_the_product_and_nothing_else(): void {
		$this->turn_on();
		$product_id = $this->product();

		$this->worker()->fill( $product_id );

		$this->assertSame( array( 'GET', 'PUT' ), array_column( $this->sent, 'method' ), 'The viewer is read afresh, then written.' );
		$this->assertSame( '/api/ecom/embed/' . self::EMBED, $this->sent[1]['path'] );
		$this->assertSame( array( 'embedder_url' => get_permalink( $product_id ) ), $this->sent[1]['body'] );
		$this->assertStringStartsWith( self::SHOP . '/', get_permalink( $product_id ) );
		$this->assertSame( array(), $this->logged );
	}

	public function test_the_worker_does_nothing_with_the_setting_off(): void {
		$product_id = $this->product();

		$this->worker()->fill( $product_id );

		$this->assertSame( array(), $this->sent );
	}

	public function test_the_worker_is_run_by_action_scheduler_under_its_hook(): void {
		$this->turn_on();
		$product_id = $this->product();

		// The plugin registered its worker when it booted: this is the call
		// Action Scheduler makes.
		do_action( FillEmbedderUrl::HOOK, $product_id );

		$this->assertCount( 1, $this->writes() );
	}

	public function test_the_worker_does_not_write_to_a_viewer_that_has_got_an_address_meanwhile(): void {
		$this->turn_on();
		$product_id                   = $this->product();
		$this->viewer['embedder_url'] = 'https://shop.example/another-product/';

		$this->worker()->fill( $product_id );

		$this->assertSame( array(), $this->writes(), 'ARkid keeps the first address, and so does the plugin.' );
	}

	public function test_the_worker_does_not_write_to_a_viewer_the_key_may_not_change(): void {
		$this->turn_on();
		$product_id               = $this->product();
		$this->viewer['can_edit'] = false;

		$this->worker()->fill( $product_id );

		$this->assertSame( array(), $this->writes() );
	}

	public function test_a_site_that_is_not_a_production_site_sends_nothing_even_when_it_was_queued_before(): void {
		$this->turn_on();
		$product_id = $this->product();
		add_filter( 'arkid_catalogue_link_embedder_url_environments', static fn(): array => array( 'staging' ) );

		$this->worker()->fill( $product_id );

		$this->assertSame( array(), $this->sent );
	}

	public function test_a_filter_that_answers_nothing_sensible_allows_no_site(): void {
		$this->turn_on();
		$product_id = $this->product();
		add_filter( 'arkid_catalogue_link_embedder_url_environments', static fn() => 'production' );

		$this->worker()->fill( $product_id );

		$this->assertFalse( FillEmbedderUrl::is_production_site() );
		$this->assertSame( array(), $this->sent );
	}

	/**
	 * WordPress reads the environment of a site once per process, so a test cannot
	 * move it to another; what it can check is that the answer of
	 * `wp_get_environment_type()` is what is looked for in the list.
	 */
	public function test_the_environment_type_of_the_site_is_looked_for_in_the_list(): void {
		$this->assertSame( 'production', wp_get_environment_type(), 'The default of WordPress, which is what a site is until it says otherwise.' );
		$this->assertTrue( FillEmbedderUrl::is_production_site() );

		add_filter( 'arkid_catalogue_link_embedder_url_environments', static fn(): array => array( 'staging', 'development' ) );
		$this->assertFalse( FillEmbedderUrl::is_production_site() );

		// A site may allow the type it is, whatever it is called.
		remove_all_filters( 'arkid_catalogue_link_embedder_url_environments' );
		add_filter( 'arkid_catalogue_link_embedder_url_environments', static fn(): array => array( wp_get_environment_type() ) );
		$this->assertTrue( FillEmbedderUrl::is_production_site() );

		// What is not a name is not an environment.
		remove_all_filters( 'arkid_catalogue_link_embedder_url_environments' );
		add_filter( 'arkid_catalogue_link_embedder_url_environments', static fn(): array => array( 0, null, array( 'production' ) ) );
		$this->assertFalse( FillEmbedderUrl::is_production_site() );
	}

	/**
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function pages_nobody_can_open(): array {
		return array(
			'a draft'              => array( 'draft', '' ),
			'a pending product'    => array( 'pending', '' ),
			'a private product'    => array( 'private', '' ),
			'a scheduled product'  => array( 'future', '' ),
			'one behind a password' => array( 'publish', 'secret' ),
		);
	}

	/**
	 * @dataProvider pages_nobody_can_open
	 */
	public function test_a_page_a_visitor_cannot_open_is_not_sent( string $status, string $password ): void {
		$this->turn_on();
		$args = array(
			'post_type'     => 'product',
			'post_status'   => $status,
			'post_password' => $password,
		);
		if ( 'future' === $status ) {
			$args['post_date'] = gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS );
		}
		$product_id = (int) self::factory()->post->create( $args );
		update_post_meta( $product_id, PostMeta::KEY_EMBED_ID, self::EMBED );

		$this->worker()->fill( $product_id );

		$this->assertSame( '', FillEmbedderUrl::page_of( $product_id ) );
		$this->assertSame( array(), $this->sent, 'Not even the read: there is nothing to send.' );
	}

	public function test_only_the_page_of_a_product_is_sent(): void {
		$this->turn_on();
		$post_id = (int) self::factory()->post->create( array( 'post_status' => 'publish' ) );
		update_post_meta( $post_id, PostMeta::KEY_EMBED_ID, self::EMBED );

		$this->worker()->fill( $post_id );

		$this->assertSame( '', FillEmbedderUrl::page_of( $post_id ) );
		$this->assertSame( '', FillEmbedderUrl::page_of( 999999 ) );
		$this->assertSame( array(), $this->sent );
	}

	public function test_a_product_without_a_viewer_or_a_key_asks_for_nothing(): void {
		$this->turn_on();
		$bare = (int) self::factory()->post->create( array( 'post_type' => 'product', 'post_status' => 'publish' ) );
		$this->worker()->fill( $bare );
		$this->assertSame( array(), $this->sent );

		delete_option( ApiKey::SETTING );
		$this->worker()->fill( $this->product() );
		$this->assertSame( array(), $this->sent );
	}

	public function test_an_address_that_is_too_long_for_arkid_is_not_sent(): void {
		$this->turn_on();
		$product_id = $this->product();
		add_filter( 'post_link', static fn(): string => 'https://shop.example/' . str_repeat( 'a', 600 ) );
		add_filter( 'post_type_link', static fn(): string => 'https://shop.example/' . str_repeat( 'a', 600 ) );

		$this->worker()->fill( $product_id );

		$this->assertSame( array(), $this->sent );
		remove_all_filters( 'post_type_link' );
		remove_all_filters( 'post_link' );
	}

	public function test_the_worker_leaves_a_viewer_alone_when_the_product_has_been_given_another_meanwhile(): void {
		$this->turn_on();
		$product_id      = $this->product();
		$this->meanwhile = static function () use ( $product_id ): void {
			update_post_meta( $product_id, PostMeta::KEY_EMBED_ID, 'another-viewer' );
		};

		$this->worker()->fill( $product_id );

		$this->assertSame( array(), $this->writes(), 'The page of this product does not belong to the viewer it no longer shows.' );
	}

	// ---- Addresses that are not sent ------------------------------------------

	/**
	 * Where a shop can be, and ARkid must not be given its address. Each is the
	 * site address of WordPress (`home`), which every permalink starts with.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function sites_that_are_not_named(): array {
		return array(
			'localhost'                     => array( 'http://localhost' ),
			'localhost over https'          => array( 'https://localhost' ),
			'LOCALHOST'                     => array( 'https://LOCALHOST' ),
			'localhost in a folder'         => array( 'http://localhost/shop' ),
			'localhost with a port'         => array( 'http://localhost:8888' ),
			'a name under .localhost'       => array( 'https://shop.localhost' ),
			'a loopback address'            => array( 'http://127.0.0.1' ),
			'another loopback address'      => array( 'http://127.1.2.3' ),
			'the IPv6 loopback address'     => array( 'http://[::1]' ),
			'the address of this machine'   => array( 'http://0.0.0.0' ),
			'the IPv6 address of it'        => array( 'http://[::]' ),
			'a short loopback address'      => array( 'http://127.1' ),
			'a loopback address as a number' => array( 'http://2130706433' ),
			'a loopback address with a dot' => array( 'http://127.0.0.1.' ),
			'a name that is not a name'     => array( 'http://%6cocalhost' ),
			'a name with port 8443'         => array( 'https://shop.example:8443' ),
			'a name with the port of https' => array( 'https://shop.example:443' ),
			'a name with the port of http'  => array( 'http://shop.example:80' ),
			'a user name and a password'    => array( 'https://admin:secret@shop.example' ),
		);
	}

	/**
	 * @dataProvider sites_that_are_not_named
	 */
	public function test_the_worker_sends_nothing_for_a_site_that_cannot_be_named( string $site ): void {
		$this->turn_on();
		$this->site_is( $site );
		$product_id = $this->product();

		$this->worker()->fill( $product_id );

		$this->assertSame( '', FillEmbedderUrl::page_of( $product_id ) );
		$this->assertSame( array(), $this->sent, 'Not even the read: there is nothing to send.' );
		$this->assertSame( array(), $this->logged, 'It is not a failure, so the log stays quiet.' );
	}

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function sites_that_are_named(): array {
		return array(
			'https'                  => array( 'https://shop.example' ),
			'http'                   => array( 'http://shop.example' ),
			'a folder'               => array( 'https://shop.example/blog' ),
			'www'                    => array( 'https://www.shop.example' ),
			'a name with localhost in it' => array( 'https://localhost.shop.example' ),
			'an address that is not loopback' => array( 'http://128.0.0.1' ),
		);
	}

	/**
	 * @dataProvider sites_that_are_named
	 */
	public function test_a_site_with_a_name_of_its_own_still_sends_the_page( string $site ): void {
		$this->turn_on();
		$this->site_is( $site );
		$product_id = $this->product();

		$this->worker()->fill( $product_id );

		$this->assertCount( 1, $this->writes() );
		$this->assertSame( array( 'embedder_url' => get_permalink( $product_id ) ), $this->writes()[0]['body'] );
		$this->assertStringStartsWith( $site . '/', get_permalink( $product_id ) );
	}

	/**
	 * What decides is the address when the job runs. A copy of the shop on a
	 * developer's machine has the jobs of the shop in its queue, and runs them.
	 */
	public function test_a_job_queued_on_the_shop_sends_nothing_when_it_runs_on_a_copy_on_localhost(): void {
		$this->turn_on();
		$product_id = (int) self::factory()->post->create( array( 'post_type' => 'product', 'post_status' => 'publish' ) );

		( new LinkService( new ClientFactory( new ApiKey() ) ) )->link( $product_id, self::EMBED );
		$this->assertTrue( $this->queued( $product_id ) );
		$this->site_is( 'http://localhost:8888' );

		$this->assertSame( 1, $this->run_pending_actions( FillEmbedderUrl::HOOK ) );

		$this->assertSame( array( 'GET' ), array_column( $this->sent, 'method' ), 'Only the read of the link.' );
	}

	public function test_a_job_queued_on_the_shop_is_sent_when_the_shop_runs_it(): void {
		$this->turn_on();
		$product_id = (int) self::factory()->post->create( array( 'post_type' => 'product', 'post_status' => 'publish' ) );

		( new LinkService( new ClientFactory( new ApiKey() ) ) )->link( $product_id, self::EMBED );
		$this->assertSame( 1, $this->run_pending_actions( FillEmbedderUrl::HOOK ) );

		$this->assertSame( array( 'embedder_url' => get_permalink( $product_id ) ), $this->writes()[0]['body'] ?? null );
	}

	// ---- When it fails -------------------------------------------------------

	/**
	 * @return array<string, array{0: int}>
	 */
	public static function refusals(): array {
		return array(
			'ARkid says the address is wrong' => array( 422 ),
			'a key that may not'              => array( 403 ),
			'too many requests'               => array( 429 ),
			'an outage'                       => array( 503 ),
		);
	}

	/**
	 * @dataProvider refusals
	 */
	public function test_a_failure_is_logged_and_never_thrown( int $status ): void {
		$this->turn_on();
		$product_id         = $this->product();
		$this->write_status = $status;

		$this->worker()->fill( $product_id );

		$this->assertCount( 1, $this->logged );
		$this->assertSame( 'warning', $this->logged[0]['level'] );
		$this->assertSame( FillEmbedderUrl::LOG_SOURCE, $this->logged[0]['context']['source'] );
		$this->assertStringContainsString( (string) $product_id, $this->logged[0]['message'] );
		$this->assertStringContainsString( self::EMBED, $this->logged[0]['message'] );
		$this->assertStringNotContainsString( 'test-key', $this->logged[0]['message'], 'The key is never logged.' );
	}

	public function test_a_viewer_that_cannot_be_read_is_logged_and_a_viewer_that_is_gone_is_not(): void {
		$this->turn_on();
		$product_id = $this->product();
		add_filter( 'pre_http_request', fn() => $this->reply( 503, array() ), 30 );

		$this->worker()->fill( $product_id );

		$this->assertCount( 1, $this->logged );
		$this->assertSame( array(), $this->writes() );

		$this->logged = array();
		remove_all_filters( 'pre_http_request' );
		add_filter( 'pre_http_request', fn() => $this->reply( 404, array( 'errors' => array( 'embed_id' => 'Not found.' ) ) ), 30 );
		$this->worker()->fill( $product_id );
		$this->assertSame( array(), $this->logged, 'The product says so itself.' );
	}

	public function test_a_key_that_is_not_accepted_is_not_logged_for_every_product(): void {
		$this->turn_on();
		$product_id = $this->product();
		add_filter( 'pre_http_request', fn() => $this->reply( 403, array( 'errors' => array( 'auth' => 'Missing or invalid API key.' ) ) ), 30 );

		$this->worker()->fill( $product_id );

		$this->assertSame( array(), $this->logged );
	}

	public function test_a_failure_does_not_undo_the_link_it_followed(): void {
		$this->turn_on();
		$this->write_status = 503;
		$product_id         = (int) self::factory()->post->create( array( 'post_type' => 'product', 'post_status' => 'publish' ) );

		$result = ( new LinkService( new ClientFactory( new ApiKey() ) ) )->link( $product_id, self::EMBED );
		$this->worker()->fill( $product_id );

		$this->assertSame( self::EMBED, PostMeta::embed_id( $product_id ) );
		$this->assertSame( self::EMBED, $result->embed_id );
	}

	public function test_what_it_sends_is_a_viewer_dto_field_so_the_next_read_knows_it(): void {
		$dto = EmbedDto::from_array( array_merge( $this->viewer, array( 'embedder_url' => 'https://shop.example/p/' ) ) );

		$this->assertSame( 'https://shop.example/p/', $dto->embedder_url );
	}
}
