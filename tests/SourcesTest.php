<?php
/**
 * The source catalogue and the WooCommerce codes that need no WooCommerce to test.
 *
 * @package SchemaEditor
 */

declare(strict_types=1);

namespace JoeriVanhamel\SchemaEditor\Tests;

use JoeriVanhamel\SchemaEditor\Mapping\SourceCatalogue;
use JoeriVanhamel\SchemaEditor\Render\WooCommerceValues;
use PHPUnit\Framework\TestCase;

final class SourcesTest extends TestCase {

	public function testStockStatusesBecomeSchemaUrls(): void {
		self::assertSame( 'https://schema.org/InStock', WooCommerceValues::availabilityUrl( 'instock' ) );
		self::assertSame( 'https://schema.org/OutOfStock', WooCommerceValues::availabilityUrl( 'outofstock' ) );
		self::assertSame( 'https://schema.org/BackOrder', WooCommerceValues::availabilityUrl( 'onbackorder' ) );
		self::assertNull( WooCommerceValues::availabilityUrl( 'custom' ), 'an unknown status is left out, not guessed' );
	}

	public function testWeightUnitsBecomeUnCefactCodes(): void {
		self::assertSame( 'KGM', WooCommerceValues::weightUnitCode( 'kg' ) );
		self::assertSame( 'LBR', WooCommerceValues::weightUnitCode( 'lbs' ) );
		self::assertNull( WooCommerceValues::weightUnitCode( 'stone' ) );
	}

	public function testAGtinOnlyFillsTheSlotOfItsLength(): void {
		self::assertSame( '5098765432100', WooCommerceValues::gtinOfLength( '5098765432100', 13 ) );
		self::assertNull( WooCommerceValues::gtinOfLength( '5098765432100', 12 ) );
		self::assertSame( '5098765432100', WooCommerceValues::gtinOfLength( ' 5098765432100 ', 0 ) );
		self::assertNull( WooCommerceValues::gtinOfLength( 'ABC123', 0 ) );
		self::assertNull( WooCommerceValues::gtinOfLength( '1234567890', 0 ), 'ten digits is no GTIN' );
	}

	public function testTheCatalogueOffersTheSitesOwnFields(): void {
		$groups = SourceCatalogue::build(
			[
				'taxonomies'  => [ 'service_area' => 'Service areas' ],
				'acf'         => [
					[ 'scope' => 'post', 'group' => 'Hero', 'fields' => [ [ 'name' => 'hero_subtitle', 'label' => 'Subtitle', 'type' => 'text' ], [ 'name' => 'hero_image', 'label' => 'Image', 'type' => 'image' ] ] ],
					[ 'scope' => 'option', 'group' => 'Company', 'fields' => [ [ 'name' => 'phone', 'label' => 'Phone', 'type' => 'text' ] ] ],
					[ 'scope' => 'user', 'group' => 'Bio', 'fields' => [ [ 'name' => 'job_title', 'label' => 'Job title', 'type' => 'text' ] ] ],
				],
				'metaKeys'    => [ 'video_id' ],
				'wooCommerce' => true,
				'rankMath'    => false,
			]
		);
		$all    = [];
		foreach ( $groups as $group ) {
			foreach ( $group['sources'] as $source ) {
				$all[ $source['expression'] ] = $group['group'];
			}
		}
		self::assertSame( 'Custom fields: Hero', $all['acf.hero_subtitle'] );
		self::assertArrayHasKey( 'acf.hero_image | image', $all, 'image fields come with the image filter' );
		self::assertSame( 'Site options: Company', $all['option.phone'] );
		self::assertSame( 'Author fields: Bio', $all['post.author.acf.job_title'] );
		self::assertArrayHasKey( 'terms.service_area.first', $all );
		self::assertArrayHasKey( 'meta.video_id', $all );
		self::assertArrayHasKey( 'wc.gtin13', $all );
		self::assertArrayNotHasKey( 'rankmath.titles.email', $all, 'Rank Math values only when Rank Math is there' );
	}
}
