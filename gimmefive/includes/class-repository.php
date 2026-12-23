<?php
/**
 * Review storage, query abstraction, sorting, and deterministic deduplication.
 *
 * @package GimmeFive
 */

defined( 'ABSPATH' ) || exit;

class GimmeFive_Repository {

	/**
	 * Option name that stores fingerprints of reviews the owner permanently removed, so a sync never brings them back.
	 */
	public const OPT_REMOVED = 'gimmefive_removed';

	/**
	 * Option name that stores the version of the duplicate-fingerprint formula used by stored reviews.
	 */
	public const OPT_HASH_VERSION = 'gimmefive_hash_version';

	/**
	 * Current version of the duplicate-fingerprint formula (2 = author + rating + text, date only for text-less reviews).
	 */
	public const HASH_VERSION = 2;

	/**
	 * Option that holds the cache version; bumping it makes every stored front-end cache entry stale.
	 */
	public const OPT_CACHE_VERSION = 'gimmefive_cache_version';

	/**
	 * Transient that caches the local review aggregate (counts, average, per-star distribution).
	 */
	public const TRANSIENT_SUMMARY = 'gimmefive_summary_cache';

	/**
	 * Lifetime of the summary cache in seconds (12 hours).
	 */
	public const SUMMARY_CACHE_TTL = 43200;

	/**
	 * Post meta key that stores the trimmed length of the review text, used by the short-review filters.
	 */
	public const META_TEXT_LEN = 'gf_text_len';

	/**
	 * Build a deterministic SHA-256 hash so API syncs, CSV/JSON imports, AI agents, and manual entries never duplicate.
	 * The date is left out when the review has text, because copied reviews often only have an approximate date.
	 */
	public static function build_hash( string $author_name, string $review_date, string $review_text, int $rating = 0 ): string {
		$norm_author = strtolower( trim( preg_replace( '/\s+/', ' ', $author_name ) ?? '' ) );
		$norm_text   = strtolower( trim( preg_replace( '/\s+/', ' ', $review_text ) ?? '' ) );
		// Text-less (rating-only) reviews have nothing else to tell them apart, so their day is part of the fingerprint.
		$norm_date = '' === $norm_text ? substr( trim( $review_date ), 0, 10 ) : '';

		return hash( 'sha256', $norm_author . '|' . max( 0, min( 5, $rating ) ) . '|' . $norm_text . '|' . $norm_date );
	}

