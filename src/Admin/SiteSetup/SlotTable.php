<?php
/**
 * The rows of the Site setup slot table: every part of a blueprint with its Pick, example, default and choice.
 *
 * @package SchemaEditor
 */

declare(strict_types=1);

namespace JoeriVanhamel\SchemaEditor\Admin\SiteSetup;

use JoeriVanhamel\SchemaEditor\Blueprint\IdRewriter;
use JoeriVanhamel\SchemaEditor\Blueprint\Slots;
use JoeriVanhamel\SchemaEditor\Blueprint\SlotPath;
use JoeriVanhamel\SchemaEditor\Blueprint\SourceTable;
use JoeriVanhamel\SchemaEditor\Mapping\Defaults;

/**
 * Pure. The page type view shows every slot of its blueprint; the site-wide view only the slots of nodes that are
 * the same on every page (the Organisation, the WebSite), taken from the site type's home blueprint.
 */
final class SlotTable {

	/**
	 * @param array<string,mixed>                $blueprint  Guide document.
	 * @param array<string,array<string,string>> $picks      Type => property => pick.
	 * @param array<string,mixed>                $slots      The sources chosen in this view.
	 * @param array<string,mixed>                $inherited  Sources that apply from elsewhere (site-wide, in a page type).
	 * @param array<int,string>                  $removed    Paths removed in this view.
	 * @return array<int,array<string,mixed>>
	 */
	public static function rows( array $blueprint, array $picks, array $slots, array $inherited, Defaults $defaults, array $removed, bool $site_only = false ): array {
		$nodes    = is_array( $blueprint['@graph'] ?? null ) ? $blueprint['@graph'] : $blueprint;
		$keep     = $site_only ? self::siteNodeNames( $nodes ) : null;
		$fallback = new SourceTable( [], [], $defaults->paths, $defaults->types );
		$out      = [];
		foreach ( Slots::of( $blueprint, $picks ) as $row ) {
			$segments = SlotPath::split( $row['path'] );
			if ( null !== $keep && ! in_array( $segments[0] ?? '', $keep, true ) ) {
				continue;
			}
			$out[] = [
				'path'      => $row['path'],
				'kind'      => $row['kind'],
				'pick'      => $row['pick'],
				'property'  => $row['property'],
				'types'     => $row['types'],
				'depth'     => count( $segments ) - 1,
				'example'   => self::text( $row['example'] ),
				'default'   => self::text( $fallback->lookup( $row['path'], $row['types'], $row['property'], $row['example'], false ) ),
				'inherited' => array_key_exists( $row['path'], $inherited ) ? self::text( $inherited[ $row['path'] ] ) : '',
				'field'     => FormReader::field( $slots[ $row['path'] ] ?? null ),
				'stored'    => array_key_exists( $row['path'], $slots ) ? (string) json_encode( $slots[ $row['path'] ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) : '',
				'removed'   => self::isRemoved( $row['path'], $removed ),
				'raw'       => $row['example'],
			];
		}
		return $out;
	}

	/**
	 * The site type's home blueprint id, else its first; "" when the site type has none.
	 *
	 * @param array<int,array{id:string,title:string,blueprints:array<int,array{id:string,title:string}>}> $site_types Pack site types.
	 */
	public static function homeBlueprint( array $site_types, string $site_type ): string {
		foreach ( $site_types as $candidate ) {
			if ( $candidate['id'] !== $site_type ) {
				continue;
			}
			foreach ( $candidate['blueprints'] as $blueprint ) {
				if ( str_ends_with( $blueprint['id'], '/home' ) ) {
					return $blueprint['id'];
				}
			}
			return $candidate['blueprints'][0]['id'] ?? '';
		}
		return '';
	}

	/**
	 * Whether a path, or an object or list holding it, is removed ("organization.address" removes its parts).
	 *
	 * @param array<int,string> $removed Removed paths.
	 */
	public static function isRemoved( string $path, array $removed ): bool {
		foreach ( $removed as $gone ) {
			if ( $path === $gone || str_starts_with( $path, $gone . '.' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Names of the nodes whose @id is the site's (the same on every page).
	 *
	 * @param array<int,mixed> $nodes Blueprint nodes.
	 * @return array<int,string>
	 */
	private static function siteNodeNames( array $nodes ): array {
		$rewriter = IdRewriter::fromGraph( $nodes );
		$names    = SlotPath::nodeNames( $nodes );
		$out      = [];
		foreach ( $nodes as $index => $node ) {
			$id = is_array( $node ) ? $rewriter->rewrite( $node['@id'] ?? null ) : null;
			if ( is_string( $id ) && str_starts_with( $id, '{{site.url}}' ) && isset( $names[ $index ] ) ) {
				$out[] = $names[ $index ];
			}
		}
		return $out;
	}

	/**
	 * A source or example as one line of text for the table.
	 */
	private static function text( mixed $value ): string {
		if ( null === $value ) {
			return '';
		}
		if ( false === $value ) {
			return 'off';
		}
		if ( is_string( $value ) ) {
			return $value;
		}
		if ( is_scalar( $value ) ) {
			return var_export( $value, true ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export -- true, false and numbers as written in JSON.
		}
		return (string) json_encode( $value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	}
}
