<?php
/**
 * Conditional frontend asset loading, [gimmefive_reviews] & loop shortcodes, Load More AJAX, and Gutenberg block.
 *
 * @package GimmeFive
 */

defined( 'ABSPATH' ) || exit;

class GimmeFive_Display {

	private static bool $assets_enqueued = false;
	private static bool $localized       = false;

	/**
	 * Register display hooks, shortcodes, AJAX pagination, Gutenberg block, and floating corner widget.
	 */
	public static function init(): void {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ) );
		add_action( 'init', array( __CLASS__, 'register_block' ) );

		// Primary reviews shortcode and backwards-compatible alias.
		add_shortcode( 'gimmefive_reviews', array( __CLASS__, 'handle_shortcode' ) );
		add_shortcode( 'gimme_five_reviews', array( __CLASS__, 'handle_shortcode' ) );

		// Loop helper shortcodes for Elementor Pro Loop Grids & Gutenberg Query Loops.
		add_shortcode( 'gimmefive_review_stars', array( __CLASS__, 'handle_loop_stars_shortcode' ) );
		add_shortcode( 'gimmefive_review_avatar', array( __CLASS__, 'handle_loop_avatar_shortcode' ) );
		add_shortcode( 'gimmefive_review_meta', array( __CLASS__, 'handle_loop_meta_shortcode' ) );

		// Public AJAX endpoint for optional Load More button.
		add_action( 'wp_ajax_gimmefive_load_more_reviews', array( __CLASS__, 'ajax_load_more_reviews' ) );
		add_action( 'wp_ajax_nopriv_gimmefive_load_more_reviews', array( __CLASS__, 'ajax_load_more_reviews' ) );

		add_action( 'wp_footer', array( __CLASS__, 'output_floating_widget' ), 30 );
	}

	/**
	 * Register frontend CSS/JS and eagerly enqueue only if the current post uses reviews.
	 */
	public static function register_assets(): void {
		wp_register_style(
			'gimmefive-frontend',
			GIMMEFIVE_PLUGIN_URL . 'assets/frontend.css',
			array(),
			GIMMEFIVE_VERSION
		);

		wp_register_script(
			'gimmefive-frontend',
			GIMMEFIVE_PLUGIN_URL . 'assets/frontend.js',
			array(),
			GIMMEFIVE_VERSION,
			true
		);
		// Words the script uses to fix "3 days ago" style dates on pages a cache kept for more than a day.
		wp_add_inline_script(
			'gimmefive-frontend',
			'window.gimmeFiveDates = ' . wp_json_encode(
				array(
					'today' => __( 'today', 'gimmefive' ),
					'day'   => __( 'a day ago', 'gimmefive' ),
					'week'  => __( 'a week ago', 'gimmefive' ),
					'month' => __( 'a month ago', 'gimmefive' ),
					'year'  => __( 'a year ago', 'gimmefive' ),
					'lang'  => str_replace( '_', '-', determine_locale() ),
				)
			) . ';',
			'before'
		);

		$design = GimmeFive_Options::get_group( GimmeFive_Options::OPT_DESIGN );
		// The floating badge needs the styles on every page where its page rules let it show.
		if ( ! empty( $design['floating_enabled'] ) && self::floating_shows_here( $design ) ) {
			self::enqueue_frontend_assets();
			return;
		}

		if ( is_singular() ) {
			$post = get_post();
			if ( $post instanceof WP_Post ) {
				$has_sc = has_shortcode( $post->post_content, 'gimmefive_reviews' )
					|| has_shortcode( $post->post_content, 'gimme_five_reviews' )
					|| has_shortcode( $post->post_content, 'gimmefive_review_stars' )
					|| has_shortcode( $post->post_content, 'gimmefive_review_avatar' );
				$has_bl = function_exists( 'has_block' ) && has_block( 'gimmefive/google-reviews', $post );
				if ( $has_sc || $has_bl ) {
					// Pages that use only bare markup get the script but never the plugin stylesheet.
					if ( self::content_needs_styles( $post->post_content ) ) {
						self::enqueue_frontend_assets();
					} else {
						self::enqueue_frontend_script();
					}
				}
			}
		}
	}

	/**
	 * Tell whether post content has any GimmeFive output that uses the plugin styles (anything not set to markup="bare").
	 */
	public static function content_needs_styles( string $content ): bool {
		// Loop helper shortcodes are always styled.
		if ( has_shortcode( $content, 'gimmefive_review_stars' ) || has_shortcode( $content, 'gimmefive_review_avatar' ) ) {
			return true;
		}
		// Each reviews shortcode is styled unless it says markup="bare".
		if ( preg_match_all( '/' . get_shortcode_regex( array( 'gimmefive_reviews', 'gimme_five_reviews' ) ) . '/', $content, $found, PREG_SET_ORDER ) ) {
			foreach ( $found as $sc ) {
				$sc_atts = shortcode_parse_atts( $sc[3] );
				if ( ! is_array( $sc_atts ) || 'bare' !== strtolower( (string) ( $sc_atts['markup'] ?? '' ) ) ) {
					return true;
				}
			}
		}
		// Each block is styled unless its Markup setting is bare.
		if ( function_exists( 'parse_blocks' ) && false !== strpos( $content, 'wp:gimmefive/google-reviews' ) ) {
			foreach ( self::find_review_blocks( parse_blocks( $content ) ) as $block ) {
				if ( 'bare' !== (string) ( $block['attrs']['markup'] ?? '' ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Collect every GimmeFive reviews block in a parsed block tree, including nested ones.
	 *
	 * @param array<int, array<string, mixed>> $blocks Parsed blocks.
	 * @return array<int, array<string, mixed>>
	 */
	private static function find_review_blocks( array $blocks ): array {
		$out = array();
		foreach ( $blocks as $block ) {
			if ( 'gimmefive/google-reviews' === ( $block['blockName'] ?? '' ) ) {
				$out[] = $block;
			}
			// Look inside columns, groups and other container blocks too.
			if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
				$out = array_merge( $out, self::find_review_blocks( $block['innerBlocks'] ) );
			}
		}
		return $out;
	}

	/**
	 * Enqueue only the small frontend script (Read more, carousel arrows, Load More), with no stylesheet; used by bare markup.
	 */
	public static function enqueue_frontend_script(): void {
		wp_enqueue_script( 'gimmefive-frontend' );
	}

	/**
	 * Enqueue frontend CSS and vanilla JS on demand (idempotent).
	 */
	public static function enqueue_frontend_assets(): void {
		if ( self::$assets_enqueued ) {
			return;
		}
		wp_enqueue_style( 'gimmefive-frontend' );
		wp_enqueue_script( 'gimmefive-frontend' );
		// Owner CSS rides after the plugin stylesheet; it is cleaned again here before it is printed.
		$design = GimmeFive_Options::get_group( GimmeFive_Options::OPT_DESIGN );
		$css    = GimmeFive_Options::sanitize_custom_css( (string) ( $design['custom_css'] ?? '' ) );
		if ( '' !== $css ) {
			wp_add_inline_style( 'gimmefive-frontend', $css );
		}
		self::$assets_enqueued = true;
	}

	/**
	 * Localize AJAX Load More config only when a Load More button is actually rendered.
	 */
	public static function localize_load_more_script( bool $with_styles = true ): void {
		// Bare markup needs only the script; styled output needs the stylesheet too.
		if ( $with_styles ) {
			self::enqueue_frontend_assets();
		} else {
			self::enqueue_frontend_script();
		}
		if ( self::$localized ) {
			return;
		}
		// Public data: no nonce is localized, so cached pages never carry an expiring token.
		wp_localize_script(
			'gimmefive-frontend',
			'gimmeFiveFrontend',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'i18n'    => array(
					'loadMore' => __( 'Load More Reviews', 'gimmefive' ),
					'loading'  => __( 'Loading...', 'gimmefive' ),
					'error'    => __( 'Could not load more reviews.', 'gimmefive' ),
					/* translators: %d: number of review cards just added. */
					'loadedOne'  => __( '%d more review loaded.', 'gimmefive' ),
					/* translators: %d: number of review cards just added. */
					'loadedMany' => __( '%d more reviews loaded.', 'gimmefive' ),
				),
			)
		);
		self::$localized = true;
	}

	/**
	 * Render [gimmefive_reviews] shortcode output.
	 *
	 * @param array<string, mixed>|string $atts Shortcode attributes.
	 */
	public static function handle_shortcode( $atts ): string {
		$atts = shortcode_atts(
			array(
				'layout'        => '',
				'min_rating'    => '',
				'limit'         => '',
				'keyword'       => '',
				'columns'       => '',
				'theme'         => '',
				'sort'          => '',
				'load_more'     => '',
				'show_avatars'  => '',
				'show_header'   => '',
				'excerpt_limit' => '',
				// Per-shortcode date style and wrapper classes, both optional.
				'dates'         => '',
				'class'         => '',
				// markup="bare" prints plain HTML with no plugin CSS, for styling in Elementor, the theme or with AI.
				'markup'        => '',
				// Review filters, pinning and carousel dots; empty values use the Design tab settings.
				'hide_empty'    => '',
				'min_length'    => '',
				'pinned_first'  => '',
				'dots'          => '',
				// Rating breakdown bars under the summary bar, and marking the keyword in review text.
				'breakdown'     => '',
				// Rating box alignment: split or center; empty uses the Design tab setting.
				'bar_align'     => '',
				// "View on Google Maps" link: 1 or 0; empty uses the Design tab setting.
				'maps_link'     => '',
				'highlight'     => '',
			),
			is_array( $atts ) ? $atts : array(),
			'gimmefive_reviews'
		);

		// Remove empty shortcode attributes so global Design Tab defaults apply cleanly.
		$clean = array();
		foreach ( $atts as $key => $val ) {
			if ( '' !== $val ) {
				$clean[ $key ] = $val;
			}
		}

		return GimmeFive_Renderer::render( $clean );
	}

	/**
	 * Decide whether a review may be shown: it must be a published gimmefive_review, or the current user can edit it.
	 *
	 * @param int $post_id Review post ID.
	 */
	public static function can_show_review( int $post_id ): bool {
		// Stop early when the ID is not a positive number.
		if ( $post_id <= 0 ) {
			return false;
		}

		// Only reviews of our own post type can ever be shown by these shortcodes.
		$post = get_post( $post_id );
		if ( ! $post || GIMMEFIVE_CPT !== $post->post_type ) {
			return false;
		}

		// Published reviews are public; drafts and other hidden states need edit rights.
		if ( 'publish' === $post->post_status ) {
			return true;
		}

		// Editors and above may preview hidden reviews.
		return current_user_can( 'edit_post', $post_id );
	}

	/**
	 * Render [gimmefive_review_stars] inside a gimmefive_review loop.
	 *
	 * @param array<string, mixed>|string $atts Shortcode attributes.
	 */
	public static function handle_loop_stars_shortcode( $atts ): string {
		$atts    = shortcode_atts( array( 'id' => 0 ), is_array( $atts ) ? $atts : array(), 'gimmefive_review_stars' );
		$post_id = absint( $atts['id'] ) ?: (int) get_the_ID();
		// Return nothing when the review is hidden from this viewer.
		if ( ! self::can_show_review( $post_id ) ) {
			return '';
		}

		self::enqueue_frontend_assets();
		$rating = max( 1, min( 5, absint( get_post_meta( $post_id, 'rating', true ) ) ) );
		return GimmeFive_Renderer::render_stars( $rating );
	}

	/**
	 * Render [gimmefive_review_avatar] inside a gimmefive_review loop.
	 *
	 * @param array<string, mixed>|string $atts Shortcode attributes.
	 */
	public static function handle_loop_avatar_shortcode( $atts ): string {
		$atts    = shortcode_atts(
			array(
				'id'   => 0,
				'size' => 40,
			),
			is_array( $atts ) ? $atts : array(),
			'gimmefive_review_avatar'
		);
		$post_id = absint( $atts['id'] ) ?: (int) get_the_ID();
		// Return nothing when the review is hidden from this viewer.
		if ( ! self::can_show_review( $post_id ) ) {
			return '';
		}

		self::enqueue_frontend_assets();
		$review = GimmeFive_Repository::format_review( $post_id );
		return GimmeFive_Renderer::render_single_avatar( $review, absint( $atts['size'] ) );
	}

	/**
	 * Render [gimmefive_review_meta key="author_name|review_date|owner_reply|rating"] inside a gimmefive_review loop.
	 *
	 * @param array<string, mixed>|string $atts Shortcode attributes.
	 */
	public static function handle_loop_meta_shortcode( $atts ): string {
		$atts    = shortcode_atts(
			array(
				'id'  => 0,
				'key' => 'author_name',
				'raw' => '0',
			),
			is_array( $atts ) ? $atts : array(),
			'gimmefive_review_meta'
		);
		$post_id = absint( $atts['id'] ) ?: (int) get_the_ID();
		// Return nothing when the review is hidden from this viewer.
		if ( ! self::can_show_review( $post_id ) ) {
			return '';
		}

		$allowed_keys = array( 'author_name', 'review_date', 'owner_reply', 'rating', 'review_text', 'keyword_tags' );
		$key          = sanitize_key( (string) $atts['key'] );
		if ( ! in_array( $key, $allowed_keys, true ) ) {
			return '';
		}

		$val = (string) get_post_meta( $post_id, $key, true );
		if ( '' === trim( $val ) ) {
			return '';
		}

		if ( 'review_date' === $key && '1' !== (string) $atts['raw'] ) {
			// The stored flag says whether the date was only guessed from text such as "2 months ago".
			$approx = '1' === (string) get_post_meta( $post_id, 'date_approx', true );
			$design = GimmeFive_Options::get_group( GimmeFive_Options::OPT_DESIGN );
			$mode   = (string) ( $design['date_display'] ?? 'google' );
			return esc_html( GimmeFive_Renderer::format_review_date( $val, $approx, $mode ) );
		}

		if ( 'owner_reply' === $key || 'review_text' === $key ) {
			return wp_kses_post( nl2br( esc_html( $val ) ) );
		}

		if ( 'rating' === $key ) {
			return esc_html( (string) max( 1, min( 5, absint( $val ) ) ) );
		}

		return esc_html( $val );
	}

	/**
	 * Keep the Load More page within limits: page 2..200 and per-page 1..50.
	 *
	 * @return array{page:int, per_page:int}
	 */
	public static function clamp_load_more_args( int $page, int $per_page ): array {
		return array(
			'page'     => max( 2, min( 200, $page ) ),
			'per_page' => max( 1, min( 50, $per_page ) ),
		);
	}

	/**
	 * Build the transient key for one Load More page from its inputs and the cache version.
	 *
	 * @param array<string, mixed> $filters Filter values that change the page content.
	 */
	public static function build_load_more_cache_key( int $page, int $per_page, array $filters, int $version ): string {
		// Sort the filters so the same inputs always give the same key.
		ksort( $filters );
		return 'gimmefive_lm_' . md5( serialize( array( $page, $per_page, $filters, $version ) ) );
	}

	/**
	 * Sign one widget's Load More settings so the public endpoint can trust them without a nonce.
	 *
	 * @param array<string, mixed> $args Widget settings that decide what later pages show.
	 * @return array{args:string, sig:string}
	 */
	public static function sign_load_more_args( array $args ): array {
		// Keep the keyword short so a signed blob stays small.
		$args['keyword'] = mb_substr( (string) ( $args['keyword'] ?? '' ), 0, 60 );
		$blob            = base64_encode( (string) wp_json_encode( $args ) );
		return array(
			'args' => $blob,
			'sig'  => hash_hmac( 'sha256', $blob, wp_salt( 'nonce' ) ),
		);
	}

	/**
	 * Check a signed Load More blob and return its settings, or null when the signature does not match.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function verify_load_more_args( string $blob, string $sig ): ?array {
		// Refuse empty or oversized input before any work is done.
		if ( '' === $blob || '' === $sig || strlen( $blob ) > 2048 ) {
			return null;
		}
		// The signature must match the blob exactly, compared in constant time.
		if ( ! hash_equals( hash_hmac( 'sha256', $blob, wp_salt( 'nonce' ) ), $sig ) ) {
			return null;
		}
		$args = json_decode( (string) base64_decode( $blob, true ), true );
		return is_array( $args ) ? $args : null;
	}

	/**
	 * Handle public AJAX Load More pagination for Grid & List layouts (no nonce: the data is public, so the widget settings are signed instead).
	 */
	public static function ajax_load_more_reviews(): void {
		// Only settings that this site signed are accepted; a visitor cannot invent keywords or filters.
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Public data for visitors; the signature below is checked instead of a nonce.
		$blob   = isset( $_POST['args'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['args'] ) ) : '';
		$sig    = isset( $_POST['sig'] ) ? sanitize_key( wp_unslash( (string) $_POST['sig'] ) ) : '';
		$signed = self::verify_load_more_args( $blob, $sig );
		if ( null === $signed ) {
			wp_send_json_error( array( 'message' => 'invalid_request' ), 400 );
		}

		// Clamp the page and per-page values before they are used in a query or cache key.
		$clamped       = self::clamp_load_more_args( absint( $_POST['page'] ?? 2 ), absint( $signed['limit'] ?? 9 ) );
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		$page          = $clamped['page'];
		$limit         = $clamped['per_page'];
		$min_rating    = max( 1, min( 5, absint( $signed['min_rating'] ?? 1 ) ) );
		$keyword       = mb_substr( sanitize_text_field( (string) ( $signed['keyword'] ?? '' ) ), 0, 60 );
		$sort          = sanitize_key( (string) ( $signed['sort'] ?? 'newest' ) );
		$show_avatars  = ! empty( $signed['show_avatars'] );
		$excerpt_limit = max( 0, min( 1000, absint( $signed['excerpt_limit'] ?? 160 ) ) );
		$date_display  = sanitize_key( (string) ( $signed['date_display'] ?? 'google' ) );
		$markup        = 'bare' === ( $signed['markup'] ?? '' ) ? 'bare' : 'styled';
		$hide_empty    = ! empty( $signed['hide_empty'] );
		$min_length    = max( 0, min( 500, absint( $signed['min_length'] ?? 0 ) ) );
		// Older pages signed before 1.8.1 have no pinned value; they keep the Design tab setting.
		$design        = GimmeFive_Options::get_group( GimmeFive_Options::OPT_DESIGN );
		$pinned_first  = array_key_exists( 'pinned_first', $signed ) ? ! empty( $signed['pinned_first'] ) : ! empty( $design['pinned_first'] );
		// Pages signed before 1.8.2 have no highlight value, so nothing is marked on them.
		$highlight     = ! empty( $signed['highlight'] );

		// Only the sorts that support paging are allowed.
		if ( ! in_array( $sort, array( 'newest', 'highest' ), true ) ) {
			$sort = 'newest';
		}
		// Unknown date styles fall back to Google style.
		if ( ! in_array( $date_display, array( 'google', 'exact', 'hide' ), true ) ) {
			$date_display = 'google';
		}

		// Serve the saved page when it is still fresh for this cache version (keys are limited to settings the site signed).
		$filters   = array(
			'min_rating'    => $min_rating,
			'keyword'       => $keyword,
			'sort'          => $sort,
			'show_avatars'  => $show_avatars ? '1' : '0',
			'excerpt_limit' => $excerpt_limit,
			'date_display'  => $date_display,
			'markup'        => $markup,
			'hide_empty'    => $hide_empty ? '1' : '0',
			'min_length'    => $min_length,
			'pinned_first'  => $pinned_first ? '1' : '0',
			'highlight'     => $highlight ? '1' : '0',
		);
		$cache_key = self::build_load_more_cache_key( $page, $limit, $filters, GimmeFive_Repository::get_cache_version() );
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) && isset( $cached['html'], $cached['page'], $cached['has_more'] ) ) {
			wp_send_json_success( $cached );
		}

		// Later pages use the same filters as the first page; hidden words and reviewers come from the Design tab.
		$result = GimmeFive_Repository::query_reviews(
			array_merge(
				array(
					'limit'        => $limit,
					'paged'        => $page,
					'min_rating'   => $min_rating,
					'keyword'      => $keyword,
					'sort'         => $sort,
					'only_visible' => true,
				),
				GimmeFive_Renderer::build_query_filters(
					array(
						'hide_empty'   => $hide_empty,
						'min_length'   => $min_length,
						'pinned_first' => $pinned_first,
					),
					$design
				)
			)
		);

		// Send only reviews that are both published and visible.
		$items = array();
		foreach ( $result['items'] as $item ) {
			if ( ! empty( $item['is_visible'] ) && 'publish' === ( $item['post_status'] ?? '' ) ) {
				$items[] = $item;
			}
		}

		// Later pages use the same date style and markup mode as the first page of this widget.
		$html = GimmeFive_Renderer::render_cards_html(
			$items,
			array(
				'show_avatars'  => $show_avatars ? '1' : '0',
				'excerpt_limit' => (string) $excerpt_limit,
				'date_display'  => $date_display,
				'markup'        => $markup,
				'keyword'       => $keyword,
				'highlight'     => $highlight ? '1' : '0',
			)
		);

		$payload = array(
			'html'     => $html,
			'page'     => $page,
			'has_more' => $page < $result['max_pages'],
		);

		// Pages past the last one are not saved, so a script cannot fill the cache with empty pages.
		if ( $page <= max( 1, (int) $result['max_pages'] ) ) {
			// Keep the rendered page for 10 minutes; a review change bumps the cache version and makes it stale sooner.
			set_transient( $cache_key, $payload, 10 * MINUTE_IN_SECONDS );
		}

		wp_send_json_success( $payload );
	}

	/**
	 * Register the no-build Gutenberg block using wp.blocks + wp.serverSideRender.
	 */
	public static function register_block(): void {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}

		wp_register_script(
			'gimmefive-block-editor',
			GIMMEFIVE_PLUGIN_URL . 'assets/block.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-server-side-render', 'wp-i18n' ),
			GIMMEFIVE_VERSION,
			true
		);

		// Let translation files (languages/gimmefive-{locale}-{hash}.json) translate the block's labels.
		if ( function_exists( 'wp_set_script_translations' ) ) {
			wp_set_script_translations( 'gimmefive-block-editor', 'gimmefive', GIMMEFIVE_PLUGIN_DIR . 'languages' );
		}

		wp_register_style(
			'gimmefive-frontend',
			GIMMEFIVE_PLUGIN_URL . 'assets/frontend.css',
			array(),
			GIMMEFIVE_VERSION
		);

		register_block_type(
			'gimmefive/google-reviews',
			array(
				'api_version'     => 2,
				'editor_script'   => 'gimmefive-block-editor',
				'editor_style'    => 'gimmefive-frontend',
				'render_callback' => array( __CLASS__, 'render_block' ),
				'attributes'      => array(
					'layout'        => array(
						'type'    => 'string',
						'default' => '',
					),
					'min_rating'    => array(
						'type'    => 'number',
						'default' => 1,
					),
					'limit'         => array(
						'type'    => 'number',
						'default' => 6,
					),
					'keyword'       => array(
						'type'    => 'string',
						'default' => '',
					),
					'columns'       => array(
						'type'    => 'number',
						'default' => 0,
					),
					'theme'         => array(
						'type'    => 'string',
						'default' => '',
					),
					'sort'          => array(
						'type'    => 'string',
						'default' => 'newest',
					),
					'load_more'     => array(
						'type'    => 'boolean',
						'default' => false,
					),
					'show_avatars'  => array(
						'type'    => 'string',
						'default' => '',
					),
					'show_header'   => array(
						'type'    => 'string',
						'default' => '',
					),
					'excerpt_limit' => array(
						'type'    => 'string',
						'default' => '',
					),
					// Review date style for this block only (google, exact or hide; blank = global design setting).
					'dates'         => array(
						'type'    => 'string',
						'default' => '',
					),
					// Extra CSS class names for this block only (cleaned again by the renderer).
					'extra_class'   => array(
						'type'    => 'string',
						'default' => '',
					),
					// Markup mode for this block: styled (default) or bare (plain HTML, no plugin CSS).
					'markup'        => array(
						'type'    => 'string',
						'default' => '',
					),
					// Review filters, pinning and carousel dots ('' = Design tab setting, '1' = yes, '0' = no).
					'hide_empty'    => array(
						'type'    => 'string',
						'default' => '',
					),
					'min_length'    => array(
						'type'    => 'string',
						'default' => '',
					),
					'pinned_first'  => array(
						'type'    => 'string',
						'default' => '',
					),
					'dots'          => array(
						'type'    => 'string',
						'default' => '',
					),
					// Rating breakdown bars and keyword marking ('' = default, '1' = yes, '0' = no).
					'breakdown'     => array(
						'type'    => 'string',
						'default' => '',
					),
					// "View on Google Maps" link ('' = default, '1' = show, '0' = hide).
					'maps_link'     => array(
						'type'    => 'string',
						'default' => '',
					),
					// Rating box alignment ('' = default, 'split' or 'center').
					'bar_align'     => array(
						'type'    => 'string',
						'default' => '',
					),
					'highlight'     => array(
						'type'    => 'string',
						'default' => '',
					),
				),
			)
		);
	}

	/**
	 * Server-side render callback for the Gutenberg block.
	 *
	 * @param array<string, mixed> $attributes Block attributes.
	 */
	public static function render_block( array $attributes ): string {
		$clean = array();
		foreach ( $attributes as $key => $val ) {
			if ( '' === $val || null === $val ) {
				continue;
			}
			if ( 'columns' === $key && 0 === (int) $val ) {
				continue;
			}
			if ( 'load_more' === $key ) {
				$clean[ $key ] = ! empty( $val ) ? '1' : '0';
				continue;
			}
			$clean[ $key ] = $val;
		}
		return GimmeFive_Renderer::render( $clean );
	}

	/**
	 * Output the Floating Corner Widget in wp_footer if enabled.
	 */
	public static function output_floating_widget(): void {
		if ( is_admin() ) {
			return;
		}
		// Page rules on the Design tab can keep the badge off this page.
		if ( ! self::floating_shows_here( GimmeFive_Options::get_group( GimmeFive_Options::OPT_DESIGN ) ) ) {
			return;
		}
		echo GimmeFive_Renderer::render_floating_widget(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Decide whether the floating badge may show on the page being viewed, from the Design tab page rules and the shop-page setting.
	 *
	 * @param array<string, mixed> $design Saved design settings.
	 */
	public static function floating_shows_here( array $design ): bool {
		$show = true;

		// WooCommerce cart, checkout and account pages are kept clear when the owner asks for it.
		if ( ! empty( $design['floating_hide_shop'] ) ) {
			foreach ( array( 'is_cart', 'is_checkout', 'is_account_page' ) as $shop_check ) {
				if ( function_exists( $shop_check ) && call_user_func( $shop_check ) ) {
					$show = false;
				}
			}
		}

		// "Only" and "except" lists compare the page ID and the path of the address.
		$mode  = (string) ( $design['floating_pages_mode'] ?? 'all' );
		$rules = GimmeFive_Options::sanitize_page_rules( (string) ( $design['floating_pages'] ?? '' ) );
		if ( $show && 'all' !== $mode && ! empty( $rules ) ) {
			$matches = self::page_matches_rules( $rules );
			$show    = 'only' === $mode ? $matches : ! $matches;
		}

		/**
		 * Last word on whether the floating badge shows on this page.
		 *
		 * @param bool                 $show   True when it will show.
		 * @param array<string, mixed> $design Saved design settings.
		 */
		return (bool) apply_filters( 'gimmefive_show_floating', $show, $design );
	}

	/**
	 * Tell whether the page being viewed matches any page rule (an ID, an exact path, or a path ending in * that matches everything under it).
	 *
	 * @param array<int, string> $rules Cleaned rules from sanitize_page_rules().
	 */
	public static function page_matches_rules( array $rules ): bool {
		$page_id = is_singular() || is_front_page() || is_home() ? (int) get_queried_object_id() : 0;
		$uri     = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$path    = '/' . trim( (string) wp_parse_url( $uri, PHP_URL_PATH ), '/' );
		$path    = '/' === $path ? '/' : $path . '/';
		return self::path_matches_rules( $rules, $page_id, $path );
	}

	/**
	 * Compare one page ID and path with the rules; kept separate so it can be tested without a request.
	 *
	 * @param array<int, string> $rules   Cleaned rules.
	 * @param int                $page_id Page or post ID being viewed (0 when none).
	 * @param string             $path    Path being viewed, like /contact/ or / for the home page.
	 */
	public static function path_matches_rules( array $rules, int $page_id, string $path ): bool {
		foreach ( $rules as $rule ) {
			// A number matches the page or post with that ID.
			if ( ctype_digit( $rule ) ) {
				if ( $page_id > 0 && (int) $rule === $page_id ) {
					return true;
				}
				continue;
			}
			// A path ending in * matches that path and everything under it.
			if ( '*' === substr( $rule, -1 ) ) {
				$prefix = substr( $rule, 0, -1 );
				if ( 0 === strpos( $path, $prefix ) ) {
					return true;
				}
				continue;
			}
			if ( $rule === $path ) {
				return true;
			}
		}
		return false;
	}
}
