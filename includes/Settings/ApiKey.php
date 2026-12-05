<?php
/**
 * The ARkid API key: where it can be kept, and which copy counts.
 *
 * Everything that needs the key asks here. It is kept in WordPress's own place
 * for the keys of a service, Settings → Connectors (see {@see Connector}), or in
 * `wp-config.php` as the constant `ARKID_API_KEY`, which keeps it out of the
 * database. Builds before the Connectors screen used had kept it among the
 * WooCommerce integration settings, and still do until the migration has moved
 * it (see {@see ApiKey::migrate_legacy()}).
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Settings;

defined( 'ABSPATH' ) || exit;

final class ApiKey {

	/** The id of the connector in WordPress's registry. */
	public const CONNECTOR_ID = 'arkid_catalogue_link';

	/** The option that holds the key of the connector. WordPress registers it, and masks it in its REST answers. */
	public const SETTING = 'arkid_catalogue_link_api_key';

	/** A constant of `wp-config.php` that takes the place of the setting. */
	public const CONSTANT = 'ARKID_API_KEY';

	/** Where the key that counts is kept: see {@see ApiKey::source()}. */
	public const SOURCE_CONSTANT  = 'constant';
	public const SOURCE_CONNECTOR = 'connector';
	public const SOURCE_LEGACY    = 'legacy';
	public const SOURCE_NONE      = 'none';

	/**
	 * @param string $constant The constant to look for; the plugin's own unless a test says otherwise.
	 */
	public function __construct( private readonly string $constant = self::CONSTANT ) {}

	/**
	 * The key, or '' when there is none.
	 */
	public function value(): string {
		return $this->resolve()[0];
	}

	/**
	 * Where the key that counts is kept: `SOURCE_*`.
	 */
	public function source(): string {
		return $this->resolve()[1];
	}

	/**
	 * Move the key of an earlier build into the connector's setting, and clear
	 * the old one. Safe to run twice.
	 *
	 * The old value is copied only to an empty setting: a key that is already
	 * there was chosen on the Connectors screen and stays. The old one is cleared
	 * once the copy reads back, so that a write that failed leaves the key where
	 * it was found.
	 */
	public function migrate_legacy(): void {
		$legacy = $this->legacy();
		if ( '' !== $legacy && '' === self::stored() && ! self::store( $legacy ) ) {
			return;
		}

		$this->drop_legacy();
	}

	/**
	 * Clear the key that an earlier build kept among the integration settings.
	 * The other settings stay.
	 */
	public function drop_legacy(): void {
		$settings = get_option( Options::OPTION_KEY, array() );
		if ( ! is_array( $settings ) || ! array_key_exists( 'api_key', $settings ) ) {
			return;
		}

		unset( $settings['api_key'] );
		update_option( Options::OPTION_KEY, $settings );
	}

	/**
	 * The order is the one WordPress uses for its own connectors, without the
	 * environment variable (see {@see Connector::add()}): the constant, then the
	 * setting, then, until it has been migrated, the old place.
	 *
	 * @return array{0: string, 1: string} The key and where it is kept.
	 */
	private function resolve(): array {
		$value = $this->constant();
		if ( '' !== $value ) {
			return array( $value, self::SOURCE_CONSTANT );
		}

		$value = self::stored();
		if ( '' !== $value ) {
			return array( $value, self::SOURCE_CONNECTOR );
		}

		$value = $this->legacy();
		if ( '' !== $value ) {
			return array( $value, self::SOURCE_LEGACY );
		}

		return array( '', self::SOURCE_NONE );
	}

	private function constant(): string {
		return '' !== $this->constant && defined( $this->constant ) ? self::text( constant( $this->constant ) ) : '';
	}

	private static function stored(): string {
		return self::text( get_option( self::SETTING, '' ) );
	}

	/**
	 * Whether the setting reads back as the key that was written.
	 */
	private static function store( string $key ): bool {
		update_option( self::SETTING, $key );

		return self::stored() === $key;
	}

	/**
	 * What an earlier build kept among the settings of the WooCommerce integration.
	 */
	private function legacy(): string {
		$settings = get_option( Options::OPTION_KEY, array() );

		return is_array( $settings ) ? self::text( $settings['api_key'] ?? '' ) : '';
	}

	/**
	 * A key as text: anything that is not a string is no key, and a line break
	 * or a space around the one that was pasted is not a part of it.
	 */
	private static function text( mixed $value ): string {
		return is_string( $value ) ? trim( $value ) : '';
	}
}
