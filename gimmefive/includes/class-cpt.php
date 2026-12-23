<?php
/**
 * Custom Post Type (gimmefive_review), post meta registration, migration, and builder compatibility.
 *
 * @package GimmeFive
 */

defined( 'ABSPATH' ) || exit;

class GimmeFive_CPT {

	/**
	 * Register WordPress hooks for CPT, post meta, migration, admin columns, and Elementor Loop Grid.
	 */
	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register_post_type' ) );
		add_action( 'init', array( __CLASS__, 'register_post_meta' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_migrate_cpt' ) );

		// Native CPT list columns for agencies inspecting reviews directly.
		add_filter( 'manage_' . GIMMEFIVE_CPT . '_posts_columns', array( __CLASS__, 'admin_columns' ) );
		add_action( 'manage_' . GIMMEFIVE_CPT . '_posts_custom_column', array( __CLASS__, 'render_admin_column' ), 10, 2 );

		// Expose gimmefive_review to Elementor Pro Loop Grid / Loop Carousel without making public URLs.
		add_filter( 'elementor/utils/get_public_post_types', array( __CLASS__, 'allow_elementor_loop_cpt' ) );
		add_action( 'elementor/query/gimmefive_reviews', array( __CLASS__, 'filter_elementor_query' ) );
		add_action( 'elementor/query/gr_reviews', array( __CLASS__, 'filter_elementor_query' ) );
		// Extra Loop Grid Query IDs that only show 4 and 5 star reviews, or only 5 star reviews.
		add_action( 'elementor/query/gimmefive_reviews_4star', array( __CLASS__, 'filter_elementor_query_4star' ) );
		add_action( 'elementor/query/gimmefive_reviews_5star', array( __CLASS__, 'filter_elementor_query_5star' ) );

		// Keep the is_visible flag in step when a review is published or hidden outside the plugin screens.
		add_action( 'transition_post_status', array( __CLASS__, 'sync_visibility_meta' ), 10, 3 );
	}

	/**
	 * Match the is_visible flag to the post status whenever a review moves between published and not published.
	 *
	 * @param string  $new_status New post status.
	 * @param string  $old_status Old post status.
	 * @param WP_Post $post       The review post.
	 */
	public static function sync_visibility_meta( $new_status, $old_status, $post ): void {
		// Only our own reviews, and only real status changes.
		if ( ! $post instanceof WP_Post || GIMMEFIVE_CPT !== $post->post_type || $new_status === $old_status ) {
			return;
		}
		// Auto-drafts and trashing are handled elsewhere.
		if ( in_array( $new_status, array( 'auto-draft', 'inherit' ), true ) ) {
			return;
		}
		update_post_meta( $post->ID, 'is_visible', 'publish' === $new_status ? '1' : '0' );
	}

	/**
	 * Silently migrate legacy gr_review posts from v1.0.x to gimmefive_review once.
	 */
	public static function maybe_migrate_cpt(): void {
		if ( get_option( 'gimmefive_cpt_migrated' ) ) {
			return;
		}

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$legacy_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE post_type = %s",
				'gr_review'
			)
		);

		if ( ! empty( $legacy_ids ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update(
				$wpdb->posts,
				array( 'post_type' => GIMMEFIVE_CPT ),
				array( 'post_type' => 'gr_review' ),
				array( '%s' ),
				array( '%s' )
			);
			foreach ( $legacy_ids as $legacy_id ) {
				clean_post_cache( (int) $legacy_id );
			}
		}

		update_option( 'gimmefive_cpt_migrated', '1.1.0', false );
	}

