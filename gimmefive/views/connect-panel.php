<?php
/**
 * Connect panel partial (v1.5.0): the two ways to connect the business, shown until it is connected.
 *
 * Included by tab-connection.php; variables are prefixed with gf_cp_ so including this file never
 * overwrites the caller's variables.
 *
 * @package GimmeFive
 */

defined( 'ABSPATH' ) || exit;

// Brownie state: active when the companion plugin is loaded, ready when this plugin is approved there.
$gimmefive_cp_brownie_active = class_exists( 'Brownie_Registry' );
$gimmefive_cp_brownie_ready  = $gimmefive_cp_brownie_active && method_exists( 'Brownie_Registry', 'is_extension_approved' ) && Brownie_Registry::is_extension_approved( plugin_basename( GIMMEFIVE_PLUGIN_FILE ) );

// Ready-made prompt for the business step, when the v1.5.0 helper exists.
$gimmefive_cp_prompt = '';
if ( method_exists( 'GimmeFive_Admin', 'get_brownie_box' ) ) {
	$gimmefive_cp_box    = GimmeFive_Admin::get_brownie_box( 'business' );
	$gimmefive_cp_prompt = isset( $gimmefive_cp_box['prompt'] ) ? (string) $gimmefive_cp_box['prompt'] : '';
}

// The official Place ID Finder link; the constant arrives with the v1.5.0 logic build.
$gimmefive_cp_finder = defined( 'GimmeFive_Admin::PLACE_ID_FINDER_URL' ) ? GimmeFive_Admin::PLACE_ID_FINDER_URL : 'https://geo-devrel-javascript-samples.web.app/samples/places-placeid-finder/app/dist/';
?>
<div class="gf-card-box gf-connect-panel">
	<h2><?php esc_html_e( 'Connect your business', 'gimmefive' ); ?></h2>
	<p class="description"><?php esc_html_e( 'Pick one way. Nothing is saved until you confirm it.', 'gimmefive' ); ?></p>

	<div class="gf-connect-choices">
		<?php // Choice A: hand the work to Brownie, with or without the extension approved. ?>
		<div class="gf-connect-choice">
			<h3><?php esc_html_e( 'Do it with Brownie', 'gimmefive' ); ?></h3>
			<p><?php esc_html_e( 'Brownie finds your business on Google Maps, shows it to you and asks "Is this your business?" before it saves anything. No API key needed.', 'gimmefive' ); ?></p>

			<div class="gf-actions-row">
				<?php if ( ! $gimmefive_cp_brownie_active ) : ?>
					<a href="https://github.com/Saifulpantho/brownie" target="_blank" rel="noopener noreferrer" class="button button-secondary"><?php esc_html_e( 'Get Brownie on GitHub', 'gimmefive' ); ?></a>
				<?php elseif ( ! $gimmefive_cp_brownie_ready ) : ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=brownie-connect&tab=plugins' ) ); ?>" class="button button-primary"><?php esc_html_e( 'Approve in Brownie', 'gimmefive' ); ?></a>
				<?php else : ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=brownie-tools' ) ); ?>" class="button button-secondary"><?php esc_html_e( 'Open Brownie', 'gimmefive' ); ?></a>
				<?php endif; ?>
			</div>

			<?php // The prompt is always shown, so it can be copied even before Brownie is ready. ?>
			<textarea id="gf-brownie-prompt-business" class="gf-prompt-box" rows="5" readonly="readonly"><?php echo esc_textarea( $gimmefive_cp_prompt ); ?></textarea>
			<div class="gf-actions-row">
				<button type="button" class="button button-primary gf-copy-btn" data-copy-target="gf-brownie-prompt-business"><?php esc_html_e( 'Copy prompt for Brownie', 'gimmefive' ); ?></button>
			</div>
		</div>

		<?php // Choice B: do it by hand through Google's Place ID Finder and the Place ID forms. ?>
		<div class="gf-connect-choice">
			<h3><?php esc_html_e( 'Do it by hand', 'gimmefive' ); ?></h3>
			<ol>
				<li><a href="<?php echo esc_url( $gimmefive_cp_finder ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( "Open Google's Place ID Finder", 'gimmefive' ); ?></a></li>
				<li><?php esc_html_e( 'Search your business and pick the result with your street address', 'gimmefive' ); ?></li>
				<li><?php esc_html_e( 'Copy the ID that starts with ChIJ and paste it here', 'gimmefive' ); ?></li>
			</ol>
			<?php include __DIR__ . '/place-id-form.php'; ?>
		</div>
	</div>
</div>
