<?php
/**
 * Builds API clients with the API key that counts (see `Settings\ApiKey`).
 *
 * Deliberately not `final`: overriding `create()` in a test subclass is the
 * entire mocking story for every consumer.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Api;

use Arkid\CatalogueLink\Settings\ApiKey;

defined( 'ABSPATH' ) || exit;

class ClientFactory {

	public function __construct( private readonly ApiKey $key ) {}

	/**
	 * Whether there is an API key to ask with.
	 */
	public function has_key(): bool {
		return null !== $this->create();
	}

	/**
	 * Null when no API key is configured — every caller must handle that.
	 */
	public function create(): ?EmbedSource {
		$key = $this->key->value();

		return '' === $key ? null : new Client( $key );
	}
}
