<?php
/**
 * Negative review instant email alerts and Weekly/Monthly/On-Demand missed-review audit.
 *
 * @package GimmeFive
 */

defined( 'ABSPATH' ) || exit;

class GimmeFive_Alerts {

	public const AUDIT_CRON_HOOK = 'gimmefive_cron_audit';

	// Give up on a review's alert email after this many failed wp_mail() attempts.
	public const ALERT_MAX_ATTEMPTS = 3;
	// When more reviews than this are pending in one run, send a single digest email instead.
	public const DIGEST_THRESHOLD = 5;

	/**
	 * Register alert hooks for new reviews and scheduled audits.
	 */
	public static function init(): void {
		add_action( 'gimmefive_new_reviews_inserted', array( __CLASS__, 'handle_new_reviews' ), 10, 2 );
		add_action( self::AUDIT_CRON_HOOK, array( __CLASS__, 'run_missed_review_audit' ) );
		// Re-create the audit cron event if it was lost; runs on each request but costs one lookup.
		add_action( 'init', array( __CLASS__, 'ensure_audit_cron_scheduled' ) );
	}

	// Re-create the missed-review audit cron event when it is missing; never throws.
	public static function ensure_audit_cron_scheduled(): void {
		try {
			// The normal case: the event already exists, so do nothing.
			if ( ! wp_next_scheduled( self::AUDIT_CRON_HOOK ) ) {
				self::reschedule_audit_cron();
			}
		} catch ( \Throwable $e ) {
			// A failed self-heal must not break the page load; the next request tries again.
			return;
		}
	}

	/**
	 * Reschedule the Weekly/Monthly missed-review audit WP-Cron event.
	 */
	public static function reschedule_audit_cron(): void {
		wp_clear_scheduled_hook( self::AUDIT_CRON_HOOK );

		$conn       = GimmeFive_Options::get_group( GimmeFive_Options::OPT_CONNECTION );
		$interval   = (string) ( $conn['audit_interval'] ?? 'weekly' );
		$recurrence = 'monthly' === $interval ? 'gimmefive_monthly' : 'weekly';

		wp_schedule_event( time() + DAY_IN_SECONDS, $recurrence, self::AUDIT_CRON_HOOK );
	}

