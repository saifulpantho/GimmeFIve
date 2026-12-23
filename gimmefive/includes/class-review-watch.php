<?php
/**
 * Watches synced reviews for changes on Google, checks Verified Google badges against Google's full review list,
 * and shows the admin notices for both. It never deletes a review.
 *
 * @package GimmeFive
 */

defined( 'ABSPATH' ) || exit;

class GimmeFive_Review_Watch {

	// Post meta: change state ('' | changed | pending | notice), the saved versions, when, and the version the owner chose to ignore.
	public const META_STATE     = 'gf_change_state';
	public const META_OLD       = 'gf_change_old';
	public const META_NEW       = 'gf_change_new';
	public const META_AT        = 'gf_change_at';
	public const META_DISMISSED = 'gf_change_dismissed';
	// Post meta: last time a sync saw this review on Google (GMT), and the result of the last full badge check.
	public const META_SEEN  = 'gf_last_seen_google';
	public const META_CHECK = 'gf_google_check';
	// Post meta on a hidden duplicate: the review it was linked into.
	public const META_LINKED_INTO = 'gf_linked_into';

	// Options: the running full-list pass, the last full check result, and the one-time schema notice.
	public const OPT_PASS          = 'gimmefive_full_pass_started';
	public const OPT_CHECK         = 'gimmefive_google_check';
	public const OPT_SCHEMA_DONE   = 'gimmefive_schema_off_v18';
	public const OPT_SCHEMA_NOTICE = 'gimmefive_schema_notice';

	// Reviews changed during this request's sync, for one summary email at the end.
	private static array $changed_this_run = array();

	/**
	 * Register the sync hooks, the admin notices and the admin actions.
	 */
	public static function init(): void {
		add_action( 'gimmefive_after_sync_complete', array( __CLASS__, 'send_change_email' ), 20, 0 );
		add_action( 'admin_init', array( __CLASS__, 'maybe_turn_off_schema' ) );
		add_action( 'admin_notices', array( __CLASS__, 'render_admin_notices' ) );
		add_action( 'admin_post_gimmefive_review_change', array( __CLASS__, 'handle_review_change' ) );
		add_action( 'admin_post_gimmefive_link_google', array( __CLASS__, 'handle_link_google' ) );
		add_action( 'admin_post_gimmefive_dismiss_schema_notice', array( __CLASS__, 'handle_dismiss_schema_notice' ) );
	}

	/**
	 * Read the owner's choice for what a sync does when Google changes a review.
	 */
	public static function get_change_mode(): string {
		$alerts = GimmeFive_Options::get_group( GimmeFive_Options::OPT_ALERTS );
		$mode   = (string) ( $alerts['google_change_mode'] ?? 'update_notify' );
		return in_array( $mode, array( 'update_notify', 'ask_first', 'notify_only' ), true ) ? $mode : 'update_notify';
	}

	/**
	 * Build a short fingerprint of a review version, so the same Google wording is recognised on the next sync.
	 *
	 * @param array<string, mixed> $version author_name, rating and review_text.
	 */
	public static function fingerprint( array $version ): string {
		return md5( (string) wp_json_encode( self::clean_version( $version ) ) );
	}

	/**
	 * Keep only the fields that are compared and restored: name, stars and text.
	 *
	 * @param array<string, mixed> $version Raw version.
	 * @return array{author_name:string, rating:int, review_text:string}
	 */
	public static function clean_version( array $version ): array {
		return array(
			'author_name' => (string) ( $version['author_name'] ?? '' ),
			'rating'      => max( 1, min( 5, absint( $version['rating'] ?? 5 ) ) ),
			'review_text' => (string) ( $version['review_text'] ?? '' ),
		);
	}

