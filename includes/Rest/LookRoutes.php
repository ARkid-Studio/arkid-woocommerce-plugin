<?php
/**
 * REST routes that change the look of a viewer: its colours, colour A and B and
 * its environment.
 *
 * The browser never talks to ARkid. These routes keep the API key on the
 * server, check the request again whatever the form let through, and answer
 * with what ARkid saved:
 *
 * - `POST|PUT|PATCH embeds/{id}` sets `variants` (the ids of the colours to
 *   show, in display order), `color_a`, `color_b` and `environment`. A viewer is
 *   asked for first, so that the request is held to what that viewer allows
 *   (`can_edit`, `colors_editable`, `environment_editable`, its own colours),
 *   and only what differs from it is sent. The script posts: some hosts and
 *   firewalls refuse PUT, and WordPress treats the three the same.
 * - `GET environments` lists the environments in the language of the user.
 *
 * Who may write is `Support\Capabilities::write()`, the capability of every
 * write the plugin makes, which a site can change with one filter.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Rest;

use Arkid\CatalogueLink\Api\ApiException;
use Arkid\CatalogueLink\Api\AuthException;
use Arkid\CatalogueLink\Api\ClientFactory;
use Arkid\CatalogueLink\Api\EmbedDto;
use Arkid\CatalogueLink\Api\EmbedInput;
use Arkid\CatalogueLink\Api\EmbedSource;
use Arkid\CatalogueLink\Api\NotFoundException;
use Arkid\CatalogueLink\Api\RefusedException;
use Arkid\CatalogueLink\Api\ValidationException;
use Arkid\CatalogueLink\Support\Capabilities;
use Arkid\CatalogueLink\Support\Text;

defined( 'ABSPATH' ) || exit;

final class LookRoutes {

	/** The fields of a viewer that these routes read from the request; nothing else is ever forwarded. */
	private const FIELDS = array( 'variants', 'color_a', 'color_b', 'environment' );

	public function __construct( private readonly ClientFactory $api ) {}

	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	public function register_routes(): void {
		register_rest_route(
			Controller::REST_NAMESPACE,
			Controller::EMBED_ROUTE,
			array(
				'methods'             => \WP_REST_Server::EDITABLE,
				'callback'            => array( $this, 'update_look' ),
				'permission_callback' => array( $this, 'check_write' ),
				'args'                => array(
					'id'          => array(
						'type'     => 'string',
						'required' => true,
					),
					'variants'    => array(
						'type'              => 'array',
						'required'          => false,
						// A product has a handful of colours; this only keeps a request from being a megabyte.
						'maxItems'          => 100,
						'items'             => array( 'type' => 'string' ),
						'validate_callback' => array( self::class, 'validate_field' ),
					),
					'color_a'     => array(
						'type'              => 'string',
						'required'          => false,
						'validate_callback' => array( self::class, 'validate_field' ),
					),
					'color_b'     => array(
						'type'              => 'string',
						'required'          => false,
						'validate_callback' => array( self::class, 'validate_field' ),
					),
					'environment' => array(
						'type'              => 'string',
						'required'          => false,
						'validate_callback' => array( self::class, 'validate_field' ),
					),
				),
			)
		);

		register_rest_route(
			Controller::REST_NAMESPACE,
			'/environments',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'list_environments' ),
				'permission_callback' => array( $this, 'check_write' ),
			)
		);
	}

	/**
	 * Who may change a viewer: whoever the write capability lets write. A request
	 * without the REST nonce is anonymous to WordPress and answers 401.
	 */
	public function check_write(): bool|\WP_Error {
		if ( Capabilities::can_write() ) {
			return true;
		}

		return new \WP_Error(
			'arkid_catalogue_link_forbidden',
			__( 'You do not have permission to change ARkid viewers.', 'arkid-catalogue-link' ),
			array( 'status' => rest_authorization_required_code() )
		);
	}

	/**
	 * Check one field with the rules of `Api\EmbedInput`, which are ARkid's, so
	 * that a value the API would refuse never gets as far as a request.
	 *
	 * @param mixed            $value   The value.
	 * @param \WP_REST_Request $request The request.
	 * @param string           $param   The field.
	 */
	public static function validate_field( mixed $value, \WP_REST_Request $request, string $param ): bool|\WP_Error {
		$typed = rest_validate_request_arg( $value, $request, $param );
		if ( true !== $typed ) {
			return $typed;
		}

		$message = self::errors_of( array( $param => $value ) )[ $param ] ?? '';
		if ( '' === $message ) {
			return true;
		}

		return new \WP_Error(
			'rest_invalid_param',
			sprintf(
				/* translators: 1: the name of a field of the request, 2: what is wrong with it */
				__( '%1$s is not valid: %2$s', 'arkid-catalogue-link' ),
				$param,
				$message
			),
			array( 'status' => 400 )
		);
	}

	/**
	 * What `EmbedInput` says is wrong with the given fields.
	 *
	 * @param array<string, mixed> $fields Request values by field.
	 *
	 * @return array<string, string>
	 */
	private static function errors_of( array $fields ): array {
		return self::input( $fields )->errors( false );
	}

	/**
	 * The fields as `EmbedInput`, which holds ARkid's rules for them. A value of
	 * the wrong type becomes one that fails them.
	 *
	 * @param array<string, mixed> $fields Request values by field.
	 */
	private static function input( array $fields ): EmbedInput {
		$text     = static fn( string $field ): ?string => isset( $fields[ $field ] ) ? ( is_string( $fields[ $field ] ) ? $fields[ $field ] : '' ) : null;
		$variants = $fields['variants'] ?? null;
		// WordPress reads a list given as text ("a,b", as a form or a query sends it)
		// as the list it names, after the check of the arguments: check it as that.
		if ( is_string( $variants ) ) {
			$variants = wp_parse_list( $variants );
		}

		return new EmbedInput(
			color_a:     $text( 'color_a' ),
			color_b:     $text( 'color_b' ),
			environment: $text( 'environment' ),
			variants:    is_array( $variants ) ? array_values( array_map( static fn( mixed $id ): string => is_string( $id ) ? $id : '', $variants ) ) : null
		);
	}

	public function update_look( \WP_REST_Request $request ): \WP_REST_Response|\WP_Error {
		$client = $this->client();
		if ( $client instanceof \WP_Error ) {
			return $client;
		}

		$id_param = $request->get_param( 'id' );
		$embed_id = is_string( $id_param ) ? $id_param : '';
		$wanted   = self::requested( $request );
		if ( array() === $wanted ) {
			return new \WP_Error(
				'arkid_catalogue_link_nothing_to_change',
				__( 'Send the colours to show, a background colour or an environment.', 'arkid-catalogue-link' ),
				array( 'status' => 400 )
			);
		}

		try {
			$embed = $client->get_embed( $embed_id );
			if ( ! $embed->can_edit ) {
				return new \WP_Error(
					'arkid_catalogue_link_not_editable',
					__( 'ARkid does not let this API key change this viewer. You can still link it to products.', 'arkid-catalogue-link' ),
					array( 'status' => 403 )
				);
			}

			// Only what differs, so that a field the viewer holds in a form the
			// form does not know (an environment the configurator no longer offers)
			// is never touched, and a save of nothing asks ARkid for nothing.
			$changes = self::differing( $embed, $wanted );
			if ( array() === $changes ) {
				return new \WP_REST_Response( $embed->to_array() );
			}

			$problems = $this->problems( $client, $embed, $changes );
			if ( array() !== $problems ) {
				return self::invalid( $problems );
			}

			$updated = $client->update_embed( $embed_id, self::input( $changes ) );
		} catch ( ApiException $e ) {
			return self::failure( $e );
		}

		return new \WP_REST_Response( $updated->to_array() );
	}

	public function list_environments(): \WP_REST_Response|\WP_Error {
		$client = $this->client();
		if ( $client instanceof \WP_Error ) {
			return $client;
		}

		try {
			$environments = $client->list_environments( determine_locale() );
		} catch ( ApiException $e ) {
			return self::failure( $e );
		}

		return new \WP_REST_Response(
			array_map(
				static fn( $environment ): array => $environment->to_array(),
				$environments
			)
		);
	}

	/**
	 * The fields of the request that these routes take, and no other.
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
	 * What of the request differs from the viewer as it is.
	 *
	 * @param array<string, mixed> $wanted The fields of the request.
	 *
	 * @return array{variants?: array<int, string>, color_a?: string, color_b?: string, environment?: string}
	 */
	private static function differing( EmbedDto $embed, array $wanted ): array {
		$changes = array();

		if ( isset( $wanted['variants'] ) && is_array( $wanted['variants'] ) ) {
			$requested = array_values( array_map( static fn( mixed $id ): string => is_string( $id ) ? strtolower( $id ) : '', $wanted['variants'] ) );
			if ( self::shown_ids( $embed ) !== $requested ) {
				$changes['variants'] = $requested;
			}
		}
		foreach ( array(
			'color_a' => $embed->color_a,
			'color_b' => $embed->color_b,
		) as $field => $current ) {
			if ( isset( $wanted[ $field ] ) && is_string( $wanted[ $field ] ) && strtolower( $wanted[ $field ] ) !== strtolower( $current ) ) {
				$changes[ $field ] = $wanted[ $field ];
			}
		}
		if ( isset( $wanted['environment'] ) && is_string( $wanted['environment'] ) && $wanted['environment'] !== $embed->environment ) {
			$changes['environment'] = $wanted['environment'];
		}

		return $changes;
	}

	/**
	 * The ids of the colours the viewer shows, in display order, in lower case.
	 *
	 * @return array<int, string>
	 */
	private static function shown_ids( EmbedDto $embed ): array {
		$ids = array_column( $embed->shown_colors(), 'variant_id' );

		return array_map( 'strtolower', array() === $ids ? $embed->variants : $ids );
	}

	/**
	 * What the viewer does not allow of the changes, by field.
	 *
	 * @param array{variants?: array<int, string>, color_a?: string, color_b?: string, environment?: string} $changes The fields that differ.
	 *
	 * @return array<string, string>
	 *
	 * @throws ApiException When the environments cannot be listed.
	 */
	private function problems( EmbedSource $client, EmbedDto $embed, array $changes ): array {
		$problems = array();

		if ( isset( $changes['variants'] ) ) {
			$known = array_map( 'strtolower', array_column( $embed->all_colors, 'variant_id' ) );
			if ( array() !== array_diff( $changes['variants'], $known ) ) {
				$problems['variants'] = __( 'That is not a colour of this viewer.', 'arkid-catalogue-link' );
			}
		}

		if ( ! $embed->colors_editable ) {
			foreach ( array( 'color_a', 'color_b' ) as $field ) {
				if ( isset( $changes[ $field ] ) ) {
					$problems[ $field ] = __( 'Set by the design of the viewer.', 'arkid-catalogue-link' );
				}
			}
		}

		if ( isset( $changes['environment'] ) ) {
			if ( ! $embed->environment_editable ) {
				$problems['environment'] = __( 'Set by the design of the viewer.', 'arkid-catalogue-link' );
			} else {
				$offered = array_map(
					static fn( $environment ): string => $environment->environment,
					$client->list_environments( determine_locale() )
				);
				if ( ! in_array( $changes['environment'], $offered, true ) ) {
					$problems['environment'] = __( 'That is not an environment ARkid offers.', 'arkid-catalogue-link' );
				}
			}
		}

		return $problems;
	}

	/**
	 * A 422 that names the fields, as ARkid's own does.
	 *
	 * @param array<string, string> $errors Message by field.
	 */
	private static function invalid( array $errors, int $status = 422 ): \WP_Error {
		$errors = Text::plain_errors( $errors );

		return new \WP_Error(
			'arkid_catalogue_link_invalid',
			array() === $errors ? __( 'ARkid did not accept the changes.', 'arkid-catalogue-link' ) : implode( ' ', $errors ),
			array(
				'status' => $status,
				'errors' => $errors,
			)
		);
	}

	/**
	 * What went wrong while asking ARkid, as an answer of this route.
	 *
	 * What ARkid said about the data (its `errors`) is passed on as plain text, as
	 * the routes that create a viewer do: no markup and not longer than a message
	 * should be, whoever reads the answer.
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
				__( 'That viewer does not exist in your ARkid account.', 'arkid-catalogue-link' ),
				array( 'status' => 404 )
			);
		}

		return new \WP_Error(
			'arkid_catalogue_link_transport',
			__( 'ARkid could not be reached. Try again in a moment.', 'arkid-catalogue-link' ),
			array( 'status' => 502 )
		);
	}

	private static function refused( RefusedException $e ): \WP_Error {
		$errors = Text::plain_errors( $e->errors() );
		$said   = implode( ' ', $errors );
		if ( '' === $said ) {
			$said = $e->is_rate_limited()
				? __( 'ARkid is receiving too many requests. Try again in a moment.', 'arkid-catalogue-link' )
				: __( 'ARkid does not allow this.', 'arkid-catalogue-link' );
		}

		return new \WP_Error(
			'arkid_catalogue_link_refused',
			$said,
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
