<?php
/**
 * Historical CSV & JSON bulk review importer with protected temp-file staging, field mapping, batched resumable import, and preview.
 *
 * @package GimmeFive
 */

defined( 'ABSPATH' ) || exit;

class GimmeFive_Importer {

	// Rows imported per request; a batch ends early only at the end of the file.
	public const BATCH_SIZE = 200;

	// Staged files older than this many seconds (one hour) are treated as abandoned and deleted.
	public const STALE_AGE = 3600;

	/**
	 * Stage an uploaded CSV or JSON file in a protected uploads directory and store only preview metadata in a transient.
	 *
	 * @param array<string, mixed> $file Entry from $_FILES.
	 * @return array{success:bool, message:string, headers:array<int, string>, preview:array<int, array<string, string>>, total_rows:int, auto_map:array<string, string>}
	 */
	public static function stage_upload( array $file ): array {
		$empty = array(
			'success'    => false,
			'message'    => '',
			'headers'    => array(),
			'preview'    => array(),
			'total_rows' => 0,
			'auto_map'   => array(),
		);

		// Reject uploads that carry an error or no temporary file.
		if ( empty( $file['tmp_name'] ) || ! empty( $file['error'] ) ) {
			$empty['message'] = __( 'Upload failed. Please choose a valid CSV or JSON file.', 'gimmefive' );
			return $empty;
		}

		// Enforce the 1 byte to 5 MB size limit.
		$size = isset( $file['size'] ) ? (int) $file['size'] : 0;
		if ( $size <= 0 || $size > 5 * MB_IN_BYTES ) {
			$empty['message'] = __( 'File must be between 1 byte and 5 MB.', 'gimmefive' );
			return $empty;
		}

		// Accept only .csv and .json extensions.
		$ext = strtolower( pathinfo( (string) ( $file['name'] ?? '' ), PATHINFO_EXTENSION ) );
		if ( ! in_array( $ext, array( 'csv', 'json' ), true ) ) {
			$empty['message'] = __( 'Only .csv and .json files are supported.', 'gimmefive' );
			return $empty;
		}

		$tmp_dir = self::ensure_tmp_dir();
		if ( '' === $tmp_dir ) {
			$empty['message'] = __( 'Could not create temporary staging directory inside wp-content/uploads.', 'gimmefive' );
			return $empty;
		}

		// A new import starts here, so remove abandoned staged files from earlier sessions first.
		self::cleanup_stale_staged_files();

		// Clear any prior staged file and progress cursor for this user before staging the new upload.
		self::clear_staged_rows();

		// Random token names the staged file and keys its progress cursor, so later batches can find both.
		$token     = wp_generate_password( 16, false, false );
		$dest_file = trailingslashit( $tmp_dir ) . sprintf( 'import-%d-%s.%s', get_current_user_id(), $token, $ext );
		$src_path  = (string) $file['tmp_name'];

		// Only a genuine HTTP upload may be moved; there is no copy() fallback.
		$moved = is_uploaded_file( $src_path ) && @move_uploaded_file( $src_path, $dest_file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( ! $moved || ! file_exists( $dest_file ) ) {
			$empty['message'] = __( 'Failed to move uploaded file into staging directory.', 'gimmefive' );
			return $empty;
		}

		$rows = self::parse_staged_file( $dest_file, $ext );
		if ( empty( $rows ) ) {
			wp_delete_file( $dest_file );
			$empty['message'] = __( 'No review rows could be detected in this file.', 'gimmefive' );
			return $empty;
		}

		$headers  = array_keys( $rows[0] );
		$auto_map = self::auto_detect_mapping( $headers );
		$preview  = array_slice( $rows, 0, 5 );
		$total    = count( $rows );

		// Only lightweight metadata + 5-row preview is stored in wp_options transient.
		set_transient(
			self::get_meta_transient_key(),
			array(
				'tmp_file'   => $dest_file,
				'token'      => $token,
				'ext'        => $ext,
				'headers'    => $headers,
				'preview'    => $preview,
				'total_rows' => $total,
				'auto_map'   => $auto_map,
			),
			30 * MINUTE_IN_SECONDS
		);

		return array(
			'success'    => true,
			'message'    => sprintf(
				/* translators: %d: number of parsed rows */
				__( 'Parsed %d rows. Confirm field mapping below and click Import.', 'gimmefive' ),
				$total
			),
			'headers'    => $headers,
			'preview'    => $preview,
			'total_rows' => $total,
			'auto_map'   => $auto_map,
		);
	}

	/**
	 * Retrieve staged import metadata (and verify the temporary file still exists).
	 *
	 * @return array<string, mixed>|null
	 */
	public static function get_staged_meta(): ?array {
		$meta = get_transient( self::get_meta_transient_key() );
		if ( ! is_array( $meta ) || empty( $meta['tmp_file'] ) || ! file_exists( (string) $meta['tmp_file'] ) ) {
			return null;
		}
		return $meta;
	}

	/**
	 * Report progress of a partly finished import (processed and total rows), or null when no batch has run yet.
	 *
	 * @return array{processed:int, total:int}|null
	 */
	public static function get_progress(): ?array {
		$meta = self::get_staged_meta();
		if ( null === $meta ) {
			return null;
		}

		// Read the saved cursor; no batch yet means nothing to resume.
		$cursor = self::get_cursor( (string) ( $meta['token'] ?? '' ) );
		if ( $cursor['offset'] < 1 ) {
			return null;
		}

		return array(
			'processed' => $cursor['offset'],
			'total'     => $cursor['total'] > 0 ? $cursor['total'] : (int) ( $meta['total_rows'] ?? 0 ),
		);
	}

	/**
	 * Delete staged temp file, its progress cursor and the staging transient for the current admin user.
	 */
	public static function clear_staged_rows(): void {
		$meta = get_transient( self::get_meta_transient_key() );
		if ( is_array( $meta ) && ! empty( $meta['tmp_file'] ) && is_string( $meta['tmp_file'] ) ) {
			$tmp_dir = self::get_tmp_dir_path();
			$real    = realpath( $meta['tmp_file'] );
			$base    = '' !== $tmp_dir ? realpath( $tmp_dir ) : false;
			// Delete only files that really sit inside the protected tmp folder.
			if ( false !== $real && false !== $base && 0 === strpos( $real, $base ) && is_file( $real ) ) {
				wp_delete_file( $real );
			}
		}

		// Drop the progress cursor that belongs to the staged file being cleared.
		if ( is_array( $meta ) && ! empty( $meta['token'] ) && is_string( $meta['token'] ) ) {
			delete_transient( self::get_cursor_transient_key( $meta['token'] ) );
		}
		delete_transient( self::get_meta_transient_key() );
	}

	/**
	 * Import the next batch of staged rows, resuming from the saved cursor; deletes the staged file when the last batch is done.
	 *
	 * @param array<string, string> $mapping         Target field => uploaded column key.
	 * @param bool                  $default_visible Whether imported reviews start visible.
	 * @param int                   $default_rating  Stars (1-5) for rows with an unreadable rating; 0 skips those rows.
	 * @param bool                  $verified        Whether these reviews are real Google reviews (shows the Verified Google badge).
	 * @param string                $expected_token  Staged file token the caller is continuing; empty accepts the current one.
	 * @return array{success:bool, message:string, inserted:int, updated:int, skipped:int, processed:int, total:int, done:bool, next_offset:int}
	 */
	public static function execute_import( array $mapping, bool $default_visible = true, int $default_rating = 0, bool $verified = true, string $expected_token = '' ): array {
		$meta = self::get_staged_meta();
		if ( null === $meta ) {
			return self::failure_result( __( 'No staged import found or the preview expired. Please upload the file again.', 'gimmefive' ) );
		}

		$token = (string) ( $meta['token'] ?? '' );

		// Refuse to continue when the caller is working on an older staged file.
		if ( '' !== $expected_token && $expected_token !== $token ) {
			return self::failure_result( __( 'This import was replaced by a newer upload. Please upload the file again.', 'gimmefive' ) );
		}

		$rows = self::parse_staged_file( (string) $meta['tmp_file'], (string) ( $meta['ext'] ?? 'csv' ) );
		if ( empty( $rows ) ) {
			self::clear_staged_rows();
			return self::failure_result( __( 'Could not read rows from the staged import file.', 'gimmefive' ) );
		}

		$total   = count( $rows );
		$cursor  = self::get_cursor( $token );
		$offset  = min( $cursor['offset'], $total );
		$checked = self::validate_mapping( $mapping, (array) ( $meta['headers'] ?? array() ) );

		$conn     = GimmeFive_Options::get_group( GimmeFive_Options::OPT_CONNECTION );
		$place_id = trim( (string) ( $conn['place_id'] ?? '' ) );

		// Import only this batch of rows, starting at the saved cursor.
		$batch  = array_slice( $rows, $offset, self::BATCH_SIZE );
		$counts = self::import_rows( $batch, $checked['mapping'], $default_visible, $default_rating, $place_id, $verified );

		// Move the cursor forward and add this batch's counts to the running totals.
		$cursor['offset'] = $offset + count( $batch );
		$cursor['total']  = $total;
		foreach ( $counts as $key => $value ) {
			$cursor[ $key ] += $value;
		}
		$done = $cursor['offset'] >= $total;

		// Warnings about ignored mapping columns are added to the message.
		$warnings = empty( $checked['warnings'] ) ? '' : ' ' . implode( ' ', $checked['warnings'] );

		// More rows remain: save the cursor so the next request resumes here.
		if ( ! $done ) {
			set_transient( self::get_cursor_transient_key( $token ), $cursor, 30 * MINUTE_IN_SECONDS );
			return self::build_result(
				true,
				sprintf(
					/* translators: 1: processed row count, 2: total row count */
					__( 'Processed %1$d of %2$d rows so far. Continue the import to process the rest.', 'gimmefive' ),
					$cursor['offset'],
					$total
				) . $warnings,
				$cursor,
				false
			);
		}

		// Last batch: remove the staged file, its cursor and the metadata.
		self::clear_staged_rows();

		$message = sprintf(
			/* translators: 1: inserted count, 2: updated count, 3: skipped count */
			__( 'Bulk import finished: %1$d imported, %2$d updated, %3$d duplicates/skipped.', 'gimmefive' ),
			$cursor['inserted'],
			$cursor['updated'],
			$cursor['skipped']
		);

		if ( $cursor['unparsed_dates'] > 0 ) {
			$message .= ' ' . sprintf(
				/* translators: %d: count of rows with unparseable dates */
				__( '(%d row(s) had unrecognized date formats and defaulted to the current time.)', 'gimmefive' ),
				$cursor['unparsed_dates']
			);
		}

		// Report rows dropped because their rating could not be read and no default was chosen.
		if ( $cursor['bad_rating'] > 0 ) {
			$message .= ' ' . sprintf(
				/* translators: %d: count of rows skipped for a missing or unreadable rating */
				__( '%d row(s) skipped because the rating was missing or unreadable.', 'gimmefive' ),
				$cursor['bad_rating']
			);
		}

		return self::build_result( true, $message . $warnings, $cursor, true );
	}

	/**
	 * Keep only mapped columns that exist in the staged file; every other mapping entry is ignored with a warning.
	 *
	 * @param array<string, string> $mapping Target field => column name from the request.
	 * @param array<int, string>    $headers Column names detected in the staged file.
	 * @return array{mapping:array<string, string>, warnings:array<int, string>}
	 */
	public static function validate_mapping( array $mapping, array $headers ): array {
		$valid    = array();
		$warnings = array();
		$known    = array_map( 'strval', $headers );

		foreach ( $mapping as $target => $column ) {
			$column = (string) $column;

			// An empty choice means the field is ignored on purpose, so it is not a warning.
			if ( '' === $column ) {
				continue;
			}

			// Accept the column only when the staged file really has it.
			if ( in_array( $column, $known, true ) ) {
				$valid[ (string) $target ] = $column;
				continue;
			}

			$warnings[] = sprintf(
				/* translators: 1: column name from the request, 2: field name */
				__( 'Column "%1$s" chosen for %2$s is not in the file and was ignored.', 'gimmefive' ),
				$column,
				(string) $target
			);
		}

		return array(
			'mapping'  => $valid,
			'warnings' => $warnings,
		);
	}

	/**
	 * Add one leading apostrophe to a cell that starts with a formula trigger (= + - @ tab CR) so spreadsheets show it as text.
	 */
	public static function csv_guard_add( string $value ): string {
		// Only cells starting with a trigger character need the apostrophe.
		if ( '' !== $value && 1 === preg_match( '/^[=+\-@\t\r]/', $value ) ) {
			return "'" . $value;
		}
		return $value;
	}

	/**
	 * Remove exactly one leading apostrophe when the rest of the cell starts with a trigger character (undoes csv_guard_add on import).
	 */
	public static function csv_guard_strip( string $value ): string {
		// Strip one apostrophe only when a trigger character follows it; a doubled apostrophe stays as written.
		if ( strlen( $value ) >= 2 && "'" === $value[0] && 1 === preg_match( '/^[=+\-@\t\r]/', substr( $value, 1 ) ) ) {
			return substr( $value, 1 );
		}
		return $value;
	}

	/**
	 * Delete staged import files in the protected tmp folder that are older than STALE_AGE seconds.
	 */
	public static function cleanup_stale_staged_files(): int {
		$dir = self::get_tmp_dir_path();
		if ( '' === $dir ) {
			return 0;
		}
		return self::cleanup_stale_files_in( $dir, self::STALE_AGE, time() );
	}

	/**
	 * Delete import-* files in one folder whose modified time is more than max_age seconds before $now; returns how many were removed.
	 */
	public static function cleanup_stale_files_in( string $dir, int $max_age, int $now ): int {
		$files = glob( rtrim( $dir, '/' ) . '/import-*.{csv,json}', GLOB_BRACE );
		if ( ! is_array( $files ) ) {
			return 0;
		}

		$removed = 0;
		foreach ( $files as $file ) {
			$mtime = filemtime( $file );
			// Keep files that are recent enough, or whose age cannot be read.
			if ( false === $mtime || ( $now - $mtime ) <= $max_age ) {
				continue;
			}
			wp_delete_file( $file );
			if ( ! file_exists( $file ) ) {
				++$removed;
			}
		}
		return $removed;
	}

	/**
	 * Auto-map common column header names, prioritizing exact normalized matches before substring matches.
	 *
	 * @param array<int, string> $headers Column keys.
	 * @return array<string, string>
	 */
	public static function auto_detect_mapping( array $headers ): array {
		$patterns = array(
			'author_name'  => array( 'authorname', 'author', 'reviewer', 'displayname', 'name', 'user' ),
			'rating'       => array( 'starrating', 'rating', 'stars', 'score' ),
			'review_text'  => array( 'reviewtext', 'comment', 'review', 'text', 'content', 'body' ),
			'review_date'  => array( 'reviewdate', 'createtime', 'published', 'date', 'created', 'time' ),
			'owner_reply'  => array( 'ownerreply', 'ownerresponse', 'replycomment', 'reply', 'response' ),
			'reply_date'   => array( 'replydate', 'replytime', 'updatetime' ),
			'keyword_tags' => array( 'keywordtags', 'keywords', 'tags' ),
		);

		$normalized = array();
		foreach ( $headers as $header ) {
			$normalized[ $header ] = strtolower( preg_replace( '/[^a-z0-9]/i', '', $header ) ?? '' );
		}

		$map = array();
		foreach ( $patterns as $target => $needles ) {
			$map[ $target ] = '';

			// Pass 1: exact normalized match across all candidate needles.
			foreach ( $needles as $needle ) {
				foreach ( $normalized as $header => $norm ) {
					if ( $norm === $needle ) {
						$map[ $target ] = $header;
						break 2;
					}
				}
			}

			if ( '' !== $map[ $target ] ) {
				continue;
			}

			// Pass 2: fallback substring match only when no exact match exists.
			foreach ( $needles as $needle ) {
				foreach ( $normalized as $header => $norm ) {
					if ( '' !== $norm && false !== strpos( $norm, $needle ) ) {
						$map[ $target ] = $header;
						break 2;
					}
				}
			}
		}

		return $map;
	}

	/**
	 * Import one slice of parsed rows and return the counts for that slice.
	 *
	 * @param array<int, array<string, string>> $rows            Rows to import.
	 * @param array<string, string>             $mapping         Validated target field => column.
	 * @param bool                              $default_visible Whether imported reviews start visible.
	 * @param int                               $default_rating  Fallback stars, or 0 to skip unreadable ratings.
	 * @param string                            $place_id        Place ID stored on each review.
	 * @param bool                              $verified        Verified Google badge flag.
	 * @return array{inserted:int, updated:int, skipped:int, bad_rating:int, unparsed_dates:int}
	 */
	private static function import_rows( array $rows, array $mapping, bool $default_visible, int $default_rating, string $place_id, bool $verified ): array {
		$counts = array(
			'inserted'       => 0,
			'updated'        => 0,
			'skipped'        => 0,
			'bad_rating'     => 0,
			'unparsed_dates' => 0,
		);

		foreach ( $rows as $row ) {
			$author = self::extract_mapped( $row, $mapping['author_name'] ?? '' );
			$rating = self::parse_rating_value( self::extract_mapped( $row, $mapping['rating'] ?? '' ) );
			$text   = self::extract_mapped( $row, $mapping['review_text'] ?? '' );
			$date   = self::extract_mapped( $row, $mapping['review_date'] ?? '' );
			$reply  = self::extract_mapped( $row, $mapping['owner_reply'] ?? '' );
			$rdate  = self::extract_mapped( $row, $mapping['reply_date'] ?? '' );
			$tags   = self::extract_mapped( $row, $mapping['keyword_tags'] ?? '' );

			// Rows with neither an author nor text carry nothing to show, so skip them.
			if ( '' === $author && '' === $text ) {
				++$counts['skipped'];
				continue;
			}

			// Rating missing or unreadable: use the chosen default stars when set, otherwise skip the row.
			if ( null === $rating ) {
				if ( $default_rating >= 1 && $default_rating <= 5 ) {
					$rating = $default_rating;
				} else {
					++$counts['bad_rating'];
					continue;
				}
			}

			// Count dates that cannot be read; the repository falls back to the current time for them.
			if ( '' !== $date && false === strtotime( $date ) ) {
				++$counts['unparsed_dates'];
			}

			$result = GimmeFive_Repository::upsert_review(
				array(
					'author_name'  => '' !== $author ? $author : __( 'Google User', 'gimmefive' ),
					'rating'       => $rating,
					'review_text'  => $text,
					'review_date'  => $date,
					'owner_reply'  => $reply,
					'reply_date'   => $rdate,
					'keyword_tags' => $tags,
					'place_id'     => $place_id,
					'is_visible'   => $default_visible,
					'source'       => 'csv_import',
					// Historical bulk imports are marked alerted so they never spam admin email.
					'alert_sent'   => true,
					// Pass the owner's choice of whether these imported reviews are real Google reviews.
					'verified_google' => $verified,
				)
			);

			if ( 'inserted' === $result['action'] ) {
				++$counts['inserted'];
			} elseif ( 'updated' === $result['action'] ) {
				++$counts['updated'];
			} else {
				++$counts['skipped'];
			}
		}

		return $counts;
	}

	/**
	 * Build the result array returned to the caller from a progress cursor.
	 *
	 * @param array<string, int> $cursor Progress cursor (offset, total and running counts).
	 * @return array{success:bool, message:string, inserted:int, updated:int, skipped:int, processed:int, total:int, done:bool, next_offset:int}
	 */
	private static function build_result( bool $success, string $message, array $cursor, bool $done ): array {
		return array(
			'success'     => $success,
			'message'     => $message,
			'inserted'    => (int) $cursor['inserted'],
			'updated'     => (int) $cursor['updated'],
			'skipped'     => (int) $cursor['skipped'],
			'processed'   => (int) $cursor['offset'],
			'total'       => (int) $cursor['total'],
			'done'        => $done,
			'next_offset' => (int) $cursor['offset'],
		);
	}

	/**
	 * Build a failed result that also tells the caller to stop polling for batches.
	 *
	 * @return array{success:bool, message:string, inserted:int, updated:int, skipped:int, processed:int, total:int, done:bool, next_offset:int}
	 */
	private static function failure_result( string $message ): array {
		return self::build_result(
			false,
			$message,
			array(
				'offset'   => 0,
				'total'    => 0,
				'inserted' => 0,
				'updated'  => 0,
				'skipped'  => 0,
			),
			true
		);
	}

	/**
	 * Read the saved progress cursor for a staged file token; returns zeros when none is saved.
	 *
	 * @return array<string, int>
	 */
	private static function get_cursor( string $token ): array {
		$base = array(
			'offset'         => 0,
			'total'          => 0,
			'inserted'       => 0,
			'updated'        => 0,
			'skipped'        => 0,
			'bad_rating'     => 0,
			'unparsed_dates' => 0,
		);

		$saved = '' !== $token ? get_transient( self::get_cursor_transient_key( $token ) ) : false;
		if ( ! is_array( $saved ) ) {
			return $base;
		}

		// Copy only the known keys, forcing each to an integer.
		foreach ( $base as $key => $unused ) {
			$base[ $key ] = (int) ( $saved[ $key ] ?? 0 );
		}
		return $base;
	}

	/**
	 * Parse either a staged CSV or JSON file into uniform flat rows.
	 *
	 * @return array<int, array<string, string>>
	 */
	private static function parse_staged_file( string $file_path, string $ext ): array {
		if ( 'json' === $ext ) {
			$raw = file_get_contents( $file_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			return is_string( $raw ) && '' !== trim( $raw ) ? self::parse_json_rows( $raw ) : array();
		}
		return self::parse_csv_rows( $file_path );
	}

	/**
	 * Parse CSV rows safely with UTF-8 BOM stripping and formula-guard removal.
	 *
	 * @return array<int, array<string, string>>
	 */
	private static function parse_csv_rows( string $file_path ): array {
		$handle = fopen( $file_path, 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( false === $handle ) {
			return array();
		}

		// Read the header line; the explicit escape character avoids the PHP 8.4 default deprecation.
		$headers = fgetcsv( $handle, 0, ',', '"', '\\' );
		if ( ! is_array( $headers ) || empty( $headers ) ) {
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			return array();
		}

		// Strip UTF-8 BOM from first header cell if present.
		$headers[0] = preg_replace( '/^\xEF\xBB\xBF/', '', (string) $headers[0] ) ?? (string) $headers[0];
		$headers    = array_map(
			static fn( $h ): string => sanitize_text_field( trim( (string) $h ) ),
			$headers
		);

		$rows = array();
		while ( false !== ( $cols = fgetcsv( $handle, 0, ',', '"', '\\' ) ) ) {
			if ( ! is_array( $cols ) || ( 1 === count( $cols ) && '' === trim( (string) $cols[0] ) ) ) {
				continue;
			}
			$row = array();
			foreach ( $headers as $idx => $key ) {
				if ( '' === $key ) {
					continue;
				}
				// Undo the export apostrophe on formula-like cells (see csv_guard_add).
				$row[ $key ] = isset( $cols[ $idx ] ) ? self::csv_guard_strip( (string) $cols[ $idx ] ) : '';
			}
			if ( ! empty( $row ) ) {
				$rows[] = $row;
			}
		}

		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		return $rows;
	}

	/**
	 * Parse JSON arrays or nested {reviews: [...]} payloads into flat string-keyed rows.
	 *
	 * @return array<int, array<string, string>>
	 */
	private static function parse_json_rows( string $raw ): array {
		$decoded = json_decode( $raw, true );
		if ( ! is_array( $decoded ) ) {
			return array();
		}

		$list = isset( $decoded['reviews'] ) && is_array( $decoded['reviews'] ) ? $decoded['reviews'] : $decoded;
		if ( empty( $list ) || ! is_array( $list ) ) {
			return array();
		}

		$flat_rows = array();
		$all_keys  = array();

		foreach ( $list as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$flat = self::flatten_json_item( $item );
			if ( ! empty( $flat ) ) {
				$flat_rows[] = $flat;
				foreach ( array_keys( $flat ) as $k ) {
					$all_keys[ $k ] = true;
				}
			}
		}

		// Give every row the same keys so the column list is uniform.
		$keys = array_keys( $all_keys );
		foreach ( $flat_rows as &$row ) {
			foreach ( $keys as $k ) {
				if ( ! array_key_exists( $k, $row ) ) {
					$row[ $k ] = '';
				}
			}
		}

		return $flat_rows;
	}

	/**
	 * Flatten associative JSON object keys while ignoring indexed numeric arrays (e.g. photos.0, photos.1).
	 *
	 * @param array<string, mixed> $item JSON review object.
	 * @return array<string, string>
	 */
	private static function flatten_json_item( array $item, string $prefix = '' ): array {
		$out = array();
		foreach ( $item as $key => $val ) {
			$col = '' === $prefix ? (string) $key : $prefix . '.' . (string) $key;
			if ( is_array( $val ) ) {
				if ( self::is_list_array( $val ) ) {
					// Join scalar lists (e.g. tags) into one column, but never explode indexed object arrays.
					$scalars = array_filter( $val, 'is_scalar' );
					if ( count( $scalars ) === count( $val ) && ! empty( $scalars ) ) {
						$out[ $col ] = implode( ', ', array_map( 'strval', $scalars ) );
					}
					continue;
				}
				$out = array_merge( $out, self::flatten_json_item( $val, $col ) );
			} elseif ( is_scalar( $val ) ) {
				$out[ $col ] = (string) $val;
			}
		}
		return $out;
	}

	/**
	 * PHP 8.0-compatible check for sequential 0-indexed list arrays.
	 *
	 * @param array<mixed> $arr Candidate array.
	 */
	private static function is_list_array( array $arr ): bool {
		if ( empty( $arr ) ) {
			return true;
		}
		return array_keys( $arr ) === range( 0, count( $arr ) - 1 );
	}

	/**
	 * Parse a star rating into 1-5, or return null when the text holds no usable rating.
	 *
	 * Accepts words (FIVE, four), whole and decimal numbers (4, 3.5 rounds to 4), fractions (4/5, 8/10),
	 * and text with a number in it (4 stars, 5★). Zero, negatives and values above 5 return null.
	 */
	private static function parse_rating_value( string $raw ): ?int {
		// Trim surrounding whitespace once so every check sees the same text.
		$text = trim( $raw );
		if ( '' === $text ) {
			return null;
		}

		// Map Google Takeout enum words (FIVE, four, ...) to their numbers.
		$words = array(
			'ONE'   => 1,
			'TWO'   => 2,
			'THREE' => 3,
			'FOUR'  => 4,
			'FIVE'  => 5,
		);
		$upper = strtoupper( $text );
		if ( isset( $words[ $upper ] ) ) {
			return $words[ $upper ];
		}

		// Value to round later; stays null when the text has no usable number.
		$value = null;

		// Fractions such as 4/5 or 8 / 10: take the numerator, halved when the denominator is 10.
		if ( preg_match( '/^(\d+(?:\.\d+)?)\s*\/\s*(\d+(?:\.\d+)?)$/', $text, $m ) ) {
			$value = (float) $m[1];
			if ( 10.0 === (float) $m[2] ) {
				$value /= 2;
			}
		} elseif ( preg_match( '/(-?)(\d+(?:\.\d+)?)/', $text, $m ) && '-' !== $m[1] ) {
			// First number in the text (4, 4.0, 3.5, "4 stars", "5★"); a leading minus sign is rejected.
			$value = (float) $m[2];
		}

		if ( null === $value ) {
			return null;
		}

		// Round half up (3.5 becomes 4) and accept only 1 to 5; 0 and anything above 5 are unusable.
		$rounded = (int) floor( $value + 0.5 );
		return ( $rounded >= 1 && $rounded <= 5 ) ? $rounded : null;
	}

	/**
	 * Safely read a mapped column value from a parsed row.
	 *
	 * @param array<string, string> $row Row data.
	 */
	private static function extract_mapped( array $row, string $col ): string {
		if ( '' === $col || ! isset( $row[ $col ] ) ) {
			return '';
		}
		return trim( (string) $row[ $col ] );
	}

	/**
	 * Return the import staging folder: a per-site folder in the server temp directory when it sits outside the web root, otherwise uploads/gimmefive-tmp.
	 */
	private static function get_tmp_dir_path(): string {
		// Outside the web root, staged review files cannot be fetched by URL on any web server (Apache, Nginx, LiteSpeed).
		if ( apply_filters( 'gimmefive_import_outside_webroot', true ) ) {
			$sys_tmp  = (string) get_temp_dir();
			$real_tmp = $sys_tmp ? realpath( $sys_tmp ) : false;
			$real_web = realpath( ABSPATH );
			if ( $real_tmp && $real_web && 0 !== strpos( trailingslashit( $real_tmp ), trailingslashit( $real_web ) ) ) {
				// A per-site name keeps two sites on one server apart.
				$dir = trailingslashit( $real_tmp ) . 'gimmefive-import-' . substr( wp_hash( 'gimmefive-import-dir' ), 0, 12 );
				if ( ( is_dir( $dir ) || wp_mkdir_p( $dir ) ) && wp_is_writable( $dir ) ) {
					return $dir;
				}
			}
		}

		// Fallback: the uploads folder, protected by index.php and .htaccess (Apache only).
		$upload = wp_upload_dir();
		if ( ! empty( $upload['error'] ) || empty( $upload['basedir'] ) ) {
			return '';
		}
		return trailingslashit( $upload['basedir'] ) . 'gimmefive-tmp';
	}

	/**
	 * Ensure the protected temporary import directory exists with index.php and .htaccess deny rules.
	 */
	private static function ensure_tmp_dir(): string {
		$dir = self::get_tmp_dir_path();
		if ( '' === $dir ) {
			return '';
		}
		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return '';
		}
		$index = trailingslashit( $dir ) . 'index.php';
		if ( ! file_exists( $index ) ) {
			@file_put_contents( $index, "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
		$htaccess = trailingslashit( $dir ) . '.htaccess';
		if ( ! file_exists( $htaccess ) ) {
			$rules = "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n";
			@file_put_contents( $htaccess, $rules ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
		return $dir;
	}

	/**
	 * Build a user-scoped transient key for lightweight import staging metadata.
	 */
	private static function get_meta_transient_key(): string {
		return 'gimmefive_import_meta_' . get_current_user_id();
	}

	/**
	 * Build the transient key that stores the batch cursor for one staged file token.
	 */
	private static function get_cursor_transient_key( string $token ): string {
		return 'gimmefive_import_cursor_' . $token;
	}
}
