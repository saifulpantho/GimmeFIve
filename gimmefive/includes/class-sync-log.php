<?php
/**
 * Sync log: keeps the last 20 sync results (time, result, message, total on Google) for the Business tab.
 *
 * @package GimmeFive
 */

defined( 'ABSPATH' ) || exit;

class GimmeFive_Sync_Log {

	// Option that holds the list, newest first; not autoloaded because only the admin page reads it.
	public const OPTION = 'gimmefive_sync_log';

	// How many results are kept.
	public const MAX_ENTRIES = 20;

	/**
	 * Watch the saved summary: every sync writes a new last sync time there, which adds one log line.
	 */
	public static function init(): void {
		add_action( 'update_option_' . GimmeFive_Options::OPT_SUMMARY, array( __CLASS__, 'on_summary_update' ), 10, 2 );
		add_action( 'add_option_' . GimmeFive_Options::OPT_SUMMARY, array( __CLASS__, 'on_summary_add' ), 10, 2 );
	}

	/**
	 * Add a log line when the last sync time changed.
	 *
	 * @param mixed $old_value Summary before the save.
	 * @param mixed $new_value Summary after the save.
	 */
	public static function on_summary_update( $old_value, $new_value ): void {
		$old = is_array( $old_value ) ? (string) ( $old_value['last_sync_at'] ?? '' ) : '';
		$new = is_array( $new_value ) ? (string) ( $new_value['last_sync_at'] ?? '' ) : '';
		if ( '' === $new || $old === $new ) {
			return;
		}
		self::add_entry( (array) $new_value );
	}

	/**
	 * Add a log line when the summary is saved for the first time with a sync time in it.
	 *
	 * @param string $option Option name.
	 * @param mixed  $value  Saved summary.
	 */
	public static function on_summary_add( string $option, $value ): void {
		if ( is_array( $value ) && '' !== (string) ( $value['last_sync_at'] ?? '' ) ) {
			self::add_entry( $value );
		}
	}

	/**
	 * Put one sync result at the top of the list and drop the oldest past the limit.
	 *
	 * @param array<string, mixed> $summary Saved summary after a sync.
	 */
	private static function add_entry( array $summary ): void {
		$conn    = GimmeFive_Options::get_group( GimmeFive_Options::OPT_CONNECTION );
		$entries = self::get_entries();
		array_unshift(
			$entries,
			array(
				'at'       => sanitize_text_field( (string) ( $summary['last_sync_at'] ?? '' ) ),
				'status'   => sanitize_key( (string) ( $summary['last_sync_status'] ?? '' ) ),
				'message'  => sanitize_text_field( (string) ( $summary['last_sync_message'] ?? '' ) ),
				// The saved summary keeps the Google total under google_total_count.
				'total'    => absint( $summary['google_total_count'] ?? 0 ),
				'provider' => sanitize_key( (string) ( $conn['sync_provider'] ?? '' ) ),
			)
		);
		update_option( self::OPTION, array_slice( $entries, 0, self::MAX_ENTRIES ), false );
	}

	/**
	 * The saved log, newest first.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_entries(): array {
		$entries = get_option( self::OPTION, array() );
		return is_array( $entries ) ? array_values( array_filter( $entries, 'is_array' ) ) : array();
	}

	/**
	 * Empty the log (used by the Clear log button).
	 */
	public static function clear(): void {
		delete_option( self::OPTION );
	}
}
