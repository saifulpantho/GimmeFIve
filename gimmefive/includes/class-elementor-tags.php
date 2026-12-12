<?php
/**
 * Elementor dynamic tags for review fields (used inside a Loop Grid item) and the site rating.
 *
 * Loaded only from GimmeFive_Elementor when Elementor registers dynamic tags, because every class
 * here extends an Elementor class.
 *
 * @package GimmeFive
 */

defined( 'ABSPATH' ) || exit;

use Elementor\Core\DynamicTags\Data_Tag;
use Elementor\Core\DynamicTags\Tag;
use Elementor\Modules\DynamicTags\Module;

/**
 * Shared helpers: the group name and the review the current Loop Grid item shows.
 */
trait GimmeFive_Tag_Helpers {

	// Every GimmeFive tag sits in the "GimmeFive Reviews" group of the dynamic tags list.
	public function get_group() {
		return 'gimmefive';
	}

	/**
	 * The review post the Loop Grid item is showing, or 0 when this is not a review this visitor may see.
	 */
	protected function review_id(): int {
		$post_id = (int) get_the_ID();
		if ( $post_id <= 0 || GIMMEFIVE_CPT !== get_post_type( $post_id ) ) {
			return 0;
		}
		return GimmeFive_Display::can_show_review( $post_id ) ? $post_id : 0;
	}

	/**
	 * The review's values as the widgets read them, or an empty array outside a review.
	 *
	 * @return array<string, mixed>
	 */
	protected function review(): array {
		$id = $this->review_id();
		return $id > 0 ? GimmeFive_Repository::format_review( $id ) : array();
	}
}

/**
 * Reviewer name ("Google User" when Google gave no name).
 */
class GimmeFive_Tag_Reviewer_Name extends Tag {
	use GimmeFive_Tag_Helpers;

	public function get_name() {
		return 'gimmefive-reviewer-name';
	}

	public function get_title() {
		return __( 'Reviewer name', 'gimmefive' );
	}

	public function get_categories() {
		return array( Module::TEXT_CATEGORY );
	}

	// Print the name, escaped.
	public function render() {
		$review = $this->review();
		if ( empty( $review ) ) {
			return;
		}
		$name = trim( (string) $review['author_name'] );
		echo esc_html( '' !== $name ? $name : __( 'Google User', 'gimmefive' ) );
	}
}

/**
 * Full review text, with line breaks kept.
 */
class GimmeFive_Tag_Review_Text extends Tag {
	use GimmeFive_Tag_Helpers;

	public function get_name() {
		return 'gimmefive-review-text';
	}

	public function get_title() {
		return __( 'Review text', 'gimmefive' );
	}

	public function get_categories() {
		return array( Module::TEXT_CATEGORY );
	}

