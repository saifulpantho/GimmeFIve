<?php
/**
 * Slim setup progress strip shown above the tab panel while setup is unfinished.
 *
 * @package GimmeFive
 */

defined( 'ABSPATH' ) || exit;

// Read the setup steps through a guard so an older build cannot cause a fatal error.
$gf_prog_steps = method_exists( 'GimmeFive_Admin', 'get_setup_steps' ) ? GimmeFive_Admin::get_setup_steps() : array();

// Count the finished steps; that count is also how far the bar is filled.
$gf_prog_done = 0;
foreach ( $gf_prog_steps as $gf_prog_step ) {
	if ( ! empty( $gf_prog_step['done'] ) ) {
		++$gf_prog_done;
	}
}

$gf_prog_total = count( $gf_prog_steps );

// Bar width as a whole number of percent; with no steps nothing is done yet.
$gf_prog_percent = $gf_prog_total > 0 ? (int) round( ( $gf_prog_done / $gf_prog_total ) * 100 ) : 0;

// The one-prompt-for-everything text, empty on older builds without the helper.
$gf_prog_prompt = method_exists( 'GimmeFive_Admin', 'get_full_setup_prompt' ) ? GimmeFive_Admin::get_full_setup_prompt() : '';
?>
<div class="gf-progress">
	<div class="gf-progress-head">
		<p>
			<?php
			echo esc_html(
				sprintf(
					/* translators: 1: number of finished setup steps, 2: total number of setup steps. */
					__( 'Setup: %1$d of %2$d done', 'gimmefive' ),
					$gf_prog_done,
					$gf_prog_total
				)
			);
			?>
		</p>

		<?php // Bar made of plain divs so the css worker can style it without a plugin script. ?>
		<div class="gf-progress-bar" role="progressbar" aria-valuenow="<?php echo esc_attr( (string) $gf_prog_done ); ?>" aria-valuemin="0" aria-valuemax="<?php echo esc_attr( (string) $gf_prog_total ); ?>">
			<div class="gf-progress-fill" style="width: <?php echo absint( $gf_prog_percent ); ?>%"></div>
		</div>

		<details>
			<summary><?php esc_html_e( 'See the steps', 'gimmefive' ); ?></summary>
			<div class="gf-progress-steps">
				<?php // One row per step: state pill, step title, and a link straight to its tab. ?>
				<ol>
					<?php foreach ( $gf_prog_steps as $gf_prog_step ) : ?>
						<?php
						$gf_prog_is_done = ! empty( $gf_prog_step['done'] );
						$gf_prog_url     = add_query_arg(
							array(
								'page' => GimmeFive_Admin::MENU_SLUG,
								'tab'  => (string) ( $gf_prog_step['tab'] ?? '' ),
							),
							admin_url( 'admin.php' )
						);
						?>
						<li>
							<span class="gf-pill <?php echo esc_attr( $gf_prog_is_done ? 'gf-pill-success' : 'gf-pill-muted' ); ?>">
								<?php echo $gf_prog_is_done ? esc_html__( 'Done', 'gimmefive' ) : esc_html__( 'To do', 'gimmefive' ); ?>
							</span>
							<?php echo esc_html( (string) ( $gf_prog_step['title'] ?? '' ) ); ?>
							<a href="<?php echo esc_url( $gf_prog_url ); ?>"><?php esc_html_e( 'Open', 'gimmefive' ); ?></a>
						</li>
					<?php endforeach; ?>
				</ol>

				<?php // One prompt that lets Brownie walk through every missing step. ?>
				<div class="gf-mt">
					<h3><?php esc_html_e( 'Do everything with Brownie', 'gimmefive' ); ?></h3>
					<label class="screen-reader-text" for="gf-progress-full-prompt"><?php esc_html_e( 'Full setup prompt for Brownie', 'gimmefive' ); ?></label>
					<textarea id="gf-progress-full-prompt" class="gf-prompt-box" rows="5" readonly="readonly"><?php echo esc_textarea( $gf_prog_prompt ); ?></textarea>
					<p>
						<button type="button" class="button gf-copy-btn" data-copy-target="gf-progress-full-prompt"><?php esc_html_e( 'Copy the full setup prompt', 'gimmefive' ); ?></button>
					</p>
					<p class="description"><?php esc_html_e( 'Brownie shows what it found and asks before it saves anything.', 'gimmefive' ); ?></p>
				</div>
			</div>
		</details>

		<?php // Hides the strip for this site until setup is finished. ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="gf-form-inline">
			<?php wp_nonce_field( 'gimmefive_dismiss_setup' ); ?>
			<input type="hidden" name="action" value="gimmefive_dismiss_setup" />
			<button type="submit" class="button-link"><?php esc_html_e( 'Hide setup help', 'gimmefive' ); ?></button>
		</form>
	</div>
</div>
