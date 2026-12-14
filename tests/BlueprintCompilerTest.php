<?php
/**
 * Blueprint compiler: slot naming, @id rewriting, sources, lists and the slot list.
 *
 * @package SchemaEditor
 */

declare(strict_types=1);

namespace JoeriVanhamel\SchemaEditor\Tests;

use JoeriVanhamel\SchemaEditor\Blueprint\Compiler;
use JoeriVanhamel\SchemaEditor\Blueprint\IdRewriter;
use JoeriVanhamel\SchemaEditor\Blueprint\Slots;
use JoeriVanhamel\SchemaEditor\Blueprint\SourceTable;
use JoeriVanhamel\SchemaEditor\Render\ArrayResolver;
use JoeriVanhamel\SchemaEditor\Render\Context;
use JoeriVanhamel\SchemaEditor\Render\Renderer;
use JoeriVanhamel\SchemaEditor\Template\Template;
use PHPUnit\Framework\TestCase;

final class BlueprintCompilerTest extends TestCase {

	private const SITE = 'https://www.example.example/';
	private const PAGE = 'https://www.example.example/services/tax/';

	/**
	 * A small service-page blueprint in the guide's shape.
	 *
	 * @return array<string,mixed>
	 */
	private function blueprint(): array {
		return [
			'@context' => 'https://schema.org',
			'@graph'   => [
				[
					'@type' => 'AccountingService',
					'@id'   => self::SITE . '#organization',
					'name'  => 'Example Accountants',
					'url'   => self::SITE,
					'logo'  => [
						'@type' => 'ImageObject',
						'@id'   => self::SITE . '#logo',
						'url'   => self::SITE . 'logo.png',
					],
				],
				[
					'@type'     => 'WebSite',
					'@id'       => self::SITE . '#website',
					'url'       => self::SITE,
					'publisher' => [ '@id' => self::SITE . '#organization' ],
				],
				[
					'@type'      => 'WebPage',
					'@id'        => self::PAGE . '#webpage',
					'url'        => self::PAGE,
					'name'       => 'Tax returns',
					'isPartOf'   => [ '@id' => self::SITE . '#website' ],
					'mainEntity' => [ '@id' => self::PAGE . '#service' ],
				],
				[
					'@type'    => 'Service',
					'@id'      => self::PAGE . '#service',
					'name'     => 'Tax returns',
					'provider' => [ '@id' => self::SITE . '#organization' ],
					'author'   => [
						[
							'@type' => 'Person',
							'@id'   => self::SITE . 'about/#person',
							'name'  => 'Ann Example',
						],
					],
					'offers'   => [
						[
							'@type'         => 'Offer',
							'name'          => 'Basic',
							'price'         => 150,
							'priceCurrency' => 'GBP',
						],
						[
							'@type'         => 'Offer',
							'name'          => 'Full',
							'price'         => 300,
							'priceCurrency' => 'GBP',
							'description'   => 'Everything',
						],
					],
				],
			],
		];
	}

	/**
	 * @param array<int,array<string,mixed>> $nodes Compiled nodes.
	 * @param array<string,mixed>            $data  Resolver data.
	 * @return array<string,array<string,mixed>> Rendered nodes by key.
	 */
	private function render( array $nodes, array $data ): array {
		$template = Template::fromArray( [ 'name' => 't', 'targets' => [ [ 'type' => 'all' ] ], 'nodes' => $nodes ] );
		$out      = [];
		foreach ( ( new Renderer( new ArrayResolver( $data ) ) )->render( $template, new Context( $data['post'] ?? null ) ) as $op ) {
			$out[ $op['key'] ] = $op['node'];
		}
		return $out;
	}

	public function testIdsOnTheSiteAndThePageFollowTheGuidePattern(): void {
		$ids = IdRewriter::fromGraph( $this->blueprint()['@graph'] );
		self::assertSame( self::SITE, $ids->siteUrl() );
		self::assertSame( self::PAGE, $ids->pageUrl() );
		self::assertSame( '{{site.url}}#organization', $ids->rewrite( self::SITE . '#organization' ) );
		self::assertSame( '{{page.url}}#service', $ids->rewrite( self::PAGE . '#service' ) );
		self::assertNull( $ids->rewrite( self::SITE . 'about/#person' ), 'another page needs a source' );
		self::assertNull( $ids->rewrite( self::PAGE . 'child/#service' ), 'a page below this one is another page' );
	}

	public function testOnAHomeBlueprintPageFragmentsStayOnThePage(): void {
		$ids = IdRewriter::fromGraph(
			[
				[ '@type' => 'WebSite', '@id' => self::SITE . '#website', 'url' => self::SITE ],
				[ '@type' => 'WebPage', '@id' => self::SITE . '#webpage', 'url' => self::SITE ],
			]
		);
		self::assertSame( '{{page.url}}#webpage', $ids->rewrite( self::SITE . '#webpage' ) );
		self::assertSame( '{{site.url}}#website', $ids->rewrite( self::SITE . '#website' ) );
	}

