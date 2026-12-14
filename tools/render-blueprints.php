<?php
/**
 * Acceptance check 3: every blueprint with only the defaults mapped, rendered against a sample page, written as
 * JSON-LD files for the guide's checkers.
 *
 * Run from the plugin folder (no WordPress needed):
 *   php tools/render-blueprints.php build/blueprint-output
 *   node tools/guide-checks/tools/check-templates.mjs build/blueprint-output
 *   node tools/guide-checks/tools/check-vocabulary.mjs build/blueprint-output
 * or: npm run check-output
 *
 * @package SchemaEditor
 */

declare(strict_types=1);

use JoeriVanhamel\SchemaEditor\Blueprint\Pack;
use JoeriVanhamel\SchemaEditor\Mapping\Defaults;
use JoeriVanhamel\SchemaEditor\Mapping\Mapping;
use JoeriVanhamel\SchemaEditor\Mapping\MappingCompiler;
use JoeriVanhamel\SchemaEditor\Output\GraphMerger;
use JoeriVanhamel\SchemaEditor\Output\GraphPruner;
use JoeriVanhamel\SchemaEditor\Render\ArrayResolver;
use JoeriVanhamel\SchemaEditor\Render\Context;
use JoeriVanhamel\SchemaEditor\Render\Renderer;

require __DIR__ . '/../tests/bootstrap.php';

$out = $argv[1] ?? '';
if ( '' === $out ) {
	fwrite( STDERR, "Usage: php tools/render-blueprints.php <output folder>\n" );
	exit( 2 );
}
$pack_file = __DIR__ . '/../blueprints/guide-pack.json';
if ( ! is_readable( $pack_file ) ) {
	fwrite( STDERR, "No blueprints/guide-pack.json: run node tools/sync-guide.mjs <guide> first.\n" );
	exit( 1 );
}
$pack     = Pack::fromJson( (string) file_get_contents( $pack_file ) );
$defaults = Defaults::bundled();
if ( ! is_dir( $out ) && ! mkdir( $out, 0777, true ) ) {
	fwrite( STDERR, "Cannot create $out\n" );
	exit( 1 );
}
foreach ( glob( rtrim( $out, '/\\' ) . '/*.json' ) ?: [] as $old ) {
	unlink( $old );
}

// A sample WordPress page: what the defaults read (site, page, post, author, featured image, breadcrumbs).
$data = [
	'site'     => [
		'url'      => 'https://site.example/',
		'home_url' => 'https://site.example',
		'name'     => 'Sample Site',
		'language' => 'en-GB',
	],
	'page'     => [
		'url'         => 'https://site.example/sample/',
		'title'       => 'Sample page | Sample Site',
		'description' => 'A sample page used to check the plugin\'s output.',
		'breadcrumbs' => [
			[ 'name' => 'Home', 'url' => 'https://site.example/', 'position' => 1 ],
			[ 'name' => 'Sample page', 'url' => 'https://site.example/sample/', 'position' => 2 ],
		],
	],
	'post'     => [
		'title'             => 'Sample page',
		'date'              => '2026-10-06T08:00:00+01:00',
		'modified'          => '2026-11-24T12:00:00+00:00',
		'featured_image'    => 'https://site.example/wp-content/uploads/sample.jpg',
		// No attachment ID: the array resolver cannot measure images, so width and height are left out here and
		// checked on the real site in the Docker smoke test instead.
		'featured_image_id' => '',
		'author'            => [
			'name' => 'Sam Example',
			'url'  => 'https://site.example/author/sam/',
		],
	],
	'terms'    => [ 'category' => [ 'first' => 'Notes' ] ],
	'rankmath' => [ 'titles' => [] ],
];

$count = 0;
foreach ( $pack->siteTypes() as $site_type ) {
	foreach ( $site_type['blueprints'] as $blueprint ) {
		$mapping = Mapping::fromArray(
			[
				'pageTypes' => [
					[
						'id'        => 'sample',
						'blueprint' => $blueprint['id'],
						'targets'   => [ [ 'type' => 'all' ] ],
					],
				],
			]
		);
		$result  = ( new MappingCompiler( $pack, $defaults ) )->compileAll( $mapping )[0];
		if ( null === $result['template'] ) {
			fwrite( STDERR, "{$blueprint['id']}: {$result['error']}\n" );
			exit( 1 );
		}
		$graph = GraphMerger::apply( [], ( new Renderer( new ArrayResolver( $data ) ) )->render( $result['template'], new Context( $data['post'] ) ) );
		$graph = GraphPruner::prune( $graph );
		$json  = json_encode(
			[
				'@context' => 'https://schema.org',
				'@graph'   => array_values( $graph ),
			],
			JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP
		);
		file_put_contents( rtrim( $out, '/\\' ) . '/' . str_replace( '/', '--', $blueprint['id'] ) . '.json', $json . "\n" );
		++$count;
	}
}
echo "$count graphs written to $out\n";
