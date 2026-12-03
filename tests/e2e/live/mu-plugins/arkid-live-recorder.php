<?php
/**
 * Plugin Name: ARkid live recorder
 *
 * Writes down what the plugin sent to ARkid and what ARkid answered, WITHOUT
 * changing either. It is the opposite of the API stub the other specs install:
 * the requests still go out. Installed by tests/e2e/live/global-setup.js and
 * removed by tests/e2e/live/global-teardown.js.
 *
 * The record is the option `arkid_live_log`, oldest first. Each entry has the
 * method, path and query, what was sent as JSON, the status, and what came back
 * (only for a write: a list of viewers is long and says nothing here).
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

add_action(
	'http_api_debug',
	static function ( $response, $context, $class, $args, $url ): void {
		if ( ! is_string( $url ) || ! str_contains( $url, 'catalogue.arkid.app/api/' ) || is_wp_error( $response ) ) {
			return;
		}

		$method = strtoupper( is_string( $args['method'] ?? null ) ? $args['method'] : 'GET' );
		$log    = get_option( 'arkid_live_log', array() );
		$log    = is_array( $log ) ? $log : array();

		$log[] = array(
			'method' => $method,
			'path'   => (string) wp_parse_url( $url, PHP_URL_PATH ),
			'query'  => (string) wp_parse_url( $url, PHP_URL_QUERY ),
			'sent'   => is_string( $args['body'] ?? null ) ? json_decode( $args['body'], true ) : null,
			'status' => (int) wp_remote_retrieve_response_code( $response ),
			'body'   => 'GET' === $method ? null : json_decode( wp_remote_retrieve_body( $response ), true ),
		);

		update_option( 'arkid_live_log', array_slice( $log, -300 ), false );
	},
	10,
	5
);
