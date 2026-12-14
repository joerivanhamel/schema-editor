<?php
/**
 * Every source a site can map a slot to, grouped for the Site setup screen and `wp schema-editor mapping sources`.
 *
 * @package SchemaEditor
 */

declare(strict_types=1);

namespace JoeriVanhamel\SchemaEditor\Mapping;

/**
 * Pure: it turns facts about the site (gathered by SourceFacts from WordPress, ACF and WooCommerce) into a list
 * of choices. Each choice is an expression the mapping can store as it is, with a label in plain English.
 *
 * Facts shape:
 *   [ 'postTypes'  => [ 'service' => 'Services' ],
 *     'taxonomies' => [ 'service_area' => 'Service areas' ],
 *     'acf'        => [ [ 'scope' => 'post'|'option'|'user', 'group' => 'Hero', 'fields' => [ [ 'name', 'label', 'type' ] ] ] ],
 *     'metaKeys'   => [ 'hero_subtitle' ],
 *     'wooCommerce' => true, 'rankMath' => true ]
 */
final class SourceCatalogue {

	/**
	 * @param array<string,mixed> $facts Site facts.
	 * @return array<int,array{group:string,sources:array<int,array{expression:string,label:string}>}>
	 */
	public static function build( array $facts ): array {
		$groups   = [];
		$groups[] = self::group(
			'This page',
			[
				'page.title'       => 'SEO title',
				'page.description' => 'SEO description',
				'page.url'         => 'Address (canonical URL)',
				'post.title'       => 'Title',
				'post.excerpt'     => 'Excerpt (or the start of the text)',
				'post.date'        => 'Date published',
				'post.modified'    => 'Date last changed',
				'post.featured_image' => 'Featured image',
				'page.breadcrumbs' => 'Breadcrumb trail (a list)',
			]
		);
		$groups[] = self::group(
			'Author of this page',
			[
				'post.author.name'        => 'Name',
				'post.author.url'         => 'Author page address',
				'post.author.description' => 'Biographical info',
				'post.author.avatar'      => 'Profile picture',
				'post.author.user_url'    => 'Website',
			]
		);
		$groups[] = self::group(
			'Site',
			[
				'site.name'        => 'Site title',
				'site.description' => 'Tagline',
				'site.url'         => 'Home page address',
				'site.language'    => 'Language (en-GB)',
			]
		);
		$terms = [];
		foreach ( (array) ( $facts['taxonomies'] ?? [] ) as $taxonomy => $label ) {
			$terms[ 'terms.' . $taxonomy ]            = $label . ' (all, as a list)';
			$terms[ 'terms.' . $taxonomy . '.first' ] = $label . ' (the first one)';
		}
		if ( [] !== $terms ) {
			$groups[] = self::group( 'Categories and tags of this page', $terms );
		}
		$scopes = [
			'post'   => [ 'acf.', 'Custom fields: %s' ],
			'option' => [ 'option.', 'Site options: %s' ],
			'user'   => [ 'post.author.acf.', 'Author fields: %s' ],
		];
		foreach ( (array) ( $facts['acf'] ?? [] ) as $acf_group ) {
			$scope = (string) ( $acf_group['scope'] ?? 'post' );
			if ( ! isset( $scopes[ $scope ] ) ) {
				continue;
			}
			[ $prefix, $title ] = $scopes[ $scope ];
			$sources            = [];
			foreach ( (array) ( $acf_group['fields'] ?? [] ) as $field ) {
				$name = (string) ( $field['name'] ?? '' );
				if ( '' === $name ) {
					continue;
				}
				$expression = $prefix . $name . ( in_array( $field['type'] ?? '', [ 'image', 'file' ], true ) ? ' | image' : '' );
				$sources[ $expression ] = (string) ( $field['label'] ?? $name ) . ' (' . $name . ')';
			}
			if ( [] !== $sources ) {
				$groups[] = self::group( sprintf( $title, (string) ( $acf_group['group'] ?? '' ) ), $sources );
			}
		}
		$meta = [];
		foreach ( (array) ( $facts['metaKeys'] ?? [] ) as $key ) {
			$meta[ 'meta.' . $key ] = (string) $key;
		}
		if ( [] !== $meta ) {
			$groups[] = self::group( 'Other stored fields (post meta)', $meta );
		}
		if ( ! empty( $facts['wooCommerce'] ) ) {
			$groups[] = self::group(
				'WooCommerce product',
				[
					'wc.price'             => 'Price as shown',
					'wc.regular_price'     => 'Regular price',
					'wc.sale_price'        => 'Sale price (while on sale)',
					'wc.sale_ends'         => 'Sale end date',
					'wc.currency'          => 'Currency',
					'wc.availability'      => 'Stock status',
					'wc.sku'               => 'SKU',
					'wc.gtin13'            => 'GTIN-13 / EAN',
					'wc.gtin12'            => 'GTIN-12 / UPC',
					'wc.gtin'              => 'GTIN (any length)',
					'wc.short_description' => 'Short description',
					'wc.images'            => 'Product images (a list)',
					'wc.brand'             => 'Brand',
					'wc.categories'        => 'Categories (a list)',
					'wc.weight'            => 'Weight',
					'wc.weight_unit_code'  => 'Weight unit code (KGM)',
					'wc.rating.average'    => 'Average rating (only when reviews are shown)',
					'wc.rating.count'      => 'Number of ratings',
					'wc.reviews'           => 'Reviews (a list)',
					'wc.variations'        => 'Variations (a list)',
					'wc.price_low'         => 'Lowest variation price',
					'wc.price_high'        => 'Highest variation price',
				]
			);
		}
		$groups[] = self::group(
			'Business details (Schema Editor)',
			[
				'business.name'                         => 'Business name',
				'business.legal_name'                   => 'Legal name',
				'business.description'                  => 'Short description',
				'business.logo | image'                 => 'Logo',
				'business.phone'                        => 'Phone',
				'business.email'                        => 'Email',
				'business.street'                       => 'Street address',
				'business.locality'                     => 'Town or city',
				'business.region'                       => 'County or region',
				'business.postcode'                     => 'Postcode',
				'business.country'                      => 'Country code',
				'business.vat_id'                       => 'VAT number',
				'business.profiles'                     => 'Profile links (a list)',
				'business.opening_hours | opening_hours' => 'Opening hours (a list)',
			]
		);
		if ( ! empty( $facts['rankMath'] ) ) {
			$groups[] = self::group(
				'Rank Math settings',
				[
					'rankmath.titles.knowledgegraph_name' => 'Organisation or person name',
					'rankmath.titles.knowledgegraph_logo' => 'Logo',
					'rankmath.titles.website_name'        => 'Website name',
					'rankmath.titles.email'               => 'Email',
					'rankmath.titles.phone'               => 'Phone',
					'rankmath.titles.local_address.streetAddress'   => 'Street address',
					'rankmath.titles.local_address.addressLocality' => 'Town or city',
					'rankmath.titles.local_address.postalCode'      => 'Postcode',
					'rankmath.titles.local_address.addressCountry'  => 'Country',
					'rankmath.titles.opening_hours | opening_hours' => 'Opening hours (a list)',
					'rankmath.titles.social_additional_profiles | lines' => 'Profile links (a list)',
				]
			);
		}
		return $groups;
	}

	/**
	 * @param array<string,string> $sources Expression => label.
	 * @return array{group:string,sources:array<int,array{expression:string,label:string}>}
	 */
	private static function group( string $title, array $sources ): array {
		$list = [];
		foreach ( $sources as $expression => $label ) {
			$list[] = [
				'expression' => (string) $expression,
				'label'      => $label,
			];
		}
		return [
			'group'   => $title,
			'sources' => $list,
		];
	}
}
