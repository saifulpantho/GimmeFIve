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
	// WP-Cron hook for the weekly summary email.
	public const WEEKLY_CRON_HOOK = 'gimmefive_cron_weekly';
	// Post meta that marks a review as already posted to Slack or the webhook.
	public const META_CHAT_SENT = 'gf_chat_sent';
	// Option that keeps the result of the last Slack or webhook message, for the Alerts tab.
	public const OPT_CHAT_LAST = 'gimmefive_chat_last';

	/**
	 * Register alert hooks for new reviews and scheduled audits.
	 */
	public static function init(): void {
		add_action( 'gimmefive_new_reviews_inserted', array( __CLASS__, 'handle_new_reviews' ), 10, 2 );
		add_action( self::AUDIT_CRON_HOOK, array( __CLASS__, 'run_missed_review_audit' ) );
		// Re-create the audit cron event if it was lost; runs on each request but costs one lookup.
		add_action( 'init', array( __CLASS__, 'ensure_audit_cron_scheduled' ) );
		// Slack or webhook alerts run after the email alerts and do not depend on them.
		add_action( 'gimmefive_new_reviews_inserted', array( __CLASS__, 'handle_new_reviews_chat' ), 20, 2 );
		// Weekly summary email: the cron event sends it and plans the next one.
		add_action( self::WEEKLY_CRON_HOOK, array( __CLASS__, 'run_scheduled_weekly_report' ) );
		add_action( 'init', array( __CLASS__, 'ensure_weekly_cron_scheduled' ) );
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

	// Plan the weekly summary when it is turned on but has no event (lost event or first run); never throws.
	public static function ensure_weekly_cron_scheduled(): void {
		try {
			$alerts = GimmeFive_Options::get_group( GimmeFive_Options::OPT_ALERTS );
			if ( ! empty( $alerts['weekly_enabled'] ) && ! wp_next_scheduled( self::WEEKLY_CRON_HOOK ) ) {
				self::reschedule_weekly_cron();
			}
		} catch ( \Throwable $e ) {
			// A failed self-heal must not break the page load; the next request tries again.
			return;
		}
	}

	// Clear the weekly summary event and, when the summary is on, plan the next one at the chosen day and hour.
	public static function reschedule_weekly_cron(): void {
		wp_clear_scheduled_hook( self::WEEKLY_CRON_HOOK );
		$alerts = GimmeFive_Options::get_group( GimmeFive_Options::OPT_ALERTS );
		if ( empty( $alerts['weekly_enabled'] ) ) {
			return;
		}
		$next = self::next_weekly_time( (string) ( $alerts['weekly_day'] ?? 'monday' ), (int) ( $alerts['weekly_hour'] ?? 9 ) );
		// One event at a time; the next is planned after each send, so daylight saving changes never shift the hour.
		wp_schedule_single_event( $next, self::WEEKLY_CRON_HOOK );
	}

	// Next time (Unix seconds) that falls on the given weekday and hour in the site's time zone, always in the future.
	public static function next_weekly_time( string $day, int $hour ): int {
		$day  = in_array( $day, GimmeFive_Options::week_days(), true ) ? $day : 'monday';
		$hour = max( 0, min( 23, $hour ) );
		$zone = wp_timezone();
		$now  = new DateTimeImmutable( 'now', $zone );
		$cand = $now->setTime( $hour, 0, 0 );
		// Walk forward day by day until the weekday matches and the time is still ahead.
		for ( $i = 0; $i < 8; $i++ ) {
			if ( strtolower( $cand->format( 'l' ) ) === $day && $cand > $now ) {
				return $cand->getTimestamp();
			}
			$cand = $cand->modify( '+1 day' )->setTime( $hour, 0, 0 );
		}
		// Not reachable, but fall back to one week from now.
		return time() + WEEK_IN_SECONDS;
	}

	// Cron callback: send the weekly summary, remember when it went, and plan the next one.
	public static function run_scheduled_weekly_report(): void {
		$alerts = GimmeFive_Options::get_group( GimmeFive_Options::OPT_ALERTS );
		if ( empty( $alerts['weekly_enabled'] ) ) {
			return;
		}
		// Guard against a second run in the same hour (two cron runners at once).
		$last = strtotime( (string) ( $alerts['last_weekly_at'] ?? '' ) . ' UTC' );
		if ( $last && ( time() - $last ) < 6 * HOUR_IN_SECONDS ) {
			self::reschedule_weekly_cron();
			return;
		}
		$result = self::send_weekly_report();
		if ( ! empty( $result['success'] ) ) {
			$alerts                   = GimmeFive_Options::get_group( GimmeFive_Options::OPT_ALERTS );
			$alerts['last_weekly_at'] = gmdate( 'Y-m-d H:i:s' );
			GimmeFive_Options::update_group( GimmeFive_Options::OPT_ALERTS, $alerts );
		}
		self::reschedule_weekly_cron();
	}

	/**
	 * Build and send the weekly summary email to the weekly report addresses only.
	 *
	 * @return array{success:bool, message:string}
	 */
	public static function send_weekly_report(): array {
		$alerts     = GimmeFive_Options::get_group( GimmeFive_Options::OPT_ALERTS );
		$recipients = self::parse_recipients( (string) ( $alerts['weekly_recipients'] ?? '' ) );
		if ( empty( $recipients ) ) {
			return array(
				'success' => false,
				'message' => __( 'Add at least one weekly report email address first.', 'gimmefive' ),
			);
		}

		$data      = self::weekly_report_data();
		$site_name = (string) get_bloginfo( 'name' );
		$week      = $data['week'];
		$before    = $data['week_before'];

		// Subject line carries the headline numbers so they show in the inbox list.
		$subject = 0 === (int) $week['count']
			? sprintf(
				/* translators: %s: site name */
				__( 'Your week in reviews: no new reviews (%s)', 'gimmefive' ),
				$site_name
			)
			: sprintf(
				/* translators: 1: number of new reviews, 2: average rating, 3: site name */
				_n( 'Your week in reviews: %1$d new review, average %2$s (%3$s)', 'Your week in reviews: %1$d new reviews, average %2$s (%3$s)', (int) $week['count'], 'gimmefive' ),
				(int) $week['count'],
				number_format_i18n( (float) $week['avg'], 1 ),
				$site_name
			);

		$lines   = array();
		$lines[] = sprintf(
			/* translators: %s: site name */
			__( 'Here is your weekly review summary for %s.', 'gimmefive' ),
			$site_name
		);
		$lines[] = '';
		$lines[] = sprintf(
			/* translators: 1: new reviews in the last 7 days, 2: new reviews in the 7 days before */
			__( 'New reviews in the last 7 days: %1$d (the week before: %2$d)', 'gimmefive' ),
			(int) $week['count'],
			(int) $before['count']
		);
		if ( (int) $week['count'] > 0 ) {
			$lines[] = sprintf(
				/* translators: %s: average rating */
				__( 'Average rating of those reviews: %s out of 5', 'gimmefive' ),
				number_format_i18n( (float) $week['avg'], 1 )
			);
		}
		$lines[] = sprintf(
			/* translators: 1: overall average, 2: number of reviews */
			__( 'Overall: %1$s out of 5 from %2$d reviews', 'gimmefive' ),
			number_format_i18n( (float) $data['summary']['avg_rating'], 1 ),
			(int) $data['summary']['total_count']
		);
		$lines[] = sprintf(
			/* translators: %d: number of reviews */
			__( 'Low ratings (1 to 3 stars) without a reply: %d', 'gimmefive' ),
			(int) $data['low_without_reply']
		);
		$lines[] = sprintf(
			/* translators: 1: visits this month, 2: visits last month */
			__( 'Share link and QR visits this month: %1$d (last month: %2$d)', 'gimmefive' ),
			(int) $data['visits_month'],
			(int) $data['visits_last']
		);

		// The newest reviews of the week, so the owner sees what people said.
		if ( ! empty( $data['reviews'] ) ) {
			$lines[] = '';
			$lines[] = __( 'Newest reviews this week:', 'gimmefive' );
			foreach ( $data['reviews'] as $rev ) {
				$text    = '' !== trim( (string) $rev['text'] ) ? self::excerpt( (string) $rev['text'], 160 ) : __( '(No written comment)', 'gimmefive' );
				$lines[] = sprintf( '- %1$d/5 %2$s: %3$s', (int) $rev['rating'], (string) $rev['author'], $text );
			}
		}

		$lines[] = '';
		$lines[] = sprintf(
			/* translators: %s: WordPress admin reviews URL */
			__( 'See all reviews: %s', 'gimmefive' ),
			admin_url( 'admin.php?page=gimme-five-reviews&tab=reviews' )
		);
		$lines[] = sprintf(
			/* translators: %s: WordPress admin alerts URL */
			__( 'Change or turn off this email: %s', 'gimmefive' ),
			admin_url( 'admin.php?page=gimme-five-reviews&tab=alerts' )
		);

		$sent = wp_mail( $recipients, $subject, implode( "\n", $lines ) );
		if ( ! $sent ) {
			return array(
				'success' => false,
				'message' => __( 'The weekly report could not be sent. wp_mail() returned false, so check your WordPress email settings.', 'gimmefive' ),
			);
		}
		return array(
			'success' => true,
			'message' => sprintf(
				/* translators: %s: recipient email list */
				__( 'Weekly report sent to: %s', 'gimmefive' ),
				implode( ', ', $recipients )
			),
		);
	}

	/**
	 * Collect the numbers and the newest reviews for the weekly summary.
	 *
	 * @return array<string, mixed>
	 */
	public static function weekly_report_data(): array {
		$fmt   = 'Y-m-d H:i:s';
		$now   = time();
		$stats = GimmeFive_Repository::get_dashboard_stats();

		// Up to five newest published reviews from the last 7 days, by review date.
		$ids = get_posts(
			array(
				'post_type'        => GIMMEFIVE_CPT,
				'post_status'      => 'publish',
				'posts_per_page'   => 5,
				'orderby'          => 'date',
				'order'            => 'DESC',
				'fields'           => 'ids',
				'no_found_rows'    => true,
				'suppress_filters' => true,
				'date_query'       => array(
					array(
						'column' => 'post_date_gmt',
						'after'  => gmdate( $fmt, $now - WEEK_IN_SECONDS ),
					),
				),
			)
		);
		$reviews = array();
		foreach ( $ids as $id ) {
			$reviews[] = array(
				'rating' => absint( get_post_meta( (int) $id, 'rating', true ) ),
				'author' => (string) get_post_meta( (int) $id, 'author_name', true ),
				'text'   => (string) get_post_meta( (int) $id, 'review_text', true ),
			);
		}

		return array(
			'week'              => GimmeFive_Repository::period_stats( gmdate( $fmt, $now - WEEK_IN_SECONDS ), gmdate( $fmt, $now + DAY_IN_SECONDS ) ),
			'week_before'       => GimmeFive_Repository::period_stats( gmdate( $fmt, $now - 2 * WEEK_IN_SECONDS ), gmdate( $fmt, $now - WEEK_IN_SECONDS ) ),
			'summary'           => $stats['summary'],
			'low_without_reply' => (int) $stats['low_without_reply'],
			'visits_month'      => (int) $stats['visits_month'],
			'visits_last'       => (int) $stats['visits_last'],
			'reviews'           => $reviews,
		);
	}

	/**
	 * Post new reviews to Slack or a webhook when they match the chosen star rule.
	 *
	 * @param array<int, int> $inserted_ids Newly created gimmefive_review post IDs.
	 * @param bool            $is_manual    Whether triggered by manual sync.
	 */
	public static function handle_new_reviews_chat( array $inserted_ids, bool $is_manual = false ): void {
		$alerts = GimmeFive_Options::get_group( GimmeFive_Options::OPT_ALERTS );
		$url    = GimmeFive_Options::sanitize_webhook_url( (string) ( $alerts['chat_url'] ?? '' ) );
		if ( empty( $alerts['chat_enabled'] ) || '' === $url ) {
			return;
		}
		$threshold = max( 1, min( 4, absint( $alerts['chat_threshold'] ?? 3 ) ) );
		$five_star = ! empty( $alerts['chat_five_star'] );

		// Keep the new reviews that match the rule and were not posted before.
		$pending = array();
		foreach ( array_unique( array_map( 'intval', $inserted_ids ) ) as $post_id ) {
			if ( GIMMEFIVE_CPT !== get_post_type( $post_id ) || '' !== (string) get_post_meta( $post_id, self::META_CHAT_SENT, true ) ) {
				continue;
			}
			$rating = absint( get_post_meta( $post_id, 'rating', true ) );
			if ( $rating <= $threshold || ( $five_star && 5 === $rating ) ) {
				$pending[] = $post_id;
			}
		}
		if ( empty( $pending ) ) {
			return;
		}

		// Many at once (often a first import): one summary message instead of a flood.
		if ( self::needs_digest( count( $pending ) ) ) {
			$ok = self::post_chat( $url, (string) $alerts['chat_format'], self::chat_payload_many( $pending, (string) $alerts['chat_format'] ) );
			foreach ( $pending as $post_id ) {
				update_post_meta( $post_id, self::META_CHAT_SENT, $ok ? '1' : 'failed' );
			}
			return;
		}
		foreach ( $pending as $post_id ) {
			$ok = self::post_chat( $url, (string) $alerts['chat_format'], self::chat_payload_one( $post_id, (string) $alerts['chat_format'] ) );
			// Marked either way, so a failing address never sends the same review twice later.
			update_post_meta( $post_id, self::META_CHAT_SENT, $ok ? '1' : 'failed' );
		}
	}

	/**
	 * Review fields shared by the Slack and JSON messages.
	 *
	 * @return array<string, mixed>
	 */
	private static function chat_review_fields( int $post_id ): array {
		return array(
			'id'     => $post_id,
			'author' => (string) get_post_meta( $post_id, 'author_name', true ),
			'rating' => absint( get_post_meta( $post_id, 'rating', true ) ),
			'text'   => (string) get_post_meta( $post_id, 'review_text', true ),
			'date'   => (string) get_post_meta( $post_id, 'review_date', true ),
			'source' => (string) get_post_meta( $post_id, 'source', true ),
		);
	}

	// Slack needs &, < and > written as entities inside message text.
	private static function slack_escape( string $text ): string {
		return str_replace( array( '&', '<', '>' ), array( '&amp;', '&lt;', '&gt;' ), $text );
	}

	/**
	 * Message for one new review, in Slack or plain JSON form.
	 *
	 * @return array<string, mixed>
	 */
	private static function chat_payload_one( int $post_id, string $format ): array {
		$rev       = self::chat_review_fields( $post_id );
		$site_name = (string) get_bloginfo( 'name' );
		$admin_url = admin_url( 'admin.php?page=gimme-five-reviews&tab=reviews' );
		if ( 'json' === $format ) {
			return array(
				'event'     => 'new_review',
				'site'      => $site_name,
				'site_url'  => home_url( '/' ),
				'admin_url' => $admin_url,
				'review'    => $rev,
			);
		}
		$stars = str_repeat( "\u{2605}", $rev['rating'] ) . str_repeat( "\u{2606}", max( 0, 5 - $rev['rating'] ) );
		$text  = '' !== trim( $rev['text'] ) ? self::excerpt( $rev['text'], 600 ) : __( '(No written comment)', 'gimmefive' );
		$title = sprintf(
			/* translators: 1: star rating, 2: site name */
			__( 'New %1$d-star review on %2$s', 'gimmefive' ),
			$rev['rating'],
			$site_name
		);
		return array(
			'text' => self::slack_escape( $title . ': ' . $rev['author'] . ' ' . $stars ),
			'blocks' => array(
				array(
					'type' => 'section',
					'text' => array(
						'type' => 'mrkdwn',
						'text' => '*' . self::slack_escape( $title ) . "*\n" . $stars . ' ' . self::slack_escape( $rev['author'] ) . "\n>" . str_replace( "\n", "\n>", self::slack_escape( $text ) ),
					),
				),
				array(
					'type'     => 'context',
					'elements' => array(
						array(
							'type' => 'mrkdwn',
							'text' => '<' . esc_url_raw( $admin_url ) . '|' . self::slack_escape( __( 'Open in WordPress', 'gimmefive' ) ) . '>',
						),
					),
				),
			),
		);
	}

	/**
	 * One summary message for several new reviews.
	 *
	 * @param array<int, int> $post_ids Review post IDs.
	 * @return array<string, mixed>
	 */
	private static function chat_payload_many( array $post_ids, string $format ): array {
		$site_name = (string) get_bloginfo( 'name' );
		$admin_url = admin_url( 'admin.php?page=gimme-five-reviews&tab=reviews' );
		$reviews   = array_map( array( __CLASS__, 'chat_review_fields' ), array_map( 'intval', $post_ids ) );
		if ( 'json' === $format ) {
			return array(
				'event'     => 'new_reviews',
				'site'      => $site_name,
				'site_url'  => home_url( '/' ),
				'admin_url' => $admin_url,
				'count'     => count( $reviews ),
				'reviews'   => $reviews,
			);
		}
		$title = sprintf(
			/* translators: 1: number of reviews, 2: site name */
			__( '%1$d new reviews on %2$s match your alert rule', 'gimmefive' ),
			count( $reviews ),
			$site_name
		);
		$rows = array();
		// List up to ten in the message; the rest are on the Reviews tab.
		foreach ( array_slice( $reviews, 0, 10 ) as $rev ) {
			$rows[] = '- ' . $rev['rating'] . '/5 ' . self::slack_escape( $rev['author'] );
		}
		return array(
			'text' => self::slack_escape( $title ) . "\n" . implode( "\n", $rows ) . "\n<" . esc_url_raw( $admin_url ) . '|' . self::slack_escape( __( 'Open in WordPress', 'gimmefive' ) ) . '>',
		);
	}

	/**
	 * Send one message to the saved https address; true when the receiver answered 2xx.
	 *
	 * @param array<string, mixed> $payload Message body.
	 */
	private static function post_chat( string $url, string $format, array $payload ): bool {
		// Check the address again at send time; only https addresses are ever used.
		$url = GimmeFive_Options::sanitize_webhook_url( $url );
		if ( '' === $url ) {
			return false;
		}
		// wp_safe_remote_post refuses local and private network addresses.
		$response = wp_safe_remote_post(
			$url,
			array(
				'timeout'     => 5,
				'redirection' => 0,
				'user-agent'  => 'GimmeFive/' . GIMMEFIVE_VERSION,
				'headers'     => array( 'Content-Type' => 'application/json; charset=utf-8' ),
				'body'        => (string) wp_json_encode( $payload ),
			)
		);
		$code = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
		$ok   = $code >= 200 && $code < 300;
		// Keep the last result for the Alerts tab; never the address or the message itself.
		update_option(
			self::OPT_CHAT_LAST,
			array(
				'at'    => gmdate( 'Y-m-d H:i:s' ),
				'ok'    => $ok ? 1 : 0,
				'code'  => $code,
				'error' => is_wp_error( $response ) ? $response->get_error_code() : '',
			),
			false
		);
		return $ok;
	}

	/**
	 * Send a test message to the saved Slack or webhook address.
	 *
	 * @return array{success:bool, message:string}
	 */
	public static function send_test_chat(): array {
		$alerts = GimmeFive_Options::get_group( GimmeFive_Options::OPT_ALERTS );
		$url    = GimmeFive_Options::sanitize_webhook_url( (string) ( $alerts['chat_url'] ?? '' ) );
		if ( '' === $url ) {
			return array(
				'success' => false,
				'message' => __( 'Save an https Slack or webhook address first.', 'gimmefive' ),
			);
		}
		$site_name = (string) get_bloginfo( 'name' );
		$text      = sprintf(
			/* translators: %s: site name */
			__( 'Test message from GimmeFive on %s. Review alerts will arrive here.', 'gimmefive' ),
			$site_name
		);
		$payload = 'json' === (string) $alerts['chat_format']
			? array(
				'event'    => 'test',
				'site'     => $site_name,
				'site_url' => home_url( '/' ),
				'message'  => $text,
			)
			: array( 'text' => self::slack_escape( $text ) );
		$ok   = self::post_chat( $url, (string) $alerts['chat_format'], $payload );
		$last = get_option( self::OPT_CHAT_LAST, array() );
		if ( ! $ok ) {
			return array(
				'success' => false,
				'message' => sprintf(
					/* translators: %s: HTTP status code or error code */
					__( 'The test message did not go through (answer: %s). Check the address and try again.', 'gimmefive' ),
					! empty( $last['code'] ) ? (string) $last['code'] : (string) ( $last['error'] ?? 'no answer' )
				),
			);
		}
		return array(
			'success' => true,
			'message' => __( 'Test message sent. Check your Slack channel or webhook receiver.', 'gimmefive' ),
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
	public static function parse_recipients( string $raw ): array {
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
