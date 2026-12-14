<?php
/**
 * Pruning the plugin's own graph, and choosing one page type per page.
 *
 * @package SchemaEditor
 */

declare(strict_types=1);

namespace JoeriVanhamel\SchemaEditor\Tests;

use JoeriVanhamel\SchemaEditor\Mapping\CompiledPageTypes;
use JoeriVanhamel\SchemaEditor\Output\GraphPruner;
use JoeriVanhamel\SchemaEditor\Template\RequestContext;
use JoeriVanhamel\SchemaEditor\Template\Template;
use PHPUnit\Framework\TestCase;

final class GraphPrunerTest extends TestCase {

	public function testABrokenReferenceGoesAndAKeptOneStays(): void {
		$graph = GraphPruner::prune(
			[
				'website' => [ '@type' => 'WebSite', '@id' => 'https://s/#website', 'url' => 'https://s/', 'publisher' => [ '@id' => 'https://s/#organization' ] ],
				'webpage' => [
					'@type'      => 'WebPage',
					'@id'        => 'https://s/p/#webpage',
					'url'        => 'https://s/p/',
					'isPartOf'   => [ '@id' => 'https://s/#website' ],
					'breadcrumb' => [ '@id' => 'https://s/p/#breadcrumb' ],
					'about'      => [ [ '@id' => 'https://s/#nothing' ], [ '@id' => 'https://s/#website' ] ],
				],
			]
		);
		self::assertArrayNotHasKey( 'publisher', $graph['website'] );
		self::assertArrayNotHasKey( 'breadcrumb', $graph['webpage'] );
		self::assertSame( [ '@id' => 'https://s/#website' ], $graph['webpage']['isPartOf'] );
		self::assertSame( [ [ '@id' => 'https://s/#website' ] ], $graph['webpage']['about'] );
	}

	public function testANodeWithOnlyLinksGoesAndTheLinksToItFollow(): void {
		$graph = GraphPruner::prune(
			[
				'website' => [ '@type' => 'WebSite', '@id' => 'https://s/#website', 'url' => 'https://s/' ],
				'webpage' => [ '@type' => 'WebPage', '@id' => 'https://s/p/#webpage', 'isPartOf' => [ '@id' => 'https://s/#website' ] ],
				'service' => [ '@type' => 'Service', '@id' => 'https://s/p/#service', 'name' => 'Tax', 'mainEntityOfPage' => [ '@id' => 'https://s/p/#webpage' ] ],
			]
		);
		self::assertSame( [ 'website', 'service' ], array_keys( $graph ) );
		self::assertArrayNotHasKey( 'mainEntityOfPage', $graph['service'], 'second pass: the webpage went, so the link to it goes' );
	}

	public function testANestedDefinitionCountsAndAnEmptiedNestedObjectGoes(): void {
		$graph = GraphPruner::prune(
			[
				'organization' => [
					'@type'  => 'Organization',
					'@id'    => 'https://s/#organization',
					'name'   => 'S',
					'logo'   => [ '@type' => 'ImageObject', '@id' => 'https://s/#logo', 'url' => 'https://s/l.png' ],
					'image'  => [ '@id' => 'https://s/#logo' ],
					'offers' => [ '@type' => 'Offer', 'seller' => [ '@id' => 'https://s/#gone' ] ],
				],
			]
		);
		self::assertSame( [ '@id' => 'https://s/#logo' ], $graph['organization']['image'] );
		self::assertArrayNotHasKey( 'offers', $graph['organization'] );
	}

	public function testTheFirstMatchingPageTypeWins(): void {
		$make     = static fn( string $name, array $targets, bool $enabled = true ): Template => Template::fromArray(
			[
				'name'    => $name,
				'enabled' => $enabled,
				'targets' => $targets,
				'nodes'   => [],
			]
		);
		$request  = new RequestContext( 5, 'service', 'default', 'tax', true );
		$list     = [
			$make( 'off', [ [ 'type' => 'post_type', 'value' => 'service' ] ], false ),
			$make( 'posts', [ [ 'type' => 'post_type', 'value' => 'post' ] ] ),
			$make( 'services', [ [ 'type' => 'post_type', 'value' => 'service' ] ] ),
			$make( 'all', [ [ 'type' => 'all' ] ] ),
		];
		self::assertSame( 'services', CompiledPageTypes::firstMatching( $list, $request )?->name );
		self::assertNull( CompiledPageTypes::firstMatching( [ $list[1] ], $request ) );
	}
}
