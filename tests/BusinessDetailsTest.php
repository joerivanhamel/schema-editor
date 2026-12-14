<?php
/**
 * Business details: what is stored, and what business.* gives back.
 *
 * @package SchemaEditor
 */

declare(strict_types=1);

namespace JoeriVanhamel\SchemaEditor\Tests;

use JoeriVanhamel\SchemaEditor\Business\BusinessDetails;
use JoeriVanhamel\SchemaEditor\Render\Expression;
use JoeriVanhamel\SchemaEditor\Settings;
use PHPUnit\Framework\TestCase;

final class BusinessDetailsTest extends TestCase {

	public function testSanitizeKeepsOnlyCleanValues(): void {
		$clean = BusinessDetails::sanitize(
			[
				'name'          => '  Hart <b>&amp;</b> Co ',
				'email'         => 'not an email',
				'country'       => 'gb',
				'logo'          => 'javascript:alert(1)',
				'profiles'      => "https://www.linkedin.com/company/x\nnot a link\n\nhttps://www.wikidata.org/wiki/Q1",
				'opening_hours' => "Monday 09:00-17:30\n\n Tuesday 09:00 - 17:30 ",
				'unknown'       => 'dropped',
			]
		);
		self::assertSame( 'Hart &amp; Co', $clean['name'] );
		self::assertSame( '', $clean['email'] );
		self::assertSame( 'GB', $clean['country'] );
		self::assertSame( '', $clean['logo'] );
		self::assertSame( "https://www.linkedin.com/company/x\nhttps://www.wikidata.org/wiki/Q1", $clean['profiles'] );
		self::assertSame( "Monday 09:00-17:30\nTuesday 09:00 - 17:30", $clean['opening_hours'] );
		self::assertArrayNotHasKey( 'unknown', $clean );
	}

	public function testValuesComeBackInTheShapeTheBlueprintsUse(): void {
		$details = new BusinessDetails(
			[
				'name'          => 'Hart & Co',
				'phone'         => '',
				'logo'          => '42',
				'profiles'      => "https://a.example/x\nhttps://b.example/y",
				'opening_hours' => "Monday 09:00-17:30\nTuesday 09:00 - 17:30\nSunday closed",
			]
		);
		self::assertSame( 'Hart & Co', $details->value( [ 'name' ] ) );
		self::assertNull( $details->value( [ 'phone' ] ), 'an empty field is left out' );
		self::assertNull( $details->value( [ 'nothing' ] ) );
		self::assertSame( 42, $details->value( [ 'logo' ] ) );
		self::assertSame( [ 'https://a.example/x', 'https://b.example/y' ], $details->value( [ 'profiles' ] ) );
		self::assertSame(
			[ [ 'days' => [ 'Monday', 'Tuesday' ], 'opens' => '09:00', 'closes' => '17:30' ] ],
			Expression::openingHours( $details->value( [ 'opening_hours' ] ) )
		);
	}

	public function testANewSitePrintsItsOwnGraphAndAnUpgradeKeepsItsSettings(): void {
		self::assertSame( 'standalone', Settings::onFirstActivation( false, false )['output_mode'] );
		self::assertTrue( Settings::onFirstActivation( false, false )['other_schema_off'] );
		self::assertNull( Settings::onFirstActivation( false, true ), 'a 0.2.0 site with templates keeps "Automatic"' );
		self::assertNull( Settings::onFirstActivation( [ 'output_mode' => 'auto' ], false ) );
	}
}
