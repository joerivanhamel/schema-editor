<?php
/**
 * A site's one-off mapping: which blueprint applies where, and which database source fills each slot.
 *
 * @package SchemaEditor
 */

declare(strict_types=1);

namespace JoeriVanhamel\SchemaEditor\Mapping;

use InvalidArgumentException;
use JoeriVanhamel\SchemaEditor\Template\Template;

/**
 * Document shape (stored as one option, exported and imported as JSON):
 *
 *   {
 *     "format": 1,
 *     "siteType": "professional-services",
 *     "site": {
 *       "slots":   { "organization.telephone": "option.phone" },
 *       "changes": { "remove": [ "organization.founder" ] }
 *     },
 *     "pageTypes": [
 *       {
 *         "id": "services", "label": "Service pages", "blueprint": "professional-services/service-page",
 *         "enabled": true,
 *         "targets": [ { "type": "post_type", "value": "service" } ], "exclude": [],
 *         "slots":   { "service.description": "acf.hero_subtitle || page.description" },
 *         "changes": { "set": { "service.areaServed": "{{ option.area }}" } }
 *       }
 *     ]
 *   }
 *
 * Page types are tried in list order and the first whose targets match a page is the one that page gets: the
 * guide's rule is one graph per page (G-13). A slot source is an expression string, false (switched off),
 * {"fixed": value}, {"each": expression, "slots": {…}} or {"template": value}; see SlotSourcesInterface.
 */
final class Mapping {

	public const FORMAT = 1;

	/**
	 * @param string                         $siteType  Pack site type id, for the screen ("" when not chosen).
	 * @param array<string,mixed>            $siteSlots Site-wide slots.
	 * @param array<string,mixed>            $siteChanges Site-wide changes.
	 * @param array<int,array<string,mixed>> $pageTypes Normalised page types.
	 */
	private function __construct(
		public readonly string $siteType,
		public readonly array $siteSlots,
		public readonly array $siteChanges,
		public readonly array $pageTypes
	) {
	}

	public static function empty(): self {
		return new self( '', [], [], [] );
	}

	/**
	 * @throws InvalidArgumentException When the JSON is invalid or the shape is wrong.
	 */
	public static function fromJson( string $json ): self {
		$data = json_decode( $json, true );
		if ( ! is_array( $data ) ) {
			throw new InvalidArgumentException( 'The mapping is not valid JSON: ' . json_last_error_msg() );
		}
		return self::fromArray( $data );
	}

	/**
	 * @param array<string,mixed> $data Decoded document.
	 *
	 * @throws InvalidArgumentException When the shape is wrong; the message says where.
	 */
	public static function fromArray( array $data ): self {
		$format = $data['format'] ?? self::FORMAT;
		if ( self::FORMAT !== $format ) {
			throw new InvalidArgumentException( sprintf( 'Unknown mapping format %s; this version reads format %d.', (string) json_encode( $format ), self::FORMAT ) );
		}
		$site = $data['site'] ?? [];
		if ( ! is_array( $site ) || ( [] !== $site && array_is_list( $site ) ) ) {
			throw new InvalidArgumentException( '"site" must be an object with "slots" and "changes".' );
		}
		$site_slots   = self::slots( $site['slots'] ?? [], 'site' );
		$site_changes = self::changes( $site['changes'] ?? [], 'site' );
		$list         = $data['pageTypes'] ?? [];
		if ( ! is_array( $list ) || ! array_is_list( $list ) ) {
			throw new InvalidArgumentException( '"pageTypes" must be a list.' );
		}
		$page_types = [];
		$seen       = [];
		foreach ( $list as $i => $page_type ) {
			$normalised = self::normalisePageType( $page_type, $i + 1 );
			if ( isset( $seen[ $normalised['id'] ] ) ) {
				throw new InvalidArgumentException( sprintf( 'Two page types have the id "%s"; each needs its own.', $normalised['id'] ) );
			}
			$seen[ $normalised['id'] ] = true;
			$page_types[]              = $normalised;
		}
		return new self( is_string( $data['siteType'] ?? null ) ? $data['siteType'] : '', $site_slots, $site_changes, $page_types );
	}