	/**
	 * Decide what to do when a sync brings a new name, star rating or wording for a synced review; true means apply it now.
	 *
	 * @param int                  $post_id  Review post ID.
	 * @param array<string, mixed> $current  Stored version.
	 * @param array<string, mixed> $incoming Version Google sent.
	 */
	public static function on_google_change( int $post_id, array $current, array $incoming ): bool {
		$current  = self::clean_version( $current );
		$incoming = self::clean_version( $incoming );
		$fp       = self::fingerprint( $incoming );

		// The owner already chose to keep their wording over this exact Google version.
		if ( $fp === (string) get_post_meta( $post_id, self::META_DISMISSED, true ) ) {
			return false;
		}

		$mode  = self::get_change_mode();
		$state = (string) get_post_meta( $post_id, self::META_STATE, true );

		// Update and notify: save the old version for compare and restore, then let the new wording go live.
		if ( 'update_notify' === $mode ) {
			// Keep the oldest unseen version, so two edits in a row still compare against what the owner last saw.
			if ( 'changed' !== $state ) {
				update_post_meta( $post_id, self::META_OLD, wp_slash( (string) wp_json_encode( $current ) ) );
			}
			update_post_meta( $post_id, self::META_STATE, 'changed' );
			update_post_meta( $post_id, self::META_AT, current_time( 'mysql', true ) );
			delete_post_meta( $post_id, self::META_NEW );
			self::$changed_this_run[] = $post_id;
			return true;
		}

		// Ask me first or Notify only: keep the text as it is and park Google's version for the owner.
		$same_waiting = in_array( $state, array( 'pending', 'notice' ), true )
			&& self::fingerprint( self::read_version( $post_id, self::META_NEW ) ) === $fp;
		if ( ! $same_waiting ) {
			update_post_meta( $post_id, self::META_NEW, wp_slash( (string) wp_json_encode( $incoming ) ) );
			update_post_meta( $post_id, self::META_STATE, 'ask_first' === $mode ? 'pending' : 'notice' );
			update_post_meta( $post_id, self::META_AT, current_time( 'mysql', true ) );
			self::$changed_this_run[] = $post_id;
		}
		return false;
	}

	/**
	 * Clear a waiting change when Google's wording matches the site again.
	 */
	public static function on_google_matches( int $post_id ): void {
		$state = (string) get_post_meta( $post_id, self::META_STATE, true );
		if ( in_array( $state, array( 'pending', 'notice' ), true ) ) {
			self::clear_change( $post_id );
		}
	}

	/**
	 * Read a saved version (old or new) from post meta.
	 *
	 * @return array{author_name:string, rating:int, review_text:string}
	 */
	public static function read_version( int $post_id, string $meta_key ): array {
		$data = json_decode( (string) get_post_meta( $post_id, $meta_key, true ), true );
		return self::clean_version( is_array( $data ) ? $data : array() );
	}

	/**
	 * Read the version that is stored on the review right now.
	 *
	 * @return array{author_name:string, rating:int, review_text:string}
	 */
	public static function current_version( int $post_id ): array {
		return self::clean_version(
			array(
				'author_name' => get_post_meta( $post_id, 'author_name', true ),
				'rating'      => get_post_meta( $post_id, 'rating', true ),
				'review_text' => get_post_meta( $post_id, 'review_text', true ),
			)
		);
	}

	/**
	 * Write a version (name, stars, text) onto a review, keeping its date.
	 *
	 * @param array<string, mixed> $version Version to write.
	 */
	public static function apply_version( int $post_id, array $version ): void {
		$version = self::clean_version( $version );
		$date    = (string) get_post_meta( $post_id, 'review_date', true );
		wp_update_post(
			wp_slash(
				array(
					'ID'           => $post_id,
					'post_title'   => sprintf( '%s — %d★', $version['author_name'], $version['rating'] ),
					'post_content' => $version['review_text'],
				)
			)
		);
		update_post_meta( $post_id, 'author_name', wp_slash( $version['author_name'] ) );
		update_post_meta( $post_id, 'rating', $version['rating'] );
		update_post_meta( $post_id, 'review_text', wp_slash( $version['review_text'] ) );
		update_post_meta( $post_id, 'review_hash', wp_slash( GimmeFive_Repository::build_hash( $version['author_name'], $date, $version['review_text'], $version['rating'] ) ) );
	}

	/**
	 * Clear the change state of a review once the owner has dealt with it.
	 */
	public static function clear_change( int $post_id ): void {
		delete_post_meta( $post_id, self::META_STATE );
		delete_post_meta( $post_id, self::META_OLD );
		delete_post_meta( $post_id, self::META_NEW );
		delete_post_meta( $post_id, self::META_AT );
	}