	/**
	 * Register the non-public gimmefive_review Custom Post Type (REST only when the gimmefive_reviews_in_rest filter allows it).
	 */
	public static function register_post_type(): void {
		$labels = array(
			'name'          => __( 'Google Reviews', 'gimmefive' ),
			'singular_name' => __( 'Google Review', 'gimmefive' ),
			'edit_item'     => __( 'Edit Google Review', 'gimmefive' ),
			'view_item'     => __( 'View Google Review', 'gimmefive' ),
			'search_items'  => __( 'Search Google Reviews', 'gimmefive' ),
			'not_found'     => __( 'No Google reviews found.', 'gimmefive' ),
		);

		register_post_type(
			GIMMEFIVE_CPT,
			array(
				'labels'              => $labels,
				'public'              => false,
				'publicly_queryable'  => false,
				'has_archive'         => false,
				'exclude_from_search' => true,
				'show_ui'             => true,
				'show_in_menu'        => false,
				// Reviews stay out of the public REST API unless a site turns it on with this filter (review content is Google's).
				'show_in_rest'        => (bool) apply_filters( 'gimmefive_reviews_in_rest', false ),
				'rest_base'           => 'gimmefive-reviews',
				'supports'            => array( 'title', 'editor', 'custom-fields' ),
				// Own capability names for reviews, so they are separate from normal posts.
				'capability_type'     => array( 'gimmefive_review', 'gimmefive_reviews' ),
				// Let WordPress map edit, read and delete meta capabilities to the primitive ones below.
				'map_meta_cap'        => true,
				// Editors and above can manage reviews; Authors and Contributors cannot create, edit or publish them.
				'capabilities'        => array(
					'edit_posts'             => 'edit_others_posts',
					'edit_others_posts'      => 'edit_others_posts',
					'publish_posts'          => 'edit_others_posts',
					'read_private_posts'     => 'edit_others_posts',
					'delete_posts'           => 'edit_others_posts',
					'delete_private_posts'   => 'edit_others_posts',
					'delete_published_posts' => 'edit_others_posts',
					'delete_others_posts'    => 'edit_others_posts',
					'edit_private_posts'     => 'edit_others_posts',
					'edit_published_posts'   => 'edit_others_posts',
					'create_posts'           => 'edit_others_posts',
				),
			)
		);
	}

	/**
	 * Register structured post meta fields for REST API, Block Bindings, and Elementor Dynamic Tags.
	 * Internal deduplication and notification keys are kept private (show_in_rest => false).
	 */
	public static function register_post_meta(): void {
		$public_string_fields = array(
			'author_name',
			'author_avatar_local',
			'review_date',
			'reply_date',
			'keyword_tags',
			'source',
		);

		foreach ( $public_string_fields as $meta_key ) {
			register_post_meta(
				GIMMEFIVE_CPT,
				$meta_key,
				array(
					'type'              => 'string',
					'single'            => true,
					'show_in_rest'      => true,
					'sanitize_callback' => 'sanitize_text_field',
					'auth_callback'     => array( __CLASS__, 'meta_auth_callback' ),
				)
			);
		}

		// Internal tracking keys are excluded from public REST API responses.
		$private_string_fields = array(
			'review_hash',
			'google_review_id',
			'review_url',
			'place_id',
		);

		foreach ( $private_string_fields as $meta_key ) {
			register_post_meta(
				GIMMEFIVE_CPT,
				$meta_key,
				array(
					'type'              => 'string',
					'single'            => true,
					'show_in_rest'      => false,
					'sanitize_callback' => 'sanitize_text_field',
					'auth_callback'     => array( __CLASS__, 'meta_auth_callback' ),
				)
			);
		}

		$textarea_fields = array( 'review_text', 'owner_reply' );
		foreach ( $textarea_fields as $meta_key ) {
			register_post_meta(
				GIMMEFIVE_CPT,
				$meta_key,
				array(
					'type'              => 'string',
					'single'            => true,
					'show_in_rest'      => true,
					'sanitize_callback' => 'sanitize_textarea_field',
					'auth_callback'     => array( __CLASS__, 'meta_auth_callback' ),
				)
			);
		}

		register_post_meta(
			GIMMEFIVE_CPT,
			'rating',
			array(
				'type'              => 'integer',
				'single'            => true,
				'default'           => 5,
				'show_in_rest'      => true,
				'sanitize_callback' => static function ( $value ): int {
					return max( 1, min( 5, absint( $value ) ) );
				},
				'auth_callback'     => array( __CLASS__, 'meta_auth_callback' ),
			)
		);

		register_post_meta(
			GIMMEFIVE_CPT,
			'is_visible',
			array(
				'type'              => 'boolean',
				'single'            => true,
				'default'           => true,
				'show_in_rest'      => true,
				'sanitize_callback' => 'rest_sanitize_boolean',
				'auth_callback'     => array( __CLASS__, 'meta_auth_callback' ),
			)
		);

		register_post_meta(
			GIMMEFIVE_CPT,
			'alert_sent',
			array(
				'type'              => 'boolean',
				'single'            => true,
				'default'           => false,
				'show_in_rest'      => false,
				'sanitize_callback' => 'rest_sanitize_boolean',
				'auth_callback'     => array( __CLASS__, 'meta_auth_callback' ),
			)
		);
	}

