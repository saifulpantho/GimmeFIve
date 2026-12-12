<?php
/**
 * Updates GimmeFive from GitHub releases (not used on WordPress.org builds).
 *
 * To remove this feature, delete this file. Nothing else needs to change.
 *
 * @package GimmeFive
 */

defined( 'ABSPATH' ) || exit;

final class GimmeFive_Updater {

	// GitHub repository that publishes the release zips (exact casing, as GitHub returns it in download links).
	const REPO = 'saifulpantho/GimmeFIve';

	// Plugin file path as WordPress knows it.
	const PLUGIN = 'gimmefive/gimmefive.php';

	// Cache key for the latest release data.
	const CACHE_KEY = 'gimmefive_latest_release';

	/**
	 * Register the update hooks.
	 */
	public static function init(): void {
		// Let a site owner switch the updater off in wp-config.php or with a filter.
		if ( defined( 'GIMMEFIVE_DISABLE_UPDATER' ) && GIMMEFIVE_DISABLE_UPDATER ) {
			return;
		}
		if ( ! apply_filters( 'gimmefive_updates_enabled', true ) ) {
			return;
		}
		add_filter( 'pre_set_site_transient_update_plugins', array( __CLASS__, 'inject_update' ) );
		add_filter( 'plugins_api', array( __CLASS__, 'plugin_info' ), 10, 3 );
	}

	/**
	 * Turn a GitHub release into the small array we need, or null if it is not usable.
	 */
	public static function parse_release( $release ): ?array {
		if ( ! is_array( $release ) || ! empty( $release['draft'] ) || ! empty( $release['prerelease'] ) ) {
			return null;
		}
		$tag     = isset( $release['tag_name'] ) ? (string) $release['tag_name'] : '';
		$version = ltrim( $tag, 'vV' );
		if ( '' === $version || ! preg_match( '/^\d+(\.\d+)*([-.][0-9A-Za-z.]+)?$/', $version ) ) {
			return null;
		}
		// Only accept our own release zip, hosted in our own repository (GitHub paths ignore case, so compare without case).
		$prefix  = 'https://github.com/' . self::REPO . '/releases/download/';
		$package = '';
		foreach ( (array) ( $release['assets'] ?? array() ) as $asset ) {
			$name = isset( $asset['name'] ) ? (string) $asset['name'] : '';
			$url  = isset( $asset['browser_download_url'] ) ? (string) $asset['browser_download_url'] : '';
			if ( preg_match( '/^gimmefive-v[0-9A-Za-z.\-]+\.zip$/', $name ) && 0 === stripos( $url, $prefix ) ) {
				$package = $url;
				break;
			}
		}
		if ( '' === $package ) {
			return null;
		}
		return array(
			'version' => $version,
			'package' => $package,
			'url'     => 'https://github.com/' . self::REPO . '/releases/tag/' . rawurlencode( $tag ),
			'notes'   => isset( $release['body'] ) ? (string) $release['body'] : '',
		);
	}

	/**
	 * Get the latest published release, cached so GitHub is not asked on every page load.
	 */
	public static function latest(): ?array {
		$cached = get_transient( self::CACHE_KEY );
		if ( is_array( $cached ) ) {
			return $cached['release'];
		}
		$response = wp_remote_get(
			'https://api.github.com/repos/' . self::REPO . '/releases/latest',
			array(
				'timeout' => 8,
				'headers' => array(
					'Accept'     => 'application/vnd.github+json',
					'User-Agent' => 'GimmeFive/' . GIMMEFIVE_VERSION,
				),
			)
		);
		$release = null;
		$ok      = ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response );
		if ( $ok ) {
			$release = self::parse_release( json_decode( wp_remote_retrieve_body( $response ), true ) );
		}
		// Remember the answer (good or failed) for 1 hour so GitHub is asked at most once an hour.
		set_transient( self::CACHE_KEY, array( 'release' => $release ), HOUR_IN_SECONDS );
		return $release;
	}

	/**
	 * Tell WordPress an update exists when the GitHub release is newer than the installed version.
	 */
	public static function inject_update( $transient ) {
		if ( ! is_object( $transient ) ) {
			return $transient;
		}
		$release = self::latest();
		if ( ! $release || ! version_compare( $release['version'], GIMMEFIVE_VERSION, '>' ) ) {
			return $transient;
		}
		$transient->response[ self::PLUGIN ] = (object) array(
			'id'          => 'github.com/' . self::REPO,
			'slug'        => 'gimmefive',
			'plugin'      => self::PLUGIN,
			'new_version' => $release['version'],
			'url'         => $release['url'],
			'package'     => $release['package'],
		);
		return $transient;
	}

	/**
	 * Fill the "View details" popup on the Plugins screen with the release notes.
	 */
	public static function plugin_info( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || ! is_object( $args ) || 'gimmefive' !== ( $args->slug ?? '' ) ) {
			return $result;
		}
		$release = self::latest();
		if ( ! $release ) {
			return $result;
		}
		return (object) array(
			'name'          => 'GimmeFive',
			'slug'          => 'gimmefive',
			'version'       => $release['version'],
			'author'        => 'Saiful Pantho',
			'homepage'      => 'https://github.com/' . self::REPO,
			'download_link' => $release['package'],
			'sections'      => array(
				'description' => wp_kses_post( wpautop( esc_html( $release['notes'] ) ) ),
			),
		);
	}
}
