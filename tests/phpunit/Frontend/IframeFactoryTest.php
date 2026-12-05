<?php

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Tests\Frontend;

use Arkid\CatalogueLink\Frontend\IframeFactory;
use Arkid\CatalogueLink\Settings\Options;
require_once __DIR__ . '/wp-parse-url-stub.php';

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

final class IframeFactoryTest extends TestCase {

	/**
	 * Values the stubbed `apply_filters()` returns instead of passing the default
	 * through, keyed by hook name.
	 *
	 * @var array<string, mixed>
	 */
	private array $filtered = array();

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();

		Functions\stubs(
			array(
				'esc_url'      => static fn( string $u ): string => htmlspecialchars( $u, ENT_QUOTES ),
				// As WordPress does: characters that cannot be in an address, a backslash among them, are removed.
				'esc_url_raw'  => static fn( string $u ): string => (string) preg_replace( '|[^a-z0-9-~+_.?#=!&;,/:%@$\|*\'()\[\]\x80-\xff]|i', '', $u ),
				'esc_attr'     => static fn( string $s ): string => htmlspecialchars( $s, ENT_QUOTES ),
				'esc_html'     => static fn( string $s ): string => htmlspecialchars( $s, ENT_QUOTES ),
				'__'           => static fn( string $s ): string => $s,
				'add_query_arg' => static function ( string $key, string $value, string $url ): string {
					$sep = str_contains( $url, '?' ) ? '&' : '?';
					return $url . $sep . $key . '=' . $value;
				},
				'wp_parse_url'  => static fn( string $url, int $component = -1 ) => wp_parse_url_stub( $url, $component ),
			)
		);

		$this->filtered = array();
		Functions\when( 'apply_filters' )->alias(
			fn( string $hook, $value ) => array_key_exists( $hook, $this->filtered )
				? $this->filtered[ $hook ]
				: $value
		);
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	public function test_viewer_url_appends_woocommerce_source(): void {
		$factory = new IframeFactory( $this->options() );

		$this->assertSame(
			'https://catalogue.arkid.app/embed/abc?source=woocommerce',
			$factory->viewer_url( 'https://catalogue.arkid.app/embed/abc' )
		);
	}

	public function test_viewer_url_returns_empty_for_empty_input(): void {
		$factory = new IframeFactory( $this->options() );
		$this->assertSame( '', $factory->viewer_url( '' ) );
	}

	public function test_iframe_includes_safe_attributes(): void {
		$factory = new IframeFactory( $this->options() );

		$html = $factory->build_iframe( 'https://catalogue.arkid.app/embed/abc', 'Felix' );

		$this->assertStringContainsString( 'src="https://catalogue.arkid.app/embed/abc?source=woocommerce"', $html );
		$this->assertStringContainsString( 'loading="lazy"', $html );
		$this->assertStringContainsString( 'allow="xr-spatial-tracking"', $html );
		$this->assertStringContainsString( 'allowfullscreen', $html );
		$this->assertStringContainsString( 'sandbox="' . IframeFactory::SANDBOX . '"', $html );
		$this->assertStringNotContainsString( 'allow-forms', $html );
		$this->assertStringContainsString( 'title="', $html );
	}

	public function test_iframe_carries_viewer_class_and_no_inline_size(): void {
		// Sizing is handled by the `arkid-catalogue-link__viewer` CSS class —
		// the iframe should NOT have any inline `style` attribute or
		// width/height attributes.
		$factory = new IframeFactory( $this->options() );

		$html = $factory->build_iframe( 'https://catalogue.arkid.app/e/x', 'p' );

		$this->assertStringContainsString( 'class="arkid-catalogue-link__viewer"', $html );
		$this->assertStringNotContainsString( 'style=', $html );
		$this->assertStringNotContainsString( 'aspect-ratio', $html );
		$this->assertStringNotContainsString( 'min-height', $html );
	}

	public function test_image_trigger_carries_data_url_and_thumbnail(): void {
		$factory = new IframeFactory( $this->options() );

		$html = $factory->build_image_trigger(
			'https://catalogue.arkid.app/embed/abc',
			'Felix',
			'https://cdn.example/img.webp',
			'arkid-catalogue-link__trigger--gallery'
		);

		$this->assertStringContainsString( 'data-embed-url="https://catalogue.arkid.app/embed/abc?source=woocommerce"', $html );
		$this->assertStringContainsString( 'aria-controls="arkid-catalogue-link__dialog"', $html );
		$this->assertStringContainsString( 'src="https://cdn.example/img.webp"', $html );
		$this->assertStringContainsString( 'arkid-catalogue-link__trigger--gallery', $html );
	}

	public function test_text_trigger_uses_configured_button_text_and_omits_image(): void {
		$factory = new IframeFactory( $this->options( button_text: 'Show in 3D' ) );

		$html = $factory->build_text_trigger(
			'https://catalogue.arkid.app/embed/abc',
			'Felix'
		);

		$this->assertStringContainsString( 'data-embed-url="https://catalogue.arkid.app/embed/abc?source=woocommerce"', $html );
		$this->assertStringContainsString( 'arkid-catalogue-link__trigger--standalone', $html );
		$this->assertStringContainsString( '>Show in 3D<', $html );
		$this->assertStringNotContainsString( '<img', $html );
	}

