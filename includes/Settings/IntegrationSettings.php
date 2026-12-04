<?php
/**
 * WooCommerce Integration page: WC -> Settings -> Integration -> ARkid Catalogue Link.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Settings;

use Arkid\CatalogueLink\Admin\ApiStatus;
use Arkid\CatalogueLink\Admin\SetupSteps;
use Arkid\CatalogueLink\Api\ApiException;
use Arkid\CatalogueLink\Api\ClientFactory;
use Arkid\CatalogueLink\Api\EmbedDto;
use Arkid\CatalogueLink\Cron\RefreshEmbeds;
use Arkid\CatalogueLink\Links\ProductStates;

defined( 'ABSPATH' ) || exit;

class IntegrationSettings extends \WC_Integration {

	public const ID = 'arkid-catalogue-link';

	/**
	 * The API key as it was when WooCommerce constructed this integration —
	 * i.e. before any save hook has run. Captured here rather than in the save
	 * hook because `process_admin_options()` (priority 10) overwrites
	 * `$this->settings` from $_POST before our priority-20 callback can read
	 * it, which made every comparison see new === new and never fire.
	 *
	 * @var string
	 */
	private string $key_on_load = '';

	private ?ClientFactory $api = null;

	/**
	 * What ARkid said about the saved key during this request, and for which key.
	 * Asked once: the answer to the probe of a key that was just saved is the one
	 * the page shows after it.
	 *
	 * @var array{kind: string, key: string, embeds: array<int, EmbedDto>|null, detail: string}|null
	 */
	private ?array $connection = null;

	/** What `connection()` says of a key that ARkid accepted; the other states are `ApiStatus`'s. */
	private const CONNECTED = 'connected';

	/** Fields that only show something and must never be saved as settings. */
	private const DISPLAY_FIELDS = array( 'arkid_status', 'arkid_steps' );

	public function __construct() {
		$this->id                 = self::ID;
		$this->method_title       = __( 'ARkid Catalogue Link', 'arkid-catalogue-link' );
		$this->method_description = __(
			'Connect this store to your ARkid catalogue. The 3D / AR viewer you pick on each product is rendered on the product display page.',
			'arkid-catalogue-link'
		);

		$this->init_form_fields();
		$this->init_settings();
		$this->key_on_load = trim( $this->get_option( 'api_key', '' ) );

		add_action(
			'woocommerce_update_options_integration_' . $this->id,
			function (): void {
				$this->process_admin_options();
			}
		);
		add_action(
			'woocommerce_update_options_integration_' . $this->id,
			array( $this, 'on_settings_saved' ),
			20
		);
		// WooCommerce saves every field that is not a heading, which would leave an
		// empty value in the option for each of the two that only show something.
		add_filter(
			'woocommerce_settings_api_sanitized_fields_' . $this->id,
			array( $this, 'without_display_fields' )
		);
	}

	/**
	 * @param mixed $settings What is about to be saved.
	 *
	 * @return mixed
	 */
	public function without_display_fields( $settings ) {
		return is_array( $settings ) ? array_diff_key( $settings, array_flip( self::DISPLAY_FIELDS ) ) : $settings;
	}

	/**
	 * Where a viewer can appear, by the value that is saved.
	 *
	 * @return array<string, string>
	 */
	public static function position_choices(): array {
		return array(
			Options::POSITION_FIRST_IMAGE   => __( 'First image (image gallery)', 'arkid-catalogue-link' ),
			Options::POSITION_LAST_IMAGE    => __( 'Last image (image gallery, opens in modal)', 'arkid-catalogue-link' ),
			Options::POSITION_ABOVE_PRODUCT => __( 'Above product', 'arkid-catalogue-link' ),
			Options::POSITION_BELOW_PRODUCT => __( 'Below product', 'arkid-catalogue-link' ),
			Options::POSITION_BUTTON_ONLY   => __( 'Button only (View in 3D)', 'arkid-catalogue-link' ),
			Options::POSITION_NONE          => __( 'None (use the block or shortcode)', 'arkid-catalogue-link' ),
		);
	}

	/**
	 * How the standalone button looks, by the value that is saved.
	 *
	 * @return array<string, string>
	 */
	public static function button_style_choices(): array {
		return array(
			Options::BUTTON_STYLE_OUTLINE => __( 'Outline', 'arkid-catalogue-link' ),
			Options::BUTTON_STYLE_THEME   => __( 'Theme button', 'arkid-catalogue-link' ),
		);
	}

	public function init_form_fields(): void {
		$position_choices = self::position_choices();

		$this->form_fields = array(
			'arkid_status'             => array(
				'title' => __( 'Connection', 'arkid-catalogue-link' ),
				'type'  => 'arkid_status',
			),
			'arkid_steps'              => array(
				'title' => __( 'Setup', 'arkid-catalogue-link' ),
				'type'  => 'arkid_steps',
			),
			'api_key'                  => array(
				'title'       => __( 'API key', 'arkid-catalogue-link' ),
				'type'        => 'password_with_reveal',
				'description' => __( 'API key from your ARkid catalogue account. Used as the HTTP Basic auth password (the username is always <code>woocommerce</code>).', 'arkid-catalogue-link' ),
				'desc_tip'    => false,
				'default'     => '',
			),
			'default_position'         => array(
				'title'       => __( 'Default viewer position', 'arkid-catalogue-link' ),
				'type'        => 'select',
				'options'     => $position_choices,
				'default'     => Options::DEFAULT_POSITION,
				'description' => __( 'Where the viewer is rendered on the product display page when no per-product override is set. "None" shows nothing by itself: place the ARkid product viewer block, or the [arkid_viewer] shortcode, where you want it. If the block or the shortcode shows a product\'s viewer, no position is used for that product, not even one in a different place.', 'arkid-catalogue-link' ),
				'desc_tip'    => false,
			),
			'button_text'              => array(
				'title'       => __( 'Button text', 'arkid-catalogue-link' ),
				'type'        => 'text',
				'default'     => '',
				'placeholder' => Options::default_button_text(),
				'description' => __( 'Label of the standalone button: the "Button only" trigger, and the button of the ARkid product viewer block and shortcode. Leave empty to use the localized default for each visitor.', 'arkid-catalogue-link' ),
				'desc_tip'    => true,
			),
			'button_style'             => array(
				'title'       => __( 'Button style', 'arkid-catalogue-link' ),
				'type'        => 'select',
				'options'     => self::button_style_choices(),
				'default'     => Options::DEFAULT_BUTTON_STYLE,
				'description' => __( 'How the "Button only" trigger, and the button of the ARkid product viewer block and shortcode, look. "Outline" is the plugin\'s own thin outline. "Theme button" uses your theme\'s button style, like the Add to cart button. The block can also be given its own colours, border, spacing and text size in the editor.', 'arkid-catalogue-link' ),
				'desc_tip'    => false,
			),
			'fill_embedder_url'        => array(
				'title'       => __( 'Product page address', 'arkid-catalogue-link' ),
				'type'        => 'checkbox',
				'label'       => __( 'Tell ARkid which product page shows a viewer.', 'arkid-catalogue-link' ),
				'default'     => 'no',
				'description' => __( 'When on, the address of a product page is sent to ARkid, once, for a viewer that has no page address yet. ARkid keeps the first address it gets and uses it, for example, to open that page from the viewer\'s QR code. This is the only thing that sends the address of your site to ARkid. Nothing is sent from a site that is not set up as a production site (see WP_ENVIRONMENT_TYPE), nothing for an address on localhost or with a port, and nothing for a product that is not published or has a password.', 'arkid-catalogue-link' ),
			),
			'require_consent'          => array(
				'title'       => __( 'Require visitor consent', 'arkid-catalogue-link' ),
				'type'        => 'checkbox',
				'label'       => __( 'Only load the viewer when the visitor has granted marketing consent (requires the WP Consent API plugin).', 'arkid-catalogue-link' ),
				'default'     => 'no',
				'description' => __( 'When enabled and consent is missing, the viewer area is left empty.', 'arkid-catalogue-link' ),
			),
		);
	}

	/**
	 * Custom field type: password input + Reveal toggle.
	 *
	 * @param string                                $key
	 * @param array<string, mixed>                  $data
	 */
	public function generate_password_with_reveal_html( string $key, array $data ): string {
		$field_key = $this->get_field_key( $key );
		$defaults  = array(
			'title'             => '',
			'description'       => '',
			'css'               => '',
			'placeholder'       => '',
			'class'             => '',
			'desc_tip'          => false,
			'custom_attributes' => array(),
		);
		$data      = wp_parse_args( $data, $defaults );
		$value     = $this->get_option( $key );

		ob_start();
		?>
		<tr valign="top">
			<th scope="row" class="titledesc">
				<label for="<?php echo esc_attr( $field_key ); ?>"><?php echo esc_html( (string) $data['title'] ); ?> <?php echo wp_kses_post( $this->get_tooltip_html( $data ) ); ?></label>
			</th>
			<td class="forminp">
				<fieldset>
					<legend class="screen-reader-text"><span><?php echo esc_html( (string) $data['title'] ); ?></span></legend>
					<input
						class="input-text regular-input <?php echo esc_attr( (string) $data['class'] ); ?>"
						type="password"
						name="<?php echo esc_attr( $field_key ); ?>"
						id="<?php echo esc_attr( $field_key ); ?>"
						style="<?php echo esc_attr( (string) $data['css'] ); ?>"
						value="<?php echo esc_attr( $value ); ?>"
						placeholder="<?php echo esc_attr( (string) $data['placeholder'] ); ?>"
						autocomplete="off"
						<?php echo $this->get_custom_attribute_html( $data ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					/>
					<button type="button" class="button arkid-catalogue-link__reveal" data-target="<?php echo esc_attr( $field_key ); ?>" aria-pressed="false">
						<?php esc_html_e( 'Reveal', 'arkid-catalogue-link' ); ?>
					</button>
					<?php echo wp_kses_post( $this->get_description_html( $data ) ); ?>
				</fieldset>
			</td>
		</tr>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Custom field type: the state of the connection, in a row of its own.
	 *
	 * It asks ARkid for the viewers of the saved key, once per request and only
	 * when there is a key; the admin may wait for the answer (at most the
	 * request's timeout), and nothing is kept for the next request.
	 *
	 * @param string               $key
	 * @param array<string, mixed> $data
	 */
	public function generate_arkid_status_html( string $key, array $data ): string {
		$state   = $this->connection();
		$viewers = count( $state['embeds'] ?? array() );

		[ $class, $badge, $text ] = match ( $state['kind'] ) {
			self::CONNECTED        => array(
				'ok',
				__( 'Connected', 'arkid-catalogue-link' ),
				sprintf(
					/* translators: %s: how many viewers the ARkid account has */
					_n( '%s viewer in your ARkid account.', '%s viewers in your ARkid account.', $viewers, 'arkid-catalogue-link' ),
					number_format_i18n( $viewers )
				),
			),
			ApiStatus::REJECTED    => array(
				'error',
				__( 'API key rejected', 'arkid-catalogue-link' ),
				__( 'ARkid did not accept this key. Check that you copied all of it.', 'arkid-catalogue-link' ),
			),
			ApiStatus::UNREACHABLE => array(
				'warning',
				__( 'Not reachable', 'arkid-catalogue-link' ),
				sprintf(
					/* translators: %s: error message */
					__( 'Could not reach the ARkid API: %s', 'arkid-catalogue-link' ),
					$state['detail']
				),
			),
			default                => array(
				'warning',
				__( 'Not connected', 'arkid-catalogue-link' ),
				__( 'Enter your API key below and save to load your viewers.', 'arkid-catalogue-link' ),
			),
		};

		$field_key = $this->get_field_key( $key );
		$title     = isset( $data['title'] ) && is_string( $data['title'] ) ? $data['title'] : '';

		ob_start();
		?>
		<tr valign="top">
			<th scope="row" class="titledesc"><?php echo esc_html( $title ); ?></th>
			<td class="forminp">
				<div class="arkid-catalogue-link__connection" id="<?php echo esc_attr( $field_key ); ?>" data-status="<?php echo esc_attr( $state['kind'] ); ?>">
					<span class="arkid-catalogue-link__badge arkid-catalogue-link__badge--<?php echo esc_attr( $class ); ?>"><?php echo esc_html( $badge ); ?></span>
					<?php echo esc_html( $text ); ?>
				</div>
				<p class="description">
					<a href="<?php echo esc_url( ApiStatus::KEY_URL ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Get your API key', 'arkid-catalogue-link' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'arkid-catalogue-link' ); ?></span></a>
					|
					<a href="mailto:<?php echo esc_attr( ApiStatus::SUPPORT_EMAIL ); ?>"><?php echo esc_html( ApiStatus::SUPPORT_EMAIL ); ?></a>
				</p>
			</td>
		</tr>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Custom field type: the checklist of the three steps.
	 *
	 * @param string               $key
	 * @param array<string, mixed> $data
	 */
	public function generate_arkid_steps_html( string $key, array $data ): string {
		$state   = $this->connection();
		$options = new Options();
		$steps   = new SetupSteps(
			self::CONNECTED === $state['kind'],
			$options->default_position(),
			$options->has_position(),
			( new ProductStates() )->live_count( null === $state['embeds'] ? null : array_map( static fn( EmbedDto $embed ): string => $embed->embed_id, $state['embeds'] ) ),
			null,
			false,
			true,
			null === $state['embeds'] ? null : count( $state['embeds'] )
		);

		$title = isset( $data['title'] ) && is_string( $data['title'] ) ? $data['title'] : '';

		return '<tr valign="top"><th scope="row" class="titledesc">' . esc_html( $title ) . '</th><td class="forminp">' . $steps->render() . '</td></tr>';
	}

	/**
	 * What ARkid says about the saved key, asked once per request.
	 *
	 * @return array{kind: string, key: string, embeds: array<int, EmbedDto>|null, detail: string} `kind` is `CONNECTED` or one of `ApiStatus`'s.
	 */
	private function connection(): array {
		$key = trim( $this->get_option( 'api_key', '' ) );
		if ( null === $this->connection || $key !== $this->connection['key'] ) {
			$this->connection = $this->ask( $key );
		}

		return $this->connection;
	}

	/**
	 * Ask ARkid for the viewers of a key.
	 *
	 * @return array{kind: string, key: string, embeds: array<int, EmbedDto>|null, detail: string}
	 */
	private function ask( string $key ): array {
		if ( '' === $key ) {
			return array(
				'kind'   => ApiStatus::MISSING,
				'key'    => $key,
				'embeds' => null,
				'detail' => '',
			);
		}

		try {
			return array(
				'kind'   => self::CONNECTED,
				'key'    => $key,
				'embeds' => $this->api()->create_for_key( $key )->list_embeds(),
				'detail' => '',
			);
		} catch ( \Throwable $e ) {
			// Whatever goes wrong while asking must not take the settings page down:
			// it is where the key is fixed.
			return array(
				'kind'   => ApiStatus::kind_of( $e ),
				'key'    => $key,
				'embeds' => null,
				'detail' => $e instanceof ApiException ? $e->getMessage() : __( 'the answer could not be read', 'arkid-catalogue-link' ),
			);
		}
	}

	public function validate_password_with_reveal_field( string $key, ?string $value ): string {
		return null === $value ? '' : trim( wp_unslash( $value ) );
	}

	/**
	 * Hook: after settings save. Asks ARkid about the key only when it actually
	 * changed, and re-syncs every product snapshot because the new key may belong
	 * to a different ARkid account. The answer is kept for the status the page
	 * shows next, so that ARkid is asked once.
	 */
	public function on_settings_saved(): void {
		$this->init_settings();
		$new_key = trim( $this->get_option( 'api_key', '' ) );

		$changed           = ( $new_key !== $this->key_on_load );
		$this->key_on_load = $new_key;

		if ( ! $changed ) {
			return;
		}

		if ( '' === $new_key ) {
			// The key is gone and nothing says so: the product pages look the same.
			\WC_Admin_Settings::add_message(
				__( 'ARkid Catalogue Link: the API key was removed. Your viewers cannot be loaded from ARkid until you enter a key. Product pages keep showing the viewers that were synced before.', 'arkid-catalogue-link' )
			);
			return;
		}

		// A new key can point at a different ARkid account, which makes every
		// stored per-product snapshot suspect. Re-replicate them all.
		RefreshEmbeds::schedule_full_resync();

		$this->connection = $this->ask( $new_key );
		if ( self::CONNECTED === $this->connection['kind'] ) {
			\WC_Admin_Settings::add_message(
				__( 'ARkid Catalogue Link: connected successfully.', 'arkid-catalogue-link' )
			);
		} elseif ( ApiStatus::REJECTED === $this->connection['kind'] ) {
			\WC_Admin_Settings::add_error(
				__( 'ARkid Catalogue Link: the API key was rejected. Double-check the key.', 'arkid-catalogue-link' )
			);
		} else {
			// Plain text: WooCommerce escapes what it prints of an error.
			\WC_Admin_Settings::add_error(
				sprintf(
					/* translators: %s: error message */
					__( 'ARkid Catalogue Link: could not reach the API (%s). The key was saved anyway.', 'arkid-catalogue-link' ),
					$this->connection['detail']
				)
			);
		}
	}

	/**
	 * WooCommerce constructs integrations itself, so this can't be a constructor
	 * argument. Lazily built, and swappable for tests.
	 */
	private function api(): ClientFactory {
		return $this->api ??= new ClientFactory( new Options() );
	}

	public function set_client_factory( ClientFactory $factory ): void {
		$this->api = $factory;
	}

	/**
	 * Register this integration with WooCommerce.
	 *
	 * @param array<int, class-string> $integrations
	 *
	 * @return array<int, class-string>
	 */
	public static function register( array $integrations ): array {
		$integrations[] = self::class;
		return $integrations;
	}
}
