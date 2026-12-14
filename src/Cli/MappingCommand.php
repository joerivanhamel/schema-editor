<?php
/**
 * WP-CLI: the site's mapping and blueprint pack (wp schema-editor mapping …, wp schema-editor blueprints …).
 *
 * @package SchemaEditor
 */

declare(strict_types=1);

namespace JoeriVanhamel\SchemaEditor\Cli;

use InvalidArgumentException;
use JoeriVanhamel\SchemaEditor\Blueprint\PackStore;
use JoeriVanhamel\SchemaEditor\Blueprint\Slots;
use JoeriVanhamel\SchemaEditor\Mapping\Advice;
use JoeriVanhamel\SchemaEditor\Mapping\Defaults;
use JoeriVanhamel\SchemaEditor\Mapping\Mapping;
use JoeriVanhamel\SchemaEditor\Mapping\MappingCompiler;
use JoeriVanhamel\SchemaEditor\Mapping\MappingStore;
use JoeriVanhamel\SchemaEditor\Mapping\OwnCopy;
use JoeriVanhamel\SchemaEditor\Mapping\SourceCatalogue;
use JoeriVanhamel\SchemaEditor\Mapping\SourceFacts;
use JoeriVanhamel\SchemaEditor\Template\Repository;
use WP_CLI;

/**
 * Set up and check how this site's database fills the guide's blueprints.
 */
final class MappingCommand {

	public function __construct(
		private readonly MappingStore $mappings,
		private readonly PackStore $packs,
		private readonly Repository $repository
	) {
	}