	/**
	 * Record that a sync just saw this review on Google.
	 */
	public static function mark_seen( int $post_id ): void {
		update_post_meta( $post_id, self::META_SEEN, current_time( 'mysql', true ) );
	}

	/**
	 * Start a full pass over Google's review list (a SerpApi history import from its first page).
	 */
	public static function start_full_pass(): void {
		update_option( self::OPT_PASS, current_time( 'mysql', true ), false );
	}

	/**
	 * Finish a full pass: every badged review of this place that the pass did not see is tagged "Not found on Google".
	 *
	 * @param string $place_id Current Place ID.
	 */
	public static function finish_full_pass( string $place_id ): void {
		$started = (string) get_option( self::OPT_PASS, '' );
		// Without a recorded start there was no full pass, so nothing can be checked.
		if ( '' === $started ) {
			return;
		}

		$ids = get_posts(
			array(
				'post_type'      => GIMMEFIVE_CPT,
				'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_query'     => array(
					array(
						'key'   => 'verified_google',
						'value' => '1',
					),
				),
			)
		);

		$not_found = 0;
		foreach ( $ids as $id ) {
			$id        = (int) $id;
			$own_place = (string) get_post_meta( $id, 'place_id', true );
			// Reviews saved for another business cannot be checked against this one.
			if ( '' !== $own_place && $own_place !== $place_id ) {
				delete_post_meta( $id, self::META_CHECK );
				continue;
			}
			$seen = (string) get_post_meta( $id, self::META_SEEN, true );
			if ( '' !== $seen && $seen >= $started ) {
				update_post_meta( $id, self::META_CHECK, 'found' );
			} else {
				update_post_meta( $id, self::META_CHECK, 'not_found' );
				++$not_found;
			}
		}

		update_option(
			self::OPT_CHECK,
			array(
				'checked_at' => current_time( 'mysql', true ),
				'not_found'  => $not_found,
			),
			false
		);
		delete_option( self::OPT_PASS );
	}

	/**
	 * Count reviews that need the owner: Google changes and badged reviews not found on Google.
	 *
	 * @return array{changed:int, waiting:int, not_found:int}
	 */
	public static function attention_counts(): array {
		$count = static function ( string $key, array $values ): int {
			$q = new WP_Query(
				array(
					'post_type'      => GIMMEFIVE_CPT,
					'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
					'posts_per_page' => 1,
					'fields'         => 'ids',
					'meta_query'     => array(
						array(
							'key'     => $key,
							'value'   => $values,
							'compare' => 'IN',
						),
					),
				)
			);
			return (int) $q->found_posts;
		};
		return array(
			'changed'   => $count( self::META_STATE, array( 'changed' ) ),
			'waiting'   => $count( self::META_STATE, array( 'pending', 'notice' ) ),
			'not_found' => $count( self::META_CHECK, array( 'not_found' ) ),
		);
	}

	/**
	 * Send one email after a sync that changed reviews, to the alert addresses, when the owner wants it.
	 */
	public static function send_change_email(): void {
		$ids = array_values( array_unique( array_map( 'intval', self::$changed_this_run ) ) );
		self::$changed_this_run = array();
		if ( empty( $ids ) ) {
			return;
		}
		$alerts = GimmeFive_Options::get_group( GimmeFive_Options::OPT_ALERTS );
		if ( empty( $alerts['google_change_email'] ) ) {
			return;
		}
		$recipients = GimmeFive_Alerts::parse_recipients( (string) ( $alerts['neg_alert_recipients'] ?? '' ) );
		if ( empty( $recipients ) ) {
			return;
		}

		$mode      = self::get_change_mode();
		$site_name = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
		$subject   = sprintf(
			/* translators: 1: number of reviews, 2: site name */
			__( '%1$d Google review(s) changed on %2$s', 'gimmefive' ),
			count( $ids ),
			$site_name
		);

		// One line saying what the plugin did, depending on the chosen mode.
		$did = array(
			'update_notify' => __( 'The new wording is live on your site. The old wording is saved, so you can compare or restore it.', 'gimmefive' ),
			'ask_first'     => __( 'The changes are waiting for your approval. Your site still shows the old wording.', 'gimmefive' ),
			'notify_only'   => __( 'Your site still shows the old wording. You can apply the change from the Reviews tab.', 'gimmefive' ),
		);

		$lines = array( __( 'A reviewer changed these reviews on Google:', 'gimmefive' ), '' );
		foreach ( $ids as $id ) {
			$lines[] = sprintf(
				/* translators: 1: reviewer name, 2: star rating */
				__( '%1$s - %2$d / 5 stars', 'gimmefive' ),
				(string) get_post_meta( $id, 'author_name', true ),
				absint( get_post_meta( $id, 'rating', true ) )
			);
		}
		$lines[] = '';
		$lines[] = $did[ $mode ];
		$lines[] = sprintf(
			/* translators: %s: WordPress admin reviews URL */
			__( 'See them in WordPress: %s', 'gimmefive' ),
			self::attention_url()
		);

		wp_mail( $recipients, $subject, implode( "\n", $lines ) );
	}

