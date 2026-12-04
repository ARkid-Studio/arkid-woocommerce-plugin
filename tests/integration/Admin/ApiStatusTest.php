<?php
/**
 * The one notice that says the key is missing or rejected, and what it offers.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Tests\Integration\Admin;

use Arkid\CatalogueLink\Admin\ApiStatus;
use Arkid\CatalogueLink\Api\AuthException;
use Arkid\CatalogueLink\Api\NotFoundException;
use Arkid\CatalogueLink\Api\TransportException;
use Arkid\CatalogueLink\Tests\Integration\TestCase;

final class ApiStatusTest extends TestCase {

	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function test_only_a_rejected_key_is_a_key_problem(): void {
		$this->assertSame( ApiStatus::REJECTED, ApiStatus::kind_of( new AuthException( 'no', 403 ) ) );
		$this->assertSame( ApiStatus::UNREACHABLE, ApiStatus::kind_of( new TransportException( 'down', 503 ) ) );
		$this->assertSame( ApiStatus::UNREACHABLE, ApiStatus::kind_of( new NotFoundException( 'gone', 404 ) ) );
		$this->assertSame( ApiStatus::UNREACHABLE, ApiStatus::kind_of( new \RuntimeException( 'whatever' ) ) );
	}

	public function test_a_rejected_key_is_an_error_with_the_three_ways_out(): void {
		$html = html_entity_decode( ApiStatus::render( ApiStatus::REJECTED ), ENT_QUOTES );

		$this->assertStringContainsString( 'notice notice-error inline', $html );
		$this->assertStringContainsString( 'data-status="rejected"', $html );
		$this->assertStringContainsString( '<strong>Check your API key</strong>', $html );
		$this->assertStringContainsString( 'The API key was rejected. Check it under Settings → Connectors.', $html );
		$this->assertStringContainsString( 'href="' . admin_url( 'options-connectors.php' ) . '"', $html );
		$this->assertStringContainsString( '>Open Connectors<', $html, 'the button says where it goes' );
		$this->assertStringContainsString( 'href="https://catalogue.arkid.app/settings/developer"', $html );
		$this->assertStringContainsString( 'target="_blank" rel="noopener"', $html );
		$this->assertStringContainsString( '(opens in a new tab)', $html, 'a link that opens another tab says so' );
		$this->assertStringContainsString( 'href="mailto:support@arkid.app"', $html );
	}

	public function test_someone_who_may_not_open_connectors_is_sent_to_the_integration_settings(): void {
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );

		$html = html_entity_decode( ApiStatus::render( ApiStatus::REJECTED ), ENT_QUOTES );

		$this->assertStringNotContainsString( 'options-connectors.php', $html );
		$this->assertStringContainsString( 'href="' . admin_url( 'admin.php?page=wc-settings&tab=integration&section=arkid-catalogue-link' ) . '"', $html );
		$this->assertStringContainsString( '>Open settings<', $html );
	}

	public function test_a_missing_key_is_a_first_step_and_not_an_error(): void {
		$html = ApiStatus::render( ApiStatus::MISSING );

		$this->assertStringContainsString( 'notice-warning', $html );
		$this->assertStringNotContainsString( 'notice-error', $html );
		$this->assertStringContainsString( 'Connect your ARkid account', $html );
		$this->assertStringContainsString( 'Get your API key', $html );
	}

	public function test_an_unreachable_arkid_says_why_and_is_not_blamed_on_the_key(): void {
		$html = ApiStatus::render( ApiStatus::UNREACHABLE, 'Unexpected ARkid API status 503.' );

		$this->assertStringContainsString( 'data-status="unreachable"', $html );
		$this->assertStringContainsString( 'ARkid could not be reached', $html );
		$this->assertStringContainsString( 'Could not reach the ARkid API: Unexpected ARkid API status 503.', $html );
		$this->assertStringNotContainsString( 'Open settings', $html );
		$this->assertStringNotContainsString( 'Get your API key', $html );
		$this->assertStringContainsString( 'mailto:support@arkid.app', $html );
	}

	public function test_an_unreachable_arkid_without_a_reason_still_says_something(): void {
		$this->assertStringContainsString( 'ARkid did not answer.', ApiStatus::render( ApiStatus::UNREACHABLE ) );
	}

	public function test_what_arkid_said_is_text(): void {
		$html = ApiStatus::render( ApiStatus::UNREACHABLE, '<script>alert(1)</script>' );

		$this->assertStringNotContainsString( '<script>', $html );
		$this->assertStringContainsString( '&lt;script&gt;', $html );
	}

	public function test_a_line_to_add_comes_after_the_message_and_is_text_too(): void {
		$html = ApiStatus::render( ApiStatus::REJECTED, 'The list <b>stays</b> as it was.' );

		$this->assertStringContainsString( 'The list &lt;b&gt;stays&lt;/b&gt; as it was.', $html );
		$this->assertLessThan( strpos( $html, 'The list' ), strpos( $html, 'The API key was rejected' ) );
	}

	public function test_where_it_stands_decides_whether_wordpress_may_move_it(): void {
		$this->assertStringContainsString( ' inline ', ApiStatus::render( ApiStatus::REJECTED, '', ApiStatus::IN_PAGE ) );
		$this->assertStringNotContainsString( ' inline ', ApiStatus::render( ApiStatus::REJECTED, '', ApiStatus::ADMIN_NOTICES ) );

		$compact = ApiStatus::render( ApiStatus::REJECTED, '', ApiStatus::COMPACT );
		$this->assertStringContainsString( ' inline ', $compact, 'a box is not the page: nothing is moved out of it' );
		$this->assertStringContainsString( 'arkid-catalogue-link__api-status--compact', $compact );
	}

	public function test_someone_who_may_not_open_the_settings_is_not_offered_them(): void {
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$html = ApiStatus::render( ApiStatus::REJECTED );

		$this->assertStringContainsString( 'Check your API key', $html, 'they still learn what is wrong' );
		$this->assertStringNotContainsString( 'wc-settings', $html );
		$this->assertStringNotContainsString( 'mailto:', $html );
		$this->assertStringNotContainsString( 'arkid-catalogue-link__api-status-actions', $html );
	}

	public function test_print_prints_what_render_returns(): void {
		$this->assertSame( ApiStatus::render( ApiStatus::MISSING ), $this->render( static fn() => ApiStatus::print( ApiStatus::MISSING ) ) );
	}
}