	/**
	 * Print the mapping as JSON, or write it to a file.
	 *
	 * ## OPTIONS
	 *
	 * [--file=<file>]
	 * : Write to this file instead of stdout.
	 *
	 * @param array<int,string>    $args       Positional arguments.
	 * @param array<string,string> $assoc_args Named arguments.
	 */
	public function export( array $args, array $assoc_args ): void {
		$json = MappingStore::encode( $this->mappings->get() );
		if ( ! empty( $assoc_args['file'] ) ) {
			file_put_contents( (string) $assoc_args['file'], $json . "\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- CLI.
			WP_CLI::success( 'Written to ' . $assoc_args['file'] );
			return;
		}
		WP_CLI::line( $json );
	}

	/**
	 * Replace the mapping with the one in a JSON file. The file is checked first; warnings are shown, not enforced.
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : Mapping JSON.
	 *
	 * @param array<int,string> $args Positional arguments.
	 */
	public function import( array $args ): void {
		$mapping = $this->read( (string) ( $args[0] ?? '' ) );
		$this->report( $mapping );
		$this->mappings->save( $mapping );
		WP_CLI::success( sprintf( 'Mapping saved: %d page type(s).', count( $mapping->pageTypes ) ) );
	}

	/**
	 * Check a mapping file, or the saved mapping, without saving anything.
	 *
	 * ## OPTIONS
	 *
	 * [<file>]
	 * : Mapping JSON. Without it, the saved mapping is checked.
	 *
	 * @param array<int,string> $args Positional arguments.
	 */
	public function validate( array $args ): void {
		if ( isset( $args[0] ) ) {
			$mapping = $this->read( (string) $args[0] );
		} else {
			if ( '' !== $this->mappings->error() ) {
				WP_CLI::error( $this->mappings->error() );
			}
			$mapping = $this->mappings->get();
		}
		$failed = $this->report( $mapping );
		if ( $failed ) {
			WP_CLI::error( sprintf( '%d page type(s) cannot be built.', $failed ) );
		}
		WP_CLI::success( 'The mapping is valid.' );
	}

	/**
	 * List every slot of a blueprint, with the guide's example value, its Pick and what fills it on this site.
	 *
	 * ## OPTIONS
	 *
	 * <blueprint>
	 * : Blueprint id, e.g. professional-services/service-page.
	 *
	 * [--page-type=<id>]
	 * : Show what this page type maps each slot to.
	 *
	 * [--format=<format>]
	 * : table, json or csv. Default table.
	 *
	 * @param array<int,string>    $args       Positional arguments.
	 * @param array<string,string> $assoc_args Named arguments.
	 */
	public function slots( array $args, array $assoc_args ): void {
		$pack      = $this->packs->get();
		$blueprint = $pack->blueprint( (string) ( $args[0] ?? '' ) );
		if ( null === $blueprint ) {
			WP_CLI::error( 'No such blueprint. See: wp schema-editor blueprints list' );
		}
		$mapping   = $this->mappings->get();
		$page_type = isset( $assoc_args['page-type'] ) ? $mapping->pageType( (string) $assoc_args['page-type'] ) : null;
		$defaults  = Defaults::bundled();
		$rows      = [];
		foreach ( Slots::of( $blueprint, $pack->picks() ) as $row ) {
			$source = $page_type['slots'][ $row['path'] ] ?? $mapping->siteSlots[ $row['path'] ] ?? $defaults->paths[ $row['path'] ] ?? null;
			$rows[] = [
				'slot'    => $row['path'],
				'kind'    => $row['kind'],
				'pick'    => $row['pick'],
				'example' => self::short( $row['example'] ),
				'source'  => null === $source ? '' : self::short( $source ),
			];
		}
		WP_CLI\Utils\format_items( (string) ( $assoc_args['format'] ?? 'table' ), $rows, [ 'slot', 'kind', 'pick', 'example', 'source' ] );
	}

	/**
	 * List every source this site offers for a slot: page and author values, terms, ACF fields, meta keys,
	 * WooCommerce and Rank Math values.
	 *
	 * ## OPTIONS
	 *
	 * [--post-type=<post-type>]
	 * : Only what this post type has (its taxonomies, field groups and meta keys).
	 *
	 * [--format=<format>]
	 * : table, json or csv. Default table.
	 *
	 * @param array<int,string>    $args       Positional arguments.
	 * @param array<string,string> $assoc_args Named arguments.
	 */
	public function sources( array $args, array $assoc_args ): void {
		$rows = [];
		foreach ( SourceCatalogue::build( SourceFacts::gather( (string) ( $assoc_args['post-type'] ?? '' ) ) ) as $group ) {
			foreach ( $group['sources'] as $source ) {
				$rows[] = [
					'group'      => $group['group'],
					'expression' => $source['expression'],
					'label'      => $source['label'],
				];
			}
		}
		WP_CLI\Utils\format_items( (string) ( $assoc_args['format'] ?? 'table' ), $rows, [ 'group', 'expression', 'label' ] );
	}

	/**
	 * Turn a page type into an ordinary template that no longer follows the guide, and take it out of the mapping.
	 *
	 * ## OPTIONS
	 *
	 * <page-type>
	 * : Page type id.
	 *
	 * @param array<int,string> $args Positional arguments.
	 */
	public function own( array $args ): void {
		$id = (string) ( $args[0] ?? '' );
		try {
			$made = ( new OwnCopy( $this->mappings, $this->packs, $this->repository ) )->make( $id );
		} catch ( InvalidArgumentException $e ) {
			WP_CLI::error( $e->getMessage() );
		}
		WP_CLI::success( sprintf( 'Template #%d "%s" created; page type "%s" removed from the mapping. It no longer receives guide updates.', $made['postId'], $made['name'], $id ) );
	}

	/**
	 * Show warnings and build errors; return how many page types cannot be built.
	 */
	private function report( Mapping $mapping ): int {
		$pack = $this->packs->get();
		foreach ( ( new Advice( $pack ) )->warnings( $mapping ) as $warning ) {
			WP_CLI::warning( ( '' !== $warning['pageType'] ? $warning['pageType'] : 'site' ) . ': ' . $warning['message'] );
		}
		$failed = 0;
		foreach ( ( new MappingCompiler( $pack, Defaults::bundled() ) )->compileAll( $mapping ) as $result ) {
			if ( null !== $result['error'] ) {
				++$failed;
				WP_CLI::log( sprintf( 'Cannot build "%s": %s', $result['id'], $result['error'] ) );
			}
		}
		return $failed;
	}

	private function read( string $file ): Mapping {
		if ( ! is_readable( $file ) ) {
			WP_CLI::error( 'Not found: ' . $file );
		}
		try {
			return Mapping::fromJson( (string) file_get_contents( $file ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file.
		} catch ( InvalidArgumentException $e ) {
			WP_CLI::error( $e->getMessage() );
		}
	}

	private static function short( mixed $value ): string {
		$text = is_string( $value ) ? $value : (string) wp_json_encode( $value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		return mb_strlen( $text ) > 60 ? mb_substr( $text, 0, 57 ) . '…' : $text;
	}
}
