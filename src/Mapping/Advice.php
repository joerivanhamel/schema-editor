<?php
/**
 * Warnings about a mapping: things the guide advises against, and slots that point at nothing.
 *
 * @package SchemaEditor
 */

declare(strict_types=1);

namespace JoeriVanhamel\SchemaEditor\Mapping;

use JoeriVanhamel\SchemaEditor\Blueprint\Pack;
use JoeriVanhamel\SchemaEditor\Blueprint\SlotPath;
use JoeriVanhamel\SchemaEditor\Blueprint\Slots;

/**
 * Advice never blocks a save: the person setting up the site decides. It only says what the guide would say.
 * Each warning: ['pageType' => id or "" for site-wide, 'code' => short code, 'message' => plain English].
 *
 * Codes: unknown-blueprint, no-targets, unknown-slot, pick-never, pick-signoff, id-pattern, added-no-id.
 */
final class Advice {

	public function __construct( private readonly Pack $pack ) {
	}

	/**
	 * @return array<int,array{pageType:string,code:string,message:string}>
	 */
	public function warnings( Mapping $mapping ): array {
		$out        = [];
		$site_known = [];
		foreach ( $mapping->pageTypes as $page_type ) {
			$id        = (string) $page_type['id'];
			$blueprint = $this->pack->blueprint( (string) $page_type['blueprint'] );
			if ( null === $blueprint ) {
				$out[] = self::warning( $id, 'unknown-blueprint', sprintf( 'Blueprint "%s" is not in the loaded pack, so this page type prints nothing until the pack has it.', $page_type['blueprint'] ) );
				continue;
			}
			if ( [] === $page_type['targets'] ) {
				$out[] = self::warning( $id, 'no-targets', 'This page type has no targets, so it applies to no page.' );
			}
			$rows = Slots::of( $blueprint, $this->pack->picks() );
			foreach ( $rows as $row ) {
				$site_known[ $row['path'] ] = true;
			}
			foreach ( $page_type['slots'] as $path => $source ) {
				$out = array_merge( $out, $this->slotWarnings( $id, (string) $path, $source, $rows ) );
			}
			$out = array_merge( $out, $this->changeWarnings( $id, $page_type['changes'], $rows, $blueprint ) );
		}
		foreach ( $mapping->siteSlots as $path => $source ) {
			if ( [] !== $mapping->pageTypes && ! self::knownIn( (string) $path, array_keys( $site_known ) ) ) {
				$out[] = self::warning( '', 'unknown-slot', sprintf( 'Site-wide slot "%s" is not in any page type\'s blueprint, so it fills nothing.', $path ) );
			}
		}
		return $out;
	}

	/**
	 * @param array<int,array<string,mixed>> $rows Blueprint slots.
	 * @return array<int,array{pageType:string,code:string,message:string}>
	 */
	private function slotWarnings( string $id, string $path, mixed $source, array $rows ): array {
		if ( ! self::knownIn( $path, array_column( $rows, 'path' ) ) ) {
			return [ self::warning( $id, 'unknown-slot', sprintf( 'Slot "%s" is not in this blueprint, so it fills nothing. To add a property, use a "set" change.', $path ) ) ];
		}
		if ( false === $source ) {
			return [];
		}
		foreach ( $rows as $row ) {
			if ( $row['path'] === $path ) {
				return self::pickWarning( $id, $path, $row['pick'] );
			}
		}
		return [];
	}

