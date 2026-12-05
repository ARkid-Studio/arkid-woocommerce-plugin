<?php
/**
 * Build the iframe / button-trigger HTML used by every renderer.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Frontend;

use Arkid\CatalogueLink\Settings\Options;

defined( 'ABSPATH' ) || exit;

class IframeFactory {

	public function __construct( private readonly Options $options ) {}

	/** Hosts the viewer iframe may point at. */
	private const DEFAULT_ALLOWED_HOSTS = array( 'catalogue.arkid.app' );

	/**
	 * The `sandbox` of every frame that shows the viewer: the six tokens ARkid sets
	 * on its own embed code, in its order. The viewer needs them for its links (a
	 * new tab), its downloads and its buy button (the page, after a tap). It submits
	 * no form, so `allow-forms` is not one.
	 *
	 * The scripts keep the same list as `VIEWER_SANDBOX` in
	 * `src/shared/viewer-sandbox.js`; `ViewerSandboxTest` fails when the two differ.
	 */
	public const SANDBOX = 'allow-same-origin allow-scripts allow-top-navigation-by-user-activation allow-downloads allow-popups allow-popups-to-escape-sandbox';

	/**
	 * Append `?source=woocommerce` (or merge) to the embed URL.
	 *
	 * Returns '' for anything that isn't an https URL on an allowed host. Embed
	 * URLs reach us from post meta and from block attributes in post_content,
	 * neither of which is host-checked on the way in — and every builder below
	 * early-returns on an empty URL, so one check here covers all render paths.
	 */
	public function viewer_url( string $embed_url ): string {
		// Normalised before the host is read, as every output of the address
		// normalises it: PHP and a browser read a backslash in the authority
		// differently (`https://evil.example\@catalogue.arkid.app/`), and `esc_url()`
		// removes it. The host that is checked is the host that is shown.
		$url = esc_url_raw( $embed_url );
		if ( '' === $url || ! $this->is_allowed_host( $url ) ) {
			return '';
		}
		return add_query_arg( 'source', 'woocommerce', $url );
	}

	/**
	 * The hosts a viewer may be loaded from, lower-cased.
	 *
	 * The only place the allow-list is read. The server-side check below and the
	 * list handed to the storefront script both come from here, so the two
	 * cannot disagree about what is allowed.
	 *
	 * @return array<int, string>
	 */
	public function allowed_hosts(): array {
		/**
		 * Filters the hosts a viewer iframe may be loaded from.
		 *
		 * @param mixed $hosts Bare hostnames; subdomains are allowed.
		 */
		$allowed = apply_filters(
			'arkid_catalogue_link_allowed_embed_hosts',
			self::DEFAULT_ALLOWED_HOSTS
		);

		if ( ! is_array( $allowed ) ) {
			return array();
		}

		$hosts = array();
		foreach ( $allowed as $candidate ) {
			$candidate = strtolower( is_scalar( $candidate ) ? (string) $candidate : '' );
			if ( '' !== $candidate ) {
				$hosts[] = $candidate;
			}
		}

		return array_values( array_unique( $hosts ) );
	}

	private function is_allowed_host( string $url ): bool {
		if ( 'https' !== wp_parse_url( $url, PHP_URL_SCHEME ) ) {
			return false;
		}

		// A viewer address has no user name or password. One only serves to make
		// the host read differently in a browser than here.
		if ( null !== wp_parse_url( $url, PHP_URL_USER ) || null !== wp_parse_url( $url, PHP_URL_PASS ) ) {
			return false;
		}

		$host = wp_parse_url( $url, PHP_URL_HOST );
		if ( ! is_string( $host ) || '' === $host ) {
			return false;
		}
		$host = strtolower( $host );

		foreach ( $this->allowed_hosts() as $candidate ) {
			if ( $host === $candidate || str_ends_with( $host, '.' . $candidate ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Inline iframe HTML.
	 *
	 * Sizing is handled entirely by the `arkid-catalogue-link__viewer` CSS
	 * class (full container width, 16/9 aspect ratio, `min-height: 550px`).
	 * Themes can override that one class to change the viewer dimensions.
	 */
	public function build_iframe( string $embed_url, string $product_name ): string {
		$src = $this->viewer_url( $embed_url );
		if ( '' === $src ) {
			return '';
		}

		$title = sprintf(
			/* translators: %s: product name */
			__( '%s 3D viewer', 'arkid-catalogue-link' ),
			$product_name
		);

		return sprintf(
			'<iframe class="arkid-catalogue-link__viewer" src="%1$s" loading="lazy" allow="xr-spatial-tracking" allowfullscreen referrerpolicy="strict-origin-when-cross-origin" sandbox="%3$s" title="%2$s"></iframe>',
			esc_url( $src ),
			esc_attr( $title ),
			esc_attr( self::SANDBOX )
		);
	}

	/**
	 * Image-based modal trigger — renders the product/embed thumbnail with a
	 * play icon overlay. Used as a gallery slide for the `last_image` position.
	 *
	 * The thumbnail is not checked here: it comes from `PostMeta::embed_image()`,
	 * which keeps it to https on the hosts of `Url::THUMBNAIL_HOSTS`.
	 */
	public function build_image_trigger( string $embed_url, string $product_name, string $thumbnail_url, string $modifier = '' ): string {
		$src = $this->viewer_url( $embed_url );
		if ( '' === $src ) {
			return '';
		}

		$class = trim( 'arkid-catalogue-link__trigger ' . $modifier );

		$open_label = sprintf(
			/* translators: %s: product name */
			__( 'Open 3D viewer for %s', 'arkid-catalogue-link' ),
			$product_name
		);

		$preview_html = '' !== $thumbnail_url
			? sprintf(
				'<img src="%s" alt="" loading="lazy" />',
				esc_url( $thumbnail_url )
			)
			: '';

		return sprintf(
			'<button type="button" class="%1$s" aria-haspopup="dialog" aria-expanded="false" aria-controls="arkid-catalogue-link__dialog" data-embed-url="%2$s" data-product-name="%3$s">%4$s<span class="arkid-catalogue-link__play-icon" aria-hidden="true">▶</span><span class="screen-reader-text">%5$s</span></button>',
			esc_attr( $class ),
			esc_url( $src ),
			esc_attr( $product_name ),
			$preview_html, // Pre-escaped above.
			esc_html( $open_label )
		);
	}

	/**
	 * Text-based modal trigger: a standalone button with the configurable label
	 * and the ARkid logo (the same icon the Shopify and Magento plugins use). No
	 * thumbnail. Used for the `button_only` position and the shortcode.
	 *
	 * @param string $label The text of the button; empty for the one in the settings.
	 */
	public function build_text_trigger( string $embed_url, string $product_name, string $label = '' ): string {
		$attributes = $this->text_trigger_attributes( $embed_url, $product_name );
		if ( null === $attributes ) {
			return '';
		}

		return '<button ' . self::attribute_string( $attributes ) . '>' . $this->trigger_content( $label ) . '</button>';
	}

	/**
	 * The attributes of the standalone button that opens the modal, or null when the
	 * address may not be shown.
	 *
	 * Split from `build_text_trigger()` so that a block can hand them to
	 * `get_block_wrapper_attributes()`, which merges its own classes and styles into
	 * the same tag. The values are not escaped: whoever prints them does that.
	 *
	 * @return array<string, string>|null
	 */
	public function text_trigger_attributes( string $embed_url, string $product_name ): ?array {
		$src = $this->viewer_url( $embed_url );
		if ( '' === $src ) {
			return null;
		}

		return array(
			'type'              => 'button',
			'class'             => 'arkid-catalogue-link__trigger arkid-catalogue-link__trigger--standalone' . $this->theme_classes(),
			'aria-haspopup'     => 'dialog',
			'aria-expanded'     => 'false',
			'aria-controls'     => 'arkid-catalogue-link__dialog',
			'data-embed-url'    => $src,
			'data-product-name' => $product_name,
		);
	}

	/**
	 * The attributes of the button that scrolls to the next viewer on the page.
	 *
	 * It is `hidden` until the storefront script has found a viewer to scroll to, so
	 * that a page without one (or without JavaScript) shows no button that does
	 * nothing.
	 *
	 * @return array<string, string>
	 */
	public function scroll_trigger_attributes(): array {
		return array(
			'type'   => 'button',
			'class'  => 'arkid-catalogue-link__scroll' . $this->theme_classes(),
			'hidden' => 'hidden',
		);
	}

	/**
	 * What is inside a standalone button: the logo, then the label.
	 *
	 * @param string $label The text of the button; empty for the one in the settings.
	 */
	public function trigger_content( string $label = '' ): string {
		$label = '' !== trim( $label ) ? trim( $label ) : $this->options->button_text();

		return sprintf(
			'<span class="arkid-catalogue-link__brand-icon" aria-hidden="true">%1$s</span><span class="arkid-catalogue-link__trigger-label">%2$s</span>',
			self::brand_icon_svg(), // Pre-trusted: bundled SVG asset shipped with the plugin.
			esc_html( $label )
		);
	}

	/**
	 * The classes that make the standalone button the theme's own, or none for the
	 * outline. `button alt` is what WooCommerce styles (as it does the Add to cart
	 * button) and `wp-element-button` is what a block theme's `theme.json` styles.
	 */
	private function theme_classes(): string {
		return Options::BUTTON_STYLE_THEME === $this->options->button_style()
			? ' button alt wp-element-button'
			: '';
	}

	/**
	 * Attributes as the markup of a tag, each value escaped.
	 *
	 * @param array<string, string> $attributes
	 */
	public static function attribute_string( array $attributes ): string {
		$parts = array();
		foreach ( $attributes as $name => $value ) {
			$parts[] = $name . '="' . esc_attr( $value ) . '"';
		}

		return implode( ' ', $parts );
	}

	/**
	 * Inline ARkid logo SVG. Read once per request, cached in static memory.
	 *
	 * Inlined (rather than served via `<img src>`) so the icon inherits the
	 * surrounding text colour through `fill="currentColor"`, matching the
	 * Shopify / Magento plugins' light/dark logic without needing two assets.
	 */
	private static function brand_icon_svg(): string {
		static $cached = null;
		if ( null !== $cached ) {
			return $cached;
		}

		$path = ARKID_CATALOGUE_LINK_PATH . 'assets/arkid-icon.svg';
		if ( ! is_readable( $path ) ) {
			$cached = '';
			return $cached;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file shipped with the plugin, not a remote URL.
		$svg = (string) file_get_contents( $path );
		// Strip leading XML declaration / BOM if present so the markup nests
		// cleanly inside the button.
		$svg    = preg_replace( '/^\s*<\?xml[^>]*\?>\s*/i', '', $svg ) ?? $svg;
		$cached = trim( $svg );
		return $cached;
	}

	/**
	 * `<a href>` no-script fallback (visible only when JS is disabled).
	 */
	public function build_noscript_link( string $embed_url, string $product_name ): string {
		$src = $this->viewer_url( $embed_url );
		if ( '' === $src ) {
			return '';
		}
		$label = sprintf(
			/* translators: %s: product name */
			__( 'Open the 3D viewer for %s in a new window', 'arkid-catalogue-link' ),
			$product_name
		);
		return sprintf(
			'<noscript><a href="%s" target="_blank" rel="noopener">%s</a></noscript>',
			esc_url( $src ),
			esc_html( $label )
		);
	}
}
