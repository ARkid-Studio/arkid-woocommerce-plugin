<?php
/**
 * What uninstall.php leaves behind.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Tests\Integration;

use Arkid\CatalogueLink\Admin\Notices;
use Arkid\CatalogueLink\Settings\ApiKey;
use Arkid\CatalogueLink\Settings\Options;

final class UninstallTest extends TestCase {

	/**
	 * Includes the script once for the whole run (it declares a function), so
	 * everything that has to be checked about it is checked from this one test.
	 */
	public function test_what_the_plugin_stored_is_removed_and_what_belongs_to_others_is_not(): void {
		$first  = (int) self::factory()->user->create();
		$second = (int) self::factory()->user->create();

		update_user_meta( $first, 'arkid_viewers_per_page', 50 );
		update_user_meta( $second, 'arkid_viewers_per_page', 100 );
		update_user_meta( $second, 'managewoocommerce_page_arkid-viewerscolumnshidden', array( 'created' ) );
		update_user_meta( $first, Notices::DISMISSED_META, '1' );
		// Preferences of other screens, and a near miss, belong to someone else.
		update_user_meta( $first, 'edit_shop_order_per_page', 30 );
		update_user_meta( $first, 'managewoocommerce_page_wc-settingscolumnshidden', array( 'x' ) );
		update_user_meta( $first, 'arkid_viewers_per_page_extra', 7 );

		// The key is the setting of the connector, and a copy of an earlier build that
		// was never moved.
		$this->set_api_key( 'KEY-OF-THE-SITE' );
		update_option( Options::OPTION_KEY, array( 'api_key' => 'KEY-OF-AN-EARLIER-BUILD' ) );

		// A page address that was queued and not sent yet must not be sent after the
		// plugin is gone, or be left in the queue.
		as_enqueue_async_action( 'arkid_catalogue_link_fill_embedder_url', array( 'product_id' => 77 ), 'arkid-catalogue-link' );
		$this->assertTrue( (bool) as_has_scheduled_action( 'arkid_catalogue_link_fill_embedder_url', array( 'product_id' => 77 ), 'arkid-catalogue-link' ) );

		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			define( 'WP_UNINSTALL_PLUGIN', 'arkid-catalogue-link/arkid-catalogue-link.php' );
		}
		require ARKID_CATALOGUE_LINK_PATH . 'uninstall.php';

		$this->assertSame( 'gone', get_option( ApiKey::SETTING, 'gone' ), 'the key of the connector does not stay in the database' );
		$this->assertSame( 'gone', get_option( Options::OPTION_KEY, 'gone' ) );
		$this->assertSame( '', ( new ApiKey() )->value() );

		$this->assertSame( '', get_user_meta( $first, 'arkid_viewers_per_page', true ) );
		$this->assertSame( '', get_user_meta( $second, 'arkid_viewers_per_page', true ) );
		$this->assertSame( '', get_user_meta( $second, 'managewoocommerce_page_arkid-viewerscolumnshidden', true ) );
		$this->assertSame( '', get_user_meta( $first, Notices::DISMISSED_META, true ), 'who dismissed the notice that asks for the key' );

		$this->assertSame( '30', (string) get_user_meta( $first, 'edit_shop_order_per_page', true ) );
		$this->assertSame( array( 'x' ), get_user_meta( $first, 'managewoocommerce_page_wc-settingscolumnshidden', true ) );
		$this->assertSame( '7', (string) get_user_meta( $first, 'arkid_viewers_per_page_extra', true ) );
		$this->assertFalse( (bool) as_has_scheduled_action( 'arkid_catalogue_link_fill_embedder_url', array( 'product_id' => 77 ), 'arkid-catalogue-link' ) );
	}
}