	/**
	 * @param array<string,mixed>            $changes   Page type changes.
	 * @param array<int,array<string,mixed>> $rows      Blueprint slots.
	 * @param array<string,mixed>            $blueprint Guide document.
	 * @return array<int,array{pageType:string,code:string,message:string}>
	 */
	private function changeWarnings( string $id, array $changes, array $rows, array $blueprint ): array {
		$out   = [];
		$types = self::nodeTypes( $blueprint );
		foreach ( (array) ( $changes['set'] ?? [] ) as $path => $value ) {
			$path     = (string) $path;
			$segments = SlotPath::split( $path );
			$property = (string) end( $segments );
			if ( '@id' === $property ) {
				$out = array_merge( $out, self::idWarning( $id, $path, $value ) );
				continue;
			}
			$known = array_values( array_filter( $rows, static fn( array $r ): bool => $r['path'] === $path ) );
			$pick  = $known[0]['pick'] ?? ( 2 === count( $segments ) ? $this->pickFor( $types[ $segments[0] ] ?? [], $property ) : '' );
			$out   = array_merge( $out, self::pickWarning( $id, $path, $pick ) );
		}
		foreach ( (array) ( $changes['add'] ?? [] ) as $node ) {
			if ( ! is_array( $node ) ) {
				continue;
			}
			$name = (string) ( $node['@key'] ?? SlotPath::fragment( $node['@id'] ?? null ) );
			if ( ! isset( $node['@id'] ) ) {
				$out[] = self::warning( $id, 'added-no-id', sprintf( 'Added node "%s" has no @id; the guide gives every node one so other nodes can point at it (ID-01).', '' !== $name ? $name : (string) ( $node['@type'] ?? '' ) ) );
			} else {
				$out = array_merge( $out, self::idWarning( $id, $name . '.@id', $node['@id'] ) );
			}
			foreach ( array_keys( $node ) as $property ) {
				if ( ! str_starts_with( (string) $property, '@' ) ) {
					$out = array_merge( $out, self::pickWarning( $id, $name . '.' . $property, $this->pickFor( (array) ( $node['@type'] ?? [] ), (string) $property ) ) );
				}
			}
		}
		return $out;
	}

	/**
	 * @param array<int,string> $types Types.
	 */
	private function pickFor( array $types, string $property ): string {
		$picks = $this->pack->picks();
		foreach ( $types as $type ) {
			if ( isset( $picks[ $type ][ $property ] ) ) {
				return $picks[ $type ][ $property ];
			}
		}
		return '';
	}

	/**
	 * @param array<string,mixed> $blueprint Guide document.
	 * @return array<string,array<int,string>>
	 */
	private static function nodeTypes( array $blueprint ): array {
		$nodes = $blueprint['@graph'] ?? [];
		$out   = [];
		foreach ( SlotPath::nodeNames( $nodes ) as $index => $name ) {
			$out[ $name ] = array_values( array_filter( (array) ( $nodes[ $index ]['@type'] ?? [] ), 'is_string' ) );
		}
		return $out;
	}

	/**
	 * A slot is known when it is a blueprint slot or a parent of one (mapping a whole object or list).
	 *
	 * @param array<int,string> $known Known slot paths.
	 */
	private static function knownIn( string $path, array $known ): bool {
		foreach ( $known as $candidate ) {
			if ( $candidate === $path || str_starts_with( $candidate, $path . '.' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @return array<int,array{pageType:string,code:string,message:string}>
	 */
	private static function pickWarning( string $id, string $path, string $pick ): array {
		if ( 'Never' === $pick ) {
			return [ self::warning( $id, 'pick-never', sprintf( '"%s" is marked Never in the guide\'s schema types: it is left out on purpose. It will still be printed if you keep it.', $path ) ) ];
		}
		if ( 'Sign-off' === $pick ) {
			return [ self::warning( $id, 'pick-signoff', sprintf( '"%s" needs sign-off in regulated sectors (financial, legal, health, medical): have the compliance lead approve the wording (RP-01).', $path ) ) ];
		}
		return [];
	}

	/**
	 * @return array<int,array{pageType:string,code:string,message:string}>
	 */
	private static function idWarning( string $id, string $path, mixed $value ): array {
		$value = is_string( $value ) ? ltrim( str_replace( ' ', '', $value ) ) : '';
		if ( str_starts_with( $value, '{{site.url}}#' ) || str_starts_with( $value, '{{page.url}}#' ) || preg_match( '/^\{\{[^}]+\}\}#/', $value ) ) {
			return [];
		}
		return [ self::warning( $id, 'id-pattern', sprintf( '"%s" does not follow the guide\'s @id pattern ({{site.url}}#name or {{page.url}}#name), so other pages may not find this node.', $path ) ) ];
	}

	/**
	 * @return array{pageType:string,code:string,message:string}
	 */
	private static function warning( string $page_type, string $code, string $message ): array {
		return [
			'pageType' => $page_type,
			'code'     => $code,
			'message'  => $message,
		];
	}
}
