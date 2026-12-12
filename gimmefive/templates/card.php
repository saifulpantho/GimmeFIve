<?php
/**
 * Review card template.
 *
 * To change the card's HTML, copy this file to yourtheme/gimmefive/card.php (child theme first) and edit the copy.
 * Every value is in the $gf array and the *_html values are already escaped. See docs/design-reference.md for the full list.
 *
 * @package GimmeFive
 *
 * @var array<string, mixed> $gf Prepared card values.
 */

defined( 'ABSPATH' ) || exit;
?>
<?php // Pinned reviews get gf-card-pinned so a design can mark them. ?>
<article class="<?php echo esc_attr( $gf['card_class'] ); ?>">
	<header class="gf-card-head">
		<div class="gf-author-wrap">
			<?php // Photo or first-letter circle, when avatars are switched on. ?>
			<?php if ( $gf['show_avatar'] ) : ?>
				<?php echo $gf['avatar_html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<?php endif; ?>
			<div>
				<div class="gf-author-name"><?php echo esc_html( $gf['author'] ); ?></div>
				<?php // The date line is a ready <time> element, or empty when dates are hidden. ?>
				<?php echo $gf['date_html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			</div>
		</div>
		<?php // Small Google "G" that marks a real Google review. ?>
		<?php echo $gf['badge_html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	</header>

	<?php // The review's own stars. ?>
	<div class="gf-card-rating">
		<?php echo $gf['stars_html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	</div>

	<?php // Review text: a short version with Read more when it is long, otherwise the whole text. ?>
	<?php if ( '' !== $gf['text'] ) : ?>
		<div class="gf-card-body">
			<?php if ( $gf['is_long'] ) : ?>
				<p class="gf-review-text gf-text-short"><?php echo $gf['short_html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></p>
				<p class="gf-review-text gf-text-full" id="<?php echo esc_attr( $gf['full_id'] ); ?>" hidden><?php echo $gf['text_html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></p>
				<button type="button" class="gf-read-more" aria-expanded="false" aria-controls="<?php echo esc_attr( $gf['full_id'] ); ?>" data-more="<?php esc_attr_e( 'Read more', 'gimmefive' ); ?>" data-less="<?php esc_attr_e( 'Show less', 'gimmefive' ); ?>">
					<?php esc_html_e( 'Read more', 'gimmefive' ); ?>
				</button>
			<?php else : ?>
				<p class="gf-review-text"><?php echo $gf['text_html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></p>
			<?php endif; ?>
		</div>
	<?php endif; ?>

	<?php // The owner's reply, when there is one. ?>
	<?php if ( '' !== $gf['reply'] ) : ?>
		<div class="gf-owner-reply">
			<div class="gf-owner-reply-label"><?php esc_html_e( 'Response from the owner', 'gimmefive' ); ?></div>
			<p><?php echo $gf['reply_html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></p>
		</div>
	<?php endif; ?>
</article>
