<?php
/**
 * Tab "Alerts": Urgent Negative Review Email Alerts and Missed-Review Audit settings.
 *
 * @package GimmeFive
 */

defined( 'ABSPATH' ) || exit;

$gimmefive_alerts      = GimmeFive_Options::get_group( GimmeFive_Options::OPT_ALERTS );
$gimmefive_summary     = GimmeFive_Repository::get_effective_summary();
$gimmefive_next_audit  = wp_next_scheduled( GimmeFive_Alerts::AUDIT_CRON_HOOK );
// Only a real Google sync sets this total; the local fallback would show a made-up "0 missing".
$gimmefive_total_count = absint( GimmeFive_Options::get_group( GimmeFive_Options::OPT_SUMMARY )['google_total_count'] ?? 0 );
$gimmefive_missing     = max( 0, $gimmefive_total_count - (int) $gimmefive_summary['stored_count'] );
// When the next weekly summary goes out, and the result of the last Slack or webhook message.
$gimmefive_next_weekly = wp_next_scheduled( GimmeFive_Alerts::WEEKLY_CRON_HOOK );
$gimmefive_chat_last   = get_option( GimmeFive_Alerts::OPT_CHAT_LAST, array() );
$gimmefive_chat_last   = is_array( $gimmefive_chat_last ) ? $gimmefive_chat_last : array();
// Weekday names for the weekly summary picker, in the site's language.
$gimmefive_day_names = array(
	'monday'    => __( 'Monday', 'gimmefive' ),
	'tuesday'   => __( 'Tuesday', 'gimmefive' ),
	'wednesday' => __( 'Wednesday', 'gimmefive' ),
	'thursday'  => __( 'Thursday', 'gimmefive' ),
	'friday'    => __( 'Friday', 'gimmefive' ),
	'saturday'  => __( 'Saturday', 'gimmefive' ),
	'sunday'    => __( 'Sunday', 'gimmefive' ),
);
// Tell the shared Brownie box which setup step this tab belongs to.
$gimmefive_brownie_key = 'alerts';
include __DIR__ . '/brownie-box.php';
?>

