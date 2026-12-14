<?php
/**
 * Gathers the facts SourceCatalogue needs from WordPress, ACF and WooCommerce.
 *
 * @package SchemaEditor
 */

declare(strict_types=1);

namespace JoeriVanhamel\SchemaEditor\Mapping;

/**
 * The adapter between the site and the pure catalogue. Facts can be narrowed to one post type, so the screen
 * offers that post type's own taxonomies, field groups and meta keys.
 */
final class SourceFacts {

	/** Meta keys listed at most: enough to find a theme's fields, few enough to read. */
	private const META_LIMIT = 150;

	/**
	 * @return array<string,mixed>
	 */
	public static function gather( string $post_type = '' ): array {
		$post_types = [];
		foreach ( get_post_types( [ 'public' => true ], 'objects' ) as $object ) {
			$post_types[ $object->name ] = (string) $object->labels->name;
		}
		$taxonomies = [];
		foreach ( get_taxonomies( [ 'show_ui' => true ], 'objects' ) as $object ) {
			if ( 'post_format' === $object->name || ( '' !== $post_type && ! in_array( $post_type, (array) $object->object_type, true ) ) ) {
				continue;
			}
			$taxonomies[ $object->name ] = (string) $object->labels->name;
		}
		return [
			'postTypes'   => $post_types,
			'taxonomies'  => $taxonomies,
			'acf'         => self::acfGroups( $post_type ),
			'metaKeys'    => self::metaKeys( $post_type ),
			'wooCommerce' => function_exists( 'wc_get_product' ),
			'rankMath'    => class_exists( '\\RankMath\\Helper' ),
		];
	}

	/**
	 * ACF field groups with the scope their location rules give them.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private static function acfGroups( string $post_type ): array {
		if ( ! function_exists( 'acf_get_field_groups' ) || ! function_exists( 'acf_get_fields' ) ) {
			return [];
		}
		$out = [];
		foreach ( acf_get_field_groups() as $group ) {
			$scope = self::scope( (array) ( $group['location'] ?? [] ), $post_type );
			if ( null === $scope ) {
				continue;
			}
			$fields = [];
			foreach ( (array) acf_get_fields( $group ) as $field ) {
				$fields[] = [
					'name'  => (string) ( $field['name'] ?? '' ),
					'label' => (string) ( $field['label'] ?? '' ),
					'type'  => (string) ( $field['type'] ?? '' ),
				];
			}
			$out[] = [
				'scope'  => $scope,
				'group'  => (string) ( $group['title'] ?? '' ),
				'fields' => $fields,
			];
		}
		return $out;
	}

	/**
	 * "option" for an options page, "user" for user forms, "post" for posts (of this post type when one is
	 * given), null when the group does not belong here.
	 *
	 * @param array<int,array<int,array<string,mixed>>> $location ACF location rule groups.
	 */
	private static function scope( array $location, string $post_type ): ?string {
		$scope = null;
		foreach ( $location as $rules ) {
			foreach ( (array) $rules as $rule ) {
				$param = (string) ( $rule['param'] ?? '' );
				if ( 'options_page' === $param ) {
					return 'option';
				}
				if ( in_array( $param, [ 'user_form', 'user_role', 'current_user' ], true ) ) {
					return 'user';
				}
				if ( 'post_type' === $param && '' !== $post_type && '==' === ( $rule['operator'] ?? '' ) && $post_type !== ( $rule['value'] ?? '' ) ) {
					continue;
				}
				$scope = 'post';
			}
		}
		return $scope;
	}

	/**
	 * Meta keys in use that are not hidden ("_" prefix) or a plugin's own bookkeeping.
	 *
	 * @return array<int,string>
	 */
	private static function metaKeys( string $post_type ): array {
		global $wpdb;
		if ( '' !== $post_type ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a one-off list for the setup screen.
			$keys = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT m.meta_key FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE p.post_type = %s AND m.meta_key NOT LIKE %s ORDER BY m.meta_key LIMIT %d", $post_type, $wpdb->esc_like( '_' ) . '%', self::META_LIMIT ) );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a one-off list for the setup screen.
			$keys = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->postmeta} WHERE meta_key NOT LIKE %s ORDER BY meta_key LIMIT %d", $wpdb->esc_like( '_' ) . '%', self::META_LIMIT ) );
		}
		return array_values( array_filter( array_map( 'strval', (array) $keys ), static fn( string $k ): bool => ! str_starts_with( $k, 'rank_math_' ) ) );
	}
}
