<?php
/**
 * Typed option storage, defaults, migration, and sanitization helpers.
 *
 * @package GimmeFive
 */

defined( 'ABSPATH' ) || exit;

class GimmeFive_Options {

	public const OPT_CONNECTION = 'gimmefive_connection';
	public const OPT_SUMMARY    = 'gimmefive_summary';
	public const OPT_DESIGN     = 'gimmefive_design';
	public const OPT_ALERTS     = 'gimmefive_alerts';
	public const OPT_GROWTH     = 'gimmefive_growth';

	// Per-request cache of option groups, filled by get_group() and emptied on every write.
	private static array $group_cache = array();

	/**
	 * Register hooks that empty the group cache whenever any option is written.
	 */
	public static function init(): void {
		// Any option write in this request (from any class) drops the cached groups.
		add_action( 'added_option', array( __CLASS__, 'clear_cache' ) );
		add_action( 'updated_option', array( __CLASS__, 'clear_cache' ) );
		add_action( 'deleted_option', array( __CLASS__, 'clear_cache' ) );
	}

	/**
	 * Empty the per-request group cache so the next read goes to the database.
	 */
	public static function clear_cache(): void {
		self::$group_cache = array();
	}

	/**
	 * Ensure all option groups exist with defaults on activation.
	 */
	public static function ensure_defaults(): void {
		foreach ( self::default_map() as $key => $defaults ) {
			if ( false === get_option( $key, false ) ) {
				add_option( $key, $defaults, '', false );
			}
		}
		self::clear_cache();
	}

	// Default review page and share message texts; translated only after init, so WordPress never loads translations too early.
	private static function growth_text_defaults(): array {
		// Before init: the same texts in English, without touching translations.
		if ( ! did_action( 'init' ) ) {
			return array(
				'gateway_headline'        => 'Loved your experience? Gimme five!',
				'gateway_subtext'         => 'Tap below to share a quick public review on Google. It takes less than 30 seconds and helps us tremendously.',
				'share_whatsapp_template' => 'Hi {name}! Thank you for choosing {business}. Could you spare 30 seconds to leave us a Google review? {link}',
				'share_sms_template'      => 'Thanks for visiting {business}! Please share your feedback on Google: {link}',
				'share_email_subject'     => 'Quick favor — how did we do at {business}?',
				'share_email_body'        => "Hi {name},\n\nThank you for supporting {business}! If you had a great experience, we would love a quick Google review:\n\n{link}\n\nThank you!",
			);
		}
		return array(
			'gateway_headline'        => __( 'Loved your experience? Gimme five!', 'gimmefive' ),
			'gateway_subtext'         => __( 'Tap below to share a quick public review on Google. It takes less than 30 seconds and helps us tremendously.', 'gimmefive' ),
			'share_whatsapp_template' => __( 'Hi {name}! Thank you for choosing {business}. Could you spare 30 seconds to leave us a Google review? {link}', 'gimmefive' ),
			'share_sms_template'      => __( 'Thanks for visiting {business}! Please share your feedback on Google: {link}', 'gimmefive' ),
			'share_email_subject'     => __( 'Quick favor — how did we do at {business}?', 'gimmefive' ),
			'share_email_body'        => __( "Hi {name},\n\nThank you for supporting {business}! If you had a great experience, we would love a quick Google review:\n\n{link}\n\nThank you!", 'gimmefive' ),
		);
	}

