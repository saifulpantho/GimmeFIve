<?php
/**
 * Core plugin orchestrator and Phase 2 extension hook provider.
 *
 * @package GimmeFive
 */

defined( 'ABSPATH' ) || exit;

final class GimmeFive_Plugin {

	private static ?GimmeFive_Plugin $instance = null;

	/**
	 * Return singleton instance.
	 */
	public static function instance(): GimmeFive_Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Prevent direct instantiation.
	 */
	private function __construct() {}

	/**
	 * Boot all Phase 1 modules, optional Brownie bridge, and extension hooks.
	 */
	public function init(): void {
		// Load translations from the plugin's languages folder (WordPress.org language packs load on their own).
		add_action( 'init', array( __CLASS__, 'load_textdomain' ), 1 );
		// Save first-time defaults right after the translations load, so default texts are stored in the site's language.
		add_action( 'init', array( 'GimmeFive_Options', 'ensure_defaults' ), 2 );
		// Run the one-time duplicate-fingerprint upgrade before anything can sync or import.
		add_action( 'init', array( 'GimmeFive_Repository', 'maybe_migrate_hashes' ), 20 );
		// Register the one-time upgrade that flags existing reviews as real Google reviews.
		GimmeFive_Repository::init();
		GimmeFive_CPT::init();
		GimmeFive_Google_Sync::init();
		// Keeps the last 20 sync results for the Business tab.
		GimmeFive_Sync_Log::init();
		GimmeFive_Alerts::init();
		// Google change notices, the Verified Google badge check and the one-time schema switch-off.
		GimmeFive_Review_Watch::init();
		GimmeFive_Schema::init();
		GimmeFive_Gateway::init();
		GimmeFive_Display::init();
		GimmeFive_Elementor::init();
		GimmeFive_Brownie_Bridge::init();
		// GitHub update checker; skipped automatically when includes/class-updater.php is deleted (WordPress.org build).
		if ( class_exists( 'GimmeFive_Updater' ) ) {
			GimmeFive_Updater::init();
		}

		if ( is_admin() ) {
			GimmeFive_Admin::init();
			// Settings file download and upload, and the Clear log button.
			GimmeFive_Settings_Transfer::init();
		}

		// Phase 2 hook: allows GBP OAuth Replies and WooCommerce Campaigns to boot cleanly.
		do_action( 'gimmefive_loaded', $this );
	}

	/**
	 * Load the gimmefive text domain from languages/ so the .po and .mo files there are used.
	 */
	public static function load_textdomain(): void {
		load_plugin_textdomain( 'gimmefive', false, dirname( plugin_basename( GIMMEFIVE_PLUGIN_FILE ) ) . '/languages' );
	}
}
