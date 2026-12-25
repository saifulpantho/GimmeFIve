<?php
/**
 * Tab: Business (v1.5.0) — the business card and connect panel, the live sync status, the section
 * that fixes the saved details, the AI copy settings and the Google sync provider settings.
 *
 * @package GimmeFive
 */

defined( 'ABSPATH' ) || exit;

$gimmefive_conn           = GimmeFive_Options::get_group( GimmeFive_Options::OPT_CONNECTION );
$gimmefive_raw_sum        = GimmeFive_Options::get_group( GimmeFive_Options::OPT_SUMMARY );
$gimmefive_summary        = GimmeFive_Repository::get_effective_summary();
$gimmefive_providers      = GimmeFive_Google_Sync::get_providers();
$gimmefive_active_prov    = (string) ( $gimmefive_conn['sync_provider'] ?? 'serpapi' );
$gimmefive_has_serpapi    = '' !== trim( (string) ( $gimmefive_conn['serpapi_api_key'] ?? '' ) );
$gimmefive_has_places     = '' !== trim( (string) ( $gimmefive_conn['places_api_key'] ?? '' ) );
// Keys set in wp-config.php: shown as saved, but they cannot be cleared from this screen.
$gimmefive_serpapi_const = '' !== GimmeFive_Options::api_key_from_constant( 'serpapi' );
$gimmefive_places_const  = '' !== GimmeFive_Options::api_key_from_constant( 'places' );
$gimmefive_next_sync      = wp_next_scheduled( GimmeFive_Google_Sync::CRON_HOOK );
$gimmefive_sync_state     = (string) ( $gimmefive_raw_sum['last_sync_status'] ?? 'never' );
$gimmefive_serpapi_helper = __( 'No Credit Card Needed — Free plan includes 250 checks/month and automatically stops at the limit. Syncs the newest reviews first and supports importing your full review history.', 'gimmefive' );
$gimmefive_places_helper  = __( 'Official Google Places API (New) — Includes 1,000 free syncs/month (Google Cloud requires a billing card on file to activate). Syncs up to 5 featured reviews per check — use Reviews & Import once to add older reviews.', 'gimmefive' );
// Provider names shown in this tab: the places provider is always called "Google Places API (New)" here.
$gimmefive_provider_labels = array(
	'serpapi' => __( 'SerpApi', 'gimmefive' ),
	'places'  => __( 'Google Places API (New)', 'gimmefive' ),
);
// Shared help text for the two provider key fields.
$gimmefive_key_field_help = __( 'Needed for Sync Now and Find Your Business. Not needed if Brownie copies your reviews.', 'gimmefive' );
// Build the ready-made AI prompt for the currently saved copy mode (drafts or ai_publish).
$gimmefive_ai_mode   = (string) ( $gimmefive_conn['ai_after_copy'] ?? 'drafts' );
$gimmefive_ai_prompt = GimmeFive_Admin::get_ai_prompt( $gimmefive_ai_mode );

// Business connection state for the whole page; an older build without the helper falls back to "none".
$gimmefive_status = array(
	'state'   => 'none',
	'missing' => array(),
	'message' => '',
);
if ( method_exists( 'GimmeFive_Options', 'business_status' ) ) {
	$gimmefive_status_raw = GimmeFive_Options::business_status();
	if ( is_array( $gimmefive_status_raw ) && isset( $gimmefive_status_raw['state'] ) ) {
		$gimmefive_status = array(
			'state'   => (string) $gimmefive_status_raw['state'],
			'missing' => ( isset( $gimmefive_status_raw['missing'] ) && is_array( $gimmefive_status_raw['missing'] ) ) ? $gimmefive_status_raw['missing'] : array(),
			'message' => isset( $gimmefive_status_raw['message'] ) ? (string) $gimmefive_status_raw['message'] : '',
		);
	}
}
$gimmefive_state = $gimmefive_status['state'];

// Values for the read-only "Fix or change your business" list.
$gimmefive_place_id      = trim( (string) ( $gimmefive_conn['place_id'] ?? '' ) );
$gimmefive_maps_uri      = trim( (string) ( $gimmefive_raw_sum['google_maps_uri'] ?? '' ) );
$gimmefive_review_link   = trim( (string) ( $gimmefive_raw_sum['review_link'] ?? '' ) );
$gimmefive_place_address = trim( (string) ( $gimmefive_raw_sum['place_address'] ?? '' ) );
// Fall back to the review link built from the Place ID when no review link is saved.
if ( '' === $gimmefive_review_link && method_exists( 'GimmeFive_Options', 'get_google_write_review_url' ) ) {
	$gimmefive_review_link = (string) GimmeFive_Options::get_google_write_review_url();
}
// Section A starts open when the saved details need the owner's attention.
$gimmefive_fix_open = in_array( $gimmefive_state, array( 'wrong_id', 'partial' ), true );
?>
<?php // Business card: the partial draws nothing when no business detail is saved yet. ?>
<?php if ( 'none' !== $gimmefive_state ) : ?>
	<?php require __DIR__ . '/business-card.php'; ?>
