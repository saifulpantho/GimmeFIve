<?php
/**
 * Tab "Link & QR": Direct Google Review Link, Branded /review-us/ Gateway,
 * Share Templates, Pure-PHP QR Code and Printable Counter Card.
 *
 * @package GimmeFive
 */

defined( 'ABSPATH' ) || exit;

$gimmefive_growth      = GimmeFive_Options::get_group( GimmeFive_Options::OPT_GROWTH );
$gimmefive_summary     = GimmeFive_Repository::get_effective_summary();
$gimmefive_write_url   = GimmeFive_Options::get_google_write_review_url();
$gimmefive_gateway_url = GimmeFive_Options::get_gateway_url();
$gimmefive_preview_url = add_query_arg( 'preview', '1', $gimmefive_gateway_url );
$gimmefive_logo_id     = absint( $gimmefive_growth['gateway_logo_id'] ?? 0 );
$gimmefive_logo_url    = $gimmefive_logo_id > 0 ? (string) wp_get_attachment_image_url( $gimmefive_logo_id, 'medium' ) : '';
$gimmefive_biz_name    = ! empty( $gimmefive_growth['gateway_business_name'] ) ? (string) $gimmefive_growth['gateway_business_name'] : (string) ( $gimmefive_summary['place_name'] ?: get_bloginfo( 'name' ) );
$gimmefive_qr_fits     = GimmeFive_QR::fits_capacity( $gimmefive_gateway_url );
$gimmefive_qr_svg      = $gimmefive_qr_fits ? GimmeFive_QR::generate_svg( $gimmefive_gateway_url, 220 ) : '';
$gimmefive_qr_dl_url   = wp_nonce_url( admin_url( 'admin-post.php?action=gimmefive_download_qr_svg' ), 'gimmefive_download_qr_svg' );
// Whether the public review link page (gateway) is switched on.
$gimmefive_gateway_enabled = ! empty( $gimmefive_growth['gateway_enabled'] );
// Current gateway visit count, or 0 when the gateway class is not loaded.
$gimmefive_click_count = class_exists( 'GimmeFive_Gateway' ) && method_exists( 'GimmeFive_Gateway', 'get_click_count' ) ? (int) GimmeFive_Gateway::get_click_count() : 0;
// Tell the shared Brownie box which setup step this tab belongs to.
$gimmefive_brownie_key = 'share';
include __DIR__ . '/brownie-box.php';
?>
<?php // Shown until the owner switches the public review link page on. ?>
<?php if ( ! $gimmefive_gateway_enabled ) : ?>
	<div class="notice notice-warning inline">
		<p><?php esc_html_e( 'Your review link and QR code are switched off. Tick Enable below and save to turn them on.', 'gimmefive' ); ?></p>
	</div>
<?php endif; ?>

