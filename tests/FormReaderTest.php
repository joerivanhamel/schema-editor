<?php
/**
 * The Site setup form: what each choice stores, and how stored sources show again.
 *
 * @package SchemaEditor
 */

declare(strict_types=1);

namespace JoeriVanhamel\SchemaEditor\Tests;

use InvalidArgumentException;
use JoeriVanhamel\SchemaEditor\Admin\SiteSetup\FormReader;
use PHPUnit\Framework\TestCase;

final class FormReaderTest extends TestCase {

	public function testEachKindStoresWhatItSays(): void {
		$slots = FormReader::slots(
			[
				'organization.name'          => [ 'kind' => 'default', 'value' => 'ignored' ],
				'organization.review'        => [ 'kind' => 'off', 'value' => '' ],
				'organization.telephone'     => [ 'kind' => 'source', 'value' => ' option.phone ' ],
				'organization.foundingDate'  => [ 'kind' => 'fixed', 'value' => '2009' ],
				'product.offers.price'       => [ 'kind' => 'fixed', 'value' => '189.50' ],
				'article.isAccessibleForFree' => [ 'kind' => 'fixed', 'value' => 'false' ],
				'breadcrumb.itemListElement' => [ 'kind' => 'json', 'value' => '{"each":"page.breadcrumbs","slots":{"name":"item.name"}}' ],
				'organization.email'         => [ 'kind' => 'source', 'value' => '' ],
			],
			[
				'organization.foundingDate'   => '2009',
				'product.offers.price'        => 189,
				'article.isAccessibleForFree' => true,
			]
		);
		self::assertSame(
			[
				'organization.review'         => false,
				'organization.telephone'      => 'option.phone',
				'organization.foundingDate'   => [ 'fixed' => '2009' ],
				'product.offers.price'        => [ 'fixed' => 189.5 ],
				'article.isAccessibleForFree' => [ 'fixed' => false ],
				'breadcrumb.itemListElement'  => [
					'each'  => 'page.breadcrumbs',
					'slots' => [ 'name' => 'item.name' ],
				],
			],
			$slots
		);
	}

	public function testAPhoneNumberStaysText(): void {
		self::assertSame( [ 'organization.telephone' => [ 'fixed' => '01234 567890' ] ], FormReader::slots( [ 'organization.telephone' => [ 'kind' => 'fixed', 'value' => '01234 567890' ] ], [ 'organization.telephone' => '+44 20 7946 0000' ] ) );
	}

	public function testChangesFromTheForm(): void {
		$changes = FormReader::changes(
			[ 'organization.founder', '', 'organization.founder', 'image' ],
			[ 'service.areaServed', 'service.slogan', '', 'service.award' ],
			[ 'source', 'fixed', 'source', 'source' ],
			[ 'option.area', 'Plain words', 'ignored', '{{ acf.award }} winner' ],
			'{"@type":"Thing","@id":"{{page.url}}#thing"}'
		);
		self::assertSame( [ 'organization.founder', 'image' ], $changes['remove'] );
		self::assertSame(
			[
				'service.areaServed' => '{{ option.area }}',
				'service.slogan'     => 'Plain words',
				'service.award'      => '{{ acf.award }} winner',
			],
			$changes['set']
		);
		self::assertSame( [ [ '@type' => 'Thing', '@id' => '{{page.url}}#thing' ] ], $changes['add'] );
		self::assertSame( [], FormReader::changes( [], [], [], [], '  ' ) );
	}

	public function testStoredSourcesShowAsTheyWereChosen(): void {
		self::assertSame( [ 'default', '' ], FormReader::field( null ) );
		self::assertSame( [ 'off', '' ], FormReader::field( false ) );
		self::assertSame( [ 'source', 'acf.x' ], FormReader::field( 'acf.x' ) );
		self::assertSame( [ 'fixed', '189' ], FormReader::field( [ 'fixed' => 189 ] ) );
		self::assertSame( [ 'fixed', 'false' ], FormReader::field( [ 'fixed' => false ] ) );
		self::assertSame( 'json', FormReader::field( [ 'each' => 'x' ] )[0] );
		self::assertSame(
			[ [ 'service.areaServed', 'source', 'option.area' ], [ 'service.award', 'source', '{{ acf.award }} winner' ], [ 'service.slogan', 'fixed', 'Plain' ] ],
			FormReader::setRows( [ 'service.areaServed' => '{{ option.area }}', 'service.award' => '{{ acf.award }} winner', 'service.slogan' => 'Plain' ] )
		);
	}

	public function testBrokenJsonSaysWhere(): void {
		$this->expectException( InvalidArgumentException::class );
		$this->expectExceptionMessage( '"breadcrumb.itemListElement"' );
		FormReader::slots( [ 'breadcrumb.itemListElement' => [ 'kind' => 'json', 'value' => '{each:' ] ] );
	}

	public function testTargetRowsFromTheForm(): void {
		self::assertSame(
			[ [ 'type' => 'post_type', 'value' => 'service' ], [ 'type' => 'front_page' ] ],
			FormReader::targets( [ 'post_type', '', 'front_page' ], [ ' service ', 'ignored', '' ] )
		);
	}

	public function testSavingKeepsSourcesOfPartsTheFormDidNotShow(): void {
		self::assertSame(
			[ 'old.slot' => 'acf.old', 'service.name' => 'acf.name' ],
			FormReader::merge( [ 'old.slot' => 'acf.old', 'service.name' => 'post.title', 'service.slogan' => 'acf.s' ], [ 'service.name' => 'acf.name' ], [ 'service.name', 'service.slogan' ] )
		);
		self::assertSame( [ 'old.part', 'service.offers' ], FormReader::mergeRemoved( [ 'old.part', 'service.audience' ], [ 'service.offers' ], [ 'service.audience', 'service.offers' ] ) );
	}

	public function testAnUnchangedFieldKeepsTheStoredSourceExactly(): void {
		$slots = FormReader::slots(
			[
				'a.count'  => [ 'kind' => 'fixed', 'value' => '5', 'was' => '{"fixed":5}' ],
				'a.free'   => [ 'kind' => 'fixed', 'value' => 'false', 'was' => '{"fixed":false}' ],
				'a.empty'  => [ 'kind' => 'fixed', 'value' => '', 'was' => '{"fixed":""}' ],
				'a.edited' => [ 'kind' => 'fixed', 'value' => '6', 'was' => '{"fixed":5}' ],
				'a.reset'  => [ 'kind' => 'default', 'value' => '', 'was' => '"acf.x"' ],
			],
			[ 'a.edited' => 'text' ]
		);
		self::assertSame( [ 'a.count' => [ 'fixed' => 5 ], 'a.free' => [ 'fixed' => false ], 'a.empty' => [ 'fixed' => '' ], 'a.edited' => [ 'fixed' => '6' ] ], $slots );
	}

	public function testAFixedSetValueKeepsNumbersAndTrueFalse(): void {
		$changes = FormReader::changes( [], [ 'a.price', 'a.free', 'a.phone' ], [ 'fixed', 'fixed', 'fixed' ], [ '189', 'false', '01234 567' ], '' );
		self::assertSame( [ 'a.price' => 189, 'a.free' => false, 'a.phone' => '01234 567' ], $changes['set'] );
		self::assertSame( [ [ 'a.price', 'fixed', '189' ] ], FormReader::setRows( [ 'a.price' => 189 ] ) );
	}
}
