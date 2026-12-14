<?php
/**
 * The layered lookup behind a site's mapping: page type, then site-wide, then defaults.
 *
 * @package SchemaEditor
 */

declare(strict_types=1);

namespace JoeriVanhamel\SchemaEditor\Blueprint;

/**
 * Lookup order for a slot:
 *
 *   1. the page type's own slots (exact path)
 *   2. the site-wide slots (exact path), so the Organisation is mapped once for every page
 *   3. default slots by path, globs allowed ("*.inLanguage")
 *   4. default sources by type and property ("WebPage.name", "*.inLanguage"), for values that are not list
 *      entries
 *
 * The first layer that names the slot wins, including an explicit false (switched off).
 */
final class SourceTable implements SlotSourcesInterface {

	/**
	 * @param array<string,mixed> $page         Page type slots.
	 * @param array<string,mixed> $site         Site-wide slots.
	 * @param array<string,mixed> $defaultPaths Default slots by path (globs allowed).
	 * @param array<string,mixed> $defaultTypes Default sources by "Type.property" or "*.property".
	 */
	public function __construct(
		private readonly array $page = [],
		private readonly array $site = [],
		private readonly array $defaultPaths = [],
		private readonly array $defaultTypes = []
	) {
	}

	public function lookup( string $path, array $types, string $property, mixed $example, bool $entry ): mixed {
		foreach ( [ $this->page, $this->site ] as $layer ) {
			if ( array_key_exists( $path, $layer ) ) {
				return $layer[ $path ];
			}
		}
		if ( array_key_exists( $path, $this->defaultPaths ) ) {
			return $this->defaultPaths[ $path ];
		}
		foreach ( $this->defaultPaths as $pattern => $source ) {
			if ( str_contains( (string) $pattern, '*' ) && fnmatch( (string) $pattern, $path ) ) {
				return $source;
			}
		}
		if ( $entry || str_starts_with( $property, '@' ) ) {
			return null;
		}
		foreach ( $types as $type ) {
			if ( array_key_exists( $type . '.' . $property, $this->defaultTypes ) ) {
				return $this->defaultTypes[ $type . '.' . $property ];
			}
		}
		return $this->defaultTypes[ '*.' . $property ] ?? null;
	}

	public function explicitOnly(): SlotSourcesInterface {
		return new self( $this->page, $this->site );
	}

	public function forEntries( array $slots ): SlotSourcesInterface {
		// Inside one entry only the entry's own slots and the type defaults apply; page and site paths name
		// whole-page values and cannot address an entry.
		return new self( $slots, [], [], $this->defaultTypes );
	}
}
