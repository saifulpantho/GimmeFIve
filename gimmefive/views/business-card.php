<?php
/**
 * Business card partial (v1.5.0): what Google knows about this business, shown on the Business tab.
 *
 * Included with no arguments by tab-connection.php; reads the options itself.
 * Variables are prefixed with gf_card_ so including this file never overwrites the caller's $gimmefive_summary/$gimmefive_conn.
 *
 * @package GimmeFive
 */

defined( 'ABSPATH' ) || exit;

// Business connection state; an older build without the helper falls back to "none".
$gimmefive_card_status = array(
	'state'   => 'none',
	'missing' => array(),
	'message' => '',
);
if ( method_exists( 'GimmeFive_Options', 'business_status' ) ) {
	$gimmefive_card_status_raw = GimmeFive_Options::business_status();
	if ( is_array( $gimmefive_card_status_raw ) && isset( $gimmefive_card_status_raw['state'] ) ) {
		$gimmefive_card_status = array(
			'state'   => (string) $gimmefive_card_status_raw['state'],
			'missing' => ( isset( $gimmefive_card_status_raw['missing'] ) && is_array( $gimmefive_card_status_raw['missing'] ) ) ? $gimmefive_card_status_raw['missing'] : array(),
			'message' => isset( $gimmefive_card_status_raw['message'] ) ? (string) $gimmefive_card_status_raw['message'] : '',
		);
	}
}
$gimmefive_card_state = $gimmefive_card_status['state'];

// Nothing is saved yet: the connect panel is the whole story, so draw no card at all.
if ( 'none' === $gimmefive_card_state ) {
	return;
}

// Read the saved summary group (always exists in the options defaults).
$gimmefive_card_summary = GimmeFive_Options::get_group( GimmeFive_Options::OPT_SUMMARY );

// Count the reviews stored on this site; guarded so an older repository build cannot fatal here.
$gimmefive_card_stored = method_exists( 'GimmeFive_Repository', 'get_stored_count' ) ? (int) GimmeFive_Repository::get_stored_count( false ) : 0;

// Best Google review link; guarded because this helper arrived in v1.4.1.
$gimmefive_card_write_url = method_exists( 'GimmeFive_Options', 'get_google_write_review_url' ) ? (string) GimmeFive_Options::get_google_write_review_url() : '';

// Plain values for the card, ready to print as text.
$gimmefive_card_name     = trim( (string) ( $gimmefive_card_summary['place_name'] ?? '' ) );
$gimmefive_card_name     = '' !== $gimmefive_card_name ? $gimmefive_card_name : __( 'Your business', 'gimmefive' );
$gimmefive_card_address  = trim( (string) ( $gimmefive_card_summary['place_address'] ?? '' ) );
$gimmefive_card_maps_uri = trim( (string) ( $gimmefive_card_summary['google_maps_uri'] ?? '' ) );
$gimmefive_card_avg      = (float) ( $gimmefive_card_summary['google_avg_rating'] ?? 0 );
$gimmefive_card_total    = absint( $gimmefive_card_summary['google_total_count'] ?? 0 );
?>
<div class="gf-card-box gf-business-card">
	<?php // Card header: business name, the state pill (green only when connected) and the fix link. ?>
	<div class="gf-business-head">
		<h2><?php echo esc_html( $gimmefive_card_name ); ?></h2>
		<?php if ( 'connected' === $gimmefive_card_state ) : ?>
			<span class="gf-pill gf-pill-success"><?php esc_html_e( 'Connected', 'gimmefive' ); ?></span>
		<?php elseif ( 'wrong_id' === $gimmefive_card_state ) : ?>
			<span class="gf-pill gf-pill-danger"><?php esc_html_e( 'Wrong ID', 'gimmefive' ); ?></span>
		<?php else : ?>
			<span class="gf-pill gf-pill-warning"><?php esc_html_e( 'Partly connected', 'gimmefive' ); ?></span>
		<?php endif; ?>
		<a href="#gf-section-fix"><?php esc_html_e( 'Change business', 'gimmefive' ); ?></a>
	</div>

	<?php // Partial state: name exactly what is still missing. ?>
	<?php if ( 'partial' === $gimmefive_card_state && ! empty( $gimmefive_card_status['missing'] ) ) : ?>
		<p class="description">
			<?php
			/* translators: %s: comma-separated list of the business details that are still missing. */
			echo esc_html( sprintf( __( 'Missing: %s', 'gimmefive' ), implode( ', ', array_map( 'strval', $gimmefive_card_status['missing'] ) ) ) );
			?>
		</p>
	<?php endif; ?>

	<?php // Wrong-ID state: explain that the saved 0x... value is not a Place ID. ?>
	<?php if ( 'wrong_id' === $gimmefive_card_state && '' !== $gimmefive_card_status['message'] ) : ?>
		<p class="description"><?php echo esc_html( $gimmefive_card_status['message'] ); ?></p>
	<?php endif; ?>

	<?php if ( '' !== $gimmefive_card_address ) : ?>
		<p class="description"><?php echo esc_html( $gimmefive_card_address ); ?></p>
	<?php endif; ?>

	<?php // Three numbers: Google rating, Google review count, reviews stored on this site. ?>
	<div class="gf-business-stats">
		<div>
			<?php if ( $gimmefive_card_avg > 0 ) : ?>
				<strong><?php echo esc_html( number_format( $gimmefive_card_avg, 1 ) ); ?><span aria-hidden="true"> &#9733;</span></strong>
				<span class="screen-reader-text"><?php esc_html_e( 'stars out of 5', 'gimmefive' ); ?></span>
			<?php else : ?>
				<strong><?php echo esc_html( '-' ); ?></strong>
			<?php endif; ?>
			<span class="description"><?php esc_html_e( 'Google rating', 'gimmefive' ); ?></span>
		</div>
		<div>
			<strong><?php echo $gimmefive_card_total > 0 ? esc_html( number_format_i18n( $gimmefive_card_total ) ) : esc_html( '-' ); ?></strong>
			<span class="description"><?php esc_html_e( 'Google reviews', 'gimmefive' ); ?></span>
		</div>
		<div>
			<strong><?php echo esc_html( number_format_i18n( $gimmefive_card_stored ) ); ?></strong>
			<span class="description"><?php esc_html_e( 'Stored on this site', 'gimmefive' ); ?></span>
		</div>
	</div>

	<?php // Links row: the Google Maps page and the review link, or what is still missing. ?>
	<div class="gf-business-links">
		<?php if ( '' !== $gimmefive_card_maps_uri ) : ?>
			<a href="<?php echo esc_url( $gimmefive_card_maps_uri ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open on Google Maps', 'gimmefive' ); ?></a>
		<?php endif; ?>
		<span>
			<?php esc_html_e( 'Review link', 'gimmefive' ); ?>
			<?php if ( '' !== $gimmefive_card_write_url ) : ?>
				<span class="gf-pill gf-pill-success"><?php esc_html_e( 'Ready', 'gimmefive' ); ?></span>
				<a href="<?php echo esc_url( $gimmefive_card_write_url ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $gimmefive_card_write_url ); ?></a>
			<?php else : ?>
				<span class="gf-pill gf-pill-muted"><?php esc_html_e( 'Missing: add your Place ID (starts with ChIJ) or review link through Brownie', 'gimmefive' ); ?></span>
			<?php endif; ?>
		</span>
	</div>
</div>
