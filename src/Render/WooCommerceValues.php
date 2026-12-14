<?php
/**
 * The wc.* placeholders: a WooCommerce product's price, stock, identifiers, ratings and variations.
 *
 * @package SchemaEditor
 */

declare(strict_types=1);

namespace JoeriVanhamel\SchemaEditor\Render;

use WC_Product;

/**
 * Prices are the prices the shop shows (wc_get_price_to_display: with or without tax as the shop's display setting
 * says), because the markup must match the visible page and the Merchant Center feed (rulebook G-08, E-20).
 * Ratings and reviews only resolve while the shop shows them (reviews and star ratings switched on) and there is at
 * least one, so a product without reviews prints no rating at all (R-05). Outside a product page, or without
 * WooCommerce, every wc.* value is empty.
 *
 *   wc.price | regular_price | sale_price      numbers as displayed; sale_price only while on sale
 *   wc.sale_ends                               ISO 8601 end of the sale, when set
 *   wc.currency                                shop currency code (GBP)
 *   wc.sku | gtin | gtin8 | gtin12 | gtin13 | gtin14   identifiers; gtinN only when the GTIN has N digits
 *   wc.availability                            https://schema.org/InStock | OutOfStock | BackOrder
 *   wc.short_description                       plain text
 *   wc.image | wc.images                       main image URL | main image then gallery, as a list
 *   wc.brand                                   first brand (product_brand taxonomy), when brands are used
 *   wc.categories                              category names
 *   wc.weight | weight_unit | weight_unit_code number, shop unit (kg), UN/CEFACT code (KGM)
 *   wc.rating.average | count | best | worst   aggregate rating, best 5 and worst 1
 *   wc.reviews                                 [{author, date, body, rating, best, worst}]
 *   wc.variations                              [{id, name, url, sku, gtin, gtin13…, price, currency, availability,
 *                                                image, attributes{…}}] for a variable product
 *   wc.price_low | price_high                  lowest and highest displayed variation price
 *   wc.type                                    simple, variable, grouped, external
 */
final class WooCommerceValues {

	private const AVAILABILITY = [
		'instock'     => 'https://schema.org/InStock',
		'outofstock'  => 'https://schema.org/OutOfStock',
		'onbackorder' => 'https://schema.org/BackOrder',
	];

	private const WEIGHT_CODES = [
		'kg'  => 'KGM',
		'g'   => 'GRM',
		'lbs' => 'LBR',
		'oz'  => 'ONZ',
	];

	/**
	 * @param array<int,string> $segments Path after "wc.".
	 */
	public static function value( int $post_id, array $segments ): mixed {
		if ( ! $post_id || ! function_exists( 'wc_get_product' ) ) {
			return null;
		}
		$product = wc_get_product( $post_id );
		if ( ! $product instanceof WC_Product ) {
			return null;
		}
		$key  = (string) array_shift( $segments );
		$rest = $segments;
		return match ( $key ) {
			'price'             => self::price( $product, (string) $product->get_price() ),
			'regular_price'     => self::price( $product, (string) $product->get_regular_price() ),
			'sale_price'        => $product->is_on_sale() ? self::price( $product, (string) $product->get_sale_price() ) : null,
			'sale_ends'         => $product->is_on_sale() && $product->get_date_on_sale_to() ? $product->get_date_on_sale_to()->format( 'c' ) : null,
			'currency'          => function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : null,
			'sku'               => self::text( $product->get_sku() ),
			'gtin'              => self::gtin( $product, 0 ),
			'gtin8'             => self::gtin( $product, 8 ),
			'gtin12'            => self::gtin( $product, 12 ),
			'gtin13'            => self::gtin( $product, 13 ),
			'gtin14'            => self::gtin( $product, 14 ),
			'availability'      => self::availabilityUrl( (string) $product->get_stock_status() ),
			'short_description' => self::text( wp_strip_all_tags( (string) $product->get_short_description() ) ),
			'image'             => self::imageUrl( (int) $product->get_image_id() ),
			'images'            => self::images( $product ),
			'brand'             => self::firstTerm( $post_id, 'product_brand' ),
			'categories'        => self::termNames( $post_id, 'product_cat' ),
			'weight'            => '' !== (string) $product->get_weight() ? (float) $product->get_weight() : null,
			'weight_unit'       => self::text( (string) get_option( 'woocommerce_weight_unit' ) ),
			'weight_unit_code'  => self::weightUnitCode( (string) get_option( 'woocommerce_weight_unit' ) ),
			'rating'            => ArrayResolver::walk( self::rating( $product ), $rest ),
			'reviews'           => ArrayResolver::walk( self::reviews( $product ), $rest ),
			'variations'        => ArrayResolver::walk( self::variations( $product ), $rest ),
			'price_low'         => self::priceRange( $product, 'min' ),
			'price_high'        => self::priceRange( $product, 'max' ),
			'type'              => (string) $product->get_type(),
			default             => null,
		};
	}

