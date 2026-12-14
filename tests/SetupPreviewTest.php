<?php
/**
 * The two lists the Site setup preview shows: empty slots and rule problems.
 *
 * @package SchemaEditor
 */

declare(strict_types=1);

namespace JoeriVanhamel\SchemaEditor\Tests;

use JoeriVanhamel\SchemaEditor\Admin\SiteSetup\EmptySlots;
use JoeriVanhamel\SchemaEditor\Blueprint\SourceTable;
use JoeriVanhamel\SchemaEditor\Output\GraphChecks;
use PHPUnit\Framework\TestCase;

final class SetupPreviewTest extends TestCase {

	private static function row( string $path, string $kind = 'value', bool $removed = false ): array {
		$parts = explode( '.', $path );
		return [
			'path'     => $path,
			'kind'     => $kind,
			'types'    => [ 'Thing' ],
			'property' => (string) end( $parts ),
			'removed'  => $removed,
			'raw'      => 'x',
		];
	}

	public function testEmptySlotsNameTheSourceThatGaveNothing(): void {
		$rows    = [
			self::row( 'service.name' ),
			self::row( 'service.slogan' ),
			self::row( 'service.award' ),
			self::row( 'service.areaServed' ),
			self::row( 'service.provider', 'value', true ),
			self::row( 'service.offers', 'list' ),
			self::row( 'service.offers.0.price' ),
			self::row( 'service.audience', 'object' ),
			self::row( 'service.category' ),
		];
		$sources = new SourceTable(
			[
				'service.slogan'     => 'acf.slogan',
				'service.award'      => false,
				'service.areaServed' => [ 'fixed' => 'UK' ],
				'service.offers'     => [ 'each' => 'acf.prices', 'slots' => [] ],
				'service.category'   => '{{ acf.category }}',
			],
			[],
			[ 'service.name' => 'post.title' ]
		);
		$values  = [ 'post.title' => 'Audits' ];
		$found   = EmptySlots::find( $rows, $sources, static fn( string $e ): mixed => $values[ $e ] ?? null );
		self::assertSame(
			[
				[ 'path' => 'service.slogan', 'reason' => 'empty on this page: acf.slogan' ],
				[ 'path' => 'service.offers', 'reason' => 'empty on this page: acf.prices' ],
				[ 'path' => 'service.category', 'reason' => 'empty on this page: acf.category' ],
			],
			$found
		);
	}

	public function testASlotWithNoSourceIsListed(): void {
		$found = EmptySlots::find( [ self::row( 'service.slogan' ) ], new SourceTable(), static fn(): mixed => null );
		self::assertSame( 'no source chosen', $found[0]['reason'] );
	}

	public function testChecksFindTheGuidesStructuralProblems(): void {
		$problems = GraphChecks::problems(
			[
				[ '@type' => 'Organization', '@id' => 'https://x.example/#organization', 'name' => 'X' ],
				[ '@type' => 'WebPage', 'url' => 'http://localhost/a/', 'isPartOf' => [ '@id' => 'https://x.example/#website' ], 'datePublished' => '2026-01-01T10:00' ],
				[ '@type' => 'Product', '@id' => 'https://x.example/p/#product', 'offers' => [ '@type' => 'Offer', 'price' => '£10' ] ],
				[ '@type' => 'Thing', '@id' => 'https://x.example/#organization', 'name' => 'Again' ],
			]
		);
		$text     = implode( "\n", $problems );
		self::assertStringContainsString( '(ID-01)', $text );
		self::assertStringContainsString( 'https://x.example/#organization is defined twice (ID-04)', $text );
		self::assertStringContainsString( 'Switch off the template', $text );
		self::assertStringContainsString( 'https://x.example/#website has no node in this graph (ID-05)', $text );
		self::assertStringContainsString( 'datePublished: a date and time needs a timezone offset (T-07)', $text );
		self::assertStringContainsString( 'a price must be a plain number (E-04)', $text );
		self::assertStringContainsString( 'needs priceCurrency (E-04)', $text );
		self::assertStringContainsString( 'http://', $text );
		self::assertSame( [], GraphChecks::problems( [ [ '@type' => 'Organization', '@id' => 'https://x.example/#organization', 'logo' => [ '@type' => 'ImageObject', '@id' => 'https://x.example/#logo', 'url' => 'https://x.example/l.png' ] ], [ '@type' => 'WebSite', '@id' => 'https://x.example/#website', 'publisher' => [ '@id' => 'https://x.example/#organization' ], 'image' => [ '@id' => 'https://x.example/#logo' ] ] ] ), 'a nested definition resolves a reference' );
	}

	public function testATypeTheGuideDoesNotUseIsFlagged(): void {
		$problems = GraphChecks::problems( [ [ '@type' => 'ProfessionalService', '@id' => 'https://example.com/#organization', 'name' => 'X' ] ] );
		self::assertCount( 1, $problems );
		self::assertStringContainsString( 'O-04', $problems[0] );
	}
}