	/**
	 * Return default values for every option group.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function default_map(): array {
		$admin_email = (string) get_option( 'admin_email', '' );
		$text        = self::growth_text_defaults();

		return array(
			self::OPT_CONNECTION => array(
				'sync_provider'       => 'serpapi',
				'serpapi_api_key'     => '',
				'places_api_key'      => '',
				'place_id'            => '',
				'api_key'             => '',
				'sync_interval'       => 'daily',
				'audit_interval'      => 'weekly',
				'delete_on_uninstall' => 0,
				// Default verified flag for reviews copied with AI: 0 = not a real Google review.
				'ai_default_verified' => 0,
				// What happens to AI-added reviews after copy: 'drafts' (hidden) or 'ai_publish' (visible).
				'ai_after_copy'       => 'drafts',
			),
			self::OPT_SUMMARY    => array(
				'google_total_count' => 0,
				'google_avg_rating'  => 0.0,
				'last_sync_at'       => '',
				'last_sync_status'   => 'never',
				'last_sync_message'  => '',
				'place_name'         => '',
				'google_maps_uri'    => '',
				'place_address'      => '',
				'review_link'        => '',
				// Place ID the summary was last synced for; a change resets the Maps link.
				'synced_place_id'    => '',
			),
			self::OPT_DESIGN     => array(
				'default_layout'         => 'grid',
				'columns'                => 3,
				'theme'                  => 'light',
				'bg_color'               => '#ffffff',
				'card_bg_color'          => '#f9fafb',
				'text_color'             => '#1f2937',
				'star_color'             => '#f59e0b',
				'accent_color'           => '#2563eb',
				'border_radius'          => 12,
				'card_shadow'            => 1,
				// How review dates read on the cards: Google style, an exact date, or nothing.
				'date_display'           => 'google',
				// Owner CSS printed after the plugin stylesheet; empty means nothing extra.
				'custom_css'             => '',
				'show_avatars'           => 1,
				'excerpt_limit'          => 160,
				'keyword_presets'        => 'friendly, fast, quality, recommend',
				'floating_enabled'       => 0,
				'floating_position'      => 'bottom-right',
				'floating_min_rating'    => 4,
				'floating_hide_mobile'   => 0,
				'floating_bottom_offset' => 20,
				// Where the floating badge shows: on every page ('all'), only on the listed pages ('only') or everywhere except them ('except').
				'floating_pages_mode'    => 'all',
				// Page IDs or paths such as /contact/ or /shop/*, one per line.
				'floating_pages'         => '',
				// Keep the floating badge off WooCommerce cart, checkout and account pages.
				'floating_hide_shop'     => 1,
				// Stack order of the floating badge; raise or lower it when it covers or hides behind a chat or cookie widget.
				'floating_z_index'       => 9990,
				// Off by default: Google does not show stars from reviews collected elsewhere on a business's own pages.
				'schema_enabled'         => 0,
				'schema_seo_compat'      => 1,
				'schema_business_type'   => 'LocalBusiness',
				'schema_phone'           => '',
				'schema_address'         => '',
				// Verified Google badge: 'flagged' (every review that has a link to its Google page) or 'hide'.
				'verified_badge_mode'    => 'flagged',
				// Review filters for every widget: hide reviews with no text, shorter than N characters, with hidden words, or by hidden reviewers.
				'hide_no_text'           => 0,
				'min_text_length'        => 0,
				'hide_words'             => '',
				'hide_reviewers'         => '',
				// Pinned reviews show first in every widget unless a widget turns it off.
				'pinned_first'           => 1,
				// Carousels show dots and a "Reviews 1 to 3 of 12" counter under the cards.
				'carousel_dots'          => 1,
				// Rating breakdown bars (5 stars 80%, 4 stars 12% and so on) under the summary bar; off until the owner turns it on.
				'show_breakdown'         => 0,
				// Rating box above the reviews: 'split' (text left, button right) or 'center' (text and button in the middle).
				'bar_align'              => 'split',
				// "View on Google Maps" link under the reviews; on by default because Google asks for this credit.
				'show_maps_link'         => 1,
			),
			self::OPT_ALERTS     => array(
				'neg_alert_enabled'    => 1,
				'neg_alert_threshold'  => 3,
				'neg_alert_recipients' => $admin_email,
				'audit_enabled'        => 1,
				'audit_recipients'     => $admin_email,
				'last_audit_at'        => '',
				// What a sync does when Google changes the wording, stars or name of a synced review: update_notify, ask_first or notify_only.
				'google_change_mode'   => 'update_notify',
				// Also email the alert addresses when Google changes a review.
				'google_change_email'  => 1,
				// Weekly summary email: off until the owner turns it on; day and hour are in the site's time zone.
				'weekly_enabled'       => 0,
				'weekly_day'           => 'monday',
				'weekly_hour'          => 9,
				'weekly_recipients'    => $admin_email,
				'last_weekly_at'       => '',
				// Chat alerts to Slack or any webhook address: off until the owner adds an https address.
				'chat_enabled'         => 0,
				'chat_url'             => '',
				'chat_format'          => 'slack',
				'chat_threshold'       => 3,
				'chat_five_star'       => 0,
			),
			self::OPT_GROWTH     => array(
				'gateway_enabled'         => 1,
				'gateway_slug'            => 'review-us',
				'gateway_mode'            => 'card',
				'gateway_business_name'   => '',
				'gateway_logo_id'         => 0,
				'gateway_headline'        => $text['gateway_headline'],
				'gateway_subtext'         => $text['gateway_subtext'],
				'share_whatsapp_template' => $text['share_whatsapp_template'],
				'share_sms_template'      => $text['share_sms_template'],
				'share_email_subject'     => $text['share_email_subject'],
				'share_email_body'        => $text['share_email_body'],
				// On only for sites behind Cloudflare: the review-us page then reads the real visitor IP that Cloudflare passes on.
				'behind_cloudflare'       => 0,
			),
		);
	}

	/**
	 * Fetch an option group merged with its defaults and migrate legacy API key if present.
	 *
	 * @param string $option_key Option constant name.
	 * @return array<string, mixed>
	 */
	public static function get_group( string $option_key ): array {
		// Return this request's cached copy when the group was already read.
		if ( isset( self::$group_cache[ $option_key ] ) ) {
			return self::$group_cache[ $option_key ];
		}

		$defaults = self::default_map()[ $option_key ] ?? array();
		$stored   = get_option( $option_key, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		// Migrate legacy v1.0.x single api_key into places_api_key without losing provider selection.
		if ( self::OPT_CONNECTION === $option_key && ! empty( $stored['api_key'] ) && empty( $stored['places_api_key'] ) ) {
			$stored['places_api_key'] = (string) $stored['api_key'];
			if ( empty( $stored['sync_provider'] ) ) {
				$stored['sync_provider'] = 'places';
			}
			$stored['api_key'] = '';
			update_option( self::OPT_CONNECTION, wp_parse_args( $stored, $defaults ), false );
			self::clear_cache();
		}

		$result = wp_parse_args( $stored, $defaults );
		// Keep the copy only after init; a copy made earlier would hold untranslated default texts.
		if ( did_action( 'init' ) ) {
			self::$group_cache[ $option_key ] = $result;
		}
		return $result;
	}

	/**
	 * Update an option group cleanly.
	 *
	 * @param string               $option_key Option key.
	 * @param array<string, mixed> $data       Sanitized data.
	 */
	public static function update_group( string $option_key, array $data ): bool {
		$defaults = self::default_map()[ $option_key ] ?? array();
		// Growth saves drop the legacy click field, so move its number to the hits option first.
		if ( self::OPT_GROWTH === $option_key ) {
			self::migrate_legacy_click_count();
		}
		$merged   = wp_parse_args( $data, $defaults );
		$result   = update_option( $option_key, $merged, false );
		// Drop cached copies so the saved data is read on the next call.
		self::clear_cache();
		return $result;
	}

	/**
	 * Copy the legacy gateway click number into its own option when that option does not exist yet.
	 */
	private static function migrate_legacy_click_count(): void {
		// The dedicated counter already exists, so it is the source of truth.
		if ( false !== get_option( 'gimmefive_gateway_hits', false ) ) {
			return;
		}
		$old = get_option( self::OPT_GROWTH, array() );
		// Only move a legacy value that is actually stored.
		if ( is_array( $old ) && isset( $old['gateway_click_count'] ) ) {
			add_option( 'gimmefive_gateway_hits', absint( $old['gateway_click_count'] ), '', false );
		}
	}

	/**
	 * Return the key set in wp-config.php for a provider (GIMMEFIVE_SERPAPI_KEY or GIMMEFIVE_PLACES_API_KEY), or an empty string.
	 */
	public static function api_key_from_constant( string $provider ): string {
		$const = 'serpapi' === $provider ? 'GIMMEFIVE_SERPAPI_KEY' : ( 'places' === $provider ? 'GIMMEFIVE_PLACES_API_KEY' : '' );
		// Only a defined, non-empty constant counts; the key itself is never logged.
		if ( '' !== $const && defined( $const ) && '' !== trim( (string) constant( $const ) ) ) {
			return trim( (string) constant( $const ) );
		}
		return '';
	}

	/**
	 * Return the active API key for the given (or currently selected) sync provider.
	 */
	public static function get_active_api_key( ?string $provider = null ): string {
		$conn     = self::get_group( self::OPT_CONNECTION );
		$provider = $provider ?? (string) ( $conn['sync_provider'] ?? 'serpapi' );
		// A non-empty key in wp-config.php wins over the saved key, the same as in the sync.
		$from_const = self::api_key_from_constant( $provider );
		if ( '' !== $from_const ) {
			return $from_const;
		}
		if ( 'places' === $provider ) {
			return trim( (string) ( $conn['places_api_key'] ?? '' ) );
		}
		if ( 'serpapi' === $provider ) {
			return trim( (string) ( $conn['serpapi_api_key'] ?? '' ) );
		}
		return (string) apply_filters( 'gimmefive_provider_api_key', '', $provider, $conn );
	}

	/**
	 * Check whether a string is a real Google Place ID (starts with ChIJ or GhIJ).
	 */
	public static function is_real_place_id( string $id ): bool {
		$id = trim( $id );
		// Real business Place IDs start with ChIJ or GhIJ, are 20-200 characters long, and hold only letters, digits, - and _.
		$length = strlen( $id );
		if ( ( 0 !== strpos( $id, 'ChIJ' ) && 0 !== strpos( $id, 'GhIJ' ) ) || $length < 20 || $length > 200 ) {
			return false;
		}
		return 1 === preg_match( '/^(ChIJ|GhIJ)[A-Za-z0-9_-]+$/', $id );
	}

	/**
	 * Describe the saved business connection: its state, what is still missing, and a short message.
	 *
	 * @return array{state:string, missing:string[], message:string}
	 */
	public static function business_status(): array {
		$conn     = self::get_group( self::OPT_CONNECTION );
		$summary  = self::get_group( self::OPT_SUMMARY );
		$place_id = trim( (string) ( $conn['place_id'] ?? '' ) );
		$maps_uri = trim( (string) ( $summary['google_maps_uri'] ?? '' ) );
		$name     = trim( (string) ( $summary['place_name'] ?? '' ) );
		$review   = trim( (string) ( $summary['review_link'] ?? '' ) );

		// Google's internal 0x...:0x... number is saved, which is never a usable Place ID.
		if ( 1 === preg_match( '/^0x[0-9a-f]+:0x[0-9a-f]+$/i', $place_id ) ) {
			return array(
				'state'   => 'wrong_id',
				'missing' => array(),
				'message' => __( "The saved ID is Google's internal ID (0x...), not a Place ID. Replace it with a ChIJ ID from the official Place ID Finder.", 'gimmefive' ),
			);
		}

		// Nothing at all is saved yet.
		if ( '' === $place_id && '' === $maps_uri && '' === $name && '' === $review ) {
			return array(
				'state'   => 'none',
				'missing' => array(
					__( 'business name', 'gimmefive' ),
					__( 'Place ID or review link', 'gimmefive' ),
				),
				'message' => '',
			);
		}

		// Connected: a business name plus a real Place ID or an https review link.
		if ( '' !== $name && ( self::is_real_place_id( $place_id ) || 0 === strpos( $review, 'https://' ) ) ) {
			return array(
				'state'   => 'connected',
				'missing' => array(),
				'message' => '',
			);
		}

		// Otherwise something is saved but the connection is unfinished; list the plain gaps.
		$missing = array();
		if ( '' === $name ) {
			$missing[] = __( 'business name', 'gimmefive' );
		}
		if ( ! self::is_real_place_id( $place_id ) && 0 !== strpos( $review, 'https://' ) ) {
			$missing[] = __( 'Place ID or review link', 'gimmefive' );
		}
		return array(
			'state'   => 'partial',
			'missing' => $missing,
			'message' => __( 'Some details are saved but the connection is not finished.', 'gimmefive' ),
		);
	}

	/**
	 * Check whether the business is fully connected.
	 */
	public static function is_business_connected(): bool {
		return 'connected' === self::business_status()['state'];
	}

	/**
	 * Build the best Google review link: official Place ID link, saved review link, or empty.
	 */
	public static function get_google_write_review_url(): string {
		$conn     = self::get_group( self::OPT_CONNECTION );
		$place_id = trim( (string) ( $conn['place_id'] ?? '' ) );
		// A real Place ID gives the official write-a-review link.
		if ( self::is_real_place_id( $place_id ) ) {
			return 'https://search.google.com/local/writereview?placeid=' . rawurlencode( $place_id );
		}
		$summary = self::get_group( self::OPT_SUMMARY );
		$review  = trim( (string) ( $summary['review_link'] ?? '' ) );
		// Fall back to the saved review link, but only when it is an https link.
		if ( 0 === strpos( $review, 'https://' ) ) {
			return $review;
		}
		return '';
	}

	/**
	 * Build the full URL for the branded /review-us/ gateway page.
	 */
	public static function get_gateway_url(): string {
		$growth = self::get_group( self::OPT_GROWTH );
		$slug   = sanitize_title( (string) ( $growth['gateway_slug'] ?? 'review-us' ) );
		if ( '' === $slug ) {
			$slug = 'review-us';
		}
		if ( get_option( 'permalink_structure' ) ) {
			return home_url( '/' . $slug . '/' );
		}
		return add_query_arg( 'gimmefive_gateway', '1', home_url( '/' ) );
	}

	/**
	 * Sanitize Connection & Sync tab input while keeping provider keys isolated.
	 *
	 * @param array<string, mixed> $input Raw POST array.
	 * @return array<string, mixed>
	 */
	public static function sanitize_connection( array $input ): array {
		$existing       = self::get_group( self::OPT_CONNECTION );
		$providers      = GimmeFive_Google_Sync::get_providers();
		$allowed_sync   = array( 'daily', 'every_2_days', 'every_3_days', 'weekly', 'off' );
		$allowed_audit  = array( 'weekly', 'monthly' );
		$sync_provider  = sanitize_key( (string) ( $input['sync_provider'] ?? 'serpapi' ) );
		$sync_interval  = sanitize_key( (string) ( $input['sync_interval'] ?? 'daily' ) );
		$audit_interval = sanitize_key( (string) ( $input['audit_interval'] ?? 'weekly' ) );

		if ( ! array_key_exists( $sync_provider, $providers ) ) {
			$sync_provider = 'serpapi';
		}

		$raw_serpapi   = trim( (string) ( $input['serpapi_api_key'] ?? '' ) );
		$serpapi_key   = '' !== $raw_serpapi ? sanitize_text_field( $raw_serpapi ) : (string) ( $existing['serpapi_api_key'] ?? '' );
		$clear_serpapi = ! empty( $input['clear_serpapi_key'] );

		$raw_places   = trim( (string) ( $input['places_api_key'] ?? '' ) );
		$places_key   = '' !== $raw_places ? sanitize_text_field( $raw_places ) : (string) ( $existing['places_api_key'] ?? '' );
		$clear_places = ! empty( $input['clear_places_key'] );

		return array(
			'sync_provider'       => $sync_provider,
			'serpapi_api_key'     => $clear_serpapi ? '' : $serpapi_key,
			'places_api_key'      => $clear_places ? '' : $places_key,
			'place_id'            => sanitize_text_field( trim( (string) ( $input['place_id'] ?? '' ) ) ),
			'api_key'             => '',
			'sync_interval'       => in_array( $sync_interval, $allowed_sync, true ) ? $sync_interval : 'daily',
			'audit_interval'      => in_array( $audit_interval, $allowed_audit, true ) ? $audit_interval : 'weekly',
			'delete_on_uninstall' => ! empty( $input['delete_on_uninstall'] ) ? 1 : 0,
			// AI copy settings have their own form, so saving the connection form keeps them as they are.
			'ai_default_verified' => ! empty( $existing['ai_default_verified'] ) ? 1 : 0,
			'ai_after_copy'       => 'ai_publish' === (string) ( $existing['ai_after_copy'] ?? 'drafts' ) ? 'ai_publish' : 'drafts',
		);
	}

	/**
	 * Sanitize Frontend Design & SEO tab input.
	 *
	 * @param array<string, mixed> $input Raw POST array.
	 * @return array<string, mixed>
	 */
	public static function sanitize_design( array $input ): array {
		$layouts        = array( 'grid', 'carousel', 'list', 'badge' );
		$themes         = array( 'light', 'dark', 'auto' );
		$positions      = array( 'bottom-right', 'bottom-left' );
		$business_types = array( 'LocalBusiness', 'Restaurant', 'Store', 'MedicalBusiness', 'ProfessionalService', 'Organization' );

		$layout        = sanitize_key( (string) ( $input['default_layout'] ?? 'grid' ) );
		$theme         = sanitize_key( (string) ( $input['theme'] ?? 'light' ) );
		$position      = sanitize_key( (string) ( $input['floating_position'] ?? 'bottom-right' ) );
		$business_type = sanitize_text_field( (string) ( $input['schema_business_type'] ?? 'LocalBusiness' ) );
		// Allow-list for the Verified Google badge mode; anything else, such as the old 'all', becomes 'flagged'.
		$badge_modes   = array( 'flagged', 'hide' );
		$badge_mode    = sanitize_key( (string) ( $input['verified_badge_mode'] ?? 'flagged' ) );
		// Read the floating badge page rule once, so a missing field falls back to 'all' without a warning.
		$pages_mode    = sanitize_key( (string) ( $input['floating_pages_mode'] ?? 'all' ) );
		// Allow-list for the review date style; anything else falls back to 'google'.
		$date_modes    = array( 'google', 'exact', 'hide' );
		$date_display  = sanitize_key( (string) ( $input['date_display'] ?? 'google' ) );

		return array(
			'default_layout'         => in_array( $layout, $layouts, true ) ? $layout : 'grid',
			'columns'                => max( 1, min( 4, absint( $input['columns'] ?? 3 ) ) ),
			'theme'                  => in_array( $theme, $themes, true ) ? $theme : 'light',
			'bg_color'               => sanitize_hex_color( (string) ( $input['bg_color'] ?? '#ffffff' ) ) ?: '#ffffff',
			'card_bg_color'          => sanitize_hex_color( (string) ( $input['card_bg_color'] ?? '#f9fafb' ) ) ?: '#f9fafb',
			'text_color'             => sanitize_hex_color( (string) ( $input['text_color'] ?? '#1f2937' ) ) ?: '#1f2937',
			'star_color'             => sanitize_hex_color( (string) ( $input['star_color'] ?? '#f59e0b' ) ) ?: '#f59e0b',
			'accent_color'           => sanitize_hex_color( (string) ( $input['accent_color'] ?? '#2563eb' ) ) ?: '#2563eb',
			'border_radius'          => max( 0, min( 32, absint( $input['border_radius'] ?? 12 ) ) ),
			'card_shadow'            => ! empty( $input['card_shadow'] ) ? 1 : 0,
			'show_avatars'           => ! empty( $input['show_avatars'] ) ? 1 : 0,
			'excerpt_limit'          => max( 0, min( 1000, absint( $input['excerpt_limit'] ?? 160 ) ) ),
			'keyword_presets'        => sanitize_text_field( (string) ( $input['keyword_presets'] ?? '' ) ),
			'floating_enabled'       => ! empty( $input['floating_enabled'] ) ? 1 : 0,
			'floating_position'      => in_array( $position, $positions, true ) ? $position : 'bottom-right',
			'floating_min_rating'    => max( 1, min( 5, absint( $input['floating_min_rating'] ?? 4 ) ) ),
			'floating_hide_mobile'   => ! empty( $input['floating_hide_mobile'] ) ? 1 : 0,
			'floating_bottom_offset' => max( 0, min( 300, absint( $input['floating_bottom_offset'] ?? 20 ) ) ),
			'floating_pages_mode'    => in_array( $pages_mode, array( 'all', 'only', 'except' ), true ) ? $pages_mode : 'all',
			'floating_pages'         => implode( "\n", self::sanitize_page_rules( (string) ( $input['floating_pages'] ?? '' ) ) ),
			'floating_hide_shop'     => ! empty( $input['floating_hide_shop'] ) ? 1 : 0,
			'floating_z_index'       => max( 1, min( 2147483647, absint( $input['floating_z_index'] ?? 9990 ) ) ),
			'schema_enabled'         => ! empty( $input['schema_enabled'] ) ? 1 : 0,
			'schema_seo_compat'      => ! empty( $input['schema_seo_compat'] ) ? 1 : 0,
			'schema_business_type'   => in_array( $business_type, $business_types, true ) ? $business_type : 'LocalBusiness',
			'schema_phone'           => sanitize_text_field( (string) ( $input['schema_phone'] ?? '' ) ),
			'schema_address'         => sanitize_textarea_field( (string) ( $input['schema_address'] ?? '' ) ),
			'verified_badge_mode'    => in_array( $badge_mode, $badge_modes, true ) ? $badge_mode : 'flagged',
			'date_display'           => in_array( $date_display, $date_modes, true ) ? $date_display : 'google',
			// Owner CSS is cleaned by its own helper, never by sanitize_text_field (that would break it).
			'custom_css'             => self::custom_css_for_save( (string) ( $input['custom_css'] ?? '' ) ),
			// Review filters and pinning.
			'hide_no_text'           => ! empty( $input['hide_no_text'] ) ? 1 : 0,
			'min_text_length'        => max( 0, min( 500, absint( $input['min_text_length'] ?? 0 ) ) ),
			'hide_words'             => implode( ', ', GimmeFive_Renderer::split_list( (string) ( $input['hide_words'] ?? '' ) ) ),
			'hide_reviewers'         => implode( "\n", GimmeFive_Renderer::split_list( (string) ( $input['hide_reviewers'] ?? '' ) ) ),
			'pinned_first'           => ! empty( $input['pinned_first'] ) ? 1 : 0,
			'carousel_dots'          => ! empty( $input['carousel_dots'] ) ? 1 : 0,
			'show_breakdown'         => ! empty( $input['show_breakdown'] ) ? 1 : 0,
			// Only 'center' moves the rating box contents; anything else keeps the text left and the button right.
			'bar_align'              => 'center' === sanitize_key( (string) ( $input['bar_align'] ?? '' ) ) ? 'center' : 'split',
			// The form sends this field even when the box is unticked; a caller that leaves it out keeps the link on.
			'show_maps_link'         => ! isset( $input['show_maps_link'] ) || ! empty( $input['show_maps_link'] ) ? 1 : 0,
		);
	}

	/**
	 * Clean the floating badge page list: page IDs stay numbers, paths become /like-this/ (a trailing * matches everything under it); at most 50 lines.
	 *
	 * @return array<int, string>
	 */
	public static function sanitize_page_rules( string $raw ): array {
		$out = array();
		foreach ( (array) preg_split( '/[\r\n,]+/', $raw ) as $line ) {
			$line = trim( sanitize_text_field( (string) $line ) );
			if ( '' === $line ) {
				continue;
			}
			// A plain number is a page or post ID.
			if ( ctype_digit( $line ) ) {
				$out[ $line ] = (string) absint( $line );
				continue;
			}
			// A full address is cut down to its path, so https://example.com/contact/ and /contact/ mean the same.
			$wild = '*' === substr( $line, -1 );
			$path = (string) wp_parse_url( rtrim( $line, '*' ), PHP_URL_PATH );
			$path = '/' . trim( $path, '/' );
			$rule = ( '/' === $path ? '/' : $path . '/' ) . ( $wild ? '*' : '' );
			$out[ $rule ] = $rule;
		}
		return array_slice( array_values( $out ), 0, 50 );
	}

	/**
	 * Pick the custom CSS to save: the saved copy when the box is unchanged, otherwise the freshly cleaned text.
	 */
	public static function custom_css_for_save( string $css ): string {
		$saved = (string) ( self::get_group( self::OPT_DESIGN )['custom_css'] ?? '' );
		// Unchanged CSS (line endings aside) is kept as saved, so saving another design field cannot strip it.
		if ( str_replace( "\r\n", "\n", trim( $css ) ) === str_replace( "\r\n", "\n", trim( $saved ) ) ) {
			return $saved;
		}
		return self::sanitize_custom_css_on_save( $css );
	}

	/**
	 * Clean custom CSS at save time; users without unfiltered_html (for example multisite site admins) also lose url() and image-set(), so they cannot load outside files.
	 */
	public static function sanitize_custom_css_on_save( string $css ): string {
		$css = self::sanitize_custom_css( $css );
		// Only Super Admins (or single-site admins) may load outside images and fonts from custom CSS.
		if ( ! current_user_can( 'unfiltered_html' ) ) {
			$css = (string) preg_replace( '/url\s*\(/i', '/* url removed */(', $css );
			// image-set() can load an outside image without url(), so it is blocked the same way.
			$css = (string) preg_replace( '/(-webkit-)?image-set\s*\(/i', '/* image-set removed */(', $css );
		}
		return $css;
	}

	/**
	 * Sanitize the owner's custom CSS box: strips markup and anything that can load or run code.
	 */
	public static function sanitize_custom_css( string $css ): string {
		// Remove control characters and cap the length so a huge paste cannot bloat the page.
		$css = (string) preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $css );
		$css = substr( $css, 0, 20000 );
		// Comments are removed first so a keyword cannot be hidden by splitting it with one.
		$css = (string) preg_replace( '#/\*.*?\*/#s', '', $css );
		// Backslash escapes can spell a blocked word, so they are not allowed at all.
		$css = str_replace( '\\', '', $css );
		// No HTML tags and no closing style tag, so the CSS cannot break out of its block.
		$css = wp_strip_all_tags( $css, false );
		// Remove < only; > stays because CSS uses it as the child selector.
		$css = str_replace( '<', '', $css );
		// Drop rules and values that import other files or run script in old browsers.
		$css = (string) preg_replace( '/@(import|charset|namespace)[^;]*;?/i', '', $css );
		$css = (string) preg_replace( '/(expression\s*\(|javascript\s*:|vbscript\s*:|behaviou?r\s*:|-moz-binding\s*:)/i', '', $css );
		return trim( $css );
	}

