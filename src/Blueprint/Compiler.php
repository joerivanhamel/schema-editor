<?php
/**
 * Turns a guide blueprint and a site's sources into template nodes the Renderer already understands.
 *
 * @package SchemaEditor
 */

declare(strict_types=1);

namespace JoeriVanhamel\SchemaEditor\Blueprint;

/**
 * The blueprint decides the shape; the sources decide every value. Rules:
 *
 *  - "@type" is kept as the guide wrote it (a site changes it with a "set" change).
 *  - "@id" on the site or the page becomes "{{site.url}}#…" or "{{page.url}}#…" (IdRewriter); any other @id is
 *    a slot ("author.0.@id").
 *  - Every other value is a slot named by its path. With a source it prints that source; without one an object
 *    or list is compiled entry by entry and a plain value is left out (rulebook G-01: only what the page shows,
 *    and the plugin only knows what a source gives it).
 *  - An object left with nothing but "@type", "@id" and references to other nodes is left out, unless it was a
 *    bare {"@id": …} reference in the blueprint. References to nodes that end up missing are removed after rendering (GraphPruner).
 *  - Each top-level node is added under its node name (the @id fragment: "organization", "webpage") with the
 *    @required properties for its name and type, and its @id when the blueprint gives it one, so a node that
 *    loses its essential value is dropped whole.
 *  - A node about another page (an @id that is neither on the site's root nor on this page) uses only the
 *    sources the site maps for it, never the defaults.
 */
final class Compiler {

	/**
	 * @param array<string,array<int,string>> $required Node name or type => properties such a node must keep.
	 */
	public function __construct( private readonly array $required = [] ) {
	}

	/**
	 * @param array<string,mixed> $blueprint A guide document ({"@context", "@graph"}) or a bare node list.
	 * @return array<int,array<string,mixed>> Template nodes ("@op": "add").
	 */
	public function compile( array $blueprint, SlotSourcesInterface $sources ): array {
		$nodes = isset( $blueprint['@graph'] ) && is_array( $blueprint['@graph'] ) ? $blueprint['@graph'] : $blueprint;
		$ids   = IdRewriter::fromGraph( $nodes );
		$out   = [];
		foreach ( SlotPath::nodeNames( $nodes ) as $index => $name ) {
			$node = $nodes[ $index ];
			// A node about another page (its @id is not on this site's root or this page) gets only what the site
			// maps for it explicitly, and needs its @id, or it would describe this page under another's name.
			$elsewhere = isset( $node['@id'] ) && null === $ids->rewrite( $node['@id'] );
			$compiled  = $this->object( $node, $name, $ids, $elsewhere ? $sources->explicitOnly() : $sources );
			if ( null === $compiled ) {
				continue;
			}
			$entry    = [
				'@op'  => 'add',
				'@key' => $name,
			];
			$required = $this->requiredFor( $name, (array) ( $node['@type'] ?? [] ) );
			if ( isset( $node['@id'] ) ) {
				$required[] = '@id';
			}
			if ( [] !== $required ) {
				$entry['@required'] = $required;
			}
			$out[] = $entry + $compiled;
		}
		return $out;
	}

