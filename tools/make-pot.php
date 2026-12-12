<?php
/**
 * Build gimmefive/languages/gimmefive.pot from the plugin's PHP and JS files.
 *
 * Run from the repository root:  php tools/make-pot.php
 * Needs only PHP 8 (no WP-CLI). Lives outside the upload folder, so it is never shipped.
 *
 * @package GimmeFive
 */

// Folders and files.
$root   = dirname( __DIR__ ) . '/gimmefive';
$out    = $root . '/languages/gimmefive.pot';
$domain = 'gimmefive';

// Translation functions: name => positions of [single, plural, context, domain] (null when not used).
$functions = array(
	'__'           => array( 0, null, null, 1 ),
	'_e'           => array( 0, null, null, 1 ),
	'esc_html__'   => array( 0, null, null, 1 ),
	'esc_html_e'   => array( 0, null, null, 1 ),
	'esc_attr__'   => array( 0, null, null, 1 ),
	'esc_attr_e'   => array( 0, null, null, 1 ),
	'_x'           => array( 0, null, 1, 2 ),
	'_ex'          => array( 0, null, 1, 2 ),
	'esc_html_x'   => array( 0, null, 1, 2 ),
	'esc_attr_x'   => array( 0, null, 1, 2 ),
	'_n'           => array( 0, 1, null, 3 ),
	'_nx'          => array( 0, 1, 3, 4 ),
	'_n_noop'      => array( 0, 1, null, 2 ),
	'_nx_noop'     => array( 0, 1, 2, 3 ),
);

$entries = array();

// Add one string to the list, keeping every place it is used and any translators comment.
$add = static function ( array $e, string $ref, string $comment ) use ( &$entries ): void {
	$key = ( $e['context'] ?? '' ) . "\x04" . $e['single'];
	if ( ! isset( $entries[ $key ] ) ) {
		$entries[ $key ] = $e + array( 'refs' => array(), 'comments' => array() );
	}
	$entries[ $key ]['refs'][] = $ref;
	if ( '' !== $comment && ! in_array( $comment, $entries[ $key ]['comments'], true ) ) {
		$entries[ $key ]['comments'][] = $comment;
	}
};

