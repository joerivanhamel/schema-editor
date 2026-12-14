<?php
/**
 * Acceptance check 2: every blueprint in the guide pack survives the compiler unchanged.
 *
 * @package SchemaEditor
 */

declare(strict_types=1);

namespace JoeriVanhamel\SchemaEditor\Tests;

use JoeriVanhamel\SchemaEditor\Blueprint\Compiler;
use JoeriVanhamel\SchemaEditor\Blueprint\IdRewriter;
use JoeriVanhamel\SchemaEditor\Blueprint\SlotSourcesInterface;
use JoeriVanhamel\SchemaEditor\Render\ArrayResolver;
use JoeriVanhamel\SchemaEditor\Render\Context;
use JoeriVanhamel\SchemaEditor\Render\Renderer;
use JoeriVanhamel\SchemaEditor\Template\Template;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Every plain value is mapped to the guide's own example value as a fixed value, and the site and page
 * addresses are the example's. The rendered graph must then equal the guide's graph exactly: proof that the
 * compiler drops, reorders or alters nothing. The pack only exists in the private repository (decision D1);
 * without it these cases are skipped and say so.
 */
final class BlueprintRoundTripTest extends TestCase {

	private const PACK = __DIR__ . '/../blueprints/guide-pack.json';

	/**
	 * @return array<string,array{0:array<string,mixed>}>
	 */
	public static function blueprints(): array {
		if ( ! is_readable( self::PACK ) ) {
			return [ 'no pack' => [ [] ] ];
		}
		$pack = json_decode( (string) file_get_contents( self::PACK ), true );
		$out  = [];
		foreach ( $pack['siteTypes'] as $site_type ) {
			foreach ( $site_type['blueprints'] as $blueprint ) {
				$out[ $blueprint['id'] ] = [ $blueprint['graph'] ];
			}
		}
		return $out;
	}

	/**
	 * @param array<string,mixed> $graph The guide's document.
	 */
	#[DataProvider( 'blueprints' )]
	public function testTheGuideGraphComesBackUnchanged( array $graph ): void {
		if ( [] === $graph ) {
			self::markTestSkipped( 'blueprints/guide-pack.json is not in this checkout (public repository).' );
		}
		$examples = new class() implements SlotSourcesInterface {
			public function lookup( string $path, array $types, string $property, mixed $example, bool $entry ): mixed {
				return is_array( $example ) ? null : [ 'fixed' => $example ];
			}

			public function forEntries( array $slots ): SlotSourcesInterface {
				return $this;
			}

			public function explicitOnly(): SlotSourcesInterface {
				return $this;
			}
		};
		$nodes    = ( new Compiler() )->compile( $graph, $examples );
		$ids      = IdRewriter::fromGraph( $graph['@graph'] );
		$resolver = new ArrayResolver(
			[
				'site' => [ 'url' => $ids->siteUrl() ],
				'page' => [ 'url' => $ids->pageUrl() ],
			]
		);
		$template = Template::fromArray( [ 'name' => 'round trip', 'targets' => [ [ 'type' => 'all' ] ], 'nodes' => $nodes ] );
		$rendered = array_map( static fn( array $op ): array => $op['node'], ( new Renderer( $resolver ) )->render( $template, new Context() ) );
		self::assertSame( $graph['@graph'], $rendered );
	}
}
