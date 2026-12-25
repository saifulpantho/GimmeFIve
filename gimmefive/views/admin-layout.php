<?php
/**
 * Main 5-tab WordPress Admin layout shell.
 *
 * @var array<string, string> $tabs
 * @var string                $active_tab
 * @var array|null            $notice
 * @package GimmeFive
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap gf-admin-wrap">
	<div class="gf-admin-header">
		<div class="gf-admin-brand">
			<img class="gf-brand-icon" src="<?php echo esc_url( GIMMEFIVE_PLUGIN_URL . 'assets/images/logo.png' ); ?>" alt="" width="72" height="72" />
			<div>
				<h1><?php esc_html_e( 'GimmeFive – Reviews from Google', 'gimmefive' ); ?></h1>
				<p class="gf-subtitle"><?php esc_html_e( 'Show your Google reviews, get alerts about bad ones, and invite more reviews.', 'gimmefive' ); ?></p>
			</div>
		</div>
		<span class="gf-version-pill">v<?php echo esc_html( GIMMEFIVE_VERSION ); ?></span>
	</div>

	<?php if ( ! empty( $notice['message'] ) ) : ?>
		<?php
		$gimmefive_notice_class = match ( $notice['type'] ?? 'info' ) {
			'success' => 'notice-success',
			'error'   => 'notice-error',
			'warning' => 'notice-warning',
			default   => 'notice-info',
		};
		?>
		<div class="notice <?php echo esc_attr( $gimmefive_notice_class ); ?> is-dismissible">
			<p><?php echo esc_html( (string) $notice['message'] ); ?></p>
		</div>
	<?php endif; ?>

	<nav class="nav-tab-wrapper gf-nav-tabs" aria-label="<?php esc_attr_e( 'GimmeFive Settings Tabs', 'gimmefive' ); ?>">
		<?php foreach ( $tabs as $gimmefive_slug => $gimmefive_label ) : ?>
			<?php
			$gimmefive_url   = add_query_arg(
				array(
					'page' => GimmeFive_Admin::MENU_SLUG,
					'tab'  => $gimmefive_slug,
				),
				admin_url( 'admin.php' )
			);
			$gimmefive_class = $active_tab === $gimmefive_slug ? 'nav-tab nav-tab-active' : 'nav-tab';
			?>
			<?php // Mark only the open tab as the current page for screen readers. ?>
			<a href="<?php echo esc_url( $gimmefive_url ); ?>" class="<?php echo esc_attr( $gimmefive_class ); ?>" <?php if ( $active_tab === $gimmefive_slug ) : ?>aria-current="page"<?php endif; ?>>
				<?php echo esc_html( $gimmefive_label ); ?>
			</a>
		<?php endforeach; ?>
	</nav>

	<?php // Slim setup strip above the tabs; only while setup is not finished and not hidden. ?>
	<?php if ( method_exists( 'GimmeFive_Admin', 'show_setup_progress' ) && GimmeFive_Admin::show_setup_progress() ) { include __DIR__ . '/setup-progress.php'; } ?>

	<div class="gf-tab-panel">
		<?php
		$gimmefive_view_file = GIMMEFIVE_PLUGIN_DIR . 'views/tab-' . $active_tab . '.php';
		if ( file_exists( $gimmefive_view_file ) ) {
			include $gimmefive_view_file;
		} else {
			do_action( 'gimmefive_render_admin_tab_' . $active_tab );
		}
		?>
	</div>
</div>