$files = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ) );
foreach ( $files as $file ) {
	$path = $file->getPathname();
	$rel  = substr( $path, strlen( $root ) + 1 );
	$ext  = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );

	// PHP: read the tokens, find translation calls with plain string arguments.
	if ( 'php' === $ext ) {
		$tokens  = token_get_all( (string) file_get_contents( $path ) );
		$count   = count( $tokens );
		$comment = '';
		for ( $i = 0; $i < $count; $i++ ) {
			$t = $tokens[ $i ];
			// Remember the last "translators:" comment so it can go with the next string.
			if ( is_array( $t ) && in_array( $t[0], array( T_COMMENT, T_DOC_COMMENT ), true ) ) {
				if ( preg_match( '/translators:\s*(.+?)\s*(\*\/)?$/s', $t[1], $m ) ) {
					$comment = 'translators: ' . trim( preg_replace( '/\s*\n\s*\*?\s*/', ' ', $m[1] ) );
				}
				continue;
			}
			if ( ! is_array( $t ) || T_STRING !== $t[0] || ! isset( $functions[ $t[1] ] ) ) {
				continue;
			}
			// Skip method calls and function definitions with the same name.
			$prev = $i - 1;
			while ( $prev >= 0 && is_array( $tokens[ $prev ] ) && T_WHITESPACE === $tokens[ $prev ][0] ) {
				$prev--;
			}
			if ( $prev >= 0 && is_array( $tokens[ $prev ] ) && in_array( $tokens[ $prev ][0], array( T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION ), true ) ) {
				continue;
			}
			$line = $t[2];
			$spec = $functions[ $t[1] ];
			// Collect the arguments: plain strings, or null for anything else.
			$args  = array();
			$depth = 0;
			$cur   = null;
			$plain = true;
			for ( $j = $i + 1; $j < $count; $j++ ) {
				$tk = $tokens[ $j ];
				if ( '(' === $tk || '[' === $tk ) {
					if ( 0 === $depth && '(' === $tk ) {
						$depth = 1;
						continue;
					}
					$depth++;
					$plain = false;
					continue;
				}
				if ( ')' === $tk || ']' === $tk ) {
					$depth--;
					if ( 0 === $depth ) {
						$args[] = $plain ? $cur : null;
						break;
					}
					continue;
				}
				if ( 1 === $depth && ',' === $tk ) {
					$args[] = $plain ? $cur : null;
					$cur    = null;
					$plain  = true;
					continue;
				}
				if ( is_array( $tk ) && T_WHITESPACE === $tk[0] ) {
					continue;
				}
				if ( 1 === $depth && is_array( $tk ) && T_CONSTANT_ENCAPSED_STRING === $tk[0] && null === $cur ) {
					$cur = stripcslashes( substr( $tk[1], 1, -1 ) );
					if ( "'" === $tk[1][0] ) {
						$cur = str_replace( array( "\\'", '\\\\' ), array( "'", '\\' ), substr( $tk[1], 1, -1 ) );
					}
					continue;
				}
				$plain = false;
			}
			$single = $args[ $spec[0] ] ?? null;
			$dom    = $args[ $spec[3] ] ?? null;
			if ( null === $single || $domain !== $dom ) {
				$comment = '';
				continue;
			}
			$add(
				array(
					'single'  => $single,
					'plural'  => null !== $spec[1] ? ( $args[ $spec[1] ] ?? null ) : null,
					'context' => null !== $spec[2] ? ( $args[ $spec[2] ] ?? null ) : null,
				),
				$rel . ':' . $line,
				$comment
			);
			$comment = '';
		}
	}

	// JS: __( 'text', 'gimmefive' ) calls in the block editor script.
	if ( 'js' === $ext ) {
		$src = (string) file_get_contents( $path );
		if ( preg_match_all( "/\\b__\\(\\s*'((?:[^'\\\\]|\\\\.)*)'\\s*,\\s*'gimmefive'\\s*\\)/", $src, $m, PREG_OFFSET_CAPTURE ) ) {
			foreach ( $m[1] as $hit ) {
				$line = substr_count( substr( $src, 0, $hit[1] ), "\n" ) + 1;
				$add( array( 'single' => stripcslashes( $hit[0] ), 'plural' => null, 'context' => null ), $rel . ':' . $line, '' );
			}
		}
	}
}

// Turn a string into a quoted .pot value.
$quote = static function ( string $s ): string {
	return '"' . addcslashes( $s, "\"\\\n\t" ) . '"';
};

// Read the version from the plugin header for the file's header.
$version = preg_match( '/^\s*\*\s*Version:\s*(\S+)/m', (string) file_get_contents( $root . '/gimmefive.php' ), $vm ) ? $vm[1] : '';

$pot  = "# Copyright (C) Saiful Pantho\n# This file is distributed under the GPL-2.0-or-later.\n";
$pot .= "msgid \"\"\nmsgstr \"\"\n";
$pot .= '"Project-Id-Version: GimmeFive ' . $version . "\\n\"\n";
$pot .= "\"MIME-Version: 1.0\\n\"\n\"Content-Type: text/plain; charset=UTF-8\\n\"\n\"Content-Transfer-Encoding: 8bit\\n\"\n";
$pot .= "\"X-Domain: gimmefive\\n\"\n\n";

foreach ( $entries as $e ) {
	foreach ( $e['comments'] as $c ) {
		$pot .= '#. ' . $c . "\n";
	}
	$pot .= '#: ' . implode( ' ', array_slice( array_unique( $e['refs'] ), 0, 8 ) ) . "\n";
	if ( str_contains( $e['single'], '%' ) ) {
		$pot .= "#, php-format\n";
	}
	if ( null !== $e['context'] ) {
		$pot .= 'msgctxt ' . $quote( $e['context'] ) . "\n";
	}
	$pot .= 'msgid ' . $quote( $e['single'] ) . "\n";
	if ( null !== $e['plural'] ) {
		$pot .= 'msgid_plural ' . $quote( $e['plural'] ) . "\nmsgstr[0] \"\"\nmsgstr[1] \"\"\n\n";
	} else {
		$pot .= "msgstr \"\"\n\n";
	}
}

file_put_contents( $out, $pot );
echo 'Wrote ' . count( $entries ) . " strings to languages/gimmefive.pot\n";