	/**
	 * The "Button text" setting labels the standalone trigger only. The settings
	 * description used to claim it labelled the last-image modal button too, which
	 * is a thumbnail with a play icon and never reads the option.
	 */
	public function test_the_configured_button_text_does_not_reach_the_image_trigger(): void {
		$factory = new IframeFactory( $this->options( button_text: 'Show in 3D' ) );

		$html = $factory->build_image_trigger(
			'https://catalogue.arkid.app/embed/abc',
			'Felix',
			'https://cdn.example/img.webp'
		);

		$this->assertStringNotContainsString( 'Show in 3D', $html );
	}

	public function test_text_trigger_includes_inline_brand_icon_svg(): void {
		$factory = new IframeFactory( $this->options() );

		$html = $factory->build_text_trigger( 'https://catalogue.arkid.app/e/x', 'p' );

		$this->assertStringContainsString( 'arkid-catalogue-link__brand-icon', $html );
		$this->assertStringContainsString( '<svg', $html );
		$this->assertStringContainsString( 'fill="currentColor"', $html );
		$this->assertStringNotContainsString( '<?xml', $html );
	}

	public function test_text_trigger_falls_back_to_default_text(): void {
		Functions\when( '__' )->returnArg( 1 );
		$factory = new IframeFactory( $this->options() );

		$html = $factory->build_text_trigger( 'https://catalogue.arkid.app/e/x', 'p' );

		$this->assertStringContainsString(
			'>' . htmlspecialchars( Options::default_button_text(), ENT_QUOTES ) . '<',
			$html
		);
	}

	public function test_text_trigger_is_an_outline_unless_the_theme_style_is_chosen(): void {
		$factory = new IframeFactory( $this->options() );

		$html = $factory->build_text_trigger( 'https://catalogue.arkid.app/e/x', 'p' );

		$this->assertStringContainsString( 'class="arkid-catalogue-link__trigger arkid-catalogue-link__trigger--standalone"', $html );
		$this->assertStringNotContainsString( 'wp-element-button', $html );
	}

	public function test_text_trigger_is_a_button_of_the_theme_when_the_setting_says_so(): void {
		$factory = new IframeFactory( $this->options( button_style: Options::BUTTON_STYLE_THEME ) );

		$html = $factory->build_text_trigger( 'https://catalogue.arkid.app/e/x', 'p' );

		$this->assertStringContainsString(
			'class="arkid-catalogue-link__trigger arkid-catalogue-link__trigger--standalone button alt wp-element-button"',
			$html
		);
	}

	public function test_text_trigger_takes_a_label_of_its_own_and_escapes_it(): void {
		$factory = new IframeFactory( $this->options( button_text: 'Site text' ) );

		$html = $factory->build_text_trigger( 'https://catalogue.arkid.app/e/x', 'p', 'Try <b>it</b>' );

		$this->assertStringContainsString( '>Try &lt;b&gt;it&lt;/b&gt;<', $html );
		$this->assertStringNotContainsString( 'Site text', $html );
		$this->assertStringNotContainsString( '<b>', $html );
	}

	public function test_a_blank_label_is_the_text_of_the_settings(): void {
		$factory = new IframeFactory( $this->options( button_text: 'Site text' ) );

		$this->assertStringContainsString( '>Site text<', $factory->trigger_content( '   ' ) );
	}

	public function test_text_trigger_attributes_are_what_the_markup_is_made_of(): void {
		$factory    = new IframeFactory( $this->options() );
		$attributes = $factory->text_trigger_attributes( 'https://catalogue.arkid.app/e/x', 'The "Chair"' );

		$this->assertIsArray( $attributes );
		$this->assertSame( 'button', $attributes['type'] );
		$this->assertSame( 'https://catalogue.arkid.app/e/x?source=woocommerce', $attributes['data-embed-url'] );
		// Raw: whoever prints them escapes them, so that a block can merge them into its own tag.
		$this->assertSame( 'The "Chair"', $attributes['data-product-name'] );
		$this->assertStringContainsString( 'data-product-name="The &quot;Chair&quot;"', IframeFactory::attribute_string( $attributes ) );
	}

	public function test_there_are_no_trigger_attributes_for_a_disallowed_host(): void {
		$factory = new IframeFactory( $this->options() );

		$this->assertNull( $factory->text_trigger_attributes( 'https://evil.example/e/abc', 'p' ) );
	}

	/**
	 * The page script opens the modal for every `.arkid-catalogue-link__trigger`, so
	 * a button that scrolls must not carry that class, or one click would do both.
	 */
	public function test_the_scroll_button_is_not_a_modal_trigger_and_waits_hidden_for_the_script(): void {
		$factory    = new IframeFactory( $this->options() );
		$attributes = $factory->scroll_trigger_attributes();

		$this->assertSame( 'arkid-catalogue-link__scroll', $attributes['class'] );
		$this->assertArrayHasKey( 'hidden', $attributes );
		$this->assertArrayNotHasKey( 'data-embed-url', $attributes );
		$this->assertArrayNotHasKey( 'aria-haspopup', $attributes );
	}

