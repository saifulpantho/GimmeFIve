<?php
/**
 * Conditional Elementor integration loader (Free & Pro compatible).
 *
 * @package GimmeFive
 */

defined( 'ABSPATH' ) || exit;

class GimmeFive_Elementor {

	/**
	 * Hook into Elementor only if Elementor is active.
	 */
	public static function init(): void {
		add_action( 'elementor/widgets/register', array( __CLASS__, 'register_widget' ) );
		// Review fields as dynamic tags, for Loop Grid items and any widget that takes dynamic content.
		add_action( 'elementor/dynamic_tags/register', array( __CLASS__, 'register_dynamic_tags' ) );
	}

	/**
	 * Load and register the GimmeFive dynamic tags in their own "GimmeFive Reviews" group.
	 *
	 * @param \Elementor\Core\DynamicTags\Manager $manager Elementor dynamic tags manager.
	 */
	public static function register_dynamic_tags( $manager ): void {
		if ( ! class_exists( '\Elementor\Core\DynamicTags\Tag' ) || ! class_exists( '\Elementor\Modules\DynamicTags\Module' ) ) {
			return;
		}
		$manager->register_group(
			'gimmefive',
			array(
				'title' => __( 'GimmeFive Reviews', 'gimmefive' ),
			)
		);
		require_once GIMMEFIVE_PLUGIN_DIR . 'includes/class-elementor-tags.php';
		$tags = array(
			'GimmeFive_Tag_Reviewer_Name',
			'GimmeFive_Tag_Review_Text',
			'GimmeFive_Tag_Rating',
			'GimmeFive_Tag_Stars',
			'GimmeFive_Tag_Review_Date',
			'GimmeFive_Tag_Owner_Reply',
			'GimmeFive_Tag_Avatar',
			'GimmeFive_Tag_Average_Rating',
			'GimmeFive_Tag_Review_Count',
		);
		foreach ( $tags as $tag_class ) {
			// Each tag is registered on its own, so one missing class never stops the others.
			if ( class_exists( $tag_class ) ) {
				$manager->register( new $tag_class() );
			}
		}
	}

	/**
	 * Load and register the GimmeFive Elementor widget.
	 *
	 * @param \Elementor\Widgets_Manager $widgets_manager Elementor widgets manager.
	 */
	public static function register_widget( $widgets_manager ): void {
		if ( ! class_exists( '\Elementor\Widget_Base' ) ) {
			return;
		}
		require_once GIMMEFIVE_PLUGIN_DIR . 'includes/class-elementor-widget.php';
		if ( class_exists( 'GimmeFive_Elementor_Widget' ) ) {
			$widgets_manager->register( new GimmeFive_Elementor_Widget() );
		}
	}
}
