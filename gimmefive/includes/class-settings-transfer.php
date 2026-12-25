<?php
/**
 * Copy settings between sites: download the Design, Alerts and Share settings as a JSON file, and load such a file.
 *
 * API keys, the Place ID, the Slack or webhook address, the logo, the Cloudflare setting and review data are never in the file.
 *
 * @package GimmeFive
 */

defined( 'ABSPATH' ) || exit;

class GimmeFive_Settings_Transfer {

	// Largest settings file accepted, in bytes.
	public const MAX_BYTES = 262144;

	// File format number, raised if the layout of the file ever changes.
	public const FORMAT = 1;

	// Settings that stay on this site and are never written to or read from the file.
	private const KEEP_LOCAL = array(
		GimmeFive_Options::OPT_ALERTS => array( 'chat_url', 'last_audit_at', 'last_weekly_at' ),
		GimmeFive_Options::OPT_GROWTH => array( 'gateway_logo_id', 'behind_cloudflare' ),
	);

	/**
	 * Register the download, upload and clear-log admin actions.
	 */
	public static function init(): void {
		add_action( 'admin_post_gimmefive_export_settings', array( __CLASS__, 'handle_export' ) );
		add_action( 'admin_post_gimmefive_import_settings', array( __CLASS__, 'handle_import' ) );
		add_action( 'admin_post_gimmefive_clear_sync_log', array( __CLASS__, 'handle_clear_sync_log' ) );
	}

	/**
	 * The option groups that travel in the file, with the settings key used in the file.
	 *
	 * @return array<string, string>
	 */
	private static function groups(): array {
		return array(
			'design' => GimmeFive_Options::OPT_DESIGN,
			'alerts' => GimmeFive_Options::OPT_ALERTS,
			'growth' => GimmeFive_Options::OPT_GROWTH,
		);
	}

