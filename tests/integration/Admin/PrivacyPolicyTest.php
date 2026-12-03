<?php
/**
 * The suggested text in Settings → Privacy → Policy Guide.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Tests\Integration\Admin;

use Arkid\CatalogueLink\Admin\PrivacyPolicy;
use Arkid\CatalogueLink\Admin\Setup;
use Arkid\CatalogueLink\Api\ClientFactory;
use Arkid\CatalogueLink\Settings\Options;
use Arkid\CatalogueLink\Tests\Integration\TestCase;

final class PrivacyPolicyTest extends TestCase {

	public function set_up(): void {
		parent::set_up();
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-privacy-policy-content.php';
		wp_set_current_user( (int) self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		set_current_screen( 'privacy' );
		$this->forget_policy_content();
	}

	public function tear_down(): void {
		set_current_screen( 'front' );
		$this->forget_policy_content();
		parent::tear_down();
	}

	/**
	 * WordPress keeps what plugins add in a static list.
	 */
	private function forget_policy_content(): void {
		$property = new \ReflectionProperty( \WP_Privacy_Policy_Content::class, 'policy_content' );
		$property->setAccessible( true );
		$property->setValue( null, array() );
	}

	/**
	 * @return array<int, array{plugin_name: string, policy_text: string}>
	 */
	private function added(): array {
		$property = new \ReflectionProperty( \WP_Privacy_Policy_Content::class, 'policy_content' );
		$property->setAccessible( true );

		/** @var array<int, array{plugin_name: string, policy_text: string}> $content */
		$content = $property->getValue();

		return $content;
	}

	public function test_the_admin_registers_it(): void {
		$options = new Options();
		( new Setup( $options, new ClientFactory( $options ) ) )->register();

		global $wp_filter;
		$ours = array();
		foreach ( $wp_filter['admin_init']->callbacks ?? array() as $callbacks ) {
			foreach ( $callbacks as $callback ) {
				if ( is_array( $callback['function'] ) && $callback['function'][0] instanceof PrivacyPolicy ) {
					$ours[] = $callback['function'][1];
				}
			}
		}

		$this->assertSame( array( 'add_suggested_text' ), $ours );
	}

	/**
	 * Run `admin_init` for this class alone: core's own callbacks look for updates
	 * on WordPress.org, which a test must not do.
	 */
	private function admin_init_with_the_policy(): void {
		remove_all_actions( 'admin_init' );
		( new PrivacyPolicy() )->register();

		do_action( 'admin_init' );
	}

	public function test_the_policy_guide_has_the_text_under_the_name_of_the_plugin(): void {
		$this->admin_init_with_the_policy();

		$added = array_values( array_filter( $this->added(), static fn( array $section ): bool => 'ARkid Catalogue Link' === $section['plugin_name'] ) );
		$this->assertCount( 1, $added );
		$this->assertStringContainsString( 'catalogue.arkid.app', $added[0]['policy_text'] );
		$this->assertStringContainsString( 'class="privacy-policy-tutorial"', $added[0]['policy_text'], 'kses keeps the classes the guide uses' );
		$this->assertStringContainsString( 'target="_blank"', $added[0]['policy_text'] );
	}

	public function test_the_guide_page_lists_it_with_the_text_that_is_meant_to_be_copied(): void {
		$this->admin_init_with_the_policy();

		$guide = \WP_Privacy_Policy_Content::get_suggested_policy_text();

		$this->assertStringContainsString( 'ARkid Catalogue Link', wp_json_encode( $guide ) );
		$this->assertStringContainsString( 'Suggested text', (string) wp_json_encode( $guide ) );
	}

	public function test_the_text_does_not_depend_on_the_state_of_the_shop(): void {
		$one = PrivacyPolicy::text();
		update_option( Options::OPTION_KEY, array( 'api_key' => 'k' ) );

		$this->assertSame( $one, PrivacyPolicy::text() );
		delete_option( Options::OPTION_KEY );
	}
}
