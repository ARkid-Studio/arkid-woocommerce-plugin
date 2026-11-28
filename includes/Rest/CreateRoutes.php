<?php
/**
 * REST routes that create a viewer from a product of ARkid's catalogue.
 *
 * The browser never talks to ARkid. These routes keep the API key on the server,
 * check the request again whatever the form let through, and answer in words a
 * person can read:
 *
 * - `GET catalogue` lists the catalogue's products, light (name, brand, type,
 *   picture), with the ones whose names match a shop product first, so that the
 *   dialog can offer the right one. `GET catalogue/{id}` reads one whole, with
 *   its colours and the look a new viewer of it starts with.
 * - `POST embeds` creates the viewer. It is named `CREATED_NAME`, which is what
 *   ARkid shows as the viewer's note, and ARkid marks it as made by this plugin
 *   by itself, from the `source` of every request. It does not link the viewer
 *   to a product: the dialog does that with the link route, as a second request,
 *   so that a link that fails leaves a viewer that is known and can be linked
 *   again instead of one that is created twice.
 *
 * A new viewer can count against the plan of the ARkid account, so who may
 * create one is who may write at all (`Support\Capabilities::write()`), and what
 * ARkid says about a plan or a permission is shown as the plain text it is.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Rest;

use Arkid\CatalogueLink\Api\ApiException;
use Arkid\CatalogueLink\Api\AuthException;
use Arkid\CatalogueLink\Api\CatalogProductDto;
use Arkid\CatalogueLink\Api\ClientFactory;
use Arkid\CatalogueLink\Api\EmbedInput;
use Arkid\CatalogueLink\Api\EmbedSource;
use Arkid\CatalogueLink\Api\NotFoundException;
use Arkid\CatalogueLink\Api\RefusedException;
use Arkid\CatalogueLink\Api\TransportException;
use Arkid\CatalogueLink\Api\ValidationException;
use Arkid\CatalogueLink\Links\ProductScan;
use Arkid\CatalogueLink\Matching\Candidate;
use Arkid\CatalogueLink\Matching\Suggester;
use Arkid\CatalogueLink\PostMeta;
use Arkid\CatalogueLink\Support\Capabilities;
use Arkid\CatalogueLink\Support\Url;

defined( 'ABSPATH' ) || exit;

final class CreateRoutes {

	/**
	 * What every viewer made here is called in ARkid (its note, the API's `name`),
	 * so that a viewer that came from a shop can be told from one made in the
	 * ARkid app. The shop system is also in the `source` ARkid keeps for it.
	 */
	public const CREATED_NAME = 'Created via WooCommerce plugin';

	/** The fields of a viewer that the create route reads from the request; nothing else is ever forwarded. */
	private const FIELDS = array( 'variants', 'color_a', 'color_b', 'environment' );

	/** The most of ARkid's own words that an answer of these routes carries. */
	private const SAID_MAX = 300;

	private const UUID = '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}';

	public function __construct( private readonly ClientFactory $api ) {}

	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	public function register_routes(): void {
		register_rest_route(
			Controller::NAMESPACE,
			'/catalogue',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'list_catalogue' ),
				'permission_callback' => array( $this, 'check_write' ),
				'args'                => array(
					'for_product' => array(
						'type'              => 'integer',
						'required'          => false,
						'default'           => 0,
						'minimum'           => 0,
						'sanitize_callback' => 'absint',
						'validate_callback' => 'rest_validate_request_arg',
					),
				),
			)
		);

		register_rest_route(
			Controller::NAMESPACE,
			'/catalogue/(?P<id>' . self::UUID . ')',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_product' ),
				'permission_callback' => array( $this, 'check_write' ),
			)
		);

		// The route of the viewers, which `Rest\Controller` reads from: WordPress
		// merges the two into one route, as it does for a single viewer.
		register_rest_route(
			Controller::NAMESPACE,
			'/embeds',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'create_viewer' ),
				'permission_callback' => array( $this, 'check_write' ),
				'args'                => array(
					'product_id'  => array(
						'type'              => 'string',
						'required'          => true,
						'validate_callback' => array( self::class, 'validate_product_id' ),
					),
					'variants'    => array(
						'type'              => 'array',
						'required'          => false,
						'maxItems'          => 100,
						'items'             => array( 'type' => 'string' ),
						'validate_callback' => array( LookRoutes::class, 'validate_field' ),
					),
					'color_a'     => array(
						'type'              => 'string',
						'required'          => false,
						'validate_callback' => array( LookRoutes::class, 'validate_field' ),
					),
					'color_b'     => array(
						'type'              => 'string',
						'required'          => false,
						'validate_callback' => array( LookRoutes::class, 'validate_field' ),
					),
					'environment' => array(
						'type'              => 'string',
						'required'          => false,
						'validate_callback' => array( LookRoutes::class, 'validate_field' ),
					),
				),
			)
		);
	}

	/**
	 * Who may create a viewer: whoever the write capability lets write. A request
	 * without the REST nonce is anonymous to WordPress and answers 401.
	 */
	public function check_write(): bool|\WP_Error {
		if ( Capabilities::can_write() ) {
			return true;
		}

		return new \WP_Error(
			'arkid_catalogue_link_forbidden',
			__( 'You do not have permission to create ARkid viewers.', 'arkid-catalogue-link' ),
			array( 'status' => rest_authorization_required_code() )
		);
	}

	/**
	 * Whether the value is the id of a catalogue product, which ARkid takes as a UUID.
	 *
	 * @param mixed $value The `product_id` of the request.
	 */
	public static function validate_product_id( mixed $value ): bool|\WP_Error {
		if ( is_string( $value ) && array() === ( new EmbedInput( product_id: $value ) )->errors( true ) ) {
			return true;
		}

		return new \WP_Error(
			'rest_invalid_param',
			__( 'That is not the id of a product of the ARkid catalogue.', 'arkid-catalogue-link' ),
			array( 'status' => 400 )
		);
	}

	/**
	 * The products of the catalogue a viewer can be made of, with the ones that
	 * match a shop product's name first.
	 */
	public function list_catalogue( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$client = $this->client();
		if ( $client instanceof \WP_Error ) {
			return $client;
		}

		$requested = $request->get_param( 'for_product' );
		$for       = is_numeric( $requested ) ? absint( $requested ) : 0;
		$post      = 0 === $for ? null : $this->editable_product( $for );
		if ( $post instanceof \WP_Error ) {
			return $post;
		}

		try {
			$products = $client->list_products();
		} catch ( ApiException $e ) {
			return self::failure( $e );
		}

		$rank = array();
		if ( null !== $post ) {
			$suggester = new Suggester( array(), array_map( Candidate::of_product( ... ), $products ) );
			foreach ( $suggester->ranked_catalog( ProductScan::title( $post->post_title ), ProductScan::brand_of( $post->ID ) ) as $position => $candidate ) {
				$rank[ $candidate->id ] = $position;
			}
		}

		// The closest match first; the rest stay in the order ARkid lists them
		// (`usort` keeps equal keys in order).
		usort(
			$products,
			static fn( CatalogProductDto $a, CatalogProductDto $b ): int => ( $rank[ $a->product_id ] ?? PHP_INT_MAX ) <=> ( $rank[ $b->product_id ] ?? PHP_INT_MAX )
		);

		return new \WP_REST_Response(
			array(
				'products'     => array_map(
					static fn( CatalogProductDto $product ): array => array(
						'product_id' => $product->product_id,
						'name'       => $product->name,
						'brand_name' => $product->brand_name,
						'type'       => $product->type,
						'image'      => Url::https( $product->image ),
						'suggested'  => isset( $rank[ $product->product_id ] ),
					),
					$products
				),
				'suggested_id' => array() === $rank ? '' : $products[0]->product_id,
			)
		);
	}

	/**
	 * One product of the catalogue, whole.
	 */
	public function get_product( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$client = $this->client();
		if ( $client instanceof \WP_Error ) {
			return $client;
		}

		$id = $request->get_param( 'id' );
		try {
			$product = $client->get_product( is_string( $id ) ? $id : '' );
		} catch ( ApiException $e ) {
			return self::failure( $e );
		}

		$payload          = $product->to_array();
		$payload['image'] = Url::https( $product->image );

		return new \WP_REST_Response( $payload );
	}

	/**
	 * Create the viewer, held to what the product of the catalogue allows.
	 */
	public function create_viewer( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$client = $this->client();
		if ( $client instanceof \WP_Error ) {
			return $client;
		}

		$id     = $request->get_param( 'product_id' );
		$wanted = self::requested( $request );

		// Nothing that makes a viewer has been sent yet, so a failure here is a plain "try again".
		try {
			$product  = $client->get_product( is_string( $id ) ? $id : '' );
			$problems = $this->problems( $client, $product, $wanted );
			if ( array() !== $problems ) {
				return self::invalid( $problems );
			}
		} catch ( ApiException $e ) {
			return self::failure( $e );
		}

		try {
			$embed = $client->create_embed( self::input( $product, $wanted ) );
		} catch ( TransportException ) {
			// The request may have reached ARkid and the viewer may be saved, whatever
			// came back (nothing in time, a 5xx, a body that is not JSON). ARkid has no
			// idempotency key, so a second try can make a second viewer.
			return self::unconfirmed();
		} catch ( ApiException $e ) {
			return self::failure( $e );
		}

		return new \WP_REST_Response(
			array(
				'embed' => $embed->to_array(),
				'label' => $embed->picker_label(),
			),
			201
		);
	}

	/**
	 * The fields of the request that this route takes, and no other.
	 *
	 * @return array<string, mixed>
	 */
	private static function requested( \WP_REST_Request $request ): array {
		$wanted = array();
		foreach ( self::FIELDS as $field ) {
			if ( $request->has_param( $field ) ) {
				$wanted[ $field ] = $request->get_param( $field );
			}
		}

		return $wanted;
	}

	/**
	 * The ids of the colours to show, in order and in lower case: the request's, or
	 * all of the product's, which is what a viewer made in the ARkid app shows.
	 *
	 * @param array<string, mixed> $wanted The fields of the request.
	 *
	 * @return array<int, string>
	 */
	private static function colors( CatalogProductDto $product, array $wanted ): array {
		$ids = isset( $wanted['variants'] ) && is_array( $wanted['variants'] ) ? $wanted['variants'] : $product->variant_ids();

		return array_values( array_map( static fn( mixed $id ): string => is_string( $id ) ? strtolower( $id ) : '', $ids ) );
	}

	/**
	 * What the product does not allow of the request, by field.
	 *
	 * @param array<string, mixed> $wanted The fields of the request.
	 *
	 * @return array<string, string>
	 *
	 * @throws ApiException When the environments cannot be listed.
	 */
	private function problems( EmbedSource $client, CatalogProductDto $product, array $wanted ): array {
		$problems = array();
		$colors   = self::colors( $product, $wanted );

		if ( array() === $colors ) {
			$problems['variants'] = __( 'This product has no colours to show, so a viewer cannot be made of it.', 'arkid-catalogue-link' );
		} elseif ( array() !== array_diff( $colors, array_map( 'strtolower', $product->variant_ids() ) ) ) {
			$problems['variants'] = __( 'That is not a colour of this product.', 'arkid-catalogue-link' );
		}

		if ( ! $product->colors_editable ) {
			foreach ( array(
				'color_a' => $product->color_a,
				'color_b' => $product->color_b,
			) as $field => $default ) {
				if ( isset( $wanted[ $field ] ) && is_string( $wanted[ $field ] ) && strtolower( $wanted[ $field ] ) !== strtolower( $default ) ) {
					$problems[ $field ] = __( 'Set by the design of the viewer.', 'arkid-catalogue-link' );
				}
			}
		}

		$environment = isset( $wanted['environment'] ) && is_string( $wanted['environment'] ) ? $wanted['environment'] : '';
		if ( '' !== $environment && $environment !== $product->environment ) {
			if ( ! $product->environment_editable ) {
				$problems['environment'] = __( 'Set by the design of the viewer.', 'arkid-catalogue-link' );
			} else {
				$offered = array_map(
					static fn( $item ): string => $item->environment,
					$client->list_environments( determine_locale() )
				);
				if ( ! in_array( $environment, $offered, true ) ) {
					$problems['environment'] = __( 'That is not an environment ARkid offers.', 'arkid-catalogue-link' );
				}
			}
		}

		return $problems;
	}

	/**
	 * What to create. Colours and the environment go only where the product lets a
	 * viewer set them, and the colours to show always go, in their order.
	 *
	 * @param array<string, mixed> $wanted The fields of the request.
	 */
	private static function input( CatalogProductDto $product, array $wanted ): EmbedInput {
		$text = static fn( string $field ): ?string => isset( $wanted[ $field ] ) && is_string( $wanted[ $field ] ) && '' !== $wanted[ $field ] ? $wanted[ $field ] : null;

		return new EmbedInput(
			product_id:  $product->product_id,
			name:        self::CREATED_NAME,
			color_a:     $product->colors_editable ? $text( 'color_a' ) : null,
			color_b:     $product->colors_editable ? $text( 'color_b' ) : null,
			environment: $product->environment_editable ? $text( 'environment' ) : null,
			variants:    self::colors( $product, $wanted )
		);
	}

	/**
	 * A product of the shop the person may edit, for the matches it asks for.
	 */
	private function editable_product( int $product_id ): \WP_Post|\WP_Error {
		$post = get_post( $product_id );
		if ( ! $post instanceof \WP_Post || PostMeta::POST_TYPE !== $post->post_type ) {
			return new \WP_Error(
				'arkid_catalogue_link_not_found',
				__( 'That product does not exist.', 'arkid-catalogue-link' ),
				array( 'status' => 404 )
			);
		}
		if ( ! current_user_can( 'edit_post', $post->ID ) ) {
			return new \WP_Error(
				'arkid_catalogue_link_forbidden',
				__( 'You do not have permission to create ARkid viewers.', 'arkid-catalogue-link' ),
				array( 'status' => rest_authorization_required_code() )
			);
		}

		return $post;
	}

	/**
	 * What ARkid said, as one line of plain text: no markup, no white space but
	 * single spaces, and not longer than a message should be. ARkid's words reach
	 * wp-admin through these routes, and a message must never be more than text.
	 */
	private static function plain( string $said ): string {
		$text = trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $said ) ) );

		return mb_strlen( $text ) > self::SAID_MAX ? mb_substr( $text, 0, self::SAID_MAX - 1 ) . '…' : $text;
	}

	/**
	 * A 422 that names the fields, as ARkid's own does.
	 *
	 * @param array<string, string> $errors Message by field.
	 */
	private static function invalid( array $errors, int $status = 422 ): \WP_Error {
		$errors = array_filter( array_map( self::plain( ... ), $errors ), static fn( string $message ): bool => '' !== $message );

		return new \WP_Error(
			'arkid_catalogue_link_invalid',
			array() === $errors ? __( 'ARkid did not accept the viewer.', 'arkid-catalogue-link' ) : implode( ' ', $errors ),
			array(
				'status' => $status,
				'errors' => $errors,
			)
		);
	}

	/**
	 * What went wrong while asking ARkid, as an answer of these routes.
	 */
	private static function failure( ApiException $e ): \WP_Error {
		if ( $e instanceof ValidationException ) {
			return self::invalid( $e->errors(), 422 );
		}
		if ( $e instanceof RefusedException ) {
			return self::refused( $e );
		}
		if ( $e instanceof AuthException ) {
			return new \WP_Error(
				'arkid_catalogue_link_auth',
				__( 'ARkid did not accept the API key. Check it in the plugin settings.', 'arkid-catalogue-link' ),
				array( 'status' => 401 )
			);
		}
		if ( $e instanceof NotFoundException ) {
			return new \WP_Error(
				'arkid_catalogue_link_not_found',
				__( 'That product is not in your ARkid catalogue.', 'arkid-catalogue-link' ),
				array( 'status' => 404 )
			);
		}

		return new \WP_Error(
			'arkid_catalogue_link_transport',
			__( 'ARkid could not be reached. Try again in a moment.', 'arkid-catalogue-link' ),
			array( 'status' => 502 )
		);
	}

	/**
	 * The create went out and no answer that can be trusted came back, so the
	 * viewer may or may not exist. It is not the plain "try again" of a read: a
	 * second try can make a second viewer, which counts again against the plan. A
	 * viewer that was made and is not linked is in the viewer list.
	 */
	private static function unconfirmed(): \WP_Error {
		return new \WP_Error(
			'arkid_catalogue_link_create_unconfirmed',
			__( 'ARkid did not confirm the viewer, so it may have been created. Check WooCommerce → ARkid Viewers before you try again: a second try can make a second viewer.', 'arkid-catalogue-link' ),
			array( 'status' => 502 )
		);
	}

	/**
	 * ARkid will not do it, and the key is fine: a plan that has no room, a key
	 * that may not create viewers, or too many requests. Each says so in its own
	 * words first, then what ARkid said, which only ever reaches the browser as text.
	 */
	private static function refused( RefusedException $e ): \WP_Error {
		$errors = array_filter( array_map( self::plain( ... ), $e->errors() ), static fn( string $message ): bool => '' !== $message );
		$said   = implode( ' ', $errors );

		if ( $e->is_rate_limited() ) {
			$message = __( 'ARkid is receiving too many requests. Try again in a moment.', 'arkid-catalogue-link' );
		} elseif ( 402 === $e->status() ) {
			$message = __( 'Your ARkid plan does not allow another viewer. Check your plan in ARkid, or remove a viewer you no longer use.', 'arkid-catalogue-link' );
		} elseif ( isset( $errors['auth'] ) ) {
			$message = __( 'ARkid does not let this API key create viewers. The key needs the permission to write.', 'arkid-catalogue-link' );
		} else {
			$message = __( 'ARkid did not create the viewer.', 'arkid-catalogue-link' );
		}

		// What ARkid said about the key is the same thing in its words.
		if ( '' !== $said && ! isset( $errors['auth'] ) ) {
			$message .= ' ' . sprintf(
				/* translators: %s: what ARkid said, as plain text */
				__( 'ARkid says: %s', 'arkid-catalogue-link' ),
				$said
			);
		}

		return new \WP_Error(
			'arkid_catalogue_link_refused',
			$message,
			array(
				'status'      => $e->status(),
				'errors'      => $errors,
				'retry_after' => $e->retry_after(),
			)
		);
	}

	private function client(): EmbedSource|\WP_Error {
		$client = $this->api->create();
		if ( null === $client ) {
			return new \WP_Error(
				'arkid_catalogue_link_missing_key',
				__( 'No ARkid API key configured. Set one under WooCommerce → Settings → Integration → ARkid Catalogue Link.', 'arkid-catalogue-link' ),
				array( 'status' => 412 )
			);
		}

		return $client;
	}
}
