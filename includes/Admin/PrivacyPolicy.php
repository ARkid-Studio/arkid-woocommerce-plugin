<?php
/**
 * Suggested text for the site's privacy policy.
 *
 * It appears under Settings → Privacy → Policy Guide, where WordPress collects
 * what each plugin says about the data it handles, and says what the viewer
 * sends to ARkid when a visitor sees one. It follows the "External services"
 * section of readme.txt, which `tests/phpunit/Admin/PrivacyPolicyTest.php` holds
 * it to (the hosts, the length of time ARkid keeps its logs, and the links).
 *
 * The text is in English only, on purpose. It is a statement of law as much as
 * of fact, and a translation of it should be read by whoever is responsible for
 * data protection at ARkid before it is shown to anyone. When one has been, wrap
 * the sentences in `__()` with the text domain and add the translations then.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Admin;

use Arkid\CatalogueLink\Support\Url;

defined( 'ABSPATH' ) || exit;

final class PrivacyPolicy {

	public function register(): void {
		add_action( 'admin_init', array( $this, 'add_suggested_text' ) );
	}

	/**
	 * Hand the text to the Policy Guide. WordPress only accepts it while
	 * `admin_init` runs, which is why this is a hook and not part of boot.
	 */
	public function add_suggested_text(): void {
		wp_add_privacy_policy_content(
			__( 'ARkid Catalogue Link', 'arkid-catalogue-link' ),
			wp_kses_post( self::text() )
		);
	}

	/**
	 * The suggested text, as HTML. The paragraphs of class `privacy-policy-tutorial`
	 * are for the person who writes the policy and are not meant to be copied; the
	 * ones that follow "Suggested text:" are.
	 */
	public static function text(): string {
		$suggested = '<strong class="privacy-policy-text">Suggested text:</strong> ';

		// The hosts a picture may come from, as the code limits them.
		$picture_hosts = Url::THUMBNAIL_HOSTS;
		$last_host     = array_pop( $picture_hosts );
		$picture_hosts = implode( ', ', $picture_hosts ) . ' or ' . $last_host;

		return '<div class="wp-suggested-text">'
			. '<p class="privacy-policy-tutorial">This is suggested wording for a store that shows the 3D and augmented reality (AR) viewers of ARkid Catalogue with this plugin. It is not legal advice: check it against how you use the viewers, and have the person responsible for data protection on your site approve it. It is in English only.</p>'

			. '<h2>3D and AR viewers from ARkid</h2>'
			. '<p class="privacy-policy-tutorial">Product pages (and pages and posts that have a viewer) load each viewer from ARkid, so the visitor\'s browser contacts ARkid directly. The plugin does not send ARkid the visitor\'s name, order or account, and the viewer sets no cookies, according to ARkid. The data below is what ARkid\'s <a href="https://arkid.app/viewer-privacy/" target="_blank" rel="noopener">viewer privacy notice</a> says it receives.</p>'
			. '<p>' . $suggested . 'Some pages of our shop show an interactive 3D viewer, with augmented reality (AR) on supported phones and tablets. The viewer is provided by ARkid Technologies GmbH (Austria) and is loaded from its servers (catalogue.arkid.app), together with the 3D model files it shows (cloud.arkid.app) and the pictures that go with it (from ' . $picture_hosts . '). When it loads, your browser contacts ARkid directly, so ARkid receives at least your IP address, your browser and operating system, your display resolution, the viewer requested, the website it was requested from and the time of the request. The viewer also reports usage events to ARkid, such as that it loaded or was viewed, how long loading took, whether and for how long AR was used, and errors, together with your browser language and whether your device has touch or AR support. ARkid uses this data to deliver the viewer and to give us aggregate view statistics. According to ARkid, the viewer sets no cookies and stores no identifiers on your device, and ARkid keeps its raw request logs for at most 14 months, for billing verification and security.</p>'
			. '<p>' . $suggested . 'The viewer runs in a frame that your browser sandboxes. The frame can run its scripts and keep its own origin (catalogue.arkid.app, not the origin of our shop), open a link in a new tab or window that is no longer sandboxed, start a download and, only after a tap or click, take your tab on to another page, as the buy button of a viewer does. It cannot submit a form.</p>'

			. '<h2>Who is responsible</h2>'
			. '<p class="privacy-policy-tutorial">According to ARkid\'s viewer privacy notice, the operator of the site is the controller of this usage measurement and ARkid acts as its processor under a data processing agreement (Art. 28 GDPR). Only use the sentence below when that agreement is in place for your ARkid account.</p>'
			. '<p>' . $suggested . 'We are responsible for this processing, and ARkid processes the data on our behalf under a data processing agreement. More information is in <a href="https://arkid.app/privacy/" target="_blank" rel="noopener">ARkid\'s privacy policy</a> and its <a href="https://arkid.app/viewer-privacy/" target="_blank" rel="noopener">viewer privacy notice</a>.</p>'

			. '<h2>Augmented reality</h2>'
			. '<p>' . $suggested . 'When you start AR on a phone or tablet, the viewer hands the model to your browser\'s WebXR support or to your device\'s own AR viewer (Google Scene Viewer on Android, Apple Quick Look on iOS). That viewer uses your camera and is provided by Google or Apple. The viewer can also show a QR code that opens it on a phone.</p>'

			. '<h2>Consent</h2>'
			. '<p class="privacy-policy-tutorial">"Require visitor consent" is on in the plugin\'s settings unless you turned it off. While it is on (it needs the WP Consent API plugin), the viewer is left out for visitors who have not granted marketing consent. Use the sentence below only then, and say where a visitor gives consent.</p>'
			. '<p>' . $suggested . 'We show the 3D and AR viewer, and the pictures that go with it, only when you have consented to marketing in our consent settings. Until then your browser does not load them from ARkid.</p>'

			. '<h2>Our connection to ARkid</h2>'
			. '<p class="privacy-policy-tutorial">The plugin also connects your server to ARkid, with your API key, to read and change the viewers of your ARkid account and to read your viewing statistics. WordPress keeps the key, which you enter under Settings → Connectors, in your database as plain text, so whoever can read the database can read the key; define ARKID_API_KEY in wp-config.php to keep it out of the database. It sends no customer data, order data or product data, and the names of your products are compared on your server. Product pages never make that connection. With "Product page address" on (it is off), the address of a published product page is sent to ARkid, from a production site only and never an address on localhost or with a port. ARkid sees your server\'s IP address, as with any request. In wp-admin the browsers of your staff also contact ARkid when they open a preview, the block editor or the "Edit look" dialog, and load preview images from ARkid, which discloses their IP address in the same way.</p>'
			. '<p>' . $suggested . 'Our shop\'s server connects to ARkid to manage our viewers. These requests carry our API key and what we change about a viewer. They carry no data about our customers or their orders.</p>'
			. '</div>';
	}
}
