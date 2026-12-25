<?php
/**
 * Safe uninstall handler for GimmeFive.
 *
 * Only deletes plugin data when the administrator has explicitly enabled
 * "Delete all plugin data on uninstall" in Connection & Sync settings.
 *
 * @package GimmeFive
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// Delete every regular file directly inside a folder; scandir is used because GLOB_BRACE is missing on musl.
if ( ! function_exists( 'gimmefive_delete_dir_files' ) ) {
	/**
	 * Delete the files inside one folder and return how many were removed.
	 *
	 * @param string $dir Absolute folder path.
	 */
	function gimmefive_delete_dir_files( string $dir ): int {
		// Nothing to do when the folder is missing or cannot be read.
		if ( ! is_dir( $dir ) ) {
			return 0;
		}
		$entries = @scandir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a folder PHP may not read is skipped quietly.
		if ( false === $entries ) {
			return 0;
		}

		$deleted = 0;
		// scandir returns "." and ".." too, so skip only those two; dotfiles are real files and are deleted.
		foreach ( array_diff( $entries, array( '.', '..' ) ) as $entry ) {
			$path = rtrim( $dir, '/' ) . '/' . $entry;
			if ( ! is_file( $path ) ) {
				continue;
			}
			wp_delete_file( $path );
			if ( ! is_file( $path ) ) {
				++$deleted;
			}
		}
		return $deleted;
	}
}

// Run the full cleanup for the current site; acts only when delete_on_uninstall is on for that site.
if ( ! function_exists( 'gimmefive_uninstall_site' ) ) {
	/**
	 * Remove every GimmeFive trace from the current site.
	 */
	function gimmefive_uninstall_site(): void {
		$connection = get_option( 'gimmefive_connection', array() );
		if ( ! is_array( $connection ) || empty( $connection['delete_on_uninstall'] ) ) {
			return;
		}

		// Clear any scheduled cron hooks and temporary locks.
		wp_clear_scheduled_hook( 'gimmefive_cron_sync' );
		wp_clear_scheduled_hook( 'gimmefive_cron_audit' );
		wp_clear_scheduled_hook( 'gimmefive_cron_weekly' );
		delete_transient( 'gimmefive_sync_lock' );
		// The per-user flag that hides the setup guide.
		delete_metadata( 'user', 0, 'gimmefive_setup_dismissed', '', true );

		// Delete all gimmefive_review posts (and any leftover legacy gr_review posts) in safe batches.
		$batch_size   = 100;
		$previous_ids = array();
		do {
			$review_ids = get_posts(
				array(
					'post_type'      => array( 'gimmefive_review', 'gr_review' ),
					// 'future' covers reviews an older version saved with a date ahead of today.
					'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future', 'trash' ),
					'posts_per_page' => $batch_size,
					'fields'         => 'ids',
					'no_found_rows'  => true,
				)
			);
			$deleted = 0;
			foreach ( $review_ids as $review_id ) {
				if ( wp_delete_post( (int) $review_id, true ) ) {
					++$deleted;
				}
			}
			// Loop guard: stop when a batch deleted nothing or the same ids came back.
			if ( 0 === $deleted || $review_ids === $previous_ids ) {
				break;
			}
			$previous_ids = $review_ids;
		} while ( count( $review_ids ) === $batch_size );

		// Delete the explicitly known plugin options.
		$option_keys = array(
			'gimmefive_connection',
			'gimmefive_summary',
			'gimmefive_design',
			'gimmefive_alerts',
			'gimmefive_growth',
			'gimmefive_flush_rewrites',
			'gimmefive_cpt_migrated',
			'gimmefive_removed',
			'gimmefive_gateway_hits',
			'gimmefive_hash_version',
			'gimmefive_hash_cursor',
			'gimmefive_verified_migrated',
			'gimmefive_history_resume',
			'gimmefive_sync_lock_opt',
			'gimmefive_summary_cache',
		);
		foreach ( $option_keys as $option_key ) {
			delete_option( $option_key );
		}

		// Catch any other gimmefive_ option and every gimmefive_ transient, using LIKE on the options table.
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- WordPress cannot delete options by name pattern.
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
				$wpdb->esc_like( 'gimmefive_' ) . '%'
			)
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- WordPress cannot delete options by name pattern.
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( '_transient_gimmefive_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_gimmefive_' ) . '%'
			)
		);

		// Remove the per-site import staging folder in the server's temp folder (same name as GimmeFive_Importer uses).
		$sys_tmp = function_exists( 'get_temp_dir' ) ? realpath( (string) get_temp_dir() ) : false;
		if ( $sys_tmp && function_exists( 'wp_hash' ) ) {
			$import_dir = rtrim( $sys_tmp, '/' ) . '/gimmefive-import-' . substr( wp_hash( 'gimmefive-import-dir' ), 0, 12 );
			if ( is_dir( $import_dir ) ) {
				gimmefive_delete_dir_files( $import_dir );
				@rmdir( $import_dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- removed only when empty.
			}
		}

		// Remove locally cached reviewer avatars and temporary import staging directories.
		$upload_dir = wp_upload_dir();
		if ( ! empty( $upload_dir['basedir'] ) ) {
			if ( ! function_exists( 'WP_Filesystem' ) ) {
				require_once ABSPATH . 'wp-admin/includes/file.php';
			}
			$fs_ready = WP_Filesystem();

			foreach ( array( 'gimmefive-avatars', 'gimmefive-tmp' ) as $subdir ) {
				$dir_path = rtrim( (string) $upload_dir['basedir'], '/' ) . '/' . $subdir;
				if ( ! is_dir( $dir_path ) ) {
					continue;
				}
				gimmefive_delete_dir_files( $dir_path );
				if ( $fs_ready ) {
					global $wp_filesystem;
					$wp_filesystem->rmdir( $dir_path, true );
				}
			}
		}
	}
}

// Multisite: clean every site in the network, each with its own settings and uploads folder.
if ( is_multisite() ) {
	$gimmefive_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $gimmefive_site_ids as $gimmefive_site_id ) {
		switch_to_blog( (int) $gimmefive_site_id );
		gimmefive_uninstall_site();
		restore_current_blog();
	}
} else {
	gimmefive_uninstall_site();
}
