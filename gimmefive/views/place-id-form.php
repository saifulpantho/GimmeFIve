<?php
/**
 * Business details form partial: edit the Google Place ID, Maps link, review link and address, plus Clear Place ID.
 *
 * Included from exactly one place per page: connect-panel.php, or the "Fix or change your business"
 * section when the business is already connected. Variables are prefixed with gf_pid_ so including
 * this file never overwrites the caller's variables.
 *
 * When the caller sets $gimmefive_pid_list = true the saved details show once as a list with a copy and a pen
 * button per row; otherwise the plain form is shown (used by the connect panel, where nothing is saved yet).
 *
 * @package GimmeFive
 */

defined( 'ABSPATH' ) || exit;

// The saved Place ID and whether it is Google's internal 0x...:0x... id instead of a real one.
$gimmefive_pid_conn     = GimmeFive_Options::get_group( GimmeFive_Options::OPT_CONNECTION );
$gimmefive_pid_place_id = trim( (string) ( $gimmefive_pid_conn['place_id'] ?? '' ) );

// The other saved business details, shown in the form so what you see is what gets saved.
$gimmefive_pid_summary = GimmeFive_Options::get_group( GimmeFive_Options::OPT_SUMMARY );
$gimmefive_pid_maps    = trim( (string) ( $gimmefive_pid_summary['google_maps_uri'] ?? '' ) );
$gimmefive_pid_review  = trim( (string) ( $gimmefive_pid_summary['review_link'] ?? '' ) );
$gimmefive_pid_address = trim( (string) ( $gimmefive_pid_summary['place_address'] ?? '' ) );
// Business name, typed by hand or filled by a sync.
$gimmefive_pid_name    = trim( (string) ( $gimmefive_pid_summary['place_name'] ?? '' ) );
$gimmefive_pid_is_hex   = 1 === preg_match( '/^0x[0-9a-f]+:0x[0-9a-f]+$/i', $gimmefive_pid_place_id );

// The official Place ID Finder link; the constant arrives with the v1.5.0 logic build.
$gimmefive_pid_finder = defined( 'GimmeFive_Admin::PLACE_ID_FINDER_URL' ) ? GimmeFive_Admin::PLACE_ID_FINDER_URL : 'https://geo-devrel-javascript-samples.web.app/samples/places-placeid-finder/app/dist/';

// List mode flag from the caller; the review link shown is the saved one or the one built from the Place ID.
$gimmefive_pid_list        = ! empty( $gimmefive_pid_list );
$gimmefive_pid_review_show = $gimmefive_pid_review;
if ( '' === $gimmefive_pid_review_show && method_exists( 'GimmeFive_Options', 'get_google_write_review_url' ) ) {
	$gimmefive_pid_review_show = (string) GimmeFive_Options::get_google_write_review_url();
}

// Copy and pen icons, drawn once and reused on every row.
$gimmefive_pid_copy_svg = '<svg class="gf-copy-icon" viewBox="0 0 20 20" width="14" height="14" aria-hidden="true" focusable="false"><path d="M7 3h8a2 2 0 0 1 2 2v9h-2V5H7V3zm-2 3h7a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2zm0 2v8h7V8H5z"/></svg><svg class="gf-copied-icon" viewBox="0 0 20 20" width="14" height="14" aria-hidden="true" focusable="false"><path d="M7.5 13.6 3.9 10l-1.4 1.4 5 5 10-10-1.4-1.4z"/></svg>';
$gimmefive_pid_pen_svg  = '<svg viewBox="0 0 20 20" width="14" height="14" aria-hidden="true" focusable="false"><path d="M14.1 2.9a1.5 1.5 0 0 1 2.1 0l.9.9a1.5 1.5 0 0 1 0 2.1l-9.6 9.6-3.6.8.8-3.6 9.4-9.8zM5.6 13.6l-.3 1.1 1.1-.3 8.6-8.6-.8-.8-8.6 8.6z"/></svg>';

