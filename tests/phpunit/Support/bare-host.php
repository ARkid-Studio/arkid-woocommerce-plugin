<?php
/**
 * Run by BareHostTest with `php -n`: a PHP with no extension beyond its core, so
 * neither mbstring nor intl, which is what many WordPress hosts are. It scores
 * the matcher's vectors and prints one line of JSON: what this PHP has, how many
 * vectors it scored and which of them it got wrong.
 *
 * Not a test of its own: PHPUnit needs mbstring, so the part that must run without
 * it has to be a process of its own.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

use Arkid\CatalogueLink\Matching\Candidate;
use Arkid\CatalogueLink\Matching\NameMatcher;
use Arkid\CatalogueLink\Tests\Matching\Vectors;

define( 'ABSPATH', __DIR__ . '/' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- What the plugin's files check for.

spl_autoload_register(
	static function ( string $class_name ): void {
		$roots = array(
			'Arkid\\CatalogueLink\\Tests\\Matching\\' => dirname( __DIR__ ) . '/Matching/',
			'Arkid\\CatalogueLink\\'                  => dirname( __DIR__, 3 ) . '/includes/',
		);
		foreach ( $roots as $prefix => $directory ) {
			if ( str_starts_with( $class_name, $prefix ) ) {
				require $directory . str_replace( '\\', '/', substr( $class_name, strlen( $prefix ) ) ) . '.php';
				return;
			}
		}
	}
);

$checked = 0;
$wrong   = array();

foreach ( array( 'shopify-vectors', 'extra-vectors' ) as $file ) {
	foreach ( Vectors::section( 'similarity', $file ) as $vector ) {
		++$checked;
		$score = NameMatcher::similarity( (string) $vector['a'], (string) $vector['b'] );
		if ( abs( $score - (float) $vector['score'] ) > 1e-9 ) {
			$wrong[] = $vector['a'] . ' ~ ' . $vector['b'] . ': ' . $score . ' instead of ' . $vector['score'];
		}
	}

	$embeds = Vectors::embeds( $file );
	foreach ( Vectors::section( 'bestMatch', $file ) as $vector ) {
		++$checked;
		/** @var array<string, string> $target */
		$target = $vector['target'];
		$ranked = array_map( static fn( Candidate $candidate ): string => $candidate->id, NameMatcher::ranked( $target['title'], $target['vendor'], $embeds ) );
		if ( $ranked !== $vector['rankedIds'] ) {
			$wrong[] = $target['vendor'] . ' / ' . $target['title'] . ': ' . implode( ',', $ranked ) . ' instead of ' . implode( ',', $vector['rankedIds'] );
		}
	}
}

echo json_encode( // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode, WordPress.Security.EscapeOutput.OutputNotEscaped -- A line for the test that reads it, and WordPress is not loaded here.
	array(
		'mbstring' => function_exists( 'mb_strtolower' ),
		'intl'     => class_exists( 'Normalizer' ),
		'checked'  => $checked,
		'wrong'    => array_slice( $wrong, 0, 10 ),
	)
);