<?php // One save form for the review link page and the share templates; the sections sit inside it. ?>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
	<?php wp_nonce_field( 'gimmefive_save_growth' ); ?>
	<input type="hidden" name="action" value="gimmefive_save_growth" />

	<?php // Main section: the links to copy and the settings of the public page customers open. ?>
	<details class="gf-section" id="gf-section-review-link" open>
		<summary class="gf-section-title">
			<span class="gf-section-name"><?php esc_html_e( 'Your review link page', 'gimmefive' ); ?></span>
			<span class="gf-section-hint"><?php esc_html_e( 'The public page customers open, its link ending, and the links you copy.', 'gimmefive' ); ?></span>
		</summary>
		<div class="gf-section-body">
			<div class="gf-link-box">
				<label for="gf-direct-google-link"><strong><?php esc_html_e( 'Your Google review link', 'gimmefive' ); ?></strong></label>
				<?php if ( '' !== $gimmefive_write_url ) : ?>
					<div class="gf-copy-row">
						<input id="gf-direct-google-link" type="text" readonly class="large-text code" value="<?php echo esc_attr( $gimmefive_write_url ); ?>" />
						<button type="button" class="button gf-copy-btn" data-copy-target="gf-direct-google-link"><?php esc_html_e( 'Copy', 'gimmefive' ); ?></button>
					</div>
				<?php else : ?>
					<p class="notice notice-warning inline"><?php esc_html_e( 'Add your Place ID in Connection & Sync to auto-generate your direct Google review link.', 'gimmefive' ); ?></p>
				<?php endif; ?>
			</div>

			<div class="gf-link-box">
				<label for="gf-gateway-link"><strong><?php esc_html_e( 'Your QR code link (the page customers scan)', 'gimmefive' ); ?></strong></label>
				<div class="gf-copy-row">
					<input id="gf-gateway-link" type="text" readonly class="large-text code" value="<?php echo esc_attr( $gimmefive_gateway_url ); ?>" />
					<button type="button" class="button gf-copy-btn" data-copy-target="gf-gateway-link"><?php esc_html_e( 'Copy', 'gimmefive' ); ?></button>
					<a href="<?php echo esc_url( $gimmefive_preview_url ); ?>" target="_blank" rel="noopener noreferrer" class="button"><?php esc_html_e( 'Preview', 'gimmefive' ); ?></a>
				</div>
			</div>

			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Gateway Status', 'gimmefive' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="growth[gateway_enabled]" value="1" <?php checked( ! empty( $gimmefive_growth['gateway_enabled'] ) ); ?> />
							<?php esc_html_e( 'Switch on my review link page (gateway)', 'gimmefive' ); ?>
						</label>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="gf-gw-slug"><?php esc_html_e( 'Link ending (slug)', 'gimmefive' ); ?></label></th>
					<td>
						<input id="gf-gw-slug" type="text" class="regular-text" name="growth[gateway_slug]" value="<?php echo esc_attr( (string) $gimmefive_growth['gateway_slug'] ); ?>" />
						<p class="description"><?php esc_html_e( 'Example: review-us. Letters, numbers and dashes only. If a page already uses it, we add -reviews.', 'gimmefive' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="gf-gw-mode"><?php esc_html_e( 'Gateway Mode', 'gimmefive' ); ?></label></th>
					<td>
						<select id="gf-gw-mode" name="growth[gateway_mode]">
							<option value="card" <?php selected( $gimmefive_growth['gateway_mode'], 'card' ); ?>><?php esc_html_e( 'Welcome card, then Google (recommended)', 'gimmefive' ); ?></option>
							<option value="redirect" <?php selected( $gimmefive_growth['gateway_mode'], 'redirect' ); ?>><?php esc_html_e( 'Go straight to Google', 'gimmefive' ); ?></option>
						</select>
						<p class="description"><?php esc_html_e( 'Visitors always reach Google. We never filter or hide who can leave a review.', 'gimmefive' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="gf-gw-biz"><?php esc_html_e( 'Business Name', 'gimmefive' ); ?></label></th>
					<td><input id="gf-gw-biz" type="text" class="regular-text" name="growth[gateway_business_name]" value="<?php echo esc_attr( (string) $gimmefive_growth['gateway_business_name'] ); ?>" placeholder="<?php echo esc_attr( $gimmefive_biz_name ); ?>" /></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Business Logo', 'gimmefive' ); ?></th>
					<td>
						<input id="gf-logo-id" type="hidden" name="growth[gateway_logo_id]" value="<?php echo esc_attr( (string) $gimmefive_logo_id ); ?>" />
						<div id="gf-logo-preview-wrap" class="gf-logo-preview-wrap">
							<?php if ( '' !== $gimmefive_logo_url ) : ?>
								<img id="gf-logo-preview" src="<?php echo esc_url( $gimmefive_logo_url ); ?>" alt="<?php echo esc_attr( $gimmefive_biz_name ); ?>" style="max-height:60px;" />
							<?php endif; ?>
						</div>
						<button type="button" id="gf-choose-logo-btn" class="button"><?php esc_html_e( 'Choose Logo', 'gimmefive' ); ?></button>
						<button type="button" id="gf-clear-logo-btn" class="button button-link-delete" <?php echo 0 === $gimmefive_logo_id ? 'style="display:none;"' : ''; ?>><?php esc_html_e( 'Remove', 'gimmefive' ); ?></button>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="gf-gw-head"><?php esc_html_e( 'Card Headline', 'gimmefive' ); ?></label></th>
					<td><input id="gf-gw-head" type="text" class="large-text" name="growth[gateway_headline]" value="<?php echo esc_attr( (string) $gimmefive_growth['gateway_headline'] ); ?>" /></td>
				</tr>
				<tr>
					<th scope="row"><label for="gf-gw-sub"><?php esc_html_e( 'Card Subtext', 'gimmefive' ); ?></label></th>
					<td><textarea id="gf-gw-sub" rows="2" class="large-text" name="growth[gateway_subtext]"><?php echo esc_textarea( (string) $gimmefive_growth['gateway_subtext'] ); ?></textarea></td>
				</tr>
				<?php // Cloudflare setting: lets the visit counter see each visitor's real address instead of Cloudflare's. ?>
				<tr>
					<th scope="row"><?php esc_html_e( 'Cloudflare', 'gimmefive' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="growth[behind_cloudflare]" value="1" <?php checked( ! empty( $gimmefive_growth['behind_cloudflare'] ) ); ?> />
							<?php esc_html_e( 'My site is behind Cloudflare', 'gimmefive' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'Turn this on only if your site uses Cloudflare. Visits then reach your site through Cloudflare, so the review-us page reads the real visitor address that Cloudflare passes on. It is only trusted when the visit really comes from Cloudflare.', 'gimmefive' ); ?></p>
					</td>
				</tr>
			</table>
		</div>
	</details>

	<?php // Second section: the scannable code and the poster the owner can print. ?>
	<details class="gf-section" id="gf-section-qr">
		<summary class="gf-section-title">
			<span class="gf-section-name"><?php esc_html_e( 'QR code and printable card', 'gimmefive' ); ?></span>
			<span class="gf-section-hint"><?php esc_html_e( 'The code customers scan, and the counter card you can print.', 'gimmefive' ); ?></span>
		</summary>
		<div class="gf-section-body">
			<p class="description">
				<?php esc_html_e( 'This code opens your review link page:', 'gimmefive' ); ?>
				<code>/<?php echo esc_html( (string) $gimmefive_growth['gateway_slug'] ); ?>/</code>
			</p>

			<div class="gf-qr-panel">
				<?php // When the review link page is off the QR code and the card buttons are hidden; when on they render as before. ?>
				<?php if ( ! $gimmefive_gateway_enabled ) : ?>
					<p class="description"><?php esc_html_e( 'Turn the gateway on first. Then your QR code appears here.', 'gimmefive' ); ?></p>
				<?php elseif ( '' !== $gimmefive_qr_svg ) : ?>
					<div id="gf-qr-container" class="gf-qr-frame">
						<?php echo $gimmefive_qr_svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					</div>
					<p class="description"><?php esc_html_e( 'Made on your own website. No outside QR service is used. Print on receipts, counter signs, or business cards.', 'gimmefive' ); ?></p>
					<div class="gf-qr-actions">
						<a href="<?php echo esc_url( $gimmefive_qr_dl_url ); ?>" class="button button-primary"><?php esc_html_e( 'Download SVG', 'gimmefive' ); ?></a>
						<button type="button" id="gf-download-qr-png" class="button button-secondary"><?php esc_html_e( 'Download PNG', 'gimmefive' ); ?></button>
						<?php // The rating and review count travel with the button, because the Business tab's rating tile is not on this page. ?>
						<button type="button" id="gf-print-counter-card" class="button button-secondary" data-gateway-url="<?php echo esc_attr( $gimmefive_gateway_url ); ?>" data-rating="<?php echo esc_attr( (string) round( (float) $gimmefive_summary['avg_rating'], 1 ) ); ?>" data-total-count="<?php echo esc_attr( (string) (int) $gimmefive_summary['total_count'] ); ?>">
							<?php esc_html_e( 'Print Counter Card', 'gimmefive' ); ?>
						</button>
					</div>
				<?php else : ?>
					<div class="notice notice-warning inline">
						<p>
							<?php
							printf(
								/* translators: 1: current URL length, 2: max supported QR bytes */
								esc_html__( 'QR code unavailable: your Gateway URL is %1$d bytes, which exceeds the maximum supported QR payload capacity (%2$d bytes). Shorten the link ending above and save again.', 'gimmefive' ),
								absint( strlen( $gimmefive_gateway_url ) ),
								absint( GimmeFive_QR::MAX_BYTES )
							);
							?>
						</p>
					</div>
				<?php endif; ?>
			</div>
		</div>
	</details>

	<?php // Third section: the wording of the invites and the ready-made messages to copy. ?>
	<details class="gf-section" id="gf-section-invites">
		<summary class="gf-section-title">
			<span class="gf-section-name"><?php esc_html_e( 'Share invites (WhatsApp, SMS, email)', 'gimmefive' ); ?></span>
			<span class="gf-section-hint"><?php esc_html_e( 'Change the wording once, then copy a ready-made message.', 'gimmefive' ); ?></span>
		</summary>
		<div class="gf-section-body">
			<p class="description"><?php esc_html_e( 'Available placeholders: {name}, {business}, {link}', 'gimmefive' ); ?></p>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="gf-tpl-wa"><?php esc_html_e( 'WhatsApp Template', 'gimmefive' ); ?></label></th>
					<td><textarea id="gf-tpl-wa" rows="2" class="large-text" name="growth[share_whatsapp_template]"><?php echo esc_textarea( (string) $gimmefive_growth['share_whatsapp_template'] ); ?></textarea></td>
				</tr>
				<tr>
					<th scope="row"><label for="gf-tpl-sms"><?php esc_html_e( 'SMS Template', 'gimmefive' ); ?></label></th>
					<td><textarea id="gf-tpl-sms" rows="2" class="large-text" name="growth[share_sms_template]"><?php echo esc_textarea( (string) $gimmefive_growth['share_sms_template'] ); ?></textarea></td>
				</tr>
				<tr>
					<th scope="row"><label for="gf-tpl-esub"><?php esc_html_e( 'Email Subject', 'gimmefive' ); ?></label></th>
					<td><input id="gf-tpl-esub" type="text" class="large-text" name="growth[share_email_subject]" value="<?php echo esc_attr( (string) $gimmefive_growth['share_email_subject'] ); ?>" /></td>
				</tr>
				<tr>
					<th scope="row"><label for="gf-tpl-ebody"><?php esc_html_e( 'Email Body', 'gimmefive' ); ?></label></th>
					<td><textarea id="gf-tpl-ebody" rows="4" class="large-text" name="growth[share_email_body]"><?php echo esc_textarea( (string) $gimmefive_growth['share_email_body'] ); ?></textarea></td>
				</tr>
			</table>

			<?php // The invite builder only makes sense when the review link page is switched on. ?>
			<?php if ( $gimmefive_gateway_enabled ) : ?>
			<hr class="gf-sep" />

			<h3><?php esc_html_e( '1-Click Customer Invite Builder', 'gimmefive' ); ?></h3>
			<p class="gf-share-meta">
				<label for="gf-share-customer-name"><strong><?php esc_html_e( 'Customer Name (Optional):', 'gimmefive' ); ?></strong></label>
				<input id="gf-share-customer-name" type="text" class="regular-text" value="" placeholder="<?php esc_attr_e( 'there', 'gimmefive' ); ?>" data-business="<?php echo esc_attr( $gimmefive_biz_name ); ?>" data-link="<?php echo esc_attr( $gimmefive_gateway_url ); ?>" />
			</p>

			<div class="gf-share-block">
				<label for="gf-share-wa-out"><strong><?php esc_html_e( 'WhatsApp Message', 'gimmefive' ); ?></strong></label>
				<textarea id="gf-share-wa-out" rows="2" class="large-text" readonly></textarea>
				<p class="description"><?php esc_html_e( 'Copy only. Change the wording in the templates above.', 'gimmefive' ); ?></p>
				<div class="gf-share-btns">
					<button type="button" class="button gf-copy-btn" data-copy-target="gf-share-wa-out"><?php esc_html_e( 'Copy WhatsApp Text', 'gimmefive' ); ?></button>
					<a id="gf-wa-launch" href="#" target="_blank" rel="noopener noreferrer" role="button" class="button button-secondary"><?php esc_html_e( 'Open in WhatsApp', 'gimmefive' ); ?></a>
				</div>
			</div>

			<div class="gf-share-block">
				<label for="gf-share-sms-out"><strong><?php esc_html_e( 'SMS Message', 'gimmefive' ); ?></strong></label>
				<textarea id="gf-share-sms-out" rows="2" class="large-text" readonly></textarea>
				<p class="description"><?php esc_html_e( 'Copy only. Change the wording in the templates above.', 'gimmefive' ); ?></p>
				<div class="gf-share-btns">
					<button type="button" class="button gf-copy-btn" data-copy-target="gf-share-sms-out"><?php esc_html_e( 'Copy SMS Text', 'gimmefive' ); ?></button>
				</div>
			</div>

			<div class="gf-share-block">
				<label for="gf-share-email-out"><strong><?php esc_html_e( 'Email Invite', 'gimmefive' ); ?></strong></label>
				<textarea id="gf-share-email-out" rows="5" class="large-text" readonly></textarea>
				<p class="description"><?php esc_html_e( 'Copy only. Change the wording in the templates above.', 'gimmefive' ); ?></p>
				<div class="gf-share-btns">
					<button type="button" class="button gf-copy-btn" data-copy-target="gf-share-email-out"><?php esc_html_e( 'Copy Email Invite', 'gimmefive' ); ?></button>
				</div>
			</div>
			<?php endif; ?>
		</div>
	</details>

	<?php submit_button( __( 'Save Share & Gateway Settings', 'gimmefive' ) ); ?>
</form>

<?php // Visit counter: its reset form posts on its own, so this section sits outside the save form. ?>
<details class="gf-section" id="gf-section-visit-counter">
	<summary class="gf-section-title">
		<span class="gf-section-name"><?php esc_html_e( 'Visit counter', 'gimmefive' ); ?></span>
		<span class="gf-section-hint"><?php esc_html_e( 'How many people opened your review link page, and the button to start again from zero.', 'gimmefive' ); ?></span>
	</summary>
	<div class="gf-section-body">
		<div class="gf-stat-grid gf-stat-two">
			<div class="gf-stat-tile">
				<span class="gf-stat-label"><?php esc_html_e( 'Gateway Scans & Clicks', 'gimmefive' ); ?></span>
				<strong class="gf-stat-value"><?php echo esc_html( number_format_i18n( $gimmefive_click_count ) ); ?></strong>
			</div>
		</div>

		<?php // Separate small form: reset the visit counter without saving the settings above. ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('<?php echo esc_js( __( 'Reset the visit counter to 0?', 'gimmefive' ) ); ?>');">
			<input type="hidden" name="action" value="gimmefive_reset_clicks" />
			<?php wp_nonce_field( 'gimmefive_reset_clicks' ); ?>
			<button type="submit" class="button"><?php esc_html_e( 'Reset visit counter', 'gimmefive' ); ?></button>
		</form>
	</div>
</details>