<?php endif; ?>

<?php // Connect panel: the two ways to connect, shown until the business is fully connected. ?>
<?php if ( 'connected' !== $gimmefive_state ) : ?>
	<?php include __DIR__ . '/connect-panel.php'; ?>
<?php endif; ?>

<?php // Live sync status and history: only useful once the business is connected. ?>
<?php if ( 'connected' === $gimmefive_state ) : ?>
<details class="gf-section" id="gf-section-status" open>
	<summary class="gf-section-title">
		<span class="gf-section-name"><?php esc_html_e( 'Sync status and history', 'gimmefive' ); ?></span>
		<span class="gf-section-hint"><?php esc_html_e( 'Last sync, review counts, Sync now and full history import', 'gimmefive' ); ?></span>
	</summary>
	<div class="gf-section-body">
		<div class="gf-card-box">
			<h2><?php esc_html_e( 'Live Sync Status', 'gimmefive' ); ?></h2>

			<div class="gf-stat-grid">
				<div class="gf-stat-tile">
					<span class="gf-stat-label"><?php esc_html_e( 'Google Rating', 'gimmefive' ); ?></span>
					<?php // A dash instead of 0.0 when no reviews are counted yet. ?>
					<strong id="gf-stat-rating" class="gf-stat-value"><?php echo esc_html( (int) $gimmefive_summary['total_count'] > 0 ? number_format( (float) $gimmefive_summary['avg_rating'], 1 ) . ' ★' : '–' ); ?></strong>
				</div>
				<div class="gf-stat-tile">
					<span class="gf-stat-label"><?php esc_html_e( 'Google Total Reviews', 'gimmefive' ); ?></span>
					<strong id="gf-stat-google-total" class="gf-stat-value"><?php echo esc_html( (string) $gimmefive_summary['total_count'] ); ?></strong>
				</div>
				<div class="gf-stat-tile">
					<span class="gf-stat-label"><?php esc_html_e( 'Stored in WordPress', 'gimmefive' ); ?></span>
					<strong id="gf-stat-stored" class="gf-stat-value"><?php echo esc_html( (string) $gimmefive_summary['stored_count'] ); ?></strong>
				</div>
			</div>

			<?php // Empty sync state: shown under the tiles until the first sync has run. ?>
			<?php if ( empty( $gimmefive_raw_sum['last_sync_at'] ) ) : ?>
				<p class="description"><?php esc_html_e( 'No sync yet. Connect a provider or use Brownie to copy your reviews.', 'gimmefive' ); ?></p>
			<?php endif; ?>

			<ul class="gf-status-list">
				<li>
					<strong><?php esc_html_e( 'Place Name:', 'gimmefive' ); ?></strong>
					<span id="gf-stat-place-name"><?php echo esc_html( (string) ( $gimmefive_raw_sum['place_name'] ?: __( 'Not synced yet', 'gimmefive' ) ) ); ?></span>
				</li>
				<li>
					<strong><?php esc_html_e( 'Last Sync:', 'gimmefive' ); ?></strong>
					<span id="gf-stat-last-sync"><?php echo esc_html( (string) ( $gimmefive_raw_sum['last_sync_at'] ? $gimmefive_raw_sum['last_sync_at'] . ' UTC' : __( 'Never', 'gimmefive' ) ) ); ?></span>
				</li>
				<li>
					<strong><?php esc_html_e( 'Status:', 'gimmefive' ); ?></strong>
					<span id="gf-stat-badge" class="gf-pill gf-pill-<?php echo esc_attr( $gimmefive_sync_state ); ?>">
						<?php echo esc_html( ucfirst( $gimmefive_sync_state ) ); ?>
					</span>
				</li>
				<li>
					<strong><?php esc_html_e( 'Next Scheduled Sync:', 'gimmefive' ); ?></strong>
					<?php // Auto-sync Off shows plainly instead of "Not scheduled". ?>
					<span><?php if ( 'off' === (string) ( $gimmefive_conn['sync_interval'] ?? 'daily' ) ) { esc_html_e( 'Off. Press Sync Now to sync.', 'gimmefive' ); } else { echo $gimmefive_next_sync ? esc_html( gmdate( 'Y-m-d H:i', (int) $gimmefive_next_sync ) . ' UTC' ) : esc_html__( 'Not scheduled', 'gimmefive' ); } ?></span>
				</li>
			</ul>

			<p id="gf-sync-feedback" class="gf-sync-feedback" aria-live="polite"><?php echo ! empty( $gimmefive_raw_sum['last_sync_message'] ) ? esc_html( (string) $gimmefive_raw_sum['last_sync_message'] ) : ''; ?></p>

			<div class="gf-sync-actions">
				<button type="button" id="gf-sync-now-btn" class="button button-primary button-hero">
					<?php esc_html_e( 'Sync Now', 'gimmefive' ); ?>
				</button>
				<noscript>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;">
						<?php wp_nonce_field( 'gimmefive_sync_now' ); ?>
						<input type="hidden" name="action" value="gimmefive_sync_now" />
						<button type="submit" class="button button-secondary"><?php esc_html_e( 'Sync Now (No-JS)', 'gimmefive' ); ?></button>
					</form>
				</noscript>
			</div>

			<?php // Sync log: the last 20 results, newest first, closed until opened. ?>
			<?php $gimmefive_sync_log = GimmeFive_Sync_Log::get_entries(); ?>
			<details class="gf-details-guide gf-mt-sm" id="gf-sync-log">
				<summary><?php /* translators: %d: number of results kept in the log */ echo esc_html( sprintf( __( 'Sync log (last %d results)', 'gimmefive' ), GimmeFive_Sync_Log::MAX_ENTRIES ) ); ?></summary>
				<?php if ( empty( $gimmefive_sync_log ) ) : ?>
					<p class="description"><?php esc_html_e( 'No sync results yet. Each sync adds a line here.', 'gimmefive' ); ?></p>
				<?php else : ?>
					<table class="widefat striped gf-sync-log-table">
						<thead>
							<tr>
								<th scope="col"><?php esc_html_e( 'When (UTC)', 'gimmefive' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Result', 'gimmefive' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Reviews on Google', 'gimmefive' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Message', 'gimmefive' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $gimmefive_sync_log as $gimmefive_entry ) : ?>
								<tr>
									<td><?php echo esc_html( (string) ( $gimmefive_entry['at'] ?? '' ) ); ?></td>
									<td><span class="gf-pill gf-pill-<?php echo esc_attr( (string) ( $gimmefive_entry['status'] ?? '' ) ); ?>"><?php echo esc_html( ucfirst( (string) ( $gimmefive_entry['status'] ?? '' ) ) ); ?></span></td>
									<td><?php echo esc_html( number_format_i18n( (int) ( $gimmefive_entry['total'] ?? 0 ) ) ); ?></td>
									<td><?php echo esc_html( (string) ( $gimmefive_entry['message'] ?? '' ) ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="gf-mt-sm">
						<?php wp_nonce_field( 'gimmefive_clear_sync_log' ); ?>
						<input type="hidden" name="action" value="gimmefive_clear_sync_log" />
						<button type="submit" class="button button-secondary"><?php esc_html_e( 'Clear log', 'gimmefive' ); ?></button>
					</form>
				<?php endif; ?>
			</details>

			<div id="gf-serpapi-history-box" class="gf-history-box" <?php echo 'serpapi' !== $gimmefive_active_prov ? 'style="display:none;"' : ''; ?>>
				<hr class="gf-sep" />
				<h3><?php esc_html_e( 'Import Full History (SerpApi)', 'gimmefive' ); ?></h3>
				<p class="description">
					<?php esc_html_e( 'Pull older review pages newest-first. Automatically stops early if a full page is already stored to protect your 250 free monthly checks.', 'gimmefive' ); ?>
				</p>
				<div class="gf-copy-row">
					<label for="gf-history-max-pages"><strong><?php esc_html_e( 'Max Pages:', 'gimmefive' ); ?></strong></label>
					<select id="gf-history-max-pages">
						<option value="3">3</option>
						<option value="5" selected>5</option>
						<option value="10">10</option>
						<option value="20">20</option>
					</select>
					<button type="button" id="gf-import-history-btn" class="button button-secondary">
						<?php esc_html_e( 'Import Full History', 'gimmefive' ); ?>
					</button>
				</div>
			</div>
		</div>
	</div>
</details>
<?php endif; ?>

<?php // Section A: read what is saved, save or clear the Place ID, and search by business name. ?>
<details class="gf-section" id="gf-section-fix"<?php echo $gimmefive_fix_open ? ' open' : ''; ?>>
	<summary class="gf-section-title">
		<span class="gf-section-name"><?php esc_html_e( 'Fix or change your business', 'gimmefive' ); ?></span>
		<span class="gf-section-hint"><?php esc_html_e( 'Place ID, Maps link and review link', 'gimmefive' ); ?></span>
	</summary>
	<div class="gf-section-body">
		<?php // The saved business details show once, as a list with copy and pen buttons; shown only when connected, the connect panel holds the plain form otherwise. ?>
		<?php if ( 'connected' === $gimmefive_state ) : ?>
			<?php $gimmefive_pid_list = true; ?>
			<?php include __DIR__ . '/place-id-form.php'; ?>
		<?php endif; ?>

		<?php // Search by business name: needs a provider key, so it stays collapsed in its own sub-block. ?>
		<details class="gf-details-guide gf-mt-sm">
			<summary><?php esc_html_e( 'Search by business name (needs an API key)', 'gimmefive' ); ?></summary>
			<div class="gf-details-body">
				<p class="description"><?php esc_html_e( 'Searching by name needs a SerpApi or Google Places API (New) key saved in the section below.', 'gimmefive' ); ?></p>

				<h3><?php esc_html_e( 'Find Your Business', 'gimmefive' ); ?></h3>
				<p class="description"><?php esc_html_e( 'Enter your business name and city to find your Google listing: search, then pick your business to sync.', 'gimmefive' ); ?></p>

				<div class="gf-copy-row">
					<label class="screen-reader-text" for="gf-place-search-input"><?php esc_html_e( 'Business name and city', 'gimmefive' ); ?></label>
					<input id="gf-place-search-input" type="text" class="regular-text" placeholder="<?php esc_attr_e( 'Business name & city (e.g. Acme Dental Austin)', 'gimmefive' ); ?>" />
					<button type="button" id="gf-place-search-btn" class="button button-secondary">
						<?php esc_html_e( 'Search', 'gimmefive' ); ?>
					</button>
				</div>
				<p id="gf-search-feedback" class="description" aria-live="polite"></p>
				<div id="gf-search-results" class="gf-search-results" aria-live="polite"></div>
			</div>
		</details>
	</div>
</details>

<?php // Section B: the AI copy settings form and the ready-made prompt for an AI assistant. ?>
<details class="gf-section" id="gf-section-brownie-copy">
	<summary class="gf-section-title">
		<span class="gf-section-name"><?php esc_html_e( 'Let Brownie copy your reviews', 'gimmefive' ); ?></span>
		<span class="gf-section-hint"><?php esc_html_e( 'Choose what happens to reviews Brownie copies', 'gimmefive' ); ?></span>
	</summary>
	<div class="gf-section-body">
		<p class="description">
			<?php esc_html_e( 'If you do not use an API key, an AI assistant (for example Claude with a browser) can copy your reviews from your Google Business Profile into this plugin. Only copy reviews that really exist on Google.', 'gimmefive' ); ?>
		</p>

		<?php // AI settings form: saves the default Google review mark and the draft or publish mode. ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'gimmefive_save_ai_settings' ); ?>
			<input type="hidden" name="action" value="gimmefive_save_ai_settings" />

			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Google reviews', 'gimmefive' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="ai_default_verified" value="1" <?php checked( ! empty( $gimmefive_conn['ai_default_verified'] ) ); ?> />
							<?php esc_html_e( 'Mark AI-copied reviews as real Google reviews by default', 'gimmefive' ); ?>
						</label>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="gf-ai-after-copy"><?php esc_html_e( 'After the AI copies reviews', 'gimmefive' ); ?></label></th>
					<td>
						<select id="gf-ai-after-copy" name="ai_after_copy">
							<option value="drafts" <?php selected( $gimmefive_ai_mode, 'drafts' ); ?>><?php esc_html_e( 'Save as drafts - I approve them myself (recommended)', 'gimmefive' ); ?></option>
							<option value="ai_publish" <?php selected( $gimmefive_ai_mode, 'ai_publish' ); ?>><?php esc_html_e( 'The AI may publish reviews after it checks them against Google', 'gimmefive' ); ?></option>
						</select>
						<p class="description"><?php esc_html_e( 'In draft mode the AI cannot publish AI-added reviews; you approve them with one click in the Reviews tab.', 'gimmefive' ); ?></p>
					</td>
				</tr>
			</table>

			<?php submit_button( __( 'Save AI Settings', 'gimmefive' ), 'secondary' ); ?>
		</form>

		<h3><?php esc_html_e( 'Ready-made prompt for your AI assistant', 'gimmefive' ); ?></h3>
		<?php // Read-only prompt text for the saved mode; the Copy button below copies it. ?>
		<textarea id="gf-ai-prompt" rows="14" class="large-text code" readonly="readonly"><?php echo esc_textarea( $gimmefive_ai_prompt ); ?></textarea>
		<p>
			<?php // Copy button: admin.js copies the textarea and shows the data-copied label briefly. ?>
			<button type="button" id="gf-ai-copy-prompt-btn" class="button button-secondary" data-copied="<?php echo esc_attr__( 'Copied', 'gimmefive' ); ?>">
				<?php esc_html_e( 'Copy prompt', 'gimmefive' ); ?>
			</button>
		</p>
	</div>
</details>

<?php // One form for sections C and D: the sync provider settings and the uninstall data choice. ?>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
	<?php wp_nonce_field( 'gimmefive_save_connection' ); ?>
	<input type="hidden" name="action" value="gimmefive_save_connection" />

	<?php // Section C: the optional Google sync provider, its schedule and the setup guides. ?>
	<details class="gf-section" id="gf-section-sync">
		<summary class="gf-section-title">
			<span class="gf-section-name"><?php esc_html_e( 'Get reviews from Google automatically (optional)', 'gimmefive' ); ?></span>
			<span class="gf-section-hint"><?php esc_html_e( 'Needs a SerpApi or Google Places key', 'gimmefive' ); ?></span>
		</summary>
		<div class="gf-section-body">
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="gf-sync-provider"><?php esc_html_e( 'Sync Provider', 'gimmefive' ); ?></label></th>
					<td>
						<select id="gf-sync-provider" name="connection[sync_provider]">
							<?php foreach ( $gimmefive_providers as $gimmefive_prov_slug => $gimmefive_prov_label ) : ?>
								<?php $gimmefive_shown_label = isset( $gimmefive_provider_labels[ $gimmefive_prov_slug ] ) ? $gimmefive_provider_labels[ $gimmefive_prov_slug ] : $gimmefive_prov_label; ?>
								<option value="<?php echo esc_attr( $gimmefive_prov_slug ); ?>" <?php selected( $gimmefive_active_prov, $gimmefive_prov_slug ); ?>>
									<?php echo esc_html( $gimmefive_shown_label ); ?>
								</option>
							<?php endforeach; ?>
						</select>

						<div class="gf-provider-helper">
							<p id="gf-provider-inline-summary" class="description" data-serpapi="<?php echo esc_attr( $gimmefive_serpapi_helper ); ?>" data-places="<?php echo esc_attr( $gimmefive_places_helper ); ?>">
								<?php echo esc_html( 'places' === $gimmefive_active_prov ? $gimmefive_places_helper : $gimmefive_serpapi_helper ); ?>
							</p>
							<?php // Google's own rule about saved reviews, so the owner can decide. ?>
							<p class="description">
								<?php esc_html_e( 'GimmeFive saves reviews on your site, so they keep showing when a sync fails. Google\'s rules for its Places API limit how long its content may be stored, so please read them and decide what suits you.', 'gimmefive' ); ?>
								<a href="https://developers.google.com/maps/documentation/places/web-service/policies" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Read Google\'s rules', 'gimmefive' ); ?></a>
							</p>
						</div>
					</td>
				</tr>

				<tr class="gf-provider-key-row" data-provider-key="serpapi" <?php echo 'serpapi' !== $gimmefive_active_prov ? 'style="display:none;"' : ''; ?>>
					<th scope="row"><label for="gf-serpapi-key"><?php esc_html_e( 'SerpApi Private Key', 'gimmefive' ); ?></label></th>
					<td>
						<input id="gf-serpapi-key" name="connection[serpapi_api_key]" type="password" class="regular-text" value="" autocomplete="new-password" placeholder="<?php echo $gimmefive_has_serpapi ? esc_attr__( '•••••••••••••••• (saved — enter new key to replace)', 'gimmefive' ) : esc_attr__( 'Paste your SerpApi Private API Key', 'gimmefive' ); ?>" />
						<?php // A key in wp-config.php is in use even though this box stays empty. ?>
						<?php if ( $gimmefive_serpapi_const ) : ?>
							<span class="gf-pill gf-pill-success"><?php esc_html_e( 'Saved in wp-config.php', 'gimmefive' ); ?></span>
						<?php endif; ?>
						<?php if ( $gimmefive_has_serpapi ) : ?>
							<span class="gf-pill gf-pill-success"><?php esc_html_e( 'Saved', 'gimmefive' ); ?></span>
							<p class="description">
								<label>
									<input type="checkbox" name="connection[clear_serpapi_key]" value="1" />
									<?php esc_html_e( 'Clear saved SerpApi key', 'gimmefive' ); ?>
								</label>
							</p>
						<?php endif; ?>
						<p class="description"><?php echo esc_html( $gimmefive_key_field_help ); ?></p>
						<?php // Safer key storage: a key in wp-config.php is not kept in the database. ?>
						<p class="description"><?php echo esc_html( sprintf( /* translators: %s: PHP constant line */ __( 'Safer: put the key in wp-config.php instead, as %s, so it is not stored in the database.', 'gimmefive' ), "define( 'GIMMEFIVE_SERPAPI_KEY', '...' );" ) ); ?></p>
					</td>
				</tr>

				<tr class="gf-provider-key-row" data-provider-key="places" <?php echo 'places' !== $gimmefive_active_prov ? 'style="display:none;"' : ''; ?>>
					<th scope="row"><label for="gf-places-key"><?php esc_html_e( 'Google Places API (New) Key', 'gimmefive' ); ?></label></th>
					<td>
						<input id="gf-places-key" name="connection[places_api_key]" type="password" class="regular-text" value="" autocomplete="new-password" placeholder="<?php echo $gimmefive_has_places ? esc_attr__( '•••••••••••••••• (saved — enter new key to replace)', 'gimmefive' ) : esc_attr__( 'AIzaSy...', 'gimmefive' ); ?>" />
						<?php // A key in wp-config.php is in use even though this box stays empty. ?>
						<?php if ( $gimmefive_places_const ) : ?>
							<span class="gf-pill gf-pill-success"><?php esc_html_e( 'Saved in wp-config.php', 'gimmefive' ); ?></span>
						<?php endif; ?>
						<?php if ( $gimmefive_has_places ) : ?>
							<span class="gf-pill gf-pill-success"><?php esc_html_e( 'Saved', 'gimmefive' ); ?></span>
							<p class="description">
								<label>
									<input type="checkbox" name="connection[clear_places_key]" value="1" />
									<?php esc_html_e( 'Clear saved Google Places API (New) key', 'gimmefive' ); ?>
								</label>
							</p>
						<?php endif; ?>
						<p class="description"><?php echo esc_html( $gimmefive_key_field_help ); ?></p>
						<?php // Safer key storage and a key restriction tip for Google Cloud. ?>
						<p class="description"><?php echo esc_html( sprintf( /* translators: %s: PHP constant line */ __( 'Safer: put the key in wp-config.php instead, as %s, and in Google Cloud restrict the key to the Places API (New) only.', 'gimmefive' ), "define( 'GIMMEFIVE_PLACES_API_KEY', '...' );" ) ); ?></p>
					</td>
				</tr>

				<tr>
					<th scope="row"><label for="gf-sync-interval"><?php esc_html_e( 'Auto-Sync Interval', 'gimmefive' ); ?></label></th>
					<td>
						<select id="gf-sync-interval" name="connection[sync_interval]">
							<option value="daily" <?php selected( $gimmefive_conn['sync_interval'], 'daily' ); ?>><?php esc_html_e( 'Daily (Default)', 'gimmefive' ); ?></option>
							<option value="every_2_days" <?php selected( $gimmefive_conn['sync_interval'], 'every_2_days' ); ?>><?php esc_html_e( 'Every 2 Days', 'gimmefive' ); ?></option>
							<option value="every_3_days" <?php selected( $gimmefive_conn['sync_interval'], 'every_3_days' ); ?>><?php esc_html_e( 'Every 3 Days', 'gimmefive' ); ?></option>
							<option value="weekly" <?php selected( $gimmefive_conn['sync_interval'], 'weekly' ); ?>><?php esc_html_e( 'Weekly', 'gimmefive' ); ?></option>
							<option value="off" <?php selected( $gimmefive_conn['sync_interval'], 'off' ); ?>><?php esc_html_e( 'Off (only when I press Sync Now)', 'gimmefive' ); ?></option>
						</select>
						<?php // Plain help for the Off choice. ?>
						<p class="description"><?php esc_html_e( 'Off stops all automatic syncs. The Sync Now button still works.', 'gimmefive' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="gf-audit-interval"><?php esc_html_e( 'How often to check for missed reviews', 'gimmefive' ); ?></label></th>
					<td>
						<select id="gf-audit-interval" name="connection[audit_interval]">
							<option value="weekly" <?php selected( $gimmefive_conn['audit_interval'], 'weekly' ); ?>><?php esc_html_e( 'Weekly', 'gimmefive' ); ?></option>
							<option value="monthly" <?php selected( $gimmefive_conn['audit_interval'], 'monthly' ); ?>><?php esc_html_e( 'Monthly', 'gimmefive' ); ?></option>
						</select>
						<p class="description"><?php esc_html_e( 'Checks if Google reports more total reviews than stored locally and reminds you.', 'gimmefive' ); ?></p>
					</td>
				</tr>
			</table>

			<h3><?php esc_html_e( 'How Syncing Works', 'gimmefive' ); ?></h3>
			<p class="description">
				<?php esc_html_e( 'All synced reviews and reviewer avatars are saved directly inside your WordPress database and uploads folder. Your website visitors never trigger external API calls.', 'gimmefive' ); ?>
			</p>
			<ul class="gf-info-bullets">
				<li><?php esc_html_e( 'SerpApi fetches reviews newest-first and supports multi-page full history imports without requiring a credit card.', 'gimmefive' ); ?></li>
				<li><?php esc_html_e( 'Google Places API (New) returns your live Google total count, average rating, and up to 5 featured reviews per check. Use Reviews & Import once to backfill older reviews.', 'gimmefive' ); ?></li>
				<li><?php esc_html_e( 'Every review is deduplicated automatically so switching providers, re-syncing, or importing CSV/JSON files never creates duplicates.', 'gimmefive' ); ?></li>
			</ul>

			<?php // Provider setup guides, collapsed: only needed while setting up a key. ?>
			<details class="gf-details-guide gf-mt-sm">
				<summary><?php esc_html_e( 'SerpApi Guide & Limits', 'gimmefive' ); ?></summary>
				<div class="gf-details-body">
					<h3><?php esc_html_e( 'SerpApi (No Credit Card Required)', 'gimmefive' ); ?></h3>
					<ul>
						<li><?php esc_html_e( 'Free Plan: 250 free checks per month with zero credit card required.', 'gimmefive' ); ?></li>
						<li><?php esc_html_e( 'Hard Limit: Automatically stops at 250 checks/month so you will never be charged unexpectedly.', 'gimmefive' ); ?></li>
						<li><?php esc_html_e( 'Quota Usage: Daily auto-sync uses ~30 checks/month, leaving plenty for business search and history imports.', 'gimmefive' ); ?></li>
					</ul>
					<h4><?php esc_html_e( '4 Simple Setup Steps:', 'gimmefive' ); ?></h4>
					<ol>
						<li><?php esc_html_e( 'Sign up for a free account at serpapi.com (no credit card required).', 'gimmefive' ); ?></li>
						<li><?php esc_html_e( 'Open your SerpApi Dashboard and copy "Your Private API Key".', 'gimmefive' ); ?></li>
						<li><?php esc_html_e( 'Paste the key into the key field (SerpApi Private Key).', 'gimmefive' ); ?></li>
						<li><?php esc_html_e( 'Search for your business name & city under "Find Your Business" and click "Select & Sync".', 'gimmefive' ); ?></li>
					</ol>
				</div>
			</details>

			<details class="gf-details-guide gf-mt-sm">
				<summary><?php esc_html_e( 'Google Places API (New) Guide & Limits', 'gimmefive' ); ?></summary>
				<div class="gf-details-body">
					<h3><?php esc_html_e( 'Google Places API (New)', 'gimmefive' ); ?></h3>
					<ul>
						<li><?php esc_html_e( 'Free Monthly Allowance: 1,000 review checks and 5,000 text searches per month free once a billing card is on file in Google Cloud.', 'gimmefive' ); ?></li>
						<li><?php esc_html_e( 'API Limitation: Google returns up to 5 featured (relevance-sorted) reviews per check — not your full review history.', 'gimmefive' ); ?></li>
						<li><?php esc_html_e( 'Recommended Workflow: Use the CSV/JSON Bulk Importer under Reviews & Import once for older reviews, and enable Missed-Review Audit Alerts.', 'gimmefive' ); ?></li>
					</ul>
					<h4><?php esc_html_e( '6 Simple Setup Steps:', 'gimmefive' ); ?></h4>
					<ol>
						<li><?php esc_html_e( 'Open Google Cloud Console (console.cloud.google.com) and create or select a project.', 'gimmefive' ); ?></li>
						<li><?php esc_html_e( 'Link a billing account (required by Google to activate the free monthly tier).', 'gimmefive' ); ?></li>
						<li><?php esc_html_e( 'Go to APIs & Services → Library, search for "Places API (New)", and click Enable.', 'gimmefive' ); ?></li>
						<li><?php esc_html_e( 'Go to APIs & Services → Credentials → Create Credentials → API Key.', 'gimmefive' ); ?></li>
						<li><?php esc_html_e( 'Edit the API Key: leave "Application restrictions" set to None (server-side WordPress requests cannot use HTTP referrer restrictions). For better security, restrict the key to the Places API only and keep it private.', 'gimmefive' ); ?></li>
						<li><?php esc_html_e( 'Under "API restrictions", choose "Restrict key" and select "Places API (New)", save, then paste the key in the key field.', 'gimmefive' ); ?></li>
					</ol>
				</div>
			</details>

			<?php submit_button( __( 'Save Connection & Schedule', 'gimmefive' ) ); ?>
		</div>
	</details>

	<?php // Section D: what happens to the stored data when the plugin is deleted. ?>
	<?php // Copy settings to another site: download or load a JSON file with the Design, Alerts and Share settings. ?>
	<details class="gf-section" id="gf-section-remove">
		<summary class="gf-section-title">
			<span class="gf-section-name"><?php esc_html_e( 'Remove plugin data when uninstalling', 'gimmefive' ); ?></span>
			<span class="gf-section-hint"><?php esc_html_e( 'Only matters when you delete the plugin', 'gimmefive' ); ?></span>
		</summary>
		<div class="gf-section-body">
			<h3><?php esc_html_e( 'Danger zone', 'gimmefive' ); ?></h3>
			<p><strong><?php esc_html_e( 'When you delete this plugin', 'gimmefive' ); ?></strong></p>
			<label>
				<input type="checkbox" name="connection[delete_on_uninstall]" value="1" <?php checked( ! empty( $gimmefive_conn['delete_on_uninstall'] ) ); ?> />
				<?php esc_html_e( 'Also delete all stored reviews, cached photos and settings when this plugin is deleted. This cannot be undone.', 'gimmefive' ); ?>
			</label>
			<p class="description"><?php esc_html_e( 'Saved with the button below.', 'gimmefive' ); ?></p>

			<?php submit_button( __( 'Save Settings', 'gimmefive' ), 'secondary' ); ?>
		</div>
	</details>
</form>

<?php // Copy settings to another site: its own form, kept outside the sync form because HTML does not allow a form inside a form. ?>
<details class="gf-section" id="gf-section-transfer">
	<summary class="gf-section-title">
		<span class="gf-section-name"><?php esc_html_e( 'Copy settings to another site', 'gimmefive' ); ?></span>
		<span class="gf-section-hint"><?php esc_html_e( 'Download or load the Design, Alerts and Share settings', 'gimmefive' ); ?></span>
	</summary>
	<div class="gf-section-body">
		<p class="description"><?php esc_html_e( 'The file holds the Design, Alerts and Share Links settings. It never holds API keys, the Place ID, the Slack or webhook address, the logo, the Cloudflare setting or any reviews.', 'gimmefive' ); ?></p>
		<p>
			<a class="button button-secondary" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=gimmefive_export_settings' ), 'gimmefive_export_settings' ) ); ?>"><?php esc_html_e( 'Download settings file', 'gimmefive' ); ?></a>
		</p>
		<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'gimmefive_import_settings' ); ?>
			<input type="hidden" name="action" value="gimmefive_import_settings" />
			<label for="gf-settings-file"><strong><?php esc_html_e( 'Load a settings file', 'gimmefive' ); ?></strong></label><br />
			<input id="gf-settings-file" type="file" name="gimmefive_settings_file" accept=".json,application/json" required />
			<button type="submit" class="button button-secondary"><?php esc_html_e( 'Load settings', 'gimmefive' ); ?></button>
			<p class="description"><?php esc_html_e( 'Loading replaces this site\'s Design, Alerts and Share settings with the ones in the file.', 'gimmefive' ); ?></p>
		</form>
	</div>
</details>
