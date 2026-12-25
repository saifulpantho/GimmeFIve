<?php
/**
 * Branded /review-us/ gateway endpoint, crawler-filtered click tracking, and redirect/welcome card modes.
 *
 * @package GimmeFive
 */

defined( 'ABSPATH' ) || exit;

class GimmeFive_Gateway {

	// Own option for the click count, kept out of the growth settings group.
	public const HITS_OPTION = 'gimmefive_gateway_hits';

	// Seconds before the same visitor can add another counted hit (30 minutes).
	private const HIT_WINDOW = 1800;

	// Most new visitors counted in one hour; real QR traffic stays far below this.
	private const HOURLY_CEILING = 300;

	/**
	 * Register rewrite rules, query vars, and template interception.
	 */
	public static function init(): void {
		// Clear cached option groups whenever any option is written during the request.
		GimmeFive_Options::init();

		add_action( 'init', array( __CLASS__, 'register_rewrite_rule' ) );
		add_action( 'init', array( __CLASS__, 'maybe_flush_rewrites' ), 99 );
		add_filter( 'query_vars', array( __CLASS__, 'add_query_var' ) );
		add_action( 'template_redirect', array( __CLASS__, 'handle_request' ) );
	}

	/**
	 * Register the custom rewrite rule for the configured gateway slug.
	 */
	public static function register_rewrite_rule(): void {
		$growth = GimmeFive_Options::get_group( GimmeFive_Options::OPT_GROWTH );
		$slug   = sanitize_title( (string) ( $growth['gateway_slug'] ?? 'review-us' ) );
		if ( '' === $slug ) {
			$slug = 'review-us';
		}

		add_rewrite_rule(
			'^' . preg_quote( $slug, '/' ) . '/?$',
			'index.php?gimmefive_gateway=1',
			'top'
		);
	}

	/**
	 * Flush rewrite rules once when the gateway slug changes in settings.
	 */
	public static function maybe_flush_rewrites(): void {
		if ( get_option( 'gimmefive_flush_rewrites' ) ) {
			delete_option( 'gimmefive_flush_rewrites' );
			flush_rewrite_rules( false );
		}
	}

	/**
	 * Register gimmefive_gateway as a recognized WordPress query variable.
	 *
	 * @param array<int, string> $vars Existing query vars.
	 * @return array<int, string>
	 */
	public static function add_query_var( array $vars ): array {
		$vars[] = 'gimmefive_gateway';
		return $vars;
	}

