<?php
/**
 * Shared base for the tests of the block, the shortcode and the positions that
 * stand beside them.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Tests\Integration\Frontend;

use Arkid\CatalogueLink\Frontend\Assets;
use Arkid\CatalogueLink\Frontend\Consent;
use Arkid\CatalogueLink\Frontend\EmbedResolver;
use Arkid\CatalogueLink\Frontend\ExplicitPlacements;
use Arkid\CatalogueLink\Frontend\IframeFactory;
use Arkid\CatalogueLink\Frontend\Modal;
use Arkid\CatalogueLink\Frontend\ProductViewer;
use Arkid\CatalogueLink\Frontend\Renderer;
use Arkid\CatalogueLink\Settings\Options;
use Arkid\CatalogueLink\Tests\Integration\TestCase;

abstract class ProductViewerTestCase extends TestCase {

	protected const STOREFRONT_HANDLE = 'arkid-catalogue-link-storefront';

	protected Modal $modal;

	protected ExplicitPlacements $placements;

	protected Assets $assets;

	/** Whether this test wrote `build/storefront.asset.php`, which a checkout without `npm run build` lacks. */
	private bool $wrote_asset_file = false;

	public function set_up(): void {
		parent::set_up();
		$this->load_viewers_without_consent();

		$this->modal      = new Modal();
		$this->placements = new ExplicitPlacements();
		$this->assets     = new Assets( new Options(), new IframeFactory( new Options() ) );

		$asset_file = ARKID_CATALOGUE_LINK_PATH . 'build/storefront.asset.php';
		if ( ! file_exists( $asset_file ) ) {
			wp_mkdir_p( dirname( $asset_file ) );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A fixture for the test, in a directory that git ignores.
			file_put_contents( $asset_file, "<?php return array( 'dependencies' => array(), 'version' => 'test' );\n" );
			$this->wrote_asset_file = true;
		}
	}

	public function tear_down(): void {
		wp_dequeue_script( self::STOREFRONT_HANDLE );
		wp_deregister_script( self::STOREFRONT_HANDLE );
		wp_dequeue_style( self::STOREFRONT_HANDLE );
		wp_deregister_style( self::STOREFRONT_HANDLE );
		remove_all_actions( 'wp_footer' );
		unset( $GLOBALS['product'], $GLOBALS['_wp_current_template_content'] );
		delete_option( Options::OPTION_KEY );
		wp_set_current_user( 0 );

		if ( $this->wrote_asset_file ) {
			wp_delete_file( ARKID_CATALOGUE_LINK_PATH . 'build/storefront.asset.php' );
		}

		parent::tear_down();
	}

	protected function viewer(): ProductViewer {
		$options = new Options();

		return new ProductViewer(
			new IframeFactory( $options ),
			new Consent( $options ),
			$this->modal,
			new EmbedResolver( $options ),
			$this->assets,
			$this->placements
		);
	}

	protected function renderer(): Renderer {
		$options = new Options();

		return new Renderer(
			new IframeFactory( $options ),
			new Consent( $options ),
			$this->modal,
			new EmbedResolver( $options ),
			$this->placements
		);
	}

	/**
	 * What is on the page for a product: the one being displayed, as WooCommerce
	 * sets it up for a product page.
	 */
	protected function display( int $product_id ): void {
		$GLOBALS['post']    = get_post( $product_id ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$GLOBALS['product'] = wc_get_product( $product_id ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		setup_postdata( $GLOBALS['post'] );
	}

	protected function require_consent(): void {
		update_option( Options::OPTION_KEY, array( 'require_consent' => 'yes' ) );
	}

	/**
	 * What the script was told, as `wp_localize_script` leaves it for the page.
	 */
	protected function storefront_data(): string {
		return (string) wp_scripts()->get_data( self::STOREFRONT_HANDLE, 'data' );
	}
}
