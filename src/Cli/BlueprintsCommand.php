<?php
/**
 * WP-CLI: the blueprint pack (wp schema-editor blueprints list | import | clear).
 *
 * @package SchemaEditor
 */

declare(strict_types=1);

namespace JoeriVanhamel\SchemaEditor\Cli;

use InvalidArgumentException;
use JoeriVanhamel\SchemaEditor\Blueprint\PackStore;
use WP_CLI;

/**
 * Load and inspect the guide's blueprint pack.
 */
final class BlueprintsCommand {

	public function __construct( private readonly PackStore $packs ) {
	}

	/**
	 * List the site types and blueprints in the pack in use.
	 *
	 * @subcommand list
	 */
	public function listBlueprints(): void {
		$pack = $this->packs->get();
		if ( '' !== $this->packs->error() ) {
			WP_CLI::warning( $this->packs->error() );
		}
		if ( $pack->isEmpty() ) {
			WP_CLI::error( 'No blueprint pack is loaded. Import one: wp schema-editor blueprints import guide-pack.json' );
		}
		$source = $pack->source();
		WP_CLI::log( sprintf( 'Pack: %s, guide %s (%s)', $this->packs->origin(), substr( (string) ( $source['commit'] ?? '?' ), 0, 7 ), (string) ( $source['date'] ?? '?' ) ) );
		$rows = [];
		foreach ( $pack->siteTypes() as $site_type ) {
			foreach ( $site_type['blueprints'] as $blueprint ) {
				$rows[] = [
					'blueprint' => $blueprint['id'],
					'title'     => $blueprint['title'],
					'site type' => $site_type['title'],
				];
			}
		}
		WP_CLI\Utils\format_items( 'table', $rows, [ 'blueprint', 'title', 'site type' ] );
	}

	/**
	 * Load a blueprint pack (made by tools/sync-guide.mjs) into the database.
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : The pack, e.g. guide-pack.json.
	 *
	 * @param array<int,string> $args Positional arguments.
	 */
	public function import( array $args ): void {
		$file = (string) ( $args[0] ?? '' );
		if ( ! is_readable( $file ) ) {
			WP_CLI::error( 'Not found: ' . $file );
		}
		try {
			$pack = $this->packs->import( (string) file_get_contents( $file ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
		} catch ( InvalidArgumentException $e ) {
			WP_CLI::error( $e->getMessage() );
		}
		do_action( 'schema_editor_mapping_saved' );
		WP_CLI::success( sprintf( 'Pack loaded: %d site types.', count( $pack->siteTypes() ) ) );
	}

	/**
	 * Forget the imported pack and use the one bundled with the plugin, if there is one.
	 */
	public function clear(): void {
		$this->packs->clear();
		do_action( 'schema_editor_mapping_saved' );
		WP_CLI::success( 'Imported pack removed; now using: ' . $this->packs->origin() );
	}
}
