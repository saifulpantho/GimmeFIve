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
	<?php // First line: the review's own stars on the left, the Google "G" on the right. ?>
	<header class="gf-card-head">
		<div class="gf-card-rating">
			<?php echo $gf['stars_html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		</div>
		<?php // The "G" links to the review on Google (empty when the review has no link). ?>
		<?php echo $gf['badge_html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	</header>

	<?php // Review text: a short version when it is long. Read more opens the full text and the owner's reply together. ?>
	<?php if ( '' !== $gf['text'] || $gf['has_more'] ) : ?>
		<div class="gf-card-body">
			<?php if ( $gf['is_long'] ) : ?>
				<p class="gf-review-text gf-text-short"><?php echo $gf['short_html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></p>
				<p class="gf-review-text gf-text-full" id="<?php echo esc_attr( $gf['full_id'] ); ?>" hidden><?php echo $gf['text_html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></p>
			<?php elseif ( '' !== $gf['text'] ) : ?>
				<p class="gf-review-text"><?php echo $gf['text_html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></p>
			<?php endif; ?>
			<?php if ( $gf['has_more'] ) : ?>
				<button type="button" class="gf-read-more" aria-expanded="false" aria-controls="<?php echo esc_attr( $gf['more_ids'] ); ?>" data-more="<?php esc_attr_e( 'Read more', 'gimmefive' ); ?>" data-less="<?php esc_attr_e( 'Show less', 'gimmefive' ); ?>">
					<?php esc_html_e( 'Read more', 'gimmefive' ); ?>
				</button>
			<?php endif; ?>
		</div>
	<?php endif; ?>

	<?php // Who wrote it: photo, name and date, right under the review. ?>
	<footer class="gf-card-foot">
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
	</footer>

	<?php // The owner's reply, when there is one; it comes last because it answers the reviewer. It stays closed until Read more is clicked. ?>
	<?php if ( '' !== $gf['reply'] ) : ?>
		<div class="gf-owner-reply"<?php if ( $gf['reply_folded'] ) : ?> id="<?php echo esc_attr( $gf['reply_id'] ); ?>" data-gf-fold="1" hidden<?php endif; ?>>
			<div class="gf-owner-reply-label"><?php esc_html_e( 'Response from the owner', 'gimmefive' ); ?></div>
			<p><?php echo $gf['reply_html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></p>
		</div>
	<?php endif; ?>
</article>
