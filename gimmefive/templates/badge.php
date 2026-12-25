<?php
/**
 * Compact rating badge template (layout="badge").
 *
 * To change it, copy this file to yourtheme/gimmefive/badge.php (child theme first) and edit the copy.
 * Every value is in the $gf array and the *_html values are already escaped. See docs/design-reference.md for the full list.
 *
 * @package GimmeFive
 *
 * @var array<string, mixed> $gf Prepared badge values.
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="<?php echo esc_attr( $gf['wrap_class'] ); ?>"<?php echo $gf['style_attr']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
	<div class="gf-badge-card">
		<div class="gf-badge-brand">
			<?php echo $gf['google_icon_html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<div>
				<div class="gf-badge-title"><?php esc_html_e( 'Google Rating', 'gimmefive' ); ?></div>
				<div class="gf-badge-metrics">
					<?php // With no reviews counted yet, say so instead of showing a score. ?>
					<?php if ( ! $gf['has_reviews'] ) : ?>
						<span class="gf-badge-count"><?php esc_html_e( 'No reviews yet', 'gimmefive' ); ?></span>
					<?php else : ?>
						<strong><?php echo esc_html( $gf['score_text'] ); ?></strong>
						<?php echo $gf['stars_html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<span class="gf-badge-count"><?php echo esc_html( $gf['count_text'] ); ?></span>
					<?php endif; ?>
				</div>
				<?php // "View on Google Maps" link, right below the stars (empty when it is switched off). ?>
				<?php echo $gf['credit_html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			</div>
		</div>
		<?php // Button to the Google listing (or the review form when no listing link is saved). ?>
		<?php if ( '' !== $gf['link_url'] ) : ?>
			<a class="gf-cta-btn" href="<?php echo esc_url( $gf['link_url'] ); ?>" target="_blank" rel="noopener noreferrer">
				<?php esc_html_e( 'Review Us', 'gimmefive' ); ?>
			</a>
		<?php endif; ?>
	</div>
</div>
