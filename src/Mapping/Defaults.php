<?php
/**
 * The starting sources and required properties every site gets (config/blueprint-defaults.json).
 *
 * @package SchemaEditor
 */

declare(strict_types=1);

namespace JoeriVanhamel\SchemaEditor\Mapping;

use InvalidArgumentException;

/**
 * Kept in a data file rather than code so the starting sources can be read and changed in one place.
 */
final class Defaults {

	/**
	 * @param array<string,array<int,string>> $required Node name or type => properties.
	 * @param array<string,mixed>             $paths    Slot path (globs allowed) => source.
	 * @param array<string,mixed>             $types    "Type.property" or "*.property" => source.
	 */
	public function __construct(
		public readonly array $required = [],
		public readonly array $paths = [],
		public readonly array $types = []
	) {
	}

	/**
	 * @throws InvalidArgumentException When the file is missing or malformed.
	 */
	public static function fromFile( string $file ): self {
		if ( ! is_readable( $file ) ) {
			throw new InvalidArgumentException( 'The blueprint defaults file is missing: ' . $file );
		}
		$data = json_decode( (string) file_get_contents( $file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file shipped with the plugin.
		if ( ! is_array( $data ) ) {
			throw new InvalidArgumentException( 'The blueprint defaults file is not valid JSON.' );
		}
		return new self(
			is_array( $data['required'] ?? null ) ? $data['required'] : [],
			is_array( $data['paths'] ?? null ) ? $data['paths'] : [],
			is_array( $data['types'] ?? null ) ? $data['types'] : []
		);
	}

	public static function bundled(): self {
		return self::fromFile( dirname( __DIR__, 2 ) . '/config/blueprint-defaults.json' );
	}
}