	// Print the text, escaped, with new lines turned into <br>.
	public function render() {
		$review = $this->review();
		if ( empty( $review ) ) {
			return;
		}
		echo nl2br( esc_html( (string) $review['review_text'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
}

/**
 * Star rating as a number (1 to 5).
 */
class GimmeFive_Tag_Rating extends Tag {
	use GimmeFive_Tag_Helpers;

	public function get_name() {
		return 'gimmefive-rating';
	}

	public function get_title() {
		return __( 'Rating (number)', 'gimmefive' );
	}

	public function get_categories() {
		return array( Module::TEXT_CATEGORY, Module::NUMBER_CATEGORY );
	}

	// Print the rating number.
	public function render() {
		$review = $this->review();
		if ( empty( $review ) ) {
			return;
		}
		echo esc_html( (string) (int) $review['rating'] );
	}
}

/**
 * Star rating as stars, in the plugin's own star markup and colours.
 */
class GimmeFive_Tag_Stars extends Tag {
	use GimmeFive_Tag_Helpers;

	public function get_name() {
		return 'gimmefive-stars';
	}

	public function get_title() {
		return __( 'Rating (stars)', 'gimmefive' );
	}

	public function get_categories() {
		return array( Module::TEXT_CATEGORY );
	}

	// Print the stars; the renderer escapes its own output.
	public function render() {
		$review = $this->review();
		if ( empty( $review ) ) {
			return;
		}
		echo GimmeFive_Renderer::render_stars( (float) $review['rating'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
}

/**
 * Review date, in the same style the Design tab picks for the cards.
 */
class GimmeFive_Tag_Review_Date extends Tag {
	use GimmeFive_Tag_Helpers;

	public function get_name() {
		return 'gimmefive-review-date';
	}

	public function get_title() {
		return __( 'Review date', 'gimmefive' );
	}

	public function get_categories() {
		return array( Module::TEXT_CATEGORY );
	}

	// Print the date as "3 weeks ago" or an exact date, following the Design tab.
	public function render() {
		$review = $this->review();
		if ( empty( $review ) ) {
			return;
		}
		$design = GimmeFive_Options::get_group( GimmeFive_Options::OPT_DESIGN );
		$mode   = (string) ( $design['date_display'] ?? 'google' );
		echo esc_html( GimmeFive_Renderer::format_review_date( (string) $review['review_date'], ! empty( $review['date_approx'] ), $mode ) );
	}
}

/**
 * The business owner's reply, empty when there is none.
 */
class GimmeFive_Tag_Owner_Reply extends Tag {
	use GimmeFive_Tag_Helpers;

	public function get_name() {
		return 'gimmefive-owner-reply';
	}

	public function get_title() {
		return __( 'Owner reply', 'gimmefive' );
	}

	public function get_categories() {
		return array( Module::TEXT_CATEGORY );
	}

	// Print the reply, escaped, with new lines turned into <br>.
	public function render() {
		$review = $this->review();
		if ( empty( $review ) ) {
			return;
		}
		echo nl2br( esc_html( (string) $review['owner_reply'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
}

/**
 * Reviewer photo for an Image widget (empty when no photo is saved, so the widget's own fallback shows).
 */
class GimmeFive_Tag_Avatar extends Data_Tag {
	use GimmeFive_Tag_Helpers;

	public function get_name() {
		return 'gimmefive-avatar';
	}

	public function get_title() {
		return __( 'Reviewer photo', 'gimmefive' );
	}

	public function get_categories() {
		return array( Module::IMAGE_CATEGORY );
	}

	/**
	 * Give Elementor the saved photo address in the shape an Image control expects.
	 *
	 * @param array<string, mixed> $options Elementor tag options (unused).
	 * @return array{id:string, url:string}
	 */
	public function get_value( array $options = array() ) {
		$review = $this->review();
		$url    = empty( $review ) ? '' : (string) $review['author_avatar_local'];
		return array(
			'id'  => '',
			'url' => '' !== $url ? esc_url_raw( $url ) : '',
		);
	}
}

/**
 * The site's average Google rating (for example 4.8), usable anywhere on the site.
 */
class GimmeFive_Tag_Average_Rating extends Tag {
	use GimmeFive_Tag_Helpers;

	public function get_name() {
		return 'gimmefive-average-rating';
	}

	public function get_title() {
		return __( 'Average rating (whole site)', 'gimmefive' );
	}

	public function get_categories() {
		return array( Module::TEXT_CATEGORY, Module::NUMBER_CATEGORY );
	}

	// Print the average with one decimal, or nothing when no reviews are counted yet.
	public function render() {
		$summary = GimmeFive_Repository::get_effective_summary();
		if ( (int) ( $summary['total_count'] ?? 0 ) <= 0 ) {
			return;
		}
		// A plain number with a dot, so Number controls can read it too.
		echo esc_html( number_format( (float) $summary['avg_rating'], 1, '.', '' ) );
	}
}

/**
 * The site's Google review count, usable anywhere on the site.
 */
class GimmeFive_Tag_Review_Count extends Tag {
	use GimmeFive_Tag_Helpers;

	public function get_name() {
		return 'gimmefive-review-count';
	}

	public function get_title() {
		return __( 'Review count (whole site)', 'gimmefive' );
	}

	public function get_categories() {
		return array( Module::TEXT_CATEGORY, Module::NUMBER_CATEGORY );
	}

	// Print the count as a plain number, so Number controls can read it too.
	public function render() {
		$summary = GimmeFive_Repository::get_effective_summary();
		echo esc_html( (string) (int) ( $summary['total_count'] ?? 0 ) );
	}
}
