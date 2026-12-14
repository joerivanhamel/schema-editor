<?php
/**
 * A site's own changes on top of a blueprint: remove, set, add.
 *
 * @package SchemaEditor
 */

declare(strict_types=1);

namespace JoeriVanhamel\SchemaEditor\Tests;

use InvalidArgumentException;
use JoeriVanhamel\SchemaEditor\Blueprint\Changes;
use PHPUnit\Framework\TestCase;

final class BlueprintChangesTest extends TestCase {

	/**
	 * @return array<int,array<string,mixed>>
	 */
	private function nodes(): array {
		return [
			[
				'@op'        => 'add',
				'@key'       => 'organization',
				'@type'      => 'AccountingService',
				'@id'        => '{{site.url}}#organization',
				'name'       => '{{ option.company }}',
				'founder'    => [ '@type' => 'Person', 'name' => '{{ option.founder }}' ],
				'identifier' => [
					[ '@type' => 'PropertyValue', 'value' => '{{ option.company_number }}' ],
					[ '@type' => 'PropertyValue', 'value' => '{{ option.sic }}' ],
				],
			],
			[
				'@op'   => 'add',
				'@key'  => 'image',
				'@type' => 'ImageObject',
				'@id'   => '{{page.url}}#image',
				'url'   => '{{ post.featured_image }}',
			],
		];
	}

	/**
	 * @param array<int,array<string,mixed>> $nodes Nodes.
	 * @return array<string,array<string,mixed>>
	 */
	private function byKey( array $nodes ): array {
		return array_column( $nodes, null, '@key' );
	}

	public function testRemoveANodeAPropertyAndAListEntry(): void {
		$out = $this->byKey( Changes::apply( $this->nodes(), [ 'remove' => [ 'image', 'organization.founder', 'organization.identifier.0' ] ] ) );
		self::assertArrayNotHasKey( 'image', $out );
		self::assertArrayNotHasKey( 'founder', $out['organization'] );
		self::assertSame( [ [ '@type' => 'PropertyValue', 'value' => '{{ option.sic }}' ] ], $out['organization']['identifier'] );
	}

	public function testRemovingWhatIsNotThereIsHarmless(): void {
		self::assertSame( $this->nodes(), Changes::apply( $this->nodes(), [ 'remove' => [ 'nothing', 'organization.nothing', 'organization.identifier.9' ] ] ) );
	}

	public function testSetChangesTypeAndValuesAndAddsNestedProperties(): void {
		$out = $this->byKey(
			Changes::apply(
				$this->nodes(),
				[
					'set' => [
						'organization.@type'              => 'FinancialService',
						'organization.name'               => '{{ site.name }}',
						'organization.address.postalCode' => '{{ option.postcode }}',
						'organization.identifier.1.name'  => 'SIC',
					],
				]
			)
		);
		self::assertSame( 'FinancialService', $out['organization']['@type'] );
		self::assertSame( '{{ site.name }}', $out['organization']['name'] );
		self::assertSame( [ 'postalCode' => '{{ option.postcode }}' ], $out['organization']['address'] );
		self::assertSame( 'SIC', $out['organization']['identifier'][1]['name'] );
	}

	public function testAddANewNode(): void {
		$out = $this->byKey(
			Changes::apply(
				$this->nodes(),
				[ 'add' => [ [ '@type' => 'VideoObject', '@id' => '{{page.url}}#video', 'name' => '{{ acf.video_title }}' ] ] ]
			)
		);
		self::assertSame( 'add', $out['video']['@op'] );
		self::assertSame( '{{ acf.video_title }}', $out['video']['name'] );
	}

	public function testRemoveThenAddReplacesANode(): void {
		$out = $this->byKey(
			Changes::apply(
				$this->nodes(),
				[
					'remove' => [ 'image' ],
					'add'    => [ [ '@type' => 'ImageObject', '@id' => '{{page.url}}#image', 'url' => '{{ acf.hero|image }}' ] ],
				]
			)
		);
		self::assertSame( '{{ acf.hero|image }}', $out['image']['url'] );
	}

	public function testSetOnAMissingNodeSaysWhy(): void {
		$this->expectException( InvalidArgumentException::class );
		$this->expectExceptionMessage( 'there is no node "service"' );
		Changes::apply( $this->nodes(), [ 'set' => [ 'service.name' => 'x' ] ] );
	}

	public function testSetThroughAPlainValueSaysWhy(): void {
		$this->expectException( InvalidArgumentException::class );
		$this->expectExceptionMessage( 'is a single value' );
		Changes::apply( $this->nodes(), [ 'set' => [ 'organization.name.first' => 'x' ] ] );
	}

	public function testAddingANodeUnderAnExistingNameSaysWhy(): void {
		$this->expectException( InvalidArgumentException::class );
		$this->expectExceptionMessage( 'already there' );
		Changes::apply( $this->nodes(), [ 'add' => [ [ '@type' => 'ImageObject', '@id' => '{{page.url}}#image' ] ] ] );
	}

	public function testAnAddedNodeNeedsAType(): void {
		$this->expectException( InvalidArgumentException::class );
		Changes::apply( $this->nodes(), [ 'add' => [ [ 'name' => 'x' ] ] ] );
	}

	public function testASetOnANodeThatCompiledAwayIsSkippedButATypoStillStops(): void {
		$nodes = [ [ '@op' => 'add', '@key' => 'webpage', '@type' => 'WebPage' ] ];
		self::assertSame( $nodes, Changes::apply( $nodes, [ 'set' => [ 'service.slogan' => 'x' ] ], false, [ 'webpage', 'service' ] ) );
		$this->expectException( \InvalidArgumentException::class );
		Changes::apply( $nodes, [ 'set' => [ 'servce.slogan' => 'x' ] ], false, [ 'webpage', 'service' ] );
	}
}
