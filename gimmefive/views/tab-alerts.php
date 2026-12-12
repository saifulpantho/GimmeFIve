<?php
/**
 * Tab "Alerts": Urgent Negative Review Email Alerts and Missed-Review Audit settings.
 *
 * @package GimmeFive
 */

defined( 'ABSPATH' ) || exit;

$alerts      = GimmeFive_Options::get_group( GimmeFive_Options::OPT_ALERTS );
$summary     = GimmeFive_Repository::get_effective_summary();
$next_audit  = wp_next_scheduled( GimmeFive_Alerts::AUDIT_CRON_HOOK );
$total_count = (int) $summary['total_count'];
$missing     = max( 0, $total_count - (int) $summary['stored_count'] );
// Tell the shared Brownie box which setup step this tab belongs to.
$gf_brownie_key = 'alerts';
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
							<input type="checkbox" name="alerts[neg_alert_enabled]" value="1" <?php checked( ! empty( $alerts['neg_alert_enabled'] ) ); ?> />
							<?php esc_html_e( 'Email me when a new review arrives with this many stars or fewer.', 'gimmefive' ); ?>
						</label>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="gf-neg-thresh"><?php esc_html_e( 'Alert Threshold', 'gimmefive' ); ?></label></th>
					<td>
						<select id="gf-neg-thresh" name="alerts[neg_alert_threshold]">
							<?php for ( $t = 1; $t <= 4; $t++ ) : ?>
								<?php
								// One star reads "1 star or fewer"; the other thresholds use the plural form.
								$threshold_label = sprintf(
									/* translators: %d: star rating threshold */
									_n( '%d star or fewer', '%d stars or fewer', $t, 'gimmefive' ),
									$t
								);
								?>
								<option value="<?php echo esc_attr( (string) $t ); ?>" <?php selected( (int) $alerts['neg_alert_threshold'], $t ); ?>>
									<?php echo esc_html( $threshold_label ); ?>
								</option>
							<?php endfor; ?>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="gf-neg-rec"><?php esc_html_e( 'Alert email addresses', 'gimmefive' ); ?></label></th>
					<td>
						<input id="gf-neg-rec" type="text" class="large-text" name="alerts[neg_alert_recipients]" value="<?php echo esc_attr( (string) $alerts['neg_alert_recipients'] ); ?>" placeholder="owner@example.com, manager@example.com" />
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
							<option value="update_notify" <?php selected( (string) $alerts['google_change_mode'], 'update_notify' ); ?>><?php esc_html_e( 'Update and notify me (recommended)', 'gimmefive' ); ?></option>
							<option value="ask_first" <?php selected( (string) $alerts['google_change_mode'], 'ask_first' ); ?>><?php esc_html_e( 'Ask me first', 'gimmefive' ); ?></option>
							<option value="notify_only" <?php selected( (string) $alerts['google_change_mode'], 'notify_only' ); ?>><?php esc_html_e( 'Notify me only, never change the text', 'gimmefive' ); ?></option>
						</select>
						<p class="description"><?php esc_html_e( 'Update and notify: the new wording goes live and the old wording is kept, so you can compare or restore it on the Reviews tab. Ask me first: the change waits on the Reviews tab until you approve it. Notify only: you are told about the change, and the text stays as it is. Nothing is deleted in any mode, and reviews you typed in or imported are never changed by a sync.', 'gimmefive' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Email', 'gimmefive' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="alerts[google_change_email]" value="1" <?php checked( ! empty( $alerts['google_change_email'] ) ); ?> />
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
							<input type="checkbox" name="alerts[audit_enabled]" value="1" <?php checked( ! empty( $alerts['audit_enabled'] ) ); ?> />
							<?php esc_html_e( 'Email a reminder when Google reports more total reviews than stored in WordPress', 'gimmefive' ); ?>
						</label>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="gf-audit-rec"><?php esc_html_e( 'Missed-review email addresses', 'gimmefive' ); ?></label></th>
					<td>
						<input id="gf-audit-rec" type="text" class="large-text" name="alerts[audit_recipients]" value="<?php echo esc_attr( (string) $alerts['audit_recipients'] ); ?>" placeholder="admin@example.com" />
						<p class="description"><?php esc_html_e( 'Audit frequency (Weekly / Monthly) is configured in Connection & Sync.', 'gimmefive' ); ?></p>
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
		<span class="gf-section-name"><?php esc_html_e( 'Test email and audit status', 'gimmefive' ); ?></span>
		<span class="gf-section-hint"><?php esc_html_e( 'Check your numbers, run the audit now, and send yourself a test email.', 'gimmefive' ); ?></span>
	</summary>
	<div class="gf-section-body">
		<?php // Empty state: no Google sync yet, so the counts below are not meaningful. ?>
		<?php if ( 0 === $total_count ) : ?>
			<p class="description"><?php esc_html_e( 'No Google sync yet. Run Sync Now on the Connection & Sync tab first.', 'gimmefive' ); ?></p>
		<?php endif; ?>

		<ul class="gf-status-list">
			<li>
				<strong><?php esc_html_e( 'Google Total Count:', 'gimmefive' ); ?></strong>
				<span><?php echo esc_html( (string) $total_count ); ?></span>
			</li>
			<li>
				<strong><?php esc_html_e( 'Stored in WordPress:', 'gimmefive' ); ?></strong>
				<span><?php echo esc_html( (string) $summary['stored_count'] ); ?></span>
			</li>
			<li>
				<strong><?php esc_html_e( 'Unimported Gap:', 'gimmefive' ); ?></strong>
				<?php
				// Without a Google sync there is no real gap yet, so show a muted "No sync yet" pill.
				$gap_is_empty = 0 === $total_count;
				$missing_label = $gap_is_empty
					? __( 'No sync yet', 'gimmefive' )
					: sprintf(
						/* translators: %d: number of unimported reviews */
						__( '%d missing', 'gimmefive' ),
						$missing
					);
				$gap_pill_class = $gap_is_empty ? 'gf-pill-muted' : ( $missing > 0 ? 'gf-pill-warning' : 'gf-pill-success' );
				?>
				<span id="gf-audit-gap-badge" class="gf-pill <?php echo esc_attr( $gap_pill_class ); ?>" aria-live="polite">
					<?php echo esc_html( $missing_label ); ?>
				</span>
			</li>
			<li>
				<strong><?php esc_html_e( 'Last Audit Run:', 'gimmefive' ); ?></strong>
				<span id="gf-audit-last-run"><?php echo ! empty( $alerts['last_audit_at'] ) ? esc_html( (string) $alerts['last_audit_at'] . ' UTC' ) : esc_html__( 'Not yet run', 'gimmefive' ); ?></span>
			</li>
			<li>
				<strong><?php esc_html_e( 'Next Scheduled Audit:', 'gimmefive' ); ?></strong>
				<span><?php echo $next_audit ? esc_html( gmdate( 'Y-m-d H:i', (int) $next_audit ) . ' UTC' ) : esc_html__( 'Not scheduled', 'gimmefive' ); ?></span>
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
	</div>
</details>
