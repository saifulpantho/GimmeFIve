<?php
/**
 * Tab 2: Manage reviews, Manual Add/Edit & Reply form, CSV/JSON Bulk Importer, CSV Export, and Danger Zone reset.
 *
 * @package GimmeFive
 */

defined( 'ABSPATH' ) || exit;

$gimmefive_edit_id     = absint( $_GET['edit_review'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
// A trashed review is not editable; it must be restored first.
$gimmefive_editing     = $gimmefive_edit_id > 0 && GIMMEFIVE_CPT === get_post_type( $gimmefive_edit_id ) && 'trash' !== get_post_status( $gimmefive_edit_id ) ? GimmeFive_Repository::format_review( $gimmefive_edit_id ) : null;
$gimmefive_import_meta = GimmeFive_Importer::get_staged_meta();
// Progress of a batched import in progress (null before the first batch).
$gimmefive_import_progress = GimmeFive_Importer::get_progress();
// A staged file means the column-mapping form must be open so the owner can finish it.
$gimmefive_import_staged = is_array( $gimmefive_import_meta ) && ! empty( $gimmefive_import_meta['headers'] );

$gimmefive_paged_num   = max( 1, absint( $_GET['paged'] ?? 1 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$gimmefive_filter_stat = isset( $_GET['filter_status'] ) ? sanitize_key( wp_unslash( $_GET['filter_status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$gimmefive_filter_stat = in_array( $gimmefive_filter_stat, array( 'publish', 'draft' ), true ) ? $gimmefive_filter_stat : '';
$gimmefive_removed_cnt = count( GimmeFive_Repository::get_removed_list() );
// Reviews the owner removed from the site; they wait in the Trash so they can be restored.
$gimmefive_removed_reviews = GimmeFive_Repository::get_removed_reviews( 100 );
$gimmefive_filter_src  = isset( $_GET['filter_source'] ) ? sanitize_key( wp_unslash( $_GET['filter_source'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$gimmefive_search_term = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
// Show only reviews Google changed or badged reviews not found on Google.
$gimmefive_filter_attn = ! empty( $_GET['filter_attention'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
// Result of the last full check of reviews marked as Google reviews.
$gimmefive_check_info = get_option( GimmeFive_Review_Watch::OPT_CHECK, array() );
// Star rating filter (one exact rating), reply filter, pinned filter and sort order for the list.
$gimmefive_filter_rating = max( 0, min( 5, absint( $_GET['filter_rating'] ?? 0 ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$gimmefive_filter_reply  = isset( $_GET['filter_reply'] ) ? sanitize_key( wp_unslash( $_GET['filter_reply'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$gimmefive_filter_reply  = in_array( $gimmefive_filter_reply, array( 'yes', 'no' ), true ) ? $gimmefive_filter_reply : '';
$gimmefive_filter_pin    = ! empty( $_GET['filter_pinned'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
// Low ratings (1 to 3 stars), used by the stats card link.
$gimmefive_filter_low    = ! empty( $_GET['filter_low'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$gimmefive_list_sort     = isset( $_GET['sort'] ) ? sanitize_key( wp_unslash( $_GET['sort'] ) ) : 'newest'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$gimmefive_list_sort     = in_array( $gimmefive_list_sort, array( 'newest', 'oldest', 'highest', 'lowest' ), true ) ? $gimmefive_list_sort : 'newest';
// Site-wide filters from the Design tab, used to mark reviews that the website hides.
$gimmefive_gf_design = GimmeFive_Options::get_group( GimmeFive_Options::OPT_DESIGN );

$gimmefive_list_result = GimmeFive_Repository::query_reviews(
	array(
		'limit'        => 15,
		'paged'        => $gimmefive_paged_num,
		'only_visible' => false,
		'source'       => $gimmefive_filter_src,
		'status_filter' => $gimmefive_filter_stat,
		'search'       => $gimmefive_search_term,
		'attention'    => $gimmefive_filter_attn,
		'min_rating'   => $gimmefive_filter_rating > 0 ? $gimmefive_filter_rating : 1,
		'max_rating'   => $gimmefive_filter_rating > 0 ? $gimmefive_filter_rating : ( $gimmefive_filter_low ? 3 : 5 ),
		'has_reply'    => $gimmefive_filter_reply,
		'pinned_only'  => $gimmefive_filter_pin,
		'sort'         => $gimmefive_list_sort,
	)
);
// Numbers for the stats card above the list.
$gimmefive_stats = GimmeFive_Repository::get_dashboard_stats();
// Base address of this tab, used by the stats links, sortable headings and the clear-filters link.
$gimmefive_tab_url = admin_url( 'admin.php?page=' . GimmeFive_Admin::MENU_SLUG . '&tab=reviews' );
$gimmefive_total_all   = GimmeFive_Repository::get_stored_count( false );
$gimmefive_export_url  = wp_nonce_url( admin_url( 'admin-post.php?action=gimmefive_export_csv' ), 'gimmefive_export_csv' );
// Plain-wording labels for the raw source values stored on each review.
$gimmefive_source_labels = array(
	'serpapi'    => __( 'SerpApi', 'gimmefive' ),
	'places_api' => __( 'Google Places API', 'gimmefive' ),
	'csv_import' => __( 'CSV / JSON import', 'gimmefive' ),
	'manual'     => __( 'Added by hand', 'gimmefive' ),
	'ai_agent'   => __( 'Brownie (AI)', 'gimmefive' ),
);
?>
<?php // Brownie box first on the tab: one short prompt box for this page. ?>
<?php $gimmefive_brownie_key = 'reviews'; include __DIR__ . '/brownie-box.php'; ?>

<?php
// Stats card: average and its 30-day trend, new reviews this month, link and QR visits this month, low ratings without a reply.
$gimmefive_recent    = $gimmefive_stats['recent'];
$gimmefive_previous  = $gimmefive_stats['previous'];
$gimmefive_trend     = ( $gimmefive_recent['count'] > 0 && $gimmefive_previous['count'] > 0 ) ? round( $gimmefive_recent['avg'] - $gimmefive_previous['avg'], 1 ) : null;
$gimmefive_low_url   = add_query_arg( array( 'filter_reply' => 'no', 'sort' => 'lowest' ), $gimmefive_tab_url );
?>
<div class="gf-stats" role="group" aria-label="<?php esc_attr_e( 'Review stats', 'gimmefive' ); ?>">
	<div class="gf-stat">
		<span class="gf-stat-label"><?php esc_html_e( 'Average rating', 'gimmefive' ); ?></span>
		<?php if ( (int) $gimmefive_stats['summary']['total_count'] > 0 ) : ?>
			<span class="gf-stat-value"><?php echo esc_html( number_format_i18n( (float) $gimmefive_stats['summary']['avg_rating'], 1 ) ); ?> &#9733;</span>
			<span class="gf-stat-note">
				<?php
				if ( null === $gimmefive_trend ) {
					/* translators: %s: number of reviews */
					printf( esc_html__( 'From %s reviews', 'gimmefive' ), esc_html( number_format_i18n( (int) $gimmefive_stats['summary']['total_count'] ) ) );
				} elseif ( 0.0 === (float) $gimmefive_trend ) {
					esc_html_e( 'Last 30 days: same as the 30 days before', 'gimmefive' );
				} else {
					printf(
						/* translators: 1: average of the last 30 days, 2: up or down with the change */
						esc_html__( 'Last 30 days: %1$s (%2$s)', 'gimmefive' ),
						esc_html( number_format_i18n( (float) $gimmefive_recent['avg'], 1 ) ),
						/* translators: %s: change in average rating */
						esc_html( $gimmefive_trend > 0 ? sprintf( __( 'up %s', 'gimmefive' ), number_format_i18n( $gimmefive_trend, 1 ) ) : sprintf( __( 'down %s', 'gimmefive' ), number_format_i18n( abs( $gimmefive_trend ), 1 ) ) )
					);
				}
				?>
			</span>
		<?php else : ?>
			<span class="gf-stat-value">&ndash;</span>
			<span class="gf-stat-note"><?php esc_html_e( 'No reviews yet', 'gimmefive' ); ?></span>
		<?php endif; ?>
	</div>
	<div class="gf-stat">
		<span class="gf-stat-label"><?php esc_html_e( 'New this month', 'gimmefive' ); ?></span>
		<span class="gf-stat-value"><?php echo esc_html( number_format_i18n( (int) $gimmefive_stats['this_month']['count'] ) ); ?></span>
		<span class="gf-stat-note">
			<?php
			/* translators: %s: number of reviews last month */
			printf( esc_html__( '%s last month', 'gimmefive' ), esc_html( number_format_i18n( (int) $gimmefive_stats['last_month']['count'] ) ) );
			?>
		</span>
	</div>
	<div class="gf-stat">
		<span class="gf-stat-label"><?php esc_html_e( 'Share link and QR visits', 'gimmefive' ); ?></span>
		<span class="gf-stat-value"><?php echo esc_html( number_format_i18n( (int) $gimmefive_stats['visits_month'] ) ); ?></span>
		<span class="gf-stat-note">
			<?php
			/* translators: %s: visits last month */
			printf( esc_html__( 'This month (%s last month)', 'gimmefive' ), esc_html( number_format_i18n( (int) $gimmefive_stats['visits_last'] ) ) );
			?>
		</span>
	</div>
	<div class="gf-stat<?php echo (int) $gimmefive_stats['low_without_reply'] > 0 ? ' gf-stat-warn' : ''; ?>">
		<span class="gf-stat-label"><?php esc_html_e( 'Low ratings without a reply', 'gimmefive' ); ?></span>
		<span class="gf-stat-value"><?php echo esc_html( number_format_i18n( (int) $gimmefive_stats['low_without_reply'] ) ); ?></span>
		<span class="gf-stat-note">
			<?php if ( (int) $gimmefive_stats['low_without_reply'] > 0 ) : ?>
				<a href="<?php echo esc_url( add_query_arg( 'filter_low', 1, $gimmefive_low_url ) ); ?>"><?php esc_html_e( 'Show them', 'gimmefive' ); ?></a>
			<?php else : ?>
				<?php esc_html_e( '1 to 3 stars, all answered', 'gimmefive' ); ?>
			<?php endif; ?>
		</span>
	</div>
</div>

<!-- Stored Reviews Table: the main content of this tab, not collapsible. -->
<div class="gf-card-box gf-mt" id="gf-section-list">
	<div class="gf-table-header">
		<?php // Buttons that open the Add and Import sections below the list. ?>
		<div class="gf-list-actions">
			<a href="#gf-section-add" class="button button-primary" data-gf-open="gf-section-add"><?php esc_html_e( 'Add a review', 'gimmefive' ); ?></a>
			<a href="#gf-section-import" class="button" data-gf-open="gf-section-import"><?php esc_html_e( 'Import reviews', 'gimmefive' ); ?></a>
		</div>
		<h2>
			<?php
			printf(
				/* translators: %d: total matching reviews */
				esc_html__( 'Your reviews (%d)', 'gimmefive' ),
				absint( $gimmefive_list_result['total'] )
			);
			?>
		</h2>

		<?php // When the reviews marked as Google reviews were last checked against Google's full list. ?>
		<p class="description gf-badge-check-info">
			<?php if ( ! empty( $gimmefive_check_info['checked_at'] ) ) : ?>
				<?php
				printf(
					/* translators: 1: date of the last full check, 2: number of marked reviews not found */
					esc_html__( 'Reviews marked as Google reviews were last checked on %1$s (full SerpApi history import): %2$d not found on Google.', 'gimmefive' ),
					esc_html( get_date_from_gmt( (string) $gimmefive_check_info['checked_at'], get_option( 'date_format' ) ) ),
					absint( $gimmefive_check_info['not_found'] ?? 0 )
				);
				?>
			<?php else : ?>
				<?php esc_html_e( 'Reviews marked as Google reviews have not been checked yet. A full SerpApi history import checks them; a regular sync or the Places API sees only the newest few reviews.', 'gimmefive' ); ?>
			<?php endif; ?>
		</p>

		<div class="gf-table-tools">
			<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="gf-filter-form">
				<input type="hidden" name="page" value="<?php echo esc_attr( GimmeFive_Admin::MENU_SLUG ); ?>" />
				<input type="hidden" name="tab" value="reviews" />
				<label class="screen-reader-text" for="gf-filter-source"><?php esc_html_e( 'Filter reviews by where they came from', 'gimmefive' ); ?></label>
				<select id="gf-filter-source" name="filter_source">
					<option value=""><?php esc_html_e( 'All Sources', 'gimmefive' ); ?></option>
					<option value="serpapi" <?php selected( $gimmefive_filter_src, 'serpapi' ); ?>><?php esc_html_e( 'SerpApi', 'gimmefive' ); ?></option>
					<option value="places_api" <?php selected( $gimmefive_filter_src, 'places_api' ); ?>><?php esc_html_e( 'Places API', 'gimmefive' ); ?></option>
					<option value="ai_agent" <?php selected( $gimmefive_filter_src, 'ai_agent' ); ?>><?php esc_html_e( 'AI Agent (Brownie)', 'gimmefive' ); ?></option>
					<option value="csv_import" <?php selected( $gimmefive_filter_src, 'csv_import' ); ?>><?php esc_html_e( 'CSV / JSON Import', 'gimmefive' ); ?></option>
					<option value="manual" <?php selected( $gimmefive_filter_src, 'manual' ); ?>><?php esc_html_e( 'Manual', 'gimmefive' ); ?></option>
				</select>
				<label class="screen-reader-text" for="gf-filter-status"><?php esc_html_e( 'Filter reviews by visibility', 'gimmefive' ); ?></label>
				<select id="gf-filter-status" name="filter_status">
					<option value=""><?php esc_html_e( 'All visibility', 'gimmefive' ); ?></option>
					<option value="publish" <?php selected( $gimmefive_filter_stat, 'publish' ); ?>><?php esc_html_e( 'Visible', 'gimmefive' ); ?></option>
					<option value="draft" <?php selected( $gimmefive_filter_stat, 'draft' ); ?>><?php esc_html_e( 'Hidden', 'gimmefive' ); ?></option>
				</select>
				<label class="screen-reader-text" for="gf-filter-rating"><?php esc_html_e( 'Filter reviews by star rating', 'gimmefive' ); ?></label>
				<select id="gf-filter-rating" name="filter_rating">
					<option value="0"><?php esc_html_e( 'All ratings', 'gimmefive' ); ?></option>
					<?php for ( $gimmefive_gf_r = 5; $gimmefive_gf_r >= 1; $gimmefive_gf_r-- ) : ?>
						<option value="<?php echo esc_attr( (string) $gimmefive_gf_r ); ?>" <?php selected( $gimmefive_filter_rating, $gimmefive_gf_r ); ?>>
							<?php
							/* translators: %d: star rating */
							echo esc_html( sprintf( _n( '%d star', '%d stars', $gimmefive_gf_r, 'gimmefive' ), $gimmefive_gf_r ) );
							?>
						</option>
					<?php endfor; ?>
				</select>
				<label class="screen-reader-text" for="gf-filter-reply"><?php esc_html_e( 'Filter reviews by reply', 'gimmefive' ); ?></label>
				<select id="gf-filter-reply" name="filter_reply">
					<option value=""><?php esc_html_e( 'Replied or not', 'gimmefive' ); ?></option>
					<option value="no" <?php selected( $gimmefive_filter_reply, 'no' ); ?>><?php esc_html_e( 'No reply yet', 'gimmefive' ); ?></option>
					<option value="yes" <?php selected( $gimmefive_filter_reply, 'yes' ); ?>><?php esc_html_e( 'Has a reply', 'gimmefive' ); ?></option>
				</select>
				<label class="screen-reader-text" for="gf-list-sort"><?php esc_html_e( 'Sort reviews', 'gimmefive' ); ?></label>
				<select id="gf-list-sort" name="sort">
					<option value="newest" <?php selected( $gimmefive_list_sort, 'newest' ); ?>><?php esc_html_e( 'Newest first', 'gimmefive' ); ?></option>
					<option value="oldest" <?php selected( $gimmefive_list_sort, 'oldest' ); ?>><?php esc_html_e( 'Oldest first', 'gimmefive' ); ?></option>
					<option value="highest" <?php selected( $gimmefive_list_sort, 'highest' ); ?>><?php esc_html_e( 'Highest rating', 'gimmefive' ); ?></option>
					<option value="lowest" <?php selected( $gimmefive_list_sort, 'lowest' ); ?>><?php esc_html_e( 'Lowest rating', 'gimmefive' ); ?></option>
				</select>
				<?php if ( $gimmefive_filter_low ) : ?>
					<?php // Keep the stats card's "1 to 3 stars" filter when the form is sent again. ?>
					<input type="hidden" name="filter_low" value="1" />
				<?php endif; ?>
				<label class="gf-filter-attention"><input type="checkbox" name="filter_pinned" value="1" <?php checked( $gimmefive_filter_pin ); ?> /> <?php esc_html_e( 'Pinned only', 'gimmefive' ); ?></label>
				<label class="gf-filter-attention"><input type="checkbox" name="filter_attention" value="1" <?php checked( $gimmefive_filter_attn ); ?> /> <?php esc_html_e( 'Needs my attention', 'gimmefive' ); ?></label>
				<label class="screen-reader-text" for="gf-filter-search"><?php esc_html_e( 'Search reviews', 'gimmefive' ); ?></label>
				<input id="gf-filter-search" type="search" name="s" value="<?php echo esc_attr( $gimmefive_search_term ); ?>" placeholder="<?php esc_attr_e( 'Search reviews...', 'gimmefive' ); ?>" />
				<button type="submit" class="button"><?php esc_html_e( 'Filter', 'gimmefive' ); ?></button>
			</form>
			<?php if ( $gimmefive_total_all > 0 ) : ?>
				<a href="<?php echo esc_url( $gimmefive_export_url ); ?>" class="button button-secondary">
					<?php esc_html_e( 'Export Reviews (CSV)', 'gimmefive' ); ?>
				</a>
			<?php endif; ?>
		</div>
	</div>

	<?php
	// Count AI-added reviews that are hidden and waiting for the owner's approval.
	$gimmefive_ai_pending_count = GimmeFive_Admin::count_ai_pending();
	?>
	<?php if ( $gimmefive_ai_pending_count > 0 ) : ?>
		<?php // Notice box with a one-click button that publishes every review waiting for approval. ?>
		<div class="notice notice-warning inline">
			<p>
				<?php
				printf(
					/* translators: %d: number of reviews added by AI waiting for approval */
					esc_html__( '%d review(s) added by AI are waiting for your approval. They are hidden until you approve them.', 'gimmefive' ),
					absint( $gimmefive_ai_pending_count )
				);
				?>
			</p>
			<?php
			$gimmefive_confirm_approve = sprintf(
				/* translators: %d: number of reviews added by AI that wait for approval */
				__( 'Publish %d AI draft review(s) to your public website now?', 'gimmefive' ),
				$gimmefive_ai_pending_count
			);
			?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('<?php echo esc_js( $gimmefive_confirm_approve ); ?>');">
				<?php wp_nonce_field( 'gimmefive_approve_ai_drafts' ); ?>
				<input type="hidden" name="action" value="gimmefive_approve_ai_drafts" />
				<button type="submit" class="button button-primary">
					<?php
					printf(
						/* translators: %d: number of reviews waiting for approval that the Approve button will publish */
						esc_html__( 'Approve all %d waiting reviews', 'gimmefive' ),
						absint( $gimmefive_ai_pending_count )
					);
					?>
				</button>
			</form>
		</div>
	<?php endif; ?>

	<?php // Bulk actions: the row checkboxes join this form through their form="" attribute, because rows hold forms of their own. ?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="gf-bulk-form" class="gf-bulkbar" data-gf-confirm-remove="<?php esc_attr_e( 'Remove the ticked reviews from your site? They stay on Google and can be restored from Removed reviews.', 'gimmefive' ); ?>">
		<?php wp_nonce_field( 'gimmefive_bulk_reviews' ); ?>
		<input type="hidden" name="action" value="gimmefive_bulk_reviews" />
		<label class="screen-reader-text" for="gf-bulk-do"><?php esc_html_e( 'Action for the ticked reviews', 'gimmefive' ); ?></label>
		<select id="gf-bulk-do" name="bulk_do">
			<option value=""><?php esc_html_e( 'Bulk actions', 'gimmefive' ); ?></option>
			<option value="show"><?php esc_html_e( 'Show on website', 'gimmefive' ); ?></option>
			<option value="hide"><?php esc_html_e( 'Hide from website', 'gimmefive' ); ?></option>
			<option value="pin"><?php esc_html_e( 'Pin to the top', 'gimmefive' ); ?></option>
			<option value="unpin"><?php esc_html_e( 'Unpin', 'gimmefive' ); ?></option>
			<option value="badge_on"><?php esc_html_e( 'Mark as Google review', 'gimmefive' ); ?></option>
			<option value="badge_off"><?php esc_html_e( 'Unmark as Google review', 'gimmefive' ); ?></option>
			<option value="remove"><?php esc_html_e( 'Remove from site', 'gimmefive' ); ?></option>
		</select>
		<button type="submit" class="button"><?php esc_html_e( 'Apply', 'gimmefive' ); ?></button>
		<span class="gf-bulk-count description" aria-live="polite"></span>
	</form>

	<div class="gf-table-scroll">
	<table class="widefat striped gf-reviews-table">
		<thead>
			<tr>
				<td class="check-column gf-check-col"><label class="screen-reader-text" for="gf-check-all"><?php esc_html_e( 'Select all reviews on this page', 'gimmefive' ); ?></label><input type="checkbox" id="gf-check-all" /></td>
				<th><?php esc_html_e( 'Reviewer', 'gimmefive' ); ?></th>
				<th><?php esc_html_e( 'Rating', 'gimmefive' ); ?></th>
				<th><?php esc_html_e( 'Review & Reply', 'gimmefive' ); ?></th>
				<th><?php esc_html_e( 'Source', 'gimmefive' ); ?></th>
				<th><?php esc_html_e( 'Date', 'gimmefive' ); ?></th>
				<th><?php esc_html_e( 'Status', 'gimmefive' ); ?></th>
				<th><?php esc_html_e( 'Actions', 'gimmefive' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php if ( empty( $gimmefive_list_result['items'] ) ) : ?>
				<?php // Any active filter or search term switches the empty message and offers a way back to the full list. ?>
				<?php $gimmefive_filters_active = '' !== $gimmefive_filter_src || '' !== $gimmefive_filter_stat || '' !== $gimmefive_search_term || $gimmefive_filter_attn || $gimmefive_filter_rating > 0 || '' !== $gimmefive_filter_reply || $gimmefive_filter_pin || $gimmefive_filter_low; ?>
				<?php $gimmefive_all_reviews_url = admin_url( 'admin.php?page=' . GimmeFive_Admin::MENU_SLUG . '&tab=reviews' ); ?>
				<tr>
					<td colspan="8">
						<?php if ( $gimmefive_filters_active ) : ?>
							<?php esc_html_e( 'No reviews match these filters. Clear the filters to see all reviews.', 'gimmefive' ); ?>
							<a href="<?php echo esc_url( $gimmefive_all_reviews_url ); ?>"><?php esc_html_e( 'Clear the filters', 'gimmefive' ); ?></a>
						<?php else : ?>
							<?php esc_html_e( 'No reviews stored yet. Sync from Google, import a CSV/JSON file, or add one manually above.', 'gimmefive' ); ?>
						<?php endif; ?>
					</td>
				</tr>
			<?php else : ?>
				<?php foreach ( $gimmefive_list_result['items'] as $gimmefive_rev ) : ?>
					<?php
					$gimmefive_rid        = (int) $gimmefive_rev['id'];
					$gimmefive_reviewer   = (string) $gimmefive_rev['author_name'];
					// The edit form sits below the list, so the link jumps straight to it.
					$gimmefive_edit_url   = admin_url( 'admin.php?page=' . GimmeFive_Admin::MENU_SLUG . '&tab=reviews&edit_review=' . $gimmefive_rid ) . '#gf-section-add';
					$gimmefive_toggle_url = wp_nonce_url(
						admin_url( 'admin-post.php?action=gimmefive_toggle_review&review_id=' . $gimmefive_rid . '&visible=' . ( $gimmefive_rev['is_visible'] ? '0' : '1' ) ),
						'gimmefive_toggle_review_' . $gimmefive_rid
					);
					// Link that flips the verified-Google flag for this review.
					$gimmefive_verified_url = wp_nonce_url(
						admin_url( 'admin-post.php?action=gimmefive_toggle_verified&review_id=' . $gimmefive_rid . '&verified=' . ( $gimmefive_rev['verified_google'] ? '0' : '1' ) ),
						'gimmefive_toggle_verified_' . $gimmefive_rid
					);
					$gimmefive_del_url    = wp_nonce_url(
						admin_url( 'admin-post.php?action=gimmefive_delete_review&review_id=' . $gimmefive_rid ),
						'gimmefive_delete_review_' . $gimmefive_rid
					);
					// Link that pins or unpins this review.
					$gimmefive_pin_url = wp_nonce_url(
						admin_url( 'admin-post.php?action=gimmefive_toggle_pin&review_id=' . $gimmefive_rid . '&pin=' . ( ! empty( $gimmefive_rev['pinned'] ) ? '0' : '1' ) ),
						'gimmefive_toggle_pin_' . $gimmefive_rid
					);
					// Why the website hides this review even though it is visible (Design tab filters), or empty.
					$gimmefive_filtered = GimmeFive_Renderer::filter_reason( $gimmefive_rev, $gimmefive_gf_design );
					?>
					<tr>
						<th scope="row" class="check-column gf-check-col">
							<label class="screen-reader-text" for="gf-check-<?php echo esc_attr( (string) $gimmefive_rid ); ?>">
								<?php
								/* translators: %s: reviewer name */
								echo esc_html( sprintf( __( 'Select the review by %s', 'gimmefive' ), $gimmefive_reviewer ) );
								?>
							</label>
							<input type="checkbox" id="gf-check-<?php echo esc_attr( (string) $gimmefive_rid ); ?>" class="gf-row-check" name="review_ids[]" value="<?php echo esc_attr( (string) $gimmefive_rid ); ?>" form="gf-bulk-form" />
						</th>
						<td>
							<div class="gf-admin-reviewer">
								<?php if ( ! empty( $gimmefive_rev['author_avatar_local'] ) ) : ?>
									<img src="<?php echo esc_url( (string) $gimmefive_rev['author_avatar_local'] ); ?>" width="32" height="32" alt="" class="gf-admin-avatar" />
								<?php endif; ?>
								<strong><?php echo esc_html( (string) $gimmefive_rev['author_name'] ); ?></strong>
							</div>
						</td>
						<td>
							<span aria-hidden="true"><?php echo esc_html( (string) $gimmefive_rev['rating'] ); ?> ★</span>
							<span class="screen-reader-text">
								<?php
								printf(
									/* translators: %d: star rating out of five */
									esc_html__( '%d out of 5 stars', 'gimmefive' ),
									absint( $gimmefive_rev['rating'] )
								);
								?>
							</span>
						</td>
						<td>
							<div><?php echo esc_html( wp_html_excerpt( (string) $gimmefive_rev['review_text'], 120, '...' ) ); ?></div>
							<?php if ( ! empty( $gimmefive_rev['owner_reply'] ) ) : ?>
								<div class="gf-admin-reply"><em><?php esc_html_e( 'Owner reply:', 'gimmefive' ); ?></em> <?php echo esc_html( wp_html_excerpt( (string) $gimmefive_rev['owner_reply'], 80, '...' ) ); ?></div>
							<?php endif; ?>
							<?php
							// Compare panel for a review Google changed: old and new wording side by side, with the owner's choices.
							$gimmefive_row_state = (string) get_post_meta( $gimmefive_rid, GimmeFive_Review_Watch::META_STATE, true );
							?>
							<?php if ( in_array( $gimmefive_row_state, array( 'changed', 'pending', 'notice' ), true ) ) : ?>
								<?php
								if ( 'changed' === $gimmefive_row_state ) {
									$gimmefive_before = GimmeFive_Review_Watch::read_version( $gimmefive_rid, GimmeFive_Review_Watch::META_OLD );
									$gimmefive_after  = GimmeFive_Review_Watch::current_version( $gimmefive_rid );
								} else {
									$gimmefive_before = GimmeFive_Review_Watch::current_version( $gimmefive_rid );
									$gimmefive_after  = GimmeFive_Review_Watch::read_version( $gimmefive_rid, GimmeFive_Review_Watch::META_NEW );
								}
								$gimmefive_when = (string) get_post_meta( $gimmefive_rid, GimmeFive_Review_Watch::META_AT, true );
								?>
								<details class="gf-change-compare">
									<summary><?php echo 'changed' === $gimmefive_row_state ? esc_html__( 'Compare with the old wording', 'gimmefive' ) : esc_html__( 'See the change from Google', 'gimmefive' ); ?></summary>
									<?php if ( '' !== $gimmefive_when ) : ?>
										<p class="description">
											<?php
											printf(
												/* translators: %s: date the change was found */
												esc_html__( 'Found on %s.', 'gimmefive' ),
												esc_html( get_date_from_gmt( $gimmefive_when, get_option( 'date_format' ) ) )
											);
											?>
										</p>
									<?php endif; ?>
									<p><strong><?php echo 'changed' === $gimmefive_row_state ? esc_html__( 'Before (saved):', 'gimmefive' ) : esc_html__( 'On your site now:', 'gimmefive' ); ?></strong>
										<?php echo esc_html( $gimmefive_before['author_name'] . ', ' . $gimmefive_before['rating'] . '★: ' . $gimmefive_before['review_text'] ); ?></p>
									<p><strong><?php echo 'changed' === $gimmefive_row_state ? esc_html__( 'Now (from Google, live):', 'gimmefive' ) : esc_html__( 'On Google now:', 'gimmefive' ); ?></strong>
										<?php echo esc_html( $gimmefive_after['author_name'] . ', ' . $gimmefive_after['rating'] . '★: ' . $gimmefive_after['review_text'] ); ?></p>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="gf-inline-form">
										<?php wp_nonce_field( 'gimmefive_review_change_' . $gimmefive_rid ); ?>
										<input type="hidden" name="action" value="gimmefive_review_change" />
										<input type="hidden" name="review_id" value="<?php echo esc_attr( (string) $gimmefive_rid ); ?>" />
										<?php if ( 'changed' === $gimmefive_row_state ) : ?>
											<button type="submit" name="do" value="seen" class="button button-small"><?php esc_html_e( 'Keep the new wording', 'gimmefive' ); ?></button>
											<button type="submit" name="do" value="restore" class="button button-small"><?php esc_html_e( 'Restore the old wording', 'gimmefive' ); ?></button>
										<?php else : ?>
											<button type="submit" name="do" value="apply" class="button button-small button-primary"><?php echo 'pending' === $gimmefive_row_state ? esc_html__( 'Approve the change', 'gimmefive' ) : esc_html__( 'Apply the change', 'gimmefive' ); ?></button>
											<button type="submit" name="do" value="keep" class="button button-small"><?php esc_html_e( 'Keep my current wording', 'gimmefive' ); ?></button>
										<?php endif; ?>
									</form>
								</details>
							<?php endif; ?>
							<?php if ( 'not_found' === (string) get_post_meta( $gimmefive_rid, GimmeFive_Review_Watch::META_CHECK, true ) ) : ?>
								<?php
								// Form that links this badged review to the matching review a Google sync stored.
								$gimmefive_cands = GimmeFive_Review_Watch::link_candidates( $gimmefive_reviewer, $gimmefive_rid );
								?>
								<details class="gf-link-google">
									<summary><?php esc_html_e( 'Link to Google review', 'gimmefive' ); ?></summary>
									<?php if ( empty( $gimmefive_cands ) ) : ?>
										<p class="description"><?php esc_html_e( 'No synced Google reviews to link to yet. Run a full SerpApi history import first.', 'gimmefive' ); ?></p>
									<?php else : ?>
										<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="gf-inline-form">
											<?php wp_nonce_field( 'gimmefive_link_google_' . $gimmefive_rid ); ?>
											<input type="hidden" name="action" value="gimmefive_link_google" />
											<input type="hidden" name="review_id" value="<?php echo esc_attr( (string) $gimmefive_rid ); ?>" />
											<label class="screen-reader-text" for="gf-link-<?php echo esc_attr( (string) $gimmefive_rid ); ?>"><?php esc_html_e( 'Matching Google review', 'gimmefive' ); ?></label>
											<select id="gf-link-<?php echo esc_attr( (string) $gimmefive_rid ); ?>" name="target_id">
												<?php foreach ( $gimmefive_cands as $gimmefive_cand ) : ?>
													<option value="<?php echo esc_attr( (string) $gimmefive_cand['id'] ); ?>"><?php echo esc_html( $gimmefive_cand['label'] ); ?></option>
												<?php endforeach; ?>
											</select>
											<button type="submit" class="button button-small"><?php esc_html_e( 'Link', 'gimmefive' ); ?></button>
											<p class="description"><?php esc_html_e( 'This review keeps its wording and badge and takes the Google ID. The synced copy is hidden (not deleted) so it does not show twice.', 'gimmefive' ); ?></p>
										</form>
									<?php endif; ?>
								</details>
							<?php endif; ?>
						</td>
						<?php
						// Unknown source values are shown as they are stored.
						$gimmefive_src_raw   = (string) $gimmefive_rev['source'];
						$gimmefive_src_label = $gimmefive_source_labels[ $gimmefive_src_raw ] ?? $gimmefive_src_raw;
						?>
						<td><span class="gf-source-tag"><?php echo esc_html( $gimmefive_src_label ); ?></span></td>
						<td><?php echo esc_html( substr( (string) $gimmefive_rev['review_date'], 0, 10 ) ); ?></td>
						<td>
							<?php // Pinned reviews show first on the website. ?>
							<?php if ( ! empty( $gimmefive_rev['pinned'] ) ) : ?>
								<span class="gf-pill gf-pill-pin"><?php esc_html_e( 'Pinned', 'gimmefive' ); ?></span>
							<?php endif; ?>
							<?php if ( $gimmefive_rev['is_visible'] && '' !== $gimmefive_filtered ) : ?>
								<?php // Visible, but a Design tab filter keeps it off the website. ?>
								<span class="gf-pill gf-pill-muted" title="<?php esc_attr_e( 'Visible, but a review filter in the Design tab keeps it off your website.', 'gimmefive' ); ?>">
									<?php
									/* translators: %s: filter reason such as No text */
									echo esc_html( sprintf( __( 'Hidden by filter: %s', 'gimmefive' ), $gimmefive_filtered ) );
									?>
								</span>
							<?php elseif ( $gimmefive_rev['is_visible'] ) : ?>
								<span class="gf-pill gf-pill-success"><?php esc_html_e( 'Visible', 'gimmefive' ); ?></span>
							<?php else : ?>
								<?php // Hidden AI-added reviews show a waiting label instead of the plain hidden label. ?>
								<span class="gf-pill gf-pill-muted"><?php echo '1' === (string) get_post_meta( $gimmefive_rid, 'ai_pending', true ) ? esc_html__( 'Waiting for approval', 'gimmefive' ) : esc_html__( 'Hidden', 'gimmefive' ); ?></span>
							<?php endif; ?>
							<?php // Small Google pill when the review is flagged as a real Google review. ?>
							<?php if ( ! empty( $gimmefive_rev['verified_google'] ) ) : ?>
								<span class="gf-pill gf-pill-success"><?php esc_html_e( 'Google', 'gimmefive' ); ?></span>
								<?php
								// Result of the badge check: not found on Google, or not checked yet for reviews that did not come from a sync.
								$gimmefive_check  = (string) get_post_meta( $gimmefive_rid, GimmeFive_Review_Watch::META_CHECK, true );
								$gimmefive_synced = in_array( $gimmefive_src_raw, array( 'serpapi', 'places_api' ), true );
								?>
								<?php if ( 'not_found' === $gimmefive_check ) : ?>
									<span class="gf-pill gf-pill-warning" title="<?php esc_attr_e( 'The last full SerpApi history import did not find this review on Google. The badge stays until you change it.', 'gimmefive' ); ?>"><?php esc_html_e( 'Not found on Google', 'gimmefive' ); ?></span>
								<?php elseif ( '' === $gimmefive_check && ! $gimmefive_synced ) : ?>
									<span class="gf-pill gf-pill-muted" title="<?php esc_attr_e( 'Not checked yet. Only a full SerpApi history import sees every Google review; a regular sync or the Places API sees only the newest few.', 'gimmefive' ); ?>"><?php esc_html_e( "Couldn't check", 'gimmefive' ); ?></span>
								<?php endif; ?>
							<?php endif; ?>
							<?php
							// Pill for a change Google made to this review.
							$gimmefive_state = (string) get_post_meta( $gimmefive_rid, GimmeFive_Review_Watch::META_STATE, true );
							?>
							<?php // A low rating with no reply is worth answering. ?>
							<?php if ( (int) $gimmefive_rev['rating'] <= 3 && '' === trim( (string) $gimmefive_rev['owner_reply'] ) ) : ?>
								<span class="gf-pill gf-pill-warning"><?php esc_html_e( 'No reply yet', 'gimmefive' ); ?></span>
							<?php endif; ?>
							<?php if ( 'changed' === $gimmefive_state ) : ?>
								<span class="gf-pill gf-pill-warning"><?php esc_html_e( 'Changed on Google', 'gimmefive' ); ?></span>
							<?php elseif ( 'pending' === $gimmefive_state || 'notice' === $gimmefive_state ) : ?>
								<span class="gf-pill gf-pill-warning"><?php esc_html_e( 'Google change waiting', 'gimmefive' ); ?></span>
							<?php endif; ?>
						</td>
						<td class="gf-row-actions">
							<a href="<?php echo esc_url( $gimmefive_edit_url ); ?>"><?php esc_html_e( 'Edit / Reply', 'gimmefive' ); ?> <span class="screen-reader-text"><?php echo esc_html( $gimmefive_reviewer ); ?></span></a> |
							<a href="<?php echo esc_url( $gimmefive_toggle_url ); ?>"><?php echo $gimmefive_rev['is_visible'] ? esc_html__( 'Hide', 'gimmefive' ) : esc_html__( 'Show', 'gimmefive' ); ?> <span class="screen-reader-text"><?php echo esc_html( $gimmefive_reviewer ); ?></span></a> |
							<a href="<?php echo esc_url( $gimmefive_pin_url ); ?>"><?php echo ! empty( $gimmefive_rev['pinned'] ) ? esc_html__( 'Unpin', 'gimmefive' ) : esc_html__( 'Pin', 'gimmefive' ); ?> <span class="screen-reader-text"><?php echo esc_html( $gimmefive_reviewer ); ?></span></a> |
							<a href="<?php echo esc_url( $gimmefive_verified_url ); ?>"><?php echo ! empty( $gimmefive_rev['verified_google'] ) ? esc_html__( 'Unmark as Google review', 'gimmefive' ) : esc_html__( 'Mark as Google review', 'gimmefive' ); ?> <span class="screen-reader-text"><?php echo esc_html( $gimmefive_reviewer ); ?></span></a> |
							<a href="<?php echo esc_url( $gimmefive_del_url ); ?>" class="gf-delete-link" onclick="return confirm('<?php echo esc_js( __( 'Remove this review from your site? It stays on Google and is not deleted there. You can restore it later from Removed reviews. To keep it stored but only hidden, use Hide instead.', 'gimmefive' ) ); ?>');"><?php esc_html_e( 'Remove from site', 'gimmefive' ); ?> <span class="screen-reader-text"><?php echo esc_html( $gimmefive_reviewer ); ?></span></a>
						</td>
					</tr>
				<?php endforeach; ?>
			<?php endif; ?>
		</tbody>
	</table>
	</div>

	<?php if ( $gimmefive_list_result['max_pages'] > 1 ) : ?>
		<div class="tablenav bottom">
			<div class="tablenav-pages">
				<?php
				echo wp_kses_post(
					paginate_links(
						array(
							'base'    => add_query_arg( 'paged', '%#%' ),
							'format'  => '',
							'current' => $gimmefive_paged_num,
							'total'   => $gimmefive_list_result['max_pages'],
						)
					)
				);
				?>
			</div>
		</div>
	<?php endif; ?>
</div>

<?php // Adding and importing come after the list; the buttons above the list open them. ?>
<?php // Add or edit one review: open while editing so the form is right there. ?>
<details class="gf-section" id="gf-section-add"<?php echo $gimmefive_editing ? ' open' : ''; ?>>
	<summary class="gf-section-title">
		<span class="gf-section-name"><?php esc_html_e( 'Add or edit one review', 'gimmefive' ); ?></span>
		<span class="gf-section-hint"><?php esc_html_e( 'Type in a review by hand', 'gimmefive' ); ?></span>
	</summary>
	<div class="gf-section-body">
		<p class="description">
			<?php esc_html_e( 'Add older or missed public Google reviews copied from your Google Business Profile, or add/edit the business owner response.', 'gimmefive' ); ?>
		</p>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'gimmefive_save_review' ); ?>
			<input type="hidden" name="action" value="gimmefive_save_review" />
			<input type="hidden" name="review_id" value="<?php echo esc_attr( (string) ( $gimmefive_editing['id'] ?? 0 ) ); ?>" />

			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="gf-rev-author"><?php esc_html_e( 'Reviewer Name', 'gimmefive' ); ?></label></th>
					<td><input id="gf-rev-author" name="author_name" type="text" class="regular-text" required value="<?php echo esc_attr( (string) ( $gimmefive_editing['author_name'] ?? '' ) ); ?>" /></td>
				</tr>
				<?php
				// Current reviewer photo URL from the Media Library (empty for new reviews or when none is set).
				$gimmefive_avatar_val = (string) ( $gimmefive_editing['author_avatar_local'] ?? '' );
				?>
				<tr>
					<th scope="row"><?php esc_html_e( 'Reviewer photo', 'gimmefive' ); ?></th>
					<td>
						<?php // Hidden field carries the chosen Media Library URL; admin.js fills it from the picker. ?>
						<input type="hidden" name="author_avatar_local" id="gf-avatar-url" value="<?php echo esc_attr( $gimmefive_avatar_val ); ?>" />
						<?php // Preview is hidden until a photo is chosen. ?>
						<img id="gf-avatar-preview" width="48" height="48" alt="" class="gf-admin-avatar"<?php echo '' !== $gimmefive_avatar_val ? ' src="' . esc_url( $gimmefive_avatar_val ) . '"' : ' hidden'; ?> />
						<p>
							<button type="button" class="button" id="gf-avatar-choose"><?php esc_html_e( 'Choose image', 'gimmefive' ); ?></button>
							<button type="button" class="button button-link-delete" id="gf-avatar-remove"><?php esc_html_e( 'Remove', 'gimmefive' ); ?></button>
						</p>
						<p class="description"><?php esc_html_e( 'Optional. Pick an image from your Media Library (images from other websites are not downloaded).', 'gimmefive' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="gf-rev-rating"><?php esc_html_e( 'Star Rating', 'gimmefive' ); ?></label></th>
					<td>
						<select id="gf-rev-rating" name="rating">
							<?php $gimmefive_cur_rating = (int) ( $gimmefive_editing['rating'] ?? 5 ); ?>
							<?php for ( $gimmefive_r = 5; $gimmefive_r >= 1; $gimmefive_r-- ) : ?>
								<?php
								$gimmefive_star_label = sprintf(
									/* translators: %d: star rating (1 to 5) */
									_n( '%d Star', '%d Stars', $gimmefive_r, 'gimmefive' ),
									$gimmefive_r
								);
								?>
								<option value="<?php echo esc_attr( (string) $gimmefive_r ); ?>" <?php selected( $gimmefive_cur_rating, $gimmefive_r ); ?>>
									<?php echo esc_html( $gimmefive_star_label ); ?>
								</option>
							<?php endfor; ?>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="gf-rev-date"><?php esc_html_e( 'Review Date (UTC)', 'gimmefive' ); ?></label></th>
					<td>
						<input id="gf-rev-date" name="review_date" type="text" class="regular-text" placeholder="YYYY-MM-DD HH:MM:SS" value="<?php echo esc_attr( (string) ( $gimmefive_editing['review_date'] ?? current_time( 'mysql', true ) ) ); ?>" />
						<p class="description"><?php esc_html_e( 'Leave as is for today, or type YYYY-MM-DD HH:MM:SS in UTC', 'gimmefive' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="gf-rev-text"><?php esc_html_e( 'Review Text', 'gimmefive' ); ?></label></th>
					<td><textarea id="gf-rev-text" name="review_text" rows="4" class="large-text"><?php echo esc_textarea( (string) ( $gimmefive_editing['review_text'] ?? '' ) ); ?></textarea></td>
				</tr>
				<tr>
					<th scope="row"><label for="gf-rev-reply"><?php esc_html_e( 'Owner Reply', 'gimmefive' ); ?></label></th>
					<td>
						<textarea id="gf-rev-reply" name="owner_reply" rows="3" class="large-text" placeholder="<?php esc_attr_e( 'Optional business owner response...', 'gimmefive' ); ?>"><?php echo esc_textarea( (string) ( $gimmefive_editing['owner_reply'] ?? '' ) ); ?></textarea>
						<?php // Owners often expect a reply here to reach Google; say plainly that it does not. ?>
						<p class="description"><?php esc_html_e( 'Shows on your website only. It isn\'t posted to Google. To answer on Google, reply in your Google Business Profile.', 'gimmefive' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="gf-rev-tags"><?php esc_html_e( 'Keyword Tags', 'gimmefive' ); ?></label></th>
					<td>
						<input id="gf-rev-tags" name="keyword_tags" type="text" class="regular-text" placeholder="friendly, fast" value="<?php echo esc_attr( (string) ( $gimmefive_editing['keyword_tags'] ?? '' ) ); ?>" />
						<p class="description"><?php esc_html_e( 'Optional. Separate words with commas', 'gimmefive' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Visibility', 'gimmefive' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="is_visible" value="1" <?php checked( $gimmefive_editing ? ! empty( $gimmefive_editing['is_visible'] ) : true ); ?> />
							<?php esc_html_e( 'Show on your website (visible to visitors)', 'gimmefive' ); ?>
						</label>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Google Review', 'gimmefive' ); ?></th>
					<td>
						<label>
							<?php // New reviews start unticked: the owner confirms the review is really on Google. ?>
							<input type="checkbox" name="verified_google" value="1" <?php checked( $gimmefive_editing ? ! empty( $gimmefive_editing['verified_google'] ) : false ); ?> />
							<?php esc_html_e( 'This is a real Google review', 'gimmefive' ); ?>
						</label>
						<p class="description"><?php esc_html_e( 'Tick this only if the review is on your Google Business Profile.', 'gimmefive' ); ?></p>
					</td>
				</tr>
			</table>

			<p class="submit">
				<button type="submit" class="button button-primary">
					<?php echo $gimmefive_editing ? esc_html__( 'Update Review', 'gimmefive' ) : esc_html__( 'Add Google Review', 'gimmefive' ); ?>
				</button>
				<?php if ( $gimmefive_editing ) : ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . GimmeFive_Admin::MENU_SLUG . '&tab=reviews' ) ); ?>" class="button button-secondary">
						<?php esc_html_e( 'Cancel Edit', 'gimmefive' ); ?>
					</a>
				<?php endif; ?>
			</p>
		</form>
	</div>
</details>

<?php // Import reviews from a file: open only while a staged upload is waiting for its column mapping. ?>
<details class="gf-section" id="gf-section-import"<?php echo $gimmefive_import_staged ? ' open' : ''; ?>>
	<summary class="gf-section-title">
		<span class="gf-section-name"><?php esc_html_e( 'Import reviews from a file', 'gimmefive' ); ?></span>
		<span class="gf-section-hint"><?php esc_html_e( 'CSV or JSON from Google or a spreadsheet', 'gimmefive' ); ?></span>
	</summary>
	<div class="gf-section-body">
		<p class="description">
			<?php esc_html_e( 'Import your complete historical Google review export (CSV or JSON) once. Duplicates across API syncs and imports are automatically skipped.', 'gimmefive' ); ?>
		</p>

		<details class="gf-details-guide">
			<summary><?php esc_html_e( 'How to Export All Google Reviews to CSV / JSON', 'gimmefive' ); ?></summary>
			<div class="gf-details-body">
				<p><strong><?php esc_html_e( 'Option 1 — Google Takeout (Official & Free):', 'gimmefive' ); ?></strong></p>
				<ol>
					<li><?php esc_html_e( 'Visit takeout.google.com while signed in with your Google Business Profile account.', 'gimmefive' ); ?></li>
					<li><?php esc_html_e( 'Click "Deselect all", then check "Google Business Profile" and choose JSON format.', 'gimmefive' ); ?></li>
					<li><?php esc_html_e( 'Download and unzip your export, then upload the reviews .json file below.', 'gimmefive' ); ?></li>
				</ol>
				<p><strong><?php esc_html_e( 'Option 2 — Apify ($5/mo Free Credit, No Card Required):', 'gimmefive' ); ?></strong></p>
				<ol>
					<li><?php esc_html_e( 'Create a free account at apify.com (includes $5/month free credit, no credit card required).', 'gimmefive' ); ?></li>
					<li><?php esc_html_e( 'Run the Google Maps Reviews Scraper with your business listing URL or Place ID.', 'gimmefive' ); ?></li>
					<li><?php esc_html_e( 'Download the dataset as CSV or JSON and upload it below.', 'gimmefive' ); ?></li>
				</ol>
			</div>
		</details>

		<?php if ( $gimmefive_import_staged ) : ?>
			<div class="gf-import-staging">
				<p>
					<strong>
						<?php
						printf(
							/* translators: %d: row count */
							esc_html__( 'Ready to import %d rows. Map your file columns below:', 'gimmefive' ),
							absint( $gimmefive_import_meta['total_rows'] ?? 0 )
						);
						?>
					</strong>
				</p>

				<form method="post" id="gf-run-import-form" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php wp_nonce_field( 'gimmefive_run_import' ); ?>
					<input type="hidden" name="action" value="gimmefive_run_import" />
					<?php // Token of the staged file; batches are refused when it no longer matches. ?>
					<input type="hidden" name="token" value="<?php echo esc_attr( (string) ( $gimmefive_import_meta['token'] ?? '' ) ); ?>" />
					<?php // Progress line that the admin JS updates while batches run. ?>
					<p id="gf-import-progress" aria-live="polite"><?php echo $gimmefive_import_progress ? esc_html( sprintf( /* translators: 1: processed row count, 2: total row count */ __( 'Processed %1$d of %2$d rows so far.', 'gimmefive' ), $gimmefive_import_progress['processed'], $gimmefive_import_progress['total'] ) ) : ''; ?></p>

					<?php
					$gimmefive_target_fields = array(
						'author_name'  => __( 'Author Name', 'gimmefive' ),
						'rating'       => __( 'Star Rating (1–5)', 'gimmefive' ),
						'review_text'  => __( 'Review Comment', 'gimmefive' ),
						'review_date'  => __( 'Review Date', 'gimmefive' ),
						'owner_reply'  => __( 'Owner Reply (Optional)', 'gimmefive' ),
						'reply_date'   => __( 'Reply Date (Optional)', 'gimmefive' ),
						'keyword_tags' => __( 'Keyword Tags (Optional)', 'gimmefive' ),
					);
					$gimmefive_headers       = (array) $gimmefive_import_meta['headers'];
					$gimmefive_auto_map      = (array) ( $gimmefive_import_meta['auto_map'] ?? array() );
					?>

					<div class="gf-table-scroll">
					<table class="widefat striped gf-map-table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Plugin Field', 'gimmefive' ); ?></th>
								<th><?php esc_html_e( 'Uploaded File Column', 'gimmefive' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $gimmefive_target_fields as $gimmefive_field_key => $gimmefive_field_label ) : ?>
								<tr>
									<td><strong><?php echo esc_html( $gimmefive_field_label ); ?></strong></td>
									<td>
										<select name="map[<?php echo esc_attr( $gimmefive_field_key ); ?>]" aria-label="<?php echo esc_attr( $gimmefive_field_label ); ?>">
											<option value=""><?php esc_html_e( '— Ignore —', 'gimmefive' ); ?></option>
											<?php foreach ( $gimmefive_headers as $gimmefive_col ) : ?>
												<option value="<?php echo esc_attr( (string) $gimmefive_col ); ?>" <?php selected( (string) ( $gimmefive_auto_map[ $gimmefive_field_key ] ?? '' ), (string) $gimmefive_col ); ?>>
													<?php echo esc_html( (string) $gimmefive_col ); ?>
												</option>
											<?php endforeach; ?>
										</select>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
					</div>

					<?php if ( ! empty( $gimmefive_import_meta['preview'] ) ) : ?>
						<h4><?php esc_html_e( 'Preview (First 5 Rows)', 'gimmefive' ); ?></h4>
						<div class="gf-preview-scroll">
							<div class="gf-table-scroll">
							<table class="widefat striped">
								<thead>
									<tr>
										<?php foreach ( $gimmefive_headers as $gimmefive_col ) : ?>
											<th><?php echo esc_html( (string) $gimmefive_col ); ?></th>
										<?php endforeach; ?>
									</tr>
								</thead>
								<tbody>
									<?php foreach ( $gimmefive_import_meta['preview'] as $gimmefive_prow ) : ?>
										<tr>
											<?php foreach ( $gimmefive_headers as $gimmefive_col ) : ?>
												<td><?php echo esc_html( wp_html_excerpt( (string) ( $gimmefive_prow[ $gimmefive_col ] ?? '' ), 60, '...' ) ); ?></td>
											<?php endforeach; ?>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
							</div>
						</div>
					<?php endif; ?>

					<p>
						<label>
							<input type="checkbox" name="import_visible" value="1" checked />
							<?php esc_html_e( 'Publish imported reviews as visible immediately', 'gimmefive' ); ?>
						</label>
					</p>

					<p>
						<label>
							<?php // Imported reviews are unticked by default: the owner confirms they are really on Google. ?>
							<input type="checkbox" name="import_verified" value="1" />
							<?php esc_html_e( 'These reviews are real Google reviews', 'gimmefive' ); ?>
						</label>
					</p>
					<p class="description"><?php esc_html_e( 'Tick this only if the review is on your Google Business Profile.', 'gimmefive' ); ?></p>

					<?php // Dropdown for rows whose rating cannot be read: skip them (default) or use a fixed 1-5 star value. ?>
					<p>
						<label>
							<select name="default_rating">
								<option value="0" selected><?php esc_html_e( 'Skip rows with a missing or unreadable rating', 'gimmefive' ); ?></option>
								<?php for ( $gimmefive_stars = 1; $gimmefive_stars <= 5; $gimmefive_stars++ ) : ?>
									<option value="<?php echo esc_attr( (string) $gimmefive_stars ); ?>">
										<?php
										/* translators: %d: number of stars (1-5) to use for rows without a readable rating */
										echo esc_html( sprintf( __( 'Use %d stars for those rows', 'gimmefive' ), $gimmefive_stars ) );
										?>
									</option>
								<?php endfor; ?>
							</select>
						</label>
					</p>

					<p class="submit">
						<?php // Label switches to Continue import once some batches have already been saved. ?>
						<button type="submit" class="button button-primary"><?php echo esc_html( $gimmefive_import_progress ? __( 'Continue import', 'gimmefive' ) : __( 'Confirm & Import Reviews', 'gimmefive' ) ); ?></button>
					</p>
				</form>

				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php wp_nonce_field( 'gimmefive_cancel_import' ); ?>
					<input type="hidden" name="action" value="gimmefive_cancel_import" />
					<button type="submit" class="button button-link-delete"><?php esc_html_e( 'Cancel & Upload Different File', 'gimmefive' ); ?></button>
				</form>
			</div>
		<?php else : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
				<?php wp_nonce_field( 'gimmefive_stage_import' ); ?>
				<input type="hidden" name="action" value="gimmefive_stage_import" />
				<p>
					<label class="screen-reader-text" for="gf-import-file"><?php esc_html_e( 'Choose the CSV or JSON file to import', 'gimmefive' ); ?></label>
					<input id="gf-import-file" type="file" name="import_file" accept=".csv,.json" required />
				</p>
				<p class="description"><?php esc_html_e( 'Max 5 MB. Supports Google Takeout JSON, GBP CSV exports, or custom CSV spreadsheets.', 'gimmefive' ); ?></p>
				<?php submit_button( __( 'Upload & Preview Mapping', 'gimmefive' ), 'secondary' ); ?>
			</form>
		<?php endif; ?>
	</div>
</details>

<?php if ( $gimmefive_removed_cnt > 0 || $gimmefive_total_all > 0 || ! empty( $gimmefive_removed_reviews ) ) : ?>
	<?php // Removed reviews (with Restore) and the danger actions, closed by default. ?>
	<details class="gf-section" id="gf-section-danger">
		<summary class="gf-section-title">
			<span class="gf-section-name"><?php esc_html_e( 'Removed reviews', 'gimmefive' ); ?></span>
			<span class="gf-section-hint"><?php esc_html_e( 'See, restore or delete removed reviews', 'gimmefive' ); ?></span>
		</summary>
		<div class="gf-section-body">
			<?php // The removed reviews themselves, each with Restore and Delete forever. ?>
			<?php if ( ! empty( $gimmefive_removed_reviews ) ) : ?>
				<div class="gf-card-box gf-removed-list">
					<h3><?php esc_html_e( 'Removed from your site', 'gimmefive' ); ?></h3>
					<p class="description"><?php esc_html_e( 'These reviews are hidden from your site and are not added back by syncs or imports. They stay on Google. Restore one to bring it back, or delete it for good.', 'gimmefive' ); ?></p>
					<div class="gf-table-scroll">
						<table class="widefat striped">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Reviewer', 'gimmefive' ); ?></th>
									<th><?php esc_html_e( 'Rating', 'gimmefive' ); ?></th>
									<th><?php esc_html_e( 'Review', 'gimmefive' ); ?></th>
									<th><?php esc_html_e( 'Actions', 'gimmefive' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $gimmefive_removed_reviews as $gimmefive_rm ) : ?>
									<?php
									$gimmefive_rm_id      = (int) $gimmefive_rm['id'];
									$gimmefive_restore    = wp_nonce_url( admin_url( 'admin-post.php?action=gimmefive_restore_review&review_id=' . $gimmefive_rm_id ), 'gimmefive_restore_review_' . $gimmefive_rm_id );
									$gimmefive_purge      = wp_nonce_url( admin_url( 'admin-post.php?action=gimmefive_purge_review&review_id=' . $gimmefive_rm_id ), 'gimmefive_purge_review_' . $gimmefive_rm_id );
									$gimmefive_rm_name    = '' !== $gimmefive_rm['author_name'] ? (string) $gimmefive_rm['author_name'] : __( 'Google User', 'gimmefive' );
									$gimmefive_rm_excerpt = wp_trim_words( (string) $gimmefive_rm['review_text'], 30, '...' );
									?>
									<tr>
										<td><strong><?php echo esc_html( $gimmefive_rm_name ); ?></strong><br /><span class="description"><?php echo esc_html( substr( (string) $gimmefive_rm['review_date'], 0, 10 ) ); ?></span></td>
										<td><span aria-hidden="true"><?php echo esc_html( (string) $gimmefive_rm['rating'] ); ?> &#9733;</span><span class="screen-reader-text">
											<?php
											/* translators: %d: star rating from 1 to 5 */
											echo esc_html( sprintf( __( '%d stars', 'gimmefive' ), (int) $gimmefive_rm['rating'] ) );
											?>
										</span></td>
										<td><?php echo '' !== $gimmefive_rm_excerpt ? esc_html( $gimmefive_rm_excerpt ) : esc_html__( '(no text)', 'gimmefive' ); ?></td>
										<td class="gf-removed-actions">
											<a class="button button-small" href="<?php echo esc_url( $gimmefive_restore ); ?>"><?php esc_html_e( 'Restore', 'gimmefive' ); ?><span class="screen-reader-text"> <?php echo esc_html( $gimmefive_rm_name ); ?></span></a>
											<a class="gf-delete-link" href="<?php echo esc_url( $gimmefive_purge ); ?>" onclick="return confirm('<?php echo esc_js( __( 'Delete this review from your site for good? It stays on Google and will not be added back by syncs or imports.', 'gimmefive' ) ); ?>');"><?php esc_html_e( 'Delete forever', 'gimmefive' ); ?><span class="screen-reader-text"> <?php echo esc_html( $gimmefive_rm_name ); ?></span></a>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				</div>
			<?php endif; ?>

			<div class="gf-card-box gf-danger-zone">
				<h3><?php esc_html_e( 'Danger zone', 'gimmefive' ); ?></h3>

				<?php if ( $gimmefive_removed_cnt > 0 ) : ?>
					<h4><?php esc_html_e( 'Deleted for good', 'gimmefive' ); ?></h4>
					<p class="description">
						<?php
						printf(
							/* translators: %d: number of remembered removed reviews */
							esc_html__( '%d review(s) you deleted for good are remembered so syncs and imports do not bring them back. Clear this list if you want them to be importable again.', 'gimmefive' ),
							absint( $gimmefive_removed_cnt )
						);
						?>
					</p>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<?php wp_nonce_field( 'gimmefive_clear_removed' ); ?>
						<input type="hidden" name="action" value="gimmefive_clear_removed" />
						<button type="submit" class="button" onclick="return confirm('<?php echo esc_js( __( 'Reviews you removed can be imported again. Continue?', 'gimmefive' ) ); ?>');"><?php esc_html_e( 'Allow removed reviews to be imported again', 'gimmefive' ); ?></button>
					</form>
				<?php endif; ?>

				<?php if ( $gimmefive_total_all > 0 ) : ?>
					<?php if ( $gimmefive_removed_cnt > 0 ) : ?>
						<hr class="gf-sep" />
					<?php endif; ?>
					<p class="description"><?php esc_html_e( 'Remove all stored Google reviews from this WordPress site (useful when clearing test data or switching client Place IDs). Your reviews on Google are not touched.', 'gimmefive' ); ?></p>
					<?php
					$gimmefive_confirm_delete_all = sprintf(
						/* translators: %d: total number of stored reviews */
						__( 'Are you sure you want to remove all %d stored review(s) from this site? They stay on Google. This cannot be undone here.', 'gimmefive' ),
						$gimmefive_total_all
					);
					?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-gf-confirm-word="DELETE" onsubmit="return confirm('<?php echo esc_js( $gimmefive_confirm_delete_all ); ?>');">
						<?php wp_nonce_field( 'gimmefive_delete_all_reviews' ); ?>
						<input type="hidden" name="action" value="gimmefive_delete_all_reviews" />
						<label for="gf-delete-all-confirm"><?php esc_html_e( 'Type DELETE to confirm', 'gimmefive' ); ?></label>
						<input type="text" id="gf-delete-all-confirm" class="gf-confirm-input" autocomplete="off" />
						<p class="submit">
							<button type="submit" class="button button-link-delete gf-confirm-submit" disabled>
								<?php
								printf(
									/* translators: %d: total stored reviews */
									esc_html__( 'Remove All Stored Reviews (%d)', 'gimmefive' ),
									absint( $gimmefive_total_all )
								);
								?>
							</button>
						</p>
					</form>
				<?php endif; ?>
			</div>
		</div>
	</details>
<?php endif; ?>