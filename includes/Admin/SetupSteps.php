<?php
/**
 * The three steps from a fresh install to a viewer on a product page, as a
 * checklist: connect the account, say where viewers appear, link products.
 *
 * Shown on the plugin's settings tab and on the Overview. It is local and
 * static: what it says is worked out from the key, the saved settings and the
 * shop's own products, and the words are the plugin's own.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Admin;

use Arkid\CatalogueLink\Blocks\EmbedBlock;
use Arkid\CatalogueLink\PostMeta;
use Arkid\CatalogueLink\Settings\IntegrationSettings;
use Arkid\CatalogueLink\Settings\Options;
use Arkid\CatalogueLink\Support\Capabilities;

defined( 'ABSPATH' ) || exit;

final class SetupSteps {

	/** The field of the settings tab that sets the position, which a link on that tab jumps to. */
	private const POSITION_FIELD = 'woocommerce_' . IntegrationSettings::ID . '_default_position';

	/** The field of the settings tab that asks for consent. */
	private const CONSENT_FIELD = 'woocommerce_' . IntegrationSettings::ID . '_require_consent';

	/**
	 * @param bool     $connected         Whether ARkid accepted the API key.
	 * @param string   $position          The saved position of viewers (`Options::POSITION_*`).
	 * @param bool     $position_saved    Whether the settings were saved with one, as against the default that applies until then.
	 * @param int      $live              How many products show a viewer.
	 * @param int|null $matches           How many products without a viewer may have a match; null when that was not worked out.
	 * @param bool     $matches_truncated Whether there may be more matches than `$matches`.
	 * @param bool     $on_settings       Whether the card is on the settings tab itself, where the key and the position are a click away.
	 * @param int|null $viewers           How many viewers the account has; null when that is not known.
	 * @param bool     $consent_hides     Whether the consent gate hides every viewer from every visitor (`Frontend\Consent::hides_every_viewer()`).
	 */
	public function __construct(
		private readonly bool $connected,
		private readonly string $position,
		private readonly bool $position_saved,
		private readonly int $live,
		private readonly ?int $matches = null,
		private readonly bool $matches_truncated = false,
		private readonly bool $on_settings = false,
		private readonly ?int $viewers = null,
		private readonly bool $consent_hides = false
	) {}

	/**
	 * Whether every step is done.
	 */
	public function is_complete(): bool {
		return $this->connected && $this->positioned() && $this->live > 0;
	}

	/**
	 * Whether the second step is done: a position was saved, and visitors can be
	 * shown a viewer there. A consent gate that hides every viewer leaves it to do,
	 * so the checklist stays until the merchant has decided about consent.
	 */
	private function positioned(): bool {
		return $this->connected && $this->position_saved && ! $this->consent_hides;
	}

	/**
	 * The card, as HTML.
	 */
	public function render(): string {
		$steps = array(
			array( $this->connected, __( 'Connect your ARkid account', 'arkid-catalogue-link' ), $this->connect_text(), '' ),
			array( $this->positioned(), __( 'Choose where viewers appear', 'arkid-catalogue-link' ), $this->position_text(), $this->consent_hides ? $this->consent_text() : '' ),
			array( $this->live > 0, __( 'Link products to viewers', 'arkid-catalogue-link' ), $this->link_text(), '' ),
		);

		$items = '';
		foreach ( $steps as $number => [ $done, $title, $text, $warning ] ) {
			$items .= sprintf(
				'<li class="arkid-catalogue-link__step arkid-catalogue-link__item%1$s"><span class="arkid-catalogue-link__step-mark" aria-hidden="true">%2$s</span><div class="arkid-catalogue-link__step-body"><p class="arkid-catalogue-link__item-title">%3$s <span class="arkid-catalogue-link__badge%4$s">%5$s</span></p><p class="arkid-catalogue-link__line">%6$s</p>%7$s</div></li>',
				$done ? ' is-done' : '',
				$done ? '✓' : esc_html( (string) ( $number + 1 ) ),
				esc_html( $title ),
				$done ? ' arkid-catalogue-link__badge--ok' : '',
				esc_html( $done ? __( 'Done', 'arkid-catalogue-link' ) : __( 'To do', 'arkid-catalogue-link' ) ),
				$text, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped where it is made.
				$warning // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped where it is made.
			);
		}

		return sprintf(
			'<div class="postbox arkid-catalogue-link__card arkid-catalogue-link__setup"><div class="postbox-header"><h2 class="hndle">%1$s</h2></div><div class="inside"><ol class="arkid-catalogue-link__steps">%2$s</ol></div></div>',
			esc_html__( 'Set up ARkid', 'arkid-catalogue-link' ),
			$items
		);
	}

	private function connect_text(): string {
		if ( $this->connected ) {
			return esc_html__( 'Your ARkid account is connected.', 'arkid-catalogue-link' );
		}

		$links = array();
		if ( current_user_can( 'manage_options' ) ) {
			$links[] = sprintf( '<a href="%s">%s</a>', esc_url( ApiStatus::connectors_url() ), esc_html__( 'Open Connectors', 'arkid-catalogue-link' ) );
		}
		$links[] = sprintf(
			'<a href="%1$s" target="_blank" rel="noopener">%2$s<span class="screen-reader-text"> %3$s</span></a>',
			esc_url( ApiStatus::KEY_URL ),
			esc_html__( 'Get your API key', 'arkid-catalogue-link' ),
			esc_html__( '(opens in a new tab)', 'arkid-catalogue-link' )
		);

		return esc_html__( 'Add your API key in Settings → Connectors.', 'arkid-catalogue-link' ) . ' ' . implode( ' | ', $links );
	}

	private function position_text(): string {
		$choices = IntegrationSettings::position_choices();
		$text    = Options::POSITION_NONE === $this->position
			? esc_html__( 'Viewers appear where you place the ARkid product viewer block or the [arkid_viewer] shortcode.', 'arkid-catalogue-link' )
			: esc_html(
				sprintf(
					/* translators: %s: where viewers appear, for example "Below product" */
					__( 'Viewers appear: %s.', 'arkid-catalogue-link' ),
					$choices[ $this->position ] ?? $this->position
				)
			);

		$links = array();
		if ( current_user_can( 'manage_woocommerce' ) ) {
			$links[] = sprintf(
				'<a href="%s">%s</a>',
				esc_url( ( $this->on_settings ? '' : ApiStatus::settings_url() ) . '#' . self::POSITION_FIELD ),
				esc_html__( 'Change where viewers appear', 'arkid-catalogue-link' )
			);
		}
		if ( self::has_site_editor() ) {
			$links[] = sprintf(
				'<a href="%s">%s</a>',
				esc_url( admin_url( 'site-editor.php' ) ),
				esc_html__( 'Add the ARkid block in the Site Editor', 'arkid-catalogue-link' )
			);
		}

		return array() === $links ? $text : $text . ' ' . implode( ' | ', $links );
	}

	/**
	 * Why no visitor sees a viewer while consent is asked for and cannot be given,
	 * and the two ways out, as a paragraph of its own under the second step.
	 */
	private function consent_text(): string {
		$text = esc_html__( 'No visitor sees a viewer yet: "Require visitor consent" is on, and the WP Consent API plugin that asks for it is not active. Install it with a consent banner that supports it, or turn the setting off if you ask for consent another way.', 'arkid-catalogue-link' );

		if ( current_user_can( 'manage_woocommerce' ) ) {
			$text .= sprintf(
				' <a href="%s">%s</a>',
				esc_url( ( $this->on_settings ? '' : ApiStatus::settings_url() ) . '#' . self::CONSENT_FIELD ),
				esc_html__( 'Open the consent setting', 'arkid-catalogue-link' )
			);
		}

		return '<p class="arkid-catalogue-link__line arkid-catalogue-link__consent-warning">' . $text . '</p>';
	}

	private function link_text(): string {
		// With nothing to link, the first thing to do is to make a viewer: here, for
		// whoever may, and else in ARkid.
		if ( 0 === $this->viewers && 0 === $this->live && Capabilities::can_write() ) {
			return esc_html__( 'Your ARkid account has no viewers yet. Add one, then link it to a product.', 'arkid-catalogue-link' ) . sprintf(
				' <a href="%1$s">%2$s</a>',
				esc_url( admin_url( 'admin.php?page=' . ViewersPage::MENU_SLUG ) ),
				esc_html__( 'Add a viewer', 'arkid-catalogue-link' )
			);
		}
		if ( 0 === $this->viewers && 0 === $this->live ) {
			return esc_html__( 'Your ARkid account has no viewers yet. Create one in ARkid, then link it to a product.', 'arkid-catalogue-link' ) . sprintf(
				' <a href="%1$s" target="_blank" rel="noopener">%2$s<span class="screen-reader-text"> %3$s</span></a>',
				esc_url( ApiStatus::CATALOGUE_URL ),
				esc_html__( 'Open ARkid', 'arkid-catalogue-link' ),
				esc_html__( '(opens in a new tab)', 'arkid-catalogue-link' )
			);
		}

		$text = esc_html(
			sprintf(
				/* translators: %s: how many products show a viewer */
				_n( '%s product shows a viewer.', '%s products show a viewer.', $this->live, 'arkid-catalogue-link' ),
				number_format_i18n( $this->live )
			)
		);

		$products_url = admin_url( 'edit.php?post_type=' . PostMeta::POST_TYPE );
		if ( null !== $this->matches && $this->matches > 0 ) {
			$count = number_format_i18n( $this->matches ) . ( $this->matches_truncated ? '+' : '' );
			$text .= ' ' . esc_html(
				sprintf(
					/* translators: %s: how many products may have a viewer, for example "12" or "2,000+" */
					__( '%s more may have a viewer in your account.', 'arkid-catalogue-link' ),
					$count
				)
			) . sprintf(
				' <a href="%1$s">%2$s</a>',
				esc_url( add_query_arg( ProductListViews::QUERY_VAR, ProductListViews::STATE_MATCH, $products_url ) ),
				esc_html__( 'Review the matches', 'arkid-catalogue-link' )
			);

			return $text;
		}

		return $text . sprintf( ' <a href="%1$s">%2$s</a>', esc_url( $products_url ), esc_html__( 'Open the products', 'arkid-catalogue-link' ) );
	}

	/**
	 * Whether the Site Editor is a place to put the viewer: a block theme, the
	 * block registered, and a person who may edit the theme.
	 */
	private static function has_site_editor(): bool {
		return function_exists( 'wp_is_block_theme' )
			&& wp_is_block_theme()
			&& current_user_can( 'edit_theme_options' )
			&& \WP_Block_Type_Registry::get_instance()->is_registered( EmbedBlock::NAME );
	}
}