	/**
	 * Inspect newly inserted reviews and send urgent alerts for low-star ratings.
	 *
	 * @param array<int, int> $inserted_ids Newly created gimmefive_review post IDs.
	 * @param bool            $is_manual    Whether triggered by manual sync.
	 */
	public static function handle_new_reviews( array $inserted_ids, bool $is_manual = false ): void {
		$alerts = GimmeFive_Options::get_group( GimmeFive_Options::OPT_ALERTS );
		if ( empty( $alerts['neg_alert_enabled'] ) ) {
			return;
		}

		$recipients = self::parse_recipients( (string) ( $alerts['neg_alert_recipients'] ?? '' ) );
		if ( empty( $recipients ) ) {
			return;
		}

		$threshold = max( 1, min( 4, absint( $alerts['neg_alert_threshold'] ?? 3 ) ) );
		$summary   = GimmeFive_Options::get_group( GimmeFive_Options::OPT_SUMMARY );
		$maps_url  = self::resolve_google_listing_url( $summary );
		$site_name = (string) get_bloginfo( 'name' );

		// Collect the new reviews plus any reviews whose earlier email failed and still has retries left.
		$candidates = array_unique( array_merge( array_map( 'intval', $inserted_ids ), self::retry_candidate_ids() ) );

		// Keep only the reviews that are not yet alerted and fall at or under the star threshold.
		$pending = array();
		foreach ( $candidates as $post_id ) {
			$post_id = (int) $post_id;
			if ( GIMMEFIVE_CPT !== get_post_type( $post_id ) ) {
				continue;
			}
			$already_sent = '1' === (string) get_post_meta( $post_id, 'alert_sent', true );
			$rating       = absint( get_post_meta( $post_id, 'rating', true ) );
			if ( $already_sent || $rating > $threshold ) {
				continue;
			}
			$pending[] = $post_id;
		}

		if ( empty( $pending ) ) {
			return;
		}

		// Many reviews in one run: send one digest email and record its outcome for each review.
		if ( self::needs_digest( count( $pending ) ) ) {
			$digest_sent = self::send_digest( $pending, $recipients, $site_name, $maps_url );
			foreach ( $pending as $post_id ) {
				self::record_alert_result( (int) $post_id, $digest_sent );
			}
			return;
		}

		foreach ( $pending as $post_id ) {
			$post_id = (int) $post_id;

			$rating = absint( get_post_meta( $post_id, 'rating', true ) );
			$author = (string) get_post_meta( $post_id, 'author_name', true );
			$text   = (string) get_post_meta( $post_id, 'review_text', true );
			$date   = (string) get_post_meta( $post_id, 'review_date', true );

			$subject = sprintf(
				/* translators: 1: star rating, 2: site name */
				__( '[Urgent] New %1$d-Star Google Review on %2$s', 'gimmefive' ),
				$rating,
				$site_name
			);

			$lines = array(
				sprintf(
					/* translators: %d: star rating */
					__( 'A new %d-star Google review requires your attention:', 'gimmefive' ),
					$rating
				),
				'',
				sprintf(
					/* translators: %s: reviewer name */
					__( 'Reviewer: %s', 'gimmefive' ),
					$author
				),
				sprintf(
					/* translators: %d: star rating out of 5 */
					__( 'Rating: %d / 5', 'gimmefive' ),
					$rating
				),
				sprintf(
					/* translators: %s: review date */
					__( 'Date: %s', 'gimmefive' ),
					$date
				),
				'',
				__( 'Review Comment:', 'gimmefive' ),
				'' !== trim( $text ) ? $text : __( '(No written comment left)', 'gimmefive' ),
				'',
				sprintf(
					/* translators: %s: Google Maps listing URL */
					__( 'Respond on Google Maps: %s', 'gimmefive' ),
					$maps_url
				),
				sprintf(
					/* translators: %s: WordPress admin reviews URL */
					__( 'Manage in WordPress: %s', 'gimmefive' ),
					admin_url( 'admin.php?page=gimme-five-reviews&tab=reviews' )
				),
			);

			$sent = wp_mail( $recipients, $subject, implode( "\n", $lines ) );
			self::record_alert_result( $post_id, (bool) $sent );
		}
	}

	// Decide whether a run's pending count is large enough to need one digest email instead of one per review.
	public static function needs_digest( int $pending_count ): bool {
		return $pending_count > self::DIGEST_THRESHOLD;
	}

	// Work out the new alert state after one send: success marks it sent; a failure counts an attempt and gives up at the limit.
	public static function next_alert_state( bool $sent, int $attempts ): array {
		if ( $sent ) {
			return array(
				'alert_sent'     => '1',
				'alert_attempts' => $attempts,
			);
		}

		$attempts = $attempts + 1;
		return array(
			// Leave alert_sent unset (null here) until the final attempt, so the review is retried on a later run.
			'alert_sent'     => $attempts >= self::ALERT_MAX_ATTEMPTS ? '1' : null,
			'alert_attempts' => $attempts,
		);
	}

	// Save the outcome of one alert send to the review's post meta.
	private static function record_alert_result( int $post_id, bool $sent ): void {
		$attempts = absint( get_post_meta( $post_id, 'alert_attempts', true ) );
		$state    = self::next_alert_state( $sent, $attempts );

		// Keep the attempt counter only when the send failed, so a later success does not leave a stale count.
		if ( ! $sent ) {
			update_post_meta( $post_id, 'alert_attempts', (string) $state['alert_attempts'] );
		}
		if ( null !== $state['alert_sent'] ) {
			update_post_meta( $post_id, 'alert_sent', $state['alert_sent'] );
		}
	}