// The four rows of the list: input name, label, saved value, shown value, whether it is a link, placeholder.
$gimmefive_pid_rows = array(
	array( 'place_name', __( 'Business name', 'gimmefive' ), $gimmefive_pid_name, $gimmefive_pid_name, 'text', '' ),
	array( 'place_id', __( 'Google Place ID', 'gimmefive' ), $gimmefive_pid_place_id, $gimmefive_pid_place_id, 'mono', 'ChIJ...' ),
	array( 'google_maps_uri', __( 'Google Maps link', 'gimmefive' ), $gimmefive_pid_maps, $gimmefive_pid_maps, 'link', 'https://www.google.com/maps/...' ),
	array( 'review_link', __( 'Review link', 'gimmefive' ), $gimmefive_pid_review, $gimmefive_pid_review_show, 'link', __( 'Built from the Place ID when left empty', 'gimmefive' ) ),
	array( 'place_address', __( 'Address', 'gimmefive' ), $gimmefive_pid_address, $gimmefive_pid_address, 'text', '' ),
);
?>
<?php if ( $gimmefive_pid_list ) : ?>
<?php // One saved list: each row shows the value with copy and pen buttons; the pen opens that row for editing. All rows save together. ?>
<form class="gf-business-form gf-bd" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
	<?php wp_nonce_field( 'gimmefive_save_business_details' ); ?>
	<input type="hidden" name="action" value="gimmefive_save_business_details" />
	<?php foreach ( $gimmefive_pid_rows as $gimmefive_pid_row ) : ?>
		<?php // One row: label, value (or "Not saved"), edit box and the two icon buttons. ?>
		<div class="gf-bd-row" data-gf-bd-row>
			<span class="gf-bd-label"><?php echo esc_html( $gimmefive_pid_row[1] ); ?></span>
			<div class="gf-bd-view">
				<?php if ( '' === $gimmefive_pid_row[3] ) : ?>
					<span class="gf-bd-empty"><?php esc_html_e( 'Not saved', 'gimmefive' ); ?></span>
				<?php elseif ( 'link' === $gimmefive_pid_row[4] ) : ?>
					<a class="gf-bd-value" href="<?php echo esc_url( $gimmefive_pid_row[3] ); ?>" target="_blank" rel="noopener noreferrer" title="<?php echo esc_attr( $gimmefive_pid_row[3] ); ?>"><?php echo esc_html( $gimmefive_pid_row[3] ); ?></a>
				<?php else : ?>
					<span class="gf-bd-value<?php echo 'mono' === $gimmefive_pid_row[4] ? ' gf-mono' : ''; ?>"><?php echo esc_html( $gimmefive_pid_row[3] ); ?></span>
				<?php endif; ?>
			</div>
			<div class="gf-bd-edit">
				<?php // Plain text type on purpose: the server checks the value, so the browser never blocks the save silently. ?>
				<input type="text" name="<?php echo esc_attr( $gimmefive_pid_row[0] ); ?>" value="<?php echo esc_attr( $gimmefive_pid_row[2] ); ?>" placeholder="<?php echo esc_attr( $gimmefive_pid_row[5] ); ?>" aria-label="<?php echo esc_attr( $gimmefive_pid_row[1] ); ?>" autocomplete="off" />
				<button type="submit" class="button button-primary button-small"><?php esc_html_e( 'Save', 'gimmefive' ); ?></button>
				<button type="button" class="button button-small" data-gf-bd-cancel><?php esc_html_e( 'Cancel', 'gimmefive' ); ?></button>
			</div>
			<div class="gf-bd-actions">
				<?php if ( '' !== $gimmefive_pid_row[3] ) : ?>
					<?php // Copy button: copies the value shown on this row. ?>
					<button type="button" class="gf-copy-btn" data-gf-copy="<?php echo esc_attr( $gimmefive_pid_row[3] ); ?>" title="<?php echo esc_attr( sprintf( /* translators: %s: field name */ __( 'Copy %s', 'gimmefive' ), $gimmefive_pid_row[1] ) ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: field name */ __( 'Copy %s', 'gimmefive' ), $gimmefive_pid_row[1] ) ); ?>"><?php echo $gimmefive_pid_copy_svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed markup. ?></button>
				<?php endif; ?>
				<?php // Pen button: opens this row for editing. ?>
				<button type="button" class="gf-bd-pen" data-gf-bd-edit title="<?php echo esc_attr( sprintf( /* translators: %s: field name */ __( 'Edit %s', 'gimmefive' ), $gimmefive_pid_row[1] ) ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: field name */ __( 'Edit %s', 'gimmefive' ), $gimmefive_pid_row[1] ) ); ?>"><?php echo $gimmefive_pid_pen_svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed markup. ?></button>
			</div>
		</div>
	<?php endforeach; ?>
