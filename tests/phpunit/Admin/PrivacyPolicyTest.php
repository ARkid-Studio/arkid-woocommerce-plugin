<?php
/**
 * The suggested privacy text, held to the readme's External services section.
 *
 * The text is a statement about what ARkid receives. It must say what the
 * section says, so these tests read both and compare the facts they share: the
 * hosts, how long ARkid keeps its logs, what a viewer sends, the links, and the
 * roles of the site and of ARkid.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Tests\Admin;

use Arkid\CatalogueLink\Admin\PrivacyPolicy;
use Arkid\CatalogueLink\Frontend\IframeFactory;
use Arkid\CatalogueLink\Support\Url;
use Brain\Monkey;
use Brain\Monkey\Actions;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

final class PrivacyPolicyTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
	}

	protected function tearDown(): void {
		// The expectations Brain Monkey sets are Mockery's, which PHPUnit does not count.
		$this->addToAssertionCount( \Mockery::getContainer()->mockery_getExpectationCount() );
		Monkey\tearDown();
		parent::tearDown();
	}

	private static function section(): string {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- The plugin's own readme.
		$readme = file_get_contents( dirname( __DIR__, 3 ) . '/readme.txt' );
		self::assertIsString( $readme );
		self::assertSame( 1, preg_match( '/^== External services ==\s*$(.*?)(?=^== )/ms', $readme, $m ) );

		return $m[1];
	}

	/**
	 * One answer of the readme's FAQ: the text between its heading and the next.
	 */
	private static function answer( string $question ): string {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- The plugin's own readme.
		$readme = file_get_contents( dirname( __DIR__, 3 ) . '/readme.txt' );
		self::assertIsString( $readme );
		self::assertSame( 1, preg_match( '/^= ' . preg_quote( $question, '/' ) . ' =\s*$(.*?)(?=^=)/ms', $readme, $m ), 'The FAQ has no "' . $question . '".' );

		return $m[1];
	}

	/**
	 * The text as a reader sees it: no markup, one space between words.
	 */
	private static function words( string $html ): string {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- No WordPress here; the text is the plugin's own.
		return (string) preg_replace( '/\s+/', ' ', html_entity_decode( strip_tags( $html ), ENT_QUOTES ) );
	}

	public function test_the_text_is_offered_to_the_policy_guide_when_wordpress_asks_for_it(): void {
		Actions\expectAdded( 'admin_init' )->once()->with( \Mockery::type( 'array' ) );

		( new PrivacyPolicy() )->register();
	}

	public function test_it_is_added_under_the_name_of_the_plugin_and_through_kses(): void {
		Functions\when( '__' )->returnArg();
		Functions\when( 'wp_kses_post' )->alias( static fn( string $html ): string => '[kses]' . $html );
		Functions\expect( 'wp_add_privacy_policy_content' )
			->once()
			->with( 'ARkid Catalogue Link', '[kses]' . PrivacyPolicy::text() );

		( new PrivacyPolicy() )->add_suggested_text();
	}

	public function test_it_names_every_host_the_readme_names_for_the_viewer(): void {
		$text = PrivacyPolicy::text();

		foreach ( array( 'catalogue.arkid.app', 'cloud.arkid.app' ) as $host ) {
			$this->assertStringContainsString( $host, self::section(), $host . ' is not in the readme any more.' );
			$this->assertStringContainsString( $host, $text, $host . ' is in the readme, so the suggested text has to name it.' );
		}
	}

	/**
	 * The pictures a visitor's browser loads come from the hosts the code allows,
	 * and the text says so in the words the readme uses.
	 */
	public function test_it_names_the_hosts_a_picture_may_come_from_as_the_readme_does(): void {
		$hosts = Url::THUMBNAIL_HOSTS;
		$last  = array_pop( $hosts );
		$list  = implode( ', ', $hosts ) . ' or ' . $last;

		$this->assertStringContainsString( 'from ' . $list, self::words( PrivacyPolicy::text() ), 'The suggested text has to name every host of Url::THUMBNAIL_HOSTS.' );
		$this->assertStringContainsString( 'only from ' . $list, self::words( self::section() ), 'The readme has to name every host of Url::THUMBNAIL_HOSTS.' );
		foreach ( Url::THUMBNAIL_HOSTS as $host ) {
			$this->assertStringContainsString( $host, PrivacyPolicy::text() );
			$this->assertStringContainsString( $host, self::section() );
		}
	}

	/**
	 * What the viewer sends, and what ARkid says about cookies and logs: the facts
	 * a visitor is told. One that the readme drops or changes has to go from the
	 * text too, and the other way round.
	 */
	public function test_it_says_what_the_readme_says_about_what_is_sent_and_kept(): void {
		$readme = self::words( self::section() );
		$text   = self::words( PrivacyPolicy::text() );

		foreach ( array(
			'receives at least',
			'IP address',
			'browser and operating system',
			'display resolution',
			'the viewer requested',
			'the website it was requested from',
			'the time of the request',
			'usage events',
			'whether and for how long AR was used',
			'browser language',
			'touch or AR support',
			'sets no cookies and stores no identifiers',
			'at most 14 months',
			'billing verification and security',
			'Google Scene Viewer on Android, Apple Quick Look on iOS',
			'WebXR',
			'QR code',
			'ARkid Technologies GmbH (Austria)',
			'Art. 28 GDPR',
			'No customer data, order data or product data',
		) as $fact ) {
			$this->assertStringContainsString( $fact, $readme, '"' . $fact . '" is not in the readme.' );
		}

		foreach ( array(
			'receives at least',
			'IP address',
			'browser and operating system',
			'display resolution',
			'the viewer requested',
			'the website it was requested from',
			'the time of the request',
			'usage events',
			'whether and for how long AR was used',
			'browser language',
			'touch or AR support',
			'sets no cookies and stores no identifiers',
			'at most 14 months',
			'billing verification and security',
			'Google Scene Viewer on Android, Apple Quick Look on iOS',
			'WebXR',
			'QR code',
			'ARkid Technologies GmbH (Austria)',
			'Art. 28 GDPR',
			'no data about our customers',
		) as $fact ) {
			$this->assertStringContainsString( $fact, $text, '"' . $fact . '" is in the readme and not in the suggested text.' );
		}
	}

	/**
	 * What the sandbox of the viewer's frame lets it do, in words, for each token
	 * of the constant. A token that is added, with no words here, fails; so does
	 * one whose words are missing from the FAQ of the readme (the External
	 * services section has no room left under the 2,500 words of the Description
	 * tab) or from the suggested text.
	 */
	public function test_both_say_what_each_token_of_the_sandbox_lets_the_frame_do(): void {
		$words = array(
			'allow-same-origin'                       => 'keep its own origin',
			'allow-scripts'                           => 'run its scripts',
			'allow-top-navigation-by-user-activation' => 'only after a tap or click',
			'allow-downloads'                         => 'start a download',
			'allow-popups'                            => 'open a link in a new tab or window',
			'allow-popups-to-escape-sandbox'          => 'no longer sandboxed',
		);

		$this->assertSame( explode( ' ', IframeFactory::SANDBOX ), array_keys( $words ), 'A token of the sandbox has no words here, or one of these is not a token.' );

		$readme = self::words( self::answer( 'What is the viewer\'s frame allowed to do?' ) );
		$text   = self::words( PrivacyPolicy::text() );
		foreach ( $words as $token => $phrase ) {
			$this->assertStringContainsStringIgnoringCase( $phrase, $readme, 'The readme does not say what ' . $token . ' allows.' );
			$this->assertStringContainsStringIgnoringCase( $phrase, $text, 'The suggested text does not say what ' . $token . ' allows.' );
		}
		$this->assertStringContainsString( 'cannot submit a form', $readme );
		$this->assertStringContainsString( 'cannot submit a form', $text );
	}

	public function test_it_links_the_same_pages_as_the_readme_and_only_over_https(): void {
		preg_match_all( '/<a href="([^"]+)"/', PrivacyPolicy::text(), $found );

		$this->assertEqualsCanonicalizing( array( 'https://arkid.app/privacy/', 'https://arkid.app/viewer-privacy/' ), array_unique( $found[1] ) );
		foreach ( array_unique( $found[1] ) as $link ) {
			$this->assertStringContainsString( '(' . $link . ')', self::section(), $link . ' is not linked in the readme.' );
		}
	}

	public function test_both_say_that_no_page_address_is_sent_from_localhost_or_with_a_port(): void {
		$this->assertStringContainsString( 'from a production site only and never an address on localhost or with a port', self::words( PrivacyPolicy::text() ) );
		$this->assertStringContainsString( 'from a production site only (`WP_ENVIRONMENT_TYPE`), not on localhost or with a port', self::words( self::section() ) );
	}

	public function test_the_site_is_the_controller_and_arkid_the_processor(): void {
		$text = self::words( PrivacyPolicy::text() );

		$this->assertStringContainsString( 'We are responsible for this processing, and ARkid processes the data on our behalf under a data processing agreement', $text );
		$this->assertStringContainsString( 'you as the site operator are the controller', self::words( self::section() ) );
		$this->assertStringContainsString( 'ARkid acts as your processor', self::words( self::section() ) );
	}

	public function test_it_tells_the_person_who_writes_the_policy_what_to_check(): void {
		$text = PrivacyPolicy::text();

		$this->assertGreaterThanOrEqual( 5, substr_count( $text, 'class="privacy-policy-tutorial"' ) );
		$this->assertGreaterThanOrEqual( 5, substr_count( $text, 'class="privacy-policy-text"' ) );
		$this->assertStringContainsString( 'not legal advice', $text );
		$this->assertStringContainsString( 'Require visitor consent', $text );
		$this->assertStringContainsString( 'Product page address', $text );
	}

	public function test_it_is_markup_the_policy_guide_keeps_and_nothing_that_runs(): void {
		$text = PrivacyPolicy::text();

		$this->assertDoesNotMatchRegularExpression( '/<(script|style|iframe|img|form|input|object|embed)\b/i', $text );
		$this->assertDoesNotMatchRegularExpression( '/\son[a-z]+=/i', $text );
		$this->assertSame( substr_count( $text, '<p' ), substr_count( $text, '</p>' ) );
		$this->assertSame( substr_count( $text, '<div' ), substr_count( $text, '</div>' ) );
		$this->assertStringStartsWith( '<div class="wp-suggested-text">', $text );
		// A link that opens a new tab must not hand the page to the new one.
		$this->assertSame( substr_count( $text, 'target="_blank"' ), substr_count( $text, 'rel="noopener"' ) );
	}
}