	/**
	 * Sanitize Alerts & Notifications tab input.
	 *
	 * @param array<string, mixed> $input Raw POST array.
	 * @return array<string, mixed>
	 */
	public static function sanitize_alerts( array $input ): array {
		$existing = self::get_group( self::OPT_ALERTS );

		return array(
			'neg_alert_enabled'    => ! empty( $input['neg_alert_enabled'] ) ? 1 : 0,
			'neg_alert_threshold'  => max( 1, min( 4, absint( $input['neg_alert_threshold'] ?? 3 ) ) ),
			'neg_alert_recipients' => self::sanitize_email_list( (string) ( $input['neg_alert_recipients'] ?? '' ) ),
			'audit_enabled'        => ! empty( $input['audit_enabled'] ) ? 1 : 0,
			'audit_recipients'     => self::sanitize_email_list( (string) ( $input['audit_recipients'] ?? '' ) ),
			'last_audit_at'        => (string) ( $existing['last_audit_at'] ?? '' ),
			'google_change_mode'   => in_array( (string) ( $input['google_change_mode'] ?? '' ), array( 'update_notify', 'ask_first', 'notify_only' ), true ) ? (string) $input['google_change_mode'] : 'update_notify',
			'google_change_email'  => ! empty( $input['google_change_email'] ) ? 1 : 0,
			// Weekly summary email.
			'weekly_enabled'       => ! empty( $input['weekly_enabled'] ) ? 1 : 0,
			'weekly_day'           => in_array( (string) ( $input['weekly_day'] ?? '' ), self::week_days(), true ) ? (string) $input['weekly_day'] : 'monday',
			'weekly_hour'          => max( 0, min( 23, absint( $input['weekly_hour'] ?? 9 ) ) ),
			'weekly_recipients'    => self::sanitize_email_list( (string) ( $input['weekly_recipients'] ?? '' ) ),
			'last_weekly_at'       => (string) ( $existing['last_weekly_at'] ?? '' ),
			// Chat alerts: only an https address is kept.
			'chat_enabled'         => ! empty( $input['chat_enabled'] ) ? 1 : 0,
			'chat_url'             => self::sanitize_webhook_url( (string) ( $input['chat_url'] ?? '' ) ),
			'chat_format'          => in_array( (string) ( $input['chat_format'] ?? '' ), array( 'slack', 'json' ), true ) ? (string) $input['chat_format'] : 'slack',
			'chat_threshold'       => max( 1, min( 4, absint( $input['chat_threshold'] ?? 3 ) ) ),
			'chat_five_star'       => ! empty( $input['chat_five_star'] ) ? 1 : 0,
		);
	}