	/**
	 * @return array<string,mixed>
	 *
	 * @throws InvalidArgumentException When the page type is malformed.
	 */
	private static function normalisePageType( mixed $page_type, int $position ): array {
		if ( ! is_array( $page_type ) || array_is_list( $page_type ) ) {
			throw new InvalidArgumentException( sprintf( 'Page type %d is not an object.', $position ) );
		}
		$id = $page_type['id'] ?? '';
		if ( ! is_string( $id ) || ! preg_match( '/^[a-z0-9][a-z0-9-]*$/', $id ) ) {
			throw new InvalidArgumentException( sprintf( 'Page type %d needs an "id" of lower-case letters, digits and hyphens, e.g. "service-pages".', $position ) );
		}
		$blueprint = $page_type['blueprint'] ?? '';
		if ( ! is_string( $blueprint ) || '' === $blueprint ) {
			throw new InvalidArgumentException( sprintf( 'Page type "%s" needs a "blueprint", e.g. "professional-services/service-page".', $id ) );
		}
		// Reuse the template validation for targets, so both accept exactly the same target types.
		try {
			$probe = Template::fromArray(
				[
					'name'    => $id,
					'targets' => $page_type['targets'] ?? [],
					'exclude' => $page_type['exclude'] ?? [],
					'nodes'   => [],
				]
			);
		} catch ( InvalidArgumentException $e ) {
			throw new InvalidArgumentException( sprintf( 'Page type "%s": %s', $id, $e->getMessage() ) );
		}
		$label = $page_type['label'] ?? $id;
		return [
			'id'        => $id,
			'label'     => is_string( $label ) && '' !== trim( $label ) ? trim( $label ) : $id,
			'blueprint' => $blueprint,
			'enabled'   => (bool) ( $page_type['enabled'] ?? true ),
			'targets'   => $probe->targets,
			'exclude'   => $probe->exclude,
			'slots'     => self::slots( $page_type['slots'] ?? [], 'page type "' . $id . '"' ),
			'changes'   => self::changes( $page_type['changes'] ?? [], 'page type "' . $id . '"' ),
		];
	}

	/**
	 * @return array<string,mixed>
	 *
	 * @throws InvalidArgumentException When a source is malformed.
	 */
	private static function slots( mixed $slots, string $where ): array {
		if ( [] === $slots ) {
			return [];
		}
		if ( ! is_array( $slots ) || array_is_list( $slots ) ) {
			throw new InvalidArgumentException( sprintf( 'In %s, "slots" must be an object of slot path: source.', $where ) );
		}
		foreach ( $slots as $path => $source ) {
			self::source( $source, sprintf( '%s, slot "%s"', $where, $path ) );
		}
		return $slots;
	}

	/**
	 * @throws InvalidArgumentException When the source is malformed.
	 */
	private static function source( mixed $source, string $where ): void {
		if ( false === $source || is_string( $source ) ) {
			return;
		}
		if ( is_array( $source ) && ! array_is_list( $source ) ) {
			if ( array_key_exists( 'fixed', $source ) || array_key_exists( 'template', $source ) ) {
				return;
			}
			if ( isset( $source['each'] ) && is_string( $source['each'] ) ) {
				self::slots( $source['slots'] ?? [], $where );
				return;
			}
		}
		throw new InvalidArgumentException( sprintf( 'In %s: a source is an expression, false, {"fixed": …}, {"each": …, "slots": {…}} or {"template": …}.', $where ) );
	}

	/**
	 * @return array<string,mixed>
	 *
	 * @throws InvalidArgumentException When the changes are malformed.
	 */
	private static function changes( mixed $changes, string $where ): array {
		if ( [] === $changes ) {
			return [];
		}
		if ( ! is_array( $changes ) || array_is_list( $changes ) ) {
			throw new InvalidArgumentException( sprintf( 'In %s, "changes" must be an object with "remove", "set" and "add".', $where ) );
		}
		$unknown = array_diff( array_keys( $changes ), [ 'remove', 'set', 'add' ] );
		if ( [] !== $unknown ) {
			throw new InvalidArgumentException( sprintf( 'In %s, "changes" only knows "remove", "set" and "add", not "%s".', $where, implode( '", "', $unknown ) ) );
		}
		$remove = $changes['remove'] ?? [];
		if ( ! is_array( $remove ) || ! array_is_list( $remove ) || [] !== array_filter( $remove, static fn( mixed $p ): bool => ! is_string( $p ) || '' === $p ) ) {
			throw new InvalidArgumentException( sprintf( 'In %s, "remove" must be a list of paths, e.g. ["organization.founder"].', $where ) );
		}
		$set = $changes['set'] ?? [];
		if ( ! is_array( $set ) || ( [] !== $set && array_is_list( $set ) ) ) {
			throw new InvalidArgumentException( sprintf( 'In %s, "set" must be an object of path: value.', $where ) );
		}
		$add = $changes['add'] ?? [];
		if ( ! is_array( $add ) || ! array_is_list( $add ) ) {
			throw new InvalidArgumentException( sprintf( 'In %s, "add" must be a list of nodes.', $where ) );
		}
		return $changes;
	}

