<?php
/**
 * Template overrides: finds the review card, summary bar and badge templates in the theme first, then in the plugin.
 *
 * @package GimmeFive
 */

defined( 'ABSPATH' ) || exit;

class GimmeFive_Templates {

	/**
	 * Template names that can be overridden; anything else is refused.
	 *
	 * @var array<int, string>
	 */
	public const NAMES = array( 'card', 'summary', 'badge' );

	/**
	 * Remember where each template was found during this page load, so the theme folders are only checked once.
	 *
	 * @var array<string, string>
	 */
	private static array $found = array();

	/**
	 * Find the file for one template: child theme, then parent theme (both in a gimmefive/ folder), then the plugin's templates/ folder.
	 *
	 * @param string $name Template name: card, summary or badge.
	 */
	public static function locate( string $name ): string {
		// Unknown names never load a file.
		if ( ! in_array( $name, self::NAMES, true ) ) {
			return '';
		}
		if ( isset( self::$found[ $name ] ) ) {
			return self::$found[ $name ];
		}

		// The plugin's own copy is the last fallback and always exists.
		$plugin_file = GIMMEFIVE_PLUGIN_DIR . 'templates/' . $name . '.php';
		$file        = $plugin_file;

		// A copy in the child theme wins over one in the parent theme.
		foreach ( array_unique( array( get_stylesheet_directory(), get_template_directory() ) ) as $theme_dir ) {
			$candidate = trailingslashit( $theme_dir ) . 'gimmefive/' . $name . '.php';
			if ( is_readable( $candidate ) ) {
				$file = $candidate;
				break;
			}
		}

		/**
		 * Change which file is used for a GimmeFive template (for example to load it from a site plugin).
		 *
		 * @param string $file        Full path of the template that will be used.
		 * @param string $name        Template name: card, summary or badge.
		 * @param string $plugin_file Full path of the plugin's own copy.
		 */
		$filtered = (string) apply_filters( 'gimmefive_template_path', $file, $name, $plugin_file );

		// A filtered path must be a readable .php file; otherwise the plugin's copy is used.
		if ( '.php' !== strtolower( substr( $filtered, -4 ) ) || ! is_readable( $filtered ) ) {
			$filtered = $plugin_file;
		}

		self::$found[ $name ] = $filtered;
		return $filtered;
	}

	/**
	 * Tell whether a template is coming from the theme or a filter instead of the plugin (shown on the Design tab).
	 *
	 * @param string $name Template name.
	 */
	public static function is_overridden( string $name ): bool {
		$file = self::locate( $name );
		return '' !== $file && wp_normalize_path( $file ) !== wp_normalize_path( GIMMEFIVE_PLUGIN_DIR . 'templates/' . $name . '.php' );
	}

	/**
	 * Run one template with its prepared values and return the HTML it prints.
	 *
	 * @param string               $name Template name: card, summary or badge.
	 * @param array<string, mixed> $gf   Prepared values the template reads from the $gf array.
	 */
	public static function render( string $name, array $gf ): string {
		$file = self::locate( $name );
		if ( '' === $file ) {
			return '';
		}
		ob_start();
		// The template only sees $gf, so it cannot overwrite the renderer's own variables.
		( static function ( string $gimmefive_template_file, array $gf ): void {
			include $gimmefive_template_file;
		} )( $file, $gf );
		return (string) ob_get_clean();
	}

	/**
	 * Forget the found files (used after a theme switch inside one request, and by tests).
	 */
	public static function reset(): void {
		self::$found = array();
	}
}
