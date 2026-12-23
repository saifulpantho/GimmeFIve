<?php
/**
 * Plugin Name:       GimmeFive: Google Reviews, Alerts & QR Invites
 * Plugin URI:        https://profiles.wordpress.org/saifulpantho/
 * Description:       Lightweight, zero-bloat Google Reviews sync via SerpApi, Google Places API, or optional Brownie AI bridge, with local avatar caching, CSV/JSON import & export, negative review email alerts, JSON-LD schema, and QR/gateway invites.
 * Version:           1.8.6
 * Requires at least: 6.2
 * Requires PHP:      8.0
 * Author:            Saiful Pantho
 * Author URI:        https://profiles.wordpress.org/saifulpantho/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       gimmefive
 * Domain Path:       /languages
 *
 * @package GimmeFive
 */

defined( 'ABSPATH' ) || exit;

define( 'GIMMEFIVE_VERSION', '1.8.6' );
define( 'GIMMEFIVE_PLUGIN_FILE', __FILE__ );
define( 'GIMMEFIVE_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'GIMMEFIVE_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'GIMMEFIVE_CPT', 'gimmefive_review' );
define( 'GIMMEFIVE_TEXT_DOMAIN', 'gimmefive' );

// Autoload plugin classes from the flat includes/ directory.
spl_autoload_register(
	static function ( string $class_name ): void {
		if ( 0 !== strpos( $class_name, 'GimmeFive_' ) ) {
			return;
		}
		// The Elementor widget and dynamic tags are loaded manually only when Elementor registers them.
		if ( 'GimmeFive_Elementor_Widget' === $class_name || 0 === strpos( $class_name, 'GimmeFive_Tag_' ) ) {
			return;
		}
		$slug = strtolower( str_replace( array( 'GimmeFive_', '_' ), array( '', '-' ), $class_name ) );
		$file = GIMMEFIVE_PLUGIN_DIR . 'includes/class-' . $slug . '.php';
		if ( file_exists( $file ) ) {
			require_once $file;
		}
	}
);

// Add custom cron schedules used for auto-sync and missed-review audits.
// Labels are translated only after init; before that WordPress warns that translations load too early.
add_filter(
	'cron_schedules',
	static function ( array $schedules ): array {
		$schedules['gimmefive_every_2_days'] = array(
			'interval' => 2 * DAY_IN_SECONDS,
			'display'  => did_action( 'init' ) ? __( 'Every 2 Days', 'gimmefive' ) : 'Every 2 Days',
		);
		$schedules['gimmefive_every_3_days'] = array(
			'interval' => 3 * DAY_IN_SECONDS,
			'display'  => did_action( 'init' ) ? __( 'Every 3 Days', 'gimmefive' ) : 'Every 3 Days',
		);
		$schedules['gimmefive_monthly']      = array(
			'interval' => 30 * DAY_IN_SECONDS,
			'display'  => did_action( 'init' ) ? __( 'Once Monthly', 'gimmefive' ) : 'Once Monthly',
		);
		return $schedules;
	}
);

// Run setup and safe CPT migration tasks when the plugin is activated.
register_activation_hook(
	__FILE__,
	static function (): void {
		GimmeFive_Options::ensure_defaults();
		GimmeFive_CPT::maybe_migrate_cpt();
		GimmeFive_CPT::register_post_type();
		GimmeFive_Gateway::register_rewrite_rule();
		GimmeFive_Google_Sync::reschedule_cron();
		GimmeFive_Alerts::reschedule_audit_cron();
		GimmeFive_Alerts::reschedule_weekly_cron();
		flush_rewrite_rules();
	}
);

// Clear scheduled hooks and flush rewrites on deactivation.
register_deactivation_hook(
	__FILE__,
	static function (): void {
		wp_clear_scheduled_hook( GimmeFive_Google_Sync::CRON_HOOK );
		wp_clear_scheduled_hook( GimmeFive_Alerts::AUDIT_CRON_HOOK );
		wp_clear_scheduled_hook( GimmeFive_Alerts::WEEKLY_CRON_HOOK );
		flush_rewrite_rules();
	}
);

// Add a Settings shortcut link on the Plugins list screen.
add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	static function ( array $links ): array {
		$settings_url = admin_url( 'admin.php?page=gimme-five-reviews' );
		$settings     = '<a href="' . esc_url( $settings_url ) . '">' . esc_html__( 'Settings', 'gimmefive' ) . '</a>';
		array_unshift( $links, $settings );
		return $links;
	}
);

// Boot the plugin once WordPress plugins are loaded.
add_action(
	'plugins_loaded',
	static function (): void {
		GimmeFive_Plugin::instance()->init();
	}
);
