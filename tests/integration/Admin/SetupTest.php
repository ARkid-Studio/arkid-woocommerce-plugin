<?php
/**
 * The admin coordinator: the links in the plugin's row of the Plugins screen.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Tests\Integration\Admin;

use Arkid\CatalogueLink\Admin\Setup;
use Arkid\CatalogueLink\Api\ClientFactory;
use Arkid\CatalogueLink\Settings\ApiKey;
use Arkid\CatalogueLink\Settings\Options;
use Arkid\CatalogueLink\Tests\Integration\TestCase;

final class SetupTest extends TestCase {

	/**
	 * @return array<string, string>
	 */
	private function links( array $others = array() ): array {
		$options = new Options();

		return ( new Setup( $options, new ClientFactory( new ApiKey() ) ) )->plugin_action_links( $others );
	}

	public function test_the_row_has_the_settings_the_overview_and_the_viewers_before_the_rest(): void {
		$links = $this->links( array( 'deactivate' => '<a href="#">Deactivate</a>' ) );

		$this->assertSame( array( 'settings', 'overview', 'viewers', 'deactivate' ), array_keys( $links ) );
		$this->assertStringContainsString( 'admin.php?page=arkid-overview', $links['overview'] );
		$this->assertStringContainsString( '>Overview<', $links['overview'] );
	}

	public function test_the_viewers_link_keeps_the_address_it_always_had(): void {
		$this->assertStringContainsString( 'href="' . esc_url( admin_url( 'admin.php?page=arkid-viewers' ) ) . '"', $this->links()['viewers'] );
		$this->assertStringContainsString( '>Viewers<', $this->links()['viewers'] );
	}
}