	public function testUnmappedValuesAreLeftOutAndReferencesStay(): void {
		$nodes = ( new Compiler() )->compile( $this->blueprint(), new SourceTable() );
		$keys  = array_column( $nodes, '@key' );
		self::assertSame( [], $keys, 'nothing mapped: nothing printed' );

		$nodes = ( new Compiler() )->compile( $this->blueprint(), new SourceTable( [ 'website.url' => 'site.url' ] ) );
		self::assertSame( [ 'website' ], array_column( $nodes, '@key' ) );
		self::assertSame( '{{ site.url }}', $nodes[0]['url'] );
		self::assertSame( [ '@id' => '{{site.url}}#organization' ], $nodes[0]['publisher'] );
	}

	public function testSourcesAreLayeredPageSiteDefaults(): void {
		$sources = new SourceTable(
			[ 'webpage.name' => 'acf.headline' ],
			[ 'organization.name' => 'option.company_name', 'webpage.name' => 'site.name' ],
			[ '*.url' => 'page.url' ],
			[ 'WebPage.name' => 'page.title', 'Organization.name' => 'site.name' ]
		);
		self::assertSame( 'acf.headline', $sources->lookup( 'webpage.name', [ 'WebPage' ], 'name', '', false ) );
		self::assertSame( 'option.company_name', $sources->lookup( 'organization.name', [ 'AccountingService' ], 'name', '', false ) );
		self::assertSame( 'page.url', $sources->lookup( 'webpage.url', [ 'WebPage' ], 'url', '', false ) );
		self::assertSame( 'page.title', $sources->lookup( 'other.name', [ 'WebPage' ], 'name', '', false ) );
		self::assertNull( $sources->lookup( 'other.name.0', [ 'WebPage' ], 'name', '', true ), 'type defaults skip list entries' );
		$off = new SourceTable( [ 'webpage.name' => false ], [], [], [ 'WebPage.name' => 'page.title' ] );
		self::assertFalse( $off->lookup( 'webpage.name', [ 'WebPage' ], 'name', '', false ) );
	}

	public function testSwitchedOffBeatsADefault(): void {
		$sources = new SourceTable( [ 'webpage.name' => false ], [], [], [ 'WebPage.name' => 'page.title', 'WebPage.url' => 'page.url' ] );
		$nodes   = ( new Compiler() )->compile( $this->blueprint(), $sources );
		$webpage = $nodes[ array_search( 'webpage', array_column( $nodes, '@key' ), true ) ];
		self::assertArrayNotHasKey( 'name', $webpage );
		self::assertSame( '{{ page.url }}', $webpage['url'] );
	}

	public function testRequiredPropertiesComeFromTheTypeTable(): void {
		$nodes = ( new Compiler( [ 'Service' => [ 'name' ], 'WebSite' => [ 'url' ] ] ) )->compile(
			$this->blueprint(),
			new SourceTable( [ 'service.name' => 'post.title', 'website.url' => 'site.url' ] )
		);
		self::assertSame( [ 'name', '@id' ], $nodes[ array_search( 'service', array_column( $nodes, '@key' ), true ) ]['@required'] );
		$rendered = $this->render( $nodes, [ 'site' => [ 'url' => 'https://site.test/' ], 'page' => [ 'url' => 'https://site.test/tax/' ] ] );
		self::assertArrayNotHasKey( 'service', $rendered, 'no title: the service node is dropped' );
		self::assertArrayHasKey( 'website', $rendered );
	}

	public function testAListCanBeMappedEntryByEntryOrWithEach(): void {
		$by_entry = ( new Compiler() )->compile(
			$this->blueprint(),
			new SourceTable( [ 'service.name' => 'post.title', 'service.offers.1.price' => 'acf.full_price', 'service.offers.1.priceCurrency' => [ 'fixed' => 'GBP' ] ] )
		);
		$service  = $by_entry[ array_search( 'service', array_column( $by_entry, '@key' ), true ) ];
		self::assertCount( 1, $service['offers'], 'the unmapped first offer is left out' );
		self::assertSame( '{{ acf.full_price | number }}', $service['offers'][0]['price'] );

		$each    = ( new Compiler() )->compile(
			$this->blueprint(),
			new SourceTable(
				[
					'service.name'   => 'post.title',
					'service.offers' => [
						'each'  => 'acf.packages',
						'slots' => [
							'name'          => 'item.title',
							'price'         => 'item.price',
							'priceCurrency' => [ 'fixed' => 'GBP' ],
						],
					],
				]
			)
		);
		$service = $each[ array_search( 'service', array_column( $each, '@key' ), true ) ];
		self::assertSame( 'acf.packages', $service['offers']['@each'] );
		self::assertSame( 'Offer', $service['offers']['@type'] );
		self::assertArrayNotHasKey( 'description', $service['offers'], 'an entry slot with no source is left out' );

		$rendered = $this->render(
			$each,
			[
				'site' => [ 'url' => 'https://site.test/' ],
				'page' => [ 'url' => 'https://site.test/tax/' ],
				'post' => [ 'title' => 'Tax' ],
				'acf'  => [
					'packages' => [
						[ 'title' => 'A', 'price' => 10 ],
						[ 'title' => 'B', 'price' => 20 ],
					],
				],
			]
		);
		self::assertSame(
			[
				[ '@type' => 'Offer', 'name' => 'A', 'price' => 10, 'priceCurrency' => 'GBP' ],
				[ '@type' => 'Offer', 'name' => 'B', 'price' => 20, 'priceCurrency' => 'GBP' ],
			],
			$rendered['service']['offers']
		);
		self::assertSame( 'https://site.test/tax/#service', $rendered['service']['@id'] );
	}

