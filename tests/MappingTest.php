<?php
/**
 * The mapping document: validation, compiling page types, and the guide's advice.
 *
 * @package SchemaEditor
 */

declare(strict_types=1);

namespace JoeriVanhamel\SchemaEditor\Tests;

use InvalidArgumentException;
use JoeriVanhamel\SchemaEditor\Blueprint\Pack;
use JoeriVanhamel\SchemaEditor\Mapping\Advice;
use JoeriVanhamel\SchemaEditor\Mapping\Defaults;
use JoeriVanhamel\SchemaEditor\Mapping\Mapping;
use JoeriVanhamel\SchemaEditor\Mapping\MappingCompiler;
use JoeriVanhamel\SchemaEditor\Render\ArrayResolver;
use JoeriVanhamel\SchemaEditor\Render\Context;
use JoeriVanhamel\SchemaEditor\Render\Renderer;
use PHPUnit\Framework\TestCase;

final class MappingTest extends TestCase {

	private const SITE = 'https://www.example.example/';

	private function pack(): Pack {
		$graph = static fn( string $page, array $main ): array => [
			'@context' => 'https://schema.org',
			'@graph'   => [
				[ '@type' => 'Organization', '@id' => self::SITE . '#organization', 'name' => 'Example Ltd', 'url' => self::SITE, 'review' => [ '@type' => 'Review', 'name' => 'x' ] ],
				[ '@type' => 'WebSite', '@id' => self::SITE . '#website', 'url' => self::SITE, 'name' => 'Example', 'publisher' => [ '@id' => self::SITE . '#organization' ] ],
				[ '@type' => 'WebPage', '@id' => $page . '#webpage', 'url' => $page, 'name' => 'Page', 'isPartOf' => [ '@id' => self::SITE . '#website' ] ],
				$main,
			],
		];
		return Pack::fromArray(
			[
				'format'    => 1,
				'source'    => [ 'commit' => 'abc' ],
				'siteTypes' => [
					[
						'id'         => 'professional-services',
						'title'      => 'Professional services',
						'blueprints' => [
							[
								'id'    => 'professional-services/service-page',
								'title' => 'Service page',
								'graph' => $graph( self::SITE . 'services/tax/', [ '@type' => 'Service', '@id' => self::SITE . 'services/tax/#service', 'name' => 'Tax', 'areaServed' => 'UK' ] ),
							],
						],
					],
				],
				'picks'     => [
					'Organization' => [ 'name' => 'Core', 'review' => 'Never' ],
					'Service'      => [ 'name' => 'Core', 'aggregateRating' => 'Never', 'areaServed' => 'Sign-off' ],
				],
			]
		);
	}

	/**
	 * @param array<string,mixed> $page_type Page type overrides.
	 * @param array<string,mixed> $site      Site part.
	 */
	private function mapping( array $page_type = [], array $site = [] ): Mapping {
		return Mapping::fromArray(
			[
				'siteType'  => 'professional-services',
				'site'      => $site,
				'pageTypes' => [
					$page_type + [
						'id'        => 'services',
						'label'     => 'Service pages',
						'blueprint' => 'professional-services/service-page',
						'targets'   => [ [ 'type' => 'post_type', 'value' => 'service' ] ],
					],
				],
			]
		);
	}

	private function defaults(): Defaults {
		return Defaults::bundled();
	}

	/**
	 * @return array<string,array<string,mixed>>
	 */
	private function render( Mapping $mapping, array $data ): array {
		$result = ( new MappingCompiler( $this->pack(), $this->defaults() ) )->compileAll( $mapping )[0];
		self::assertNull( $result['error'] );
		$out = [];
		foreach ( ( new Renderer( new ArrayResolver( $data ) ) )->render( $result['template'], new Context( $data['post'] ?? null ) ) as $op ) {
			$out[ $op['key'] ] = $op['node'];
		}
		return $out;
	}

	/**
	 * @return array<string,mixed>
	 */
	private function data(): array {
		return [
			'site'   => [ 'url' => 'https://site.test/', 'name' => 'Site Test', 'language' => 'en-GB' ],
			'page'   => [ 'url' => 'https://site.test/tax/', 'title' => 'Tax returns | Site Test', 'description' => 'We do tax.' ],
			'post'   => [ 'title' => 'Tax returns', 'date' => '2026-01-01T09:00:00+00:00' ],
			'option' => [ 'company' => 'Site Test Ltd', 'area' => 'Hertfordshire' ],
		];
	}

	public function testDefaultsAloneGiveTheGuideShapeWithTheSitesValues(): void {
		$graph = $this->render( $this->mapping(), $this->data() );
		self::assertSame( [ 'organization', 'website', 'webpage', 'service' ], array_keys( $graph ) );
		self::assertSame( 'https://site.test/#organization', $graph['organization']['@id'] );
		self::assertSame( 'Site Test', $graph['organization']['name'] );
		self::assertArrayNotHasKey( 'review', $graph['organization'], 'nothing fills it, so it is left out' );
		self::assertSame( 'https://site.test/tax/#webpage', $graph['webpage']['@id'] );
		self::assertSame( 'Tax returns | Site Test', $graph['webpage']['name'] );
		self::assertSame( 'https://site.test/tax/#service', $graph['service']['@id'] );
		self::assertSame( 'Tax returns', $graph['service']['name'] );
		self::assertArrayNotHasKey( 'areaServed', $graph['service'] );
	}