	/**
	 * A WooCommerce stock status as a schema.org availability URL; unknown statuses give nothing.
	 */
	public static function availabilityUrl( string $status ): ?string {
		return self::AVAILABILITY[ $status ] ?? null;
	}

	/**
	 * A WooCommerce weight unit as a UN/CEFACT code (what schema.org's unitCode expects).
	 */
	public static function weightUnitCode( string $unit ): ?string {
		return self::WEIGHT_CODES[ strtolower( trim( $unit ) ) ] ?? null;
	}

	/**
	 * Digits only, when the GTIN has the wanted length (0: any valid length).
	 */
	public static function gtinOfLength( string $gtin, int $length ): ?string {
		$gtin = trim( $gtin );
		if ( ! preg_match( '/^\d{8}$|^\d{12,14}$/', $gtin ) ) {
			return null;
		}
		return 0 === $length || strlen( $gtin ) === $length ? $gtin : null;
	}

	private static function gtin( WC_Product $product, int $length ): ?string {
		// get_global_unique_id() exists since WooCommerce 9.1; older shops keep GTINs in a plugin's own field.
		if ( ! method_exists( $product, 'get_global_unique_id' ) ) {
			return null;
		}
		return self::gtinOfLength( (string) $product->get_global_unique_id(), $length );
	}

	private static function price( WC_Product $product, string $raw ): int|float|null {
		if ( '' === $raw || ! is_numeric( $raw ) ) {
			return null;
		}
		$price = function_exists( 'wc_get_price_to_display' ) ? (float) wc_get_price_to_display( $product, [ 'price' => (float) $raw ] ) : (float) $raw;
		$price = round( $price, function_exists( 'wc_get_price_decimals' ) ? wc_get_price_decimals() : 2 );
		return floor( $price ) === $price ? (int) $price : $price;
	}

	private static function priceRange( WC_Product $product, string $end ): int|float|null {
		if ( ! $product->is_type( 'variable' ) || ! method_exists( $product, 'get_variation_prices' ) ) {
			return null;
		}
		$prices = $product->get_variation_prices( true )['price'] ?? [];
		if ( [] === $prices ) {
			return null;
		}
		$value = (float) ( 'min' === $end ? min( $prices ) : max( $prices ) );
		return floor( $value ) === $value ? (int) $value : $value;
	}

	/**
	 * Whether the shop shows star ratings with its reviews.
	 */
	private static function ratingsShown( WC_Product $product ): bool {
		$reviews_on = 'yes' === get_option( 'woocommerce_enable_reviews', 'yes' ) && comments_open( $product->get_id() );
		$ratings_on = function_exists( 'wc_review_ratings_enabled' ) ? wc_review_ratings_enabled() : 'yes' === get_option( 'woocommerce_enable_review_rating', 'yes' );
		return $reviews_on && $ratings_on;
	}

	/**
	 * @return array<string,int|float>|null
	 */
	private static function rating( WC_Product $product ): ?array {
		$count = (int) $product->get_rating_count();
		if ( $count < 1 || ! self::ratingsShown( $product ) ) {
			return null;
		}
		return [
			'average' => round( (float) $product->get_average_rating(), 2 ),
			'count'   => $count,
			'best'    => 5,
			'worst'   => 1,
		];
	}

	/**
	 * Approved reviews with a rating, newest first, as the product page lists them.
	 *
	 * @return array<int,array<string,mixed>>|null
	 */
	private static function reviews( WC_Product $product ): ?array {
		if ( ! self::ratingsShown( $product ) ) {
			return null;
		}
		$comments = get_comments(
			[
				'post_id' => $product->get_id(),
				'status'  => 'approve',
				'type'    => 'review',
				'number'  => 20,
			]
		);
		$out      = [];
		foreach ( $comments as $comment ) {
			$rating = (int) get_comment_meta( (int) $comment->comment_ID, 'rating', true );
			if ( $rating < 1 ) {
				continue;
			}
			$out[] = [
				'author' => (string) $comment->comment_author,
				'date'   => (string) get_comment_date( 'Y-m-d', $comment ),
				'body'   => wp_strip_all_tags( (string) $comment->comment_content ),
				'rating' => $rating,
				'best'   => 5,
				'worst'  => 1,
			];
		}
		return [] === $out ? null : $out;
	}

