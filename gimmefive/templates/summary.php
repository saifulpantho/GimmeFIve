<?php
/**
 * Summary bar template (the line above grid, list and carousel widgets), with the optional rating breakdown under it.
 *
 * To change it, copy this file to yourtheme/gimmefive/summary.php (child theme first) and edit the copy.
 * Every value is in the $gf array and the *_html values are already escaped. See docs/design-reference.md for the full list.
 *
 * @package GimmeFive
 *
 * @var array<string, mixed> $gf Prepared summary values.
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="gf-summary-bar">
	<div class="gf-summary-left">
		<?php echo $gf['google_icon_html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		<?php // The score and stars show only when at least one review is counted. ?>
		<?php if ( $gf['has_reviews'] ) : ?>
			<span class="gf-summary-score"><?php echo esc_html( $gf['score_text'] ); ?></span>
			<?php // The stars fill to the exact average, so 4.6 shows four full stars and most of the fifth. ?>
			<?php echo $gf['stars_html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<span class="gf-summary-total"><?php echo esc_html( $gf['total_text'] ); ?></span>
		<?php endif; ?>
	</div>
	<?php // Button that opens Google's review form. ?>
	<?php if ( '' !== $gf['write_url'] ) : ?>
		<a class="gf-cta-btn" href="<?php echo esc_url( $gf['write_url'] ); ?>" target="_blank" rel="noopener noreferrer">
			<?php esc_html_e( 'Leave a Review', 'gimmefive' ); ?>
		</a>
	<?php endif; ?>
</div>
<?php // Rating breakdown: one row per star level with a bar and a percentage (only when switched on). ?>
<?php if ( ! empty( $gf['breakdown'] ) ) : ?>
	<div class="gf-breakdown">
		<ul class="gf-breakdown-list" aria-label="<?php esc_attr_e( 'Rating breakdown', 'gimmefive' ); ?>">
			<?php foreach ( $gf['breakdown'] as $gimmefive_row ) : ?>
				<li class="gf-breakdown-row" data-stars="<?php echo esc_attr( (string) $gimmefive_row['stars'] ); ?>">
					<span class="gf-breakdown-label"><?php echo esc_html( $gimmefive_row['label'] ); ?></span>
					<?php // Bare markup uses a native meter, which shows the bar without any CSS. ?>
					<?php if ( $gf['bare'] ) : ?>
						<meter class="gf-breakdown-meter" min="0" max="100" value="<?php echo esc_attr( (string) $gimmefive_row['percent'] ); ?>"><?php echo esc_html( $gimmefive_row['percent_text'] ); ?></meter>
					<?php else : ?>
						<span class="gf-breakdown-bar" aria-hidden="true"><span class="gf-breakdown-fill" style="width:<?php echo esc_attr( (string) $gimmefive_row['percent'] ); ?>%"></span></span>
					<?php endif; ?>
					<span class="gf-breakdown-pct"><?php echo esc_html( $gimmefive_row['percent_text'] ); ?></span>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php // Says how many reviews the bars are based on when that is fewer than Google's total. ?>
		<?php if ( '' !== $gf['breakdown_note'] ) : ?>
			<p class="gf-breakdown-note"><?php echo esc_html( $gf['breakdown_note'] ); ?></p>
		<?php endif; ?>
	</div>
<?php endif; ?>