	public function testAnotherPagesIdIsASlotAndTemplateTextIsUsedAsGiven(): void {
		$nodes   = ( new Compiler() )->compile(
			$this->blueprint(),
			new SourceTable( [ 'service.name' => 'post.title', 'service.author.0.name' => 'post.author.name', 'service.author.0.@id' => '{{post.author.url}}#person' ] )
		);
		$service = $nodes[ array_search( 'service', array_column( $nodes, '@key' ), true ) ];
		self::assertSame( '{{post.author.url}}#person', $service['author'][0]['@id'] );
		self::assertSame( '{{ post.author.name }}', $service['author'][0]['name'] );
	}

	public function testAnObjectWithOnlyReferencesIsLeftOut(): void {
		$nodes = ( new Compiler() )->compile( $this->blueprint(), new SourceTable( [ 'service.name' => 'post.title' ] ) );
		self::assertSame( [ 'service' ], array_column( $nodes, '@key' ), 'website and webpage hold only links once nothing is mapped' );
		self::assertSame( [ '@id' => '{{site.url}}#organization' ], $nodes[0]['provider'] );
	}

	public function testSlotListNamesKindsAndPicks(): void {
		$rows  = Slots::of( $this->blueprint(), [ 'Offer' => [ 'price' => 'Core' ], 'Organization' => [ 'name' => 'Core' ], 'AccountingService' => [ 'name' => 'Core' ] ] );
		$paths = array_column( $rows, 'kind', 'path' );
		self::assertSame( 'value', $paths['organization.name'] );
		self::assertSame( 'value', $paths['organization.logo.url'] );
		self::assertArrayNotHasKey( 'organization.logo.@id', $paths, 'an @id on the site is structure, not a slot' );
		self::assertArrayNotHasKey( 'website.publisher.@id', $paths );
		self::assertSame( 'list', $paths['service.offers'] );
		self::assertSame( 'value', $paths['service.offers.1.description'] );
		self::assertSame( 'id', $paths['service.author.0.@id'] );
		$by_path = array_column( $rows, null, 'path' );
		self::assertSame( 'Core', $by_path['service.offers.0.price']['pick'] );
		self::assertSame( 'Core', $by_path['organization.name']['pick'] );
		self::assertSame( 150, $by_path['service.offers.0.price']['example'] );
	}

	public function testAPartWhoseExampleIsANumberPrintsANumberFromText(): void {
		$blueprint = [
			'@graph' => [
				[
					'@type'  => 'Service',
					'@id'    => self::PAGE . '#service',
					'offers' => [ '@type' => 'Offer', 'price' => 450, 'priceCurrency' => 'GBP' ],
				],
			],
		];
		$nodes = ( new Compiler() )->compile( $blueprint, new SourceTable( [ 'service.offers.price' => 'acf.price || meta.price | int', 'service.offers.priceCurrency' => 'acf.currency' ] ) );
		self::assertSame( '{{ acf.price | number || meta.price | int }}', $nodes[0]['offers']['price'] );
		self::assertSame( '{{ acf.currency }}', $nodes[0]['offers']['priceCurrency'], 'text examples are left alone' );

		$compiled = $nodes[0]['offers']['price'];
		$render   = static function ( mixed $price ) use ( $compiled ): mixed {
			$node = [ '@type' => 'Offer', '@id' => 'https://www.example.example/#offer', 'price' => $compiled ];
			$out  = ( new Renderer( new ArrayResolver( [ 'acf' => [ 'price' => $price ] ] ) ) )->render( Template::fromArray( [ 'name' => 't', 'targets' => [ [ 'type' => 'all' ] ], 'nodes' => [ $node ] ] ), new Context( null ) );
			return $out[0]['node']['price'] ?? null;
		};
		self::assertSame( 450, $render( '450' ), 'ACF gives a number field as text' );
		self::assertSame( 12.5, $render( '12.50' ) );
		self::assertNull( $render( 'from 450' ), 'text that is not a number is left out' );
	}
}
