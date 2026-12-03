<?php
/**
 * Plugin Name: ARkid store-assets API stub
 *
 * Answers the ARkid catalogue API from a recorded payload, so the WordPress.org
 * screenshots show real viewers without needing an API key.
 *
 * Unlike tests/e2e/mu-plugins/arkid-e2e-api-stub.php this serves SEVERAL
 * viewers, and with their real names, covers and embed URLs: the e2e stub
 * exists to keep a test suite offline, this one exists to make a picture
 * look like a real catalogue. It answers by method AND path, as ARkid's Ecom
 * API does, so a write is never mistaken for the list of viewers:
 *
 *   GET  /embed, /embed/{id}, /product, /product/{id}, /environment, /stats
 *   POST /embed         201, the viewer the body describes (nothing is kept)
 *   PUT  /embed/{id}    200, the viewer with the body applied (nothing is kept)
 *   anything else       405 with an `Allow` header
 *
 * Nothing a write sends is kept, on purpose: the next read is the recording
 * again, which is what a picture of a catalogue wants.
 *
 * The statistics are made up on the spot and the same every day: a trend that
 * climbs a little with a dip at weekends, for the 7, 30 or 90 days that were
 * asked, ending yesterday, with the period before as long as the period. Each
 * viewer's share of it follows its own view count in the recording, so the
 * busier viewers lead the "Top viewers" list.
 *
 * The payload is arkid-assets-api-stub.json, written next to this file by
 * tests/store-assets/global-setup.js from `apiPayload()` in
 * tests/store-assets/config.js: `{ "embeds": [], "products": [], "environments": [] }`.
 *
 * It has to live in WordPress rather than in Playwright: the calls it
 * intercepts are server-side `wp_remote_get()` requests, which page.route()
 * cannot see. Installed by tests/store-assets/global-setup.js, removed by
 * tests/store-assets/global-teardown.js.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

add_filter(
	'pre_http_request',
	static function ( $preempt, $args, $url ) {
		if ( 'catalogue.arkid.app' !== wp_parse_url( (string) $url, PHP_URL_HOST ) ) {
			return $preempt;
		}

		$raw  = file_get_contents( __DIR__ . '/arkid-assets-api-stub.json' );
		$data = is_string( $raw ) ? json_decode( $raw, true ) : null;
		if ( ! is_array( $data ) ) {
			return $preempt;
		}
		$embeds       = array_values( array_filter( (array) ( $data['embeds'] ?? array() ), 'is_array' ) );
		$products     = array_values( array_filter( (array) ( $data['products'] ?? array() ), 'is_array' ) );
		$environments = array_values( array_filter( (array) ( $data['environments'] ?? array() ), 'is_array' ) );

		$reply = static function ( int $status, array $body, array $headers = array() ): array {
			return array(
				'headers'  => $headers,
				'body'     => (string) wp_json_encode( $body ),
				'response' => array(
					'code'    => $status,
					'message' => get_status_header_desc( $status ),
				),
				'cookies'  => array(),
				'filename' => null,
			);
		};

		$method = strtoupper( (string) ( $args['method'] ?? 'GET' ) );
		$path   = (string) wp_parse_url( (string) $url, PHP_URL_PATH );
		if ( 1 !== preg_match( '#^/api/ecom/(embed|product|environment|stats)(?:/([^/]+))?$#', $path, $found ) ) {
			return $reply( 404, array( 'errors' => array( 'path' => 'Not found.' ) ) );
		}
		$endpoint = $found[1];
		$id       = isset( $found[2] ) ? rawurldecode( $found[2] ) : '';

		$find = static function ( array $rows, string $key, string $value ): ?array {
			foreach ( $rows as $row ) {
				if ( ( $row[ $key ] ?? null ) === $value ) {
					return $row;
				}
			}
			return null;
		};

		// The body of a write, and what the viewer says of itself with it applied.
		$body  = json_decode( (string) ( $args['body'] ?? '' ), true );
		$body  = is_array( $body ) ? $body : array();
		$apply = static function ( array $embed ) use ( $body ): array {
			foreach ( array( 'color_a', 'color_b', 'environment' ) as $field ) {
				if ( isset( $body[ $field ] ) ) {
					$embed[ $field ] = $body[ $field ];
				}
			}
			if ( isset( $body['name'] ) ) {
				$embed['internal_note'] = $body['name'];
			}
			if ( isset( $body['variants'] ) && is_array( $body['variants'] ) ) {
				foreach ( (array) ( $embed['colors'] ?? array() ) as $i => $color ) {
					$embed['colors'][ $i ]['enabled'] = in_array( $color['variant_id'] ?? '', $body['variants'], true );
				}
				$embed['variants'] = $body['variants'];
			}
			return $embed;
		};

		if ( 'embed' === $endpoint ) {
			if ( 'GET' === $method ) {
				if ( '' === $id ) {
					return $reply( 200, array( 'data' => $embeds ) );
				}
				$embed = $find( $embeds, 'embed_id', $id );

				return null === $embed
					? $reply( 404, array( 'errors' => array( 'embed_id' => 'Not found.' ) ) )
					: $reply( 200, $embed );
			}
			if ( 'PUT' === $method && '' !== $id ) {
				$embed = $find( $embeds, 'embed_id', $id );

				return null === $embed
					? $reply( 404, array( 'errors' => array( 'embed_id' => 'Not found.' ) ) )
					: $reply( 200, $apply( $embed ) );
			}
			if ( 'POST' === $method && '' === $id ) {
				$product = $find( $products, 'product_id', (string) ( $body['product_id'] ?? '' ) );
				if ( null === $product ) {
					return $reply( 422, array( 'errors' => array( 'product_id' => 'Not a product the API lists for this organisation.' ) ) );
				}
				$made_id = 'stub-' . substr( md5( (string) $product['product_id'] ), 0, 12 );
				$colors  = array();
				foreach ( (array) ( $product['variants'] ?? array() ) as $variant ) {
					$colors[] = array_merge( (array) $variant, array( 'enabled' => true ) );
				}

				// `apply()` sets what the body says over the product's own look.
				return $reply(
					201,
					$apply(
						array(
							'embed_id'             => $made_id,
							'row_number'           => count( $embeds ) + 1,
							'product_id'           => $product['product_id'],
							'product_name'         => $product['name'] ?? '',
							'brand_name'           => $product['brand_name'] ?? '',
							'image'                => $product['image'] ?? '',
							'embed_url'            => 'https://catalogue.arkid.app/embed/' . $made_id . '?source=woocommerce',
							'embedder_url'         => '',
							'created'              => gmdate( 'Y-m-d H:i:s' ),
							'modified'             => gmdate( 'Y-m-d H:i:s' ),
							'edit_url'             => 'https://catalogue.arkid.app/configure/edit/' . $made_id,
							'analytics_url'        => 'https://catalogue.arkid.app/analytics/' . $made_id,
							'internal_note'        => '',
							'color_a'              => $product['color_a'] ?? '#ffffff',
							'color_b'              => $product['color_b'] ?? '#ededed',
							'environment'          => $product['environment'] ?? 'env9',
							'views'                => 0,
							'author_name'          => '',
							'type'                 => $product['type'] ?? 'pdp',
							'colors'               => $colors,
							'variants'             => array_column( $colors, 'variant_id' ),
							'can_edit'             => true,
							'colors_editable'      => $product['colors_editable'] ?? true,
							'environment_editable' => $product['environment_editable'] ?? true,
							'tags'                 => array(),
						)
					)
				);
			}

			$allow = '' === $id ? 'GET, HEAD, POST' : 'GET, HEAD, PUT';
			return $reply( 405, array( 'errors' => array( 'method' => 'Allowed: ' . $allow . '.' ) ), array( 'allow' => $allow ) );
		}

		if ( 'GET' !== $method ) {
			return $reply( 405, array( 'errors' => array( 'method' => 'Allowed: GET, HEAD.' ) ), array( 'allow' => 'GET, HEAD' ) );
		}
		if ( '' !== $id && 'product' !== $endpoint ) {
			return $reply( 404, array( 'errors' => array( $endpoint => 'Not found.' ) ) );
		}

		if ( 'product' === $endpoint ) {
			if ( '' === $id ) {
				return $reply( 200, array( 'data' => $products ) );
			}
			$product = $find( $products, 'product_id', $id );

			return null === $product
				? $reply( 404, array( 'errors' => array( 'product_id' => 'Not found.' ) ) )
				: $reply( 200, $product );
		}

		if ( 'environment' === $endpoint ) {
			return $reply( 200, array( 'data' => $environments ) );
		}

		parse_str( (string) wp_parse_url( (string) $url, PHP_URL_QUERY ), $query );
		$days = in_array( (int) ( $query['days'] ?? 30 ), array( 7, 30, 90 ), true ) ? (int) $query['days'] : 30;

		// One day of the trend, `$ago` days before today (1 is yesterday): a slow
		// climb, a good Wednesday and a quiet Sunday. It depends on the day alone,
		// never on the length of the period, so the 7 days are the last 7 of the 90.
		$weekday = array( 1 => -6, 2 => 2, 3 => 9, 4 => 7, 5 => 3, 6 => -9, 7 => -14 );
		$day     = static function ( int $ago, int $base, int $share ) use ( $weekday ): int {
			$impressions = intdiv( ( 400 - $ago ) * ( 100 + $weekday[ (int) gmdate( 'N', time() - $ago * DAY_IN_SECONDS ) ] ), 100 );
			return intdiv( $impressions * ( $base + ( $ago % $share ) ), 100 );
		};
		// Oldest first, the way ARkid lists them, for the period or the one before.
		$series = static function ( int $first_ago, int $base, int $share ) use ( $days, $day ): array {
			$values = array();
			for ( $ago = $first_ago + $days - 1; $ago >= $first_ago; $ago-- ) {
				$values[] = $day( $ago, $base, $share );
			}
			return $values;
		};
		$figures = static function ( int $base, int $share ) use ( $days, $series ): array {
			$now    = $series( 1, $base, $share );
			$before = $series( 1 + $days, $base, $share );

			return array(
				'total'         => array_sum( $now ),
				'before'        => array_sum( $before ),
				'series'        => $now,
				'before_series' => $before,
			);
		};
		// 100 is impressions themselves; the others are a share of them.
		$impressions  = $figures( 100, 1 );
		$interactions = $figures( 36, 5 );
		$ar           = $figures( 7, 3 );

		$dates = array();
		for ( $ago = $days; $ago >= 1; $ago-- ) {
			$dates[] = gmdate( 'Y-m-d', time() - $ago * DAY_IN_SECONDS );
		}

		// Each viewer has the share of the traffic its own view count has.
		$views = array_sum( array_map( static fn( array $embed ): int => (int) ( $embed['views'] ?? 0 ), $embeds ) );
		$rows  = array();
		foreach ( $embeds as $embed ) {
			$own = (int) ( $embed['views'] ?? 0 );
			if ( $own > 0 && $views > 0 ) {
				$rows[] = array(
					'embed_id'     => (string) $embed['embed_id'],
					'impressions'  => intdiv( $impressions['total'] * $own, $views ),
					'interactions' => intdiv( $interactions['total'] * $own, $views ),
				);
			}
		}

		// The newest products of the catalogue, from the products themselves.
		$viewed = array_column( $embeds, 'product_id' );
		$latest = array();
		foreach ( array_slice( $embeds, 0, 4 ) as $embed ) {
			$product = $find( $products, 'product_id', (string) ( $embed['product_id'] ?? '' ) );
			if ( null === $product ) {
				continue;
			}
			$latest[] = array(
				'product_id' => $product['product_id'],
				'name'       => $product['name'] ?? '',
				'brand_name' => $product['brand_name'] ?? '',
				'type'       => $product['type'] ?? 'pdp',
				'image'      => $product['image'] ?? '',
				'created'    => substr( (string) ( $embed['created'] ?? '' ), 0, 10 ),
				'embedded'   => in_array( $product['product_id'], $viewed, true ),
			);
		}

		return $reply(
			200,
			array(
				'days'                    => $days,
				'dates'                   => $dates,
				'impressions'             => $impressions,
				'interactions'            => $interactions,
				'ar'                      => $ar,
				'avg_interaction_seconds' => 38.4,
				'avg_ar_seconds'          => 27.0,
				'embeds'                  => $rows,
				// Brands the account has no viewer of. They carry no logo: a made-up brand
				// has none, and the screen then draws a circle with its initials.
				'unused_brands'           => array(
					array(
						'name'     => 'Acme Furniture',
						'logo'     => '',
						'products' => 12,
					),
					array(
						'name'     => 'Globex Outdoor',
						'logo'     => '',
						'products' => 5,
					),
				),
				'latest_products'         => $latest,
			)
		);
	},
	10,
	3
);