	/**
	 * Days the weekly summary can be sent on, in English as stored.
	 *
	 * @return array<int, string>
	 */
	public static function week_days(): array {
		return array( 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday' );
	}

	/**
	 * Keep a webhook address only when it is a valid https address with a host; anything else is saved as empty.
	 */
	public static function sanitize_webhook_url( string $url ): string {
		$url = trim( $url );
		if ( '' === $url || strlen( $url ) > 500 ) {
			return '';
		}
		$clean = esc_url_raw( $url, array( 'https' ) );
		$parts = wp_parse_url( $clean );
		if ( '' === $clean || ! is_array( $parts ) || 'https' !== strtolower( (string) ( $parts['scheme'] ?? '' ) ) || empty( $parts['host'] ) ) {
			return '';
		}
		// No user name or password inside the address.
		if ( isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return '';
		}
		return $clean;
	}

	/**
	 * Sanitize Share Links & QR Code tab input.
	 *
	 * @param array<string, mixed> $input Raw POST array.
	 * @return array<string, mixed>
	 */
	public static function sanitize_growth( array $input ): array {
		$mode     = sanitize_key( (string) ( $input['gateway_mode'] ?? 'card' ) );
		$slug     = sanitize_title( (string) ( $input['gateway_slug'] ?? 'review-us' ) );
		if ( '' === $slug ) {
			$slug = 'review-us';
		}
		// A slug that a page or post already uses is renamed so the gateway rule does not clash with it.
		$slug = self::resolve_gateway_slug( $slug );

		return array(
			'gateway_enabled'         => ! empty( $input['gateway_enabled'] ) ? 1 : 0,
			'gateway_slug'            => $slug,
			'gateway_mode'            => in_array( $mode, array( 'card', 'redirect' ), true ) ? $mode : 'card',
			'gateway_business_name'   => sanitize_text_field( (string) ( $input['gateway_business_name'] ?? '' ) ),
			'gateway_logo_id'         => absint( $input['gateway_logo_id'] ?? 0 ),
			'gateway_headline'        => sanitize_text_field( (string) ( $input['gateway_headline'] ?? '' ) ),
			'gateway_subtext'         => sanitize_textarea_field( (string) ( $input['gateway_subtext'] ?? '' ) ),
			'share_whatsapp_template'=> sanitize_textarea_field( (string) ( $input['share_whatsapp_template'] ?? '' ) ),
			'share_sms_template'      => sanitize_textarea_field( (string) ( $input['share_sms_template'] ?? '' ) ),
			'share_email_subject'     => sanitize_text_field( (string) ( $input['share_email_subject'] ?? '' ) ),
			'share_email_body'        => sanitize_textarea_field( (string) ( $input['share_email_body'] ?? '' ) ),
			'behind_cloudflare'       => ! empty( $input['behind_cloudflare'] ) ? 1 : 0,
		);
	}

	/**
	 * Return the gateway slug, or "{slug}-reviews" when a page or post already uses it.
	 */
	public static function resolve_gateway_slug( string $slug ): string {
		// Nothing else uses this slug, so keep it as typed.
		if ( ! self::slug_is_taken( $slug ) ) {
			return $slug;
		}

		$new_slug = $slug . '-reviews';
		// Show one notice on the next admin page load explaining the rename (display lives elsewhere).
		set_transient(
			'gimmefive_slug_notice',
			sprintf(
				/* translators: 1: original slug, 2: new slug. */
				__( 'The slug %1$s was already used by a page, so it was changed to %2$s.', 'gimmefive' ),
				$slug,
				$new_slug
			),
			86400
		);
		return $new_slug;
	}

	/**
	 * Check whether a published page or post already has this path (filterable via gimmefive_gateway_slug_taken).
	 */
	public static function slug_is_taken( string $slug ): bool {
		// Published page with this path (the main collision case).
		$page  = get_page_by_path( $slug, OBJECT, 'page' );
		$taken = is_object( $page ) && 'publish' === ( $page->post_status ?? '' );

		// Published post with this path also clashes with the gateway rule.
		if ( ! $taken ) {
			$post  = get_page_by_path( $slug, OBJECT, 'post' );
			$taken = is_object( $post ) && 'publish' === ( $post->post_status ?? '' );
		}

		return (bool) apply_filters( 'gimmefive_gateway_slug_taken', $taken, $slug );
	}

	/**
	 * Sanitize a comma-separated list of email addresses.
	 */
	public static function sanitize_email_list( string $raw ): string {
		$parts = array_filter( array_map( 'trim', explode( ',', $raw ) ) );
		$valid = array();
		foreach ( $parts as $part ) {
			$email = sanitize_email( $part );
			if ( is_email( $email ) ) {
				$valid[] = $email;
			}
		}
		return implode( ', ', array_unique( $valid ) );
	}
}
