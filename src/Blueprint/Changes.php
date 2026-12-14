<?php
/**
 * A site's own changes on top of a compiled blueprint: remove anything, set anything, add new nodes.
 *
 * @package SchemaEditor
 */

declare(strict_types=1);

namespace JoeriVanhamel\SchemaEditor\Blueprint;

use InvalidArgumentException;

/**
 * Changes are kept apart from the blueprint, so a newer guide still reaches the site and the screen can show
 * what this site does differently. Shape (every part optional), applied in this order:
 *
 *   {
 *     "remove": [ "organization.founder", "image", "organization.identifier.1" ],
 *     "set":    { "service.@type": "FinancialService", "service.areaServed": "{{ option.area }}" },
 *     "add":    [ { "@type": "VideoObject", "@id": "{{page.url}}#video", "name": "{{ acf.video_title }}" } ]
 *   }
 *
 * Paths start with a node name and follow properties and list positions (SlotPath). "set" adds a property or
 * replaces one, at any depth, creating objects on the way; its values are template syntax, so placeholders,
 * "@if" and "@each" work as in any template. "add" appends whole nodes in template syntax; a node's name is its
 * "@key", else its @id fragment. Nothing here judges whether a change is wise: that is Advice's job.
 */
final class Changes {

	/**
	 * @param array<int,array<string,mixed>> $nodes   Compiled template nodes.
	 * @param array<string,mixed>            $changes The changes.
	 * @param bool                           $sitewide Site-wide changes: a "set" on a node this page type does not
	 *                                                have is skipped (a site sets "service.x" once; the home page
	 *                                                has no service).
	 * @param array<int,string>              $known    Node names the blueprint has: a "set" on one of them that
	 *                                                compiled away is skipped too.
	 * @return array<int,array<string,mixed>>
	 *
	 * @throws InvalidArgumentException When a path names a node that does not exist or runs through a value.
	 */
	public static function apply( array $nodes, array $changes, bool $sitewide = false, array $known = [] ): array {
		$keyed = [];
		foreach ( $nodes as $node ) {
			$keyed[ (string) ( $node['@key'] ?? '' ) ] = $node;
		}
		foreach ( (array) ( $changes['remove'] ?? [] ) as $path ) {
			$keyed = self::remove( $keyed, (string) $path );
		}
		foreach ( (array) ( $changes['set'] ?? [] ) as $path => $value ) {
			$node = SlotPath::split( (string) $path )[0] ?? '';
			// A node the blueprint has but that compiled away (nothing in it has a source on this site) has
			// nothing to set; only a node the blueprint does not have at all is a mistake worth stopping for.
			if ( ! isset( $keyed[ $node ] ) && ( $sitewide || in_array( $node, $known, true ) ) ) {
				continue;
			}
			$keyed = self::set( $keyed, (string) $path, $value );
		}
		foreach ( (array) ( $changes['add'] ?? [] ) as $i => $node ) {
			if ( ! is_array( $node ) || array_is_list( $node ) || empty( $node['@type'] ) ) {
				throw new InvalidArgumentException( sprintf( 'Added node %d needs a "@type".', (int) $i + 1 ) );
			}
			$name = (string) ( $node['@key'] ?? '' );
			if ( '' === $name ) {
				$name = SlotPath::fragment( $node['@id'] ?? null );
			}
			if ( '' === $name ) {
				$name = 'added-' . ( (int) $i + 1 );
			}
			if ( isset( $keyed[ $name ] ) ) {
				throw new InvalidArgumentException( sprintf( 'Added node "%s" has the name of a node that is already there; use "set" to change that one, or give the new node another "@key".', $name ) );
			}
			$keyed[ $name ] = [
				'@op'  => 'add',
				'@key' => $name,
			] + $node;
		}
		return array_values( $keyed );
	}

	/**
	 * @param array<string,array<string,mixed>> $keyed Nodes by name.
	 * @return array<string,array<string,mixed>>
	 */
	private static function remove( array $keyed, string $path ): array {
		$segments = SlotPath::split( $path );
		$name     = array_shift( $segments );
		if ( null === $name || ! isset( $keyed[ $name ] ) ) {
			// Removing what is not there is harmless: a newer blueprint may have dropped it already.
			return $keyed;
		}
		if ( [] === $segments ) {
			unset( $keyed[ $name ] );
			return $keyed;
		}
		$keyed[ $name ] = self::removeIn( $keyed[ $name ], $segments );
		return $keyed;
	}

	/**
	 * @param array<int|string,mixed> $value    Object or list.
	 * @param array<int,string>       $segments Remaining path.
	 * @return array<int|string,mixed>
	 */
	private static function removeIn( array $value, array $segments ): array {
		$key  = array_shift( $segments );
		$list = array_is_list( $value );
		$slot = $list && ctype_digit( (string) $key ) ? (int) $key : (string) $key;
		if ( ! array_key_exists( $slot, $value ) ) {
			return $value;
		}
		if ( [] === $segments ) {
			unset( $value[ $slot ] );
			return $list ? array_values( $value ) : $value;
		}
		if ( is_array( $value[ $slot ] ) ) {
			$value[ $slot ] = self::removeIn( $value[ $slot ], $segments );
		}
		return $value;
	}

	/**
	 * @param array<string,array<string,mixed>> $keyed Nodes by name.
	 * @return array<string,array<string,mixed>>
	 *
	 * @throws InvalidArgumentException When the node is missing or the path runs through a plain value.
	 */
	private static function set( array $keyed, string $path, mixed $value ): array {
		$segments = SlotPath::split( $path );
		$name     = array_shift( $segments );
		if ( null === $name || [] === $segments ) {
			throw new InvalidArgumentException( sprintf( 'Set "%s": give a node and a property, e.g. "service.areaServed"; to add a whole node use "add".', $path ) );
		}
		if ( ! isset( $keyed[ $name ] ) ) {
			throw new InvalidArgumentException( sprintf( 'Set "%s": there is no node "%s" on this page type.', $path, $name ) );
		}
		$keyed[ $name ] = self::setIn( $keyed[ $name ], $segments, $value, $path );
		return $keyed;
	}

	/**
	 * @param array<int|string,mixed> $target   Object or list.
	 * @param array<int,string>       $segments Remaining path.
	 * @return array<int|string,mixed>
	 *
	 * @throws InvalidArgumentException When the path runs through a plain value.
	 */
	private static function setIn( array $target, array $segments, mixed $value, string $path ): array {
		$key  = (string) array_shift( $segments );
		$slot = array_is_list( $target ) && [] !== $target && ctype_digit( $key ) ? (int) $key : $key;
		if ( [] === $segments ) {
			$target[ $slot ] = $value;
			return $target;
		}
		$inner = $target[ $slot ] ?? [];
		if ( ! is_array( $inner ) ) {
			throw new InvalidArgumentException( sprintf( 'Set "%s": "%s" is a single value, not an object; set "%s" itself instead.', $path, $key, $key ) );
		}
		$target[ $slot ] = self::setIn( $inner, $segments, $value, $path );
		return $target;
	}
}
