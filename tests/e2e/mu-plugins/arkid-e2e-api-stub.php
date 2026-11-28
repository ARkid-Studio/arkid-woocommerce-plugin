<?php
/**
 * Plugin Name: ARkid E2E API stub
 *
 * Stubs the ARkid catalogue API for end-to-end runs.
 *
 * This has to live in WordPress rather than in Playwright: the calls it
 * intercepts are server-side `wp_remote_get()` requests, which page.route()
 * cannot see. Installed by tests/e2e/global-setup.js, removed by
 * tests/e2e/global-teardown.js.
 *
 * It answers by method AND path, the way ARkid's Ecom API does, so a write is
 * never mistaken for the list of viewers:
 *
 *   GET  /embed, /embed/{id}, /product, /environment, /stats
 *   POST /embed          (201; JSON body required, else 415; `product_id` required, else 422)
 *   PUT  /embed/{id}     (200, the viewer with the body applied and kept; JSON body required)
 *   anything else        405 with an `Allow` header
 *
 * Scenarios are chosen by the id in the path, so a spec needs no extra state:
 *
 *   an id ending `-gone`      404, as for a viewer that was deleted
 *   an id ending `-down`      503, as for an outage
 *   an id ending `-readonly`  403 on a PUT, as for a viewer the key may not change
 *
 * and by the key: `bad-key` is answered 403 with ARkid's "Missing or invalid API
 * key.", which is how the real API rejects a key (it does not send a 401).
 *
 * Options shape the answers, and a spec sets them with `wp option update`:
 *
 *   arkid_e2e_viewers  how many viewers GET /embed lists (default 1; the first is `e2e-viewer`)
 *   arkid_e2e_stats    `down` answers GET /stats with 503
 *   arkid_e2e_look     JSON, `{"can_edit": false, "colors_editable": false, "environment_editable": false}`:
 *                      what every viewer says it allows (each is true unless this says false)
 *   arkid_e2e_put      a status (`422`, `503` ...): every PUT is refused with it, as ARkid would
 *
 * A PUT is kept, as ARkid keeps it: the next GET answers with the colours, the
 * background colours and the environment that were set. The bodies that reached
 * it are listed in `arkid_e2e_puts`, newest last. A spec deletes the three
 * `arkid_e2e_*` options it set (`arkid_e2e_look`, `arkid_e2e_put`, `arkid_e2e_looks`,
 * `arkid_e2e_puts`) when it is done.
 *
 * GET /stats lists traffic for `e2e-viewer` only, so every other viewer is quiet.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

add_filter(
	'pre_http_request',
	static function ( $preempt, $args, $url ) {
		if ( ! str_contains( (string) $url, 'catalogue.arkid.app' ) ) {
			return $preempt;
		}

		$reply = static function ( int $status, array $body, array $headers = array() ): array {
			return array(
				'headers'  => $headers,
				'body'     => (string) wp_json_encode( $body ),
				'response' => array(
					'code'    => $status,
					'message' => '',
				),
				'cookies'  => array(),
				'filename' => null,
			);
		};

		$method = strtoupper( (string) ( $args['method'] ?? 'GET' ) );
		$path   = (string) wp_parse_url( (string) $url, PHP_URL_PATH );
		if ( 1 !== preg_match( '#^/api/ecom/(embed|product|environment|stats)(?:/([^/]+))?$#', $path, $m ) ) {
			return $reply( 404, array( 'errors' => array( 'path' => 'Not found.' ) ) );
		}
		$endpoint = $m[1];
		$id       = isset( $m[2] ) ? rawurldecode( $m[2] ) : '';

		// ARkid answers a bad key with 403 and this body.
		$headers = is_array( $args['headers'] ?? null ) ? $args['headers'] : array();
		$auth    = (string) ( $headers['Authorization'] ?? '' );
		$decoded = base64_decode( substr( $auth, 6 ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
		$secret  = explode( ':', is_string( $decoded ) ? $decoded : '', 2 )[1] ?? '';
		if ( 'bad-key' === $secret ) {
			return $reply( 403, array( 'errors' => array( 'auth' => 'Missing or invalid API key.' ) ) );
		}

		$allows = get_option( 'arkid_e2e_look' );
		$allows = is_string( $allows ) ? json_decode( $allows, true ) : null;
		$allows = is_array( $allows ) ? $allows : array();

		$embed = static function ( string $embed_id ) use ( $allows ): array {
			$viewer = array(
				'embed_id'             => $embed_id,
				'row_number'           => 1,
				'product_id'           => '761023ba-4d2e-11f1-fc62-e0c83dd5547a',
				'product_name'         => 'E2E Viewer',
				'brand_name'           => 'ARkid',
				// ARkid serves images over https, and the plugin only shows those.
				'image'                => 'https://cloud.arkid.app/covers/e2e-thumb.png',
				// Points back at this site so the iframe genuinely loads and its
				// sandbox/allow attributes are exercised, with no outbound traffic.
				'embed_url'            => 'https://catalogue.arkid.app/e/e2e-viewer',
				'embedder_url'         => '',
				'created'              => '2026-01-01',
				'modified'             => '2026-01-01',
				'author_name'          => 'E2E Author',
				'views'                => 10,
				'edit_url'             => 'https://catalogue.arkid.app/configure/edit/e2e-viewer',
				'analytics_url'        => 'https://catalogue.arkid.app/analytics/e2e-viewer',
				'internal_note'        => '',
				'type'                 => 'model',
				'colors'               => array(
					array(
						'variant_id' => '887054d4-4d59-11f1-45ee-903d874f4ba7',
						'name'       => 'Copper Terra',
						'rgb'        => '#b55f39',
						'enabled'    => true,
					),
					array(
						'variant_id' => '8dae23b3-4d59-11f1-88ee-7e3b4ee7b7d2',
						'name'       => 'Moon Graphite',
						'rgb'        => '#929498',
						'enabled'    => false,
					),
				),
				'variants'             => array( '887054d4-4d59-11f1-45ee-903d874f4ba7' ),
				'color_a'              => '#ffffff',
				'color_b'              => '#ededed',
				'environment'          => 'env9',
				'can_edit'             => false !== ( $allows['can_edit'] ?? true ),
				'colors_editable'      => false !== ( $allows['colors_editable'] ?? true ),
				'environment_editable' => false !== ( $allows['environment_editable'] ?? true ),
				'tags'                 => array(),
			);

			// What a PUT set earlier is what ARkid answers with now.
			$looks = get_option( 'arkid_e2e_looks' );
			$set   = is_array( $looks ) && is_array( $looks[ $embed_id ] ?? null ) ? $looks[ $embed_id ] : array();
			foreach ( array( 'color_a', 'color_b', 'environment', 'variants' ) as $field ) {
				if ( isset( $set[ $field ] ) ) {
					$viewer[ $field ] = $set[ $field ];
				}
			}
			if ( isset( $set['variants'] ) && is_array( $set['variants'] ) ) {
				foreach ( $viewer['colors'] as $i => $color ) {
					$viewer['colors'][ $i ]['enabled'] = in_array( $color['variant_id'], $set['variants'], true );
				}
			}

			return $viewer;
		};

		$is_json = static function () use ( $args ): bool {
			$headers = is_array( $args['headers'] ?? null ) ? $args['headers'] : array();
			return 'application/json' === strtolower( trim( explode( ';', (string) ( $headers['Content-Type'] ?? '' ) )[0] ) );
		};

		$body = json_decode( (string) ( $args['body'] ?? '' ), true );
		$body = is_array( $body ) ? $body : array();

		if ( 'embed' === $endpoint ) {
			if ( '' !== $id && str_ends_with( $id, '-gone' ) ) {
				return $reply( 404, array( 'errors' => array( 'embed_id' => 'Not found.' ) ) );
			}
			if ( '' !== $id && str_ends_with( $id, '-down' ) ) {
				return $reply( 503, array( 'errors' => array( 'server' => 'Unavailable.' ) ) );
			}

			if ( 'GET' === $method && '' === $id ) {
				$count = max( 1, (int) get_option( 'arkid_e2e_viewers', 1 ) );
				$rows  = array();
				for ( $i = 1; $i <= $count; $i++ ) {
					$row = $embed( 1 === $i ? 'e2e-viewer' : 'e2e-viewer-' . $i );
					if ( $i > 1 ) {
						$row['row_number']   = $i;
						// Odd viewers are made from one catalogue product, like a product
						// page and its twin; each even one has a product of its own.
						$row['product_id']   = 0 === $i % 2 ? sprintf( '761023ba-4d2e-11f1-fc62-%012x', $i ) : $row['product_id'];
						$row['product_name'] = 'E2E Viewer ' . $i;
						$row['brand_name']   = 0 === $i % 2 ? 'Acme' : 'ARkid';
						$row['type']         = 0 === $i % 2 ? 'exp' : 'pdp';
						$row['views']        = $i * 10;
						$row['modified']     = gmdate( 'Y-m-d H:i:s', time() - $i * HOUR_IN_SECONDS );
						$row['edit_url']     = 'https://catalogue.arkid.app/configure/edit/e2e-viewer-' . $i;
					}
					$rows[] = $row;
				}
				return $reply( 200, array( 'data' => $rows ) );
			}
			if ( 'GET' === $method ) {
				return $reply( 200, $embed( $id ) );
			}
			if ( 'POST' === $method && '' === $id ) {
				if ( ! $is_json() ) {
					return $reply( 415, array( 'errors' => array( 'body' => 'Send the body as Content-Type: application/json.' ) ) );
				}
				if ( ! isset( $body['product_id'] ) ) {
					return $reply( 422, array( 'errors' => array( 'product_id' => 'Required: the product_id of a product the API lists.' ) ) );
				}
				return $reply( 201, array_merge( $embed( 'e2e-created' ), array_intersect_key( $body, $embed( '' ) ) ) );
			}
			if ( 'PUT' === $method && '' !== $id ) {
				if ( str_ends_with( $id, '-readonly' ) ) {
					return $reply( 403, array( 'errors' => array( 'auth' => 'The user of this API key may not do this.' ) ) );
				}
				if ( ! $is_json() ) {
					return $reply( 415, array( 'errors' => array( 'body' => 'Send the body as Content-Type: application/json.' ) ) );
				}

				$puts   = get_option( 'arkid_e2e_puts' );
				$puts   = is_array( $puts ) ? $puts : array();
				$puts[] = array_merge( array( 'embed_id' => $id ), $body );
				update_option( 'arkid_e2e_puts', $puts, false );

				$refused = (int) get_option( 'arkid_e2e_put', 0 );
				if ( $refused >= 400 ) {
					return $reply( $refused, array( 'errors' => array( 'server' => 'Refused by the e2e stub.' ) ) );
				}

				$current = $embed( $id );
				if ( ! $current['can_edit'] ) {
					return $reply( 403, array( 'errors' => array( 'auth' => 'The user of this API key may not do this.' ) ) );
				}
				// What ARkid's own checks of a write say.
				$errors = array();
				$known  = array_column( $current['colors'], 'variant_id' );
				if ( isset( $body['variants'] ) && ( ! is_array( $body['variants'] ) || array() === $body['variants'] || array() !== array_diff( $body['variants'], $known ) ) ) {
					$errors['variants'] = 'Not a variant of the product.';
				}
				if ( ! $current['colors_editable'] ) {
					foreach ( array( 'color_a', 'color_b' ) as $field ) {
						if ( isset( $body[ $field ] ) ) {
							$errors[ $field ] = "Set by the product's skin.";
						}
					}
				}
				if ( isset( $body['environment'] ) && ( ! $current['environment_editable'] || ! in_array( $body['environment'], array( 'env9', 'env0' ), true ) ) ) {
					$errors['environment'] = $current['environment_editable'] ? 'One of env9, env0.' : "Set by the product's skin.";
				}
				if ( array() !== $errors ) {
					return $reply( 422, array( 'errors' => $errors ) );
				}

				$looks        = get_option( 'arkid_e2e_looks' );
				$looks        = is_array( $looks ) ? $looks : array();
				$looks[ $id ] = array_merge( is_array( $looks[ $id ] ?? null ) ? $looks[ $id ] : array(), array_intersect_key( $body, array_flip( array( 'color_a', 'color_b', 'environment', 'variants' ) ) ) );
				update_option( 'arkid_e2e_looks', $looks, false );

				return $reply( 200, $embed( $id ) );
			}

			$allow = '' === $id ? 'GET, HEAD, POST' : 'GET, HEAD, PUT';
			return $reply( 405, array( 'errors' => array( 'method' => 'Allowed: ' . $allow . '.' ) ), array( 'allow' => $allow ) );
		}

		if ( 'GET' !== $method ) {
			return $reply( 405, array( 'errors' => array( 'method' => 'Allowed: GET, HEAD.' ) ), array( 'allow' => 'GET, HEAD' ) );
		}
		if ( '' !== $id ) {
			return $reply( 404, array( 'errors' => array( $endpoint => 'Not found.' ) ) );
		}

		if ( 'product' === $endpoint ) {
			return $reply(
				200,
				array(
					'data' => array(
						array(
							'product_id'           => '761023ba-4d2e-11f1-fc62-e0c83dd5547a',
							'name'                 => 'E2E Product',
							'brand_name'           => 'ARkid',
							'type'                 => 'pdp',
							'image'                => home_url( '/wp-content/uploads/e2e-thumb.png' ),
							'variants'             => array(
								array(
									'variant_id' => '887054d4-4d59-11f1-45ee-903d874f4ba7',
									'name'       => 'Copper Terra',
									'rgb'        => '#b55f39',
								),
							),
							'colors_editable'      => true,
							'environment_editable' => true,
							'color_a'              => '#ffffff',
							'color_b'              => '#ededed',
							'environment'          => 'env9',
						),
					),
				)
			);
		}

		if ( 'environment' === $endpoint ) {
			return $reply(
				200,
				array(
					'data' => array(
						array(
							'environment' => 'env9',
							'name'        => 'Floor',
							'group'       => '3D Environments',
						),
						array(
							'environment' => 'env0',
							'name'        => 'None - Transparent Background',
							'group'       => 'No Environment',
						),
					),
				)
			);
		}

		// stats.
		if ( 'down' === get_option( 'arkid_e2e_stats' ) ) {
			return $reply( 503, array( 'errors' => array( 'server' => 'Unavailable.' ) ) );
		}
		if ( 'overview' === get_option( 'arkid_e2e_stats' ) ) {
			// The way ARkid's own answer is made: `days` is what was asked, one value
			// for each day, and the period before as long as the period.
			parse_str( (string) wp_parse_url( (string) $url, PHP_URL_QUERY ), $query );
			$days = in_array( (int) ( $query['days'] ?? 30 ), array( 7, 30, 90 ), true ) ? (int) $query['days'] : 30;
			$make = static function ( int $per_day, int $before_per_day ) use ( $days ): array {
				return array(
					'total'         => $per_day * $days,
					'before'        => $before_per_day * $days,
					'series'        => array_fill( 0, $days, $per_day ),
					'before_series' => array_fill( 0, $days, $before_per_day ),
				);
			};
			$dates = array();
			for ( $i = 0; $i < $days; $i++ ) {
				$dates[] = gmdate( 'Y-m-d', (int) strtotime( '2026-03-01 +' . $i . ' days' ) );
			}

			return $reply(
				200,
				array(
					'days'                    => $days,
					'dates'                   => $dates,
					'impressions'             => $make( 10, 5 ),
					'interactions'            => $make( 2, 0 ),
					'ar'                      => $make( 1, 2 ),
					'avg_interaction_seconds' => 72.4,
					'avg_ar_seconds'          => 45.0,
					'embeds'                  => array(
						array(
							'embed_id'     => 'e2e-viewer',
							'impressions'  => 10 * $days,
							'interactions' => 2 * $days,
						),
					),
					'unused_brands'           => array(
						array(
							'name'     => 'Acme & Sons',
							'logo'     => 'https://cloud.arkid.app/brands/acme.png',
							'products' => 4,
						),
						array(
							'name'     => 'Zeta',
							'logo'     => '',
							'products' => 1,
						),
					),
					'latest_products'         => array(
						array(
							'product_id' => '761023ba-4d2e-11f1-fc62-e0c83dd5547a',
							'name'       => 'E2E Product',
							'brand_name' => 'ARkid',
							'type'       => 'pdp',
							'image'      => 'https://cloud.arkid.app/covers/e2e-thumb.png',
							'created'    => '2026-03-01',
							'embedded'   => true,
						),
						array(
							'product_id' => '761023ba-4d2e-11f1-fc62-000000000002',
							'name'       => 'Experience Room',
							'brand_name' => 'Zeta',
							'type'       => 'exp',
							'image'      => 'https://cloud.arkid.app/covers/e2e-room.png',
							'created'    => '2026-03-02',
							'embedded'   => false,
						),
					),
				)
			);
		}

		$days = 7;
		return $reply(
			200,
			array(
				'days'                    => $days,
				'dates'                   => array( '2026-01-01', '2026-01-02', '2026-01-03', '2026-01-04', '2026-01-05', '2026-01-06', '2026-01-07' ),
				'impressions'             => array(
					'total'         => 70,
					'before'        => 35,
					'series'        => array( 10, 10, 10, 10, 10, 10, 10 ),
					'before_series' => array( 5, 5, 5, 5, 5, 5, 5 ),
				),
				'interactions'            => array(
					'total'         => 14,
					'before'        => 7,
					'series'        => array( 2, 2, 2, 2, 2, 2, 2 ),
					'before_series' => array( 1, 1, 1, 1, 1, 1, 1 ),
				),
				'ar'                      => array(
					'total'         => 7,
					'before'        => 0,
					'series'        => array( 1, 1, 1, 1, 1, 1, 1 ),
					'before_series' => array( 0, 0, 0, 0, 0, 0, 0 ),
				),
				'avg_interaction_seconds' => 12.5,
				'avg_ar_seconds'          => 30.0,
				'embeds'                  => array(
					array(
						'embed_id'     => 'e2e-viewer',
						'impressions'  => 70,
						'interactions' => 14,
					),
				),
				'unused_brands'           => array(),
				'latest_products'         => array(),
			)
		);
	},
	10,
	3
);
