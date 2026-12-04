<?php
/**
 * Internal REST proxy: keeps the API key on the server.
 *
 * Reads: the viewers (searchable, filterable by brand and type, suggested
 * first for a product), their brands, and one viewer. Writes: link a viewer to
 * a product, and unlink it. The writes go through `Links\LinkService`, which
 * the product edit screen uses as well, and are limited to whoever
 * `Support\Capabilities` lets write and may edit the product.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Rest;

use Arkid\CatalogueLink\Api\ApiException;
use Arkid\CatalogueLink\Api\AuthException;
use Arkid\CatalogueLink\Api\Client;
use Arkid\CatalogueLink\Api\ClientFactory;
use Arkid\CatalogueLink\Api\EmbedDto;
use Arkid\CatalogueLink\Api\EmbedSource;
use Arkid\CatalogueLink\Api\NotFoundException;
use Arkid\CatalogueLink\Links\LinkResult;
use Arkid\CatalogueLink\Links\LinkService;
use Arkid\CatalogueLink\Links\ProductLinks;
use Arkid\CatalogueLink\Links\ProductScan;
use Arkid\CatalogueLink\Matching\Candidate;
use Arkid\CatalogueLink\Matching\Suggester;
use Arkid\CatalogueLink\PostMeta;
use Arkid\CatalogueLink\Settings\Options;
use Arkid\CatalogueLink\Support\Capabilities;
use Arkid\CatalogueLink\Support\EmbedSearch;

defined( 'ABSPATH' ) || exit;

class Controller {

	public const REST_NAMESPACE = 'arkid-catalogue-link/v1';

	/**
	 * The route of one viewer. `Rest\LookRoutes` registers the write on the same
	 * string, which is how WordPress merges the two into one route.
	 */
	public const EMBED_ROUTE = '/embeds/(?P<id>' . Client::ID_PATTERN . ')';

	private readonly LinkService $links;

	/**
	 * @param ClientFactory               $api   Asks ARkid.
	 * @param LinkService|null            $links Writes the links; by default the one the meta box uses.
	 * @param (\Closure(int, EmbedDto|null): string)|null $cell The "ARkid" cell of a product on the Products list, as HTML, given the product and the viewer ARkid just answered for. The answer of a write carries it, so the list can show the change in place; without it the answer's cell is empty.
	 */
	public function __construct(
		private readonly ClientFactory $api,
		?LinkService $links = null,
		private readonly ?\Closure $cell = null
	) {
		$this->links = $links ?? new LinkService( $api );
	}

	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	public function register_routes(): void {
		register_rest_route(
			self::REST_NAMESPACE,
			'/embeds',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'list_embeds' ),
				'permission_callback' => array( $this, 'check_admin' ),
				'args'                => array(
					'search'      => array(
						'type'              => 'string',
						'required'          => false,
						'default'           => '',
						'maxLength'         => 200,
						'sanitize_callback' => array( self::class, 'sanitize_query_text' ),
						'validate_callback' => 'rest_validate_request_arg',
					),
					'brand'       => array(
						'type'              => 'string',
						'required'          => false,
						'default'           => '',
						'maxLength'         => 200,
						'sanitize_callback' => array( self::class, 'sanitize_query_text' ),
						'validate_callback' => 'rest_validate_request_arg',
					),
					'type'        => array(
						'type'              => 'string',
						'required'          => false,
						'default'           => '',
						'pattern'           => '^[A-Za-z0-9_-]{0,32}$',
						'validate_callback' => 'rest_validate_request_arg',
					),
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
			self::REST_NAMESPACE,
			'/brands',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'list_brands' ),
				'permission_callback' => array( $this, 'check_admin' ),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			self::EMBED_ROUTE,
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_embed' ),
				'permission_callback' => array( $this, 'check_admin' ),
				'args'                => array(
					'id' => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/products/(?P<id>[0-9]{1,20})/link',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'link_product' ),
				'permission_callback' => array( $this, 'check_product_write' ),
				'args'                => array(
					'id'       => $this->product_arg(),
					'embed_id' => array(
						'type'              => 'string',
						'required'          => true,
						'validate_callback' => array( $this, 'validate_embed_id' ),
					),
					'position' => array(
						'type'              => 'string',
						'required'          => false,
						'enum'              => array_merge( array( '' ), Options::positions() ),
						'validate_callback' => 'rest_validate_request_arg',
					),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/products/(?P<id>[0-9]{1,20})/unlink',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'unlink_product' ),
				'permission_callback' => array( $this, 'check_product_write' ),
				'args'                => array(
					'id'       => $this->product_arg(),
					'position' => array(
						'type'              => 'string',
						'required'          => false,
						'enum'              => array_merge( array( '' ), Options::positions() ),
						'validate_callback' => 'rest_validate_request_arg',
					),
				),
			)
		);
	}

	/**
	 * The `id` argument of the product routes.
	 *
	 * @return array<string, mixed>
	 */
	private function product_arg(): array {
		return array(
			'type'              => 'integer',
			'required'          => true,
			'minimum'           => 1,
			'sanitize_callback' => 'absint',
			'validate_callback' => 'rest_validate_request_arg',
		);
	}

	/**
	 * A word to look for or a brand to keep, as the request sent it.
	 *
	 * It is only compared with the names of the account's viewers, never stored
	 * nor printed, so what it must be is text that is valid UTF-8. It is not run
	 * through `sanitize_text_field()`, which takes anything that looks like a
	 * percent-encoded octet out of a name ("%Be" from "50%Beef Co") and so
	 * would make the brand a dropdown has just listed match nothing.
	 *
	 * @param mixed $value The parameter.
	 */
	public static function sanitize_query_text( mixed $value ): string {
		return is_string( $value ) ? trim( wp_check_invalid_utf8( $value ) ) : '';
	}

	/**
	 * Whether the value is the id of a viewer: what a link can be made to.
	 *
	 * @param mixed $value The `embed_id` of the request.
	 */
	public function validate_embed_id( mixed $value ): bool|\WP_Error {
		if ( is_string( $value ) && '' !== $value && PostMeta::sanitize_embed_id( $value ) === $value ) {
			return true;
		}

		return new \WP_Error(
			'rest_invalid_param',
			__( 'That is not the id of an ARkid viewer.', 'arkid-catalogue-link' ),
			array( 'status' => 400 )
		);
	}

	/**
	 * Who may read the viewers: a store manager, or whoever may write them.
	 */
	public function check_admin(): bool|\WP_Error {
		if ( Capabilities::can_read() ) {
			return true;
		}
		return $this->forbidden();
	}

	/**
	 * Who may change the link of the product in the route: the people that
	 * `Support\Capabilities` lets write, who may also edit that product. A
	 * product that does not exist is not told apart from one they may not edit.
	 */
	public function check_product_write( \WP_REST_Request $request ): bool|\WP_Error {
		$id = self::id_param( $request );

		if ( Capabilities::can_write( $id ) && PostMeta::POST_TYPE === get_post_type( $id ) ) {
			return true;
		}
		return $this->forbidden();
	}

	private function forbidden(): \WP_Error {
		return new \WP_Error(
			'arkid_catalogue_link_forbidden',
			__( 'You do not have permission to access the ARkid Catalogue Link API.', 'arkid-catalogue-link' ),
			array( 'status' => rest_authorization_required_code() )
		);
	}

	public function list_embeds( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$client = $this->client();
		if ( $client instanceof \WP_Error ) {
			return $client;
		}

		$requested   = $request->get_param( 'for_product' );
		$for_product = is_numeric( $requested ) ? absint( $requested ) : 0;
		$product     = 0 === $for_product ? null : $this->editable_product( $for_product );
		if ( $product instanceof \WP_Error ) {
			return $product;
		}

		try {
			$all = $client->list_embeds();
		} catch ( AuthException $e ) {
			return new \WP_Error(
				'arkid_catalogue_link_auth',
				$e->getMessage(),
				array( 'status' => 401 )
			);
		} catch ( ApiException $e ) {
			return new \WP_Error(
				'arkid_catalogue_link_transport',
				$e->getMessage(),
				array( 'status' => 502 )
			);
		}

		$embeds = EmbedSearch::filter( $all, self::text_param( $request, 'search' ) );
		$embeds = EmbedSearch::of_brand( $embeds, self::text_param( $request, 'brand' ) );
		$embeds = EmbedSearch::of_type( $embeds, self::text_param( $request, 'type' ) );

		// The viewers whose names match the product, closest first; matched among
		// all of the account's viewers, so that a filter changes what is listed
		// and not which of them are suggested.
		$rank = null === $product ? array() : $this->rank( $all, $product );
		usort(
			$embeds,
			static fn( EmbedDto $a, EmbedDto $b ): int => ( $rank[ ProductLinks::key( $a->embed_id ) ] ?? PHP_INT_MAX )
				<=> ( $rank[ ProductLinks::key( $b->embed_id ) ] ?? PHP_INT_MAX )
		);

		$payload = array_map(
			static fn( EmbedDto $e ): array => array(
				'value'     => $e->embed_id,
				'label'     => $e->picker_label(),
				'suggested' => isset( $rank[ ProductLinks::key( $e->embed_id ) ] ),
				'embed'     => $e->to_array(),
			),
			$embeds
		);

		return new \WP_REST_Response( $payload );
	}

	/**
	 * The brands of the account's viewers, for the picker's brand filter.
	 */
	public function list_brands(): \WP_REST_Response|\WP_Error {
		$client = $this->client();
		if ( $client instanceof \WP_Error ) {
			return $client;
		}

		try {
			$embeds = $client->list_embeds();
		} catch ( AuthException $e ) {
			return new \WP_Error(
				'arkid_catalogue_link_auth',
				$e->getMessage(),
				array( 'status' => 401 )
			);
		} catch ( ApiException $e ) {
			return new \WP_Error(
				'arkid_catalogue_link_transport',
				$e->getMessage(),
				array( 'status' => 502 )
			);
		}

		return new \WP_REST_Response( EmbedSearch::brands( $embeds ) );
	}

	/**
	 * The position of each viewer suggested for the product, by key: first the
	 * ones whose names match it, closest first, then the other viewers of the
	 * catalogue product that the viewer it has is made from (the viewer itself
	 * among them), in the account's order. Those come from the viewer list alone.
	 *
	 * @param array<int, EmbedDto> $embeds Every viewer of the account.
	 *
	 * @return array<string, int>
	 */
	private function rank( array $embeds, \WP_Post $product ): array {
		$suggester = new Suggester( array_map( Candidate::of_embed( ... ), $embeds ), array() );
		$rank      = array();
		foreach ( $suggester->ranked_embeds( ProductScan::title( $product->post_title ), ProductScan::brand_of( $product->ID ) ) as $position => $candidate ) {
			$rank[ ProductLinks::key( $candidate->id ) ] = $position;
		}

		foreach ( EmbedSearch::of_same_product( $embeds, PostMeta::embed_id( $product->ID ) ) as $sibling ) {
			$key = ProductLinks::key( $sibling->embed_id );
			if ( ! isset( $rank[ $key ] ) ) {
				$rank[ $key ] = count( $rank );
			}
		}

		return $rank;
	}

	/**
	 * A product of the shop the person may edit, for what they ask about it.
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
			return $this->forbidden();
		}

		return $post;
	}

	/**
	 * The product id of the route, 0 for anything that is not a number.
	 */
	private static function id_param( \WP_REST_Request $request ): int {
		$value = $request->get_param( 'id' );

		return is_numeric( $value ) ? absint( $value ) : 0;
	}

	private static function text_param( \WP_REST_Request $request, string $name ): string {
		$value = $request->get_param( $name );

		return is_string( $value ) ? $value : '';
	}

	public function get_embed( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$client = $this->client();
		if ( $client instanceof \WP_Error ) {
			return $client;
		}

		$id_param = $request->get_param( 'id' );
		$embed_id = is_string( $id_param ) ? $id_param : '';

		try {
			$embed = $client->get_embed( $embed_id );
		} catch ( AuthException $e ) {
			return new \WP_Error(
				'arkid_catalogue_link_auth',
				$e->getMessage(),
				array( 'status' => 401 )
			);
		} catch ( NotFoundException $e ) {
			return new \WP_Error(
				'arkid_catalogue_link_not_found',
				$e->getMessage(),
				array( 'status' => 404 )
			);
		} catch ( ApiException $e ) {
			return new \WP_Error(
				'arkid_catalogue_link_transport',
				$e->getMessage(),
				array( 'status' => 502 )
			);
		}

		return new \WP_REST_Response( $embed->to_array() );
	}

	/**
	 * Link a viewer to a product, replacing the one it has. The position
	 * override stays as it is unless the request carries one. Linking also
	 * serves as the undo of an unlink or a replace: the answer's `previous` is
	 * what to send back.
	 */
	public function link_product( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$client = $this->client();
		if ( $client instanceof \WP_Error ) {
			return $client;
		}

		$embed_id = self::text_param( $request, 'embed_id' );
		$position = $request->has_param( 'position' ) ? self::text_param( $request, 'position' ) : null;

		return $this->answer( $this->links->link( self::id_param( $request ), $embed_id, $position ) );
	}

	/**
	 * Take the viewer off a product, keeping its position override.
	 */
	public function unlink_product( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$position = $request->has_param( 'position' ) ? self::text_param( $request, 'position' ) : null;

		return $this->answer( $this->links->unlink( self::id_param( $request ), $position ) );
	}

	/**
	 * What a write answers with: the state of the product's link now, what it
	 * was before (for an undo), and the product's cell of the Products list.
	 */
	private function answer( LinkResult $result ): \WP_REST_Response {
		return new \WP_REST_Response(
			array(
				'product_id' => $result->product_id,
				'linked'     => $result->is_linked(),
				'embed_id'   => $result->embed_id,
				'position'   => $result->position,
				'state'      => $result->state->value,
				'label'      => null === $result->embed ? '' : $result->embed->picker_label(),
				'previous'   => array(
					'embed_id' => $result->previous_embed_id,
					'position' => $result->previous_position,
				),
				'cell'       => null === $this->cell ? '' : ( $this->cell )( $result->product_id, $result->embed ),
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
