<?php
/**
 * A blueprint pack: the guide's templates, grouped by type of website, with the guide's Pick column.
 *
 * @package SchemaEditor
 */

declare(strict_types=1);

namespace JoeriVanhamel\SchemaEditor\Blueprint;

use InvalidArgumentException;

/**
 * Built by tools/sync-guide.mjs. Shape:
 *
 *   { "format": 1, "source": { "name", "commit", "date" },
 *     "siteTypes": [ { "id": "ecommerce", "title": "E-commerce shop",
 *                      "blueprints": [ { "id": "ecommerce/home", "file": "home.json", "title": "Home page", "graph": {…} } ] } ],
 *     "picks": { "Organization": { "name": "Core" } } }
 */
final class Pack {

	public const FORMAT = 1;

	/**
	 * @param array<int,array<string,mixed>>     $siteTypes Site types with their blueprints.
	 * @param array<string,array<string,string>> $picks     Type => property => pick.
	 * @param array<string,mixed>                $source    Where the pack came from.
	 */
	private function __construct(
		private readonly array $siteTypes,
		private readonly array $picks,
		private readonly array $source
	) {
	}

	public static function empty(): self {
		return new self( [], [], [] );
	}

	/**
	 * @throws InvalidArgumentException When the JSON is not a pack.
	 */
	public static function fromJson( string $json ): self {
		$data = json_decode( $json, true );
		if ( ! is_array( $data ) ) {
			throw new InvalidArgumentException( 'The blueprint pack is not valid JSON: ' . json_last_error_msg() );
		}
		return self::fromArray( $data );
	}

	/**
	 * @param array<string,mixed> $data Decoded pack.
	 *
	 * @throws InvalidArgumentException When the shape is wrong.
	 */
	public static function fromArray( array $data ): self {
		if ( self::FORMAT !== ( $data['format'] ?? null ) ) {
			throw new InvalidArgumentException( 'This is not a blueprint pack this version of Schema Editor can read (format ' . self::FORMAT . ').' );
		}
		$site_types = $data['siteTypes'] ?? null;
		if ( ! is_array( $site_types ) || ! array_is_list( $site_types ) ) {
			throw new InvalidArgumentException( 'The blueprint pack has no list of site types.' );
		}
		foreach ( $site_types as $i => $site_type ) {
			if ( ! is_array( $site_type ) || ! is_string( $site_type['id'] ?? null ) || ! is_array( $site_type['blueprints'] ?? null ) ) {
				throw new InvalidArgumentException( sprintf( 'Site type %d in the blueprint pack is incomplete.', $i + 1 ) );
			}
			foreach ( $site_type['blueprints'] as $blueprint ) {
				if ( ! is_array( $blueprint ) || ! is_string( $blueprint['id'] ?? null ) || ! is_array( $blueprint['graph']['@graph'] ?? null ) ) {
					throw new InvalidArgumentException( sprintf( 'A blueprint in site type "%s" has no id or no @graph.', $site_type['id'] ) );
				}
			}
		}
		return new self( $site_types, is_array( $data['picks'] ?? null ) ? $data['picks'] : [], is_array( $data['source'] ?? null ) ? $data['source'] : [] );
	}

	/**
	 * Site types with blueprint ids and titles (no graphs), for lists.
	 *
	 * @return array<int,array{id:string,title:string,blueprints:array<int,array{id:string,title:string}>}>
	 */
	public function siteTypes(): array {
		return array_map(
			static fn( array $s ): array => [
				'id'         => (string) $s['id'],
				'title'      => (string) ( $s['title'] ?? $s['id'] ),
				'blueprints' => array_map(
					static fn( array $b ): array => [
						'id'    => (string) $b['id'],
						'title' => (string) ( $b['title'] ?? $b['id'] ),
					],
					$s['blueprints']
				),
			],
			$this->siteTypes
		);
	}

	/**
	 * The guide document for a blueprint id ("ecommerce/home"), or null.
	 *
	 * @return array<string,mixed>|null
	 */
	public function blueprint( string $id ): ?array {
		foreach ( $this->siteTypes as $site_type ) {
			foreach ( $site_type['blueprints'] as $blueprint ) {
				if ( $blueprint['id'] === $id ) {
					return $blueprint['graph'];
				}
			}
		}
		return null;
	}

	public function blueprintTitle( string $id ): string {
		foreach ( $this->siteTypes() as $site_type ) {
			foreach ( $site_type['blueprints'] as $blueprint ) {
				if ( $blueprint['id'] === $id ) {
					return $blueprint['title'];
				}
			}
		}
		return $id;
	}

	/**
	 * @return array<string,array<string,string>>
	 */
	public function picks(): array {
		return $this->picks;
	}

	/**
	 * @return array<string,mixed>
	 */
	public function source(): array {
		return $this->source;
	}

	public function isEmpty(): bool {
		return [] === $this->siteTypes;
	}
}
