<?php
/**
 * Shared pure-HTML5 frontend renderer for Grid, Carousel, List, Badge, Load More, and Floating Widget.
 *
 * @package GimmeFive
 */

defined( 'ABSPATH' ) || exit;

class GimmeFive_Renderer {

	/**
	 * Render reviews using merged settings and per-instance attributes.
	 *
	 * @param array<string, mixed> $atts Display attributes.
	 */
	public static function render( array $atts = array() ): string {
		$design = GimmeFive_Options::get_group( GimmeFive_Options::OPT_DESIGN );
		$args   = self::merge_attributes( $atts, $design );

		// Bare markup loads only the script; styled output loads the stylesheet too (only on pages that render reviews).
		$is_bare = 'bare' === $args['markup'];
		if ( $is_bare ) {
			GimmeFive_Display::enqueue_frontend_script();
		} else {
			GimmeFive_Display::enqueue_frontend_assets();
		}

		$summary = GimmeFive_Repository::get_effective_summary();

		if ( 'badge' === $args['layout'] ) {
			return self::render_badge( $args, $summary );
		}

		$result  = GimmeFive_Repository::query_reviews(
			array(
				'limit'        => $args['limit'],
				'paged'        => 1,
				'min_rating'   => $args['min_rating'],
				'keyword'      => $args['keyword'],
				'sort'         => $args['sort'],
				'only_visible' => true,
			)
		);
		$reviews = $result['items'];

		$show_load_more = ! empty( $args['load_more'] )
			&& in_array( $args['layout'], array( 'grid', 'list' ), true )
			&& 'random' !== $args['sort']
			&& $result['max_pages'] > 1;

		if ( $show_load_more ) {
			GimmeFive_Display::localize_load_more_script( ! $is_bare );
		}

		// Bare markup keeps the layout class as a hook but drops the theme and shadow classes.
		$classes = $is_bare
			? array( 'gf-wrap', 'gf-bare', 'gf-layout-' . $args['layout'] )
			: array(
				'gf-wrap',
				'gf-theme-' . $args['theme'],
				'gf-layout-' . $args['layout'],
				$args['card_shadow'] ? 'gf-has-shadow' : 'gf-no-shadow',
			);
		// Owner class(es) let one page style this widget differently; they are already cleaned.
		if ( '' !== (string) ( $args['extra_class'] ?? '' ) ) {
			$classes[] = (string) $args['extra_class'];
		}
		// The gf-custom hook only appears when owner CSS exists, so it is a reliable target.
		if ( ! empty( $design['custom_css'] ) && ! $is_bare ) {
			$classes[] = 'gf-custom';
		}

		// Bare markup prints no inline CSS variables; the column count is kept as a data attribute for custom CSS.
		$style_attr = $is_bare ? '' : ' style="' . esc_attr( self::build_css_vars( $args ) ) . '"';

		ob_start();
		?>
		<div class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>"<?php echo $style_attr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> data-gf-layout="<?php echo esc_attr( $args['layout'] ); ?>" data-gf-columns="<?php echo esc_attr( (string) $args['columns'] ); ?>">
			<?php if ( ! empty( $args['show_header'] ) ) : ?>
				<?php echo self::render_summary_bar( $summary, $args ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<?php endif; ?>

			<?php if ( empty( $reviews ) ) : ?>
				<p class="gf-empty"><?php esc_html_e( 'No Google reviews match the selected criteria yet.', 'gimmefive' ); ?></p>
			<?php elseif ( 'carousel' === $args['layout'] ) : ?>
				<div class="gf-carousel-shell">
					<button type="button" class="gf-nav-btn gf-nav-prev" aria-label="<?php esc_attr_e( 'Previous reviews', 'gimmefive' ); ?>">&#8249;</button>
					<div class="gf-track" tabindex="0">
						<?php echo self::render_cards_html( $reviews, $args ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					</div>
					<button type="button" class="gf-nav-btn gf-nav-next" aria-label="<?php esc_attr_e( 'Next reviews', 'gimmefive' ); ?>">&#8250;</button>
				</div>
			<?php else : ?>
				<div class="gf-items">
					<?php echo self::render_cards_html( $reviews, $args ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</div>
				<?php if ( $show_load_more ) : ?>
					<div class="gf-load-more-wrap">
						<?php
						// The Load More settings are signed here, so the public endpoint only serves what this widget asked for.
						$lm_signed = GimmeFive_Display::sign_load_more_args(
							array(
								'limit'         => (int) $args['limit'],
								'min_rating'    => (int) $args['min_rating'],
								'keyword'       => (string) $args['keyword'],
								'sort'          => (string) $args['sort'],
								'show_avatars'  => $args['show_avatars'] ? 1 : 0,
								'excerpt_limit' => (int) $args['excerpt_limit'],
								'date_display'  => (string) $args['date_display'],
								'markup'        => (string) ( $args['markup'] ?? 'styled' ),
							)
						);
						?>
						<button
							type="button"
							class="gf-load-more-btn"
							data-page="1"
							data-max-pages="<?php echo esc_attr( (string) $result['max_pages'] ); ?>"
							data-args="<?php echo esc_attr( $lm_signed['args'] ); ?>"
							data-sig="<?php echo esc_attr( $lm_signed['sig'] ); ?>"
						>
							<?php esc_html_e( 'Load More Reviews', 'gimmefive' ); ?>
						</button>
					</div>
				<?php endif; ?>
			<?php endif; ?>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Render a batch of review cards (shared by initial render and AJAX Load More).
	 *
	 * @param array<int, array<string, mixed>> $reviews Review DTO list.
	 * @param array<string, mixed>             $atts    Optional display attributes.
	 */
	public static function render_cards_html( array $reviews, array $atts = array() ): string {
		$design = GimmeFive_Options::get_group( GimmeFive_Options::OPT_DESIGN );
		$args   = self::merge_attributes( $atts, $design );

		$html = '';
		foreach ( $reviews as $review ) {
			$html .= self::render_card( $review, $args );
		}
		return $html;
	}

	/**
	 * Render the Floating Corner Widget in wp_footer when enabled.
	 */
	public static function render_floating_widget(): string {
		$design = GimmeFive_Options::get_group( GimmeFive_Options::OPT_DESIGN );
		if ( empty( $design['floating_enabled'] ) ) {
			return '';
		}

		GimmeFive_Display::enqueue_frontend_assets();

		$summary       = GimmeFive_Repository::get_effective_summary();
		$result        = GimmeFive_Repository::query_reviews(
			array(
				'limit'        => 5,
				'min_rating'   => absint( $design['floating_min_rating'] ?? 4 ),
				'only_visible' => true,
			)
		);
		$reviews       = $result['items'];
		$pos           = 'bottom-left' === (string) ( $design['floating_position'] ?? 'bottom-right' ) ? 'bottom-left' : 'bottom-right';
		$hide_mobile   = ! empty( $design['floating_hide_mobile'] );
		$bottom_offset = max( 0, min( 300, absint( $design['floating_bottom_offset'] ?? 20 ) ) );
		$args          = self::merge_attributes(
			array(
				'layout'  => 'list',
				'columns' => 1,
			),
			$design
		);
		// Show the drawer heading only when the badge is not hidden and the drawer has reviews that can carry it (or the mode is 'all').
		$verified_mode = (string) ( $design['verified_badge_mode'] ?? 'flagged' );
		$has_verified  = count(
			array_filter(
				$reviews,
				static function ( array $r ): bool {
					// Count reviews flagged as real Google reviews.
					return ! empty( $r['verified_google'] );
				}
			)
		) > 0;
		$show_heading  = 'hide' !== $verified_mode && ( 'all' === $verified_mode || $has_verified );
		$vars          = self::build_css_vars( $args ) . sprintf( '--gf-float-bottom:%dpx;', $bottom_offset );
		$float_classes = array(
			'gf-floating',
			'gf-floating-' . $pos,
			'gf-theme-' . $args['theme'],
		);
		if ( $hide_mobile ) {
			$float_classes[] = 'gf-floating-hide-mobile';
		}

		ob_start();
		?>
		<div class="<?php echo esc_attr( implode( ' ', $float_classes ) ); ?>" style="<?php echo esc_attr( $vars ); ?>">
			<button type="button" class="gf-floating-pill" aria-expanded="false" aria-controls="gf-floating-drawer">
				<span class="gf-google-g" aria-hidden="true"><?php echo self::google_g_svg( 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				<?php // With no reviews counted yet, show a plain label instead of a score and stars. ?>
				<?php if ( (int) $summary['total_count'] > 0 ) : ?>
					<span class="gf-floating-score"><?php echo esc_html( number_format( (float) $summary['avg_rating'], 1 ) ); ?></span>
					<span class="gf-stars-inline"><?php echo self::render_stars( (int) round( (float) $summary['avg_rating'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
					<span class="gf-floating-count">(<?php echo esc_html( number_format_i18n( (int) $summary['total_count'] ) ); ?>)</span>
				<?php else : ?>
					<span class="gf-floating-score"><?php esc_html_e( 'Reviews', 'gimmefive' ); ?></span>
				<?php endif; ?>
			</button>
			<div id="gf-floating-drawer" class="gf-floating-drawer" hidden>
				<div class="gf-floating-drawer-head">
					<?php if ( $show_heading ) : ?>
						<strong><?php esc_html_e( 'Verified Google Reviews', 'gimmefive' ); ?></strong>
					<?php endif; ?>
					<button type="button" class="gf-floating-close" aria-label="<?php esc_attr_e( 'Close reviews', 'gimmefive' ); ?>">&times;</button>
				</div>
				<div class="gf-floating-drawer-body">
					<?php if ( empty( $reviews ) ) : ?>
						<p class="gf-empty"><?php esc_html_e( 'No reviews available yet.', 'gimmefive' ); ?></p>
					<?php else : ?>
						<?php echo self::render_cards_html( $reviews, $args ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<?php endif; ?>
				</div>
				<?php $write_url = GimmeFive_Options::get_google_write_review_url(); ?>
				<?php if ( '' !== $write_url ) : ?>
					<div class="gf-floating-drawer-foot">
						<a href="<?php echo esc_url( $write_url ); ?>" target="_blank" rel="noopener noreferrer" class="gf-cta-link">
							<?php esc_html_e( 'Write a Review on Google', 'gimmefive' ); ?>
						</a>
					</div>
				<?php endif; ?>
			</div>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Render a compact summary badge layout.
	 *
	 * @param array<string, mixed> $args    Merged display settings.
	 * @param array<string, mixed> $summary Place summary stats.
	 */
	private static function render_badge( array $args, array $summary ): string {
		$is_bare   = 'bare' === ( $args['markup'] ?? '' );
		$vars      = self::build_css_vars( $args );
		$write_url = GimmeFive_Options::get_google_write_review_url();
		$maps_url  = ! empty( $summary['google_maps_uri'] ) ? (string) $summary['google_maps_uri'] : $write_url;
		$design    = GimmeFive_Options::get_group( GimmeFive_Options::OPT_DESIGN );

		// Owner class(es) and the gf-custom hook follow the same rules as the main wrapper.
		$badge_classes = $is_bare
			? array( 'gf-wrap', 'gf-bare', 'gf-layout-badge' )
			: array(
				'gf-wrap',
				'gf-layout-badge',
				'gf-theme-' . $args['theme'],
				$args['card_shadow'] ? 'gf-has-shadow' : 'gf-no-shadow',
			);
		if ( '' !== (string) ( $args['extra_class'] ?? '' ) ) {
			$badge_classes[] = (string) $args['extra_class'];
		}
		if ( ! empty( $design['custom_css'] ) && ! $is_bare ) {
			$badge_classes[] = 'gf-custom';
		}
		// Bare markup prints no inline CSS variables.
		$style_attr = $is_bare ? '' : ' style="' . esc_attr( $vars ) . '"';

		ob_start();
		?>
		<div class="<?php echo esc_attr( implode( ' ', $badge_classes ) ); ?>"<?php echo $style_attr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
			<div class="gf-badge-card">
				<div class="gf-badge-brand">
					<?php echo self::google_g_svg( 26 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<div>
						<div class="gf-badge-title"><?php esc_html_e( 'Google Rating', 'gimmefive' ); ?></div>
						<div class="gf-badge-metrics">
							<?php // With no reviews counted yet, say so instead of showing a score. ?>
							<?php if ( (int) $summary['total_count'] <= 0 ) : ?>
							<span class="gf-badge-count"><?php esc_html_e( 'No reviews yet', 'gimmefive' ); ?></span>
							<?php else : ?>
							<strong><?php echo esc_html( number_format( (float) $summary['avg_rating'], 1 ) ); ?></strong>
							<?php echo self::render_stars( (int) round( (float) $summary['avg_rating'] ), $is_bare ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							<span class="gf-badge-count">
								<?php
								printf(
									/* translators: %s: formatted review count */
									esc_html__( 'Based on %s reviews', 'gimmefive' ),
									esc_html( number_format_i18n( (int) $summary['total_count'] ) )
								);
								?>
							</span>
							<?php endif; ?>
						</div>
					</div>
				</div>
				<?php if ( '' !== $maps_url ) : ?>
					<a class="gf-cta-btn" href="<?php echo esc_url( $maps_url ); ?>" target="_blank" rel="noopener noreferrer">
						<?php esc_html_e( 'Review Us', 'gimmefive' ); ?>
					</a>
				<?php endif; ?>
			</div>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Render the top rating summary bar above Grid/Carousel/List layouts.
	 *
	 * @param array<string, mixed> $summary Place summary stats.
	 * @param array<string, mixed> $args    Merged display settings.
	 */
	private static function render_summary_bar( array $summary, array $args ): string {
		$write_url = GimmeFive_Options::get_google_write_review_url();
		ob_start();
		?>
		<div class="gf-summary-bar">
			<div class="gf-summary-left">
				<?php echo self::google_g_svg( 22 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<?php // The score and stars show only when at least one review is counted. ?>
				<?php if ( (int) $summary['total_count'] > 0 ) : ?>
				<span class="gf-summary-score"><?php echo esc_html( number_format( (float) $summary['avg_rating'], 1 ) ); ?></span>
				<?php echo self::render_stars( (int) round( (float) $summary['avg_rating'] ), 'bare' === ( $args['markup'] ?? '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<span class="gf-summary-total">
					<?php
					printf(
						/* translators: %s: review count */
						esc_html__( '(%s Google reviews)', 'gimmefive' ),
						esc_html( number_format_i18n( (int) $summary['total_count'] ) )
					);
					?>
				</span>
				<?php endif; ?>
			</div>
			<?php if ( '' !== $write_url ) : ?>
				<a class="gf-cta-btn" href="<?php echo esc_url( $write_url ); ?>" target="_blank" rel="noopener noreferrer">
					<?php esc_html_e( 'Leave a Review', 'gimmefive' ); ?>
				</a>
			<?php endif; ?>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Decide whether one review shows the Verified Google badge, from the site-wide mode and the review's own flag.
	 *
	 * @param array<string, mixed> $review Review DTO from format_review.
	 */
	public static function show_verified_badge( array $review ): bool {
		// Read the site-wide badge mode; an unknown value behaves like 'flagged'.
		$design = GimmeFive_Options::get_group( GimmeFive_Options::OPT_DESIGN );
		$mode   = (string) ( $design['verified_badge_mode'] ?? 'flagged' );

		// 'all' shows the badge on every review.
		if ( 'all' === $mode ) {
			return true;
		}
		// 'hide' never shows it.
		if ( 'hide' === $mode ) {
			return false;
		}
		// 'flagged' (default) shows it only when the review is marked as a real Google review.
		return (bool) ( $review['verified_google'] ?? false );
	}

	/**
	 * Turn a stored review date into the text shown on a card: Google style ("2 months ago"), an exact date, or nothing.
	 *
	 * @param string $date   Stored UTC date or datetime of the review.
	 * @param bool   $approx True when the date was only a guess from text such as "2 months ago".
	 * @param string $mode   google, exact or hide.
	 * @param int    $now    Current Unix time; 0 means use the real time (a value is passed in tests).
	 */
	public static function format_review_date( string $date, bool $approx, string $mode, int $now = 0 ): string {
		$date = trim( $date );
		if ( '' === $date || 'hide' === $mode ) {
			return '';
		}
		$ts = strtotime( $date . ( preg_match( '/(Z|[+-]\d{2}:?\d{2}|UTC)$/i', $date ) ? '' : ' UTC' ) );
		if ( false === $ts ) {
			return '';
		}
		// An exact date is only shown for dates we really know; guessed dates always stay relative.
		if ( 'exact' === $mode && ! $approx ) {
			return date_i18n( get_option( 'date_format' ), $ts );
		}
		$now  = $now > 0 ? $now : time();
		$days = max( 0, (int) floor( ( $now - $ts ) / DAY_IN_SECONDS ) );
		if ( $days < 1 ) {
			return __( 'today', 'gimmefive' );
		}
		if ( 1 === $days ) {
			return __( 'a day ago', 'gimmefive' );
		}
		if ( $days < 7 ) {
			/* translators: %d: number of days. */
			return sprintf( __( '%d days ago', 'gimmefive' ), $days );
		}
		if ( $days < 14 ) {
			return __( 'a week ago', 'gimmefive' );
		}
		if ( $days < 30 ) {
			/* translators: %d: number of weeks. */
			return sprintf( __( '%d weeks ago', 'gimmefive' ), (int) floor( $days / 7 ) );
		}
		if ( $days < 60 ) {
			return __( 'a month ago', 'gimmefive' );
		}
		if ( $days < 365 ) {
			/* translators: %d: number of months. */
			return sprintf( __( '%d months ago', 'gimmefive' ), (int) floor( $days / 30.44 ) );
		}
		if ( $days < 730 ) {
			return __( 'a year ago', 'gimmefive' );
		}
		/* translators: %d: number of years. */
		return sprintf( __( '%d years ago', 'gimmefive' ), (int) floor( $days / 365.25 ) );
	}

	/**
	 * Render a single review card.
	 *
	 * @param array<string, mixed> $review Review DTO.
	 * @param array<string, mixed> $args   Display args.
	 */
	public static function render_card( array $review, array $args ): string {
		$author = (string) ( $review['author_name'] ?? __( 'Google User', 'gimmefive' ) );
		$rating = (int) ( $review['rating'] ?? 5 );
		$text   = trim( (string) ( $review['review_text'] ?? '' ) );
		$date   = (string) ( $review['review_date'] ?? '' );
		$reply  = trim( (string) ( $review['owner_reply'] ?? '' ) );
		$limit  = (int) $args['excerpt_limit'];
		$bare   = 'bare' === ( $args['markup'] ?? '' );

		$is_long = $limit > 0 && mb_strlen( $text ) > $limit;
		$short   = $is_long ? rtrim( mb_substr( $text, 0, $limit ) ) . '...' : $text;

		// Guessed dates stay relative, and the chosen mode decides whether a date shows at all.
		$date_mode      = (string) ( $args['date_display'] ?? 'google' );
		$date_approx    = ! empty( $review['date_approx'] );
		$formatted_date = self::format_review_date( $date, $date_approx, $date_mode );
		$rating_label   = sprintf(
			/* translators: %d: star rating out of 5 */
			__( '%d out of 5 stars', 'gimmefive' ),
			$rating
		);

		ob_start();
		?>
		<article class="gf-card">
			<header class="gf-card-head">
				<div class="gf-author-wrap">
					<?php if ( ! empty( $args['show_avatars'] ) ) : ?>
						<?php echo self::render_single_avatar( $review, 40, $bare ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<?php endif; ?>
					<div>
						<div class="gf-author-name"><?php echo esc_html( $author ); ?></div>
						<?php if ( '' !== $formatted_date ) : ?>
							<?php // A datetime is only trustworthy for a real date, never for one guessed from text. ?>
							<?php if ( ! $date_approx && 'hide' !== $date_mode ) : ?>
								<time class="gf-review-date" datetime="<?php echo esc_attr( substr( $date, 0, 10 ) ); ?>"><?php echo esc_html( $formatted_date ); ?></time>
							<?php else : ?>
								<time class="gf-review-date"><?php echo esc_html( $formatted_date ); ?></time>
							<?php endif; ?>
						<?php endif; ?>
					</div>
				</div>
				<?php if ( self::show_verified_badge( $review ) ) : ?>
					<span class="gf-verified-badge" title="<?php esc_attr_e( 'Verified Google Review', 'gimmefive' ); ?>">
						<?php echo self::google_g_svg( 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					</span>
				<?php endif; ?>
			</header>

			<div class="gf-card-rating" aria-label="<?php echo esc_attr( $rating_label ); ?>">
				<?php echo self::render_stars( $rating, $bare ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			</div>

			<?php if ( '' !== $text ) : ?>
				<div class="gf-card-body">
					<?php if ( $is_long ) : ?>
						<p class="gf-review-text gf-text-short"><?php echo nl2br( esc_html( $short ) ); ?></p>
						<p class="gf-review-text gf-text-full" hidden><?php echo nl2br( esc_html( $text ) ); ?></p>
						<button type="button" class="gf-read-more" data-more="<?php esc_attr_e( 'Read more', 'gimmefive' ); ?>" data-less="<?php esc_attr_e( 'Show less', 'gimmefive' ); ?>">
							<?php esc_html_e( 'Read more', 'gimmefive' ); ?>
						</button>
					<?php else : ?>
						<p class="gf-review-text"><?php echo nl2br( esc_html( $text ) ); ?></p>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<?php if ( '' !== $reply ) : ?>
				<div class="gf-owner-reply">
					<div class="gf-owner-reply-label"><?php esc_html_e( 'Response from the owner', 'gimmefive' ); ?></div>
					<p><?php echo nl2br( esc_html( $reply ) ); ?></p>
				</div>
			<?php endif; ?>
		</article>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Render a single reviewer avatar or initial fallback badge.
	 *
	 * @param array<string, mixed> $review Review DTO.
	 * @param int                  $size   Width/height in px.
	 * @param bool                 $bare   True for bare markup: no inline style, only width and height attributes.
	 */
	public static function render_single_avatar( array $review, int $size = 40, bool $bare = false ): string {
		$author  = (string) ( $review['author_name'] ?? __( 'Google User', 'gimmefive' ) );
		$avatar  = (string) ( $review['author_avatar_local'] ?? '' );
		$initial = strtoupper( mb_substr( $author, 0, 1 ) ?: 'G' );
		$size    = max( 16, min( 128, $size ) );

		// Bare markup: same elements and classes, but no inline style.
		if ( $bare ) {
			if ( '' !== $avatar ) {
				return sprintf(
					'<img class="gf-avatar" src="%s" alt="%s" width="%d" height="%d" loading="lazy" />',
					esc_url( $avatar ),
					esc_attr( $author ),
					$size,
					$size
				);
			}
			return sprintf( '<span class="gf-avatar-fallback" aria-hidden="true">%s</span>', esc_html( $initial ) );
		}

		if ( '' !== $avatar ) {
			return sprintf(
				'<img class="gf-avatar" src="%s" alt="%s" width="%d" height="%d" style="width:%dpx;height:%dpx;" loading="lazy" />',
				esc_url( $avatar ),
				esc_attr( $author ),
				$size,
				$size,
				$size,
				$size
			);
		}

		return sprintf(
			'<span class="gf-avatar-fallback" aria-hidden="true" style="width:%dpx;height:%dpx;">%s</span>',
			$size,
			$size,
			esc_html( $initial )
		);
	}

	/**
	 * Render 5 crisp inline SVG stars for a given integer rating (bare markup adds plain SVG colours that any CSS overrides).
	 */
	public static function render_stars( int $rating, bool $bare = false ): string {
		$rating = max( 0, min( 5, $rating ) );
		$out    = '<span class="gf-stars" data-rating="' . (int) $rating . '">';
		for ( $i = 1; $i <= 5; $i++ ) {
			$on  = $i <= $rating;
			$cls = $on ? 'gf-star gf-star-on' : 'gf-star gf-star-off';
			// Without the plugin stylesheet, filled stars use the text colour and empty stars are faded, so the rating still reads.
			$paint = $bare ? ( $on ? ' fill="currentColor"' : ' fill="currentColor" fill-opacity="0.25"' ) : '';
			$out  .= '<svg class="' . $cls . '" width="16" height="16" viewBox="0 0 20 20" aria-hidden="true"' . $paint . '><path d="M10 1.5l2.6 5.3 5.9.9-4.3 4.1 1 5.9L10 14.9l-5.2 2.8 1-5.9-4.3-4.1 5.9-.9z"/></svg>';
		}
		$out .= '</span>';
		return $out;
	}

	/**
	 * Inline Google "G" SVG icon so zero external assets are requested.
	 */
	public static function google_g_svg( int $size = 18 ): string {
		return sprintf(
			'<svg width="%1$d" height="%1$d" viewBox="0 0 24 24" aria-hidden="true"><path fill="#4285F4" d="M23.5 12.3c0-.8-.1-1.6-.2-2.3H12v4.4h6.5c-.3 1.5-1.1 2.8-2.4 3.6v3h3.9c2.3-2.1 3.5-5.2 3.5-8.7z"/><path fill="#34A853" d="M12 24c3.2 0 6-1.1 8-3l-3.9-3c-1.1.7-2.5 1.2-4.1 1.2-3.2 0-5.9-2.1-6.8-5H1.2v3.1C3.2 21.3 7.3 24 12 24z"/><path fill="#FBBC05" d="M5.2 14.2c-.2-.7-.4-1.5-.4-2.2s.2-1.5.4-2.2V6.7H1.2C.4 8.3 0 10.1 0 12s.4 3.7 1.2 5.3l4-3.1z"/><path fill="#EA4335" d="M12 4.8c1.8 0 3.3.6 4.6 1.8l3.4-3.4C17.9 1.2 15.2 0 12 0 7.3 0 3.2 2.7 1.2 6.7l4 3.1c.9-2.9 3.6-5 6.8-5z"/></svg>',
			$size
		);
	}

	/**
	 * Merge per-widget attributes with global design defaults, treating empty string or 0 columns as inherit.
	 *
	 * @param array<string, mixed> $atts   Shortcode/block/widget overrides.
	 * @param array<string, mixed> $design Global design settings.
	 * @return array<string, mixed>
	 */
	public static function merge_attributes( array $atts, array $design ): array {
		$layouts    = array( 'grid', 'carousel', 'list', 'badge' );
		$raw_layout = isset( $atts['layout'] ) ? sanitize_key( (string) $atts['layout'] ) : '';
		$layout     = '' !== $raw_layout ? $raw_layout : sanitize_key( (string) ( $design['default_layout'] ?? 'grid' ) );
		if ( ! in_array( $layout, $layouts, true ) ) {
			$layout = 'grid';
		}

		$raw_theme = isset( $atts['theme'] ) ? sanitize_key( (string) $atts['theme'] ) : '';
		$theme     = '' !== $raw_theme ? $raw_theme : sanitize_key( (string) ( $design['theme'] ?? 'light' ) );
		if ( ! in_array( $theme, array( 'light', 'dark' ), true ) ) {
			$theme = 'light';
		}

		$sorts = array( 'newest', 'highest', 'random' );
		$sort  = isset( $atts['sort'] ) ? sanitize_key( (string) $atts['sort'] ) : 'newest';
		if ( ! in_array( $sort, $sorts, true ) ) {
			$sort = 'newest';
		}

		$raw_cols = isset( $atts['columns'] ) && '' !== (string) $atts['columns'] ? absint( $atts['columns'] ) : 0;
		$columns  = $raw_cols > 0 ? $raw_cols : absint( $design['columns'] ?? 3 );

		$show_avatars = ( ! isset( $atts['show_avatars'] ) || '' === $atts['show_avatars'] )
			? ! empty( $design['show_avatars'] )
			: filter_var( $atts['show_avatars'], FILTER_VALIDATE_BOOLEAN );

		$show_header = ( ! isset( $atts['show_header'] ) || '' === $atts['show_header'] )
			? true
			: filter_var( $atts['show_header'], FILTER_VALIDATE_BOOLEAN );

		$load_more = isset( $atts['load_more'] ) && '' !== $atts['load_more']
			? filter_var( $atts['load_more'], FILTER_VALIDATE_BOOLEAN )
			: false;

		$excerpt_limit = ( ! isset( $atts['excerpt_limit'] ) || '' === (string) $atts['excerpt_limit'] )
			? absint( $design['excerpt_limit'] ?? 160 )
			: absint( $atts['excerpt_limit'] );

		// Date style: shortcode "dates" wins, then the merged name, then the saved design option.
		$raw_date_mode = '';
		if ( isset( $atts['dates'] ) && '' !== (string) $atts['dates'] ) {
			$raw_date_mode = sanitize_key( (string) $atts['dates'] );
		} elseif ( isset( $atts['date_display'] ) && '' !== (string) $atts['date_display'] ) {
			$raw_date_mode = sanitize_key( (string) $atts['date_display'] );
		}
		$date_display = '' !== $raw_date_mode ? $raw_date_mode : sanitize_key( (string) ( $design['date_display'] ?? 'google' ) );
		if ( ! in_array( $date_display, array( 'google', 'exact', 'hide' ), true ) ) {
			$date_display = 'google';
		}

		// Extra classes: shortcode "class" wins, then the merged name; keep at most three safe names.
		$raw_extra = '';
		if ( isset( $atts['class'] ) && '' !== trim( (string) $atts['class'] ) ) {
			$raw_extra = (string) $atts['class'];
		} elseif ( isset( $atts['extra_class'] ) && '' !== trim( (string) $atts['extra_class'] ) ) {
			$raw_extra = (string) $atts['extra_class'];
		}
		$extra_parts = array();
		foreach ( (array) preg_split( '/\s+/', trim( $raw_extra ) ) as $extra_part ) {
			$extra_part = sanitize_html_class( (string) $extra_part );
			if ( '' !== $extra_part ) {
				$extra_parts[] = $extra_part;
			}
		}
		$extra_class = implode( ' ', array_slice( $extra_parts, 0, 3 ) );

		// Markup mode: "bare" prints plain HTML with no plugin CSS; anything else is the normal styled output.
		$markup = 'bare' === strtolower( trim( (string) ( $atts['markup'] ?? '' ) ) ) ? 'bare' : 'styled';

		return array(
			'layout'        => $layout,
			'columns'       => max( 1, min( 4, $columns ) ),
			'theme'         => $theme,
			'sort'          => $sort,
			'load_more'     => $load_more,
			'min_rating'    => max( 1, min( 5, absint( $atts['min_rating'] ?? 1 ) ) ),
			'limit'         => max( 1, min( 50, absint( $atts['limit'] ?? 9 ) ) ),
			'keyword'       => sanitize_text_field( (string) ( $atts['keyword'] ?? '' ) ),
			'show_avatars'  => $show_avatars,
			'show_header'   => $show_header,
			'excerpt_limit' => $excerpt_limit,
			'date_display'  => $date_display,
			'extra_class'   => $extra_class,
			'markup'        => $markup,
			'bg_color'      => sanitize_hex_color( (string) ( $atts['bg_color'] ?? $design['bg_color'] ?? '#ffffff' ) ) ?: '#ffffff',
			'card_bg_color' => sanitize_hex_color( (string) ( $atts['card_bg_color'] ?? $design['card_bg_color'] ?? '#f9fafb' ) ) ?: '#f9fafb',
			'text_color'    => sanitize_hex_color( (string) ( $atts['text_color'] ?? $design['text_color'] ?? '#1f2937' ) ) ?: '#1f2937',
			'star_color'    => sanitize_hex_color( (string) ( $atts['star_color'] ?? $design['star_color'] ?? '#f59e0b' ) ) ?: '#f59e0b',
			'accent_color'  => sanitize_hex_color( (string) ( $atts['accent_color'] ?? $design['accent_color'] ?? '#2563eb' ) ) ?: '#2563eb',
			'border_radius' => max( 0, min( 32, absint( $atts['border_radius'] ?? $design['border_radius'] ?? 12 ) ) ),
			'card_shadow'   => ! empty( $design['card_shadow'] ),
		);
	}

	/**
	 * Build scoped CSS custom properties string for a widget wrapper.
	 *
	 * @param array<string, mixed> $args Merged display settings.
	 */
	private static function build_css_vars( array $args ): string {
		$bg   = 'dark' === $args['theme'] ? '#111827' : $args['bg_color'];
		$card = 'dark' === $args['theme'] ? '#1f2937' : $args['card_bg_color'];
		$text = 'dark' === $args['theme'] ? '#f3f4f6' : $args['text_color'];

		return sprintf(
			'--gf-bg:%s;--gf-card-bg:%s;--gf-text:%s;--gf-star:%s;--gf-accent:%s;--gf-radius:%dpx;--gf-cols:%d;',
			esc_attr( $bg ),
			esc_attr( $card ),
			esc_attr( $text ),
			esc_attr( (string) $args['star_color'] ),
			esc_attr( (string) $args['accent_color'] ),
			(int) $args['border_radius'],
			(int) $args['columns']
		);
	}
}