	public function test_the_scroll_button_follows_the_button_style_too(): void {
		$factory = new IframeFactory( $this->options( button_style: Options::BUTTON_STYLE_THEME ) );

		$this->assertSame(
			'arkid-catalogue-link__scroll button alt wp-element-button',
			$factory->scroll_trigger_attributes()['class']
		);
	}

	public function test_noscript_link_uses_embed_url(): void {
		$factory = new IframeFactory( $this->options() );

		$html = $factory->build_noscript_link( 'https://catalogue.arkid.app/e/x', 'p' );

		$this->assertStringContainsString( '<noscript>', $html );
		$this->assertStringContainsString( 'href="https://catalogue.arkid.app/e/x?source=woocommerce"', $html );
		$this->assertStringContainsString( 'target="_blank"', $html );
	}

	private function options( ?string $button_text = null, string $button_style = '' ): Options {
		$option = array(
			'button_text'  => $button_text ?? '',
			'button_style' => $button_style,
		);

		Functions\expect( 'get_option' )
			->andReturn( $option );

		return new Options();
	}

	/**
	 * @dataProvider provide_disallowed_urls
	 */
	public function test_viewer_url_rejects_urls_outside_the_allow_list( string $url ): void {
		$factory = new IframeFactory( $this->options() );

		$this->assertSame( '', $factory->viewer_url( $url ) );
	}

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function provide_disallowed_urls(): array {
		return array(
			'other host'        => array( 'https://evil.example/e/abc' ),
			'http scheme'       => array( 'http://catalogue.arkid.app/e/abc' ),
			'lookalike suffix'  => array( 'https://notcatalogue.arkid.app.evil.example/e/abc' ),
			'no scheme'         => array( 'catalogue.arkid.app/e/abc' ),
			'javascript scheme' => array( 'javascript:alert(1)' ),
			'empty'             => array( '' ),
			// PHP reads the host after the `@`, a browser reads a backslash as the end of the authority.
			'backslash before an at sign' => array( 'https://evil.example\\@catalogue.arkid.app/e/abc' ),
			'user name'                   => array( 'https://evil.example@catalogue.arkid.app/e/abc' ),
			'user name and password'      => array( 'https://user:secret@catalogue.arkid.app/e/abc' ),
		);
	}

	public function test_viewer_url_allows_subdomains_of_an_allowed_host(): void {
		$factory = new IframeFactory( $this->options() );

		$this->assertStringStartsWith(
			'https://eu.catalogue.arkid.app/e/abc',
			$factory->viewer_url( 'https://eu.catalogue.arkid.app/e/abc' )
		);
	}

	public function test_every_builder_renders_nothing_for_a_disallowed_host(): void {
		$factory = new IframeFactory( $this->options() );
		$bad     = 'https://evil.example/e/abc';

		$this->assertSame( '', $factory->build_iframe( $bad, 'p' ) );
		$this->assertSame( '', $factory->build_text_trigger( $bad, 'p' ) );
		$this->assertSame( '', $factory->build_noscript_link( $bad, 'p' ) );
		$this->assertSame( '', $factory->build_image_trigger( $bad, 'p', 'https://cdn.example/i.webp' ) );
	}

	public function test_allowed_hosts_defaults_to_the_catalogue_host(): void {
		$factory = new IframeFactory( $this->options() );

		$this->assertSame( array( 'catalogue.arkid.app' ), $factory->allowed_hosts() );
	}

	/**
	 * The storefront script is handed this list, and it compares host names
	 * exactly, so the list must be lower-cased, free of blanks and non-strings,
	 * and free of duplicates.
	 */
	public function test_allowed_hosts_is_the_normalised_filter_result(): void {
		$this->filtered['arkid_catalogue_link_allowed_embed_hosts'] = array(
			'EU.Example.COM',
			'',
			null,
			array( 'nested' ),
			'a.example',
			'A.EXAMPLE',
		);
		$factory = new IframeFactory( $this->options() );

		$this->assertSame( array( 'eu.example.com', 'a.example' ), $factory->allowed_hosts() );
	}

	public function test_allowed_hosts_is_empty_when_the_filter_returns_a_non_array(): void {
		$this->filtered['arkid_catalogue_link_allowed_embed_hosts'] = 'catalogue.arkid.app';
		$factory = new IframeFactory( $this->options() );

		$this->assertSame( array(), $factory->allowed_hosts() );
	}

	/**
	 * One list drives both the server-side check and the script, so narrowing it
	 * must narrow both.
	 */
	public function test_viewer_url_follows_the_filtered_allow_list(): void {
		$this->filtered['arkid_catalogue_link_allowed_embed_hosts'] = array( 'viewer.example.com' );
		$factory = new IframeFactory( $this->options() );

		$this->assertNotSame( '', $factory->viewer_url( 'https://viewer.example.com/e/1' ) );
		$this->assertSame( '', $factory->viewer_url( 'https://catalogue.arkid.app/e/1' ) );
	}
}
