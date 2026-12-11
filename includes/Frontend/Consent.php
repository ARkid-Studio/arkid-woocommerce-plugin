<?php
/**
 * Consent gate.
 *
 * Soft-depends on the WP Consent API (`wp-consent-api`). While `require_consent`
 * is on, which it is until the merchant turns it off:
 *  - If the WP Consent API isn't installed → render nothing (fail closed).
 *  - If it is installed → only render when `wp_has_consent('marketing')` is true.
 *
 * The viewer reports how it is used to ARkid, and WordPress.org asks that nothing
 * of the kind happens without consent unless the site owner chose so. So it is on
 * out of the box, and turning it off is the merchant's own decision.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Frontend;

use Arkid\CatalogueLink\Settings\Options;

defined( 'ABSPATH' ) || exit;

class Consent {

	public function __construct( private readonly Options $options ) {}

	public function may_render(): bool {
		if ( ! $this->options->require_consent() ) {
			return true;
		}
		if ( ! function_exists( 'wp_has_consent' ) ) {
			return false;
		}
		return (bool) wp_has_consent( 'marketing' );
	}

	/**
	 * Whether no visitor can see a viewer at all: consent is asked for, and the WP
	 * Consent API that would say whether it was given is not there. The settings
	 * and the setup checklist say so, so that a merchant is not left wondering why
	 * the product pages are empty.
	 */
	public function hides_every_viewer(): bool {
		return $this->options->require_consent() && ! function_exists( 'wp_has_consent' );
	}
}