<?php // One save form for the alert settings; the sections sit inside it. ?>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
	<?php wp_nonce_field( 'gimmefive_save_alerts' ); ?>
	<input type="hidden" name="action" value="gimmefive_save_alerts" />

	<?php // Main section: who gets an instant email and which star rating triggers it. ?>
	<details class="gf-section" id="gf-section-alert-recipients" open>
		<summary class="gf-section-title">
			<span class="gf-section-name"><?php esc_html_e( 'Who gets emails and when', 'gimmefive' ); ?></span>
			<span class="gf-section-hint"><?php esc_html_e( 'The addresses and the star rating that trigger an instant alert.', 'gimmefive' ); ?></span>
		</summary>
		<div class="gf-section-body">
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Enable Instant Alert', 'gimmefive' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="alerts[neg_alert_enabled]" value="1" <?php checked( ! empty( $gimmefive_alerts['neg_alert_enabled'] ) ); ?> />
							<?php esc_html_e( 'Email me when a new review arrives with this many stars or fewer.', 'gimmefive' ); ?>
						</label>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="gf-neg-thresh"><?php esc_html_e( 'Alert Threshold', 'gimmefive' ); ?></label></th>
					<td>
						<select id="gf-neg-thresh" name="alerts[neg_alert_threshold]">
							<?php for ( $gimmefive_t = 1; $gimmefive_t <= 4; $gimmefive_t++ ) : ?>
								<?php
								// One star reads "1 star or fewer"; the other thresholds use the plural form.
								$gimmefive_threshold_label = sprintf(
									/* translators: %d: star rating threshold */
									_n( '%d star or fewer', '%d stars or fewer', $gimmefive_t, 'gimmefive' ),
									$gimmefive_t
								);
								?>
								<option value="<?php echo esc_attr( (string) $gimmefive_t ); ?>" <?php selected( (int) $gimmefive_alerts['neg_alert_threshold'], $gimmefive_t ); ?>>
									<?php echo esc_html( $gimmefive_threshold_label ); ?>
								</option>
							<?php endfor; ?>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="gf-neg-rec"><?php esc_html_e( 'Alert email addresses', 'gimmefive' ); ?></label></th>
					<td>
						<input id="gf-neg-rec" type="text" class="large-text" name="alerts[neg_alert_recipients]" value="<?php echo esc_attr( (string) $gimmefive_alerts['neg_alert_recipients'] ); ?>" placeholder="owner@example.com, manager@example.com" />
						<p class="description"><?php esc_html_e( 'Comma-separated email addresses.', 'gimmefive' ); ?></p>
					</td>
				</tr>
			</table>
		</div>
	</details>

	<?php // Section for reviews that Google changes after they were synced; nothing is ever deleted in any mode. ?>
	<details class="gf-section" id="gf-section-google-changes">
		<summary class="gf-section-title">
			<span class="gf-section-name"><?php esc_html_e( 'When Google changes a review', 'gimmefive' ); ?></span>
			<span class="gf-section-hint"><?php esc_html_e( 'What happens when a reviewer edits a synced review on Google.', 'gimmefive' ); ?></span>
		</summary>
		<div class="gf-section-body">
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="gf-change-mode"><?php esc_html_e( 'When Google changes a review', 'gimmefive' ); ?></label></th>
					<td>
						<select id="gf-change-mode" name="alerts[google_change_mode]">
							<option value="update_notify" <?php selected( (string) $gimmefive_alerts['google_change_mode'], 'update_notify' ); ?>><?php esc_html_e( 'Update and notify me (recommended)', 'gimmefive' ); ?></option>
							<option value="ask_first" <?php selected( (string) $gimmefive_alerts['google_change_mode'], 'ask_first' ); ?>><?php esc_html_e( 'Ask me first', 'gimmefive' ); ?></option>
							<option value="notify_only" <?php selected( (string) $gimmefive_alerts['google_change_mode'], 'notify_only' ); ?>><?php esc_html_e( 'Notify me only, never change the text', 'gimmefive' ); ?></option>
						</select>
						<p class="description"><?php esc_html_e( 'Update and notify: the new wording goes live and the old wording is kept, so you can compare or restore it on the Reviews tab. Ask me first: the change waits on the Reviews tab until you approve it. Notify only: you are told about the change, and the text stays as it is. Nothing is deleted in any mode, and reviews you typed in or imported are never changed by a sync.', 'gimmefive' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Email', 'gimmefive' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="alerts[google_change_email]" value="1" <?php checked( ! empty( $gimmefive_alerts['google_change_email'] ) ); ?> />
							<?php esc_html_e( 'Also email the alert addresses above when Google changes a review.', 'gimmefive' ); ?>
						</label>
					</td>
				</tr>
			</table>
		</div>
	</details>

	<?php // Second section: the missed-review reminder emails; the check frequency lives on the Business tab. ?>
	<details class="gf-section" id="gf-section-audit-emails">
		<summary class="gf-section-title">
			<span class="gf-section-name"><?php esc_html_e( 'Missed-review reminders', 'gimmefive' ); ?></span>
			<span class="gf-section-hint"><?php esc_html_e( 'Who is emailed when Google has more reviews than WordPress stores.', 'gimmefive' ); ?></span>
		</summary>
		<div class="gf-section-body">
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Enable Audit Check', 'gimmefive' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="alerts[audit_enabled]" value="1" <?php checked( ! empty( $gimmefive_alerts['audit_enabled'] ) ); ?> />
							<?php esc_html_e( 'Email a reminder when Google reports more total reviews than stored in WordPress', 'gimmefive' ); ?>
						</label>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="gf-audit-rec"><?php esc_html_e( 'Missed-review email addresses', 'gimmefive' ); ?></label></th>
					<td>
						<input id="gf-audit-rec" type="text" class="large-text" name="alerts[audit_recipients]" value="<?php echo esc_attr( (string) $gimmefive_alerts['audit_recipients'] ); ?>" placeholder="admin@example.com" />
						<p class="description"><?php esc_html_e( 'Audit frequency (Weekly / Monthly) is configured in Connection & Sync.', 'gimmefive' ); ?></p>
					</td>
				</tr>
			</table>
		</div>
	</details>

	<?php // Weekly summary email: the week's numbers, sent only to the addresses typed here. ?>
	<details class="gf-section" id="gf-section-weekly">
		<summary class="gf-section-title">
			<span class="gf-section-name"><?php esc_html_e( 'Weekly summary email', 'gimmefive' ); ?></span>
			<span class="gf-section-hint"><?php esc_html_e( 'New reviews, average, unanswered low ratings and share link visits, once a week.', 'gimmefive' ); ?></span>
		</summary>
		<div class="gf-section-body">
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Weekly summary', 'gimmefive' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="alerts[weekly_enabled]" value="1" <?php checked( ! empty( $gimmefive_alerts['weekly_enabled'] ) ); ?> />
							<?php esc_html_e( 'Email me a short summary of my reviews every week.', 'gimmefive' ); ?>
						</label>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="gf-weekly-day"><?php esc_html_e( 'Send on', 'gimmefive' ); ?></label></th>
					<td>
						<select id="gf-weekly-day" name="alerts[weekly_day]">
							<?php foreach ( $gimmefive_day_names as $gimmefive_day_key => $gimmefive_day_label ) : ?>
								<option value="<?php echo esc_attr( $gimmefive_day_key ); ?>" <?php selected( (string) $gimmefive_alerts['weekly_day'], $gimmefive_day_key ); ?>><?php echo esc_html( $gimmefive_day_label ); ?></option>
							<?php endforeach; ?>
						</select>
						<label class="screen-reader-text" for="gf-weekly-hour"><?php esc_html_e( 'Hour of the day', 'gimmefive' ); ?></label>
						<select id="gf-weekly-hour" name="alerts[weekly_hour]">
							<?php for ( $gimmefive_h = 0; $gimmefive_h < 24; $gimmefive_h++ ) : ?>
								<option value="<?php echo esc_attr( (string) $gimmefive_h ); ?>" <?php selected( (int) $gimmefive_alerts['weekly_hour'], $gimmefive_h ); ?>>
									<?php echo esc_html( sprintf( '%02d:00', $gimmefive_h ) ); ?>
								</option>
							<?php endfor; ?>
						</select>
						<p class="description">
							<?php
							/* translators: %s: site time zone name */
							echo esc_html( sprintf( __( 'In your site\'s time zone (%s). WordPress sends it on the first visit to your site after this time.', 'gimmefive' ), wp_timezone_string() ) );
							?>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="gf-weekly-rec"><?php esc_html_e( 'Weekly report email addresses', 'gimmefive' ); ?></label></th>
					<td>
						<input id="gf-weekly-rec" type="text" class="large-text" name="alerts[weekly_recipients]" value="<?php echo esc_attr( (string) $gimmefive_alerts['weekly_recipients'] ); ?>" placeholder="owner@example.com" />
						<p class="description"><?php esc_html_e( 'Comma-separated. The summary goes only to these addresses.', 'gimmefive' ); ?></p>
					</td>
				</tr>
			</table>
		</div>
	</details>

	<?php // Slack or webhook alerts: a message to a chat channel or another app when a matching review arrives. ?>
	<details class="gf-section" id="gf-section-chat">
		<summary class="gf-section-title">
			<span class="gf-section-name"><?php esc_html_e( 'Slack or webhook alerts', 'gimmefive' ); ?></span>
			<span class="gf-section-hint"><?php esc_html_e( 'Post new reviews to a Slack channel or send them to another app.', 'gimmefive' ); ?></span>
		</summary>
		<div class="gf-section-body">
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Chat alerts', 'gimmefive' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="alerts[chat_enabled]" value="1" <?php checked( ! empty( $gimmefive_alerts['chat_enabled'] ) ); ?> />
							<?php esc_html_e( 'Send a message when a new review matches the rule below.', 'gimmefive' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'Works on its own, whether or not the email alert above is on.', 'gimmefive' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="gf-chat-url"><?php esc_html_e( 'Webhook address', 'gimmefive' ); ?></label></th>
					<td>
						<input id="gf-chat-url" type="url" class="large-text code" name="alerts[chat_url]" value="<?php echo esc_attr( (string) $gimmefive_alerts['chat_url'] ); ?>" placeholder="https://hooks.slack.com/services/..." autocomplete="off" spellcheck="false" />
						<p class="description"><?php esc_html_e( 'Must start with https://. For Slack, create an Incoming Webhook for your channel and paste its address here. Keep this address private: anyone who has it can post to that channel.', 'gimmefive' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="gf-chat-format"><?php esc_html_e( 'Message format', 'gimmefive' ); ?></label></th>
					<td>
						<select id="gf-chat-format" name="alerts[chat_format]">
							<option value="slack" <?php selected( (string) $gimmefive_alerts['chat_format'], 'slack' ); ?>><?php esc_html_e( 'Slack message', 'gimmefive' ); ?></option>
							<option value="json" <?php selected( (string) $gimmefive_alerts['chat_format'], 'json' ); ?>><?php esc_html_e( 'Plain JSON (Zapier, Make, n8n or your own app)', 'gimmefive' ); ?></option>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="gf-chat-thresh"><?php esc_html_e( 'Which reviews', 'gimmefive' ); ?></label></th>
					<td>
						<select id="gf-chat-thresh" name="alerts[chat_threshold]">
							<?php for ( $gimmefive_t = 1; $gimmefive_t <= 4; $gimmefive_t++ ) : ?>
								<option value="<?php echo esc_attr( (string) $gimmefive_t ); ?>" <?php selected( (int) $gimmefive_alerts['chat_threshold'], $gimmefive_t ); ?>>
									<?php
									/* translators: %d: star rating threshold */
									echo esc_html( sprintf( _n( '%d star or fewer', '%d stars or fewer', $gimmefive_t, 'gimmefive' ), $gimmefive_t ) );
									?>
								</option>
							<?php endfor; ?>
						</select>
						<p>
							<label>
								<input type="checkbox" name="alerts[chat_five_star]" value="1" <?php checked( ! empty( $gimmefive_alerts['chat_five_star'] ) ); ?> />
								<?php esc_html_e( 'Also post 5-star reviews, to celebrate them with the team.', 'gimmefive' ); ?>
							</label>
						</p>
						<p class="description"><?php esc_html_e( 'When more than 5 matching reviews arrive at once (for example a first import), one summary message is sent instead.', 'gimmefive' ); ?></p>
					</td>
				</tr>
			</table>
		</div>
	</details>

	<?php submit_button( __( 'Save Alert Settings', 'gimmefive' ) ); ?>
</form>

<?php // Status and test tools save nothing, so this section sits outside the save form. ?>
<details class="gf-section" id="gf-section-alert-status">
	<summary class="gf-section-title">
		<span class="gf-section-name"><?php esc_html_e( 'Tests and status', 'gimmefive' ); ?></span>
		<span class="gf-section-hint"><?php esc_html_e( 'Check your numbers, run the audit, and test email, the weekly summary and Slack.', 'gimmefive' ); ?></span>
	</summary>
	<div class="gf-section-body">
		<?php // Empty state: no Google sync yet, so the counts below are not meaningful. ?>
		<?php if ( 0 === $gimmefive_total_count ) : ?>
			<p class="description"><?php esc_html_e( 'No Google sync yet. Run Sync Now on the Connection & Sync tab first.', 'gimmefive' ); ?></p>
		<?php endif; ?>

		<ul class="gf-status-list">
			<li>
				<strong><?php esc_html_e( 'Google Total Count:', 'gimmefive' ); ?></strong>
				<span><?php echo esc_html( (string) $gimmefive_total_count ); ?></span>
			</li>
			<li>
				<strong><?php esc_html_e( 'Stored in WordPress:', 'gimmefive' ); ?></strong>
				<span><?php echo esc_html( (string) $gimmefive_summary['stored_count'] ); ?></span>
			</li>
			<li>
				<strong><?php esc_html_e( 'Unimported Gap:', 'gimmefive' ); ?></strong>
				<?php
				// Without a Google sync there is no real gap yet, so show a muted "No sync yet" pill.
				$gimmefive_gap_is_empty = 0 === $gimmefive_total_count;
				$gimmefive_missing_label = $gimmefive_gap_is_empty
					? __( 'No sync yet', 'gimmefive' )
					: sprintf(
						/* translators: %d: number of unimported reviews */
						__( '%d missing', 'gimmefive' ),
						$gimmefive_missing
					);
				$gimmefive_gap_pill_class = $gimmefive_gap_is_empty ? 'gf-pill-muted' : ( $gimmefive_missing > 0 ? 'gf-pill-warning' : 'gf-pill-success' );
				?>
				<span id="gf-audit-gap-badge" class="gf-pill <?php echo esc_attr( $gimmefive_gap_pill_class ); ?>" aria-live="polite">
					<?php echo esc_html( $gimmefive_missing_label ); ?>
				</span>
			</li>
			<li>
				<strong><?php esc_html_e( 'Last Audit Run:', 'gimmefive' ); ?></strong>
				<span id="gf-audit-last-run"><?php echo ! empty( $gimmefive_alerts['last_audit_at'] ) ? esc_html( (string) $gimmefive_alerts['last_audit_at'] . ' UTC' ) : esc_html__( 'Not yet run', 'gimmefive' ); ?></span>
			</li>
			<li>
				<strong><?php esc_html_e( 'Next Scheduled Audit:', 'gimmefive' ); ?></strong>
				<span><?php echo $gimmefive_next_audit ? esc_html( gmdate( 'Y-m-d H:i', (int) $gimmefive_next_audit ) . ' UTC' ) : esc_html__( 'Not scheduled', 'gimmefive' ); ?></span>
			</li>
		</ul>

		<p>
			<button type="button" id="gf-run-audit-now-btn" class="button button-primary">
				<?php esc_html_e( 'Run Audit Check Now', 'gimmefive' ); ?>
			</button>
		</p>
		<p id="gf-run-audit-feedback" class="gf-sync-feedback" aria-live="polite"></p>

		<hr class="gf-sep" />

		<h3><?php esc_html_e( 'Send Test Email', 'gimmefive' ); ?></h3>
		<p class="description"><?php esc_html_e( 'Sends a test email to check that your website can send email. This checks delivery only, not your star threshold. If it does not arrive, ask your web host to check email sending.', 'gimmefive' ); ?></p>

		<div class="gf-copy-row">
			<label class="screen-reader-text" for="gf-test-email-recipient"><?php esc_html_e( 'Test email address', 'gimmefive' ); ?></label>
			<input id="gf-test-email-recipient" type="email" class="regular-text" value="<?php echo esc_attr( (string) get_option( 'admin_email' ) ); ?>" placeholder="you@example.com" />
			<button type="button" id="gf-send-test-email-btn" class="button button-secondary">
				<?php esc_html_e( 'Send Test Email', 'gimmefive' ); ?>
			</button>
		</div>
		<p id="gf-test-email-feedback" class="gf-sync-feedback" aria-live="polite"></p>

		<hr class="gf-sep" />

		<?php // Weekly summary: when it goes next, when it went last, and a button to send it now. ?>
		<h3><?php esc_html_e( 'Weekly summary', 'gimmefive' ); ?></h3>
		<ul class="gf-status-list">
			<li>
				<strong><?php esc_html_e( 'Next weekly summary:', 'gimmefive' ); ?></strong>
				<span><?php echo $gimmefive_next_weekly ? esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $gimmefive_next_weekly ) ) : esc_html__( 'Off', 'gimmefive' ); ?></span>
			</li>
			<li>
				<strong><?php esc_html_e( 'Last sent:', 'gimmefive' ); ?></strong>
				<span><?php echo ! empty( $gimmefive_alerts['last_weekly_at'] ) ? esc_html( (string) $gimmefive_alerts['last_weekly_at'] . ' UTC' ) : esc_html__( 'Not yet sent', 'gimmefive' ); ?></span>
			</li>
		</ul>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="gf-inline-form">
			<?php wp_nonce_field( 'gimmefive_send_weekly_now' ); ?>
			<input type="hidden" name="action" value="gimmefive_send_weekly_now" />
			<button type="submit" class="button button-secondary"><?php esc_html_e( 'Send the weekly summary now', 'gimmefive' ); ?></button>
			<span class="description"><?php esc_html_e( 'Goes to the saved weekly report addresses. Save your settings first.', 'gimmefive' ); ?></span>
		</form>

		<hr class="gf-sep" />

		<?php // Slack or webhook: the last result and a test button. ?>
		<h3><?php esc_html_e( 'Slack or webhook test', 'gimmefive' ); ?></h3>
		<?php if ( ! empty( $gimmefive_chat_last['at'] ) ) : ?>
			<p>
				<strong><?php esc_html_e( 'Last message:', 'gimmefive' ); ?></strong>
				<?php echo esc_html( (string) $gimmefive_chat_last['at'] . ' UTC' ); ?>
				<span class="gf-pill <?php echo ! empty( $gimmefive_chat_last['ok'] ) ? 'gf-pill-success' : 'gf-pill-danger'; ?>">
					<?php echo ! empty( $gimmefive_chat_last['ok'] ) ? esc_html__( 'Delivered', 'gimmefive' ) : esc_html__( 'Not delivered', 'gimmefive' ); ?>
				</span>
			</p>
		<?php endif; ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="gf-inline-form">
			<?php wp_nonce_field( 'gimmefive_test_chat' ); ?>
			<input type="hidden" name="action" value="gimmefive_test_chat" />
			<button type="submit" class="button button-secondary" <?php disabled( '' === (string) $gimmefive_alerts['chat_url'] ); ?>><?php esc_html_e( 'Send a test message', 'gimmefive' ); ?></button>
			<span class="description"><?php esc_html_e( 'Uses the saved webhook address.', 'gimmefive' ); ?></span>
		</form>
	</div>
</details>