	// Find reviews whose earlier alert email failed and that are not yet marked sent, so the next run retries them.
	private static function retry_candidate_ids(): array {
		$ids = get_posts(
			array(
				'post_type'      => GIMMEFIVE_CPT,
				'post_status'    => 'any',
				'posts_per_page' => 50,
				'fields'         => 'ids',
				'meta_query'     => array(
					'relation' => 'AND',
					array(
						'key'     => 'alert_attempts',
						'compare' => 'EXISTS',
					),
					array(
						'key'     => 'alert_sent',
						'value'   => '1',
						'compare' => '!=',
					),
				),
			)
		);

		return array_map( 'intval', (array) $ids );
	}

	// Build and send one digest email that lists several reviews at once; returns the wp_mail result.
	private static function send_digest( array $post_ids, array $recipients, string $site_name, string $maps_url ): bool {
		$count = count( $post_ids );

		$subject = sprintf(
			/* translators: 1: number of reviews, 2: site name */
			__( '[Urgent] %1$d New Low-Star Google Reviews on %2$s', 'gimmefive' ),
			$count,
			$site_name
		);

		$lines = array(
			sprintf(
				/* translators: %d: number of reviews */
				__( '%d new low-star Google reviews need your attention:', 'gimmefive' ),
				$count
			),
			'',
		);

		foreach ( $post_ids as $post_id ) {
			$post_id = (int) $post_id;
			$author  = (string) get_post_meta( $post_id, 'author_name', true );
			$rating  = absint( get_post_meta( $post_id, 'rating', true ) );
			$text    = trim( (string) preg_replace( '/\s+/', ' ', (string) get_post_meta( $post_id, 'review_text', true ) ) );
			// Short excerpt keeps the digest readable; reviews with no comment say so.
			$excerpt = '' !== $text ? self::excerpt( $text, 120 ) : __( '(No written comment left)', 'gimmefive' );

			$lines[] = sprintf(
				/* translators: 1: reviewer name, 2: star rating, 3: short review excerpt */
				__( '%1$s - %2$d / 5 stars - "%3$s"', 'gimmefive' ),
				$author,
				$rating,
				$excerpt
			);
		}

		$lines[] = '';
		$lines[] = sprintf(
			/* translators: %s: Google Maps listing URL */
			__( 'Respond on Google Maps: %s', 'gimmefive' ),
			$maps_url
		);
		$lines[] = sprintf(
			/* translators: %s: WordPress admin reviews URL */
			__( 'Manage in WordPress: %s', 'gimmefive' ),
			admin_url( 'admin.php?page=gimme-five-reviews&tab=reviews' )
		);

		return (bool) wp_mail( $recipients, $subject, implode( "\n", $lines ) );
	}

	// Shorten text to a maximum length (characters), adding an ellipsis when it was cut.
	private static function excerpt( string $text, int $max ): string {
		$use_mb = function_exists( 'mb_strlen' ) && function_exists( 'mb_substr' );
		$length = $use_mb ? mb_strlen( $text ) : strlen( $text );
		if ( $length <= $max ) {
			return $text;
		}
		return rtrim( $use_mb ? mb_substr( $text, 0, $max ) : substr( $text, 0, $max ) ) . '...';
	}