	/**
	 * Admin URL of the Reviews tab filtered to reviews that need attention.
	 */
	public static function attention_url(): string {
		return admin_url( 'admin.php?page=' . GimmeFive_Admin::MENU_SLUG . '&tab=reviews&filter_attention=1#gf-section-list' );
	}

	/**
	 * Turn review schema off once on every site when updating to 1.8.0, and remember to explain why.
	 */
	public static function maybe_turn_off_schema(): void {
		if ( get_option( self::OPT_SCHEMA_DONE ) ) {
			return;
		}
		$design = GimmeFive_Options::get_group( GimmeFive_Options::OPT_DESIGN );
		// Show the one-time notice only to sites where schema was on and is now switched off.
		if ( ! empty( $design['schema_enabled'] ) ) {
			$design['schema_enabled'] = 0;
			GimmeFive_Options::update_group( GimmeFive_Options::OPT_DESIGN, $design );
			update_option( self::OPT_SCHEMA_NOTICE, 1, false );
		}
		update_option( self::OPT_SCHEMA_DONE, 1, false );
	}

	/**
	 * Show the summary notices on the GimmeFive page and the Dashboard: schema turned off, Google changes, badges not found.
	 */
	public static function render_admin_notices(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$on_ours = isset( $_GET['page'] ) && GimmeFive_Admin::MENU_SLUG === $_GET['page']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! $on_ours && ! ( $screen && 'dashboard' === $screen->id ) ) {
			return;
		}

		// One-time notice that schema was switched off, with a dismiss link.
		if ( get_option( self::OPT_SCHEMA_NOTICE ) ) {
			$dismiss = wp_nonce_url( admin_url( 'admin-post.php?action=gimmefive_dismiss_schema_notice' ), 'gimmefive_dismiss_schema_notice' );
			echo '<div class="notice notice-info"><p><strong>' . esc_html__( 'GimmeFive turned off review schema.', 'gimmefive' ) . '</strong> '
				. esc_html__( 'Review schema is hidden code that only search engines read. Google ignores review stars that a business shows about itself and can treat them as spam, so it is safer off. The stars on your pages look exactly the same. You can turn it back on in Frontend Design.', 'gimmefive' )
				. ' <a href="' . esc_url( $dismiss ) . '">' . esc_html__( 'Dismiss', 'gimmefive' ) . '</a></p></div>';
		}

