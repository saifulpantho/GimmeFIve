<?php
/**
 * Standalone lightweight Branded Welcome Card for /review-us/ gateway.
 *
 * @var string $business
 * @var string $headline
 * @var string $subtext
 * @var string $logo_url
 * @var float  $avg_rating
 * @var int    $total_count
 * @var string $google_url
 * @var string $accent_color
 * @var string $star_color
 * @package GimmeFive
 */

defined( 'ABSPATH' ) || exit;

// Pick black or white text for a hex background so the accent stays readable (relative luminance).
if ( ! function_exists( 'gimmefive_readable_text_color' ) ) {
	function gimmefive_readable_text_color( string $hex ): string {
		$hex = (string) ( sanitize_hex_color( $hex ) ?: '#2563eb' );
		$hex = ltrim( $hex, '#' );
		// Three-digit hex expands to six digits.
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		$channels = array(
			hexdec( substr( $hex, 0, 2 ) ) / 255,
			hexdec( substr( $hex, 2, 2 ) ) / 255,
			hexdec( substr( $hex, 4, 2 ) ) / 255,
		);
		// Linearise each channel before weighting it.
		$linear = array_map(
			static function ( $channel ) {
				return $channel <= 0.03928 ? $channel / 12.92 : pow( ( $channel + 0.055 ) / 1.055, 2.4 );
			},
			$channels
		);
		$luminance = 0.2126 * $linear[0] + 0.7152 * $linear[1] + 0.0722 * $linear[2];
		return $luminance > 0.179 ? '#000' : '#fff';
	}
}

// Text colour used on the accent background of the badge and the button.
$gimmefive_accent_text_color = gimmefive_readable_text_color( (string) $accent_color );
?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>" />
	<meta name="viewport" content="width=device-width, initial-scale=1" />
	<meta name="robots" content="noindex, nofollow" />
	<title><?php echo esc_html( $business . ' — ' . __( 'Leave a Google Review', 'gimmefive' ) ); ?></title>
	<style>
		*, *::before, *::after { box-sizing: border-box; }
		body {
			margin: 0;
			min-height: 100vh;
			display: flex;
			align-items: center;
			justify-content: center;
			padding: 24px;
			font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Oxygen, Ubuntu, sans-serif;
			background: #f3f4f6;
			color: #111827;
		}
		.gf-gw-card {
			width: 100%;
			max-width: 460px;
			background: #ffffff;
			border-radius: 16px;
			padding: 36px 28px;
			text-align: center;
			box-shadow: 0 12px 32px rgba(0, 0, 0, 0.08);
		}
		.gf-gw-logo {
			max-width: 140px;
			max-height: 72px;
			object-fit: contain;
			margin-bottom: 16px;
		}
		.gf-gw-badge {
			width: 60px;
			height: 60px;
			border-radius: 50%;
			margin: 0 auto 16px;
			display: flex;
			align-items: center;
			justify-content: center;
			font-size: 26px;
			font-weight: 700;
			color: <?php echo esc_attr( $gimmefive_accent_text_color ); ?>;
			background: <?php echo esc_attr( $accent_color ); ?>;
		}
		.gf-gw-biz {
			font-size: 14px;
			font-weight: 600;
			text-transform: uppercase;
			letter-spacing: 0.06em;
			color: #6b7280;
			margin: 0 0 8px;
		}
		.gf-gw-title {
			font-size: 24px;
			line-height: 1.25;
			margin: 0 0 12px;
		}
		.gf-gw-sub {
			font-size: 15px;
			line-height: 1.55;
			color: #4b5563;
			margin: 0 0 22px;
		}
		.gf-gw-rating {
			display: inline-flex;
			align-items: center;
			gap: 8px;
			padding: 8px 14px;
			border-radius: 999px;
			background: #f9fafb;
			border: 1px solid #e5e7eb;
			font-size: 14px;
			margin-bottom: 24px;
		}
		.gf-gw-stars { color: <?php echo esc_attr( $star_color ); ?>; letter-spacing: 1px; }
		.gf-gw-btn {
			display: inline-flex;
			align-items: center;
			justify-content: center;
			gap: 10px;
			width: 100%;
			padding: 14px 20px;
			border-radius: 10px;
			background: <?php echo esc_attr( $accent_color ); ?>;
			color: <?php echo esc_attr( $gimmefive_accent_text_color ); ?>;
			font-size: 16px;
			font-weight: 600;
			text-decoration: none;
			transition: opacity 0.15s ease;
		}
		.gf-gw-btn:hover { opacity: 0.92; }
		.gf-gw-note {
			margin: 18px 0 0;
			font-size: 12px;
			color: #6b7280;
		}
	</style>
</head>
<body>
	<main class="gf-gw-card">
		<?php if ( '' !== $logo_url ) : ?>
			<img class="gf-gw-logo" src="<?php echo esc_url( $logo_url ); ?>" alt="<?php echo esc_attr( $business ); ?>" />
		<?php else : ?>
			<div class="gf-gw-badge" aria-hidden="true"><?php echo esc_html( strtoupper( mb_substr( $business, 0, 1 ) ?: 'G' ) ); ?></div>
		<?php endif; ?>

		<p class="gf-gw-biz"><?php echo esc_html( $business ); ?></p>
		<h1 class="gf-gw-title"><?php echo esc_html( $headline ); ?></h1>

		<?php if ( '' !== trim( $subtext ) ) : ?>
			<p class="gf-gw-sub"><?php echo esc_html( $subtext ); ?></p>
		<?php endif; ?>

		<?php if ( $total_count > 0 ) : ?>
			<div class="gf-gw-rating">
				<?php echo GimmeFive_Renderer::google_g_svg( 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<strong><?php echo esc_html( number_format( $avg_rating, 1 ) ); ?></strong>
				<?php // Real part-filled stars in the star colour; the card has no plugin stylesheet, so the bare markup is used. ?>
				<span class="gf-gw-stars"><?php echo GimmeFive_Renderer::render_stars( (float) $avg_rating, true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- plugin-built SVG. ?></span>
				<span>
					<?php
					printf(
						/* translators: %s: review count */
						esc_html__( '(%s reviews)', 'gimmefive' ),
						esc_html( number_format_i18n( $total_count ) )
					);
					?>
				</span>
			</div>
		<?php endif; ?>

		<?php if ( '' !== $google_url ) : ?>
			<a class="gf-gw-btn" href="<?php echo esc_url( $google_url ); ?>">
				<?php echo GimmeFive_Renderer::google_g_svg( 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<span><?php esc_html_e( 'Leave a Google Review', 'gimmefive' ); ?></span>
			</a>
		<?php else : ?>
			<p class="gf-gw-sub"><?php esc_html_e( 'This review link is not ready yet. Please try again later.', 'gimmefive' ); ?></p>
		<?php endif; ?>

		<p class="gf-gw-note"><?php esc_html_e( 'You will be taken directly to our official Google review page.', 'gimmefive' ); ?></p>
	</main>
</body>
</html>
