<?php
/**
 * Checks for URLs that arrive from outside the plugin.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Support;

defined( 'ABSPATH' ) || exit;

final class Url {

	/**
	 * The hosts a picture of ARkid may be loaded from, each one exactly: a
	 * subdomain, a port other than 443 and a trailing dot are other hosts.
	 *
	 * The one list. The admin script is handed it (`thumbnailHosts`), the privacy
	 * text and `readme.txt` name these hosts, and `tests/fixtures/urls/thumbnail-vectors.json`
	 * holds `thumbnail()` and `isThumbnailUrl()` to it. It does not govern the viewer
	 * iframe, which has its own list (`IframeFactory::allowed_hosts()`).
	 */
	public const THUMBNAIL_HOSTS = array( 'cloud.arkid.app', 'catalogue.arkid.app', 'arkid.app' );

	/**
	 * The URL when it is an absolute https URL with a host, else ''.
	 *
	 * For the links ARkid's API sends, which are shown and followed in wp-admin:
	 * `esc_url()` alone also lets `http:`, `ftp:` and `mailto:` through. The host is
	 * not checked; a picture goes through `thumbnail()`. The result is not escaped;
	 * pass it to `esc_url()` or `esc_attr()` where it is output.
	 */
	public static function https( string $url ): string {
		$url = trim( $url );
		if ( 'https' !== wp_parse_url( $url, PHP_URL_SCHEME ) ) {
			return '';
		}

		$host = wp_parse_url( $url, PHP_URL_HOST );

		return is_string( $host ) && '' !== $host ? $url : '';
	}

	/**
	 * The URL when it is a picture the plugin may show or keep, else '': a literal
	 * `https://` address whose host is one of `THUMBNAIL_HOSTS`, in any case, with no
	 * user name or password.
	 *
	 * Whatever stands before the first `/`, `?` or `#` must be a bare ASCII host and
	 * perhaps `:443`. Nothing is parsed and nothing is decoded: a `@`, a backslash, a
	 * `%`, a space, a letter that is not ASCII (an IDN look-alike) or a trailing dot
	 * all fail, because they are how an address is made to name one host here and
	 * another in a browser. A picture that fails is simply not shown. The result is
	 * not escaped; pass it to `esc_url()` or `esc_attr()` where it is output.
	 */
	public static function thumbnail( string $url ): string {
		$url = trim( $url, " \t\n\v\r" );
		if ( 1 !== preg_match( '~^https://([A-Za-z0-9.-]+)(?::([0-9]+))?(?:[/?#]|$)~D', $url, $found ) ) {
			return '';
		}

		// The group of the port is missing from the match when the address has none.
		if ( '443' !== ( $found[2] ?? '443' ) ) {
			return '';
		}

		return in_array( strtolower( $found[1] ), self::THUMBNAIL_HOSTS, true ) ? $url : '';
	}
}
