<?php
/**
 * The template of the translations, held to the strings the PHP code translates.
 *
 * `wp i18n make-pot` reads the code with its own parser, and a version of it can
 * pass over a call without a word: 2.6 did so for a `_n()` that had
 * `count( $x ?? array() )` among its arguments, so the string was in no template
 * and no language could translate it. The Translations job of CI compares the
 * languages with the template, so it cannot see a string the template lacks. This
 * reads the same code with PHP's own tokenizer, which does not change with a
 * version of wp-cli, and fails until the committed template has every string.
 *
 * It also holds a `translators:` comment to the places every version of wp-cli
 * reads it from. 2.6 takes it from above the `?` or the `:` of a ternary, and 3.1
 * does not, so a template made with the newer one would lose the note.
 *
 * @package Arkid\CatalogueLink
 */

declare( strict_types = 1 );

namespace Arkid\CatalogueLink\Tests;

use PHPUnit\Framework\TestCase;

final class TranslationTemplateTest extends TestCase {

	/**
	 * The translation functions and which of their arguments are text to translate
	 * (the singular, and the plural of the `_n` family).
	 */
	private const FUNCTIONS = array(
		'__'         => array( 0 ),
		'_e'         => array( 0 ),
		'esc_html__' => array( 0 ),
		'esc_attr__' => array( 0 ),
		'esc_html_e' => array( 0 ),
		'esc_attr_e' => array( 0 ),
		'_x'         => array( 0 ),
		'_ex'        => array( 0 ),
		'esc_html_x' => array( 0 ),
		'esc_attr_x' => array( 0 ),
		'_n'         => array( 0, 1 ),
		'_nx'        => array( 0, 1 ),
		'_n_noop'    => array( 0, 1 ),
		'_nx_noop'   => array( 0, 1 ),
	);

	public function test_every_string_the_php_translates_is_in_the_template(): void {
		$in_code = $this->strings_of_the_code();
		$in_pot  = $this->strings_of_the_template();

		$this->assertGreaterThan( 100, count( $in_code ), 'The scan found next to no strings: it is broken.' );
		$this->assertSame(
			array(),
			array_values( array_diff( array_keys( $in_code ), $in_pot ) ),
			'These strings are translated in the code and are not in languages/arkid-catalogue-link.pot, so no language can translate them. Run npm run build, npm run makepot and npm run i18n:sync, and translate them. If makepot does not list them, it did not see the call: see how the call is written.'
		);
	}

	public function test_no_translators_comment_sits_above_the_branch_of_a_ternary(): void {
		$root  = dirname( __DIR__, 2 );
		$files = $this->plugin_files();
		$found = array();
		foreach ( $files as $path ) {
			foreach ( $this->notes_above_a_ternary_branch( $this->read( $path ) ) as $line ) {
				$found[] = substr( $path, strlen( $root ) + 1 ) . ':' . $line;
			}
		}

		$this->assertGreaterThan( 10, count( $files ), 'The scan found next to no files: it is broken.' );
		$this->assertSame(
			array(),
			$found,
			'wp-cli 3 does not read a translators: comment from above a ? or a : and drops the note from the template. Put the comment on the line above the __() call, as an if with a return for each branch.'
		);
	}

	/**
	 * Every literal text of a translation call in the plugin's PHP, with a file that has it.
	 *
	 * @return array<string, string>
	 */
	private function strings_of_the_code(): array {
		$root  = dirname( __DIR__, 2 );
		$found = array();
		foreach ( $this->plugin_files() as $path ) {
			foreach ( $this->literals_of( $this->read( $path ) ) as $text ) {
				$found[ $text ] = substr( $path, strlen( $root ) + 1 );
			}
		}

		return $found;
	}