	/**
	 * Compare Google's total review count against locally stored reviews and send an audit email if reviews are missing.
	 *
	 * @param bool $is_manual Whether triggered manually via the admin button.
	 * @return array{success:bool, message:string, missing:int, email_sent:bool, last_audit_at:string}
	 */
	public static function run_missed_review_audit( bool $is_manual = false ): array {
		$alerts     = GimmeFive_Options::get_group( GimmeFive_Options::OPT_ALERTS );
		$recipients = self::parse_recipients( (string) ( $alerts['audit_recipients'] ?? '' ) );
		$summary    = GimmeFive_Options::get_group( GimmeFive_Options::OPT_SUMMARY );

		$google_total = absint( $summary['google_total_count'] ?? 0 );
		$stored_total = GimmeFive_Repository::get_stored_count( false );
		$missing      = max( 0, $google_total - $stored_total );

		// When running automatically via WP-Cron, skip quietly if audit emails are disabled or unconfigured.
		if ( ! $is_manual && ( empty( $alerts['audit_enabled'] ) || empty( $recipients ) ) ) {
			return array(
				'success'       => true,
				'message'       => '',
				'missing'       => $missing,
				'email_sent'    => false,
				'last_audit_at' => (string) ( $alerts['last_audit_at'] ?? '' ),
			);
		}

		$now                     = current_time( 'mysql', true );
		$alerts['last_audit_at'] = $now;
		GimmeFive_Options::update_group( GimmeFive_Options::OPT_ALERTS, $alerts );

		if ( 0 === $google_total ) {
			return array(
				'success'       => true,
				'message'       => __( 'Audit complete: No Google review total has been synced yet. Run a sync under Connection & Sync first.', 'gimmefive' ),
				'missing'       => 0,
				'email_sent'    => false,
				'last_audit_at' => $now,
			);
		}

		if ( $google_total <= $stored_total ) {
			return array(
				'success'       => true,
				'message'       => sprintf(
					/* translators: 1: stored count, 2: Google total */
					__( 'Audit complete: No missing gap found (%1$d stored in WordPress vs %2$d reported by Google). No email sent.', 'gimmefive' ),
					$stored_total,
					$google_total
				),
				'missing'       => 0,
				'email_sent'    => false,
				'last_audit_at' => $now,
			);
		}

		if ( empty( $alerts['audit_enabled'] ) ) {
			return array(
				'success'       => false,
				'message'       => sprintf(
					/* translators: %d: missing review count */
					__( 'Audit found %d unimported review(s), but "Enable Audit Check" is turned off. Enable it and save to send audit emails.', 'gimmefive' ),
					$missing
				),
				'missing'       => $missing,
				'email_sent'    => false,
				'last_audit_at' => $now,
			);
		}

		if ( empty( $recipients ) ) {
			return array(
				'success'       => false,
				'message'       => sprintf(
					/* translators: %d: missing review count */
					__( 'Audit found %d unimported review(s), but no valid Audit Recipient Email is saved.', 'gimmefive' ),
					$missing
				),
				'missing'       => $missing,
				'email_sent'    => false,
				'last_audit_at' => $now,
			);
		}

		$site_name = (string) get_bloginfo( 'name' );
		$maps_url  = self::resolve_google_listing_url( $summary );

		$subject = sprintf(
			/* translators: 1: missing review count, 2: site name */
			__( 'Google Review Audit: %1$d Review(s) Not Yet Imported on %2$s', 'gimmefive' ),
			$missing,
			$site_name
		);

		$lines = array(
			__( 'Hello,', 'gimmefive' ),
			'',
			__( 'Your GimmeFive missed-review audit detected a difference between Google and your local review archive:', 'gimmefive' ),
			'',
			sprintf(
				/* translators: %d: total review count reported by Google */
				__( 'Total reviews reported by Google: %d', 'gimmefive' ),
				$google_total
			),
			sprintf(
				/* translators: %d: number of reviews stored in WordPress */
				__( 'Reviews stored in WordPress: %d', 'gimmefive' ),
				$stored_total
			),
			sprintf(
				/* translators: %d: missing review count */
				__( 'Missing reviews: %d', 'gimmefive' ),
				$missing
			),
			'',
			__( 'Tip: Use "Import Full History" (SerpApi) under Connection & Sync, or use the CSV/JSON Bulk Importer / Manual Entry under Reviews & Import.', 'gimmefive' ),
			'',
			sprintf(
				/* translators: %s: Google Maps listing URL */
				__( 'Check Google Listing: %s', 'gimmefive' ),
				$maps_url
			),
			sprintf(
				/* translators: %s: WordPress admin import URL */
				__( 'Import or Add Manually: %s', 'gimmefive' ),
				admin_url( 'admin.php?page=gimme-five-reviews&tab=reviews' )
			),
		);

		$sent = wp_mail( $recipients, $subject, implode( "\n", $lines ) );

		if ( ! $sent ) {
			return array(
				'success'       => false,
				'message'       => sprintf(
					/* translators: %d: missing review count */
					__( 'Audit found %d missing review(s), but wp_mail() failed to send the reminder email. Check your SMTP settings.', 'gimmefive' ),
					$missing
				),
				'missing'       => $missing,
				'email_sent'    => false,
				'last_audit_at' => $now,
			);
		}

		return array(
			'success'       => true,
			'message'       => sprintf(
				/* translators: 1: missing review count, 2: recipient email list */
				__( 'Audit complete: Found %1$d missing review(s) and sent reminder email to %2$s.', 'gimmefive' ),
				$missing,
				implode( ', ', $recipients )
			),
			'missing'       => $missing,
			'email_sent'    => true,
			'last_audit_at' => $now,
		);
	}

