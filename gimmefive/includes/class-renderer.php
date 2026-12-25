<?php
/**
 * Shared pure-HTML5 frontend renderer for Grid, Carousel, List, Badge, Load More, and Floating Widget.
 *
 * @package GimmeFive
 */

defined( 'ABSPATH' ) || exit;

class GimmeFive_Renderer {

	/**
	 * Counts cards printed on this page so each Read more button gets a unique id.
	 *
	 * @var int
	 */
	private static int $card_counter = 0;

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

		// The widget's own filters plus the site-wide filters from the Design tab decide which reviews show.
		$result  = GimmeFive_Repository::query_reviews(
			array_merge(
				array(
					'limit'        => $args['limit'],
					'paged'        => 1,
					'min_rating'   => $args['min_rating'],
					'keyword'      => $args['keyword'],
					'sort'         => $args['sort'],
					'only_visible' => true,
				),
				self::build_query_filters( $args, $design )
			)
		);
		$reviews = $result['items'];

		// With nothing to show, visitors see nothing at all; editors get a short note that explains why.
		if ( empty( $reviews ) ) {
			return self::render_empty_state( $args, $design );
		}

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
		// This class puts the rating box contents in the middle; the stylesheet does the rest, also with a theme's own templates.
		if ( 'center' === $args['bar_align'] ) {
			$classes[] = 'gf-bar-center';
		}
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

