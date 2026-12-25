<?php
/**
 * Sync engine supporting SerpApi and Google Places API (New), business search, local avatar caching, and WP-Cron.
 *
 * @package GimmeFive
 */

defined( 'ABSPATH' ) || exit;

class GimmeFive_Google_Sync {

	public const CRON_HOOK      = 'gimmefive_cron_sync';
	public const LOCK_TRANSIENT = 'gimmefive_sync_lock';

	// Option that holds the sync lock as "token|unix_time"; add_option is atomic, so only one run can create it.
	public const LOCK_OPTION = 'gimmefive_sync_lock_opt';
	// A lock older than this many seconds belongs to a dead run and may be replaced.
	public const LOCK_STALE_SECONDS = 120;
	// Wall-clock seconds a history import may spend fetching pages before it stops and saves its position.
	public const HISTORY_TIME_BUDGET = 20;
	// Option that holds where an unfinished history import stopped.
	public const RESUME_OPTION = 'gimmefive_history_resume';
	// Saved history positions older than this many seconds (24 h) are discarded.
	public const RESUME_MAX_AGE = 86400;
	// Reviews older than this many seconds (14 days) never trigger an alert email.
	public const ALERT_AGE_SECONDS = 1209600;

	/**
	 * Register the WP-Cron sync callback and the cron self-heal check.
	 */
	public static function init(): void {
		add_action( self::CRON_HOOK, array( __CLASS__, 'handle_cron_sync' ) );
		// Re-create the sync cron event if it was lost; runs on each request but costs one lookup.
		add_action( 'init', array( __CLASS__, 'ensure_cron_scheduled' ) );
	}

	// Re-create the sync cron event when it is missing and sync is configured; never throws.
	public static function ensure_cron_scheduled(): void {
		try {
			$conn = GimmeFive_Options::get_group( GimmeFive_Options::OPT_CONNECTION );
			// Auto-sync is Off: remove any leftover event and never make a new one.
			if ( self::is_auto_sync_off( $conn ) ) {
				if ( wp_next_scheduled( self::CRON_HOOK ) ) {
					wp_clear_scheduled_hook( self::CRON_HOOK );
				}
				return;
			}

			// The normal case: the event already exists, so stop after one lookup.
			if ( wp_next_scheduled( self::CRON_HOOK ) ) {
				return;
			}

			// Only reschedule when a Place ID and a key are saved, so an unconfigured site gets no cron event.
			if ( '' === trim( (string) ( $conn['place_id'] ?? '' ) ) ) {
				return;
			}
			if ( '' === self::resolve_api_key( (string) ( $conn['sync_provider'] ?? 'serpapi' ), $conn ) ) {
				return;
			}

			self::reschedule_cron();
		} catch ( \Throwable $e ) {
			// A failed self-heal must not break the page load; the next request tries again.
			return;
		}
	}

	/**
	 * Return available sync providers, extensible via gimmefive_sync_providers filter.
	 *
	 * @return array<string, string>
	 */
	public static function get_providers(): array {
		$providers = array(
			'serpapi' => __( 'SerpApi', 'gimmefive' ),
			'places'  => __( 'Google Places API', 'gimmefive' ),
		);
		return (array) apply_filters( 'gimmefive_sync_providers', $providers );
	}

	/**
	 * Execute scheduled WP-Cron sync.
	 */
	public static function handle_cron_sync(): void {
		// A scheduled run left over from before auto-sync was turned Off does nothing and removes itself.
		if ( self::is_auto_sync_off() ) {
			wp_clear_scheduled_hook( self::CRON_HOOK );
			return;
		}
		self::run_sync( false );
		// No new reviews this run: still give failed alert emails their next try (a run with new reviews already did).
		if ( ! did_action( 'gimmefive_new_reviews_inserted' ) ) {
			GimmeFive_Alerts::handle_new_reviews( array(), false );
		}
		// Once a week, remove reviewer photos that no stored review uses any more.
		if ( false === get_transient( 'gimmefive_avatar_prune' ) ) {
			set_transient( 'gimmefive_avatar_prune', 1, WEEK_IN_SECONDS );
			self::prune_orphan_avatars();
		}
	}

	/**
	 * Delete cached reviewer photos in uploads/gimmefive-avatars that no review points to; returns how many were removed.
	 */
	public static function prune_orphan_avatars(): int {
		global $wpdb;
		$upload = wp_upload_dir();
		if ( ! empty( $upload['error'] ) || empty( $upload['basedir'] ) ) {
			return 0;
		}
		$dir = trailingslashit( $upload['basedir'] ) . 'gimmefive-avatars';
		if ( ! is_dir( $dir ) ) {
			return 0;
		}

		// Collect the file names that reviews still use (any status, trash included, so Undo keeps working).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$urls = (array) $wpdb->get_col(
			$wpdb->prepare(
				"SELECT pm.meta_value FROM {$wpdb->postmeta} pm INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.post_type = %s AND pm.meta_key = 'author_avatar_local' AND pm.meta_value <> ''",
				GIMMEFIVE_CPT
			)
		);
		// A failed query must never look like "no photos in use", so stop on any database error.
		if ( '' !== (string) $wpdb->last_error ) {
			return 0;
		}
		$used = array();
		foreach ( $urls as $url ) {
			$used[ basename( (string) wp_parse_url( (string) $url, PHP_URL_PATH ) ) ] = true;
		}

