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
 * It also keeps Action Scheduler's own background runner from taking a queued
 * job. A job that is queued is run by the spec, with `wp action-scheduler run`,
 * after the spec has looked at the queue and at the record. The runner would
 * take it a second after the save, so a spec that looks a moment late finds no
 * job and an empty queue, or a write it did not expect. Nothing that goes to
 * ARkid is changed by this.
 *
 * Under wp-cli, where the specs read the address of a product (`wp post url`) and
 * run the queued page address jobs, the shop is at a name of its own. The site is
 * at localhost:8888, whose address the plugin never sends, so the job would send
 * nothing, and the spec and the job still agree on the address.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

add_filter( 'action_scheduler_allow_async_request_runner', '__return_false' );

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	add_filter(
		'home_url',
		static fn( $url ) => is_string( $url ) ? preg_replace( '~^https?://[^/]+~', 'https://shop.example', $url ) : $url
	);
}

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