			<?php if ( 'carousel' === $args['layout'] ) : ?>
				<?php // The track is a labelled region that scrolls with the arrow keys; the buttons and dots move it too. ?>
				<div class="gf-carousel-shell">
					<button type="button" class="gf-nav-btn gf-nav-prev" aria-label="<?php esc_attr_e( 'Previous reviews', 'gimmefive' ); ?>"><?php echo self::chevron_svg( 'left' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button>
					<div class="gf-track" tabindex="0" role="region" aria-label="<?php esc_attr_e( 'Customer reviews', 'gimmefive' ); ?>">
						<?php echo self::render_cards_html( $reviews, $args ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					</div>
					<button type="button" class="gf-nav-btn gf-nav-next" aria-label="<?php esc_attr_e( 'Next reviews', 'gimmefive' ); ?>"><?php echo self::chevron_svg( 'right' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button>
				</div>
				<?php // The script fills the dots and the counter once it knows how many cards fit on screen. ?>
				<?php if ( ! empty( $args['dots'] ) ) : ?>
					<div class="gf-car-foot">
						<div class="gf-dots" role="group" aria-label="<?php esc_attr_e( 'Choose which reviews to show', 'gimmefive' ); ?>" data-label="<?php /* translators: 1: first review number, 2: last review number. */ esc_attr_e( 'Show reviews %1$d to %2$d', 'gimmefive' ); ?>"></div>
						<p class="gf-counter" aria-live="polite" data-label="<?php /* translators: 1: first review number, 2: last review number, 3: number of reviews. */ esc_attr_e( 'Reviews %1$d to %2$d of %3$d', 'gimmefive' ); ?>"></p>
					</div>
				<?php endif; ?>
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
								'hide_empty'    => $args['hide_empty'] ? 1 : 0,
								'min_length'    => (int) $args['min_length'],
								'pinned_first'  => $args['pinned_first'] ? 1 : 0,
								'highlight'     => $args['highlight'] ? 1 : 0,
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
			<?php // Link to the business on Google Maps; it is also the credit Google asks for wherever its reviews are shown. ?>
			<?php echo $args['maps_link'] && self::has_google_reviews( $reviews ) ? self::maps_credit_html( self::maps_page_url( $summary ) ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Tell whether any of these reviews came from Google: synced, marked as a Google review, or carrying a Google link.
	 *
	 * @param array<int, array<string, mixed>> $reviews Review DTO list.
	 */
	public static function has_google_reviews( array $reviews ): bool {
		foreach ( $reviews as $review ) {
			if ( ! empty( $review['verified_google'] ) || ! empty( $review['review_url'] ) || in_array( (string) ( $review['source'] ?? '' ), array( 'places_api', 'serpapi' ), true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Address of the business on Google Maps. A sync can save Google's review search address instead (search.google.com),
	 * so that one is turned into the matching Google Maps address.
	 *
	 * @param array<string, mixed> $summary Place summary stats.
	 */
	public static function maps_page_url( array $summary ): string {
		$url   = trim( (string) ( $summary['google_maps_uri'] ?? '' ) );
		$parts = '' !== $url ? wp_parse_url( $url ) : array();
		if ( ! is_array( $parts ) || 'search.google.com' !== strtolower( (string) ( $parts['host'] ?? '' ) ) ) {
			return $url;
		}
		parse_str( (string) ( $parts['query'] ?? '' ), $query );
		$place_id = is_string( $query['placeid'] ?? null ) ? $query['placeid'] : '';
		if ( '' === $place_id ) {
			return $url;
		}
		// Google opens the place by its ID; the name is only the text it falls back to.
		$name = trim( (string) ( $summary['place_name'] ?? '' ) );
		return 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode( '' !== $name ? $name : 'Google' ) . '&query_place_id=' . rawurlencode( $place_id );
	}

	/**
	 * The "View on Google Maps" link under the reviews, which is also the credit Google asks for. Google wants its name as it is, so the name is never translated.
	 *
	 * @param string $url The business's Google Maps link; without one only the name is shown.
	 */
	public static function maps_credit_html( string $url = '' ): string {
		$name = '<span translate="no" class="notranslate">Google Maps</span>';
		$href = '' !== $url ? esc_url( $url ) : '';
		if ( '' === $href ) {
			return '<p class="gf-maps-credit">' . $name . '</p>';
		}
		return sprintf(
			'<p class="gf-maps-credit"><a class="gf-maps-link" href="%s" target="_blank" rel="noopener noreferrer">%s</a></p>',
			$href,
			/* translators: %s: the name "Google Maps" (never translated) */
			sprintf( esc_html__( 'View on %s', 'gimmefive' ), $name )
		);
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
		$reviews       = self::floating_reviews( $design );
		// A widget with no reviews and no score would only show an empty drawer, so it is left out.
		if ( empty( $reviews ) && (int) $summary['total_count'] <= 0 ) {
			return '';
		}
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
		// Show the drawer heading only when at least one review in the drawer shows the badge.
		$show_heading  = count( array_filter( $reviews, array( __CLASS__, 'show_verified_badge' ) ) ) > 0;
		// The stack order is a setting, so the badge can sit above or below chat and cookie widgets.
		$z_index       = max( 1, min( 2147483647, absint( $design['floating_z_index'] ?? 9990 ) ) );
		$vars          = self::build_css_vars( $args ) . sprintf( '--gf-float-bottom:%dpx;--gf-float-z:%d;', $bottom_offset, $z_index );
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
		<div class="<?php echo esc_attr( implode( ' ', $float_classes ) ); ?>" style="<?php echo esc_attr( $vars ); ?>" data-gf-floating="1">
			<button type="button" class="gf-floating-pill" aria-expanded="false" aria-controls="gf-floating-drawer">
				<span class="gf-google-g" aria-hidden="true"><?php echo self::google_g_svg( 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				<?php // With no reviews counted yet, show a plain label instead of a score and stars. ?>
				<?php if ( (int) $summary['total_count'] > 0 ) : ?>
					<span class="gf-floating-score"><?php echo esc_html( number_format( (float) $summary['avg_rating'], 1 ) ); ?></span>
					<span class="gf-stars-inline"><?php echo self::render_stars( (float) $summary['avg_rating'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
					<span class="gf-floating-count">(<?php echo esc_html( number_format_i18n( (int) $summary['total_count'] ) ); ?>)</span>
				<?php else : ?>
					<span class="gf-floating-score"><?php esc_html_e( 'Reviews', 'gimmefive' ); ?></span>
				<?php endif; ?>
			</button>
			<div id="gf-floating-drawer" class="gf-floating-drawer" role="dialog" aria-label="<?php esc_attr_e( 'Google reviews', 'gimmefive' ); ?>" hidden>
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
				<?php echo $args['maps_link'] && self::has_google_reviews( $reviews ) ? self::maps_credit_html( self::maps_page_url( $summary ) ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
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
	 * The five reviews in the floating drawer, kept in a cache that empties itself whenever a review or setting changes.
	 *
	 * @param array<string, mixed> $design Saved design settings.
	 * @return array<int, array<string, mixed>>
	 */
	private static function floating_reviews( array $design ): array {
		// The drawer uses the site-wide filters and pinning from the Design tab.
		$query = array_merge(
			array(
				'limit'        => 5,
				'min_rating'   => absint( $design['floating_min_rating'] ?? 4 ),
				'only_visible' => true,
			),
			self::build_query_filters( self::merge_attributes( array(), $design ), $design )
		);
		// The cache version changes on every review or settings change, so a stale copy is never used.
		$key    = 'gimmefive_float_' . md5( (string) wp_json_encode( array( $query, GimmeFive_Repository::get_cache_version() ) ) );
		$cached = get_transient( $key );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$result = GimmeFive_Repository::query_reviews( $query );
		set_transient( $key, $result['items'], 12 * HOUR_IN_SECONDS );
		return $result['items'];
	}

	/**
	 * Render a compact summary badge layout through the badge template (theme copy first).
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

		$count = (int) $summary['total_count'];
		$gf    = array(
			'summary'          => $summary,
			'args'             => $args,
			'bare'             => $is_bare,
			'wrap_class'       => implode( ' ', $badge_classes ),
			// Bare markup prints no inline CSS variables.
			'style_attr'       => $is_bare ? '' : ' style="' . esc_attr( $vars ) . '"',
			'google_icon_html' => self::google_g_svg( 26 ),
			'has_reviews'      => $count > 0,
			'score_text'       => number_format( (float) $summary['avg_rating'], 1 ),
			'stars_html'       => $count > 0 ? self::render_stars( (float) $summary['avg_rating'], $is_bare ) : '',
			'count'            => $count,
			/* translators: %s: formatted review count */
			'count_text'       => sprintf( _n( 'Based on %s review', 'Based on %s reviews', $count, 'gimmefive' ), number_format_i18n( $count ) ),
			'link_url'         => $maps_url,
			'credit_html'      => $count > 0 && ! empty( $args['maps_link'] ) ? self::maps_credit_html( self::maps_page_url( $summary ) ) : '',
		);

		/**
		 * Change the badge's HTML after the template has run.
		 *
		 * @param string               $html Badge HTML.
		 * @param array<string, mixed> $gf   Values the template used.
		 */
		return (string) apply_filters( 'gimmefive_badge_html', GimmeFive_Templates::render( 'badge', $gf ), $gf );
	}

	/**
	 * Render the top rating summary bar above Grid/Carousel/List layouts through the summary template (theme copy first).
	 *
	 * @param array<string, mixed> $summary Place summary stats.
	 * @param array<string, mixed> $args    Merged display settings.
	 */
	private static function render_summary_bar( array $summary, array $args ): string {
		$bare  = 'bare' === ( $args['markup'] ?? '' );
		$count = (int) $summary['total_count'];
		$gf    = array(
			'summary'          => $summary,
			'args'             => $args,
			'bare'             => $bare,
			'google_icon_html' => self::google_g_svg( 22 ),
			'has_reviews'      => $count > 0,
			'score_text'       => number_format( (float) $summary['avg_rating'], 1 ),
			'stars_html'       => $count > 0 ? self::render_stars( (float) $summary['avg_rating'], $bare ) : '',
			'count'            => $count,
			/* translators: %s: review count */
			'total_text'       => sprintf( _n( '(%s Google review)', '(%s Google reviews)', $count, 'gimmefive' ), number_format_i18n( $count ) ),
			'write_url'        => GimmeFive_Options::get_google_write_review_url(),
			'breakdown'        => array(),
			'breakdown_note'   => '',
		);

		// The breakdown bars are only built when the widget asks for them.
		if ( ! empty( $args['breakdown'] ) ) {
			$breakdown              = self::build_breakdown( $count );
			$gf['breakdown']        = $breakdown['rows'];
			$gf['breakdown_note']   = $breakdown['note'];
		}

		/**
		 * Change the summary bar's HTML after the template has run.
		 *
		 * @param string               $html Summary bar HTML.
		 * @param array<string, mixed> $gf   Values the template used.
		 */
		return (string) apply_filters( 'gimmefive_summary_html', GimmeFive_Templates::render( 'summary', $gf ), $gf );
	}

	/**
	 * Build the rating breakdown rows (5 stars down to 1) from the reviews stored on this site, with a note when Google counts more.
	 *
	 * @param int $google_total Review count shown in the summary bar.
	 * @return array{rows:array<int, array<string, mixed>>, note:string}
	 */
	public static function build_breakdown( int $google_total ): array {
		$local  = GimmeFive_Repository::get_local_aggregate();
		$counts = (array) ( $local['star_counts'] ?? array() );
		$total  = (int) ( $local['count'] ?? 0 );
		// No stored, visible, verified reviews means there is nothing honest to draw.
		if ( $total <= 0 ) {
			return array(
				'rows' => array(),
				'note' => '',
			);
		}
		$rows = array();
		for ( $stars = 5; $stars >= 1; $stars-- ) {
			$n       = absint( $counts[ $stars ] ?? 0 );
			$percent = (int) round( 100 * $n / $total );
			$rows[]  = array(
				'stars'        => $stars,
				'count'        => $n,
				'percent'      => $percent,
				/* translators: %d: number of stars, 1 to 5 */
				'label'        => sprintf( _n( '%d star', '%d stars', $stars, 'gimmefive' ), $stars ),
				/* translators: %d: percentage of reviews */
				'percent_text' => sprintf( __( '%d%%', 'gimmefive' ), $percent ),
			);
		}
		// The bars come from reviews stored here, so say so when Google's total is larger.
		$note = '';
		if ( $google_total > $total ) {
			/* translators: %s: number of reviews stored on this site */
			$note = sprintf( _n( 'Based on the %s review shown on this site.', 'Based on the %s reviews shown on this site.', $total, 'gimmefive' ), number_format_i18n( $total ) );
		}
		return array(
			'rows' => $rows,
			'note' => $note,
		);
	}

	/**
	 * Decide whether one review shows the Verified Google badge: only a review with a link to its Google page does, so visitors can always check it.
	 *
	 * @param array<string, mixed> $review Review DTO from format_review.
	 */
	public static function show_verified_badge( array $review ): bool {
		// 'hide' switches the badge off for the whole site; every other saved value follows the link rule.
		$design = GimmeFive_Options::get_group( GimmeFive_Options::OPT_DESIGN );
		if ( 'hide' === (string) ( $design['verified_badge_mode'] ?? 'flagged' ) ) {
			return false;
		}
		return '' !== GimmeFive_Repository::sanitize_review_url( (string) ( $review['review_url'] ?? '' ) );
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
			return sprintf( _n( '%d day ago', '%d days ago', $days, 'gimmefive' ), $days );
		}
		if ( $days < 14 ) {
			return __( 'a week ago', 'gimmefive' );
		}
		if ( $days < 30 ) {
			$weeks = (int) floor( $days / 7 );
			/* translators: %d: number of weeks. */
			return sprintf( _n( '%d week ago', '%d weeks ago', $weeks, 'gimmefive' ), $weeks );
		}
		if ( $days < 60 ) {
			return __( 'a month ago', 'gimmefive' );
		}
		if ( $days < 365 ) {
			$months = (int) floor( $days / 30.44 );
			/* translators: %d: number of months. */
			return sprintf( _n( '%d month ago', '%d months ago', $months, 'gimmefive' ), $months );
		}
		if ( $days < 730 ) {
			return __( 'a year ago', 'gimmefive' );
		}
		$years = (int) floor( $days / 365.25 );
		/* translators: %d: number of years. */
		return sprintf( _n( '%d year ago', '%d years ago', $years, 'gimmefive' ), $years );
	}

	/**
	 * Render a single review card through the card template (theme copy first), with filters for small changes.
	 *
	 * @param array<string, mixed> $review Review DTO.
	 * @param array<string, mixed> $args   Display args.
	 */
	public static function render_card( array $review, array $args ): string {
		/**
		 * Change one review's values before its card is built (for example to shorten a name).
		 *
		 * @param array<string, mixed> $review Review values from the database.
		 * @param array<string, mixed> $args   Widget settings.
		 */
		$review = (array) apply_filters( 'gimmefive_review_data', $review, $args );
		$gf     = self::card_values( $review, $args );

		/**
		 * Change one card's HTML after the template has run.
		 *
		 * @param string               $html   Card HTML.
		 * @param array<string, mixed> $review Review values.
		 * @param array<string, mixed> $args   Widget settings.
		 * @param array<string, mixed> $gf     Values the template used.
		 */
		return (string) apply_filters( 'gimmefive_card_html', GimmeFive_Templates::render( 'card', $gf ), $review, $args, $gf );
	}

	/**
	 * Prepare every value the card template prints: raw values plus ready, escaped *_html pieces.
	 *
	 * @param array<string, mixed> $review Review DTO.
	 * @param array<string, mixed> $args   Display args.
	 * @return array<string, mixed>
	 */
	public static function card_values( array $review, array $args ): array {
		$author = (string) ( $review['author_name'] ?? '' );
		$author = '' !== trim( $author ) ? $author : __( 'Google User', 'gimmefive' );
		$rating = max( 1, min( 5, (int) ( $review['rating'] ?? 5 ) ) );
		$text   = trim( (string) ( $review['review_text'] ?? '' ) );
		$date   = (string) ( $review['review_date'] ?? '' );
		$reply  = trim( (string) ( $review['owner_reply'] ?? '' ) );
		$limit  = (int) ( $args['excerpt_limit'] ?? 160 );
		$bare   = 'bare' === ( $args['markup'] ?? '' );
		// The keyword is only marked in the text when the widget asks for it.
		$mark   = ! empty( $args['highlight'] ) ? (string) ( $args['keyword'] ?? '' ) : '';

		// Long text is cut at the end of a whole word, never in the middle of one.
		$is_long = $limit > 0 && mb_strlen( $text ) > $limit;
		$short   = $is_long ? self::cut_at_word( $text, $limit ) : $text;
		// A unique id ties the Read more button to the full text for screen readers.
		$full_id = 'gf-rt-' . (int) ( $review['id'] ?? 0 ) . '-' . ( ++self::$card_counter );

		// The owner's reply is folded behind Read more too, so it cannot make one card much taller than the others.
		// With a limit of 0 (always show the full text) nothing is folded.
		$reply_folded = '' !== $reply && $limit > 0;
		$reply_id     = $full_id . '-reply';
		$more_ids     = trim( ( $is_long ? $full_id : '' ) . ' ' . ( $reply_folded ? $reply_id : '' ) );

		// Guessed dates stay relative, and the chosen mode decides whether a date shows at all.
		$date_mode      = (string) ( $args['date_display'] ?? 'google' );
		$date_approx    = ! empty( $review['date_approx'] );
		$formatted_date = self::format_review_date( $date, $date_approx, $date_mode );

		$card_class = 'gf-card' . ( ! empty( $review['pinned'] ) ? ' gf-card-pinned' : '' );

		return array(
			'review'      => $review,
			'args'        => $args,
			'bare'        => $bare,
			'id'          => (int) ( $review['id'] ?? 0 ),
			'card_class'  => $card_class,
			'author'      => $author,
			'rating'      => $rating,
			'text'        => $text,
			'short'       => $short,
			'is_long'     => $is_long,
			'full_id'     => $full_id,
			'has_more'    => $is_long || $reply_folded,
			'more_ids'    => $more_ids,
			'reply_folded' => $reply_folded,
			'reply_id'    => $reply_id,
			'reply'       => $reply,
			'date_text'   => $formatted_date,
			'pinned'      => ! empty( $review['pinned'] ),
			'show_avatar' => ! empty( $args['show_avatars'] ),
			'avatar_html' => ! empty( $args['show_avatars'] ) ? self::render_single_avatar( array_merge( $review, array( 'author_name' => $author ) ), 40, $bare ) : '',
			'date_html'   => self::date_html( $date, $date_approx, $date_mode, $formatted_date ),
			'badge_html'  => self::show_verified_badge( $review ) ? self::verified_badge_html( (string) ( $review['review_url'] ?? '' ) ) : '',
			'stars_html'  => self::render_stars( $rating, $bare ),
			'text_html'   => self::text_to_html( $text, $mark ),
			'short_html'  => self::text_to_html( $short, $mark ),
			'reply_html'  => nl2br( esc_html( $reply ) ),
		);
	}

	/**
	 * Build the card's <time> element; Google-style dates also carry the review time so cached pages can update them in the browser.
	 *
	 * @param string $date           Stored review date.
	 * @param bool   $approx         True when the date was guessed from text.
	 * @param string $mode           google, exact or hide.
	 * @param string $formatted_date Text already worked out for the card.
	 */
	public static function date_html( string $date, bool $approx, string $mode, string $formatted_date ): string {
		if ( '' === $formatted_date ) {
			return '';
		}
		$attrs = '';
		// A datetime is only trustworthy for a real date, never for one guessed from text.
		if ( ! $approx && 'hide' !== $mode ) {
			$attrs .= ' datetime="' . esc_attr( substr( $date, 0, 10 ) ) . '"';
		}
		// Relative dates note the review time and the time the page was built, so the script can fix them on old cached pages.
		if ( 'exact' !== $mode || $approx ) {
			$ts = strtotime( trim( $date ) . ( preg_match( '/(Z|[+-]\d{2}:?\d{2}|UTC)$/i', trim( $date ) ) ? '' : ' UTC' ) );
			if ( false !== $ts ) {
				$attrs .= sprintf( ' data-gf-ts="%d" data-gf-built="%d"', (int) $ts, time() );
			}
		}
		return '<time class="gf-review-date"' . $attrs . '>' . esc_html( $formatted_date ) . '</time>';
	}

	/**
	 * The small Google "G" badge printed on verified reviews, readable by screen readers with or without the plugin stylesheet.
	 * When the review has its own Google link, the badge becomes a link that opens that review on Google in a new tab.
	 *
	 * @param string $review_url The review's own Google link, or empty when there is none.
	 */
	public static function verified_badge_html( string $review_url = '' ): string {
		// Only a clean Google https link turns the badge into a link; anything else keeps the plain icon.
		$review_url = GimmeFive_Repository::sanitize_review_url( $review_url );
		if ( '' !== $review_url ) {
			return sprintf(
				'<a class="gf-verified-badge gf-verified-link" href="%s" target="_blank" rel="noopener noreferrer" aria-label="%s" title="%s">%s</a>',
				esc_url( $review_url ),
				esc_attr__( 'View this review on Google (opens in a new tab)', 'gimmefive' ),
				esc_attr__( 'View this review on Google', 'gimmefive' ),
				self::google_g_svg( 16 )
			);
		}
		return sprintf(
			'<span class="gf-verified-badge" role="img" aria-label="%s" title="%s">%s</span>',
			esc_attr__( 'Verified Google review', 'gimmefive' ),
			esc_attr__( 'Verified Google Review', 'gimmefive' ),
			self::google_g_svg( 16 )
		);
	}

	/**
	 * Escape review text for the page, keep its line breaks, and optionally wrap a keyword in <mark class="gf-mark">.
	 *
	 * @param string $text    Plain review text.
	 * @param string $keyword Word or phrase to mark; empty marks nothing.
	 */
	public static function text_to_html( string $text, string $keyword = '' ): string {
		$keyword = trim( $keyword );
		// Very short keywords would mark letters inside many words, so they are left alone.
		if ( mb_strlen( $keyword ) < 2 ) {
			return nl2br( esc_html( $text ) );
		}
		// Split the plain text around each match, so keywords with ' " or & match too.
		$pieces = preg_split( '/(' . preg_quote( $keyword, '/' ) . ')/iu', $text, -1, PREG_SPLIT_DELIM_CAPTURE );
		if ( ! is_array( $pieces ) ) {
			// A split that fails keeps the whole text, just without highlights.
			return nl2br( esc_html( $text ) );
		}
		// Every piece is escaped on its own; odd pieces are the matches and get the mark.
		$html = '';
		foreach ( $pieces as $i => $piece ) {
			$html .= 1 === $i % 2 ? '<mark class="gf-mark">' . esc_html( $piece ) . '</mark>' : esc_html( $piece );
		}
		return nl2br( $html );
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
	 * Render 5 inline SVG stars for a rating; a decimal such as 4.6 fills part of a star, and bare markup paints with plain SVG colours.
	 *
	 * @param float $rating Rating from 0 to 5; whole numbers draw whole stars.
	 * @param bool  $bare   True for bare markup (no plugin CSS).
	 */
	public static function render_stars( float $rating, bool $bare = false ): string {
		// Keep one decimal, which is how the average is shown next to the stars.
		$rating = round( max( 0.0, min( 5.0, $rating ) ), 1 );
		$label  = sprintf(
			/* translators: %s: star rating out of 5, for example 4.6 */
			__( '%s out of 5 stars', 'gimmefive' ),
			number_format_i18n( $rating, floor( $rating ) === $rating ? 0 : 1 )
		);
		$path = 'M10 1.5l2.6 5.3 5.9.9-4.3 4.1 1 5.9L10 14.9l-5.2 2.8 1-5.9-4.3-4.1 5.9-.9z';
		// data-rating stays a whole number for older CSS; data-score holds the exact value.
		$out = sprintf(
			'<span class="gf-stars" role="img" aria-label="%s" data-rating="%d" data-score="%s">',
			esc_attr( $label ),
			(int) round( $rating ),
			esc_attr( (string) $rating )
		);
		for ( $i = 1; $i <= 5; $i++ ) {
			// How much of this star is filled, from 0 to 1.
			$fill = max( 0.0, min( 1.0, $rating - ( $i - 1 ) ) );
			// Part-filled star: a faded star with a clipped full star on top, so it works without any CSS.
			if ( $fill > 0.0 && $fill < 1.0 ) {
				$width = round( 20 * $fill, 2 );
				$bg    = $bare ? ' fill="currentColor" fill-opacity="0.25"' : '';
				$fg    = $bare ? ' fill="currentColor"' : '';
				$out  .= '<svg class="gf-star gf-star-partial" width="16" height="16" viewBox="0 0 20 20" aria-hidden="true" focusable="false">'
					. '<path class="gf-star-bg" d="' . $path . '"' . $bg . '/>'
					. '<svg width="' . $width . '" height="20" viewBox="0 0 ' . $width . ' 20" overflow="hidden"><path class="gf-star-fg" d="' . $path . '"' . $fg . '/></svg>'
					. '</svg>';
				continue;
			}
			$on  = $fill >= 1.0;
			$cls = $on ? 'gf-star gf-star-on' : 'gf-star gf-star-off';
			// Without the plugin stylesheet, filled stars use the text colour and empty stars are faded, so the rating still reads.
			$paint = $bare ? ( $on ? ' fill="currentColor"' : ' fill="currentColor" fill-opacity="0.25"' ) : '';
			$out  .= '<svg class="' . $cls . '" width="16" height="16" viewBox="0 0 20 20" aria-hidden="true" focusable="false"' . $paint . '><path d="' . $path . '"/></svg>';
		}
		$out .= '</span>';
		return $out;
	}

	/**
	 * Cut review text to at most $limit characters at the end of a whole word and add an ellipsis.
	 *
	 * @param string $text  Full review text.
	 * @param int    $limit Maximum number of characters before the ellipsis.
	 */
	public static function cut_at_word( string $text, int $limit ): string {
		if ( $limit <= 0 || mb_strlen( $text ) <= $limit ) {
			return $text;
		}
		// Take one character more than the limit, so a word that ends exactly at the limit is kept.
		$cut = mb_substr( $text, 0, $limit + 1 );
		// Find the last space or line break; if it is too early (one very long word), cut at the limit instead.
		if ( preg_match( '/^(.*)\s/su', $cut, $m ) && mb_strlen( $m[1] ) >= (int) floor( $limit * 0.6 ) ) {
			$cut = $m[1];
		} else {
			$cut = mb_substr( $text, 0, $limit );
		}
		// Drop trailing spaces and punctuation such as commas before adding the ellipsis.
		$cut = preg_replace( '/[\s,;:\-\x{2013}\x{2014}.]+$/u', '', $cut );
		return (string) $cut . "\u{2026}";
	}

	/**
	 * Small left or right chevron icon for the carousel buttons.
	 *
	 * @param string $dir left or right.
	 */
	private static function chevron_svg( string $dir ): string {
		$d = 'left' === $dir ? 'M15 18l-6-6 6-6' : 'M9 6l6 6-6 6';
		return '<svg width="20" height="20" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="' . $d . '" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
	}

	/**
	 * What an empty widget prints: nothing for visitors, and a short explanation for people who can edit the page.
	 *
	 * @param array<string, mixed> $args   Merged display settings.
	 * @param array<string, mixed> $design Saved design settings.
	 */
	private static function render_empty_state( array $args, array $design ): string {
		// Visitors never see a message about settings.
		if ( ! current_user_can( 'edit_posts' ) ) {
			return '';
		}
		// List the settings that can narrow the reviews down, so the editor knows what to change.
		$reasons = array();
		if ( (int) $args['min_rating'] > 1 ) {
			/* translators: %d: minimum star rating */
			$reasons[] = sprintf( __( 'minimum rating %d stars', 'gimmefive' ), (int) $args['min_rating'] );
		}
		if ( '' !== (string) $args['keyword'] ) {
			/* translators: %s: keyword */
			$reasons[] = sprintf( __( 'keyword "%s"', 'gimmefive' ), (string) $args['keyword'] );
		}
		if ( ! empty( $args['hide_empty'] ) ) {
			$reasons[] = __( 'hide reviews with no text', 'gimmefive' );
		}
		if ( (int) $args['min_length'] > 0 ) {
			/* translators: %d: number of characters */
			$reasons[] = sprintf( __( 'hide reviews shorter than %d characters', 'gimmefive' ), (int) $args['min_length'] );
		}
		if ( '' !== trim( (string) ( $design['hide_words'] ?? '' ) ) ) {
			$reasons[] = __( 'hidden words', 'gimmefive' );
		}
		if ( '' !== trim( (string) ( $design['hide_reviewers'] ?? '' ) ) ) {
			$reasons[] = __( 'hidden reviewers', 'gimmefive' );
		}
		$message = empty( $reasons )
			? __( 'No reviews to show yet. Visitors see nothing here until reviews are added.', 'gimmefive' )
			/* translators: %s: list of filters */
			: sprintf( __( 'No reviews match this widget, so visitors see nothing here. Filters in use: %s.', 'gimmefive' ), implode( ', ', $reasons ) );

		$classes = array( 'gf-wrap', 'gf-layout-' . $args['layout'], 'gf-empty-wrap' );
		if ( 'bare' === $args['markup'] ) {
			$classes[] = 'gf-bare';
		}
		return sprintf(
			'<div class="%s"><p class="gf-empty gf-empty-admin"><strong>%s</strong> %s</p></div>',
			esc_attr( implode( ' ', $classes ) ),
			esc_html__( 'Only editors see this:', 'gimmefive' ),
			esc_html( $message )
		);
	}

	/**
	 * Turn merged display settings and the Design tab filters into extra query arguments (text filters, hidden words and reviewers, pinning).
	 *
	 * @param array<string, mixed> $args   Merged display settings.
	 * @param array<string, mixed> $design Saved design settings.
	 * @return array<string, mixed>
	 */
	public static function build_query_filters( array $args, array $design ): array {
		return array(
			'min_length'      => max( ! empty( $args['hide_empty'] ) ? 1 : 0, (int) ( $args['min_length'] ?? 0 ) ),
			'exclude_words'   => self::split_list( (string) ( $design['hide_words'] ?? '' ) ),
			'exclude_authors' => self::split_list( (string) ( $design['hide_reviewers'] ?? '' ) ),
			'pinned_first'    => ! empty( $args['pinned_first'] ),
		);
	}

	/**
	 * Split a comma or line separated list typed by the owner into clean, unique entries (at most 50).
	 */
	public static function split_list( string $raw ): array {
		$parts = preg_split( '/[,\r\n]+/', $raw );
		$out   = array();
		foreach ( (array) $parts as $part ) {
			$part = trim( sanitize_text_field( (string) $part ) );
			if ( '' !== $part ) {
				$out[ mb_strtolower( $part ) ] = $part;
			}
		}
		return array_slice( array_values( $out ), 0, 50 );
	}

	/**
	 * Tell why one review is hidden by the Design tab filters, or return an empty string when it shows (used by the Reviews tab).
	 *
	 * @param array<string, mixed> $review Review DTO.
	 * @param array<string, mixed> $design Saved design settings.
	 */
	public static function filter_reason( array $review, array $design ): string {
		$text = trim( (string) ( $review['review_text'] ?? '' ) );
		$len  = mb_strlen( $text );
		// No text at all.
		if ( ! empty( $design['hide_no_text'] ) && 0 === $len ) {
			return __( 'No text', 'gimmefive' );
		}
		// Shorter than the minimum length.
		$min = (int) ( $design['min_text_length'] ?? 0 );
		if ( $min > 0 && $len < $min ) {
			return __( 'Too short', 'gimmefive' );
		}
		// Contains a hidden word.
		foreach ( self::split_list( (string) ( $design['hide_words'] ?? '' ) ) as $word ) {
			if ( false !== mb_stripos( $text, $word ) ) {
				return __( 'Hidden word', 'gimmefive' );
			}
		}
		// Written by a hidden reviewer.
		$author = mb_strtolower( trim( (string) ( $review['author_name'] ?? '' ) ) );
		foreach ( self::split_list( (string) ( $design['hide_reviewers'] ?? '' ) ) as $name ) {
			if ( mb_strtolower( $name ) === $author ) {
				return __( 'Hidden reviewer', 'gimmefive' );
			}
		}
		return '';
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
		// Auto follows the visitor's light or dark setting on their device.
		if ( ! in_array( $theme, array( 'light', 'dark', 'auto' ), true ) ) {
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

		// Yes/no options: an empty value inherits the Design tab setting.
		$hide_empty   = self::inherit_bool( $atts['hide_empty'] ?? '', ! empty( $design['hide_no_text'] ) );
		$pinned_first = self::inherit_bool( $atts['pinned_first'] ?? '', ! isset( $design['pinned_first'] ) || ! empty( $design['pinned_first'] ) );
		$dots         = self::inherit_bool( $atts['dots'] ?? '', ! isset( $design['carousel_dots'] ) || ! empty( $design['carousel_dots'] ) );
		// Rating breakdown bars under the summary bar: an empty value uses the Design tab setting.
		$breakdown    = self::inherit_bool( $atts['breakdown'] ?? '', ! empty( $design['show_breakdown'] ) );
		// Rating box alignment: an empty or unknown value uses the Design tab setting.
		$bar_align    = sanitize_key( (string) ( $atts['bar_align'] ?? '' ) );
		if ( ! in_array( $bar_align, array( 'split', 'center' ), true ) ) {
			$bar_align = 'center' === (string) ( $design['bar_align'] ?? 'split' ) ? 'center' : 'split';
		}
		// "View on Google Maps" link: an empty value uses the Design tab setting, which is on until the owner turns it off.
		$maps_link    = self::inherit_bool( $atts['maps_link'] ?? '', ! isset( $design['show_maps_link'] ) || ! empty( $design['show_maps_link'] ) );
		// Marking the keyword in review text is off unless the widget turns it on.
		$highlight    = self::inherit_bool( $atts['highlight'] ?? '', false );

		// Minimum text length: an empty value inherits the Design tab setting.
		$min_length = ( ! isset( $atts['min_length'] ) || '' === (string) $atts['min_length'] )
			? absint( $design['min_text_length'] ?? 0 )
			: absint( $atts['min_length'] );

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
			'hide_empty'    => $hide_empty,
			'min_length'    => min( 500, $min_length ),
			'pinned_first'  => $pinned_first,
			'dots'          => $dots,
			'breakdown'     => $breakdown,
			'bar_align'     => $bar_align,
			'maps_link'     => $maps_link,
			'highlight'     => $highlight,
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
	 * Read a yes/no widget option: empty means "use the default", anything else is read as true or false.
	 *
	 * @param mixed $value   Raw attribute value.
	 * @param bool  $default Value to use when the attribute is empty.
	 */
	private static function inherit_bool( $value, bool $default ): bool {
		if ( null === $value || '' === $value ) {
			return $default;
		}
		return filter_var( $value, FILTER_VALIDATE_BOOLEAN );
	}

	/**
	 * Build scoped CSS custom properties string for a widget wrapper (Auto theme also prints the dark values for the stylesheet to switch to).
	 *
	 * @param array<string, mixed> $args Merged display settings.
	 */
	private static function build_css_vars( array $args ): string {
		$dark = 'dark' === $args['theme'];
		$bg   = $dark ? '#111827' : $args['bg_color'];
		$card = $dark ? '#1f2937' : $args['card_bg_color'];
		$text = $dark ? '#f3f4f6' : $args['text_color'];

		$vars = sprintf(
			'--gf-bg:%s;--gf-card-bg:%s;--gf-text:%s;--gf-star:%s;--gf-star-off:%s;--gf-accent:%s;--gf-radius:%dpx;--gf-cols:%d;',
			esc_attr( $bg ),
			esc_attr( $card ),
			esc_attr( $text ),
			esc_attr( (string) $args['star_color'] ),
			$dark ? '#4b5563' : '#d1d5db',
			esc_attr( (string) $args['accent_color'] ),
			(int) $args['border_radius'],
			(int) $args['columns']
		);
		// Auto theme: the stylesheet swaps to these values when the visitor's device is set to dark.
		if ( 'auto' === $args['theme'] ) {
			$vars .= '--gf-bg-dark:#111827;--gf-card-bg-dark:#1f2937;--gf-text-dark:#f3f4f6;--gf-star-off-dark:#4b5563;';
		}
		return $vars;
	}
}