	public function testPageSlotsBeatSiteSlotsBeatDefaults(): void {
		$mapping = $this->mapping( [ 'slots' => [ 'organization.name' => "'Page wins'" ] ], [ 'slots' => [ 'organization.name' => 'option.company', 'service.areaServed' => 'option.area' ] ] );
		$graph   = $this->render( $mapping, $this->data() );
		self::assertSame( 'Page wins', $graph['organization']['name'] );
		self::assertSame( 'Hertfordshire', $graph['service']['areaServed'] );
		$mapping = $this->mapping( [], [ 'slots' => [ 'organization.name' => 'option.company' ] ] );
		self::assertSame( 'Site Test Ltd', $this->render( $mapping, $this->data() )['organization']['name'] );
	}

	public function testChangesRemoveSetAndAdd(): void {
		$mapping = $this->mapping(
			[
				'changes' => [
					'remove' => [ 'website' ],
					'set'    => [ 'service.@type' => 'FinancialService', 'service.slogan' => '{{ option.area }} tax' ],
					'add'    => [ [ '@type' => 'Thing', '@id' => '{{page.url}}#thing', 'name' => '{{ post.title }}' ] ],
				],
			],
			[ 'changes' => [ 'set' => [ 'organization.email' => 'hello@site.test', 'nosuch.x' => 'skipped site-wide' ] ] ]
		);
		$graph   = $this->render( $mapping, $this->data() );
		self::assertArrayNotHasKey( 'website', $graph );
		self::assertSame( 'FinancialService', $graph['service']['@type'] );
		self::assertSame( 'Hertfordshire tax', $graph['service']['slogan'] );
		self::assertSame( 'Tax returns', $graph['thing']['name'] );
		self::assertSame( 'hello@site.test', $graph['organization']['email'] );
	}

	public function testAPageTypeThatCannotBeBuiltSaysWhy(): void {
		$results = ( new MappingCompiler( $this->pack(), $this->defaults() ) )->compileAll( $this->mapping( [ 'blueprint' => 'nope/none' ] ) );
		self::assertNull( $results[0]['template'] );
		self::assertStringContainsString( 'not in the loaded blueprint pack', (string) $results[0]['error'] );
		$results = ( new MappingCompiler( $this->pack(), $this->defaults() ) )->compileAll( $this->mapping( [ 'changes' => [ 'set' => [ 'nosuch.name' => 'x' ] ] ] ) );
		self::assertStringContainsString( 'no node "nosuch"', (string) $results[0]['error'] );
	}

	public function testTheTemplateRunsStandaloneWithThePageTypesTargets(): void {
		$template = ( new MappingCompiler( $this->pack(), $this->defaults() ) )->compileAll( $this->mapping() )[0]['template'];
		self::assertSame( 'Blueprint: Service pages', $template->name );
		self::assertSame( 'standalone', $template->output );
		self::assertSame( [ [ 'type' => 'post_type', 'value' => 'service' ] ], $template->targets );
		self::assertSame( 1, $template->priority );
	}

	public function testValidationSaysWhereTheProblemIs(): void {
		$cases = [
			'id'        => [ [ 'pageTypes' => [ [ 'id' => 'Bad Id', 'blueprint' => 'x' ] ] ], 'lower-case letters' ],
			'blueprint' => [ [ 'pageTypes' => [ [ 'id' => 'a' ] ] ], 'needs a "blueprint"' ],
			'target'    => [ [ 'pageTypes' => [ [ 'id' => 'a', 'blueprint' => 'x', 'targets' => [ [ 'type' => 'nope' ] ] ] ] ], 'unknown type "nope"' ],
			'duplicate' => [ [ 'pageTypes' => [ [ 'id' => 'a', 'blueprint' => 'x' ], [ 'id' => 'a', 'blueprint' => 'y' ] ] ], 'Two page types' ],
			'source'    => [ [ 'pageTypes' => [ [ 'id' => 'a', 'blueprint' => 'x', 'slots' => [ 's.x' => 5 ] ] ] ], 'slot "s.x"' ],
			'each'      => [ [ 'site' => [ 'slots' => [ 'a.b' => [ 'each' => 'x', 'slots' => [ 'c' => [ 1 ] ] ] ] ] ], 'slot "a.b"' ],
			'changes'   => [ [ 'pageTypes' => [ [ 'id' => 'a', 'blueprint' => 'x', 'changes' => [ 'delete' => [] ] ] ] ], 'not "delete"' ],
			'remove'    => [ [ 'pageTypes' => [ [ 'id' => 'a', 'blueprint' => 'x', 'changes' => [ 'remove' => 'organization' ] ] ] ], 'list of paths' ],
			'format'    => [ [ 'format' => 2 ], 'Unknown mapping format' ],
		];
		foreach ( $cases as $name => [ $document, $message ] ) {
			try {
				Mapping::fromArray( $document );
				self::fail( "$name: accepted" );
			} catch ( InvalidArgumentException $e ) {
				self::assertStringContainsString( $message, $e->getMessage(), $name );
			}
		}
	}