	/**
	 * Stop unless the current user may change settings. Each handler checks its own form nonce right after this.
	 */
	private static function require_admin(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized request.', 'gimmefive' ) );
		}
	}

	/**
	 * Send the settings file as a download.
	 */
	public static function handle_export(): void {
		self::require_admin();
		check_admin_referer( 'gimmefive_export_settings' );

		$data = array(
			'plugin'   => 'gimmefive',
			'format'   => self::FORMAT,
			'version'  => GIMMEFIVE_VERSION,
			'exported' => gmdate( 'c' ),
			'settings' => array(),
		);
		foreach ( self::groups() as $key => $option ) {
			$values = GimmeFive_Options::get_group( $option );
			// Leave out what belongs to this site only.
			foreach ( self::KEEP_LOCAL[ $option ] ?? array() as $local_key ) {
				unset( $values[ $local_key ] );
			}
			$data['settings'][ $key ] = $values;
		}

		GimmeFive_Admin::clean_output_buffers();
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="gimmefive-settings-' . gmdate( 'Y-m-d' ) . '.json"' );
		echo wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}

	/**
	 * Read an uploaded settings file and save each group through the plugin's own cleaning functions.
	 */
	public static function handle_import(): void {
		self::require_admin();
		check_admin_referer( 'gimmefive_import_settings' );

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$file = isset( $_FILES['gimmefive_settings_file'] ) && is_array( $_FILES['gimmefive_settings_file'] ) ? $_FILES['gimmefive_settings_file'] : array();
		$tmp  = (string) ( $file['tmp_name'] ?? '' );
		if ( UPLOAD_ERR_OK !== (int) ( $file['error'] ?? UPLOAD_ERR_NO_FILE ) || '' === $tmp || ! is_uploaded_file( $tmp ) ) {
			GimmeFive_Admin::redirect_with_notice( 'connection', 'error', __( 'Choose a GimmeFive settings file first.', 'gimmefive' ) );
		}
		if ( (int) ( $file['size'] ?? 0 ) > self::MAX_BYTES ) {
			GimmeFive_Admin::redirect_with_notice( 'connection', 'error', __( 'That file is too large to be a GimmeFive settings file.', 'gimmefive' ) );
		}

		$raw  = (string) file_get_contents( $tmp ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$data = json_decode( $raw, true );
		if ( ! is_array( $data ) || 'gimmefive' !== ( $data['plugin'] ?? '' ) || ! is_array( $data['settings'] ?? null ) ) {
			GimmeFive_Admin::redirect_with_notice( 'connection', 'error', __( 'That file is not a GimmeFive settings file.', 'gimmefive' ) );
		}
		if ( (int) ( $data['format'] ?? 0 ) > self::FORMAT ) {
			GimmeFive_Admin::redirect_with_notice( 'connection', 'error', __( 'That file comes from a newer GimmeFive. Update this site first.', 'gimmefive' ) );
		}

		$loaded = array();
		foreach ( self::groups() as $key => $option ) {
			if ( ! isset( $data['settings'][ $key ] ) || ! is_array( $data['settings'][ $key ] ) ) {
				continue;
			}
			$current  = GimmeFive_Options::get_group( $option );
			$incoming = array_intersect_key( $data['settings'][ $key ], $current );
			// Every setting holds one value, so lists or objects from a broken file are left out instead of saving "Array".
			$incoming = array_filter(
				$incoming,
				static function ( $value ): bool {
					return null === $value || is_scalar( $value );
				}
			);
			// Settings that stay on this site keep their current value.
			foreach ( self::KEEP_LOCAL[ $option ] ?? array() as $local_key ) {
				unset( $incoming[ $local_key ] );
			}
			// Start from this site's values, so anything missing from the file stays as it is.
			$input = array_merge( $current, $incoming );
			if ( GimmeFive_Options::OPT_DESIGN === $option ) {
				$clean = GimmeFive_Options::sanitize_design( $input );
			} elseif ( GimmeFive_Options::OPT_ALERTS === $option ) {
				$clean = GimmeFive_Options::sanitize_alerts( $input );
				// The webhook address is never in the file, so the cleaned copy keeps this site's own.
				$clean['chat_url'] = (string) ( $current['chat_url'] ?? '' );
			} else {
				$clean = GimmeFive_Options::sanitize_growth( $input );
			}
			GimmeFive_Options::update_group( $option, $clean );
			$loaded[] = $key;
		}

		if ( empty( $loaded ) ) {
			GimmeFive_Admin::redirect_with_notice( 'connection', 'error', __( 'The file had no settings to load.', 'gimmefive' ) );
		}

		// Weekly summary time and gateway address may have changed.
		GimmeFive_Alerts::reschedule_weekly_cron();
		update_option( 'gimmefive_flush_rewrites', 1, false );

		// The gateway slug may have been renamed because a page already uses it; say so now.
		$slug_notice = get_transient( 'gimmefive_slug_notice' );
		if ( is_string( $slug_notice ) && '' !== $slug_notice ) {
			delete_transient( 'gimmefive_slug_notice' );
			GimmeFive_Admin::redirect_with_notice( 'connection', 'warning', __( 'Settings loaded. Check the Design, Alerts and Share tabs, then save any tab you change.', 'gimmefive' ) . ' ' . $slug_notice );
		}

		GimmeFive_Admin::redirect_with_notice( 'connection', 'success', __( 'Settings loaded. Check the Design, Alerts and Share tabs, then save any tab you change.', 'gimmefive' ) );
	}

	/**
	 * Empty the sync log from the Business tab.
	 */
	public static function handle_clear_sync_log(): void {
		self::require_admin();
		check_admin_referer( 'gimmefive_clear_sync_log' );
		GimmeFive_Sync_Log::clear();
		GimmeFive_Admin::redirect_with_notice( 'connection', 'success', __( 'Sync log cleared.', 'gimmefive' ) );
	}
}
