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
use Arkid\CatalogueLink\Frontend\Consent;
use Arkid\CatalogueLink\Links\ProductStates;

defined( 'ABSPATH' ) || exit;

class IntegrationSettings extends \WC_Integration {

	public const ID = 'arkid-catalogue-link';

	private ?ClientFactory $api = null;

	/**
	 * What ARkid said about the key during this request. Asked once: the status
	 * and the steps share the answer.
	 *
	 * @var array{kind: string, embeds: array<int, EmbedDto>|null, detail: string}|null
	 */
	private ?array $connection = null;

	/** What `connection()` says of a key that ARkid accepted; the other states are `ApiStatus`'s. */
	private const CONNECTED = 'connected';

	/** Fields that only show something and must never be saved as settings. */
	private const DISPLAY_FIELDS = array( 'arkid_status', 'arkid_steps', 'arkid_key' );

	/**
	 * WooCommerce constructs its integrations itself, so the key is not an
	 * argument it can pass; a test passes one.
	 */
	public function __construct( private readonly ApiKey $key = new ApiKey() ) {
		$this->id                 = self::ID;
		$this->method_title       = __( 'ARkid Catalogue Link', 'arkid-catalogue-link' );
		$this->method_description = __(
			'Connect this store to your ARkid catalogue. The 3D / AR viewer you pick on each product is rendered on the product display page.',
			'arkid-catalogue-link'
		);

		$this->init_form_fields();
		$this->init_settings();

		add_action(
			'woocommerce_update_options_integration_' . $this->id,
			function (): void {
				$this->process_admin_options();
				// The page that follows the save shows these fields, and what the
				// consent field says depends on what was just saved.
				$this->init_form_fields();
			}
		);
		// WooCommerce saves every field that is not a heading, which would leave an
		// empty value in the option for each of the three that only show something.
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
			'arkid_key'                => array(
				'title' => __( 'API key', 'arkid-catalogue-link' ),
				'type'  => 'arkid_key',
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
				'default'     => 'yes',
				'description' => $this->consent_description(),
			),
		);
	}

	/**
	 * What the consent box does, and, while it hides every viewer, that it does.
	 *
	 * The box is on until the merchant turns it off, and without the WP Consent
	 * API it shows no viewer to anyone: the one setting that can leave every
	 * product page without its viewer says so where it is changed.
	 */
	private function consent_description(): string {
		$text = esc_html__( 'On unless you turn it off. While consent is missing, the viewer area is left empty. Once it loads, the viewer reaches ARkid from the visitor\'s browser and reports to ARkid how it is used (see "External services" in the plugin\'s readme). Turn this off only if you ask for consent another way, or do not need to.', 'arkid-catalogue-link' );

		if ( ( new Consent( new Options() ) )->hides_every_viewer() ) {
			$text .= ' <strong>' . esc_html__( 'The WP Consent API plugin is not active, so no visitor sees a viewer. Install it with a consent banner that supports it, or turn this off.', 'arkid-catalogue-link' ) . '</strong>';
		}

		return $text;
	}

	/**
	 * Custom field type: where the API key is kept, and the way to change it.
	 *
	 * It never prints the key, or a part of it: the key is a credential, and what
	 * is on this page is in the page's HTML for anyone who may open it.
	 *
	 * @param string               $key
	 * @param array<string, mixed> $data
	 */
	public function generate_arkid_key_html( string $key, array $data ): string {
		$source = $this->key->source();
		$text   = match ( $source ) {
			ApiKey::SOURCE_CONSTANT  => __( 'The API key is set in wp-config.php (ARKID_API_KEY).', 'arkid-catalogue-link' ),
			ApiKey::SOURCE_CONNECTOR => __( 'The API key is set in Settings → Connectors.', 'arkid-catalogue-link' ),
			ApiKey::SOURCE_LEGACY    => __( 'The API key is still in the settings of an earlier version. Save it in Settings → Connectors to move it.', 'arkid-catalogue-link' ),
			default                  => __( 'No API key is set. Add it in Settings → Connectors.', 'arkid-catalogue-link' ),
		};

		$field_key = $this->get_field_key( $key );
		$title     = isset( $data['title'] ) && is_string( $data['title'] ) ? $data['title'] : '';
		$by_config = ApiKey::SOURCE_CONSTANT === $source;

		ob_start();
		?>
		<tr valign="top">
			<th scope="row" class="titledesc"><?php echo esc_html( $title ); ?></th>
			<td class="forminp">
				<p class="arkid-catalogue-link__key" id="<?php echo esc_attr( $field_key ); ?>" data-source="<?php echo esc_attr( $source ); ?>"><?php echo esc_html( $text ); ?></p>
				<?php if ( ! $by_config ) : ?>
					<p>
						<?php if ( current_user_can( 'manage_options' ) ) : ?>
							<a class="button" href="<?php echo esc_url( ApiStatus::connectors_url() ); ?>"><?php esc_html_e( 'Open Connectors', 'arkid-catalogue-link' ); ?></a>
						<?php else : ?>
							<span class="description"><?php esc_html_e( 'Only an administrator can open Connectors.', 'arkid-catalogue-link' ); ?></span>
						<?php endif; ?>
					</p>
					<p class="description"><?php esc_html_e( 'WordPress stores the key in your database as plain text, and shows it masked. To keep it out of the database, define ARKID_API_KEY in wp-config.php.', 'arkid-catalogue-link' ); ?></p>
				<?php endif; ?>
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
				__( 'Add your API key in Settings → Connectors to load your viewers.', 'arkid-catalogue-link' ),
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
			null === $state['embeds'] ? null : count( $state['embeds'] ),
			( new Consent( $options ) )->hides_every_viewer()
		);

		$title = isset( $data['title'] ) && is_string( $data['title'] ) ? $data['title'] : '';

		return '<tr valign="top"><th scope="row" class="titledesc">' . esc_html( $title ) . '</th><td class="forminp">' . $steps->render() . '</td></tr>';
	}

	/**
	 * What ARkid says about the key that counts, asked once per request.
	 *
	 * @return array{kind: string, embeds: array<int, EmbedDto>|null, detail: string} `kind` is `CONNECTED` or one of `ApiStatus`'s.
	 */
	private function connection(): array {
		return $this->connection ??= $this->ask();
	}

	/**
	 * Ask ARkid for the viewers of the key.
	 *
	 * @return array{kind: string, embeds: array<int, EmbedDto>|null, detail: string}
	 */
	private function ask(): array {
		$client = $this->api()->create();
		if ( null === $client ) {
			return array(
				'kind'   => ApiStatus::MISSING,
				'embeds' => null,
				'detail' => '',
			);
		}

		try {
			return array(
				'kind'   => self::CONNECTED,
				'embeds' => $client->list_embeds(),
				'detail' => '',
			);
		} catch ( \Throwable $e ) {
			// Whatever goes wrong while asking must not take the settings page down:
			// it is where the connection is fixed.
			return array(
				'kind'   => ApiStatus::kind_of( $e ),
				'embeds' => null,
				'detail' => $e instanceof ApiException ? $e->getMessage() : __( 'the answer could not be read', 'arkid-catalogue-link' ),
			);
		}
	}

	/**
	 * Lazily built, and swappable for tests.
	 */
	private function api(): ClientFactory {
		return $this->api ??= new ClientFactory( $this->key );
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
