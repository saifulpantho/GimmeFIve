<?php
/**
 * Place ID form partial (v1.5.0): the Save and Clear forms for the Google Place ID.
 *
 * Included from exactly one place per page: connect-panel.php, or the "Fix or change your business"
 * section when the business is already connected. Variables are prefixed with gf_pid_ so including
 * this file never overwrites the caller's variables.
 *
 * @package GimmeFive
 */

defined( 'ABSPATH' ) || exit;

// The saved Place ID and whether it is Google's internal 0x...:0x... id instead of a real one.
$gf_pid_conn     = GimmeFive_Options::get_group( GimmeFive_Options::OPT_CONNECTION );
$gf_pid_place_id = trim( (string) ( $gf_pid_conn['place_id'] ?? '' ) );
$gf_pid_is_hex   = 1 === preg_match( '/^0x[0-9a-f]+:0x[0-9a-f]+$/i', $gf_pid_place_id );

// The official Place ID Finder link; the constant arrives with the v1.5.0 logic build.
$gf_pid_finder = defined( 'GimmeFive_Admin::PLACE_ID_FINDER_URL' ) ? GimmeFive_Admin::PLACE_ID_FINDER_URL : 'https://geo-devrel-javascript-samples.web.app/samples/places-placeid-finder/app/dist/';
?>
<div class="gf-form-inline">
	<?php // Save form: the typed Place ID is validated and saved by the logic worker. ?>
	<form class="gf-form-inline" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<?php wp_nonce_field( 'gimmefive_save_place_id' ); ?>
		<input type="hidden" name="action" value="gimmefive_save_place_id" />
		<label for="gf-place-id"><?php esc_html_e( 'Google Place ID', 'gimmefive' ); ?></label>
		<input id="gf-place-id" name="place_id" type="text" class="regular-text" value="<?php echo esc_attr( $gf_pid_place_id ); ?>" placeholder="ChIJ..." />
		<button type="submit" class="button button-primary"><?php esc_html_e( 'Save Place ID', 'gimmefive' ); ?></button>
	</form>

	<?php // Clear form: shown only when something is saved, with a confirm before it clears. ?>
	<?php if ( '' !== $gf_pid_place_id ) : ?>
		<form class="gf-form-inline" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('<?php echo esc_js( __( 'Remove the saved Place ID?', 'gimmefive' ) ); ?>');">
			<?php wp_nonce_field( 'gimmefive_clear_place_id' ); ?>
			<input type="hidden" name="action" value="gimmefive_clear_place_id" />
			<button type="submit" class="button"><?php esc_html_e( 'Clear Place ID', 'gimmefive' ); ?></button>
		</form>
	<?php endif; ?>
</div>

<p class="description">
	<?php esc_html_e( 'Starts with ChIJ. Do not use the 0x... number from a Maps link.', 'gimmefive' ); ?>
	<a href="<?php echo esc_url( $gf_pid_finder ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Find my Place ID', 'gimmefive' ); ?></a>
</p>

<?php // Red note: the saved value is the internal hex id, not a Place ID. ?>
<?php if ( $gf_pid_is_hex ) : ?>
	<p class="description"><span class="gf-pill gf-pill-danger"><?php esc_html_e( "This saved value is Google's internal ID, not a Place ID. Clear it and paste the ChIJ one.", 'gimmefive' ); ?></span></p>
<?php endif; ?>