	/**
	 * A page type by id, or null.
	 *
	 * @return array<string,mixed>|null
	 */
	public function pageType( string $id ): ?array {
		foreach ( $this->pageTypes as $page_type ) {
			if ( $page_type['id'] === $id ) {
				return $page_type;
			}
		}
		return null;
	}

	/**
	 * A copy with this site type (which blueprints the screen offers first).
	 */
	public function withSiteType( string $site_type ): self {
		return new self( $site_type, $this->siteSlots, $this->siteChanges, $this->pageTypes );
	}

	/**
	 * A copy with these site-wide slots and changes, validated as on import.
	 *
	 * @param array<string,mixed> $slots   Site-wide slots.
	 * @param array<string,mixed> $changes Site-wide changes.
	 *
	 * @throws InvalidArgumentException When a source or change is malformed.
	 */
	public function withSite( array $slots, array $changes ): self {
		return new self( $this->siteType, self::slots( $slots, 'the site-wide settings' ), self::changes( $changes, 'the site-wide settings' ), $this->pageTypes );
	}

	/**
	 * A copy with this page type, validated: it replaces the page type with the same id, or is added last.
	 *
	 * @param array<string,mixed> $page_type Page type.
	 *
	 * @throws InvalidArgumentException When the page type is malformed.
	 */
	public function withPageType( array $page_type ): self {
		$position   = count( $this->pageTypes ) + 1;
		$normalised = self::normalisePageType( $page_type, $position );
		$list       = $this->pageTypes;
		$index      = array_search( $normalised['id'], array_column( $list, 'id' ), true );
		if ( false === $index ) {
			$list[] = $normalised;
		} else {
			$list[ $index ] = $normalised;
		}
		return new self( $this->siteType, $this->siteSlots, $this->siteChanges, array_values( $list ) );
	}

	/**
	 * A copy with one page type moved up (-1) or down (+1). Order matters: the first match wins.
	 */
	public function moved( string $id, int $step ): self {
		$list  = $this->pageTypes;
		$index = array_search( $id, array_column( $list, 'id' ), true );
		if ( false === $index ) {
			return $this;
		}
		$to = max( 0, min( count( $list ) - 1, $index + $step ) );
		[ $item ] = array_splice( $list, $index, 1 );
		array_splice( $list, $to, 0, [ $item ] );
		return new self( $this->siteType, $this->siteSlots, $this->siteChanges, $list );
	}

	/**
	 * An id for a new page type from its label, unique in this mapping ("Service pages" -> "service-pages").
	 */
	public function newId( string $label ): string {
		$base = trim( (string) preg_replace( '/[^a-z0-9]+/', '-', strtolower( $label ) ), '-' );
		$base = '' === $base ? 'page-type' : $base;
		$id   = $base;
		for ( $n = 2; null !== $this->pageType( $id ); $n++ ) { // phpcs:ignore Generic.CodeAnalysis.ForLoopWithTestFunctionCall -- the test is the point: count up until the id is free.
			$id = $base . '-' . $n;
		}
		return $id;
	}

	/**
	 * A copy without one page type (after "make it my own").
	 */
	public function without( string $id ): self {
		return new self( $this->siteType, $this->siteSlots, $this->siteChanges, array_values( array_filter( $this->pageTypes, static fn( array $p ): bool => $p['id'] !== $id ) ) );
	}

	/**
	 * The document, for storage and export.
	 *
	 * @return array<string,mixed>
	 */
	public function toArray(): array {
		return [
			'format'    => self::FORMAT,
			'siteType'  => $this->siteType,
			'site'      => [
				'slots'   => (object) $this->siteSlots,
				'changes' => (object) $this->siteChanges,
			],
			'pageTypes' => array_map(
				static function ( array $p ): array {
					$p['slots']   = (object) $p['slots'];
					$p['changes'] = (object) $p['changes'];
					return $p;
				},
				$this->pageTypes
			),
		];
	}
}
