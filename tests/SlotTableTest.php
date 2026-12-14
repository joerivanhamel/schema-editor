<?php
/**
 * The Site setup slot table: which parts show, with what default, and what counts as removed.
 *
 * @package SchemaEditor
 */

declare(strict_types=1);

namespace JoeriVanhamel\SchemaEditor\Tests;

use JoeriVanhamel\SchemaEditor\Admin\SiteSetup\SlotTable;
use JoeriVanhamel\SchemaEditor\Mapping\Defaults;
use PHPUnit\Framework\TestCase;

final class SlotTableTest extends TestCase {

	private const BLUEPRINT = [
		'@context' => 'https://schema.org',
		'@graph'   => [
			[ '@type' => 'Organization', '@id' => 'https://x.example/#organization', 'name' => 'X Ltd', 'telephone' => '+44 1', 'address' => [ '@type' => 'PostalAddress', 'postalCode' => 'AB1 2CD' ] ],
			[ '@type' => 'WebSite', '@id' => 'https://x.example/#website', 'url' => 'https://x.example/', 'name' => 'X' ],
			[ '@type' => 'WebPage', '@id' => 'https://x.example/#webpage', 'url' => 'https://x.example/', 'name' => 'Home' ],
		],
	];

	public function testAPageTypeShowsEverySlotWithItsDefaultAndPick(): void {
		$rows = SlotTable::rows(
			self::BLUEPRINT,
			[ 'Organization' => [ 'telephone' => 'Sign-off' ] ],
			[ 'organization.telephone' => 'option.phone' ],
			[ 'organization.name' => 'option.company' ],
			new Defaults( [], [ 'organization.name' => 'site.name' ] ),
			[ 'organization.address' ]
		);
		$by   = array_column( $rows, null, 'path' );
		self::assertSame( 'site.name', $by['organization.name']['default'] );
		self::assertSame( 'option.company', $by['organization.name']['inherited'] );
		self::assertSame( [ 'source', 'option.phone' ], $by['organization.telephone']['field'] );
		self::assertSame( 'Sign-off', $by['organization.telephone']['pick'] );
		self::assertTrue( $by['organization.address.postalCode']['removed'], 'removing an object removes its parts' );
		self::assertFalse( $by['organization.name']['removed'] );
		self::assertSame( 2, $by['organization.address.postalCode']['depth'] );
		self::assertArrayHasKey( 'webpage.name', $by );
	}

	public function testSiteWideShowsOnlyTheNodesEveryPageShares(): void {
		$paths = array_column( SlotTable::rows( self::BLUEPRINT, [], [], [], new Defaults(), [], true ), 'path' );
		self::assertContains( 'organization.name', $paths );
		self::assertContains( 'website.name', $paths );
		self::assertNotContains( 'webpage.name', $paths, 'the home page\'s WebPage belongs to the page, not the site' );
	}

	public function testTheHomeBlueprintIsTheSiteTypesHome(): void {
		$site_types = [
			[ 'id' => 'charity', 'title' => 'Charity', 'blueprints' => [ [ 'id' => 'charity/donate-page', 'title' => 'Donate' ], [ 'id' => 'charity/home', 'title' => 'Home' ] ] ],
			[ 'id' => 'other', 'title' => 'Other', 'blueprints' => [ [ 'id' => 'other/landing', 'title' => 'Landing' ] ] ],
		];
		self::assertSame( 'charity/home', SlotTable::homeBlueprint( $site_types, 'charity' ) );
		self::assertSame( 'other/landing', SlotTable::homeBlueprint( $site_types, 'other' ) );
		self::assertSame( '', SlotTable::homeBlueprint( $site_types, 'missing' ) );
	}
}