	public function testTheDocumentRoundTrips(): void {
		$mapping = $this->mapping( [ 'slots' => [ 'service.name' => 'post.title' ] ], [ 'slots' => [ 'organization.name' => 'option.company' ] ] );
		$again   = Mapping::fromJson( (string) json_encode( $mapping->toArray() ) );
		self::assertEquals( $mapping, $again );
		self::assertNull( $again->without( 'services' )->pageType( 'services' ) );
	}

	public function testAdviceWarnsButNeverBlocks(): void {
		$mapping  = $this->mapping(
			[
				'slots'   => [ 'organization.review' => "'5 stars'", 'service.areaServed' => 'option.area', 'service.nosuch' => 'x', 'service.name' => false ],
				'changes' => [
					'set' => [ 'service.aggregateRating' => [ '@type' => 'AggregateRating' ], 'service.@id' => 'https://elsewhere.test/#s' ],
					'add' => [ [ '@type' => 'Thing', 'name' => 'x' ] ],
				],
			],
			[ 'slots' => [ 'nosuch.thing' => 'x' ] ]
		);
		$codes    = array_column( ( new Advice( $this->pack() ) )->warnings( $mapping ), 'code' );
		$expected = [ 'pick-never', 'pick-signoff', 'unknown-slot', 'pick-never', 'id-pattern', 'added-no-id', 'unknown-slot' ];
		self::assertSame( $expected, $codes );
		// Still builds: advice is not a lock.
		self::assertNull( ( new MappingCompiler( $this->pack(), $this->defaults() ) )->compileAll( $mapping )[0]['error'] );
	}

	public function testAdviceOnAMissingBlueprintOrTargets(): void {
		$codes = array_column( ( new Advice( $this->pack() ) )->warnings( $this->mapping( [ 'blueprint' => 'gone/x' ] ) ), 'code' );
		self::assertSame( [ 'unknown-blueprint' ], $codes );
		$codes = array_column( ( new Advice( $this->pack() ) )->warnings( $this->mapping( [ 'targets' => [] ] ) ), 'code' );
		self::assertSame( [ 'no-targets' ], $codes );
	}

	public function testThePackRejectsWhatIsNotAPack(): void {
		$this->expectException( InvalidArgumentException::class );
		Pack::fromArray( [ 'format' => 1, 'siteTypes' => [ [ 'id' => 'x', 'blueprints' => [ [ 'id' => 'x/y' ] ] ] ] ] );
	}

	public function testTheScreensEditsKeepTheDocumentValid(): void {
		$mapping = Mapping::empty()->withSiteType( 'professional-services' );
		$id      = $mapping->newId( 'Service pages!' );
		self::assertSame( 'service-pages', $id );
		$mapping = $mapping->withPageType( [ 'id' => $id, 'label' => 'Service pages', 'blueprint' => 'professional-services/service-page', 'targets' => [ [ 'type' => 'post_type', 'value' => 'service' ] ] ] );
		$mapping = $mapping->withPageType( [ 'id' => 'blog', 'blueprint' => 'professional-services/blog-post', 'targets' => [ [ 'type' => 'post_type', 'value' => 'post' ] ] ] );
		self::assertSame( 'service-pages-2', $mapping->newId( 'Service pages' ), 'a new id never takes an existing one' );
		self::assertSame( [ 'service-pages', 'blog' ], array_column( $mapping->pageTypes, 'id' ) );
		$mapping = $mapping->moved( 'blog', -1 );
		self::assertSame( [ 'blog', 'service-pages' ], array_column( $mapping->pageTypes, 'id' ) );
		self::assertSame( [ 'blog', 'service-pages' ], array_column( $mapping->moved( 'blog', -1 )->pageTypes, 'id' ), 'the first stays first' );
		$mapping = $mapping->withPageType( [ 'id' => 'blog', 'label' => 'Blog', 'blueprint' => 'professional-services/blog-post', 'enabled' => false, 'targets' => [ [ 'type' => 'post_type', 'value' => 'post' ] ] ] );
		self::assertCount( 2, $mapping->pageTypes, 'saving an existing id replaces it' );
		self::assertFalse( $mapping->pageType( 'blog' )['enabled'] );
		$mapping = $mapping->withSite( [ 'organization.telephone' => 'option.phone' ], [ 'remove' => [ 'organization.review' ] ] );
		self::assertSame( 'option.phone', $mapping->siteSlots['organization.telephone'] );
		$again = Mapping::fromJson( (string) json_encode( $mapping->toArray() ) );
		self::assertEquals( $mapping, $again, 'what the screen saves imports back unchanged' );
		$this->expectException( InvalidArgumentException::class );
		$mapping->withPageType( [ 'id' => 'Bad Id', 'blueprint' => 'x/y' ] );
	}
}
