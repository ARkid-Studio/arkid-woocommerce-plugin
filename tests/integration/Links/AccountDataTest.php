<?php
/**
 * What the account's screens read from ARkid, and how each source fails.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Tests\Integration\Links;

use Arkid\CatalogueLink\Api\AuthException;
use Arkid\CatalogueLink\Api\ClientFactory;
use Arkid\CatalogueLink\Links\AccountData;
use Arkid\CatalogueLink\Settings\ApiKey;
use Arkid\CatalogueLink\Settings\Options;
use Arkid\CatalogueLink\Tests\Integration\TestCase;

final class AccountDataTest extends TestCase {

	public function set_up(): void {
		parent::set_up();
		$this->set_api_key( 'test-key' );
	}

	public function tear_down(): void {
		delete_option( Options::OPTION_KEY );
		delete_option( ApiKey::SETTING );
		parent::tear_down();
	}

	private function account(): AccountData {
		return new AccountData( new ClientFactory( new ApiKey() ) );
	}

	/**
	 * @return array<int, string>
	 */
	private function calls_to( string $path ): array {
		return array_values( array_filter( $this->http_calls, static fn( string $url ): bool => str_contains( $url, $path ) ) );
	}

	private function stub_stats( int $days = 30 ): void {
		$empty = array( 'total' => 0, 'before' => 0, 'series' => array(), 'before_series' => array() );
		$this->stub_http(
			'/api/ecom/stats',
			array(
				'days'         => $days,
				'dates'        => array(),
				'impressions'  => $empty,
				'interactions' => $empty,
				'ar'           => $empty,
			)
		);
	}

	public function test_a_period_is_asked_for_once_per_request(): void {
		$this->stub_http( '/api/ecom/embed', array( 'data' => array() ) );
		$this->stub_stats();
		$account = $this->account();

		$first  = $account->stats( 30 );
		$second = $account->stats( 30 );

		$this->assertNotNull( $first );
		$this->assertSame( $first, $second );
		$this->assertCount( 1, $this->calls_to( '/api/ecom/stats' ) );
	}

	public function test_another_period_is_another_question(): void {
		$this->stub_http( '/api/ecom/embed', array( 'data' => array() ) );
		$this->stub_stats();
		$account = $this->account();

		$account->stats( 30 );
		$account->stats( 7 );

		$this->assertCount( 2, $this->calls_to( '/api/ecom/stats' ) );
		$this->assertCount( 1, $this->calls_to( '/api/ecom/embed' ), 'the viewers are read once for both' );
	}

	public function test_a_period_arkid_does_not_answer_for_is_the_default_one(): void {
		$this->stub_http( '/api/ecom/embed', array( 'data' => array() ) );
		$this->stub_stats();
		$account = $this->account();

		$account->stats( 30 );
		$account->stats( 45 );
		$account->stats( -1 );

		$this->assertCount( 1, $this->calls_to( '/api/ecom/stats' ), 'ARkid would answer the same for all three' );
		$this->assertStringContainsString( 'days=30', $this->calls_to( '/api/ecom/stats' )[0] );
	}

	public function test_a_failed_period_is_not_asked_again(): void {
		$this->stub_http( '/api/ecom/embed', array( 'data' => array() ) );
		$this->stub_http_status( '/api/ecom/stats', 503 );
		$account = $this->account();

		$this->assertNull( $account->stats( 7 ) );
		$this->assertNull( $account->stats( 7 ) );

		$this->assertCount( 1, $this->calls_to( '/api/ecom/stats' ) );
		$this->assertNotNull( $account->failure( AccountData::SOURCE_STATS ) );
		$this->assertNull( $account->failure( AccountData::SOURCE_EMBEDS ), 'the viewers were fine' );
		$this->assertNotNull( $account->embeds() );
	}

	public function test_after_a_failure_no_other_period_is_asked_either(): void {
		$this->stub_http( '/api/ecom/embed', array( 'data' => array() ) );
		$this->stub_http_status( '/api/ecom/stats', 503 );
		$account = $this->account();

		$this->assertNull( $account->stats( 7 ) );
		$this->assertNull( $account->stats( 30 ), 'ARkid does not fail for a period: asking again would only make the screen wait again' );
		$this->assertNull( $account->stats( 90 ) );

		$this->assertCount( 1, $this->calls_to( '/api/ecom/stats' ) );
		$this->assertStringContainsString( 'days=7', $this->calls_to( '/api/ecom/stats' )[0] );
		$this->assertNotNull( $account->failure( AccountData::SOURCE_STATS ) );
	}

	public function test_a_failure_of_another_period_leaves_the_one_that_was_read(): void {
		$this->stub_http( '/api/ecom/embed', array( 'data' => array() ) );
		// A needle that names the period, which the stub of `stub_stats()` does not.
		$this->stub_http_status( 'days=30', 503 );
		$this->stub_stats( 7 );
		$account = $this->account();

		$seven = $account->stats( 7 );
		$this->assertNotNull( $seven );
		$this->assertNull( $account->stats( 30 ) );

		$this->assertSame( $seven, $account->stats( 7 ), 'what was read stays read' );
		$this->assertCount( 2, $this->calls_to( '/api/ecom/stats' ) );
		$this->assertNotNull( $account->failure( AccountData::SOURCE_STATS ) );
	}

	public function test_without_the_viewers_the_statistics_are_not_asked(): void {
		$this->stub_http_status( '/api/ecom/embed', 503 );
		$account = $this->account();

		$this->assertNull( $account->stats( 30 ) );

		$this->assertCount( 0, $this->calls_to( '/api/ecom/stats' ) );
		$this->assertNotNull( $account->failure( AccountData::SOURCE_EMBEDS ) );
		$this->assertNull( $account->failure( AccountData::SOURCE_STATS ) );
	}

	public function test_a_rejected_key_is_known_whichever_source_found_out(): void {
		$this->stub_http( '/api/ecom/embed', array( 'data' => array() ) );
		$this->stub_http_status( '/api/ecom/stats', 403 );
		$account = $this->account();

		$this->assertFalse( $account->key_rejected(), 'nothing has been asked yet' );
		$account->stats( 30 );

		$this->assertTrue( $account->key_rejected() );
		$this->assertInstanceOf( AuthException::class, $account->failure( AccountData::SOURCE_STATS ) );
	}

	public function test_another_failure_is_not_a_rejected_key(): void {
		$this->stub_http_status( '/api/ecom/embed', 500 );
		$account = $this->account();

		$account->embeds();

		$this->assertFalse( $account->key_rejected() );
		$this->assertStringContainsString( 'Could not reach the ARkid API', (string) $account->error() );
	}

	public function test_without_a_key_nothing_is_asked_and_nothing_failed(): void {
		delete_option( ApiKey::SETTING );
		$account = $this->account();

		$this->assertNull( $account->embeds() );
		$this->assertNull( $account->stats( 30 ) );

		$this->assertSame( array(), $this->http_calls );
		$this->assertNull( $account->failure( AccountData::SOURCE_EMBEDS ) );
		$this->assertFalse( $account->key_rejected() );
	}
}