	/**
	 * Restrict meta edits via REST to admins who can manage options.
	 */
	public static function meta_auth_callback(): bool {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Customize columns if an admin opens the native edit.php?post_type=gimmefive_review view.
	 *
	 * @param array<string, string> $columns Existing columns.
	 * @return array<string, string>
	 */
	public static function admin_columns( array $columns ): array {
		return array(
			'cb'                   => $columns['cb'] ?? '<input type="checkbox" />',
			'title'                => __( 'Review', 'gimmefive' ),
			'gimmefive_author'     => __( 'Author', 'gimmefive' ),
			'gimmefive_rating'     => __( 'Rating', 'gimmefive' ),
			'gimmefive_source'     => __( 'Source', 'gimmefive' ),
			'gimmefive_visibility' => __( 'Visible', 'gimmefive' ),
			'date'                 => __( 'Review Date', 'gimmefive' ),
		);
	}

	/**
	 * Render custom column values in the native CPT table.
	 */
	public static function render_admin_column( string $column, int $post_id ): void {
		switch ( $column ) {
			case 'gimmefive_author':
				echo esc_html( (string) get_post_meta( $post_id, 'author_name', true ) );
				break;
			case 'gimmefive_rating':
				$rating = absint( get_post_meta( $post_id, 'rating', true ) );
				echo esc_html( $rating . ' / 5' );
				break;
			case 'gimmefive_source':
				echo esc_html( (string) get_post_meta( $post_id, 'source', true ) );
				break;
			case 'gimmefive_visibility':
				$visible = 'publish' === get_post_status( $post_id );
				echo $visible ? esc_html__( 'Shown', 'gimmefive' ) : esc_html__( 'Hidden', 'gimmefive' );
				break;
		}
	}

	/**
	 * Allow Elementor Pro Loop Grid/Carousel to pick gimmefive_review while keeping SEO URLs disabled.
	 *
	 * @param array<string, string> $post_types Elementor public CPT map.
	 * @return array<string, string>
	 */
	public static function allow_elementor_loop_cpt( array $post_types ): array {
		$post_types[ GIMMEFIVE_CPT ] = __( 'Google Reviews (GimmeFive)', 'gimmefive' );
		return $post_types;
	}

	/**
	 * Loop Grid Query ID "gimmefive_reviews": visible reviews, newest first, with the Design tab filters and pinned reviews first.
	 */
	public static function filter_elementor_query( WP_Query $query ): void {
		self::apply_loop_query( $query, 1 );
	}

	/**
	 * Loop Grid Query ID "gimmefive_reviews_4star": same as above, but only 4 and 5 star reviews.
	 */
	public static function filter_elementor_query_4star( WP_Query $query ): void {
		self::apply_loop_query( $query, 4 );
	}

	/**
	 * Loop Grid Query ID "gimmefive_reviews_5star": same as above, but only 5 star reviews.
	 */
	public static function filter_elementor_query_5star( WP_Query $query ): void {
		self::apply_loop_query( $query, 5 );
	}

	/**
	 * Point an Elementor Loop Grid query at visible reviews and apply the Design tab filters (no text, short text, hidden words and reviewers).
	 *
	 * @param WP_Query $query      The Loop Grid query Elementor is about to run.
	 * @param int      $min_rating Lowest star rating to show.
	 */
	public static function apply_loop_query( WP_Query $query, int $min_rating ): void {
		$design = GimmeFive_Options::get_group( GimmeFive_Options::OPT_DESIGN );
		$query->set( 'post_type', GIMMEFIVE_CPT );
		$query->set( 'post_status', 'publish' );

		// The same text and reviewer filters the widgets use, taken from the Design tab.
		$filters = array(
			'min_rating'      => $min_rating,
			'min_length'      => max( ! empty( $design['hide_no_text'] ) ? 1 : 0, (int) ( $design['min_text_length'] ?? 0 ) ),
			'exclude_words'   => GimmeFive_Renderer::split_list( (string) ( $design['hide_words'] ?? '' ) ),
			'exclude_authors' => GimmeFive_Renderer::split_list( (string) ( $design['hide_reviewers'] ?? '' ) ),
		);
		$filters    = (array) apply_filters( 'gimmefive_loop_query_filters', $filters, $query );
		$meta_query = GimmeFive_Repository::build_meta_query( $filters );
		if ( count( $meta_query ) > 1 ) {
			// Keep any meta query Elementor or another plugin already set, and add ours next to it.
			$existing = $query->get( 'meta_query' );
			if ( is_array( $existing ) && ! empty( $existing ) ) {
				$meta_query = array( 'relation' => 'AND', $existing, $meta_query );
			}
			$query->set( 'meta_query', $meta_query );
		}

		// Pinned reviews first (when the Design tab says so), then newest first.
		$pinned_first = ! isset( $design['pinned_first'] ) || ! empty( $design['pinned_first'] );
		$query->set(
			'orderby',
			$pinned_first ? array( 'menu_order' => 'DESC', 'date' => 'DESC' ) : array( 'date' => 'DESC' )
		);
		$query->set( 'order', 'DESC' );
	}
}