		// Remove only image files with our hash-style names that nothing uses.
		$removed = 0;
		// scandir instead of glob with GLOB_BRACE, which some servers (Alpine, musl) do not have.
		$entries = scandir( $dir );
		foreach ( false === $entries ? array() : $entries as $name ) {
			$name = (string) $name;
			if ( 1 === preg_match( '/^[a-f0-9]+\.(jpg|png|webp)$/', $name ) && ! isset( $used[ $name ] ) && is_file( $dir . '/' . $name ) ) {
				wp_delete_file( $dir . '/' . $name );
				++$removed;
			}
		}
		return $removed;
	}

	// True when the Auto-Sync setting is Off, so only Sync Now (or Brownie) syncs.
	public static function is_auto_sync_off( ?array $conn = null ): bool {
		$conn = $conn ?? GimmeFive_Options::get_group( GimmeFive_Options::OPT_CONNECTION );
		return 'off' === (string) ( $conn['sync_interval'] ?? 'daily' );
	}

	/**
	 * Reschedule the recurring sync cron event using the saved interval setting.
	 */
	public static function reschedule_cron(): void {
		wp_clear_scheduled_hook( self::CRON_HOOK );

		$conn     = GimmeFive_Options::get_group( GimmeFive_Options::OPT_CONNECTION );
		$interval = (string) ( $conn['sync_interval'] ?? 'daily' );

		// Off: no automatic syncs; Sync Now still works.
		if ( 'off' === $interval ) {
			return;
		}

		$recurrence = match ( $interval ) {
			'every_2_days' => 'gimmefive_every_2_days',
			'every_3_days' => 'gimmefive_every_3_days',
			'weekly'       => 'weekly',
			default        => 'daily',
		};

		wp_schedule_event( time() + HOUR_IN_SECONDS, $recurrence, self::CRON_HOOK );
	}

	/**
	 * Search businesses by name and city using the active (or supplied) sync provider.
	 *
	 * @return array{success:bool, message:string, results:array<int, array<string, mixed>>}
	 */
	public static function search_places( string $query, ?string $provider_override = null, ?string $key_override = null ): array {
		$query = trim( sanitize_text_field( $query ) );
		if ( '' === $query ) {
			return array(
				'success' => false,
				'message' => __( 'Please enter a business name and city to search.', 'gimmefive' ),
				'results' => array(),
			);
		}

		$conn     = GimmeFive_Options::get_group( GimmeFive_Options::OPT_CONNECTION );
		$provider = $provider_override ? sanitize_key( $provider_override ) : (string) ( $conn['sync_provider'] ?? 'serpapi' );
		// A key typed into the search box wins; otherwise use the resolved key (constant first, then stored).
		$api_key  = ( null !== $key_override && '' !== trim( $key_override ) )
			? trim( sanitize_text_field( $key_override ) )
			: self::resolve_api_key( $provider, $conn );

		if ( '' === $api_key ) {
			return array(
				'success' => false,
				'message' => __( 'Please enter your API key before searching for your business.', 'gimmefive' ),
				'results' => array(),
			);
		}

		if ( 'serpapi' === $provider ) {
			return self::search_via_serpapi( $query, $api_key );
		}
		if ( 'places' === $provider ) {
			return self::search_via_places_api( $query, $api_key );
		}

		$custom = apply_filters( 'gimmefive_search_custom_provider', null, $provider, $query, $api_key );
		if ( is_array( $custom ) ) {
			return $custom;
		}

		return array(
			'success' => false,
			'message' => __( 'Unsupported sync provider selected.', 'gimmefive' ),
			'results' => array(),
		);
	}

	/**
	 * Search Google Maps listings via SerpApi (handles both local_results list and single place_results).
	 *
	 * @return array{success:bool, message:string, results:array<int, array<string, mixed>>}
	 */
	private static function search_via_serpapi( string $query, string $api_key ): array {
		$url = add_query_arg(
			array(
				'engine'  => 'google_maps',
				'q'       => $query,
				'type'    => 'search',
				'api_key' => $api_key,
			),
			'https://serpapi.com/search.json'
		);

		$response = wp_remote_get( $url, array( 'timeout' => 20 ) );
		if ( is_wp_error( $response ) ) {
			return array(
				'success' => false,
				'message' => $response->get_error_message(),
				'results' => array(),
			);
		}

		$code = wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( $code < 200 || $code >= 300 || ! is_array( $body ) || ! empty( $body['error'] ) ) {
			$err = is_array( $body ) && ! empty( $body['error'] ) ? (string) $body['error'] : sprintf( 'HTTP %d', $code );
			return array(
				'success' => false,
				'message' => sprintf(
					/* translators: %s: SerpApi error message */
					__( 'SerpApi error: %s', 'gimmefive' ),
					$err
				),
				'results' => array(),
			);
		}

		$results = array();
		if ( ! empty( $body['local_results'] ) && is_array( $body['local_results'] ) ) {
			foreach ( $body['local_results'] as $item ) {
				if ( ! is_array( $item ) || empty( $item['place_id'] ) ) {
					continue;
				}
				$results[] = array(
					'place_id' => sanitize_text_field( (string) $item['place_id'] ),
					'name'     => sanitize_text_field( (string) ( $item['title'] ?? '' ) ),
					'address'  => sanitize_text_field( (string) ( $item['address'] ?? '' ) ),
					'rating'   => isset( $item['rating'] ) ? (float) $item['rating'] : 0.0,
					'reviews'  => isset( $item['reviews'] ) ? absint( $item['reviews'] ) : 0,
				);
			}
		} elseif ( ! empty( $body['place_results'] ) && is_array( $body['place_results'] ) && ! empty( $body['place_results']['place_id'] ) ) {
			$item      = $body['place_results'];
			$results[] = array(
				'place_id' => sanitize_text_field( (string) $item['place_id'] ),
				'name'     => sanitize_text_field( (string) ( $item['title'] ?? '' ) ),
				'address'  => sanitize_text_field( (string) ( $item['address'] ?? '' ) ),
				'rating'   => isset( $item['rating'] ) ? (float) $item['rating'] : 0.0,
				'reviews'  => isset( $item['reviews'] ) ? absint( $item['reviews'] ) : 0,
			);
		}

		return array(
			'success' => true,
			'message' => ! empty( $results )
				? sprintf(
					/* translators: %d: number of matching Google listings */
					__( 'Found %d matching Google listing(s).', 'gimmefive' ),
					count( $results )
				)
				: __( 'No matching Google businesses found. Try adding your city or postcode.', 'gimmefive' ),
			'results' => array_slice( $results, 0, 10 ),
		);
	}

	/**
	 * Search Google Places API (New) text search endpoint.
	 *
	 * @return array{success:bool, message:string, results:array<int, array<string, mixed>>}
	 */
	private static function search_via_places_api( string $query, string $api_key ): array {
		$response = wp_remote_post(
			'https://places.googleapis.com/v1/places:searchText',
			array(
				'timeout' => 15,
				'headers' => array(
					'Content-Type'     => 'application/json',
					'X-Goog-Api-Key'   => $api_key,
					'X-Goog-FieldMask' => 'places.id,places.displayName,places.formattedAddress',
				),
				'body'    => wp_json_encode( array( 'textQuery' => $query ) ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'success' => false,
				'message' => $response->get_error_message(),
				'results' => array(),
			);
		}

		$code = wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( $code < 200 || $code >= 300 || ! is_array( $body ) ) {
			$err = is_array( $body ) && ! empty( $body['error']['message'] ) ? (string) $body['error']['message'] : sprintf( 'HTTP %d', $code );
			return array(
				'success' => false,
				'message' => sprintf(
					/* translators: %s: Google Places API error message */
					__( 'Google Places API error: %s', 'gimmefive' ),
					$err
				),
				'results' => array(),
			);
		}

		$results = array();
		if ( ! empty( $body['places'] ) && is_array( $body['places'] ) ) {
			foreach ( $body['places'] as $place ) {
				if ( ! is_array( $place ) || empty( $place['id'] ) ) {
					continue;
				}
				$results[] = array(
					'place_id' => sanitize_text_field( (string) $place['id'] ),
					'name'     => sanitize_text_field( (string) ( $place['displayName']['text'] ?? '' ) ),
					'address'  => sanitize_text_field( (string) ( $place['formattedAddress'] ?? '' ) ),
					'rating'   => 0.0,
					'reviews'  => 0,
				);
			}
		}

		return array(
			'success' => true,
			'message' => ! empty( $results )
				? sprintf(
					/* translators: %d: number of matching Google listings */
					__( 'Found %d matching Google listing(s).', 'gimmefive' ),
					count( $results )
				)
				: __( 'No matching Google businesses found. Try adding your city or postcode.', 'gimmefive' ),
			'results' => array_slice( $results, 0, 10 ),
		);
	}

	/**
	 * Fetch place summary and latest reviews using the active sync provider (with an atomic lock).
	 *
	 * @param bool $is_manual Whether triggered manually from WP Admin.
	 * @return array{success:bool, message:string, inserted:int, updated:int, skipped:int}
	 */
	public static function run_sync( bool $is_manual = false ): array {
		// Take the lock atomically; an empty token means another sync is already running.
		$token = self::acquire_lock();
		if ( '' === $token ) {
			return array(
				'success'  => false,
				'message'  => __( 'A sync is already running. Please wait a moment and try again.', 'gimmefive' ),
				'inserted' => 0,
				'updated'  => 0,
				'skipped'  => 0,
			);
		}

		try {
			$conn     = GimmeFive_Options::get_group( GimmeFive_Options::OPT_CONNECTION );
			$provider = (string) ( $conn['sync_provider'] ?? 'serpapi' );
			$place_id = trim( (string) ( $conn['place_id'] ?? '' ) );
			$api_key  = self::resolve_api_key( $provider, $conn );

			if ( '' === $place_id || '' === $api_key ) {
				$msg = __( 'Place ID and API Key are required before syncing.', 'gimmefive' );
				self::record_sync_status( 'error', $msg );
				return array(
					'success'  => false,
					'message'  => $msg,
					'inserted' => 0,
					'updated'  => 0,
					'skipped'  => 0,
				);
			}

			// Keep the lock alive before the outgoing API batch starts.
			self::refresh_lock( $token );

			if ( 'serpapi' === $provider ) {
				return self::sync_via_serpapi( $place_id, $api_key, $is_manual );
			}
			if ( 'places' === $provider ) {
				return self::sync_via_places_api( $place_id, $api_key, $is_manual );
			}

			$custom = apply_filters( 'gimmefive_run_custom_sync_provider', null, $provider, $conn, $is_manual );
			if ( is_array( $custom ) ) {
				return $custom;
			}

			$msg = __( 'Unsupported sync provider selected.', 'gimmefive' );
			self::record_sync_status( 'error', $msg );
			return array(
				'success'  => false,
				'message'  => $msg,
				'inserted' => 0,
				'updated'  => 0,
				'skipped'  => 0,
			);
		} finally {
			// Always give the lock back, even when a branch returned early or threw.
			self::release_lock( $token );
		}
	}

	/**
	 * Sync latest reviews and place summary from SerpApi Google Maps Reviews engine.
	 *
	 * @return array{success:bool, message:string, inserted:int, updated:int, skipped:int}
	 */
	private static function sync_via_serpapi( string $place_id, string $api_key, bool $is_manual ): array {
		// Decide before any summary write whether this is the very first successful sync.
		$is_first_sync = ! self::has_successful_sync();

		$res = self::fetch_serpapi_reviews_page( $place_id, $api_key, '' );
		if ( ! $res['success'] ) {
			self::record_sync_status( 'error', $res['message'] );
			return array(
				'success'  => false,
				'message'  => $res['message'],
				'inserted' => 0,
				'updated'  => 0,
				'skipped'  => 0,
			);
		}

		$body    = $res['body'];
		$summary = self::update_summary_from_serpapi( $body, $place_id );
		$counts  = self::ingest_serpapi_reviews( (array) ( $body['reviews'] ?? array() ), $place_id, false, $is_first_sync );

		$msg = sprintf(
			/* translators: 1: inserted count, 2: updated count, 3: skipped count */
			__( 'SerpApi sync complete: %1$d new, %2$d updated, %3$d already stored.', 'gimmefive' ),
			$counts['inserted'],
			$counts['updated'],
			$counts['skipped']
		);
		$summary['last_sync_message'] = $msg;
		GimmeFive_Options::update_group( GimmeFive_Options::OPT_SUMMARY, $summary );

		if ( ! empty( $counts['inserted_ids'] ) ) {
			do_action( 'gimmefive_new_reviews_inserted', $counts['inserted_ids'], $is_manual );
		}
		do_action( 'gimmefive_after_sync_complete', $summary, $counts['inserted_ids'] );

		return array(
			'success'  => true,
			'message'  => $msg,
			'inserted' => $counts['inserted'],
			'updated'  => $counts['updated'],
			'skipped'  => $counts['skipped'],
		);
	}

	/**
	 * Paginate SerpApi Google Maps Reviews to import historical reviews while protecting monthly API quota.
	 * Stops after HISTORY_TIME_BUDGET seconds and saves its position so a later run continues.
	 *
	 * @param int  $max_pages   Page limit for this call.
	 * @param bool $start_fresh Ignore any saved position and start again from the first page.
	 * @return array{success:bool, message:string, inserted:int, updated:int, skipped:int, pages_fetched:int, resumable:bool}
	 */
	public static function run_serpapi_history_import( int $max_pages = 5, bool $start_fresh = false ): array {
		// Take the lock atomically; an empty token means another sync is already running.
		$token = self::acquire_lock();
		if ( '' === $token ) {
			return array(
				'success'       => false,
				'message'       => __( 'A sync is already running. Please wait a moment and try again.', 'gimmefive' ),
				'inserted'      => 0,
				'updated'       => 0,
				'skipped'       => 0,
				'pages_fetched' => 0,
				'resumable'     => false,
			);
		}

		try {
			// Start the wall-clock budget for this call.
			$started_at = microtime( true );
			$conn       = GimmeFive_Options::get_group( GimmeFive_Options::OPT_CONNECTION );
			$place_id   = trim( (string) ( $conn['place_id'] ?? '' ) );
			$api_key    = self::resolve_api_key( 'serpapi', $conn );
			$max_pages  = max( 1, min( 20, $max_pages ) );

			if ( '' === $place_id || '' === $api_key ) {
				$msg = __( 'Place ID and SerpApi API Key are required to import history.', 'gimmefive' );
				return array(
					'success'       => false,
					'message'       => $msg,
					'inserted'      => 0,
					'updated'       => 0,
					'skipped'       => 0,
					'pages_fetched' => 0,
					'resumable'     => false,
				);
			}

			// Continue from the saved position unless the caller asked to start over.
			if ( $start_fresh ) {
				self::clear_resume_state();
				$resume = array();
			} else {
				$resume = self::load_resume_state( $place_id, time() );
			}
			$next_token   = (string) ( $resume['next_page_token'] ?? '' );
			$pages_before = (int) ( $resume['pages_done'] ?? 0 );

			// An import from the first page walks Google's full review list, so it can check the Verified Google badges when it ends.
			if ( '' === $next_token ) {
				GimmeFive_Review_Watch::start_full_pass();
			}
			$natural_end = false;

			$pages_fetched  = 0;
			$total_inserted = 0;
			$total_updated  = 0;
			$total_skipped  = 0;
			$all_ids        = array();
			$stopped_reason = '';
			$reached_end    = false;
			$summary        = GimmeFive_Options::get_group( GimmeFive_Options::OPT_SUMMARY );

			// Count pages in a row that stored nothing new, and keep the previous page's next token for the safety stop.
			$stale_streak = 0;
			$last_token   = '';

			for ( $page = 1; $page <= $max_pages; $page++ ) {
				// Stop before the next request once the time budget is spent; at least one page is always fetched per call.
				if ( $pages_fetched > 0 && self::history_budget_exhausted( $started_at, microtime( true ) ) ) {
					$stopped_reason = __( 'Stopped at the time limit; the import can be continued.', 'gimmefive' );
					break;
				}

				$res = self::fetch_serpapi_reviews_page( $place_id, $api_key, $next_token );
				if ( ! $res['success'] ) {
					if ( 0 === $pages_fetched ) {
						self::record_sync_status( 'error', $res['message'] );
						return array(
							'success'       => false,
							'message'       => $res['message'],
							'inserted'      => 0,
							'updated'       => 0,
							'skipped'       => 0,
							'pages_fetched' => 0,
							'resumable'     => false,
						);
					}
					$stopped_reason = $res['message'] . ' ' . __( 'The import can be continued by running it again.', 'gimmefive' );
					break;
				}

				// Refresh the place summary from the first page this call fetches.
				$is_first_page = 0 === $pages_fetched;
				++$pages_fetched;
				$body = $res['body'];

				if ( $is_first_page ) {
					$summary = self::update_summary_from_serpapi( $body, $place_id );
				}
				// Keep the lock alive: one refresh per fetched page.
				self::refresh_lock( $token );

				$reviews = isset( $body['reviews'] ) && is_array( $body['reviews'] ) ? $body['reviews'] : array();
				// Mark alert_sent=true on historical import so old low-star reviews do not flood admin inbox.
				$counts = self::ingest_serpapi_reviews( $reviews, $place_id, true );

				$total_inserted += $counts['inserted'];
				$total_updated  += $counts['updated'];
				$total_skipped  += $counts['skipped'];
				$all_ids         = array_merge( $all_ids, $counts['inserted_ids'] );

				$next_token = sanitize_text_field( (string) ( $body['serpapi_pagination']['next_page_token'] ?? '' ) );

				// Track consecutive pages that stored nothing new; already-stored pages alone do not end the import.
				if ( 0 === $counts['inserted'] && 0 === $counts['updated'] ) {
					++$stale_streak;
				} else {
					$stale_streak = 0;
				}

				// Stop when this page returned no reviews at all.
				if ( empty( $reviews ) ) {
					$stopped_reason = __( 'Reached the end of available Google reviews.', 'gimmefive' );
					$reached_end    = true;
					$natural_end    = true;
					break;
				}

				// Stop when Google returns no next page token.
				if ( '' === $next_token ) {
					$stopped_reason = __( 'Reached the end of available Google reviews.', 'gimmefive' );
					$reached_end    = true;
					$natural_end    = true;
					break;
				}

				// Safety stop: 5 stale pages in a row with the same token again means the API is looping.
				if ( $stale_streak >= 5 && $next_token === $last_token ) {
					$stopped_reason = __( 'Stopped early after reaching already-stored reviews.', 'gimmefive' );
					$reached_end    = true;
					break;
				}

				$last_token = $next_token;

				// Stop at the page limit; the saved position below lets the next run continue.
				if ( $page >= $max_pages ) {
					$stopped_reason = __( 'Stopped at the page limit; run the import again to continue.', 'gimmefive' );
				}
			}

			// Only a real end of Google's list (not the safety stop) proves which badged reviews Google does not list.
			if ( $natural_end ) {
				GimmeFive_Review_Watch::finish_full_pass( $place_id );
			}

			// Save where to continue when pages remain; otherwise forget the saved position.
			$resumable = '' !== $next_token && ! $reached_end;
			if ( $resumable ) {
				self::save_resume_state( $place_id, $next_token, $pages_before + $pages_fetched, time() );
			} else {
				self::clear_resume_state();
			}

			$msg = sprintf(
				/* translators: 1: pages count, 2: inserted count, 3: updated count, 4: skipped count */
				__( 'History import (%1$d page(s)): %2$d new, %3$d updated, %4$d already stored.', 'gimmefive' ),
				$pages_fetched,
				$total_inserted,
				$total_updated,
				$total_skipped
			);
			if ( '' !== $stopped_reason ) {
				$msg .= ' ' . $stopped_reason;
			}

			$summary['last_sync_at']      = current_time( 'mysql', true );
			$summary['last_sync_status']  = 'success';
			$summary['last_sync_message'] = $msg;
			GimmeFive_Options::update_group( GimmeFive_Options::OPT_SUMMARY, $summary );

			do_action( 'gimmefive_after_sync_complete', $summary, $all_ids );

			return array(
				'success'       => true,
				'message'       => $msg,
				'inserted'      => $total_inserted,
				'updated'       => $total_updated,
				'skipped'       => $total_skipped,
				'pages_fetched' => $pages_fetched,
				'resumable'     => $resumable,
			);
		} finally {
			// Always give the lock back, even when a branch returned early or threw.
			self::release_lock( $token );
		}
	}

	// Try to take the sync lock atomically; returns our token, or '' when a fresh lock belongs to another run.
	public static function acquire_lock(): string {
		$token = bin2hex( random_bytes( 16 ) );
		// add_option only succeeds when the option does not exist yet, so two runs cannot both take the lock.
		if ( add_option( self::LOCK_OPTION, $token . '|' . time(), '', false ) ) {
			return $token;
		}

		// The lock already exists: a fresh one means another run is active.
		$stored = (string) get_option( self::LOCK_OPTION, '' );
		if ( time() - self::lock_timestamp( $stored ) < self::LOCK_STALE_SECONDS ) {
			return '';
		}

		// The lock is older than the stale limit, so a crashed run left it behind; replace it.
		delete_option( self::LOCK_OPTION );
		return add_option( self::LOCK_OPTION, $token . '|' . time(), '', false ) ? $token : '';
	}

	// Extend our lock's timestamp so a long batch is not treated as stale; does nothing if another run owns it.
	public static function refresh_lock( string $token ): void {
		if ( '' === $token ) {
			return;
		}
		$stored = (string) get_option( self::LOCK_OPTION, '' );
		// Only refresh when the stored lock still carries our token.
		if ( self::lock_owner( $stored ) !== $token ) {
			return;
		}
		update_option( self::LOCK_OPTION, $token . '|' . time(), false );
	}

	// Release the sync lock, but only when the stored lock still carries our token.
	public static function release_lock( string $token ): void {
		if ( '' === $token ) {
			return;
		}
		// Deleting only our own lock means a lock that was replaced after going stale is never removed by mistake.
		if ( self::lock_owner( (string) get_option( self::LOCK_OPTION, '' ) ) === $token ) {
			delete_option( self::LOCK_OPTION );
		}
	}

	// Read the token part of a stored "token|time" lock value.
	public static function lock_owner( string $stored ): string {
		$parts = explode( '|', $stored, 2 );
		return (string) $parts[0];
	}

	// Read the unix time part of a stored "token|time" lock value; 0 when missing or malformed.
	public static function lock_timestamp( string $stored ): int {
		$parts = explode( '|', $stored, 2 );
		return isset( $parts[1] ) ? (int) $parts[1] : 0;
	}

	// Choose the SerpApi or Places key: a non-empty wp-config constant wins, then the stored key.
	public static function resolve_api_key( string $provider, array $conn ): string {
		$const = 'serpapi' === $provider ? 'GIMMEFIVE_SERPAPI_KEY' : ( 'places' === $provider ? 'GIMMEFIVE_PLACES_API_KEY' : '' );
		// Use the constant only when it is defined and not empty; the key value itself is never logged.
		if ( '' !== $const && defined( $const ) && '' !== trim( (string) constant( $const ) ) ) {
			return trim( (string) constant( $const ) );
		}

		if ( 'places' === $provider ) {
			return trim( (string) ( $conn['places_api_key'] ?? '' ) );
		}
		if ( 'serpapi' === $provider ) {
			return trim( (string) ( $conn['serpapi_api_key'] ?? '' ) );
		}
		return (string) apply_filters( 'gimmefive_provider_api_key', '', $provider, $conn );
	}

	// Report whether any earlier sync finished successfully (status and time both recorded).
	public static function has_successful_sync(): bool {
		$summary = GimmeFive_Options::get_group( GimmeFive_Options::OPT_SUMMARY );
		return 'success' === (string) ( $summary['last_sync_status'] ?? '' ) && '' !== (string) ( $summary['last_sync_at'] ?? '' );
	}

	// Decide whether a new review's alert email is suppressed: always on the first sync, and for reviews older than 14 days.
	public static function should_suppress_alert( bool $is_first_sync, int $review_timestamp ): bool {
		// The first sync imports existing history, so none of it should send an alert.
		if ( $is_first_sync ) {
			return true;
		}
		// A review with no usable date is not treated as old.
		if ( $review_timestamp <= 0 ) {
			return false;
		}
		return $review_timestamp < time() - self::ALERT_AGE_SECONDS;
	}

	// Decide whether the history import has used up its wall-clock budget.
	public static function history_budget_exhausted( float $started_at, float $now ): bool {
		return ( $now - $started_at ) >= self::HISTORY_TIME_BUDGET;
	}

	// Check whether a saved history position is for this place, still has a next token, and is under 24 hours old.
	public static function resume_state_is_usable( array $state, string $place_id, int $now ): bool {
		if ( (string) ( $state['place_id'] ?? '' ) !== $place_id ) {
			return false;
		}
		if ( '' === (string) ( $state['next_page_token'] ?? '' ) ) {
			return false;
		}
		$saved_at = (int) ( $state['saved_at'] ?? 0 );
		return $saved_at > 0 && $now >= $saved_at && ( $now - $saved_at ) < self::RESUME_MAX_AGE;
	}

	// Read the saved history position; discard it when it is for another place or too old.
	public static function load_resume_state( string $place_id, int $now ): array {
		$state = get_option( self::RESUME_OPTION, array() );
		if ( ! is_array( $state ) || empty( $state ) ) {
			return array();
		}
		if ( ! self::resume_state_is_usable( $state, $place_id, $now ) ) {
			delete_option( self::RESUME_OPTION );
			return array();
		}
		return $state;
	}

	// Store where an unfinished history import should continue (not autoloaded).
	public static function save_resume_state( string $place_id, string $next_token, int $pages_done, int $now ): void {
		update_option(
			self::RESUME_OPTION,
			array(
				'place_id'        => $place_id,
				'next_page_token' => $next_token,
				'pages_done'      => $pages_done,
				'saved_at'        => $now,
			),
			false
		);
	}

	// Forget any saved history position (import finished or was restarted).
	public static function clear_resume_state(): void {
		delete_option( self::RESUME_OPTION );
	}

	/**
	 * Request a single page of reviews from SerpApi engine=google_maps_reviews.
	 *
	 * @return array{success:bool, message:string, body:array<string, mixed>}
	 */
	private static function fetch_serpapi_reviews_page( string $place_id, string $api_key, string $next_page_token ): array {
		$args = array(
			'engine'   => 'google_maps_reviews',
			'place_id' => $place_id,
			'sort_by'  => 'newestFirst',
			'api_key'  => $api_key,
		);
		if ( '' !== $next_page_token ) {
			$args['next_page_token'] = $next_page_token;
		}

		$response = wp_remote_get(
			add_query_arg( $args, 'https://serpapi.com/search.json' ),
			array( 'timeout' => 20 )
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'success' => false,
				'message' => sprintf(
					/* translators: %s: HTTP connection error message */
					__( 'Connection error: %s', 'gimmefive' ),
					$response->get_error_message()
				),
				'body'    => array(),
			);
		}

		$code = wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( $code < 200 || $code >= 300 || ! is_array( $body ) || ! empty( $body['error'] ) ) {
			$err = is_array( $body ) && ! empty( $body['error'] ) ? (string) $body['error'] : sprintf( 'HTTP %d', $code );
			return array(
				'success' => false,
				'message' => sprintf(
					/* translators: %s: SerpApi error message */
					__( 'SerpApi error: %s', 'gimmefive' ),
					$err
				),
				'body'    => array(),
			);
		}

		return array(
			'success' => true,
			'message' => '',
			'body'    => $body,
		);
	}

	/**
	 * Decide which address to keep in the business summary after a sync.
	 *
	 * Google's address fills an empty address, or replaces the old one when the Place ID changed; an address
	 * the owner typed or edited is not overwritten on every sync.
	 *
	 * @param string $existing         Address already saved.
	 * @param string $from_google      Address Google sent (may be empty).
	 * @param string $synced_place_id  Place ID of the last sync.
	 * @param string $place_id         Place ID of this sync.
	 */
	public static function merge_place_address( string $existing, string $from_google, string $synced_place_id, string $place_id ): string {
		$from_google = trim( $from_google );
		// Google sent nothing, so keep what is saved.
		if ( '' === $from_google ) {
			return $existing;
		}
		// Nothing saved yet, or this is a different business than last time: use Google's address.
		if ( '' === trim( $existing ) || $synced_place_id !== $place_id ) {
			return mb_substr( $from_google, 0, 250 );
		}
		return $existing;
	}

	/**
	 * Save place summary fields returned by SerpApi and auto-fill blank business details.
	 *
	 * @param array<string, mixed> $body     Decoded SerpApi JSON.
	 * @param string               $place_id Place ID.
	 * @return array<string, mixed>
	 */
	private static function update_summary_from_serpapi( array $body, string $place_id ): array {
		$place_info = isset( $body['place_info'] ) && is_array( $body['place_info'] ) ? $body['place_info'] : array();
		$summary    = GimmeFive_Options::get_group( GimmeFive_Options::OPT_SUMMARY );

		$place_name = sanitize_text_field( (string) ( $place_info['title'] ?? $summary['place_name'] ?? '' ) );
		$phone      = sanitize_text_field( (string) ( $place_info['phone'] ?? '' ) );
		$address    = sanitize_textarea_field( (string) ( $place_info['address'] ?? '' ) );

		$summary['google_total_count'] = absint( $place_info['reviews'] ?? $summary['google_total_count'] ?? 0 );
		$summary['google_avg_rating']  = isset( $place_info['rating'] ) ? round( (float) $place_info['rating'], 2 ) : (float) ( $summary['google_avg_rating'] ?? 0.0 );
		$summary['place_name']         = $place_name;
		// Reset the listing link when it is empty or was saved for a different Place ID, so it never points at the old business.
		if ( empty( $summary['google_maps_uri'] ) || (string) ( $summary['synced_place_id'] ?? '' ) !== $place_id ) {
			$summary['google_maps_uri'] = 'https://search.google.com/local/reviews?placeid=' . rawurlencode( $place_id );
		}
		// Keep Google's address in the business summary (before synced_place_id changes below).
		$summary['place_address']   = self::merge_place_address( (string) ( $summary['place_address'] ?? '' ), $address, (string) ( $summary['synced_place_id'] ?? '' ), $place_id );
		$summary['synced_place_id'] = $place_id;
		$summary['last_sync_at']     = current_time( 'mysql', true );
		$summary['last_sync_status'] = 'success';

		self::maybe_autofill_business_details( $place_name, $phone, $address );

		return $summary;
	}

	/**
	 * Normalize and upsert an array of SerpApi review items.
	 *
	 * @param array<int, mixed> $reviews          SerpApi reviews list.
	 * @param string            $place_id         Place ID.
	 * @param bool              $suppress_alerts  Whether to mark alert_sent=true on insert.
	 * @param bool              $is_first_sync    Whether no earlier successful sync exists (suppresses alerts).
	 * @return array{inserted:int, updated:int, skipped:int, inserted_ids:array<int, int>}
	 */
	private static function ingest_serpapi_reviews( array $reviews, string $place_id, bool $suppress_alerts, bool $is_first_sync = false ): array {
		$inserted     = 0;
		$updated      = 0;
		$skipped      = 0;
		$inserted_ids = array();

		foreach ( $reviews as $rev ) {
			if ( ! is_array( $rev ) ) {
				continue;
			}

			$google_review_id = sanitize_text_field( (string) ( $rev['review_id'] ?? '' ) );
			$author_name      = sanitize_text_field( (string) ( $rev['user']['name'] ?? __( 'Google User', 'gimmefive' ) ) );
			$rating           = max( 1, min( 5, absint( $rev['rating'] ?? 5 ) ) );

			$review_text = '';
			if ( ! empty( $rev['extracted_snippet']['original'] ) ) {
				$review_text = (string) $rev['extracted_snippet']['original'];
			} elseif ( ! empty( $rev['snippet'] ) ) {
				$review_text = (string) $rev['snippet'];
			}
			$review_text = sanitize_textarea_field( $review_text );

			$raw_date    = (string) ( $rev['iso_date'] ?? $rev['date'] ?? '' );
			$review_date = GimmeFive_Repository::normalize_datetime( $raw_date );

			$owner_reply = sanitize_textarea_field( (string) ( $rev['response']['snippet'] ?? '' ) );
			$raw_rdate   = (string) ( $rev['response']['iso_date'] ?? $rev['response']['date'] ?? '' );
			$reply_date  = '' !== trim( $raw_rdate ) ? GimmeFive_Repository::normalize_datetime( $raw_rdate ) : '';

			$hash          = GimmeFive_Repository::build_hash( $author_name, $review_date, $review_text, $rating );
			$avatar_key    = '' !== $google_review_id ? hash( 'sha256', $google_review_id ) : $hash;
			$remote_avatar = (string) ( $rev['user']['thumbnail'] ?? '' );
			$local_avatar  = '' !== $remote_avatar ? self::cache_avatar_locally( $remote_avatar, $avatar_key ) : '';

			// Old reviews and first-sync imports are inserted with alert_sent=1 so no alert email goes out.
			$review_ts = (int) strtotime( $review_date );
			$result    = GimmeFive_Repository::upsert_review(
				array(
					'review_hash'         => $hash,
					'google_review_id'    => $google_review_id,
					'place_id'            => $place_id,
					'review_url'          => (string) ( $rev['link'] ?? '' ),
					'author_name'         => $author_name,
					'author_avatar_local' => $local_avatar,
					'rating'              => $rating,
					'review_text'         => $review_text,
					'review_date'         => $review_date,
					'owner_reply'         => $owner_reply,
					'reply_date'          => $reply_date,
					'source'              => 'serpapi',
					'is_visible'          => true,
					'alert_sent'          => $suppress_alerts || self::should_suppress_alert( $is_first_sync, $review_ts ),
				)
			);

			if ( 'inserted' === $result['action'] && $result['post_id'] > 0 ) {
				++$inserted;
				$inserted_ids[] = $result['post_id'];
			} elseif ( 'updated' === $result['action'] ) {
				++$updated;
			} else {
				++$skipped;
			}
		}

		return array(
			'inserted'     => $inserted,
			'updated'      => $updated,
			'skipped'      => $skipped,
			'inserted_ids' => $inserted_ids,
		);
	}

	/**
	 * Fetch place rating, review count, and featured reviews from Google Places API (New).
	 *
	 * @return array{success:bool, message:string, inserted:int, updated:int, skipped:int}
	 */
	private static function sync_via_places_api( string $place_id, string $api_key, bool $is_manual ): array {
		// Decide before any summary write whether this is the very first successful sync.
		$is_first_sync = ! self::has_successful_sync();

		$endpoint = 'https://places.googleapis.com/v1/places/' . rawurlencode( $place_id );
		$response = wp_remote_get(
			$endpoint,
			array(
				'timeout' => 15,
				'headers' => array(
					'X-Goog-Api-Key'   => $api_key,
					'X-Goog-FieldMask' => 'id,displayName,googleMapsUri,formattedAddress,nationalPhoneNumber,rating,userRatingCount,reviews',
					'Accept'           => 'application/json',
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			$msg = sprintf(
				/* translators: %s: HTTP connection error message */
				__( 'Connection error: %s', 'gimmefive' ),
				$response->get_error_message()
			);
			self::record_sync_status( 'error', $msg );
			return array(
				'success'  => false,
				'message'  => $msg,
				'inserted' => 0,
				'updated'  => 0,
				'skipped'  => 0,
			);
		}

		$code = wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( $code < 200 || $code >= 300 || ! is_array( $body ) ) {
			$api_err = is_array( $body ) && ! empty( $body['error']['message'] )
				? (string) $body['error']['message']
				: sprintf( 'HTTP %d', $code );
			$msg     = sprintf(
				/* translators: %s: Google Places API error message */
				__( 'Google Places API error: %s', 'gimmefive' ),
				$api_err
			);
			self::record_sync_status( 'error', $msg );
			return array(
				'success'  => false,
				'message'  => $msg,
				'inserted' => 0,
				'updated'  => 0,
				'skipped'  => 0,
			);
		}

		$place_name = sanitize_text_field( (string) ( $body['displayName']['text'] ?? '' ) );
		$phone      = sanitize_text_field( (string) ( $body['nationalPhoneNumber'] ?? '' ) );
		$address    = sanitize_textarea_field( (string) ( $body['formattedAddress'] ?? '' ) );

		$summary                       = GimmeFive_Options::get_group( GimmeFive_Options::OPT_SUMMARY );
		$summary['google_total_count'] = absint( $body['userRatingCount'] ?? 0 );
		$summary['google_avg_rating']  = isset( $body['rating'] ) ? round( (float) $body['rating'], 2 ) : 0.0;
		$summary['place_name']         = $place_name;
		// Keep the stored listing URL when Google sends none, so an empty value never overwrites it.
		$maps_uri = esc_url_raw( (string) ( $body['googleMapsUri'] ?? '' ) );
		if ( '' !== $maps_uri ) {
			$summary['google_maps_uri'] = $maps_uri;
		} elseif ( (string) ( $summary['synced_place_id'] ?? '' ) !== $place_id ) {
			// No link from Google and the Place ID changed: use the reviews page of the new place instead of the old link.
			$summary['google_maps_uri'] = 'https://search.google.com/local/reviews?placeid=' . rawurlencode( $place_id );
		}
		// Keep Google's address in the business summary (before synced_place_id changes below).
		$summary['place_address']   = self::merge_place_address( (string) ( $summary['place_address'] ?? '' ), $address, (string) ( $summary['synced_place_id'] ?? '' ), $place_id );
		$summary['synced_place_id'] = $place_id;
		$summary['last_sync_at']     = current_time( 'mysql', true );
		$summary['last_sync_status'] = 'success';

		self::maybe_autofill_business_details( $place_name, $phone, $address );

		$inserted_ids = array();
		$inserted     = 0;
		$updated      = 0;
		$skipped      = 0;

		$reviews = isset( $body['reviews'] ) && is_array( $body['reviews'] ) ? $body['reviews'] : array();
		foreach ( $reviews as $rev ) {
			if ( ! is_array( $rev ) ) {
				continue;
			}

			$google_review_id = sanitize_text_field( (string) ( $rev['name'] ?? '' ) );
			$author_name      = sanitize_text_field( (string) ( $rev['authorAttribution']['displayName'] ?? __( 'Google User', 'gimmefive' ) ) );
			$rating           = max( 1, min( 5, absint( $rev['rating'] ?? 5 ) ) );
			$review_text      = '';
			if ( ! empty( $rev['originalText']['text'] ) ) {
				$review_text = (string) $rev['originalText']['text'];
			} elseif ( ! empty( $rev['text']['text'] ) ) {
				$review_text = (string) $rev['text']['text'];
			}
			$review_text = sanitize_textarea_field( $review_text );
			$review_date = GimmeFive_Repository::normalize_datetime( (string) ( $rev['publishTime'] ?? '' ) );
			$hash        = GimmeFive_Repository::build_hash( $author_name, $review_date, $review_text, $rating );

			$avatar_key    = '' !== $google_review_id ? hash( 'sha256', $google_review_id ) : $hash;
			$remote_avatar = (string) ( $rev['authorAttribution']['photoUri'] ?? '' );
			$local_avatar  = '' !== $remote_avatar ? self::cache_avatar_locally( $remote_avatar, $avatar_key ) : '';

			// Same alert baseline as the SerpApi path: first-sync and old reviews are inserted with alert_sent=1.
			$review_ts = (int) strtotime( $review_date );
			$result    = GimmeFive_Repository::upsert_review(
				array(
					'review_hash'         => $hash,
					'google_review_id'    => $google_review_id,
					'place_id'            => $place_id,
					'review_url'          => (string) ( $rev['googleMapsUri'] ?? '' ),
					'author_name'         => $author_name,
					'author_avatar_local' => $local_avatar,
					'rating'              => $rating,
					'review_text'         => $review_text,
					'review_date'         => $review_date,
					'source'              => 'places_api',
					'is_visible'          => true,
					'alert_sent'          => self::should_suppress_alert( $is_first_sync, $review_ts ),
				)
			);

			if ( 'inserted' === $result['action'] && $result['post_id'] > 0 ) {
				++$inserted;
				$inserted_ids[] = $result['post_id'];
			} elseif ( 'updated' === $result['action'] ) {
				++$updated;
			} else {
				++$skipped;
			}
		}

		$msg = sprintf(
			/* translators: 1: inserted count, 2: updated count, 3: skipped count */
			__( 'Places API sync complete: %1$d new, %2$d updated, %3$d already stored.', 'gimmefive' ),
			$inserted,
			$updated,
			$skipped
		);
		$summary['last_sync_message'] = $msg;
		GimmeFive_Options::update_group( GimmeFive_Options::OPT_SUMMARY, $summary );

		if ( ! empty( $inserted_ids ) ) {
			do_action( 'gimmefive_new_reviews_inserted', $inserted_ids, $is_manual );
		}
		do_action( 'gimmefive_after_sync_complete', $summary, $inserted_ids );

		return array(
			'success'  => true,
			'message'  => $msg,
			'inserted' => $inserted,
			'updated'  => $updated,
			'skipped'  => $skipped,
		);
	}

	/**
	 * Auto-fill gateway_business_name, schema_phone, and schema_address on sync only when currently empty.
	 */
	private static function maybe_autofill_business_details( string $name, string $phone, string $address ): void {
		if ( '' !== trim( $name ) ) {
			$growth = GimmeFive_Options::get_group( GimmeFive_Options::OPT_GROWTH );
			if ( '' === trim( (string) ( $growth['gateway_business_name'] ?? '' ) ) ) {
				$growth['gateway_business_name'] = sanitize_text_field( $name );
				GimmeFive_Options::update_group( GimmeFive_Options::OPT_GROWTH, $growth );
			}
		}

		if ( '' !== trim( $phone ) || '' !== trim( $address ) ) {
			$design  = GimmeFive_Options::get_group( GimmeFive_Options::OPT_DESIGN );
			$changed = false;
			if ( '' !== trim( $phone ) && '' === trim( (string) ( $design['schema_phone'] ?? '' ) ) ) {
				$design['schema_phone'] = sanitize_text_field( $phone );
				$changed                = true;
			}
			if ( '' !== trim( $address ) && '' === trim( (string) ( $design['schema_address'] ?? '' ) ) ) {
				$design['schema_address'] = sanitize_textarea_field( $address );
				$changed                  = true;
			}
			if ( $changed ) {
				GimmeFive_Options::update_group( GimmeFive_Options::OPT_DESIGN, $design );
			}
		}
	}

	/**
	 * Check whether a host is googleusercontent.com, ggpht.com, or a subdomain of one of them (list is filterable).
	 *
	 * @param string $host Host name from the avatar URL.
	 */
	private static function is_allowed_avatar_host( string $host ): bool {
		// Compare in lowercase so GOOGLEUSERCONTENT.COM matches too.
		$host = strtolower( $host );
		if ( '' === $host ) {
			return false;
		}

		// Sites may extend the allowed base domains with the gimmefive_avatar_hosts filter.
		// Nothing is loaded from these hosts: they are the only places a reviewer photo may be downloaded from.
		$allowed = apply_filters( 'gimmefive_avatar_hosts', array( 'googleusercontent.com', 'ggpht.com' ) ); // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent
		if ( ! is_array( $allowed ) ) {
			return false;
		}

		// Accept the base domain itself, or any subdomain with a leading dot before the base.
		foreach ( $allowed as $base ) {
			$base = strtolower( (string) $base );
			if ( '' === $base ) {
				continue;
			}
			if ( $host === $base || str_ends_with( $host, '.' . $base ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Download and store a Google reviewer avatar inside /wp-content/uploads/gimmefive-avatars/.
	 */
	public static function cache_avatar_locally( string $remote_url, string $hash ): string {
		$remote_url = esc_url_raw( trim( $remote_url ) );
		// Refuse anything that is not an https URL.
		if ( '' === $remote_url || 0 !== strpos( $remote_url, 'https://' ) ) {
			return '';
		}

		// Refuse the URL when its host is not on the allowed avatar host list (blocks SSRF to other hosts).
		$url_parts = wp_parse_url( $remote_url );
		if ( ! is_array( $url_parts ) || empty( $url_parts['host'] ) || ! self::is_allowed_avatar_host( (string) $url_parts['host'] ) ) {
			return '';
		}

		$upload = wp_upload_dir();
		if ( ! empty( $upload['error'] ) || empty( $upload['basedir'] ) || empty( $upload['baseurl'] ) ) {
			return '';
		}

		$dir_path = trailingslashit( $upload['basedir'] ) . 'gimmefive-avatars';
		$dir_url  = trailingslashit( $upload['baseurl'] ) . 'gimmefive-avatars';

		if ( ! is_dir( $dir_path ) ) {
			wp_mkdir_p( $dir_path );
			// Add silent index file to prevent directory listing.
			@file_put_contents( trailingslashit( $dir_path ) . 'index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}

		$safe_hash = preg_replace( '/[^a-f0-9]/', '', $hash );
		if ( '' === $safe_hash ) {
			return '';
		}

		// Reuse existing cached image if already downloaded on an earlier sync.
		foreach ( array( 'jpg', 'png', 'webp' ) as $ext ) {
			$existing = trailingslashit( $dir_path ) . $safe_hash . '.' . $ext;
			if ( file_exists( $existing ) ) {
				return trailingslashit( $dir_url ) . $safe_hash . '.' . $ext;
			}
		}

		// Fetch the avatar safely: no redirects, 10 second timeout and a 1 MB response cap.
		$res = wp_safe_remote_get(
			$remote_url,
			array(
				'timeout'             => 10,
				'redirection'         => 0,
				'limit_response_size' => 1048576,
			)
		);
		if ( is_wp_error( $res ) || 200 !== wp_remote_retrieve_response_code( $res ) ) {
			return '';
		}

		$bytes = wp_remote_retrieve_body( $res );
		if ( '' === $bytes || strlen( $bytes ) > 1048576 ) {
			return '';
		}

		// Validate actual image payload before writing to uploads.
		$img_info = @getimagesizefromstring( $bytes );
		if ( ! is_array( $img_info ) || empty( $img_info['mime'] ) ) {
			return '';
		}

		$ext_map = array(
			'image/jpeg' => 'jpg',
			'image/png'  => 'png',
			'image/webp' => 'webp',
		);
		$ext     = $ext_map[ $img_info['mime'] ] ?? '';
		if ( '' === $ext ) {
			return '';
		}

		$file_path = trailingslashit( $dir_path ) . $safe_hash . '.' . $ext;
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		if ( false === @file_put_contents( $file_path, $bytes ) ) {
			return '';
		}

		return trailingslashit( $dir_url ) . $safe_hash . '.' . $ext;
	}

	/**
	 * Record last sync error/status without wiping existing place summary counts.
	 */
	private static function record_sync_status( string $status, string $message ): void {
		$summary                      = GimmeFive_Options::get_group( GimmeFive_Options::OPT_SUMMARY );
		$summary['last_sync_at']      = current_time( 'mysql', true );
		$summary['last_sync_status']  = $status;
		$summary['last_sync_message'] = sanitize_text_field( $message );
		GimmeFive_Options::update_group( GimmeFive_Options::OPT_SUMMARY, $summary );
	}
}
