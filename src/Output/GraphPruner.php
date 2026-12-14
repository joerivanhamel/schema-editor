<?php
/**
 * Removes links to nodes that are not in the graph, and nodes left with nothing but links.
 *
 * @package SchemaEditor
 */

declare(strict_types=1);

namespace JoeriVanhamel\SchemaEditor\Output;

/**
 * Templates leave out what is empty, so a node can be missing on one page (no breadcrumb on a page without a
 * trail, no image on a post without one) while another node still points at it. A bare {"@id": …} with no node of
 * that @id in the graph is a broken reference (rulebook ID-05), so it goes, and so does a top-level node that is
 * left with only its @type, its @id and references. Repeated until nothing changes, because removing one node can
 * break a reference to it. Only the plugin's own graph is pruned; Rank Math's graph is left as Rank Math built it.
 */
final class GraphPruner {

	/**
	 * @param array<string,array<string,mixed>> $graph Keyed nodes.
	 * @return array<string,array<string,mixed>>
	 */
	public static function prune( array $graph ): array {
		do {
			$before  = $graph;
			$defined = self::definitions( $graph );
			foreach ( $graph as $key => $node ) {
				$kept = self::object( $node, $defined, true );
				if ( null === $kept ) {
					unset( $graph[ $key ] );
				} else {
					$graph[ $key ] = $kept;
				}
			}
		} while ( $graph !== $before );
		return $graph;
	}

	/**
	 * Every @id the graph defines: top-level nodes and nested objects that carry more than their @id (a logo
	 * written inside the Organisation and pointed at from elsewhere is defined).
	 *
	 * @return array<string,bool>
	 */
	private static function definitions( mixed $value ): array {
		if ( ! is_array( $value ) ) {
			return [];
		}
		$out = [];
		if ( ! array_is_list( $value ) && isset( $value['@id'] ) && is_string( $value['@id'] ) && [ '@id' ] !== array_keys( $value ) ) {
			$out[ $value['@id'] ] = true;
		}
		foreach ( $value as $entry ) {
			$out += self::definitions( $entry );
		}
		return $out;
	}

	/**
	 * @param array<string,mixed> $object  Object.
	 * @param array<string,bool>  $defined Node ids in the graph.
	 * @return array<string,mixed>|null Null when the object should go.
	 */
	private static function object( array $object, array $defined, bool $top ): ?array {
		$has_value = false;
		foreach ( $object as $key => $value ) {
			if ( '@type' === $key || '@id' === $key ) {
				continue;
			}
			$kept = self::value( $value, $defined );
			if ( null === $kept ) {
				unset( $object[ $key ] );
				continue;
			}
			$object[ $key ] = $kept;
			$has_value      = $has_value || ! self::isReference( $kept );
		}
		if ( $has_value ) {
			return $object;
		}
		// A nested object with only a type is empty; a top-level node with only links says nothing of its own.
		$rest = array_diff( array_keys( $object ), [ '@type', '@id' ] );
		if ( $top || ( [] === $rest && ! isset( $object['@id'] ) ) ) {
			return null;
		}
		return $object;
	}

	/**
	 * @param array<string,bool> $defined Node ids in the graph.
	 */
	private static function value( mixed $value, array $defined ): mixed {
		if ( ! is_array( $value ) ) {
			return $value;
		}
		if ( array_is_list( $value ) ) {
			$list = [];
			foreach ( $value as $entry ) {
				$kept = self::value( $entry, $defined );
				if ( null !== $kept ) {
					$list[] = $kept;
				}
			}
			return [] === $list && [] !== $value ? null : $list;
		}
		if ( [ '@id' ] === array_keys( $value ) ) {
			return is_string( $value['@id'] ) && ! isset( $defined[ $value['@id'] ] ) ? null : $value;
		}
		return self::object( $value, $defined, false );
	}

	private static function isReference( mixed $value ): bool {
		if ( ! is_array( $value ) || [] === $value ) {
			return false;
		}
		if ( array_is_list( $value ) ) {
			foreach ( $value as $entry ) {
				if ( ! self::isReference( $entry ) ) {
					return false;
				}
			}
			return true;
		}
		return [ '@id' ] === array_keys( $value );
	}
}