</form>
<?php else : ?>
<?php // Save form: all four details are checked and saved together by handle_save_business_details(). ?>
<form class="gf-business-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
	<?php wp_nonce_field( 'gimmefive_save_business_details' ); ?>
	<input type="hidden" name="action" value="gimmefive_save_business_details" />

	<?php // Business name: needed for the "Connected" state when no sync fills it in. ?>
	<p>
		<label for="gf-place-name"><?php esc_html_e( 'Business name', 'gimmefive' ); ?></label>
		<input id="gf-place-name" name="place_name" type="text" class="regular-text" value="<?php echo esc_attr( $gimmefive_pid_name ); ?>" />
	</p>
	<p>
		<label for="gf-place-id"><?php esc_html_e( 'Google Place ID', 'gimmefive' ); ?></label>
		<input id="gf-place-id" name="place_id" type="text" class="regular-text" value="<?php echo esc_attr( $gimmefive_pid_place_id ); ?>" placeholder="ChIJ..." />
	</p>
	<p>
		<label for="gf-maps-uri"><?php esc_html_e( 'Google Maps link', 'gimmefive' ); ?></label>
		<input id="gf-maps-uri" name="google_maps_uri" type="url" class="large-text" value="<?php echo esc_attr( $gimmefive_pid_maps ); ?>" placeholder="https://www.google.com/maps/..." />
		<span class="description"><?php esc_html_e( 'Left empty, it is filled from the Place ID when you save.', 'gimmefive' ); ?></span>
	</p>
	<p>
		<label for="gf-review-link"><?php esc_html_e( 'Review link', 'gimmefive' ); ?></label>
		<input id="gf-review-link" name="review_link" type="url" class="large-text" value="<?php echo esc_attr( $gimmefive_pid_review ); ?>" placeholder="https://g.page/r/.../review" />
		<span class="description"><?php esc_html_e( 'Optional when you have a Place ID: the review link is then built from it.', 'gimmefive' ); ?></span>
	</p>
	<p>
		<label for="gf-place-address"><?php esc_html_e( 'Address', 'gimmefive' ); ?></label>
		<input id="gf-place-address" name="place_address" type="text" class="large-text" value="<?php echo esc_attr( $gimmefive_pid_address ); ?>" />
	</p>
	<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Save business details', 'gimmefive' ); ?></button></p>
</form>
<?php endif; ?>

<?php // Clear form: shown only when a Place ID is saved, with a confirm before it clears. ?>
<?php if ( '' !== $gimmefive_pid_place_id ) : ?>
	<form class="gf-form-inline" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('<?php echo esc_js( __( 'Remove the saved Place ID?', 'gimmefive' ) ); ?>');">
		<?php wp_nonce_field( 'gimmefive_clear_place_id' ); ?>
		<input type="hidden" name="action" value="gimmefive_clear_place_id" />
		<button type="submit" class="button"><?php esc_html_e( 'Clear Place ID', 'gimmefive' ); ?></button>
	</form>
<?php endif; ?>

<p class="description">
	<?php esc_html_e( 'Starts with ChIJ. Do not use the 0x... number from a Maps link.', 'gimmefive' ); ?>
	<a href="<?php echo esc_url( $gimmefive_pid_finder ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Find my Place ID', 'gimmefive' ); ?></a>
</p>

<?php // Red note: the saved value is the internal hex id, not a Place ID. ?>
<?php if ( $gimmefive_pid_is_hex ) : ?>
	<p class="description"><span class="gf-pill gf-pill-danger"><?php esc_html_e( "This saved value is Google's internal ID, not a Place ID. Clear it and paste the ChIJ one.", 'gimmefive' ); ?></span></p>
<?php endif; ?>
