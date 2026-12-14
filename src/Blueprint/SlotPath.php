<?php
/**
 * How slots and blueprint nodes are named, shared by the compiler, the slot list and the changes.
 *
 * @package SchemaEditor
 */

declare(strict_types=1);

namespace JoeriVanhamel\SchemaEditor\Blueprint;

/**
 * A slot path starts with the node name and follows property names and list positions:
 * "organization.address.postalCode", "breadcrumb.itemListElement.1.name". The node name is the fragment of the
 * node's @id ("https://…/#organization" → "organization"), which the guide keeps stable across every page, so
 * a site maps "organization.telephone" once and every blueprint finds it.
 */
final class SlotPath {

	public static function join( string $path, string $key ): string {
		return '' === $path ? $key : $path . '.' . $key;
	}

	/**
	 * @return array<int,string>
	 */
	public static function split( string $path ): array {
		return '' === $path ? [] : explode( '.', $path );
	}

	/**
	 * Node names for a graph, by position: the @id fragment, else the first type in lower case; repeats get
	 * "-2", "-3".
	 *
	 * @param array<int,mixed> $nodes Graph nodes.
	 * @return array<int,string>
	 */
	public static function nodeNames( array $nodes ): array {
		$names = [];
		$used  = [];
		foreach ( $nodes as $index => $node ) {
			if ( ! is_array( $node ) ) {
				continue;
			}
			$name = self::fragment( $node['@id'] ?? null );
			if ( '' === $name ) {
				$type = (array) ( $node['@type'] ?? [ 'node' ] );
				$name = strtolower( (string) ( $type[0] ?? 'node' ) );
			}
			$base = $name;
			$n    = 1;
			while ( isset( $used[ $name ] ) ) {
				$name = $base . '-' . ( ++$n );
			}
			$used[ $name ]   = true;
			$names[ $index ] = $name;
		}
		return $names;
	}

	/**
	 * "https://x/#shipping-uk" → "shipping-uk"; anything without a usable fragment → "".
	 */
	public static function fragment( mixed $id ): string {
		if ( ! is_string( $id ) || ! str_contains( $id, '#' ) ) {
			return '';
		}
		$fragment = strtolower( (string) substr( $id, strrpos( $id, '#' ) + 1 ) );
		return (string) preg_replace( '/[^a-z0-9_-]+/', '-', $fragment );
	}
}
