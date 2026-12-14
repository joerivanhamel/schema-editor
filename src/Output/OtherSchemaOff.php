<?php
/**
 * One graph per page: while the plugin prints its own graph, other SEO plugins' JSON-LD is switched off.
 *
 * @package SchemaEditor
 */

declare(strict_types=1);

namespace JoeriVanhamel\SchemaEditor\Output;

/**
 * Only documented switches are used (checked 2026-12-13):
 *   Rank Math   rank_math/json_ld returning [] (https://rankmath.com/kb/filters-hooks-api-developer/)
 *   Yoast SEO   wpseo_json_ld_output returning false (https://developer.yoast.com/features/schema/api/)
 *   AIOSEO      aioseo_schema_disable returning true (https://aioseo.com/docs/aioseo_schema_disable/)
 *   WooCommerce has no switch: its WC_Structured_Data object prints in wp_footer at priority 10 (read in its source,
 *               includes/class-wc-structured-data.php, 2026-12-13), so that action is removed. Order emails keep theirs.
 * SEOPress documents no such switch, so its structured data is not touched; the Settings page says so.
 * Registering a filter for a plugin that is not installed does nothing, so no detection is needed.
 */
final class OtherSchemaOff {

	public function register(): void {
		add_filter( 'rank_math/json_ld', static fn(): array => [], PHP_INT_MAX );
		add_filter( 'wpseo_json_ld_output', '__return_false', PHP_INT_MAX );
		add_filter( 'aioseo_schema_disable', '__return_true', PHP_INT_MAX );
		add_action( 'wp_footer', [ self::class, 'removeWooCommerce' ], 1 );
	}

	public static function removeWooCommerce(): void {
		if ( function_exists( 'WC' ) && isset( WC()->structured_data ) && is_object( WC()->structured_data ) ) {
			remove_action( 'wp_footer', [ WC()->structured_data, 'output_structured_data' ], 10 );
		}
	}
}
