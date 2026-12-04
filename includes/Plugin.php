<?php
/**
 * Main plugin singleton.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink;

use Arkid\CatalogueLink\Admin\ProductListColumns;
use Arkid\CatalogueLink\Admin\Setup as AdminSetup;
use Arkid\CatalogueLink\Api\ClientFactory;
use Arkid\CatalogueLink\Api\EmbedDto;
use Arkid\CatalogueLink\Blocks\EmbedBlock;
use Arkid\CatalogueLink\Blocks\ProductViewerBlock;
use Arkid\CatalogueLink\Cron\FillEmbedderUrl;
use Arkid\CatalogueLink\Cron\RefreshEmbeds;
use Arkid\CatalogueLink\Frontend\Assets as FrontendAssets;
use Arkid\CatalogueLink\Frontend\Consent;
use Arkid\CatalogueLink\Frontend\EmbedResolver;
use Arkid\CatalogueLink\Frontend\ExplicitPlacements;
use Arkid\CatalogueLink\Frontend\IframeFactory;
use Arkid\CatalogueLink\Frontend\Modal;
use Arkid\CatalogueLink\Frontend\ProductViewer;
use Arkid\CatalogueLink\Frontend\Setup as FrontendSetup;
use Arkid\CatalogueLink\Frontend\ViewerShortcode;
use Arkid\CatalogueLink\Links\AccountData;
use Arkid\CatalogueLink\Links\LinkService;
use Arkid\CatalogueLink\Migrations\Migrator;
use Arkid\CatalogueLink\Rest\Controller as RestController;
use Arkid\CatalogueLink\Rest\CreateRoutes;
use Arkid\CatalogueLink\Rest\LookRoutes;
use Arkid\CatalogueLink\Settings\ApiKey;
use Arkid\CatalogueLink\Settings\Connector;
use Arkid\CatalogueLink\Settings\IntegrationSettings;
use Arkid\CatalogueLink\Settings\Options;

defined( 'ABSPATH' ) || exit;

final class Plugin {

	private static ?Plugin $instance = null;

	private readonly Options $options;

	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
			self::$instance->boot();
		}
		return self::$instance;
	}

	private function __construct() {
		$this->options = new Options();
	}

	public function __clone() {
		throw new \LogicException( 'Cloning of ARkid Catalogue Link Plugin is forbidden.' );
	}

	public function __wakeup() {
		throw new \LogicException( 'Unserializing of ARkid Catalogue Link Plugin is forbidden.' );
	}

	public function options(): Options {
		return $this->options;
	}

	public function version(): string {
		return ARKID_CATALOGUE_LINK_VERSION;
	}

	private function boot(): void {
		( new Migrator() )->register();
		( new PostMeta() )->register();

		$key = new ApiKey();
		( new Connector( $key ) )->register();
		$api = new ClientFactory( $key );

		add_filter(
			'woocommerce_integrations',
			array( IntegrationSettings::class, 'register' )
		);

		// A write answers with the product's cell of the Products list, so the list
		// shows it in place. The cell is only built when a write asks for it, and
		// without asking ARkid again.
		$options = $this->options;
		( new RestController(
			$api,
			new LinkService( $api ),
			static fn( int $product_id, ?EmbedDto $embed ): string => ( new ProductListColumns( new AccountData( $api ), new IframeFactory( $options ) ) )->cell( $product_id, $embed, false )
		) )->register();
		( new LookRoutes( $api ) )->register();
		( new CreateRoutes( $api ) )->register();
		( new RefreshEmbeds( $api ) )->register();
		( new FillEmbedderUrl( $api, $this->options ) )->register();

		( new EmbedBlock(
			new IframeFactory( $this->options ),
			new Consent( $this->options )
		) )->register();

		// What the positions, the block and the shortcode share: one dialog on the page,
		// one loading of the script, and one record of what was placed by hand.
		$iframe     = new IframeFactory( $this->options );
		$modal      = new Modal();
		$assets     = new FrontendAssets( $this->options, $iframe );
		$placements = new ExplicitPlacements();
		$viewer     = new ProductViewer(
			$iframe,
			new Consent( $this->options ),
			$modal,
			new EmbedResolver( $this->options ),
			$assets,
			$placements
		);
		( new ProductViewerBlock( $viewer, $this->options ) )->register();
		( new ViewerShortcode( $viewer ) )->register();

		if ( is_admin() ) {
			( new AdminSetup( $this->options, $api ) )->register();
		} else {
			( new FrontendSetup( $this->options, $modal, $assets, $placements ) )->register();
		}
	}
}
