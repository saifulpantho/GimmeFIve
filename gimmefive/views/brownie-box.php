<?php
/**
 * Small per-tab "Let Brownie do this" box, included by a tab view.
 *
 * @var string $gimmefive_brownie_key Set by the including view to business, reviews, design, share or alerts.
 * @package GimmeFive
 */

defined( 'ABSPATH' ) || exit;

// The including view must say which setup step this box belongs to.
if ( ! isset( $gimmefive_brownie_key ) || '' === (string) $gimmefive_brownie_key ) {
	return;
}

// Older builds without the helper show nothing instead of breaking the tab.
if ( ! method_exists( 'GimmeFive_Admin', 'get_brownie_box' ) ) {
	return;
}

$gimmefive_bb_key = sanitize_key( (string) $gimmefive_brownie_key );
$gimmefive_bb     = GimmeFive_Admin::get_brownie_box( $gimmefive_bb_key );

// An unknown key comes back with empty text, so there is nothing to render.
if ( '' === (string) ( $gimmefive_bb['title'] ?? '' ) ) {
	return;
}

$gimmefive_bb_prompt_id = 'gf-brownie-prompt-' . $gimmefive_bb_key;
$gimmefive_bb_done      = ! empty( $gimmefive_bb['done'] );
?>
<?php // Closed by default; admin.js opens it when its id matches the page hash. ?>
<details class="gf-section gf-brownie-box" id="gf-section-brownie-<?php echo esc_attr( $gimmefive_bb_key ); ?>">
	<summary class="gf-section-title">
		<span class="gf-section-name"><?php echo esc_html( (string) $gimmefive_bb['title'] ); ?></span>
		<span class="gf-section-hint"><?php esc_html_e( 'Let Brownie do this for you', 'gimmefive' ); ?></span>
		<?php if ( $gimmefive_bb_done ) : ?>
			<span class="gf-pill gf-pill-success"><?php esc_html_e( 'Done', 'gimmefive' ); ?></span>
		<?php endif; ?>
	</summary>
	<div class="gf-section-body">
		<p class="description"><?php echo esc_html( (string) ( $gimmefive_bb['intro'] ?? '' ) ); ?></p>

		<label class="screen-reader-text" for="<?php echo esc_attr( $gimmefive_bb_prompt_id ); ?>"><?php esc_html_e( 'Brownie prompt for this step', 'gimmefive' ); ?></label>
		<?php // Read-only prompt for this one step; the copy button below targets its id. ?>
		<textarea id="<?php echo esc_attr( $gimmefive_bb_prompt_id ); ?>" class="gf-prompt-box" rows="5" readonly="readonly"><?php echo esc_textarea( (string) ( $gimmefive_bb['prompt'] ?? '' ) ); ?></textarea>

		<div class="gf-actions-row">
			<button type="button" class="button button-primary gf-copy-btn" data-copy-target="<?php echo esc_attr( $gimmefive_bb_prompt_id ); ?>"><?php esc_html_e( 'Copy prompt for Brownie', 'gimmefive' ); ?></button>
			<?php if ( class_exists( 'Brownie_Registry' ) ) : ?>
				<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=brownie-tools' ) ); ?>"><?php esc_html_e( 'Open Brownie', 'gimmefive' ); ?></a>
			<?php else : ?>
				<a class="button" href="https://github.com/Saifulpantho/brownie" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Get Brownie', 'gimmefive' ); ?></a>
			<?php endif; ?>
		</div>
	</div>
</details>
