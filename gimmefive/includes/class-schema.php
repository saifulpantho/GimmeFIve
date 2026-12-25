<?php
/**
 * LocalBusiness + AggregateRating JSON-LD schema output with Yoast & Rank Math compatibility.
 *
 * @package GimmeFive
 */

defined( 'ABSPATH' ) || exit;

class GimmeFive_Schema {

	/**
	 * Tracks whether AggregateRating was actually injected into an SEO plugin's Organization/LocalBusiness node.
	 */
	private static bool $injected_into_seo_graph = false;

	/**
	 * Register JSON-LD output hooks.
	 */
	public static function init(): void {
		// Integrate cleanly into Yoast SEO or Rank Math schema graphs when compatibility mode is on.
		add_filter( 'wpseo_schema_graph', array( __CLASS__, 'inject_into_yoast_graph' ), 99 );
		add_filter( 'rank_math/json_ld', array( __CLASS__, 'inject_into_rank_math' ), 99 );

		// Run late in <head> (priority 99) so SEO graph filters execute first.
		add_action( 'wp_head', array( __CLASS__, 'output_head_schema' ), 99 );
	}

	/**
	 * Build the AggregateRating array if valid rating data exists.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function build_aggregate_rating(): ?array {
		$summary = GimmeFive_Repository::get_effective_summary();
		$count   = absint( $summary['total_count'] ?? 0 );
		$rating  = (float) ( $summary['avg_rating'] ?? 0.0 );

		if ( $count <= 0 || $rating <= 0.0 ) {
			return null;
		}

		return array(
			'@type'       => 'AggregateRating',
			'ratingValue' => number_format( min( 5.0, max( 1.0, $rating ) ), 1, '.', '' ),
			'reviewCount' => $count,
			'bestRating'  => '5',
			'worstRating' => '1',
		);
	}

	/**
	 * Inject AggregateRating into Yoast SEO's Organization/LocalBusiness graph piece to avoid duplicates.
	 *
	 * @param array<int, array<string, mixed>> $graph Yoast schema graph.
	 * @return array<int, array<string, mixed>>
	 */
	public static function inject_into_yoast_graph( array $graph ): array {
		$design = GimmeFive_Options::get_group( GimmeFive_Options::OPT_DESIGN );
		if ( empty( $design['schema_enabled'] ) || empty( $design['schema_seo_compat'] ) ) {
			return $graph;
		}

		$agg = self::build_aggregate_rating();
		if ( null === $agg ) {
			return $graph;
		}

		foreach ( $graph as &$piece ) {
			if ( ! is_array( $piece ) || empty( $piece['@type'] ) ) {
				continue;
			}
			$types = is_array( $piece['@type'] ) ? $piece['@type'] : array( $piece['@type'] );
			if ( array_intersect( $types, array( 'Organization', 'LocalBusiness', 'Place' ) ) ) {
				$piece['aggregateRating']     = $agg;
				self::$injected_into_seo_graph = true;
				break;
			}
		}

		return $graph;
	}

	/**
	 * Inject AggregateRating into Rank Math's JSON-LD graph to prevent duplicate LocalBusiness nodes.
	 *
	 * @param array<string, mixed> $data Rank Math JSON-LD data.
	 * @return array<string, mixed>
	 */
	public static function inject_into_rank_math( array $data ): array {
		$design = GimmeFive_Options::get_group( GimmeFive_Options::OPT_DESIGN );
		if ( empty( $design['schema_enabled'] ) || empty( $design['schema_seo_compat'] ) ) {
			return $data;
		}

		$agg = self::build_aggregate_rating();
		if ( null === $agg ) {
			return $data;
		}

		foreach ( $data as &$entity ) {
			if ( ! is_array( $entity ) || empty( $entity['@type'] ) ) {
				continue;
			}
			$types = is_array( $entity['@type'] ) ? $entity['@type'] : array( $entity['@type'] );
			if ( array_intersect( $types, array( 'Organization', 'LocalBusiness', 'Place' ) ) ) {
				$entity['aggregateRating']     = $agg;
				self::$injected_into_seo_graph = true;
				break;
			}
		}

		return $data;
	}

	/**
	 * Print standalone LocalBusiness + AggregateRating JSON-LD in <head> unless already injected into Yoast/Rank Math.
	 */
	public static function output_head_schema(): void {
		if ( is_admin() ) {
			return;
		}

		$design = GimmeFive_Options::get_group( GimmeFive_Options::OPT_DESIGN );
		if ( empty( $design['schema_enabled'] ) ) {
			return;
		}

		// Only skip standalone JSON-LD when Yoast/Rank Math actually contained and received the rating node.
		if ( ! empty( $design['schema_seo_compat'] ) && self::$injected_into_seo_graph ) {
			return;
		}

		$agg = self::build_aggregate_rating();
		if ( null === $agg ) {
			return;
		}

		$summary  = GimmeFive_Repository::get_effective_summary();
		$growth   = GimmeFive_Options::get_group( GimmeFive_Options::OPT_GROWTH );
		$biz_name = ! empty( $summary['place_name'] )
			? (string) $summary['place_name']
			: (string) ( $growth['gateway_business_name'] ?: get_bloginfo( 'name' ) );

		$logo_id   = absint( $growth['gateway_logo_id'] ?? 0 );
		$image_url = $logo_id > 0 ? (string) wp_get_attachment_image_url( $logo_id, 'full' ) : '';
		if ( '' === $image_url ) {
			$image_url = (string) get_site_icon_url();
		}

		$schema = array(
			'@context'        => 'https://schema.org',
			'@type'           => (string) ( $design['schema_business_type'] ?? 'LocalBusiness' ),
			'name'            => $biz_name,
			'url'             => home_url( '/' ),
			'aggregateRating' => $agg,
		);

		if ( '' !== $image_url ) {
			$schema['image'] = esc_url_raw( $image_url );
		}
		if ( ! empty( $design['schema_phone'] ) ) {
			$schema['telephone'] = (string) $design['schema_phone'];
		}
		if ( ! empty( $design['schema_address'] ) ) {
			$schema['address'] = array(
				'@type'         => 'PostalAddress',
				'streetAddress' => (string) $design['schema_address'],
			);
		}
		if ( ! empty( $summary['google_maps_uri'] ) ) {
			$schema['sameAs'] = array( (string) $summary['google_maps_uri'] );
		}

		echo "\n<!-- GimmeFive Google Reviews Schema -->\n";
		// The JSON is encoded so that no value can close the tag (see encode_json_ld); escaping it again would break it.
		echo '<script type="application/ld+json">' . self::encode_json_ld( $schema ) . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Encode the JSON-LD payload so no value can close the script tag early.
	 *
	 * @param array<string, mixed> $schema Schema data.
	 */
	public static function encode_json_ld( array $schema ): string {
		// JSON_HEX_TAG and JSON_HEX_AMP turn < > & into escapes, so a "</script>" inside a value stays as text.
		$json = wp_json_encode( $schema, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		return false === $json ? '{}' : $json;
	}
}
