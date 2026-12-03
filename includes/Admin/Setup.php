<?php
/**
 * Admin coordinator: wires the admin-side subsystems.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Admin;

use Arkid\CatalogueLink\Api\ClientFactory;
use Arkid\CatalogueLink\Frontend\IframeFactory;
use Arkid\CatalogueLink\Links\AccountData;
use Arkid\CatalogueLink\Links\ProductLinks;
use Arkid\CatalogueLink\Links\ProductMatches;
use Arkid\CatalogueLink\Links\ProductScan;
use Arkid\CatalogueLink\Links\ProductStates;
use Arkid\CatalogueLink\Settings\IntegrationSettings;
use Arkid\CatalogueLink\Settings\Options;

defined( 'ABSPATH' ) || exit;

class Setup {

	public function __construct(
		private readonly Options $options,
		private readonly ClientFactory $api
	) {}

	public function register(): void {
		( new Notices( $this->options ) )->register();
		( new PrivacyPolicy() )->register();
		( new MetaBox( $this->options, $this->api ) )->register();

		// One reading of the account per request, shared by every screen that shows
		// it: the viewers list, the Overview and the Products list.
		$account = new AccountData( $this->api );
		( new ViewersPage( $this->options, $account ) )->register();
		( new ProductListFilter( new ProductLinks() ) )->register();
		$states  = new ProductStates();
		$matches = new ProductMatches( new ProductScan(), $account );
		( new ProductListColumns( $account, new IframeFactory( $this->options ) ) )->register();
		( new ProductListViews( $account, $states, $matches ) )->register();
		( new ProductListActions( $account ) )->register();
		( new OverviewPage( $this->options, $account, $states, $matches ) )->register();

		( new Assets( new IframeFactory( $this->options ) ) )->register();

		add_filter(
			'plugin_action_links_' . plugin_basename( ARKID_CATALOGUE_LINK_FILE ),
			array( $this, 'plugin_action_links' )
		);
	}

	/**
	 * @param array<string, string> $links
	 *
	 * @return array<string, string>
	 */
	public function plugin_action_links( array $links ): array {
		$settings_url = admin_url(
			'admin.php?page=wc-settings&tab=integration&section=' . IntegrationSettings::ID
		);
		$overview_url = admin_url( 'admin.php?page=' . OverviewPage::MENU_SLUG );
		$viewers_url  = admin_url( 'admin.php?page=' . ViewersPage::MENU_SLUG );

		$ours = array(
			'settings' => sprintf(
				'<a href="%s">%s</a>',
				esc_url( $settings_url ),
				esc_html__( 'Settings', 'arkid-catalogue-link' )
			),
			'overview' => sprintf(
				'<a href="%s">%s</a>',
				esc_url( $overview_url ),
				esc_html__( 'Overview', 'arkid-catalogue-link' )
			),
			'viewers'  => sprintf(
				'<a href="%s">%s</a>',
				esc_url( $viewers_url ),
				esc_html__( 'Viewers', 'arkid-catalogue-link' )
			),
		);

		return array_merge( $ours, $links );
	}
}