	/**
	 * Send a diagnostic test email to verify wp_mail() delivery.
	 *
	 * @return array{success:bool, message:string}
	 */
	public static function send_test_email( string $recipient = '' ): array {
		$alerts = GimmeFive_Options::get_group( GimmeFive_Options::OPT_ALERTS );
		$target = '' !== trim( $recipient )
			? self::parse_recipients( $recipient )
			: self::parse_recipients( (string) ( $alerts['neg_alert_recipients'] ?? '' ) );

		if ( empty( $target ) ) {
			$fallback = sanitize_email( (string) get_option( 'admin_email', '' ) );
			if ( is_email( $fallback ) ) {
				$target = array( $fallback );
			}
		}

		if ( empty( $target ) ) {
			return array(
				'success' => false,
				'message' => __( 'Please enter at least one valid email address before sending a test email.', 'gimmefive' ),
			);
		}

		$summary  = GimmeFive_Options::get_group( GimmeFive_Options::OPT_SUMMARY );
		$maps_url = self::resolve_google_listing_url( $summary );
		$subject  = sprintf(
			/* translators: %s: site name */
			__( '[Test] GimmeFive Alert & Audit Email — %s', 'gimmefive' ),
			get_bloginfo( 'name' )
		);

		$body = implode(
			"\n",
			array(
				__( 'This is a test alert from GimmeFive: Google Reviews Sync, Bad Review Alerts & QR Invites.', 'gimmefive' ),
				'',
				__( 'If you received this message, WordPress wp_mail() delivery is working properly for negative review alerts and missed-review audits.', 'gimmefive' ),
				'',
				sprintf(
					/* translators: %s: Google Maps listing URL */
					__( 'Google Listing URL: %s', 'gimmefive' ),
					$maps_url
				),
				sprintf(
					/* translators: %s: WordPress admin alerts URL */
					__( 'Plugin Settings: %s', 'gimmefive' ),
					admin_url( 'admin.php?page=gimme-five-reviews&tab=alerts' )
				),
			)
		);

		$sent = wp_mail( $target, $subject, $body );
		if ( ! $sent ) {
			return array(
				'success' => false,
				'message' => __( 'wp_mail() returned false. Check your WordPress SMTP / mail configuration.', 'gimmefive' ),
			);
		}

		return array(
			'success' => true,
			'message' => sprintf(
				/* translators: %s: recipient email list */
				__( 'Test email sent successfully to: %s', 'gimmefive' ),
				implode( ', ', $target )
			),
		);
	}

	/**
	 * Resolve a clickable Google Maps URL from summary data or Place ID.
	 *
	 * @param array<string, mixed> $summary Summary option values.
	 */
	private static function resolve_google_listing_url( array $summary ): string {
		if ( ! empty( $summary['google_maps_uri'] ) ) {
			return (string) $summary['google_maps_uri'];
		}
		$conn     = GimmeFive_Options::get_group( GimmeFive_Options::OPT_CONNECTION );
		$place_id = trim( (string) ( $conn['place_id'] ?? '' ) );
		if ( '' !== $place_id ) {
			return 'https://search.google.com/local/reviews?placeid=' . rawurlencode( $place_id );
		}
		return home_url( '/' );
	}

	/**
	 * Parse and validate comma-separated email recipients.
	 *
	 * @return array<int, string>
	 */
	private static function parse_recipients( string $raw ): array {
		$items = array_filter( array_map( 'trim', explode( ',', $raw ) ) );
		$valid = array();
		foreach ( $items as $item ) {
			$email = sanitize_email( $item );
			if ( is_email( $email ) ) {
				$valid[] = $email;
			}
		}
		return array_values( array_unique( $valid ) );
	}
}
