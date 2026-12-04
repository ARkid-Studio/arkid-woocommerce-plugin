<?php
/**
 * ARkid as a connector of WordPress: the Settings → Connectors screen, where the
 * API key is kept.
 *
 * WordPress 7.0 added the Connectors API for the keys of the services that
 * plugins use. A plugin registers a connector, and WordPress gives it the
 * screen, the setting (it registers it itself), REST answers that mask the key
 * and the lookup of a constant of `wp-config.php` before the database. What it
 * does not do is encrypt: the value is stored as plain text in the options table
 * unless the constant is used.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Settings;

use Arkid\CatalogueLink\Admin\ApiStatus;
use Arkid\CatalogueLink\Cron\RefreshEmbeds;

defined( 'ABSPATH' ) || exit;

final class Connector {

	/** What the connector is for. WordPress only treats `ai_provider` differently. */
	public const TYPE = 'product_catalogue';

	public function __construct( private readonly ApiKey $key = new ApiKey() ) {}

	public function register(): void {
		// On a WordPress without the Connectors API this action never fires.
		add_action( 'wp_connectors_init', array( $this, 'add' ) );

		// WordPress writes the setting itself, from the Connectors screen, and
		// reports nothing of it to the plugin.
		add_action( 'add_option_' . ApiKey::SETTING, array( $this, 'key_added' ), 10, 2 );
		add_action( 'update_option_' . ApiKey::SETTING, array( $this, 'key_updated' ), 10, 2 );
	}

	/**
	 * Hook of `wp_connectors_init`: put the connector in the registry.
	 *
	 * Without an `env_var_name`, on purpose. WordPress would take an environment
	 * variable of that name before the constant, and `ARKID_API_KEY` is the
	 * variable that this repository's own tooling (dotenvx, the live tests, the
	 * dev containers) sets for its own use: a site must not pick up a key from
	 * there by accident.
	 *
	 * @param mixed $registry The `WP_Connector_Registry`.
	 */
	public function add( mixed $registry ): void {
		if ( ! class_exists( 'WP_Connector_Registry' ) || ! $registry instanceof \WP_Connector_Registry ) {
			return;
		}
		if ( $registry->is_registered( ApiKey::CONNECTOR_ID ) ) {
			return;
		}

		$plugin = array( 'is_active' => static fn(): bool => true );
		$file   = plugin_basename( ARKID_CATALOGUE_LINK_FILE );
		if ( '' !== $file ) {
			$plugin['file'] = $file;
		}

		$registry->register(
			ApiKey::CONNECTOR_ID,
			array(
				'name'           => 'ARkid',
				'description'    => __( 'Shows the 3D and AR viewers of your ARkid catalogue on your product pages.', 'arkid-catalogue-link' ),
				'type'           => self::TYPE,
				'authentication' => array(
					'method'          => 'api_key',
					'credentials_url' => ApiStatus::KEY_URL,
					'setting_name'    => ApiKey::SETTING,
					'constant_name'   => ApiKey::CONSTANT,
				),
				'plugin'         => $plugin,
			)
		);
	}

	/**
	 * @param string $option The name of the option.
	 * @param mixed  $value  What it was set to.
	 */
	public function key_added( string $option, mixed $value ): void {
		$this->key_changed( $value );
	}

	/**
	 * @param mixed $old_value What the option was.
	 * @param mixed $value     What it is now.
	 */
	public function key_updated( mixed $old_value, mixed $value ): void {
		$this->key_changed( $value );
	}

	/**
	 * A key that was chosen on the Connectors screen, or removed there, is the
	 * key. A copy of an earlier build must not come back after "Remove".
	 *
	 * A new key can belong to another ARkid account, which makes every stored
	 * snapshot of a product suspect, so every product is looked at again. A key
	 * that was removed leaves nothing to look at them with.
	 */
	private function key_changed( mixed $value ): void {
		$this->key->drop_legacy();

		if ( is_string( $value ) && '' !== trim( $value ) ) {
			RefreshEmbeds::schedule_full_resync();
		}
	}
}
