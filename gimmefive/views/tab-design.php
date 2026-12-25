<?php
/**
 * Tab 3: Frontend Design settings, Mobile Floating Controls, Live Preview, Shortcode Generator, and JSON-LD Schema.
 *
 * @package GimmeFive
 */

defined( 'ABSPATH' ) || exit;

$gimmefive_design = GimmeFive_Options::get_group( GimmeFive_Options::OPT_DESIGN );
// Shipped default colours (see GimmeFive_Options::default_map) used by the Reset buttons.
$gimmefive_color_defaults = array(
	'bg_color'      => '#ffffff',
	'card_bg_color' => '#f9fafb',
	'text_color'    => '#1f2937',
	'star_color'    => '#f59e0b',
	'accent_color'  => '#2563eb',
);
?>
<?php // Brownie box first on the tab: one short prompt box for this page. ?>
<?php $gimmefive_brownie_key = 'design'; include __DIR__ . '/brownie-box.php'; ?>

<div class="gf-grid-design">
	<div>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="gf-design-form">
			<?php wp_nonce_field( 'gimmefive_save_design' ); ?>
			<input type="hidden" name="action" value="gimmefive_save_design" />

			<?php // Main design section: open, because these are the settings most owners change. ?>
			<details class="gf-section" id="gf-section-layout" open>
				<summary class="gf-section-title">
					<span class="gf-section-name"><?php esc_html_e( 'Layout and colours', 'gimmefive' ); ?></span>
					<span class="gf-section-hint"><?php esc_html_e( 'How your review cards look on the website', 'gimmefive' ); ?></span>
				</summary>
				<div class="gf-section-body">
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="gf-def-layout"><?php esc_html_e( 'Default Layout', 'gimmefive' ); ?></label></th>
							<td>
								<select id="gf-def-layout" name="design[default_layout]" data-preview-prop="layout">
									<option value="grid" <?php selected( $gimmefive_design['default_layout'], 'grid' ); ?>><?php esc_html_e( 'Grid', 'gimmefive' ); ?></option>
									<option value="carousel" <?php selected( $gimmefive_design['default_layout'], 'carousel' ); ?>><?php esc_html_e( 'Pure-CSS Carousel', 'gimmefive' ); ?></option>
									<option value="list" <?php selected( $gimmefive_design['default_layout'], 'list' ); ?>><?php esc_html_e( 'List', 'gimmefive' ); ?></option>
									<option value="badge" <?php selected( $gimmefive_design['default_layout'], 'badge' ); ?>><?php esc_html_e( 'Compact Rating Badge', 'gimmefive' ); ?></option>
								</select>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="gf-def-cols"><?php esc_html_e( 'Columns', 'gimmefive' ); ?></label></th>
							<td>
								<select id="gf-def-cols" name="design[columns]" data-preview-prop="columns">
									<?php for ( $gimmefive_c = 1; $gimmefive_c <= 4; $gimmefive_c++ ) : ?>
										<option value="<?php echo esc_attr( (string) $gimmefive_c ); ?>" <?php selected( (int) $gimmefive_design['columns'], $gimmefive_c ); ?>><?php echo esc_html( (string) $gimmefive_c ); ?></option>
									<?php endfor; ?>
								</select>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="gf-def-theme"><?php esc_html_e( 'Theme', 'gimmefive' ); ?></label></th>
							<td>
								<select id="gf-def-theme" name="design[theme]" data-preview-prop="theme">
									<option value="light" <?php selected( $gimmefive_design['theme'], 'light' ); ?>><?php esc_html_e( 'Light', 'gimmefive' ); ?></option>
									<option value="dark" <?php selected( $gimmefive_design['theme'], 'dark' ); ?>><?php esc_html_e( 'Dark', 'gimmefive' ); ?></option>
									<?php // Auto follows each visitor's light or dark device setting. ?>
									<option value="auto" <?php selected( $gimmefive_design['theme'], 'auto' ); ?>><?php esc_html_e( 'Auto (follows the visitor\'s device)', 'gimmefive' ); ?></option>
								</select>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="gf-verified-mode"><?php esc_html_e( 'Verified Google badge', 'gimmefive' ); ?></label></th>
							<td>
								<select id="gf-verified-mode" name="design[verified_badge_mode]">
									<option value="flagged" <?php selected( $gimmefive_design['verified_badge_mode'] ?? 'flagged', 'flagged' ); ?>><?php esc_html_e( 'Show on every review that links to Google (recommended)', 'gimmefive' ); ?></option>
									<option value="hide" <?php selected( $gimmefive_design['verified_badge_mode'] ?? 'flagged', 'hide' ); ?>><?php esc_html_e( 'Hide the badge', 'gimmefive' ); ?></option>
								</select>
								<p class="description"><?php esc_html_e( 'Visitors can click the badge to see the review on Google. A review without a Google link shows no badge; the link is added when a sync finds that review on Google.', 'gimmefive' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="gf-date-display"><?php esc_html_e( 'Review dates', 'gimmefive' ); ?></label></th>
							<td>
								<select id="gf-date-display" name="design[date_display]">
									<option value="google" <?php selected( $gimmefive_design['date_display'] ?? 'google', 'google' ); ?>><?php esc_html_e( 'Like Google (2 months ago)', 'gimmefive' ); ?></option>
									<option value="exact" <?php selected( $gimmefive_design['date_display'] ?? 'google', 'exact' ); ?>><?php esc_html_e( 'Exact date', 'gimmefive' ); ?></option>
									<option value="hide" <?php selected( $gimmefive_design['date_display'] ?? 'google', 'hide' ); ?>><?php esc_html_e( 'Hide dates', 'gimmefive' ); ?></option>
								</select>
								<p class="description"><?php esc_html_e( 'Google does not show exact dates, so the default matches it. Dates that are only a guess are never shown as an exact date.', 'gimmefive' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Colors', 'gimmefive' ); ?></th>
							<td class="gf-color-row">
								<?php // Each colour sits in its own container so its Reset button finds that picker. ?>
								<div>
									<label><?php esc_html_e( 'Background', 'gimmefive' ); ?> <input type="color" name="design[bg_color]" value="<?php echo esc_attr( (string) $gimmefive_design['bg_color'] ); ?>" data-preview-var="--gf-bg" /></label>
									<code><?php echo esc_html( (string) $gimmefive_design['bg_color'] ); ?></code>
									<button type="button" class="button-link gf-color-reset" data-reset-color="<?php echo esc_attr( $gimmefive_color_defaults['bg_color'] ); ?>"><?php esc_html_e( 'Reset', 'gimmefive' ); ?></button>
								</div>
								<div>
									<label><?php esc_html_e( 'Card', 'gimmefive' ); ?> <input type="color" name="design[card_bg_color]" value="<?php echo esc_attr( (string) $gimmefive_design['card_bg_color'] ); ?>" data-preview-var="--gf-card-bg" /></label>
									<code><?php echo esc_html( (string) $gimmefive_design['card_bg_color'] ); ?></code>
									<button type="button" class="button-link gf-color-reset" data-reset-color="<?php echo esc_attr( $gimmefive_color_defaults['card_bg_color'] ); ?>"><?php esc_html_e( 'Reset', 'gimmefive' ); ?></button>
								</div>
								<div>
									<label><?php esc_html_e( 'Text', 'gimmefive' ); ?> <input type="color" name="design[text_color]" value="<?php echo esc_attr( (string) $gimmefive_design['text_color'] ); ?>" data-preview-var="--gf-text" /></label>
									<code><?php echo esc_html( (string) $gimmefive_design['text_color'] ); ?></code>
									<button type="button" class="button-link gf-color-reset" data-reset-color="<?php echo esc_attr( $gimmefive_color_defaults['text_color'] ); ?>"><?php esc_html_e( 'Reset', 'gimmefive' ); ?></button>
								</div>
								<div>
									<label><?php esc_html_e( 'Stars', 'gimmefive' ); ?> <input type="color" name="design[star_color]" value="<?php echo esc_attr( (string) $gimmefive_design['star_color'] ); ?>" data-preview-var="--gf-star" /></label>
									<code><?php echo esc_html( (string) $gimmefive_design['star_color'] ); ?></code>
									<button type="button" class="button-link gf-color-reset" data-reset-color="<?php echo esc_attr( $gimmefive_color_defaults['star_color'] ); ?>"><?php esc_html_e( 'Reset', 'gimmefive' ); ?></button>
								</div>
								<div>
									<label><?php esc_html_e( 'Accent', 'gimmefive' ); ?> <input type="color" name="design[accent_color]" value="<?php echo esc_attr( (string) $gimmefive_design['accent_color'] ); ?>" data-preview-var="--gf-accent" /></label>
									<code><?php echo esc_html( (string) $gimmefive_design['accent_color'] ); ?></code>
									<button type="button" class="button-link gf-color-reset" data-reset-color="<?php echo esc_attr( $gimmefive_color_defaults['accent_color'] ); ?>"><?php esc_html_e( 'Reset', 'gimmefive' ); ?></button>
								</div>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="gf-radius"><?php esc_html_e( 'Border Radius (px)', 'gimmefive' ); ?></label></th>
							<td><input id="gf-radius" type="number" min="0" max="32" name="design[border_radius]" value="<?php echo esc_attr( (string) $gimmefive_design['border_radius'] ); ?>" data-preview-var="--gf-radius" data-preview-unit="px" /></td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Card Options', 'gimmefive' ); ?></th>
							<td>
								<label class="gf-block-check">
									<input type="checkbox" name="design[card_shadow]" value="1" <?php checked( ! empty( $gimmefive_design['card_shadow'] ) ); ?> data-preview-toggle="shadow" />
									<?php esc_html_e( 'Enable card drop shadow', 'gimmefive' ); ?>
								</label>
								<label class="gf-block-check">
									<input type="checkbox" name="design[show_avatars]" value="1" <?php checked( ! empty( $gimmefive_design['show_avatars'] ) ); ?> />
									<?php esc_html_e( 'Show reviewer avatars', 'gimmefive' ); ?>
								</label>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="gf-excerpt"><?php esc_html_e( 'Shorten long reviews after (characters)', 'gimmefive' ); ?></label></th>
							<td>
								<input id="gf-excerpt" type="number" min="0" max="1000" name="design[excerpt_limit]" value="<?php echo esc_attr( (string) $gimmefive_design['excerpt_limit'] ); ?>" />
								<p class="description"><?php esc_html_e( 'Longer reviews show a "Read more" button, which also opens your reply. Set 0 to always show the full text and your reply.', 'gimmefive' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="gf-keywords"><?php esc_html_e( 'Review tags (keyword presets)', 'gimmefive' ); ?></label></th>
							<td>
								<input id="gf-keywords" type="text" class="large-text" name="design[keyword_presets]" value="<?php echo esc_attr( (string) $gimmefive_design['keyword_presets'] ); ?>" />
								<p class="description"><?php esc_html_e( 'Comma-separated words automatically tagged on incoming reviews for fast filtering.', 'gimmefive' ); ?></p>
							</td>
						</tr>
						<?php // Carousel dots: on by default; a widget can still turn them off. ?>
						<tr>
							<th scope="row"><?php esc_html_e( 'Carousel', 'gimmefive' ); ?></th>
							<td>
								<label class="gf-block-check">
									<input type="checkbox" name="design[carousel_dots]" value="1" <?php checked( ! empty( $gimmefive_design['carousel_dots'] ) ); ?> />
									<?php esc_html_e( 'Show dots and a "Reviews 1 to 3 of 12" counter under the cards', 'gimmefive' ); ?>
								</label>
							</td>
						</tr>
						<?php // Rating box alignment: how the score and the "Leave a Review" button sit in the box above the reviews. ?>
						<tr>
							<th scope="row"><label for="gf-bar-align"><?php esc_html_e( 'Rating box alignment', 'gimmefive' ); ?></label></th>
							<td>
								<select id="gf-bar-align" name="design[bar_align]" data-preview-prop="bar_align">
									<option value="split" <?php selected( $gimmefive_design['bar_align'] ?? 'split', 'split' ); ?>><?php esc_html_e( 'Text left, button right', 'gimmefive' ); ?></option>
									<option value="center" <?php selected( $gimmefive_design['bar_align'] ?? 'split', 'center' ); ?>><?php esc_html_e( 'All centered', 'gimmefive' ); ?></option>
								</select>
								<p class="description"><?php esc_html_e( 'The box above the reviews with the score, the stars and the "Leave a Review" button. A widget, block or shortcode can use its own choice.', 'gimmefive' ); ?></p>
							</td>
						</tr>
						<?php // "View on Google Maps" link under the reviews. The hidden field tells the save step that the box was on this form. ?>
						<tr>
							<th scope="row"><?php esc_html_e( 'Google Maps link', 'gimmefive' ); ?></th>
							<td>
								<label class="gf-block-check">
									<input type="hidden" name="design[show_maps_link]" value="0" />
									<input type="checkbox" name="design[show_maps_link]" value="1" <?php checked( ! isset( $gimmefive_design['show_maps_link'] ) || ! empty( $gimmefive_design['show_maps_link'] ) ); ?> data-preview-toggle="maps" />
									<?php esc_html_e( 'Show "View on Google Maps" under the reviews', 'gimmefive' ); ?>
								</label>
								<p class="description">
									<?php esc_html_e( 'Google requires this credit when you show reviews from its Places API. If you hide it, your site may break Google\'s rules.', 'gimmefive' ); ?>
									<a href="https://developers.google.com/maps/documentation/places/web-service/policies" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Read Google\'s rules', 'gimmefive' ); ?></a>
								</p>
							</td>
						</tr>
						<?php // Rating breakdown bars under the summary bar: off by default; a widget can turn them on or off. ?>
						<tr>
							<th scope="row"><?php esc_html_e( 'Rating breakdown', 'gimmefive' ); ?></th>
							<td>
								<label class="gf-block-check">
									<input type="checkbox" name="design[show_breakdown]" value="1" <?php checked( ! empty( $gimmefive_design['show_breakdown'] ) ); ?> />
									<?php esc_html_e( 'Show bars for 5 stars to 1 star under the summary bar', 'gimmefive' ); ?>
								</label>
								<p class="description"><?php esc_html_e( 'The bars count the reviews saved on your website. Google only shares a few reviews through its API, so the bars can differ from Google\'s own numbers.', 'gimmefive' ); ?></p>
							</td>
						</tr>
						<?php // Theme template overrides: shows which card, summary or badge files the theme replaces. ?>
						<tr>
							<th scope="row"><?php esc_html_e( 'Theme templates', 'gimmefive' ); ?></th>
							<td>
								<?php
								$gimmefive_overridden = array();
								foreach ( GimmeFive_Templates::NAMES as $gimmefive_template_name ) {
									if ( GimmeFive_Templates::is_overridden( $gimmefive_template_name ) ) {
										$gimmefive_overridden[] = $gimmefive_template_name . '.php';
									}
								}
								?>
								<?php if ( empty( $gimmefive_overridden ) ) : ?>
									<p><?php esc_html_e( 'Your theme uses the plugin\'s own card, summary and badge templates.', 'gimmefive' ); ?></p>
								<?php else : ?>
									<p><strong><?php /* translators: %s: list of template names */ echo esc_html( sprintf( __( 'Your theme replaces: %s', 'gimmefive' ), implode( ', ', $gimmefive_overridden ) ) ); ?></strong></p>
								<?php endif; ?>
								<p class="description"><?php esc_html_e( 'To change the markup, copy a file from the plugin\'s templates folder to a gimmefive folder in your theme (for example your-theme/gimmefive/card.php) and edit the copy.', 'gimmefive' ); ?></p>
							</td>
						</tr>
					</table>
				</div>
			</details>

			<?php // Review filters and pinning: apply to every widget, the floating badge and Load More. ?>
			<details class="gf-section" id="gf-section-filters"<?php echo ( ! empty( $gimmefive_design['hide_no_text'] ) || ! empty( $gimmefive_design['min_text_length'] ) || '' !== (string) $gimmefive_design['hide_words'] || '' !== (string) $gimmefive_design['hide_reviewers'] ) ? ' open' : ''; ?>>
				<summary class="gf-section-title">
					<span class="gf-section-name"><?php esc_html_e( 'Review filters and pinning', 'gimmefive' ); ?></span>
					<span class="gf-section-hint"><?php esc_html_e( 'Choose which reviews show on your website', 'gimmefive' ); ?></span>
				</summary>
				<div class="gf-section-body">
					<p class="description"><?php esc_html_e( 'These filters only hide reviews on your website. Nothing is deleted, and the average rating and review count stay the same.', 'gimmefive' ); ?></p>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><?php esc_html_e( 'Reviews with no text', 'gimmefive' ); ?></th>
							<td>
								<label class="gf-block-check">
									<input type="checkbox" name="design[hide_no_text]" value="1" <?php checked( ! empty( $gimmefive_design['hide_no_text'] ) ); ?> />
									<?php esc_html_e( 'Hide reviews that only have stars', 'gimmefive' ); ?>
								</label>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="gf-min-text"><?php esc_html_e( 'Hide reviews shorter than (characters)', 'gimmefive' ); ?></label></th>
							<td>
								<input id="gf-min-text" type="number" min="0" max="500" name="design[min_text_length]" value="<?php echo esc_attr( (string) $gimmefive_design['min_text_length'] ); ?>" />
								<p class="description"><?php esc_html_e( '0 shows reviews of any length.', 'gimmefive' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="gf-hide-words"><?php esc_html_e( 'Hide reviews that contain', 'gimmefive' ); ?></label></th>
							<td>
								<input id="gf-hide-words" type="text" class="large-text" name="design[hide_words]" value="<?php echo esc_attr( (string) $gimmefive_design['hide_words'] ); ?>" placeholder="<?php esc_attr_e( 'e.g. refund, rude', 'gimmefive' ); ?>" />
								<p class="description"><?php esc_html_e( 'Separate words or phrases with commas. Up to 50.', 'gimmefive' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="gf-hide-reviewers"><?php esc_html_e( 'Hide reviews by', 'gimmefive' ); ?></label></th>
							<td>
								<textarea id="gf-hide-reviewers" rows="3" class="large-text" name="design[hide_reviewers]" placeholder="<?php esc_attr_e( 'One reviewer name per line', 'gimmefive' ); ?>"><?php echo esc_textarea( (string) $gimmefive_design['hide_reviewers'] ); ?></textarea>
								<p class="description"><?php esc_html_e( 'The name must match the reviewer name exactly as it shows in the Reviews tab.', 'gimmefive' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><?php esc_html_e( 'Pinned reviews', 'gimmefive' ); ?></th>
							<td>
								<label class="gf-block-check">
									<input type="checkbox" name="design[pinned_first]" value="1" <?php checked( ! empty( $gimmefive_design['pinned_first'] ) ); ?> />
									<?php esc_html_e( 'Show pinned reviews first', 'gimmefive' ); ?>
								</label>
								<p class="description"><?php esc_html_e( 'Pin a review with the Pin button in the Reviews tab.', 'gimmefive' ); ?></p>
							</td>
						</tr>
					</table>
				</div>
			</details>

			<?php // Floating corner widget: closed until the owner wants a badge on every page. ?>
			<details class="gf-section" id="gf-section-floating">
				<summary class="gf-section-title">
					<span class="gf-section-name"><?php esc_html_e( 'Floating rating badge', 'gimmefive' ); ?></span>
					<span class="gf-section-hint"><?php esc_html_e( 'A small rating pill in the corner of every page', 'gimmefive' ); ?></span>
				</summary>
				<div class="gf-section-body">
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><?php esc_html_e( 'Floating rating badge on every page', 'gimmefive' ); ?></th>
							<td>
								<label class="gf-block-check">
									<input type="checkbox" name="design[floating_enabled]" value="1" <?php checked( ! empty( $gimmefive_design['floating_enabled'] ) ); ?> />
									<?php esc_html_e( 'Show floating Google rating pill in website corner', 'gimmefive' ); ?>
								</label>
								<label class="gf-block-check">
									<input type="checkbox" name="design[floating_hide_mobile]" value="1" <?php checked( ! empty( $gimmefive_design['floating_hide_mobile'] ) ); ?> />
									<?php esc_html_e( 'Hide floating widget on mobile screens (< 600px)', 'gimmefive' ); ?>
								</label>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="gf-float-pos"><?php esc_html_e( 'Position and minimum rating', 'gimmefive' ); ?></label></th>
							<td>
								<select id="gf-float-pos" name="design[floating_position]">
									<option value="bottom-right" <?php selected( $gimmefive_design['floating_position'], 'bottom-right' ); ?>><?php esc_html_e( 'Bottom Right', 'gimmefive' ); ?></option>
									<option value="bottom-left" <?php selected( $gimmefive_design['floating_position'], 'bottom-left' ); ?>><?php esc_html_e( 'Bottom Left', 'gimmefive' ); ?></option>
								</select>
								<label class="screen-reader-text" for="gf-float-min-rating"><?php esc_html_e( 'Show the widget when the rating is at least', 'gimmefive' ); ?></label>
								<select id="gf-float-min-rating" name="design[floating_min_rating]">
									<?php for ( $gimmefive_r = 1; $gimmefive_r <= 5; $gimmefive_r++ ) : ?>
										<option value="<?php echo esc_attr( (string) $gimmefive_r ); ?>" <?php selected( (int) $gimmefive_design['floating_min_rating'], $gimmefive_r ); ?>>
											<?php /* translators: %d: lowest star rating */ echo esc_html( sprintf( __( '%d+ Stars', 'gimmefive' ), $gimmefive_r ) ); ?>
										</option>
									<?php endfor; ?>
								</select>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="gf-float-offset"><?php esc_html_e( 'Bottom Offset (px)', 'gimmefive' ); ?></label></th>
							<td>
								<input id="gf-float-offset" type="number" min="0" max="300" name="design[floating_bottom_offset]" value="<?php echo esc_attr( (string) ( $gimmefive_design['floating_bottom_offset'] ?? 20 ) ); ?>" />
								<p class="description"><?php esc_html_e( 'Distance from the bottom edge of the screen (default 20px). Increase to avoid overlapping WhatsApp or chat widgets.', 'gimmefive' ); ?></p>
							</td>
						</tr>
						<?php // Which pages show the floating badge: all, only some, or all except some. ?>
						<tr>
							<th scope="row"><label for="gf-float-pages-mode"><?php esc_html_e( 'Pages', 'gimmefive' ); ?></label></th>
							<td>
								<select id="gf-float-pages-mode" name="design[floating_pages_mode]">
									<option value="all" <?php selected( $gimmefive_design['floating_pages_mode'] ?? 'all', 'all' ); ?>><?php esc_html_e( 'Every page', 'gimmefive' ); ?></option>
									<option value="only" <?php selected( $gimmefive_design['floating_pages_mode'] ?? 'all', 'only' ); ?>><?php esc_html_e( 'Only the pages listed below', 'gimmefive' ); ?></option>
									<option value="except" <?php selected( $gimmefive_design['floating_pages_mode'] ?? 'all', 'except' ); ?>><?php esc_html_e( 'Every page except the ones listed below', 'gimmefive' ); ?></option>
								</select>
								<label class="screen-reader-text" for="gf-float-pages"><?php esc_html_e( 'Page list', 'gimmefive' ); ?></label>
								<textarea id="gf-float-pages" class="large-text code" rows="3" name="design[floating_pages]" placeholder="/contact/&#10;/blog/*&#10;42"><?php echo esc_textarea( (string) ( $gimmefive_design['floating_pages'] ?? '' ) ); ?></textarea>
								<p class="description"><?php esc_html_e( 'One per line: a page ID (42), an exact path (/contact/), or a path ending in * for a whole section (/blog/*).', 'gimmefive' ); ?></p>
								<label class="gf-block-check">
									<input type="checkbox" name="design[floating_hide_shop]" value="1" <?php checked( ! empty( $gimmefive_design['floating_hide_shop'] ) ); ?> />
									<?php esc_html_e( 'Hide on WooCommerce cart, checkout and account pages', 'gimmefive' ); ?>
								</label>
							</td>
						</tr>
						<?php // Stacking order: raise it if a menu or popup covers the badge, lower it if the badge covers them. ?>
						<tr>
							<th scope="row"><label for="gf-float-z"><?php esc_html_e( 'Stacking order (z-index)', 'gimmefive' ); ?></label></th>
							<td>
								<input id="gf-float-z" type="number" min="1" max="2147483647" name="design[floating_z_index]" value="<?php echo esc_attr( (string) ( $gimmefive_design['floating_z_index'] ?? 9990 ) ); ?>" />
								<p class="description"><?php esc_html_e( 'Default 9990. Use a higher number if a menu or chat button covers the badge, or a lower one if the badge covers a popup.', 'gimmefive' ); ?></p>
							</td>
						</tr>
					</table>
				</div>
			</details>

			<?php // Google search stars (JSON-LD schema): closed, only needed once for SEO. ?>
			<details class="gf-section" id="gf-section-schema">
				<summary class="gf-section-title">
					<span class="gf-section-name"><?php esc_html_e( 'Google search stars (JSON-LD schema)', 'gimmefive' ); ?></span>
					<span class="gf-section-hint"><?php esc_html_e( 'Star rating data for Google search results', 'gimmefive' ); ?></span>
				</summary>
				<div class="gf-section-body">
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><?php esc_html_e( 'Google search stars (JSON-LD schema)', 'gimmefive' ); ?></th>
							<td>
								<label class="gf-block-check">
									<input type="checkbox" name="design[schema_enabled]" value="1" <?php checked( ! empty( $gimmefive_design['schema_enabled'] ) ); ?> />
									<?php esc_html_e( 'Add star rating data for Google search results (JSON-LD schema)', 'gimmefive' ); ?>
								</label>
								<?php // Short warning: Google's review snippet rules do not allow self-serving stars built from Google reviews. ?>
								<p class="description"><?php esc_html_e( 'Off by default. Google says a business may not show review stars on its own site from reviews collected on other sites (including Google), so these stars are usually ignored and can lead to a manual action. Turn this on only if you understand that risk.', 'gimmefive' ); ?></p>
								<label class="gf-block-check">
									<input type="checkbox" name="design[schema_seo_compat]" value="1" <?php checked( ! empty( $gimmefive_design['schema_seo_compat'] ) ); ?> />
									<?php esc_html_e( 'I use Yoast SEO or Rank Math (avoids a duplicate business entry)', 'gimmefive' ); ?>
								</label>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="gf-biz-type"><?php esc_html_e( 'Business type for Google (schema type)', 'gimmefive' ); ?></label></th>
							<td>
								<select id="gf-biz-type" name="design[schema_business_type]">
									<?php foreach ( array( 'LocalBusiness', 'Restaurant', 'Store', 'MedicalBusiness', 'ProfessionalService', 'Organization' ) as $type ) : ?>
										<option value="<?php echo esc_attr( $type ); ?>" <?php selected( $gimmefive_design['schema_business_type'], $type ); ?>><?php echo esc_html( $type ); ?></option>
									<?php endforeach; ?>
								</select>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="gf-schema-phone"><?php esc_html_e( 'Business Phone (Optional)', 'gimmefive' ); ?></label></th>
							<td><input id="gf-schema-phone" type="text" class="regular-text" name="design[schema_phone]" value="<?php echo esc_attr( (string) $gimmefive_design['schema_phone'] ); ?>" /></td>
						</tr>
						<tr>
							<th scope="row"><label for="gf-schema-addr"><?php esc_html_e( 'Business Address (Optional)', 'gimmefive' ); ?></label></th>
							<td><textarea id="gf-schema-addr" rows="2" class="large-text" name="design[schema_address]"><?php echo esc_textarea( (string) $gimmefive_design['schema_address'] ); ?></textarea></td>
						</tr>
					</table>
				</div>
			</details>

			<?php // Advanced styling: the owner's CSS is printed after the plugin styles on review pages. ?>
			<details class="gf-section" id="gf-section-custom-css">
				<summary class="gf-section-title">
					<span class="gf-section-name"><?php esc_html_e( 'Custom CSS', 'gimmefive' ); ?></span>
					<span class="gf-section-hint"><?php esc_html_e( 'For advanced styling of the review cards', 'gimmefive' ); ?></span>
				</summary>
				<div class="gf-section-body">
					<textarea name="design[custom_css]" id="gf-custom-css" rows="10" class="large-text code" spellcheck="false"><?php echo esc_textarea( (string) ( $gimmefive_design['custom_css'] ?? '' ) ); ?></textarea>
					<p class="description"><?php esc_html_e( 'Your CSS is added after the plugin styles on pages that show reviews. Target .gf-wrap, .gf-card, .gf-author-name, .gf-review-text, .gf-review-date, .gf-summary-bar or add your own class with the shortcode class="my-class". HTML tags and @import are removed when you save.', 'gimmefive' ); ?></p>
				</div>
			</details>

			<?php // One Save button for the whole form, outside the sections. ?>
			<?php submit_button( __( 'Save Design & SEO Settings', 'gimmefive' ) ); ?>
		</form>
	</div>

	<?php // Right column: the live preview above the shortcode generator; the whole column stays in view while you scroll. ?>
	<div class="gf-sticky">
		<div class="gf-card-box">
			<h2><?php esc_html_e( 'Live Preview', 'gimmefive' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Change layout, colours, theme, columns or corner roundness to see them here.', 'gimmefive' ); ?></p>
			<?php // Toolbar above the preview: refresh button on the left, short note line on the right. ?>
			<div class="gf-preview-toolbar">
				<button type="button" class="button" id="gf-preview-refresh">
					<span class="gf-spinner" hidden aria-hidden="true"></span>
					<span class="gf-preview-refresh-label"><?php esc_html_e( 'Refresh preview', 'gimmefive' ); ?></span>
				</button>
				<p id="gf-preview-note" class="description" hidden></p>
			</div>
			<div id="gf-live-preview" class="gf-live-preview-box">
				<?php // The Maps link is always in the preview; the script hides it while its box is unticked. ?>
				<?php echo GimmeFive_Renderer::render( array( 'limit' => 3, 'maps_link' => '1' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			</div>
		</div>

		<?php // Shortcode generator: collapsed so the preview stays the focus of the column. ?>
		<details class="gf-section" id="gf-section-shortcodes">
			<summary class="gf-section-title">
				<span class="gf-section-name"><?php esc_html_e( 'Shortcodes', 'gimmefive' ); ?></span>
				<span class="gf-section-hint"><?php esc_html_e( 'Copy a shortcode to place reviews on any page', 'gimmefive' ); ?></span>
			</summary>
			<div class="gf-section-body">
				<div class="gf-sc-builder">
					<label>
						<?php esc_html_e( 'Layout', 'gimmefive' ); ?>
						<select id="gf-sc-layout">
							<option value="grid">grid</option>
							<option value="carousel">carousel</option>
							<option value="list">list</option>
							<option value="badge">badge</option>
						</select>
					</label>
					<label>
						<?php esc_html_e( 'Min Stars', 'gimmefive' ); ?>
						<select id="gf-sc-rating">
							<option value="1">1+</option>
							<option value="3">3+</option>
							<option value="4" selected>4+</option>
							<option value="5">5</option>
						</select>
					</label>
					<label>
						<?php esc_html_e( 'Limit', 'gimmefive' ); ?>
						<input id="gf-sc-limit" type="number" min="1" max="50" value="6" />
					</label>
					<label>
						<?php esc_html_e( 'Columns', 'gimmefive' ); ?>
						<select id="gf-sc-cols">
							<option value="1">1</option>
							<option value="2">2</option>
							<option value="3" selected>3</option>
							<option value="4">4</option>
						</select>
					</label>
					<label>
						<?php esc_html_e( 'Theme', 'gimmefive' ); ?>
						<select id="gf-sc-theme">
							<option value="light">light</option>
							<option value="dark">dark</option>
							<option value="auto">auto</option>
						</select>
					</label>
					<label>
						<?php esc_html_e( 'Sort', 'gimmefive' ); ?>
						<select id="gf-sc-sort">
							<option value="newest" selected><?php esc_html_e( 'Newest first', 'gimmefive' ); ?></option>
							<option value="highest"><?php esc_html_e( 'Highest rated', 'gimmefive' ); ?></option>
							<option value="random"><?php esc_html_e( 'Random', 'gimmefive' ); ?></option>
						</select>
					</label>
					<label>
						<?php esc_html_e( 'Load More', 'gimmefive' ); ?>
						<select id="gf-sc-load-more">
							<option value="0" selected><?php esc_html_e( 'Off', 'gimmefive' ); ?></option>
							<option value="1"><?php esc_html_e( 'On', 'gimmefive' ); ?></option>
						</select>
					</label>
					<label>
						<?php esc_html_e( 'Keyword', 'gimmefive' ); ?>
						<input id="gf-sc-keyword" type="text" placeholder="friendly" />
					</label>
					<label>
						<?php esc_html_e( 'Extra CSS class (optional)', 'gimmefive' ); ?>
						<input id="gf-sc-class" type="text" placeholder="my-class" />
					</label>
					<label>
						<?php esc_html_e( 'Review dates', 'gimmefive' ); ?>
						<select id="gf-sc-dates">
							<option value=""><?php esc_html_e( 'Use the Design setting', 'gimmefive' ); ?></option>
							<option value="google"><?php esc_html_e( 'Like Google', 'gimmefive' ); ?></option>
							<option value="exact"><?php esc_html_e( 'Exact date', 'gimmefive' ); ?></option>
							<option value="hide"><?php esc_html_e( 'Hide dates', 'gimmefive' ); ?></option>
						</select>
					</label>
					<?php // Per-widget override of the "no text" filter; empty follows the setting above. ?>
					<label>
						<?php esc_html_e( 'Reviews with no text', 'gimmefive' ); ?>
						<select id="gf-sc-hide-empty">
							<option value=""><?php esc_html_e( 'Use the Design setting', 'gimmefive' ); ?></option>
							<option value="1"><?php esc_html_e( 'Hide', 'gimmefive' ); ?></option>
							<option value="0"><?php esc_html_e( 'Show', 'gimmefive' ); ?></option>
						</select>
					</label>
				</div>

				<div class="gf-copy-row">
					<?php // The admin script fills this field from the choices above on page load. ?>
					<input id="gf-sc-output" type="text" readonly class="large-text code" value="" />
					<button type="button" class="button button-secondary gf-copy-btn" data-copy-target="gf-sc-output">
						<?php esc_html_e( 'Copy Shortcode', 'gimmefive' ); ?>
					</button>
				</div>

				<p class="description gf-mt-sm">
					<?php esc_html_e( 'Advanced: shortcodes for custom loops (Elementor or Gutenberg)', 'gimmefive' ); ?>
					<code>[gimmefive_review_stars]</code>,
					<code>[gimmefive_review_avatar]</code>,
					<code>[gimmefive_review_meta key="author_name"]</code>
				</p>
			</div>
		</details>
	</div>
</div>