		$counts = self::attention_counts();
		$parts  = array();
		if ( $counts['changed'] > 0 ) {
			/* translators: %d: number of reviews */
			$parts[] = sprintf( _n( '%d review was changed on Google and updated on your site.', '%d reviews were changed on Google and updated on your site.', $counts['changed'], 'gimmefive' ), $counts['changed'] );
		}
		if ( $counts['waiting'] > 0 ) {
			/* translators: %d: number of reviews */
			$parts[] = sprintf( _n( '%d change from Google is waiting for you.', '%d changes from Google are waiting for you.', $counts['waiting'], 'gimmefive' ), $counts['waiting'] );
		}
		if ( $counts['not_found'] > 0 ) {
			/* translators: %d: number of reviews */
			$parts[] = sprintf( _n( '%d review with the Verified Google badge was not found on Google.', '%d reviews with the Verified Google badge were not found on Google.', $counts['not_found'], 'gimmefive' ), $counts['not_found'] );
		}
		if ( empty( $parts ) ) {
			return;
		}
		echo '<div class="notice notice-warning"><p><strong>' . esc_html__( 'GimmeFive:', 'gimmefive' ) . '</strong> ' . esc_html( implode( ' ', $parts ) )
			. ' <a href="' . esc_url( self::attention_url() ) . '">' . esc_html__( 'Review them', 'gimmefive' ) . '</a></p></div>';
	}

	/**
	 * Handle the Compare buttons on the Reviews tab: restore, approve, apply, keep current, or mark as seen.
	 */
	public static function handle_review_change(): void {
		$post_id = absint( $_POST['review_id'] ?? 0 );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized request.', 'gimmefive' ) );
		}
		check_admin_referer( 'gimmefive_review_change_' . $post_id );
		if ( GIMMEFIVE_CPT !== get_post_type( $post_id ) ) {
			self::back( 'error', __( 'Could not update review.', 'gimmefive' ) );
		}

		$do    = sanitize_key( (string) ( $_POST['do'] ?? '' ) );
		$state = (string) get_post_meta( $post_id, self::META_STATE, true );

		// Restore: put the old wording back and ignore this Google version until Google changes it again.
		if ( 'restore' === $do && 'changed' === $state ) {
			update_post_meta( $post_id, self::META_DISMISSED, self::fingerprint( self::current_version( $post_id ) ) );
			self::apply_version( $post_id, self::read_version( $post_id, self::META_OLD ) );
			self::clear_change( $post_id );
			self::back( 'success', __( 'Old wording restored. The next sync keeps it unless the reviewer changes the review on Google again.', 'gimmefive' ) );
		}
		// Seen: the new wording stays and the notice goes away.
		if ( 'seen' === $do && 'changed' === $state ) {
			self::clear_change( $post_id );
			self::back( 'success', __( 'Marked as seen. The new wording stays.', 'gimmefive' ) );
		}
		// Approve or apply: Google's waiting version goes live.
		if ( 'apply' === $do && in_array( $state, array( 'pending', 'notice' ), true ) ) {
			self::apply_version( $post_id, self::read_version( $post_id, self::META_NEW ) );
			self::clear_change( $post_id );
			delete_post_meta( $post_id, self::META_DISMISSED );
			self::back( 'success', __( 'The change from Google is now live on your site.', 'gimmefive' ) );
		}
		// Keep current: the site keeps its wording and this Google version is not raised again.
		if ( 'keep' === $do && in_array( $state, array( 'pending', 'notice' ), true ) ) {
			update_post_meta( $post_id, self::META_DISMISSED, self::fingerprint( self::read_version( $post_id, self::META_NEW ) ) );
			self::clear_change( $post_id );
			self::back( 'success', __( 'Kept your current wording. This change from Google will not be raised again.', 'gimmefive' ) );
		}
		self::back( 'error', __( 'Nothing to change on this review.', 'gimmefive' ) );
	}

	/**
	 * List synced Google reviews that a badged review can be linked to, the same reviewer first.
	 *
	 * @return array<int, array{id:int, label:string}>
	 */
	public static function link_candidates( string $author_name, int $exclude_id ): array {
		static $synced = null;
		// Read the synced reviews once per page load.
		if ( null === $synced ) {
			$synced = array();
			$ids    = get_posts(
				array(
					'post_type'      => GIMMEFIVE_CPT,
					'post_status'    => array( 'publish', 'draft' ),
					'posts_per_page' => 300,
					'fields'         => 'ids',
					'no_found_rows'  => true,
					'meta_query'     => array(
						array(
							'key'     => 'source',
							'value'   => array( 'serpapi', 'places_api' ),
							'compare' => 'IN',
						),
						array(
							'key'     => 'google_review_id',
							'value'   => '',
							'compare' => '!=',
						),
					),
				)
			);
			foreach ( $ids as $id ) {
				$id       = (int) $id;
				$synced[] = array(
					'id'     => $id,
					'author' => (string) get_post_meta( $id, 'author_name', true ),
					'label'  => sprintf(
						'%s, %d★, %s: %s',
						(string) get_post_meta( $id, 'author_name', true ),
						absint( get_post_meta( $id, 'rating', true ) ),
						substr( (string) get_post_meta( $id, 'review_date', true ), 0, 10 ),
						wp_html_excerpt( (string) get_post_meta( $id, 'review_text', true ), 50, '...' )
					),
				);
			}
		}
		$same   = array();
		$others = array();
		foreach ( $synced as $row ) {
			if ( $row['id'] === $exclude_id ) {
				continue;
			}
			if ( 0 === strcasecmp( trim( $row['author'] ), trim( $author_name ) ) ) {
				$same[] = $row;
			} else {
				$others[] = $row;
			}
		}
		return array_slice( array_merge( $same, $others ), 0, 100 );
	}

	/**
	 * Link a badged review to the matching review the sync stored: it takes that review's Google ID, and the duplicate is hidden (not deleted).
	 */
	public static function handle_link_google(): void {
		$post_id   = absint( $_POST['review_id'] ?? 0 );
		$target_id = absint( $_POST['target_id'] ?? 0 );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized request.', 'gimmefive' ) );
		}
		check_admin_referer( 'gimmefive_link_google_' . $post_id );
		if ( GIMMEFIVE_CPT !== get_post_type( $post_id ) || GIMMEFIVE_CPT !== get_post_type( $target_id ) || $post_id === $target_id ) {
			self::back( 'error', __( 'Choose the matching Google review first.', 'gimmefive' ) );
		}
		$gid = (string) get_post_meta( $target_id, 'google_review_id', true );
		if ( '' === $gid ) {
			self::back( 'error', __( 'That review has no Google ID to link to.', 'gimmefive' ) );
		}

		// Move the Google ID to this review, so future syncs match and refresh this one.
		update_post_meta( $post_id, 'google_review_id', wp_slash( $gid ) );
		update_post_meta( $post_id, self::META_CHECK, 'found' );
		$seen = (string) get_post_meta( $target_id, self::META_SEEN, true );
		if ( '' !== $seen ) {
			update_post_meta( $post_id, self::META_SEEN, $seen );
		}
		if ( '' === (string) get_post_meta( $post_id, 'place_id', true ) ) {
			update_post_meta( $post_id, 'place_id', wp_slash( (string) get_post_meta( $target_id, 'place_id', true ) ) );
		}
		// Take the synced copy's link to the review on Google, so the card's Google icon works at once.
		$review_url = GimmeFive_Repository::sanitize_review_url( (string) get_post_meta( $target_id, 'review_url', true ) );
		if ( '' !== $review_url && '' === (string) get_post_meta( $post_id, 'review_url', true ) ) {
			update_post_meta( $post_id, 'review_url', wp_slash( $review_url ) );
		}

		// The synced copy is a duplicate now: hide it, never delete it, and note where it went.
		update_post_meta( $target_id, 'google_review_id', '' );
		update_post_meta( $target_id, self::META_LINKED_INTO, $post_id );
		GimmeFive_Repository::set_visibility( $target_id, false );

		self::back( 'success', __( 'Linked to the Google review. The synced copy of it is now hidden (not deleted), so it does not show twice.', 'gimmefive' ) );
	}

	/**
	 * Hide the one-time "schema turned off" notice for good.
	 */
	public static function handle_dismiss_schema_notice(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized request.', 'gimmefive' ) );
		}
		check_admin_referer( 'gimmefive_dismiss_schema_notice' );
		delete_option( self::OPT_SCHEMA_NOTICE );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=' . GimmeFive_Admin::MENU_SLUG ) );
		exit;
	}

	/**
	 * Save a one-time notice and go back to the reviews that need attention.
	 */
	private static function back( string $type, string $message ): void {
		// Same short-lived notice the admin page shows after its own actions.
		set_transient(
			'gimmefive_notice_' . get_current_user_id(),
			array(
				'type'    => $type,
				'message' => $message,
			),
			5 * MINUTE_IN_SECONDS
		);
		wp_safe_redirect( self::attention_url() );
		exit;
	}
}
