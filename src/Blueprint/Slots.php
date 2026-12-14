<?php
/**
 * Lists every slot of a blueprint, for the Site setup screen and `wp schema-editor mapping slots`.
 *
 * @package SchemaEditor
 */

declare(strict_types=1);

namespace JoeriVanhamel\SchemaEditor\Blueprint;

/**
 * One row per value a site can map. Kinds:
 *
 *   value  a plain value ("organization.telephone")
 *   object an object ("organization.address"), mappable as a whole or property by property
 *   list   a list of objects, mappable as a whole with "each" ("breadcrumb.itemListElement"); its entries are
 *          listed too, so a fixed-length list can be mapped entry by entry
 *   id     an @id pointing at another page ("article.author.0.@id")
 *
 * Structural values (@type, an @id on the site or the page) are not slots. "pick" is the guide's Pick column
 * for the property on that type (Core, Option, Sign-off, Never), or "" when the guide does not list it.
 */
final class Slots {

	/**
	 * @param array<string,mixed>                $blueprint Guide document or node list.
	 * @param array<string,array<string,string>> $picks     Type => property => pick.
	 * @return array<int,array{path:string,kind:string,types:array<int,string>,property:string,example:mixed,pick:string}>
	 */
	public static function of( array $blueprint, array $picks = [] ): array {
		$nodes = isset( $blueprint['@graph'] ) && is_array( $blueprint['@graph'] ) ? $blueprint['@graph'] : $blueprint;
		$ids   = IdRewriter::fromGraph( $nodes );
		$rows  = [];
		foreach ( SlotPath::nodeNames( $nodes ) as $index => $name ) {
			self::object( $nodes[ $index ], $name, $ids, $picks, $rows );
		}
		return $rows;
	}

	/**
	 * @param array<string,mixed>                $object Blueprint object.
	 * @param array<string,array<string,string>> $picks  Picks.
	 * @param array<int,array<string,mixed>>     $rows   Collected rows.
	 */
	private static function object( array $object, string $path, IdRewriter $ids, array $picks, array &$rows ): void {
		$types = array_values( array_filter( (array) ( $object['@type'] ?? [] ), 'is_string' ) );
		foreach ( $object as $key => $value ) {
			$key = (string) $key;
			if ( '@type' === $key || '@context' === $key ) {
				continue;
			}
			$child = SlotPath::join( $path, $key );
			if ( '@id' === $key ) {
				if ( null === $ids->rewrite( $value ) ) {
					$rows[] = self::row( $child, 'id', $types, $key, $value, $picks );
				}
				continue;
			}
			self::value( $value, $child, $types, $key, $ids, $picks, $rows );
		}
	}

	/**
	 * @param array<int,string>                  $types Types of the holding object.
	 * @param array<string,array<string,string>> $picks Picks.
	 * @param array<int,array<string,mixed>>     $rows  Collected rows.
	 */
	private static function value( mixed $value, string $path, array $types, string $property, IdRewriter $ids, array $picks, array &$rows ): void {
		if ( ! is_array( $value ) ) {
			$rows[] = self::row( $path, 'value', $types, $property, $value, $picks );
			return;
		}
		if ( ! array_is_list( $value ) ) {
			// A bare {"@id": …} on the site or the page is structure; any other object can be mapped as a whole.
			if ( ! ( [ '@id' ] === array_keys( $value ) && null !== $ids->rewrite( $value['@id'] ) ) ) {
				$rows[] = self::row( $path, 'object', $types, $property, $value, $picks );
			}
			self::object( $value, $path, $ids, $picks, $rows );
			return;
		}
		$objects = array_filter( $value, static fn( mixed $v ): bool => is_array( $v ) && ! array_is_list( $v ) );
		if ( [] === $objects ) {
			// A list of plain values (sameAs, image) is one slot: its source gives the whole list.
			$rows[] = self::row( $path, 'value', $types, $property, $value, $picks );
			return;
		}
		$rows[] = self::row( $path, 'list', $types, $property, $value, $picks );
		foreach ( $value as $i => $entry ) {
			self::value( $entry, SlotPath::join( $path, (string) $i ), $types, $property, $ids, $picks, $rows );
		}
	}

	/**
	 * @param array<int,string>                  $types Types.
	 * @param array<string,array<string,string>> $picks Picks.
	 * @return array{path:string,kind:string,types:array<int,string>,property:string,example:mixed,pick:string}
	 */
	private static function row( string $path, string $kind, array $types, string $property, mixed $example, array $picks ): array {
		$pick = '';
		foreach ( $types as $type ) {
			if ( isset( $picks[ $type ][ $property ] ) ) {
				$pick = $picks[ $type ][ $property ];
				break;
			}
		}
		return [
			'path'     => $path,
			'kind'     => $kind,
			'types'    => $types,
			'property' => $property,
			'example'  => $example,
			'pick'     => $pick,
		];
	}
}