	/**
	 * Handle incoming requests to /review-us/ (or custom slug).
	 */
	public static function handle_request(): void {
		// Only handle requests that carry the gateway query variable.
		if ( '1' !== (string) get_query_var( 'gimmefive_gateway' ) ) {
			return;
		}

		$growth = GimmeFive_Options::get_group( GimmeFive_Options::OPT_GROWTH );
		// Disabled gateway: answer with a real 404 instead of rendering or redirecting.
		if ( self::should_send_404( $growth ) ) {
			self::send_not_found();
		}

		$google_url = GimmeFive_Options::get_google_write_review_url();
		$is_preview = ! empty( $_GET['preview'] ) && current_user_can( 'manage_options' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$is_crawler = self::is_crawler_user_agent();

		// Count at most one hit per visitor per window; HEAD, bots and admins are not counted.
		if ( ! $is_preview && self::should_count_hit( self::request_method(), $is_crawler, self::is_admin_user() ) && self::claim_visitor_slot() ) {
			self::increment_click_count();
			do_action( 'gimmefive_gateway_hit', $growth );
		}

		// Prevent search engines from indexing redirect/gateway utility URLs.
		header( 'X-Robots-Tag: noindex, nofollow', true );
		nocache_headers();

		if ( 'redirect' === (string) ( $growth['gateway_mode'] ?? 'card' ) && '' !== $google_url && ! $is_preview ) {
			wp_redirect( $google_url, 302 ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
			exit;
		}

		self::render_welcome_card( $growth, $google_url );
		exit;
	}

	/**
	 * Return the total gateway click count, falling back to the legacy growth field.
	 */
	public static function get_click_count(): int {
		$hits = get_option( self::HITS_OPTION, false );
		// The dedicated option wins once it exists.
		if ( false !== $hits ) {
			return absint( $hits );
		}
		// Sites that never counted since this change still show their old number.
		return self::legacy_click_count();
	}

	/**
	 * Read the click count that older versions stored inside the growth group.
	 */
	private static function legacy_click_count(): int {
		$growth = get_option( GimmeFive_Options::OPT_GROWTH, array() );
		return is_array( $growth ) ? absint( $growth['gateway_click_count'] ?? 0 ) : 0;
	}

	/**
	 * Decide whether a request may add to the count (pure check, no WordPress calls).
	 */
	public static function should_count_hit( string $method, bool $is_crawler, bool $is_admin ): bool {
		// HEAD requests are link checks, not visits.
		if ( 'HEAD' === strtoupper( $method ) ) {
			return false;
		}
		// Bots and logged-in administrators do not count.
		if ( $is_crawler || $is_admin ) {
			return false;
		}
		return true;
	}

	/**
	 * Decide whether the gateway must answer with 404 (pure check on the growth settings).
	 *
	 * @param array<string, mixed> $growth Growth settings.
	 */
	public static function should_send_404( array $growth ): bool {
		return empty( $growth['gateway_enabled'] );
	}

	/**
	 * Build the key that marks one visitor as already counted (IP only, so changing the browser string does not add a count).
	 */
	public static function visitor_key( string $ip ): string {
		return 'gimmefive_gw_' . md5( $ip );
	}

	/**
	 * Cloudflare's published IP ranges, from https://www.cloudflare.com/ips/ (checked December 2026).
	 * Cloudflare rarely changes them; the gimmefive_cloudflare_ip_ranges filter can add new ones without a plugin update.
	 *
	 * @return array<int, string>
	 */
	public static function cloudflare_ranges(): array {
		$ranges = array(
			// IPv4.
			'173.245.48.0/20',
			'103.21.244.0/22',
			'103.22.200.0/22',
			'103.31.4.0/22',
			'141.101.64.0/18',
			'108.162.192.0/18',
			'190.93.240.0/20',
			'188.114.96.0/20',
			'197.234.240.0/22',
			'198.41.128.0/17',
			'162.158.0.0/15',
			'104.16.0.0/13',
			'104.24.0.0/14',
			'172.64.0.0/13',
			'131.0.72.0/22',
			// IPv6.
			'2400:cb00::/32',
			'2606:4700::/32',
			'2803:f800::/32',
			'2405:b500::/32',
			'2405:8100::/32',
			'2a06:98c0::/29',
			'2c0f:f248::/32',
		);
		return array_values( array_filter( array_map( 'strval', (array) apply_filters( 'gimmefive_cloudflare_ip_ranges', $ranges ) ) ) );
	}

	/**
	 * Tell whether an IP address (IPv4 or IPv6) is inside a CIDR range such as 104.16.0.0/13.
	 */
	public static function ip_in_range( string $ip, string $cidr ): bool {
		$parts = explode( '/', $cidr, 2 );
		$net   = @inet_pton( $parts[0] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$addr  = @inet_pton( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		// Bad input, or an IPv4 address checked against an IPv6 range (or the other way round).
		if ( false === $net || false === $addr || strlen( $net ) !== strlen( $addr ) ) {
			return false;
		}
		$bits = isset( $parts[1] ) ? (int) $parts[1] : strlen( $net ) * 8;
		$bits = max( 0, min( strlen( $net ) * 8, $bits ) );
		// Compare whole bytes first, then the leftover bits of the next byte.
		$whole = intdiv( $bits, 8 );
		if ( substr( $net, 0, $whole ) !== substr( $addr, 0, $whole ) ) {
			return false;
		}
		$rest = $bits % 8;
		if ( 0 === $rest ) {
			return true;
		}
		$mask = ( 0xFF << ( 8 - $rest ) ) & 0xFF;
		return ( ord( $net[ $whole ] ) & $mask ) === ( ord( $addr[ $whole ] ) & $mask );
	}

	/**
	 * Return the visitor's IP: the address Cloudflare passes on when "My site is behind Cloudflare" is on and the request really came from Cloudflare, otherwise REMOTE_ADDR.
	 */
	public static function visitor_ip(): string {
		$remote = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['REMOTE_ADDR'] ) ) : '';
		$growth = GimmeFive_Options::get_group( GimmeFive_Options::OPT_GROWTH );
		if ( empty( $growth['behind_cloudflare'] ) || empty( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) {
			return $remote;
		}
		// The CF-Connecting-IP header is trusted only when the request came from a Cloudflare address, because anyone can send that header.
		$from_cloudflare = false;
		foreach ( self::cloudflare_ranges() as $range ) {
			if ( self::ip_in_range( $remote, $range ) ) {
				$from_cloudflare = true;
				break;
			}
		}
		$real = trim( (string) wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		return $from_cloudflare && false !== filter_var( $real, FILTER_VALIDATE_IP ) ? $real : $remote;
	}

	/**
	 * Mark this visitor as counted for the window; return false if they were already counted or the hourly ceiling is reached.
	 */
	private static function claim_visitor_slot(): bool {
		// A request with no browser string is a script, not a customer.
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		if ( '' === trim( $ua ) ) {
			return false;
		}

		// Use the real visitor IP (the Cloudflare setting is read here); other proxies can pass it through the filter.
		$ip  = self::visitor_ip();
		$ip  = (string) apply_filters( 'gimmefive_gateway_visitor_ip', $ip );
		$key = self::visitor_key( $ip );

		// With a persistent object cache, nothing is written to wp_options at all.
		if ( wp_using_ext_object_cache() ) {
			return (bool) wp_cache_add( $key, 1, 'gimmefive', self::HIT_WINDOW );
		}

		// Already counted in the last window.
		if ( false !== get_transient( $key ) ) {
			return false;
		}

		// Stop storing new visitor rows once the hourly ceiling is reached, so a flood cannot grow the table.
		$hour_key = 'gimmefive_gw_hour_' . gmdate( 'YmdH' );
		$in_hour  = absint( get_transient( $hour_key ) );
		$ceiling  = max( 1, absint( apply_filters( 'gimmefive_gateway_hourly_ceiling', self::HOURLY_CEILING ) ) );
		if ( $in_hour >= $ceiling ) {
			return false;
		}
		set_transient( $hour_key, $in_hour + 1, HOUR_IN_SECONDS );
		set_transient( $key, 1, self::HIT_WINDOW );
		return true;
	}

	/**
	 * Add one to the stored click count with a single atomic SQL update.
	 */
	private static function increment_click_count(): void {
		global $wpdb;
		$name = self::HITS_OPTION;

		// Atomic in-database increment, so concurrent visits do not lose counts.
		$updated = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- WordPress has no atomic +1 for options; the cache is cleared below.
			$wpdb->prepare(
				"UPDATE {$wpdb->options} SET option_value = option_value + 1 WHERE option_name = %s",
				$name
			)
		);

		// No row yet: create it, starting from the legacy value so old counts are kept.
		if ( 0 === (int) $updated ) {
			add_option( $name, self::legacy_click_count() + 1, '', false );
		}

		// Drop cached copies so the new value is read at once.
		wp_cache_delete( $name, 'options' );
		wp_cache_delete( 'alloptions', 'options' );

		// Also count this month's visits for the stats card and the weekly summary.
		$month = self::month_option( time() );
		$m_up  = $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- WordPress has no atomic +1 for options; the cache is cleared below.
			$wpdb->prepare(
				"UPDATE {$wpdb->options} SET option_value = option_value + 1 WHERE option_name = %s",
				$month
			)
		);
		if ( 0 === (int) $m_up ) {
			add_option( $month, 1, '', false );
		}
		wp_cache_delete( $month, 'options' );
	}

	/**
	 * Name of the option that holds the visit count for the month of a given time (site time zone).
	 */
	private static function month_option( int $timestamp ): string {
		return self::HITS_OPTION . '_' . wp_date( 'Ym', $timestamp );
	}

	/**
	 * Visits to the share link and QR code in one month; $months_ago 0 is this month, 1 is last month.
	 * Counting by month started in version 1.8.1, so earlier months read 0.
	 */
	public static function get_month_click_count( int $months_ago = 0 ): int {
		$first = strtotime( wp_date( 'Y-m-01 12:00:00' ) . ' -' . max( 0, $months_ago ) . ' month' );
		return absint( get_option( self::month_option( false !== $first ? $first : time() ), 0 ) );
	}

	/**
	 * Detect common link-preview bots and search crawlers from HTTP_USER_AGENT.
	 */
	private static function is_crawler_user_agent(): bool {
		if ( empty( $_SERVER['HTTP_USER_AGENT'] ) ) {
			return false;
		}
		$ua = sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_USER_AGENT'] ) );
		return 1 === preg_match(
			'/bot|crawl|spider|preview|curl|wget|python-requests|WhatsApp|facebookexternalhit|Slackbot|Twitterbot|LinkedInBot|Discordbot|TelegramBot/i',
			$ua
		);
	}

	/**
	 * Return the HTTP method of the current request, or an empty string.
	 */
	private static function request_method(): string {
		return isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['REQUEST_METHOD'] ) ) : '';
	}