	/**
	 * The PHP files of the plugin that WordPress loads.
	 *
	 * @return array<int, string>
	 */
	private function plugin_files(): array {
		$root  = dirname( __DIR__, 2 );
		$files = array( $root . '/arkid-catalogue-link.php', $root . '/uninstall.php' );
		$tree  = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $root . '/includes', \FilesystemIterator::SKIP_DOTS ) );
		foreach ( $tree as $file ) {
			if ( $file instanceof \SplFileInfo && 'php' === $file->getExtension() ) {
				$files[] = $file->getPathname();
			}
		}

		return $files;
	}

	/**
	 * The lines of the `translators:` comments that are followed by a `?` or a `:`.
	 *
	 * @return array<int, int>
	 */
	private function notes_above_a_ternary_branch( string $code ): array {
		$tokens = token_get_all( $code );
		$found  = array();

		foreach ( $tokens as $at => $token ) {
			if ( ! is_array( $token ) || T_COMMENT !== $token[0] || 1 !== preg_match( '/^\/\*\s*translators:/i', $token[1] ) ) {
				continue;
			}
			$next = $this->neighbour( $tokens, $at, 1 );
			if ( null !== $next && in_array( $tokens[ $next ], array( '?', ':' ), true ) ) {
				$found[] = $token[2];
			}
		}

		return $found;
	}

	/**
	 * @return array<int, string>
	 */
	private function literals_of( string $code ): array {
		$tokens = token_get_all( $code );
		$count  = count( $tokens );
		$found  = array();

		for ( $at = 0; $at < $count; $at++ ) {
			$token = $tokens[ $at ];
			if ( ! is_array( $token ) || T_STRING !== $token[0] || ! isset( self::FUNCTIONS[ $token[1] ] ) ) {
				continue;
			}
			// A method or a function of the same name is not the translation function.
			$before = $this->neighbour( $tokens, $at, -1 );
			if ( null !== $before && is_array( $tokens[ $before ] ) && in_array( $tokens[ $before ][0], array( T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW ), true ) ) {
				continue;
			}
			$open = $this->neighbour( $tokens, $at, 1 );
			if ( null === $open || '(' !== $tokens[ $open ] ) {
				continue;
			}

			$arguments = $this->arguments( $tokens, $open );
			foreach ( self::FUNCTIONS[ $token[1] ] as $position ) {
				$argument = $arguments[ $position ] ?? array();
				if ( 1 === count( $argument ) && is_array( $argument[0] ) && T_CONSTANT_ENCAPSED_STRING === $argument[0][0] ) {
					$found[] = $this->unquote( $argument[0][1] );
				}
			}
		}

		return $found;
	}

	/**
	 * The tokens of each argument of the call that opens at `$open`, without white space and comments.
	 *
	 * @param array<int, array{int, string, int}|string> $tokens
	 * @return array<int, array<int, array{int, string, int}|string>>
	 */
	private function arguments( array $tokens, int $open ): array {
		$arguments = array();
		$current   = array();
		$depth     = 0;

		for ( $at = $open, $count = count( $tokens ); $at < $count; $at++ ) {
			$token = $tokens[ $at ];
			$text  = is_array( $token ) ? $token[1] : $token;

			if ( '(' === $text || '[' === $text ) {
				++$depth;
				if ( 1 === $depth ) {
					continue;
				}
			} elseif ( ')' === $text || ']' === $text ) {
				--$depth;
				if ( 0 === $depth ) {
					$arguments[] = $current;
					break;
				}
			} elseif ( ',' === $text && 1 === $depth ) {
				$arguments[] = $current;
				$current     = array();
				continue;
			}

			if ( is_array( $token ) && in_array( $token[0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ) ) {
				continue;
			}
			$current[] = $token;
		}

		return $arguments;
	}

	/**
	 * The index of the next token that is not white space or a comment, before or after `$from`.
	 *
	 * @param array<int, array{int, string, int}|string> $tokens
	 */
	private function neighbour( array $tokens, int $from, int $step ): ?int {
		for ( $at = $from + $step; isset( $tokens[ $at ] ); $at += $step ) {
			$token = $tokens[ $at ];
			if ( ! is_array( $token ) || ! in_array( $token[0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ) ) {
				return $at;
			}
		}

		return null;
	}

	/**
	 * The text of a string literal of PHP.
	 */
	private function unquote( string $literal ): string {
		$body = substr( $literal, 1, -1 );

		return "'" === $literal[0]
			? str_replace( array( "\\'", '\\\\' ), array( "'", '\\' ), $body )
			: stripcslashes( $body );
	}

	/**
	 * Every msgid and msgid_plural of the committed template.
	 *
	 * @return array<int, string>
	 */
	private function strings_of_the_template(): array {
		$found = array();
		$text  = null;

		foreach ( explode( "\n", $this->read( dirname( __DIR__, 2 ) . '/languages/arkid-catalogue-link.pot' ) ) as $line ) {
			if ( 1 === preg_match( '/^msgid(?:_plural)?\s+"(.*)"$/', $line, $match ) ) {
				if ( null !== $text ) {
					$found[] = $text;
				}
				$text = stripcslashes( $match[1] );
			} elseif ( null !== $text && 1 === preg_match( '/^"(.*)"$/', $line, $match ) ) {
				$text .= stripcslashes( $match[1] );
			} elseif ( null !== $text ) {
				$found[] = $text;
				$text    = null;
			}
		}

		return $found;
	}

	private function read( string $path ): string {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- The plugin's own files.
		$text = file_get_contents( $path );
		$this->assertIsString( $text, "$path cannot be read." );

		return $text;
	}
}
