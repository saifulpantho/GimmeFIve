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