	/**
	 * Check whether the current user is logged in and may manage options.
	 */
	private static function is_admin_user(): bool {
		return is_user_logged_in() && current_user_can( 'manage_options' );
	}

	/**
	 * Send a real 404 response, using the theme 404 template when one exists.
	 */
	private static function send_not_found(): void {
		status_header( 404 );
		nocache_headers();

		global $wp_query;
		// Let the theme know this is a 404 page.
		if ( $wp_query instanceof WP_Query ) {
			$wp_query->set_404();
		}

		$template = get_query_template( '404' );
		if ( $template ) {
			include $template;
			exit;
		}
		wp_die( esc_html__( 'Page not found.', 'gimmefive' ), '', array( 'response' => 404 ) );
	}

	/**
	 * Render the standalone Branded Welcome Card template.
	 *
	 * @param array<string, mixed> $growth     Growth settings.
	 * @param string               $google_url Direct Google Write-a-Review URL.
	 */
	private static function render_welcome_card( array $growth, string $google_url ): void {
		$summary      = GimmeFive_Repository::get_effective_summary();
		$design       = GimmeFive_Options::get_group( GimmeFive_Options::OPT_DESIGN );
		$business     = ! empty( $growth['gateway_business_name'] ) ? (string) $growth['gateway_business_name'] : (string) ( $summary['place_name'] ?: get_bloginfo( 'name' ) );
		$headline     = (string) ( $growth['gateway_headline'] ?? __( 'Loved your experience? Gimme five!', 'gimmefive' ) );
		$subtext      = (string) ( $growth['gateway_subtext'] ?? '' );
		$logo_id      = absint( $growth['gateway_logo_id'] ?? 0 );
		$logo_url     = $logo_id > 0 ? (string) wp_get_attachment_image_url( $logo_id, 'medium' ) : '';
		$avg_rating   = (float) ( $summary['avg_rating'] ?? 0.0 );
		$total_count  = absint( $summary['total_count'] ?? 0 );
		$accent_color = (string) ( $design['accent_color'] ?? '#2563eb' );
		$star_color   = (string) ( $design['star_color'] ?? '#f59e0b' );

		status_header( 200 );
		include GIMMEFIVE_PLUGIN_DIR . 'views/gateway-card.php';
	}
}