	/**
	 * @return array<int,array<string,mixed>>|null
	 */
	private static function variations( WC_Product $product ): ?array {
		if ( ! $product->is_type( 'variable' ) || ! method_exists( $product, 'get_available_variations' ) ) {
			return null;
		}
		$out = [];
		foreach ( $product->get_available_variations( 'objects' ) as $variation ) {
			if ( ! $variation instanceof WC_Product ) {
				continue;
			}
			$gtin  = method_exists( $variation, 'get_global_unique_id' ) ? (string) $variation->get_global_unique_id() : '';
			$out[] = [
				'id'           => $variation->get_id(),
				'name'         => wp_strip_all_tags( (string) $variation->get_name() ),
				'url'          => (string) $variation->get_permalink(),
				'sku'          => self::text( $variation->get_sku() ),
				'gtin'         => self::gtinOfLength( $gtin, 0 ),
				'gtin8'        => self::gtinOfLength( $gtin, 8 ),
				'gtin12'       => self::gtinOfLength( $gtin, 12 ),
				'gtin13'       => self::gtinOfLength( $gtin, 13 ),
				'gtin14'       => self::gtinOfLength( $gtin, 14 ),
				'price'        => self::price( $variation, (string) $variation->get_price() ),
				'currency'     => function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : null,
				'availability' => self::availabilityUrl( (string) $variation->get_stock_status() ),
				'image'        => self::imageUrl( (int) $variation->get_image_id() ),
				'attributes'   => method_exists( $variation, 'get_variation_attributes' ) ? self::attributes( $variation->get_variation_attributes( false ) ) : [],
			];
		}
		return [] === $out ? null : $out;
	}

	/**
	 * Attribute values by attribute name without the "pa_" prefix ("colour" => "Brown"), as shown on the page.
	 *
	 * @param array<string,mixed> $attributes Variation attributes.
	 * @return array<string,string>
	 */
	private static function attributes( array $attributes ): array {
		$out = [];
		foreach ( $attributes as $name => $value ) {
			$taxonomy = (string) $name;
			$label    = (string) $value;
			if ( taxonomy_exists( $taxonomy ) ) {
				$term  = get_term_by( 'slug', $label, $taxonomy );
				$label = $term ? $term->name : $label;
			}
			$out[ (string) preg_replace( '/^(attribute_)?pa_/', '', $taxonomy ) ] = $label;
		}
		return $out;
	}

	/**
	 * @return array<int,string>|null
	 */
	private static function images( WC_Product $product ): ?array {
		$ids  = array_merge( [ (int) $product->get_image_id() ], array_map( 'intval', $product->get_gallery_image_ids() ) );
		$urls = array_values( array_unique( array_filter( array_map( [ self::class, 'imageUrl' ], $ids ) ) ) );
		return [] === $urls ? null : $urls;
	}

	private static function imageUrl( int $attachment_id ): ?string {
		if ( $attachment_id < 1 ) {
			return null;
		}
		$url = wp_get_attachment_image_url( $attachment_id, 'full' );
		return is_string( $url ) && '' !== $url ? $url : null;
	}

	private static function firstTerm( int $post_id, string $taxonomy ): ?string {
		$names = self::termNames( $post_id, $taxonomy );
		return $names[0] ?? null;
	}

	/**
	 * @return array<int,string>|null
	 */
	private static function termNames( int $post_id, string $taxonomy ): ?array {
		if ( ! taxonomy_exists( $taxonomy ) ) {
			return null;
		}
		$terms = get_the_terms( $post_id, $taxonomy );
		if ( ! is_array( $terms ) || [] === $terms ) {
			return null;
		}
		return array_values( array_map( static fn( $t ): string => html_entity_decode( (string) $t->name, ENT_QUOTES ), $terms ) );
	}

	private static function text( mixed $value ): ?string {
		$value = is_string( $value ) ? trim( $value ) : '';
		return '' === $value ? null : $value;
	}
}