	/**
	 * @param array<int,string> $types Node types.
	 * @return array<int,string>
	 */
	private function requiredFor( string $name, array $types ): array {
		$out = [];
		foreach ( array_merge( [ $name ], $types ) as $type ) {
			foreach ( $this->required[ $type ] ?? [] as $property ) {
				$out[] = $property;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * @param array<string,mixed> $object Blueprint object.
	 * @return array<string,mixed>|null
	 */
	private function object( array $object, string $path, IdRewriter $ids, SlotSourcesInterface $sources ): ?array {
		$types      = array_values( array_filter( (array) ( $object['@type'] ?? [] ), 'is_string' ) );
		$out        = [];
		$meaningful = false;
		foreach ( $object as $key => $value ) {
			$key = (string) $key;
			if ( '@context' === $key ) {
				continue;
			}
			if ( '@type' === $key ) {
				$out['@type'] = $value;
				continue;
			}
			if ( '@id' === $key ) {
				$id = $ids->rewrite( $value );
				if ( null === $id ) {
					$id = $this->value( $value, SlotPath::join( $path, '@id' ), $types, '@id', $ids, $sources, false );
				}
				if ( null !== $id ) {
					$out['@id'] = $id;
				}
				continue;
			}
			$compiled = $this->value( $value, SlotPath::join( $path, $key ), $types, $key, $ids, $sources, false );
			if ( null !== $compiled ) {
				$out[ $key ] = $compiled;
				// Links to other nodes alone do not make an object worth printing.
				$meaningful = $meaningful || ! self::isReference( $compiled );
			}
		}
		if ( $meaningful ) {
			return $out;
		}
		$was_reference = 1 === count( $object ) && array_key_exists( '@id', $object );
		return $was_reference && isset( $out['@id'] ) ? $out : null;
	}

	/**
	 * @param array<int,string> $types Types of the object holding the value.
	 */
	private function value( mixed $value, string $path, array $types, string $property, IdRewriter $ids, SlotSourcesInterface $sources, bool $entry ): mixed {
		$source = $sources->lookup( $path, $types, $property, $value, $entry );
		if ( null !== $source ) {
			return $this->fromSource( $source, $value, $path, $ids, $sources );
		}
		if ( ! is_array( $value ) ) {
			return null;
		}
		if ( ! array_is_list( $value ) ) {
			return $this->object( $value, $path, $ids, $sources );
		}
		$list = [];
		foreach ( $value as $i => $item ) {
			$compiled = $this->value( $item, SlotPath::join( $path, (string) $i ), $types, $property, $ids, $sources, true );
			if ( null !== $compiled ) {
				$list[] = $compiled;
			}
		}
		return [] === $list ? null : $list;
	}

	/**
	 * Print a source in template syntax.
	 */
	private function fromSource( mixed $source, mixed $example, string $path, IdRewriter $ids, SlotSourcesInterface $sources ): mixed {
		if ( false === $source ) {
			return null;
		}
		if ( is_string( $source ) ) {
			// "{{ post.author.url }}#person" is already template text; "acf.price" is a bare expression.
			if ( str_contains( $source, '{{' ) ) {
				return $source;
			}
			// Where the guide's example is a number, a number is printed: ACF and post meta give numbers as text.
			return self::placeholder( ( is_int( $example ) || is_float( $example ) ) ? self::asNumber( $source ) : $source );
		}
		if ( ! is_array( $source ) ) {
			return null;
		}
		if ( array_key_exists( 'fixed', $source ) ) {
			return $source['fixed'];
		}
		if ( array_key_exists( 'template', $source ) ) {
			return $source['template'];
		}
		if ( isset( $source['each'] ) && is_string( $source['each'] ) ) {
			$shape = self::entryShape( $example );
			$inner = $sources->forEntries( is_array( $source['slots'] ?? null ) ? $source['slots'] : [] );
			$entry = null === $shape ? null : $this->object( $shape, '', $ids, $inner );
			if ( null === $entry ) {
				return null;
			}
			return [ '@each' => self::stripBraces( $source['each'] ) ] + $entry;
		}
		return null;
	}

	/**
	 * One entry's shape for an "each" list: every key any entry of the example has, nested lists merged too.
	 *
	 * @return array<string,mixed>|null
	 */
	public static function entryShape( mixed $example ): ?array {
		if ( is_array( $example ) && ! array_is_list( $example ) ) {
			return $example;
		}
		if ( ! is_array( $example ) ) {
			return null;
		}
		$shape = null;
		foreach ( $example as $entry ) {
			if ( is_array( $entry ) && ! array_is_list( $entry ) ) {
				$shape = null === $shape ? $entry : self::mergeShapes( $shape, $entry );
			}
		}
		return $shape;
	}

	/**
	 * @param array<string,mixed> $a First.
	 * @param array<string,mixed> $b Second.
	 * @return array<string,mixed>
	 */
	private static function mergeShapes( array $a, array $b ): array {
		foreach ( $b as $key => $value ) {
			if ( ! array_key_exists( $key, $a ) ) {
				$a[ $key ] = $value;
			} elseif ( is_array( $a[ $key ] ) && is_array( $value ) && ! array_is_list( $a[ $key ] ) && ! array_is_list( $value ) ) {
				$a[ $key ] = self::mergeShapes( $a[ $key ], $value );
			}
		}
		return $a;
	}

	/**
	 * {"@id": …} alone, or a list of only those.
	 */
	public static function isReference( mixed $value ): bool {
		if ( ! is_array( $value ) || [] === $value ) {
			return false;
		}
		if ( array_is_list( $value ) ) {
			return [] === array_filter( $value, static fn( mixed $v ): bool => ! self::isReference( $v ) );
		}
		return [ '@id' ] === array_keys( $value );
	}

	/**
	 * Every alternative of an expression with the "number" filter, unless it already ends in a numeric filter.
	 */
	public static function asNumber( string $expression ): string {
		$alternatives = array_map( 'trim', explode( '||', self::stripBraces( $expression ) ) );
		foreach ( $alternatives as $i => $alternative ) {
			if ( ! preg_match( '/\|\s*(number|int|float|count|image_width|image_height)\s*$/', $alternative ) ) {
				$alternatives[ $i ] = $alternative . ' | number';
			}
		}
		return implode( ' || ', $alternatives );
	}

	public static function placeholder( string $expression ): string {
		return '{{ ' . self::stripBraces( $expression ) . ' }}';
	}

	public static function stripBraces( string $expression ): string {
		$expression = trim( $expression );
		return preg_match( '/^\{\{(.*)\}\}$/s', $expression, $m ) ? trim( $m[1] ) : $expression;
	}
}