	/**
	 * Find an existing gimmefive_review post ID by its Google review ID (trash only when asked).
	 */
	public static function find_by_google_review_id( string $google_review_id, bool $include_trash = false ): int {
		$google_review_id = trim( $google_review_id );
		if ( '' === $google_review_id ) {
			return 0;
		}
		$ids = get_posts(
			array(
				'post_type'      => GIMMEFIVE_CPT,
				'post_status'    => $include_trash ? array( 'publish', 'draft', 'pending', 'private', 'trash' ) : array( 'publish', 'draft' ),
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_query'     => array(
					array(
						'key'   => 'google_review_id',
						'value' => $google_review_id,
					),
				),
			)
		);
		return ! empty( $ids ) ? (int) $ids[0] : 0;
	}

	/**
	 * Find an existing gimmefive_review post ID by its deterministic review_hash (trash only when asked).
	 */
	public static function find_by_hash( string $hash, bool $include_trash = false ): int {
		if ( '' === $hash ) {
			return 0;
		}
		$ids = get_posts(
			array(
				'post_type'      => GIMMEFIVE_CPT,
				'post_status'    => $include_trash ? array( 'publish', 'draft', 'pending', 'private', 'trash' ) : array( 'publish', 'draft' ),
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				// The current fingerprint or the first one kept from before an edit.
				'meta_query'     => array(
					'relation' => 'OR',
					array(
						'key'   => 'review_hash',
						'value' => $hash,
					),
					array(
						'key'   => 'review_hash_orig',
						'value' => $hash,
					),
				),
			)
		);
		return ! empty( $ids ) ? (int) $ids[0] : 0;
	}

	/**
	 * Find an existing gimmefive_review post ID by review_hash across publish, draft, and trash statuses.
	 */
	public static function find_by_hash_any_status( string $hash ): int {
		if ( '' === $hash ) {
			return 0;
		}
		$ids = get_posts(
			array(
				'post_type'      => GIMMEFIVE_CPT,
				'post_status'    => array( 'publish', 'draft', 'trash' ),
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				// The current fingerprint or the first one kept from before an edit.
				'meta_query'     => array(
					'relation' => 'OR',
					array(
						'key'   => 'review_hash',
						'value' => $hash,
					),
					array(
						'key'   => 'review_hash_orig',
						'value' => $hash,
					),
				),
			)
		);
		return ! empty( $ids ) ? (int) $ids[0] : 0;
	}

	/**
	 * One-time upgrade: recompute every stored review fingerprint with the current formula so old reviews are not added again as duplicates.
	 */
	public static function maybe_migrate_hashes(): void {
		if ( (int) get_option( self::OPT_HASH_VERSION, 0 ) >= self::HASH_VERSION ) {
			return;
		}
		// Run only in the admin, cron or WP-CLI (where syncs and imports happen), never on visitor page loads.
		if ( ! self::is_back_office_request() ) {
			return;
		}
		// Prevent two requests from running the upgrade at the same time.
		if ( false === get_transient( 'gimmefive_hash_migrating' ) ) {
			set_transient( 'gimmefive_hash_migrating', 1, 5 * MINUTE_IN_SECONDS );
		} else {
			return;
		}

		$started = time();
		$ids     = get_posts(
			array(
				'post_type'      => GIMMEFIVE_CPT,
				'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'trash' ),
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'no_found_rows'  => true,
			)
		);
		$cursor  = (int) get_option( 'gimmefive_hash_cursor', 0 );
		$done    = true;

		foreach ( $ids as $id ) {
			$id = (int) $id;
			if ( $id <= $cursor ) {
				continue;
			}
			// Stop after about 20 seconds; the next request carries on from the saved position.
			if ( time() - $started > 20 ) {
				$done = false;
				break;
			}
			$new_hash = self::build_hash(
				(string) get_post_meta( $id, 'author_name', true ),
				(string) get_post_meta( $id, 'review_date', true ),
				(string) get_post_meta( $id, 'review_text', true ),
				absint( get_post_meta( $id, 'rating', true ) )
			);
			update_post_meta( $id, 'review_hash', wp_slash( $new_hash ) );
			$cursor = $id;
		}

		if ( $done ) {
			// Old removed-review fingerprints use the old formula and no longer match, so only Google IDs are kept.
			$kept = array_filter(
				self::get_removed_list(),
				static function ( string $entry ): bool {
					return 0 === strpos( $entry, 'g:' );
				}
			);
			update_option( self::OPT_REMOVED, array_values( $kept ), false );
			delete_option( 'gimmefive_hash_cursor' );
			update_option( self::OPT_HASH_VERSION, self::HASH_VERSION, true );
		} else {
			update_option( 'gimmefive_hash_cursor', $cursor, false );
		}
		delete_transient( 'gimmefive_hash_migrating' );
	}

	/**
	 * Tell whether this request is an admin screen, a cron run or WP-CLI, where slow one-time upgrades may run.
	 */
	private static function is_back_office_request(): bool {
		return is_admin() || wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI );
	}

	/**
	 * Register the one-time verified-flag upgrade on WordPress init (call once from the plugin bootstrap).
	 */
	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'maybe_flag_existing_verified' ), 21 );

		// Keep the cached summary in step with review changes and summary/design settings.
		add_action( 'updated_post_meta', array( __CLASS__, 'on_review_meta_changed' ), 10, 3 );
		add_action( 'added_post_meta', array( __CLASS__, 'on_review_meta_changed' ), 10, 3 );
		add_action( 'deleted_post_meta', array( __CLASS__, 'on_review_meta_changed' ), 10, 3 );
		add_action( 'transition_post_status', array( __CLASS__, 'on_review_status_changed' ), 10, 3 );
		add_action( 'deleted_post', array( __CLASS__, 'on_review_deleted' ), 10, 2 );
		// Remember a trashed review's fingerprints just before WordPress empties the Trash, so a sync cannot bring it back.
		add_action( 'before_delete_post', array( __CLASS__, 'on_before_review_delete' ), 10, 2 );
		add_action( 'updated_option', array( __CLASS__, 'on_option_updated' ), 10, 3 );

		// Store each review's text length for the "hide short reviews" filters, and fill it in once for older reviews.
		add_action( 'added_post_meta', array( __CLASS__, 'on_review_text_changed' ), 10, 4 );
		add_action( 'updated_post_meta', array( __CLASS__, 'on_review_text_changed' ), 10, 4 );
		add_action( 'deleted_post_meta', array( __CLASS__, 'on_review_text_changed' ), 10, 4 );
		add_action( 'init', array( __CLASS__, 'maybe_backfill_text_length' ), 22 );
	}

	/**
	 * Tell whether a post meta key changes the public summary (rating, verified flag, or visibility).
	 */
	public static function is_summary_relevant_meta( string $key ): bool {
		return in_array( $key, array( 'rating', 'verified_google', 'is_visible' ), true );
	}

	/**
	 * Read the current cache version used by front-end caches (0 when never bumped).
	 */
	public static function get_cache_version(): int {
		return (int) get_option( self::OPT_CACHE_VERSION, 0 );
	}

	/**
	 * Drop the cached summary and bump the cache version so every cached front-end page is rebuilt.
	 */
	public static function flush_summary_cache(): void {
		delete_transient( self::TRANSIENT_SUMMARY );
		// Autoload is off: this option is only read by the cache code, never on every page load.
		update_option( self::OPT_CACHE_VERSION, self::get_cache_version() + 1, false );
	}

	/**
	 * Flush the cache when a review meta value that affects the summary is added, changed, or removed.
	 */
	public static function on_review_meta_changed( $meta_id, $object_id, $meta_key ): void {
		// Ignore meta keys that do not affect the public summary.
		if ( ! self::is_summary_relevant_meta( (string) $meta_key ) ) {
			return;
		}
		// Ignore changes to other post types.
		if ( GIMMEFIVE_CPT !== get_post_type( (int) $object_id ) ) {
			return;
		}
		self::flush_summary_cache();
	}

	/**
	 * Flush the cache when a review changes status (publish, hide, trash).
	 */
	public static function on_review_status_changed( $new_status, $old_status, $post ): void {
		// Accept either a post object or an ID from WordPress.
		$post_type = is_object( $post ) ? (string) ( $post->post_type ?? '' ) : (string) get_post_type( (int) $post );
		if ( GIMMEFIVE_CPT !== $post_type ) {
			return;
		}
		self::flush_summary_cache();
	}

	/**
	 * Flush the cache when a review post is permanently deleted.
	 */
	public static function on_review_deleted( $post_id, $post = null ): void {
		// Use the post object WordPress passes, because the post is already gone from the database.
		$post_type = is_object( $post ) ? (string) ( $post->post_type ?? '' ) : (string) get_post_type( (int) $post_id );
		if ( GIMMEFIVE_CPT !== $post_type ) {
			return;
		}
		self::flush_summary_cache();
	}

	/**
	 * Flush the cache when the summary or design settings are saved.
	 */
	public static function on_option_updated( $option, $old_value = null, $value = null ): void {
		// Only the summary and design options affect what the front end shows.
		if ( ! in_array( (string) $option, array( GimmeFive_Options::OPT_SUMMARY, GimmeFive_Options::OPT_DESIGN ), true ) ) {
			return;
		}
		self::flush_summary_cache();
	}

	/**
	 * Mark a review as hand-edited so later Google syncs do not overwrite its text, rating, author, or date.
	 */
	public static function mark_locally_edited( int $post_id ): void {
		update_post_meta( $post_id, 'locally_edited', '1' );
	}

	/**
	 * One-time upgrade: mark every existing review without a verified flag as a real Google review so old sites look the same.
	 */
	public static function maybe_flag_existing_verified(): void {
		// Stop right away once the upgrade has finished on a previous request.
		if ( get_option( 'gimmefive_verified_migrated' ) ) {
			return;
		}
		// Run only in the admin, cron or WP-CLI, never on visitor page loads.
		if ( ! self::is_back_office_request() ) {
			return;
		}

		$started = time();
		$ids     = get_posts(
			array(
				'post_type'      => GIMMEFIVE_CPT,
				'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'trash' ),
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);

		$done = true;
		foreach ( $ids as $id ) {
			$id = (int) $id;
			// Stop after about 20 seconds; the next request skips reviews already flagged and continues.
			if ( time() - $started > 20 ) {
				$done = false;
				break;
			}
			// Only reviews with no verified flag yet are set to '1', so every badge stays as it showed before; the sync check tags any that Google does not list.
			if ( ! metadata_exists( 'post', $id, 'verified_google' ) ) {
				update_post_meta( $id, 'verified_google', '1' );
			}
		}

		// Record completion only when every review was visited.
		if ( $done ) {
			update_option( 'gimmefive_verified_migrated', 1, true );
		}
	}

	/**
	 * Read the list of fingerprints of permanently removed reviews.
	 *
	 * @return array<int, string>
	 */
	public static function get_removed_list(): array {
		$list = get_option( self::OPT_REMOVED, array() );
		return is_array( $list ) ? array_values( array_filter( array_map( 'strval', $list ) ) ) : array();
	}

	/**
	 * Remember a permanently removed review (by Google review ID and fingerprint) so syncs and imports skip it.
	 */
	public static function remember_removed( string $google_review_id, string $hash ): void {
		$list = self::get_removed_list();
		if ( '' !== trim( $google_review_id ) ) {
			$list[] = 'g:' . trim( $google_review_id );
		}
		if ( '' !== $hash ) {
			$list[] = 'h:' . $hash;
		}
		// Keep the list bounded; the oldest entries drop off first.
		$list = array_slice( array_values( array_unique( $list ) ), -5000 );
		update_option( self::OPT_REMOVED, $list, false );
	}

	/**
	 * Empty the removed-reviews list so those reviews can be imported again.
	 */
	public static function clear_removed_list(): int {
		$count = count( self::get_removed_list() );
		delete_option( self::OPT_REMOVED );
		return $count;
	}

	/**
	 * Tell whether a review was removed on purpose (trashed or permanently deleted) and must not be re-added automatically.
	 */
	public static function is_removed( string $google_review_id, string $hash ): bool {
		$list = self::get_removed_list();
		if ( '' !== trim( $google_review_id ) && in_array( 'g:' . trim( $google_review_id ), $list, true ) ) {
			return true;
		}
		if ( '' !== $hash && in_array( 'h:' . $hash, $list, true ) ) {
			return true;
		}
		$trashed_gid  = '' !== trim( $google_review_id ) ? self::find_by_google_review_id( $google_review_id, true ) : 0;
		$trashed_hash = '' !== $hash ? self::find_by_hash( $hash, true ) : 0;
		foreach ( array( $trashed_gid, $trashed_hash ) as $pid ) {
			if ( $pid > 0 && 'trash' === get_post_status( $pid ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Keep a review's own Google link only when it is an https link on one of Google's own hosts; anything else becomes empty.
	 *
	 * @param string $url Link as Google sent it.
	 */
	public static function sanitize_review_url( string $url ): string {
		$url = trim( $url );
		if ( '' === $url || strlen( $url ) > 2000 ) {
			return '';
		}
		$parts  = wp_parse_url( $url );
		$scheme = strtolower( (string) ( $parts['scheme'] ?? '' ) );
		$host   = strtolower( (string) ( $parts['host'] ?? '' ) );
		if ( 'https' !== $scheme || '' === $host || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return '';
		}
		// google.com and its subdomains, Google country domains such as google.ca, and Google's own short-link hosts.
		$is_google = 'google.com' === $host || str_ends_with( $host, '.google.com' )
			|| 1 === preg_match( '/^((www|maps)\.)?google\.(com?\.)?[a-z]{2}$/', $host )
			|| in_array( $host, array( 'maps.app.goo.gl', 'g.page' ), true );
		return $is_google ? esc_url_raw( $url ) : '';
	}

	/**
	 * Insert a new review or update an existing duplicate (matching by google_review_id first, then review_hash).
	 *
	 * @param array<string, mixed> $data Normalized review fields.
	 * @return array{post_id:int, action:string}
	 */
	public static function upsert_review( array $data ): array {
		$author_name      = sanitize_text_field( (string) ( $data['author_name'] ?? __( 'Google User', 'gimmefive' ) ) );
		$rating           = max( 1, min( 5, absint( $data['rating'] ?? 5 ) ) );
		$review_text      = sanitize_textarea_field( (string) ( $data['review_text'] ?? '' ) );
		$review_date      = self::normalize_datetime( (string) ( $data['review_date'] ?? '' ) );
		$owner_reply      = sanitize_textarea_field( (string) ( $data['owner_reply'] ?? '' ) );
		$reply_date       = '' !== trim( (string) ( $data['reply_date'] ?? '' ) ) ? self::normalize_datetime( (string) $data['reply_date'] ) : '';
		$avatar_local     = esc_url_raw( (string) ( $data['author_avatar_local'] ?? '' ) );
		$google_review_id = sanitize_text_field( (string) ( $data['google_review_id'] ?? '' ) );
		$place_id         = sanitize_text_field( (string) ( $data['place_id'] ?? '' ) );
		// The review's own page on Google, when the sync source gave one; the Google icon on the card links to it.
		$review_url       = self::sanitize_review_url( (string) ( $data['review_url'] ?? '' ) );
		$source           = sanitize_key( (string) ( $data['source'] ?? 'manual' ) );
		if ( ! in_array( $source, array( 'places_api', 'serpapi', 'csv_import', 'manual', 'ai_agent' ), true ) ) {
			$source = 'manual';
		}

		$keyword_tags = sanitize_text_field( (string) ( $data['keyword_tags'] ?? '' ) );
		// True when the caller sent its own tags; auto-detected tags are only a fallback.
		$tags_given = '' !== $keyword_tags;
		if ( '' === $keyword_tags && '' !== $review_text ) {
			$keyword_tags = self::auto_detect_keywords( $review_text );
		}

		$is_visible = isset( $data['is_visible'] ) ? (bool) $data['is_visible'] : true;
		$alert_sent = isset( $data['alert_sent'] ) ? (bool) $data['alert_sent'] : false;
		$hash       = ! empty( $data['review_hash'] ) ? sanitize_text_field( (string) $data['review_hash'] ) : self::build_hash( $author_name, $review_date, $review_text, $rating );

		// Read the verified-Google flag and the approximate-date flag; reviews synced from Google are always verified when the caller does not say otherwise.
		$has_verified_key = array_key_exists( 'verified_google', $data );
		$is_synced        = in_array( $source, array( 'places_api', 'serpapi' ), true );
		$verified_value   = $has_verified_key ? ! empty( $data['verified_google'] ) : $is_synced;
		$date_approx      = ! empty( $data['date_approx'] );

		// Prefer matching by immutable Google review ID before falling back to content hash.
		$existing_id = '' !== $google_review_id ? self::find_by_google_review_id( $google_review_id, true ) : 0;
		$matched_by  = $existing_id > 0 ? 'google_review_id' : '';
		if ( 0 === $existing_id ) {
			$existing_id = self::find_by_hash( $hash, true );
			if ( $existing_id > 0 ) {
				$matched_by = 'hash';
				// Two different Google reviews can look identical (same author, rating, text); a different Google ID means a new review.
				$existing_gid = (string) get_post_meta( $existing_id, 'google_review_id', true );
				if ( '' !== $google_review_id && '' !== $existing_gid && $existing_gid !== $google_review_id ) {
					$existing_id = 0;
					$matched_by  = '';
				}
			}
		}

		// A review the owner removed (trashed or permanently deleted) stays removed; hidden (draft) reviews are matched normally above.
		if ( 0 === $existing_id && empty( $data['allow_removed'] ) && self::is_removed( $google_review_id, $hash ) ) {
			return array(
				'post_id' => 0,
				'action'  => 'skipped',
			);
		}
		if ( $existing_id > 0 && empty( $data['allow_removed'] ) && 'trash' === get_post_status( $existing_id ) ) {
			return array(
				'post_id' => $existing_id,
				'action'  => 'skipped',
			);
		}

		if ( $existing_id > 0 ) {
			$updated = false;

			// Backfill Google review ID & Place ID onto older hash-matched records.
			if ( '' !== $google_review_id && '' === (string) get_post_meta( $existing_id, 'google_review_id', true ) ) {
				update_post_meta( $existing_id, 'google_review_id', wp_slash( $google_review_id ) );
				$updated = true;
			}
			if ( '' !== $place_id && '' === (string) get_post_meta( $existing_id, 'place_id', true ) ) {
				update_post_meta( $existing_id, 'place_id', wp_slash( $place_id ) );
				$updated = true;
			}

			// Save or refresh the review's own Google link, so older reviews get their link on the next sync.
			if ( '' !== $review_url && $review_url !== (string) get_post_meta( $existing_id, 'review_url', true ) ) {
				update_post_meta( $existing_id, 'review_url', wp_slash( $review_url ) );
				$updated = true;
			}

			// If matched via google_review_id, sync reviewer edits and owner replies from Google.
			if ( 'google_review_id' === $matched_by ) {
				$cur_author = (string) get_post_meta( $existing_id, 'author_name', true );
				$cur_rating = absint( get_post_meta( $existing_id, 'rating', true ) );
				$cur_text   = (string) get_post_meta( $existing_id, 'review_text', true );
				$cur_date   = (string) get_post_meta( $existing_id, 'review_date', true );
				$cur_avatar = (string) get_post_meta( $existing_id, 'author_avatar_local', true );
				$cur_reply  = (string) get_post_meta( $existing_id, 'owner_reply', true );

				$cur_source = (string) get_post_meta( $existing_id, 'source', true );
				// A hand-edited review, or one the owner typed in or imported, keeps its own author, rating, text and date; Google may only refresh the other fields.
				if ( '1' === (string) get_post_meta( $existing_id, 'locally_edited', true ) || ( $is_synced && ! in_array( $cur_source, array( 'places_api', 'serpapi' ), true ) ) ) {
					$author_name = $cur_author;
					$rating      = $cur_rating;
					$review_text = $cur_text;
					$review_date = $cur_date;
				} elseif ( $is_synced && ( $cur_author !== $author_name || $cur_rating !== $rating || $cur_text !== $review_text ) ) {
					// Google changed the name, stars or wording: the owner's "When Google changes a review" setting decides what happens.
					$incoming = array(
						'author_name' => $author_name,
						'rating'      => $rating,
						'review_text' => $review_text,
					);
					$current  = array(
						'author_name' => $cur_author,
						'rating'      => $cur_rating,
						'review_text' => $cur_text,
					);
					// When the change is held, keep the stored wording and rebuild the hash from it; the date may still refresh.
					if ( ! GimmeFive_Review_Watch::on_google_change( $existing_id, $current, $incoming ) ) {
						$author_name = $cur_author;
						$rating      = $cur_rating;
						$review_text = $cur_text;
						$hash        = self::build_hash( $author_name, $review_date, $review_text, $rating );
					}
				} elseif ( $is_synced ) {
					// Google's wording matches the site again, so a waiting change is no longer needed.
					GimmeFive_Review_Watch::on_google_matches( $existing_id );
				}

				if ( $cur_author !== $author_name || $cur_rating !== $rating || $cur_text !== $review_text || $cur_date !== $review_date ) {
					wp_update_post(
						wp_slash(
							array(
								'ID'            => $existing_id,
								'post_title'    => sprintf( '%s — %d★', $author_name, $rating ),
								'post_content'  => $review_text,
								'post_date'     => get_date_from_gmt( $review_date ),
								'post_date_gmt' => $review_date,
							)
						)
					);
					update_post_meta( $existing_id, 'author_name', wp_slash( $author_name ) );
					update_post_meta( $existing_id, 'rating', $rating );
					update_post_meta( $existing_id, 'review_text', wp_slash( $review_text ) );
					update_post_meta( $existing_id, 'review_date', wp_slash( $review_date ) );
					update_post_meta( $existing_id, 'review_hash', wp_slash( $hash ) );
					// Tags the caller sent are saved; auto-detected tags only fill an empty field, from the text actually kept.
					$new_tags = $tags_given ? $keyword_tags : '';
					if ( ! $tags_given && '' === (string) get_post_meta( $existing_id, 'keyword_tags', true ) && '' !== $review_text ) {
						$new_tags = self::auto_detect_keywords( $review_text );
					}
					if ( '' !== $new_tags ) {
						update_post_meta( $existing_id, 'keyword_tags', wp_slash( $new_tags ) );
					}
					$updated = true;
				}
				if ( '' !== $avatar_local && $cur_avatar !== $avatar_local ) {
					update_post_meta( $existing_id, 'author_avatar_local', wp_slash( $avatar_local ) );
					$updated = true;
				}
				if ( '' !== $owner_reply && $cur_reply !== $owner_reply ) {
					update_post_meta( $existing_id, 'owner_reply', wp_slash( $owner_reply ) );
					if ( '' !== $reply_date ) {
						update_post_meta( $existing_id, 'reply_date', wp_slash( $reply_date ) );
					}
					$updated = true;
				}
			} else {
				if ( '' !== $avatar_local && '' === (string) get_post_meta( $existing_id, 'author_avatar_local', true ) ) {
					update_post_meta( $existing_id, 'author_avatar_local', wp_slash( $avatar_local ) );
					$updated = true;
				}
				if ( '' !== $owner_reply && '' === (string) get_post_meta( $existing_id, 'owner_reply', true ) ) {
					update_post_meta( $existing_id, 'owner_reply', wp_slash( $owner_reply ) );
					if ( '' !== $reply_date ) {
						update_post_meta( $existing_id, 'reply_date', wp_slash( $reply_date ) );
					}
					$updated = true;
				}
			}

			// Record that Google still lists this review, for the Verified Google badge check.
			if ( $is_synced ) {
				GimmeFive_Review_Watch::mark_seen( $existing_id );
			}

			// An upsert can only raise the verified flag (explicit true, or a Google sync); lowering it is done by the owner with the toggle or the edit form.
			if ( $is_synced || ( $has_verified_key && $verified_value ) ) {
				$new_verified = '1';
				if ( $new_verified !== (string) get_post_meta( $existing_id, 'verified_google', true ) ) {
					update_post_meta( $existing_id, 'verified_google', $new_verified );
					$updated = true;
				}
			}

			return array(
				'post_id' => $existing_id,
				'action'  => $updated ? 'updated' : 'skipped',
			);
		}

		$post_title = sprintf( '%s — %d★', $author_name, $rating );
		$post_id    = wp_insert_post(
			wp_slash(
				array(
					'post_type'     => GIMMEFIVE_CPT,
					'post_status'   => $is_visible ? 'publish' : 'draft',
					'post_title'    => $post_title,
					'post_content'  => $review_text,
					'post_date'     => get_date_from_gmt( $review_date ),
					'post_date_gmt' => $review_date,
				)
			),
			true
		);

		if ( is_wp_error( $post_id ) || 0 === $post_id ) {
			return array(
				'post_id' => 0,
				'action'  => 'skipped',
			);
		}

		update_post_meta( $post_id, 'review_hash', wp_slash( $hash ) );
		update_post_meta( $post_id, 'google_review_id', wp_slash( $google_review_id ) );
		update_post_meta( $post_id, 'place_id', wp_slash( $place_id ) );
		// Only reviews that came with a Google link store one.
		if ( '' !== $review_url ) {
			update_post_meta( $post_id, 'review_url', wp_slash( $review_url ) );
		}
		update_post_meta( $post_id, 'author_name', wp_slash( $author_name ) );
		update_post_meta( $post_id, 'author_avatar_local', wp_slash( $avatar_local ) );
		update_post_meta( $post_id, 'rating', $rating );
		update_post_meta( $post_id, 'review_text', wp_slash( $review_text ) );
		update_post_meta( $post_id, 'review_date', wp_slash( $review_date ) );
		update_post_meta( $post_id, 'owner_reply', wp_slash( $owner_reply ) );
		update_post_meta( $post_id, 'reply_date', wp_slash( $reply_date ) );
		update_post_meta( $post_id, 'keyword_tags', wp_slash( $keyword_tags ) );
		update_post_meta( $post_id, 'is_visible', $is_visible ? '1' : '0' );
		update_post_meta( $post_id, 'source', wp_slash( $source ) );
		update_post_meta( $post_id, 'alert_sent', $alert_sent ? '1' : '0' );
		// A review saved with alerts switched off (first sync, old review) is also skipped by the Slack or webhook alert.
		if ( $alert_sent ) {
			update_post_meta( $post_id, GimmeFive_Alerts::META_CHAT_SENT, 'skipped' );
		}
		// Store the verified-Google flag (always) and the approximate-date flag on every new review.
		update_post_meta( $post_id, 'verified_google', $verified_value ? '1' : '0' );
		update_post_meta( $post_id, 'date_approx', $date_approx ? '1' : '0' );
		// A review that came from a Google sync was just seen on Google.
		if ( $is_synced ) {
			GimmeFive_Review_Watch::mark_seen( (int) $post_id );
		}
		// Mark AI-added reviews that wait for the owner's approval, so "Approve all" only touches those.
		if ( ! empty( $data['ai_pending'] ) && ! $is_visible ) {
			update_post_meta( $post_id, 'ai_pending', '1' );
		}

		// Hook point for Phase 2 integrations (e.g., WooCommerce/CRM notifications).
		do_action( 'gimmefive_after_review_inserted', $post_id, $data );

		return array(
			'post_id' => $post_id,
			'action'  => 'inserted',
		);
	}

	/**
	 * Update editable fields of an existing gimmefive_review post while preserving unchanged reply dates.
	 *
	 * @param int                  $post_id Review post ID.
	 * @param array<string, mixed> $data    Sanitized input values.
	 */
	public static function update_review( int $post_id, array $data ): bool {
		$post = get_post( $post_id );
		if ( ! $post || GIMMEFIVE_CPT !== $post->post_type ) {
			return false;
		}

		$author_name    = sanitize_text_field( (string) ( $data['author_name'] ?? get_post_meta( $post_id, 'author_name', true ) ) );
		$rating         = max( 1, min( 5, absint( $data['rating'] ?? get_post_meta( $post_id, 'rating', true ) ) ) );
		$review_text    = sanitize_textarea_field( (string) ( $data['review_text'] ?? get_post_meta( $post_id, 'review_text', true ) ) );
		// An empty or missing date keeps the stored date, so clearing the field never resets it to now.
		$review_date    = '' === trim( (string) ( $data['review_date'] ?? '' ) )
			? (string) get_post_meta( $post_id, 'review_date', true )
			: self::normalize_datetime( (string) $data['review_date'] );
		// A review that never had a date gets today's date once.
		if ( '' === $review_date ) {
			$review_date = self::normalize_datetime( '' );
		}
		// Fields the caller leaves out keep their stored values instead of being wiped.
		$owner_reply    = sanitize_textarea_field( (string) ( $data['owner_reply'] ?? get_post_meta( $post_id, 'owner_reply', true ) ) );
		$existing_reply = (string) get_post_meta( $post_id, 'owner_reply', true );
		$existing_rdate = (string) get_post_meta( $post_id, 'reply_date', true );
		$provided_rdate = trim( (string) ( $data['reply_date'] ?? '' ) );
		$keyword_tags   = sanitize_text_field( (string) ( $data['keyword_tags'] ?? get_post_meta( $post_id, 'keyword_tags', true ) ) );
		$is_visible     = array_key_exists( 'is_visible', $data ) ? ! empty( $data['is_visible'] ) : 'publish' === $post->post_status;

		// Note whether the owner changed a content field, so the review can be marked as hand-edited.
		$content_changed = (string) get_post_meta( $post_id, 'author_name', true ) !== $author_name
			|| absint( get_post_meta( $post_id, 'rating', true ) ) !== $rating
			|| (string) get_post_meta( $post_id, 'review_text', true ) !== $review_text
			|| (string) get_post_meta( $post_id, 'review_date', true ) !== $review_date;

		if ( '' === $owner_reply ) {
			$reply_date = '';
		} elseif ( '' !== $provided_rdate ) {
			$reply_date = self::normalize_datetime( $provided_rdate );
		} elseif ( $owner_reply !== $existing_reply || '' === $existing_rdate ) {
			$reply_date = current_time( 'mysql', true );
		} else {
			$reply_date = $existing_rdate;
		}

		wp_update_post(
			wp_slash(
				array(
					'ID'            => $post_id,
					'post_status'   => $is_visible ? 'publish' : 'draft',
					'post_title'    => sprintf( '%s — %d★', $author_name, $rating ),
					'post_content'  => $review_text,
					'post_date'     => get_date_from_gmt( $review_date ),
					'post_date_gmt' => $review_date,
				)
			)
		);

		update_post_meta( $post_id, 'author_name', wp_slash( $author_name ) );
		update_post_meta( $post_id, 'rating', $rating );
		update_post_meta( $post_id, 'review_text', wp_slash( $review_text ) );
		update_post_meta( $post_id, 'review_date', wp_slash( $review_date ) );
		update_post_meta( $post_id, 'owner_reply', wp_slash( $owner_reply ) );
		update_post_meta( $post_id, 'reply_date', wp_slash( $reply_date ) );
		update_post_meta( $post_id, 'keyword_tags', wp_slash( $keyword_tags ) );
		update_post_meta( $post_id, 'is_visible', $is_visible ? '1' : '0' );
		// Reviewer photo (local uploads URL) is changed only when the caller passed it.
		if ( array_key_exists( 'author_avatar_local', $data ) ) {
			update_post_meta( $post_id, 'author_avatar_local', wp_slash( esc_url_raw( (string) $data['author_avatar_local'] ) ) );
		}
		// A review that is now visible no longer waits for approval.
		if ( $is_visible ) {
			delete_post_meta( $post_id, 'ai_pending' );
		}
		// Update the verified-Google flag only when the caller passed it; the approximate-date flag is left alone.
		if ( array_key_exists( 'verified_google', $data ) ) {
			$new_verified = ! empty( $data['verified_google'] ) ? '1' : '0';
			// A changed badge starts fresh, the same as the list's Verified toggle: the old Google check no longer applies.
			if ( $new_verified !== (string) get_post_meta( $post_id, 'verified_google', true ) ) {
				delete_post_meta( $post_id, GimmeFive_Review_Watch::META_CHECK );
			}
			update_post_meta( $post_id, 'verified_google', $new_verified );
		}
		// The owner changed a content field by hand, so Google syncs must not overwrite it later.
		if ( $content_changed ) {
			self::mark_locally_edited( $post_id );
			// Rebuild the duplicate fingerprint from the edited values (the original one is kept too).
			self::refresh_review_hash( $post_id );
		}

		return true;
	}

	/**
	 * Rebuild a review's duplicate fingerprint from its saved fields, keeping the first fingerprint in review_hash_orig.
	 */
	public static function refresh_review_hash( int $post_id ): void {
		$old    = (string) get_post_meta( $post_id, 'review_hash', true );
		$approx = '1' === (string) get_post_meta( $post_id, 'date_approx', true );
		$new    = self::build_hash(
			(string) get_post_meta( $post_id, 'author_name', true ),
			$approx ? '' : (string) get_post_meta( $post_id, 'review_date', true ),
			(string) get_post_meta( $post_id, 'review_text', true ),
			absint( get_post_meta( $post_id, 'rating', true ) )
		);
		if ( $new === $old ) {
			return;
		}
		// The first fingerprint stays, so re-importing the original CSV or JSON row still finds this review.
		if ( '' !== $old && '' === (string) get_post_meta( $post_id, 'review_hash_orig', true ) ) {
			update_post_meta( $post_id, 'review_hash_orig', wp_slash( $old ) );
		}
		update_post_meta( $post_id, 'review_hash', wp_slash( $new ) );
	}

	/**
	 * Toggle public visibility of a review by switching post_status between publish and draft.
	 */
	public static function set_visibility( int $post_id, bool $visible ): bool {
		if ( GIMMEFIVE_CPT !== get_post_type( $post_id ) ) {
			return false;
		}
		wp_update_post(
			array(
				'ID'          => $post_id,
				'post_status' => $visible ? 'publish' : 'draft',
			)
		);
		update_post_meta( $post_id, 'is_visible', $visible ? '1' : '0' );
		// Once a review is visible it no longer waits for approval.
		if ( $visible ) {
			delete_post_meta( $post_id, 'ai_pending' );
		}
		return true;
	}

	/**
	 * Just before a review post is really deleted, keep its fingerprints if it was in the Trash (removed on purpose).
	 *
	 * @param int          $post_id Post ID being deleted.
	 * @param WP_Post|null $post    Post object passed by WordPress.
	 */
	public static function on_before_review_delete( $post_id, $post = null ): void {
		$post = is_object( $post ) ? $post : get_post( (int) $post_id );
		if ( ! is_object( $post ) || GIMMEFIVE_CPT !== (string) ( $post->post_type ?? '' ) || 'trash' !== (string) ( $post->post_status ?? '' ) ) {
			return;
		}
		self::remember_removed( (string) get_post_meta( (int) $post_id, 'google_review_id', true ), (string) get_post_meta( (int) $post_id, 'review_hash', true ) );
		// The fingerprint from before an edit is remembered too.
		self::remember_removed( '', (string) get_post_meta( (int) $post_id, 'review_hash_orig', true ) );
	}

	/**
	 * Remove a review from the site but keep it in the Trash, so the owner can see it and restore it later.
	 */
	public static function remove_review( int $post_id ): bool {
		if ( GIMMEFIVE_CPT !== get_post_type( $post_id ) || 'trash' === get_post_status( $post_id ) ) {
			return false;
		}
		// Use WordPress's trash function so the post remembers its old status for a later restore.
		$trashed = wp_trash_post( $post_id );
		update_post_meta( $post_id, 'is_visible', '0' );
		return (bool) $trashed;
	}

	/**
	 * Bring a removed review back from the Trash with the same visibility it had before it was removed.
	 */
	public static function restore_review( int $post_id ): bool {
		if ( GIMMEFIVE_CPT !== get_post_type( $post_id ) || 'trash' !== get_post_status( $post_id ) ) {
			return false;
		}
		$was_visible = 'publish' === (string) get_post_meta( $post_id, '_wp_trash_meta_status', true );
		$restored    = wp_untrash_post( $post_id );
		if ( ! $restored ) {
			return false;
		}
		self::set_visibility( $post_id, $was_visible );
		return true;
	}

	/**
	 * List the reviews that were removed from the site and are waiting in the Trash.
	 *
	 * @return array<int, array<string, mixed>> Each item has id, author_name, rating, review_date, review_text.
	 */
	public static function get_removed_reviews( int $limit = 100 ): array {
		$ids = get_posts(
			array(
				'post_type'      => GIMMEFIVE_CPT,
				'post_status'    => 'trash',
				'posts_per_page' => max( 1, $limit ),
				'orderby'        => 'modified',
				'order'          => 'DESC',
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);
		$out = array();
		foreach ( $ids as $id ) {
			$out[] = array(
				'id'          => (int) $id,
				'author_name' => (string) get_post_meta( (int) $id, 'author_name', true ),
				'rating'      => absint( get_post_meta( (int) $id, 'rating', true ) ),
				'review_date' => (string) get_post_meta( (int) $id, 'review_date', true ),
				'review_text' => (string) get_post_meta( (int) $id, 'review_text', true ),
			);
		}
		return $out;
	}

	/**
	 * Permanently delete a stored review post; by default remember it so a later sync cannot bring it back.
	 */
	public static function delete_review( int $post_id, bool $remember = true ): bool {
		if ( GIMMEFIVE_CPT !== get_post_type( $post_id ) ) {
			return false;
		}
		if ( $remember ) {
			self::remember_removed( (string) get_post_meta( $post_id, 'google_review_id', true ), (string) get_post_meta( $post_id, 'review_hash', true ) );
			// The fingerprint from before an edit is remembered too.
			self::remember_removed( '', (string) get_post_meta( $post_id, 'review_hash_orig', true ) );
		}
		return (bool) wp_delete_post( $post_id, true );
	}

	/**
	 * Permanently delete all stored gimmefive_review posts in batches.
	 */
	public static function delete_all_reviews(): int {
		$deleted    = 0;
		$batch_size = 100;

		do {
			$ids = get_posts(
				array(
					'post_type'      => GIMMEFIVE_CPT,
					'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'trash' ),
					'posts_per_page' => $batch_size,
					'fields'         => 'ids',
					'no_found_rows'  => true,
				)
			);
			$batch_deleted = 0;
			foreach ( $ids as $id ) {
				if ( wp_delete_post( (int) $id, true ) ) {
					++$deleted;
					++$batch_deleted;
				}
			}
			// Stop if nothing could be deleted in this batch, so a blocked deletion cannot loop forever.
		} while ( count( $ids ) === $batch_size && $batch_deleted > 0 );

		// A full wipe is a fresh start, so the removed-reviews list is cleared too.
		self::clear_removed_list();

		return $deleted;
	}

	/**
	 * Build the meta query for the review filters (rating, reply, keyword, source, attention, length, hidden words and reviewers).
	 *
	 * Also used by the Elementor Loop Grid Query IDs, so the Design tab filters apply there too.
	 *
	 * @param array<string, mixed> $args Same filter keys as query_reviews().
	 * @return array<int|string, mixed>
	 */
	public static function build_meta_query( array $args ): array {
		$args = wp_parse_args(
			$args,
			array(
				'min_rating'      => 1,
				'max_rating'      => 5,
				'has_reply'       => '',
				'keyword'         => '',
				'source'          => '',
				'attention'       => false,
				'min_length'      => 0,
				'exclude_words'   => array(),
				'exclude_authors' => array(),
			)
		);

		$meta_query = array( 'relation' => 'AND' );

		$min_rating = max( 1, min( 5, absint( $args['min_rating'] ) ) );
		if ( $min_rating > 1 ) {
			$meta_query[] = array(
				'key'     => 'rating',
				'value'   => $min_rating,
				'type'    => 'NUMERIC',
				'compare' => '>=',
			);
		}

		$max_rating = max( 1, min( 5, absint( $args['max_rating'] ) ) );
		if ( $max_rating < 5 ) {
			$meta_query[] = array(
				'key'     => 'rating',
				'value'   => $max_rating,
				'type'    => 'NUMERIC',
				'compare' => '<=',
			);
		}

		$has_reply = sanitize_key( (string) $args['has_reply'] );
		if ( 'yes' === $has_reply ) {
			$meta_query[] = array(
				'key'     => 'owner_reply',
				'value'   => '',
				'compare' => '!=',
			);
		} elseif ( 'no' === $has_reply ) {
			$meta_query[] = array(
				'relation' => 'OR',
				array(
					'key'     => 'owner_reply',
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => 'owner_reply',
					'value'   => '',
					'compare' => '=',
				),
			);
		}

		$keyword = trim( sanitize_text_field( (string) $args['keyword'] ) );
		if ( '' !== $keyword ) {
			$meta_query[] = array(
				'relation' => 'OR',
				array(
					'key'     => 'keyword_tags',
					'value'   => $keyword,
					'compare' => 'LIKE',
				),
				array(
					'key'     => 'review_text',
					'value'   => $keyword,
					'compare' => 'LIKE',
				),
			);
		}

		$source = sanitize_key( (string) $args['source'] );
		if ( in_array( $source, array( 'places_api', 'serpapi', 'csv_import', 'manual', 'ai_agent' ), true ) ) {
			$meta_query[] = array(
				'key'   => 'source',
				'value' => $source,
			);
		}

		// Admin filter: only reviews Google changed, or badged reviews that were not found on Google.
		if ( ! empty( $args['attention'] ) ) {
			$meta_query[] = array(
				'relation' => 'OR',
				array(
					'key'     => 'gf_change_state',
					'value'   => array( 'changed', 'pending', 'notice' ),
					'compare' => 'IN',
				),
				array(
					'key'   => 'gf_google_check',
					'value' => 'not_found',
				),
			);
		}

		// Hide reviews whose text is shorter than this many characters (1 hides reviews with no text).
		$min_length = max( 0, min( 500, absint( $args['min_length'] ) ) );
		if ( $min_length > 0 ) {
			$meta_query[] = array(
				'key'     => self::META_TEXT_LEN,
				'value'   => $min_length,
				'type'    => 'NUMERIC',
				'compare' => '>=',
			);
		}

		// Hide reviews that contain any of the owner's hidden words (a review with no text has none of them).
		$words = array_slice( array_filter( array_map( 'strval', (array) $args['exclude_words'] ) ), 0, 50 );
		if ( ! empty( $words ) ) {
			$not_like = array( 'relation' => 'AND' );
			foreach ( $words as $word ) {
				$not_like[] = array(
					'key'     => 'review_text',
					'value'   => sanitize_text_field( $word ),
					'compare' => 'NOT LIKE',
				);
			}
			$meta_query[] = array(
				'relation' => 'OR',
				array(
					'key'     => 'review_text',
					'compare' => 'NOT EXISTS',
				),
				$not_like,
			);
		}

		// Hide reviews written by the owner's hidden reviewers (names match exactly, ignoring case in most databases).
		$authors = array_slice( array_filter( array_map( 'strval', (array) $args['exclude_authors'] ) ), 0, 50 );
		if ( ! empty( $authors ) ) {
			$meta_query[] = array(
				'relation' => 'OR',
				array(
					'key'     => 'author_name',
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => 'author_name',
					'value'   => array_map( 'sanitize_text_field', $authors ),
					'compare' => 'NOT IN',
				),
			);
		}

		return $meta_query;
	}

	/**
	 * Query stored reviews with star, reply, keyword, source, visibility, status, sort, and pagination filters.
	 *
	 * @param array<string, mixed> $args Query arguments.
	 * @return array{items:array<int, array<string, mixed>>, total:int, max_pages:int}
	 */
	public static function query_reviews( array $args = array() ): array {
		$defaults = array(
			'limit'         => 9,
			'paged'         => 1,
			'min_rating'    => 1,
			'max_rating'    => 5,
			'has_reply'     => '',
			'keyword'       => '',
			'source'        => '',
			'only_visible'  => true,
			'status_filter' => '',
			'search'        => '',
			'sort'          => 'newest',
			'attention'     => false,
			'min_length'      => 0,
			'exclude_words'   => array(),
			'exclude_authors' => array(),
			'pinned_first'    => false,
			'pinned_only'     => false,
		);
		$args     = wp_parse_args( $args, $defaults );

		$meta_query = self::build_meta_query( $args );

		$status_filter = sanitize_key( (string) $args['status_filter'] );
		if ( in_array( $status_filter, array( 'publish', 'draft', 'trash' ), true ) ) {
			$post_status = $status_filter;
		} elseif ( 'all' === $status_filter ) {
			$post_status = array( 'publish', 'draft', 'trash' );
		} else {
			$post_status = ! empty( $args['only_visible'] ) ? 'publish' : array( 'publish', 'draft' );
		}

		$sort       = sanitize_key( (string) $args['sort'] );
		$query_args = array(
			'post_type'      => GIMMEFIVE_CPT,
			'post_status'    => $post_status,
			'posts_per_page' => (int) $args['limit'],
			'paged'          => max( 1, absint( $args['paged'] ) ),
		);

		// Pinned reviews have menu_order 1, so ordering by it first puts them on top.
		$pin_order = ! empty( $args['pinned_first'] ) ? array( 'menu_order' => 'DESC' ) : array();
		if ( 'highest' === $sort || 'lowest' === $sort ) {
			$dir                    = 'highest' === $sort ? 'DESC' : 'ASC';
			$query_args['meta_key'] = 'rating';
			$query_args['orderby']  = $pin_order + array(
				'meta_value_num' => $dir,
				'date'           => 'DESC',
			);
		} elseif ( 'random' === $sort ) {
			// Random order is picked in PHP from the newest reviews (below), so the database never sorts the whole table at random.
			$query_args['orderby'] = $pin_order + array( 'date' => 'DESC' );
		} elseif ( 'oldest' === $sort ) {
			$query_args['orderby'] = $pin_order + array( 'date' => 'ASC' );
		} else {
			$query_args['orderby'] = $pin_order + array( 'date' => 'DESC' );
		}

		// Admin filter: only pinned reviews.
		if ( ! empty( $args['pinned_only'] ) ) {
			$query_args['gimmefive_pinned_only'] = true;
		}

		if ( count( $meta_query ) > 1 ) {
			$query_args['meta_query'] = $meta_query;
		}

		$search = trim( sanitize_text_field( (string) $args['search'] ) );
		if ( '' !== $search ) {
			$query_args['s'] = $search;
		}

		// The pinned-only filter needs a WHERE on menu_order, which WP_Query has no argument for.
		$pin_where = null;
		if ( ! empty( $query_args['gimmefive_pinned_only'] ) ) {
			unset( $query_args['gimmefive_pinned_only'] );
			$pin_where = static function ( string $where ): string {
				global $wpdb;
				return $where . " AND {$wpdb->posts}.menu_order > 0";
			};
			add_filter( 'posts_where', $pin_where );
		}
		// Random order: take the newest reviews that match (at most 50), shuffle them, and keep pinned ones in front when asked.
		if ( 'random' === $sort && (int) $args['limit'] > 0 ) {
			$limit                        = (int) $args['limit'];
			$query_args['posts_per_page'] = max( $limit, (int) apply_filters( 'gimmefive_random_pool_size', 50 ) );
			$query_args['paged']          = 1;
			$query_args['fields']         = 'ids';
			$pool_query                   = new WP_Query( $query_args );
			if ( null !== $pin_where ) {
				remove_filter( 'posts_where', $pin_where );
			}
			$ids = self::pick_random_ids( array_map( 'intval', (array) $pool_query->posts ), $limit, ! empty( $args['pinned_first'] ) );
			return array(
				'items'     => array_map( array( __CLASS__, 'format_review' ), $ids ),
				'total'     => (int) $pool_query->found_posts,
				'max_pages' => 1,
			);
		}

		$query = new WP_Query( $query_args );
		if ( null !== $pin_where ) {
			remove_filter( 'posts_where', $pin_where );
		}
		$items = array();
		foreach ( $query->posts as $post ) {
			$items[] = self::format_review( $post->ID );
		}

		return array(
			'items'     => $items,
			'total'     => (int) $query->found_posts,
			'max_pages' => (int) $query->max_num_pages,
		);
	}

	/**
	 * Shuffle a pool of review IDs and keep the first $limit; with pinned first, pinned reviews are shuffled among themselves and lead.
	 *
	 * @param array<int, int> $pool         Review IDs, newest first.
	 * @param int             $limit        How many to keep.
	 * @param bool            $pinned_first Keep pinned reviews in front.
	 * @return array<int, int>
	 */
	public static function pick_random_ids( array $pool, int $limit, bool $pinned_first ): array {
		$pinned = array();
		$rest   = array();
		foreach ( $pool as $id ) {
			// Pinned reviews have a menu_order above 0.
			if ( $pinned_first && (int) get_post_field( 'menu_order', $id ) > 0 ) {
				$pinned[] = $id;
			} else {
				$rest[] = $id;
			}
		}
		shuffle( $pinned );
		shuffle( $rest );
		return array_slice( array_merge( $pinned, $rest ), 0, max( 1, $limit ) );
	}

	/**
	 * Format a single gimmefive_review post into a clean associative array.
	 *
	 * @return array<string, mixed>
	 */
	public static function format_review( int $post_id ): array {
		$status = (string) get_post_status( $post_id );

		return array(
			'id'                  => $post_id,
			'review_hash'         => (string) get_post_meta( $post_id, 'review_hash', true ),
			'google_review_id'    => (string) get_post_meta( $post_id, 'google_review_id', true ),
			'place_id'            => (string) get_post_meta( $post_id, 'place_id', true ),
			'review_url'          => (string) get_post_meta( $post_id, 'review_url', true ),
			'author_name'         => (string) get_post_meta( $post_id, 'author_name', true ),
			'author_avatar_local' => (string) get_post_meta( $post_id, 'author_avatar_local', true ),
			'rating'              => max( 1, min( 5, absint( get_post_meta( $post_id, 'rating', true ) ) ) ),
			'review_text'         => (string) get_post_meta( $post_id, 'review_text', true ),
			'review_date'         => (string) get_post_meta( $post_id, 'review_date', true ),
			'owner_reply'         => (string) get_post_meta( $post_id, 'owner_reply', true ),
			'reply_date'          => (string) get_post_meta( $post_id, 'reply_date', true ),
			'keyword_tags'        => (string) get_post_meta( $post_id, 'keyword_tags', true ),
			'is_visible'          => 'publish' === $status,
			'post_status'         => $status,
			'source'              => (string) get_post_meta( $post_id, 'source', true ),
			'alert_sent'          => '1' === (string) get_post_meta( $post_id, 'alert_sent', true ),
			'verified_google'     => '1' === (string) get_post_meta( $post_id, 'verified_google', true ),
			'date_approx'         => '1' === (string) get_post_meta( $post_id, 'date_approx', true ),
			'pinned'              => (int) get_post_field( 'menu_order', $post_id ) > 0,
		);
	}

	/**
	 * Count visible reviews dated between two UTC times and their average rating (for the stats card and the weekly summary).
	 *
	 * @param string $start_gmt Start, inclusive, as Y-m-d H:i:s in UTC.
	 * @param string $end_gmt   End, exclusive, as Y-m-d H:i:s in UTC.
	 * @return array{count:int, avg:float}
	 */
	public static function period_stats( string $start_gmt, string $end_gmt ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COUNT(*) AS c, AVG(CAST(m.meta_value AS UNSIGNED)) AS a
				FROM {$wpdb->posts} p
				INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = 'rating'
				WHERE p.post_type = %s AND p.post_status = 'publish' AND p.post_date_gmt >= %s AND p.post_date_gmt < %s",
				GIMMEFIVE_CPT,
				$start_gmt,
				$end_gmt
			),
			ARRAY_A
		);
		return array(
			'count' => absint( $row['c'] ?? 0 ),
			'avg'   => round( (float) ( $row['a'] ?? 0 ), 1 ),
		);
	}

	/**
	 * Numbers for the stats card on the Reviews tab: average and its trend, new reviews, link visits and low ratings without a reply.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_dashboard_stats(): array {
		$now     = time();
		$fmt     = 'Y-m-d H:i:s';
		$day30   = gmdate( $fmt, $now - 30 * DAY_IN_SECONDS );
		$day60   = gmdate( $fmt, $now - 60 * DAY_IN_SECONDS );
		$now_gmt = gmdate( $fmt, $now + DAY_IN_SECONDS );
		// Month boundaries follow the site's time zone.
		$this_month = get_gmt_from_date( wp_date( 'Y-m-01 00:00:00', $now ) );
		$last_month = get_gmt_from_date( wp_date( 'Y-m-01 00:00:00', (int) strtotime( wp_date( 'Y-m-01 12:00:00', $now ) . ' -1 month' ) ) );

		// Low ratings (1 to 3 stars) on the website that have no reply yet.
		$low = self::query_reviews(
			array(
				'limit'        => 1,
				'max_rating'   => 3,
				'has_reply'    => 'no',
				'only_visible' => true,
			)
		);

		return array(
			'summary'          => self::get_effective_summary(),
			'recent'           => self::period_stats( $day30, $now_gmt ),
			'previous'         => self::period_stats( $day60, $day30 ),
			'this_month'       => self::period_stats( $this_month, $now_gmt ),
			'last_month'       => self::period_stats( $last_month, $this_month ),
			'visits_month'     => class_exists( 'GimmeFive_Gateway' ) ? GimmeFive_Gateway::get_month_click_count( 0 ) : 0,
			'visits_last'      => class_exists( 'GimmeFive_Gateway' ) ? GimmeFive_Gateway::get_month_click_count( 1 ) : 0,
			'low_without_reply' => (int) $low['total'],
		);
	}

	/**
	 * Pin or unpin one review; pinned reviews show first wherever "pinned first" is on.
	 */
	public static function set_pinned( int $post_id, bool $pinned ): bool {
		if ( GIMMEFIVE_CPT !== get_post_type( $post_id ) ) {
			return false;
		}
		$result = wp_update_post(
			array(
				'ID'         => $post_id,
				'menu_order' => $pinned ? 1 : 0,
			),
			true
		);
		if ( is_wp_error( $result ) ) {
			return false;
		}
		self::flush_summary_cache();
		return true;
	}

	/**
	 * Keep the stored text length in step with the review text, so length filters can run in the database.
	 */
	public static function on_review_text_changed( $meta_id, $object_id, $meta_key, $meta_value = '' ): void {
		if ( 'review_text' !== (string) $meta_key || GIMMEFIVE_CPT !== get_post_type( (int) $object_id ) ) {
			return;
		}
		// A deleted text counts as no text.
		$text = 'deleted_post_meta' === current_action() ? '' : (string) maybe_unserialize( $meta_value );
		update_post_meta( (int) $object_id, self::META_TEXT_LEN, mb_strlen( trim( $text ) ) );
	}

	/**
	 * One-time upgrade: store the text length of every existing review in one database query.
	 */
	public static function maybe_backfill_text_length(): void {
		if ( get_option( 'gimmefive_textlen_done' ) ) {
			return;
		}
		global $wpdb;
		// Reviews that already have a length are left alone; every other review gets the trimmed length of its text, or 0.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$wpdb->postmeta} (post_id, meta_key, meta_value)
				SELECT p.ID, %s, COALESCE(MAX(CHAR_LENGTH(TRIM(t.meta_value))), 0)
				FROM {$wpdb->posts} p
				LEFT JOIN {$wpdb->postmeta} t ON t.post_id = p.ID AND t.meta_key = 'review_text'
				LEFT JOIN {$wpdb->postmeta} l ON l.post_id = p.ID AND l.meta_key = %s
				WHERE p.post_type = %s AND l.meta_id IS NULL
				GROUP BY p.ID",
				self::META_TEXT_LEN,
				self::META_TEXT_LEN,
				GIMMEFIVE_CPT
			)
		);
		// Only mark it done when the query worked, so a failed run is tried again.
		if ( '' === $wpdb->last_error ) {
			update_option( 'gimmefive_textlen_done', 1, true );
			self::flush_summary_cache();
		}
	}

	/**
	 * Count stored gimmefive_review posts (visible-only counts published; all counts publish + draft).
	 */
	public static function get_stored_count( bool $only_visible = false ): int {
		$query = new WP_Query(
			array(
				'post_type'      => GIMMEFIVE_CPT,
				'post_status'    => $only_visible ? 'publish' : array( 'publish', 'draft' ),
				'posts_per_page' => 1,
				'fields'         => 'ids',
			)
		);
		return (int) $query->found_posts;
	}

	/**
	 * Return Google summary stats with local DB fallback when Google counts are empty.
	 *
	 * @return array{total_count:int, avg_rating:float, stored_count:int, place_name:string, google_maps_uri:string}
	 */
	public static function get_effective_summary(): array {
		$summary      = GimmeFive_Options::get_group( GimmeFive_Options::OPT_SUMMARY );
		$local        = self::get_local_aggregate();
		$stored_count = (int) $local['stored_count'];
		$total_count  = absint( $summary['google_total_count'] ?? 0 );
		$avg_rating   = (float) ( $summary['google_avg_rating'] ?? 0.0 );

		// Fall back to local ratings (published, visible, verified reviews only) if Google summary has not been synced yet,
		// but only when at least one such review exists, so the site never shows a made-up 5.0 with 0 reviews.
		if ( 0 === $total_count && (int) $local['count'] > 0 ) {
			$total_count = (int) $local['count'];
			$avg_rating  = (float) $local['avg'];
		}
		// With no count at all, the average is 0 and the templates hide the stars.
		if ( 0 === $total_count ) {
			$avg_rating = 0.0;
		}

		return array(
			'total_count'     => $total_count,
			'avg_rating'      => round( $avg_rating, 1 ),
			'stored_count'    => $stored_count,
			'place_name'      => (string) ( $summary['place_name'] ?? get_bloginfo( 'name' ) ),
			'google_maps_uri' => (string) ( $summary['google_maps_uri'] ?? '' ),
		);
	}

	/**
	 * Read the local review aggregate from the cache, or rebuild it when it is missing or from an older cache version.
	 *
	 * @return array{stored_count:int, count:int, avg:float, star_counts:array<int, int>}
	 */
	public static function get_local_aggregate(): array {
		$version = self::get_cache_version();
		$cached  = get_transient( self::TRANSIENT_SUMMARY );
		// Reuse the cached copy only when it was built for the current cache version.
		if ( is_array( $cached ) && isset( $cached['v'], $cached['d'] ) && (int) $cached['v'] === $version ) {
			return $cached['d'];
		}

		global $wpdb;
		// Count stars for published, visible, Google-verified reviews only, in one grouped query.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT CAST(r.meta_value AS UNSIGNED) AS stars, COUNT(*) AS cnt
				 FROM {$wpdb->posts} p
				 INNER JOIN {$wpdb->postmeta} r ON r.post_id = p.ID AND r.meta_key = 'rating'
				 INNER JOIN {$wpdb->postmeta} v ON v.post_id = p.ID AND v.meta_key = 'verified_google' AND v.meta_value = '1'
				 INNER JOIN {$wpdb->postmeta} vis ON vis.post_id = p.ID AND vis.meta_key = 'is_visible' AND vis.meta_value = '1'
				 WHERE p.post_type = %s AND p.post_status = 'publish'
				 GROUP BY stars",
				GIMMEFIVE_CPT
			),
			ARRAY_A
		);

		$stats = self::summarize_star_rows( is_array( $rows ) ? $rows : array() );
		$data  = array(
			'stored_count' => self::get_stored_count( false ),
			'count'        => $stats['count'],
			'avg'          => $stats['avg'],
			'star_counts'  => $stats['star_counts'],
		);

		set_transient(
			self::TRANSIENT_SUMMARY,
			array(
				'v' => $version,
				'd' => $data,
			),
			self::SUMMARY_CACHE_TTL
		);
		return $data;
	}

	/**
	 * Turn grouped rows (stars, cnt) into a total count, a one-decimal average, and a per-star distribution.
	 *
	 * @param array<int, array<string, mixed>> $rows Rows from the grouped star query.
	 * @return array{count:int, avg:float, star_counts:array<int, int>}
	 */
	public static function summarize_star_rows( array $rows ): array {
		$star_counts = array( 1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0 );
		$count       = 0;
		$sum         = 0;
		foreach ( $rows as $row ) {
			$stars = absint( $row['stars'] ?? 0 );
			// Ignore rows whose rating is not a valid 1..5 star value.
			if ( $stars < 1 || $stars > 5 ) {
				continue;
			}
			$n                = absint( $row['cnt'] ?? 0 );
			$star_counts[ $stars ] += $n;
			$count += $n;
			$sum   += $stars * $n;
		}
		return array(
			'count'       => $count,
			'avg'         => $count > 0 ? round( $sum / $count, 1 ) : 0.0,
			'star_counts' => $star_counts,
		);
	}

	/**
	 * Match configured keyword presets against review text automatically.
	 */
	public static function auto_detect_keywords( string $text ): string {
		$design  = GimmeFive_Options::get_group( GimmeFive_Options::OPT_DESIGN );
		$presets = array_filter( array_map( 'trim', explode( ',', (string) ( $design['keyword_presets'] ?? '' ) ) ) );
		if ( empty( $presets ) ) {
			return '';
		}
		$matched = array();
		foreach ( $presets as $kw ) {
			if ( false !== stripos( $text, $kw ) ) {
				$matched[] = $kw;
			}
		}
		return implode( ', ', $matched );
	}

	/**
	 * Normalize arbitrary date strings into UTC Y-m-d H:i:s format.
	 */
	public static function normalize_datetime( string $raw ): string {
		$raw = trim( $raw );
		if ( '' === $raw ) {
			return current_time( 'mysql', true );
		}
		$ts = strtotime( $raw );
		if ( false === $ts ) {
			return current_time( 'mysql', true );
		}
		// A future date (typo, clock difference) becomes now; WordPress would otherwise hide the review until that date.
		return gmdate( 'Y-m-d H:i:s', min( $ts, time() ) );
	}
}
