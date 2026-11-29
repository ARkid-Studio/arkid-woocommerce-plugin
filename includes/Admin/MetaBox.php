<?php
/**
 * Product edit page meta box: Select2 embed picker + per-product position.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Admin;

use Arkid\CatalogueLink\Api\ClientFactory;
use Arkid\CatalogueLink\Api\EmbedDto;
use Arkid\CatalogueLink\Frontend\IframeFactory;
use Arkid\CatalogueLink\Links\EmbedLookup;
use Arkid\CatalogueLink\Links\LinkService;
use Arkid\CatalogueLink\Links\LinkState;
use Arkid\CatalogueLink\Links\Lookup;
use Arkid\CatalogueLink\Links\ProductScan;
use Arkid\CatalogueLink\PostMeta;
use Arkid\CatalogueLink\Settings\Options;
use Arkid\CatalogueLink\Support\Capabilities;

defined( 'ABSPATH' ) || exit;

class MetaBox {

	private const NONCE_ACTION = 'arkid_catalogue_link_metabox';
	private const NONCE_NAME   = 'arkid_catalogue_link_metabox_nonce';

	private readonly EmbedLookup $lookup;

	private readonly IframeFactory $iframes;

	private readonly LinkService $links;

	public function __construct(
		private readonly Options $options,
		ClientFactory $api
	) {
		$this->lookup  = new EmbedLookup( $api );
		$this->iframes = new IframeFactory( $options );
		$this->links   = new LinkService( $api );
	}

	public function register(): void {
		add_action( 'add_meta_boxes_product', array( $this, 'add_meta_box' ) );
		add_action( 'save_post_product', array( $this, 'save' ), 10, 2 );
	}

	public function add_meta_box(): void {
		add_meta_box(
			'arkid-catalogue-link-metabox',
			__( 'ARkid Catalogue Link', 'arkid-catalogue-link' ),
			array( $this, 'render' ),
			'product',
			'side',
			'default'
		);
	}

	public function render( \WP_Post $post ): void {
		$current_id       = PostMeta::embed_id( $post->ID );
		$current_position = PostMeta::position( $post->ID );
		$current_image    = PostMeta::embed_image( $post->ID );

		// One live question per render. The answer decides both the label and
		// which notice, if any, is shown.
		$lookup        = '' === $current_id ? null : $this->lookup->find( $current_id );
		$state         = $this->state( $post->ID, $lookup );
		$current_label = null !== $lookup && null !== $lookup->embed ? $lookup->embed->picker_label() : '';

		// Fall back to the raw id when ARkid could not say, so the merchant can
		// still see which viewer is attached.
		if ( '' !== $current_id && '' === $current_label ) {
			$current_label = $current_id;
		}

		$position_options = $this->position_choices();
		$embed            = null !== $lookup ? $lookup->embed : null;
		$preview          = $this->preview_attributes( $post->ID, $embed );
		$look             = null === $embed ? '' : LookButton::attributes( $embed->embed_id, trim( $embed->brand_name . ' ' . $embed->product_name ) );
		$problem          = $this->key_problem( $lookup );

		if ( ! Capabilities::can_write( $post->ID ) ) {
			$this->render_read_only( $post, $state, $current_label, $preview, $embed, $problem );
			return;
		}

		wp_nonce_field( self::NONCE_ACTION, self::NONCE_NAME );
		?>
		<div class="arkid-catalogue-link__metabox">
			<?php $this->render_key_problem( $problem ); ?>
			<?php $this->render_link_notice( $state, null !== $lookup && $lookup->is_unavailable() && '' === $problem ); ?>
			<?php // Filled and shown by the script once the account's brands are known; a filter of one brand would filter nothing. ?>
			<p class="arkid-catalogue-link__brand-filter" hidden>
				<label for="arkid_catalogue_link_brand">
					<strong><?php esc_html_e( 'Brand', 'arkid-catalogue-link' ); ?></strong>
				</label>
				<select id="arkid_catalogue_link_brand" class="arkid-catalogue-link__brand-select" style="width:100%;">
					<option value=""><?php esc_html_e( 'All brands', 'arkid-catalogue-link' ); ?></option>
				</select>
			</p>
			<p>
				<label for="arkid_catalogue_link_embed_id">
					<strong><?php esc_html_e( 'Viewer', 'arkid-catalogue-link' ); ?></strong>
				</label>
				<select
					id="arkid_catalogue_link_embed_id"
					name="arkid_catalogue_link_embed_id"
					class="arkid-catalogue-link__embed-picker"
					data-placeholder="<?php esc_attr_e( 'Search viewers…', 'arkid-catalogue-link' ); ?>"
					data-rest-url="<?php echo esc_attr( rest_url( 'arkid-catalogue-link/v1/embeds' ) ); ?>"
					data-rest-nonce="<?php echo esc_attr( wp_create_nonce( 'wp_rest' ) ); ?>"
					data-saved-id="<?php echo esc_attr( $current_id ); ?>"
					<?php // The product the picker suggests viewers for; a draft that has no title yet has nothing to match. ?>
					<?php echo 'auto-draft' === $post->post_status ? '' : 'data-product-id="' . esc_attr( (string) $post->ID ) . '"'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The id is an integer, escaped as an attribute value. ?>
					style="width:100%;"
				>
					<option value=""><?php esc_html_e( '— No viewer —', 'arkid-catalogue-link' ); ?></option>
					<?php if ( '' !== $current_id ) : ?>
						<option value="<?php echo esc_attr( $current_id ); ?>" selected>
							<?php echo esc_html( $current_label ); ?>
						</option>
					<?php endif; ?>
				</select>
				<button
					type="button"
					class="button-link arkid-catalogue-link__preview"
					aria-haspopup="dialog"
					<?php echo '' !== $preview ? $preview : 'hidden'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped attribute by attribute in preview_attributes(). ?>
				>
					<?php esc_html_e( 'Preview', 'arkid-catalogue-link' ); ?>
				</button>
				<button
					type="button"
					class="button-link arkid-catalogue-link__edit-look"
					aria-haspopup="dialog"
					<?php echo '' !== $look ? $look : 'hidden'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped attribute by attribute in LookButton::attributes(). ?>
				>
					<?php echo esc_html( LookButton::label() ); ?>
				</button>
				<button
					type="button"
					class="button-link arkid-catalogue-link__remove-viewer"
					data-target="arkid_catalogue_link_embed_id"
					<?php echo '' !== $current_id ? '' : 'hidden'; ?>
				>
					<?php esc_html_e( 'Remove viewer', 'arkid-catalogue-link' ); ?>
				</button>
			</p>

			<?php // A new product is not saved yet: nothing to remember a viewer for, and "Auto Draft" is not its name. ?>
			<?php $is_draft = 'auto-draft' === $post->post_status; ?>
			<?php if ( '' === $problem && '' !== $this->options->api_key() ) : ?>
				<p class="arkid-catalogue-link__create-row description">
					<?php esc_html_e( 'Not in the list?', 'arkid-catalogue-link' ); ?>
					<?php echo CreateButton::button( __( 'Create new viewer', 'arkid-catalogue-link' ), CreateButton::MODE_METABOX, 'button-link', $is_draft ? 0 : $post->ID, $is_draft ? '' : ProductScan::title( $post->post_title ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped attribute by attribute in CreateButton. ?>
				</p>
			<?php endif; ?>

			<p class="arkid-catalogue-link__embed-preview" <?php echo '' !== $current_image ? '' : 'hidden'; ?>>
				<img
					src="<?php echo esc_url( $current_image ); ?>"
					alt=""
					style="max-width:200px;max-height:200px;width:auto;height:auto;border:1px solid #ddd;"
				/>
			</p>

			<?php $dots = null !== $embed ? ColorDots::render( $embed, true ) : ''; ?>
			<p class="arkid-catalogue-link__embed-colors" <?php echo '' !== $dots ? '' : 'hidden'; ?>>
				<?php echo $dots; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in ColorDots. ?>
			</p>
			<?php // Printed always, shown by the script when the dots are buttons: it also does when another viewer is picked. ?>
			<p class="description arkid-catalogue-link__embed-colors-hint" <?php echo '' !== $dots && str_contains( $dots, 'data-interactive' ) ? '' : 'hidden'; ?>>
				<?php esc_html_e( 'Clicking a colour shows or hides it in ARkid at once, for every product that shows this viewer.', 'arkid-catalogue-link' ); ?>
			</p>

			<p>
				<label for="arkid_catalogue_link_position">
					<strong><?php esc_html_e( 'Position override', 'arkid-catalogue-link' ); ?></strong>
				</label>
				<select id="arkid_catalogue_link_position" name="arkid_catalogue_link_position" style="width:100%;">
					<?php foreach ( $position_options as $value => $label ) : ?>
						<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $current_position, $value ); ?>>
							<?php echo esc_html( $label ); ?>
						</option>
					<?php endforeach; ?>
				</select>
			</p>
			<p class="description">
				<?php
				printf(
					/* translators: %s: site default position label */
					esc_html__( 'Site default: %s', 'arkid-catalogue-link' ),
					esc_html( $this->position_label( $this->options->default_position() ) )
				);
				?>
			</p>
		</div>
		<?php
	}

	/**
	 * The box for someone who may edit the product but not change its viewer (see
	 * `Support\Capabilities`): what is linked, and nothing to change it with. No
	 * nonce field is printed, and `save()` leaves the link alone.
	 */
	private function render_read_only( \WP_Post $post, LinkState $state, string $label, string $preview, ?EmbedDto $embed, string $problem ): void {
		$position = PostMeta::position( $post->ID );
		$dots     = null !== $embed ? ColorDots::render( $embed ) : '';
		?>
		<div class="arkid-catalogue-link__metabox arkid-catalogue-link__metabox--read-only">
			<?php $this->render_key_problem( $problem ); ?>
			<?php $this->render_link_notice( $state, false ); ?>
			<p>
				<strong><?php esc_html_e( 'Viewer', 'arkid-catalogue-link' ); ?></strong><br />
				<?php echo '' === $label ? esc_html__( '— No viewer —', 'arkid-catalogue-link' ) : esc_html( $label ); ?>
				<?php if ( '' !== $preview ) : ?>
					<button type="button" class="button-link arkid-catalogue-link__preview" aria-haspopup="dialog" <?php echo $preview; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped attribute by attribute in preview_attributes(). ?>>
						<?php esc_html_e( 'Preview', 'arkid-catalogue-link' ); ?>
					</button>
				<?php endif; ?>
			</p>
			<?php if ( '' !== $dots ) : ?>
				<p class="arkid-catalogue-link__embed-colors"><?php echo $dots; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in ColorDots. ?></p>
			<?php endif; ?>
			<p>
				<strong><?php esc_html_e( 'Position override', 'arkid-catalogue-link' ); ?></strong><br />
				<?php echo esc_html( $this->position_label( $position ) ); ?>
			</p>
			<p class="description"><?php esc_html_e( 'You can see this viewer, but you do not have permission to change it.', 'arkid-catalogue-link' ); ?></p>
		</div>
		<?php
	}

	/**
	 * The data attributes of the Preview button for the product's viewer, or ''
	 * when there is nothing to preview.
	 *
	 * The live answer is used when there is one; otherwise the address stored
	 * with the product, which is what the storefront shows. Either way the
	 * address goes through the same host check as the storefront's.
	 */
	private function preview_attributes( int $post_id, ?EmbedDto $embed ): string {
		return PreviewButton::attributes(
			$this->iframes,
			null !== $embed ? $embed->embed_url : PostMeta::embed_url( $post_id ),
			null !== $embed ? trim( $embed->brand_name . ' ' . $embed->product_name ) : wp_strip_all_tags( get_the_title( $post_id ) ),
			null !== $embed ? $embed->edit_url : '',
			null !== $embed ? $embed->analytics_url : ''
		);
	}

	/**
	 * The state of the link as the editor should see it.
	 *
	 * What ARkid says now beats what was stored: a viewer it has is not missing,
	 * whatever an earlier refresh left behind, and one it answers 404 for is
	 * missing even before the refresh has noticed. When ARkid could not say, the
	 * stored state stands.
	 */
	private function state( int $post_id, ?Lookup $lookup ): LinkState {
		if ( null === $lookup || $lookup->is_unavailable() ) {
			return LinkState::of_product( $post_id );
		}
		if ( $lookup->is_not_found() ) {
			return LinkState::Missing;
		}

		return LinkState::classify( PostMeta::embed_id( $post_id ), PostMeta::embed_url( $post_id ), '' );
	}

	/**
	 * What is wrong with the API key, as `ApiStatus` names it, or '' when nothing
	 * is known to be: only a question that was asked can find out, so a product
	 * with no viewer says nothing.
	 */
	private function key_problem( ?Lookup $lookup ): string {
		if ( null === $lookup || ! $lookup->is_unavailable() ) {
			return '';
		}
		if ( '' === $this->options->api_key() ) {
			return ApiStatus::MISSING;
		}

		return $lookup->key_rejected ? ApiStatus::REJECTED : '';
	}

	private function render_key_problem( string $problem ): void {
		if ( '' !== $problem ) {
			ApiStatus::print( $problem, '', ApiStatus::COMPACT );
		}
	}

	/**
	 * Say what is wrong with the link, if anything. Each message names its own
	 * problem; none of them relies on colour alone.
	 *
	 * @param bool $unverified Whether ARkid could not be asked just now.
	 */
	private function render_link_notice( LinkState $state, bool $unverified ): void {
		if ( LinkState::Missing === $state ) {
			$class   = 'notice-error';
			$message = __( 'This viewer no longer exists in your ARkid account. Pick another viewer or remove it.', 'arkid-catalogue-link' );
		} elseif ( LinkState::NotSynced === $state ) {
			$class   = 'notice-warning';
			$message = __( 'This viewer has not been synced from ARkid yet, so it is not shown on the product page. It will appear once the connection succeeds.', 'arkid-catalogue-link' );
		} elseif ( LinkState::Linked === $state && $unverified ) {
			$class   = 'notice-warning';
			$message = __( 'ARkid could not be reached, so this viewer could not be checked just now. The product page keeps showing the last synced viewer.', 'arkid-catalogue-link' );
		} else {
			return;
		}
		?>
		<p class="notice <?php echo esc_attr( $class ); ?> notice-alt arkid-catalogue-link__link-notice" data-state="<?php echo esc_attr( $state->value ); ?>" style="padding:6px 10px;">
			<?php echo esc_html( $message ); ?>
		</p>
		<?php
	}

	/**
	 * @return array<string, string>
	 */
	private function position_choices(): array {
		return array(
			''                              => __( 'Use site default', 'arkid-catalogue-link' ),
			Options::POSITION_FIRST_IMAGE   => __( 'First image (gallery)', 'arkid-catalogue-link' ),
			Options::POSITION_LAST_IMAGE    => __( 'Last image (gallery, modal)', 'arkid-catalogue-link' ),
			Options::POSITION_ABOVE_PRODUCT => __( 'Above product', 'arkid-catalogue-link' ),
			Options::POSITION_BELOW_PRODUCT => __( 'Below product', 'arkid-catalogue-link' ),
			Options::POSITION_BUTTON_ONLY   => __( 'Button only', 'arkid-catalogue-link' ),
			Options::POSITION_NONE          => __( 'None (use the block or shortcode)', 'arkid-catalogue-link' ),
		);
	}

	private function position_label( string $position ): string {
		return $this->position_choices()[ $position ] ?? $position;
	}

	public function save( int $post_id, \WP_Post $post ): void {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( 'product' !== $post->post_type ) {
			return;
		}
		// Whoever may edit the product but not write the link leaves it as it is:
		// the meta box showed them the viewer and no way to change it.
		if ( ! Capabilities::can_write( $post_id ) ) {
			return;
		}

		$nonce = isset( $_POST[ self::NONCE_NAME ] ) && is_string( $_POST[ self::NONCE_NAME ] )
			? sanitize_text_field( wp_unslash( $_POST[ self::NONCE_NAME ] ) )
			: '';
		if ( '' === $nonce || false === wp_verify_nonce( $nonce, self::NONCE_ACTION ) ) {
			return;
		}

		$embed_id = isset( $_POST['arkid_catalogue_link_embed_id'] ) && is_string( $_POST['arkid_catalogue_link_embed_id'] )
			? PostMeta::sanitize_embed_id(
				sanitize_text_field( wp_unslash( $_POST['arkid_catalogue_link_embed_id'] ) )
			)
			: '';
		$position = isset( $_POST['arkid_catalogue_link_position'] ) && is_string( $_POST['arkid_catalogue_link_position'] )
			? PostMeta::sanitize_position(
				sanitize_text_field( wp_unslash( $_POST['arkid_catalogue_link_position'] ) )
			)
			: '';

		if ( '' === $embed_id ) {
			// Unlink, but keep whatever the position select says. The override is
			// the merchant's own choice and should survive a re-link.
			$this->links->unlink( $post_id, $position );
			return;
		}

		$this->links->link( $post_id, $embed_id, $position );
	}
}
