<?php
/**
 * The site's mapping, stored as one option.
 *
 * @package SchemaEditor
 */

declare(strict_types=1);

namespace JoeriVanhamel\SchemaEditor\Mapping;

use InvalidArgumentException;

/**
 * Option "schema_editor_mapping" holds the mapping document as JSON (not autoloaded: it is read only when a page
 * is rendered or the Site setup screen is open). A stored document that no longer parses is kept, so nothing is
 * lost, and reported by error() while the site prints no blueprint graph.
 */
final class MappingStore {

	public const OPTION = 'schema_editor_mapping';

	private ?Mapping $mapping = null;

	private string $error = '';

	public function get(): Mapping {
		if ( null !== $this->mapping ) {
			return $this->mapping;
		}
		$stored = get_option( self::OPTION, '' );
		if ( ! is_string( $stored ) || '' === $stored ) {
			return $this->mapping = Mapping::empty();
		}
		try {
			return $this->mapping = Mapping::fromJson( $stored );
		} catch ( InvalidArgumentException $e ) {
			$this->error = 'The saved mapping could not be read: ' . $e->getMessage();
			return $this->mapping = Mapping::empty();
		}
	}

	public function error(): string {
		$this->get();
		return $this->error;
	}

	/**
	 * Store a mapping (already validated: a Mapping only exists when its document was valid).
	 */
	public function save( Mapping $mapping ): void {
		update_option( self::OPTION, self::encode( $mapping ), false );
		$this->mapping = $mapping;
		$this->error   = '';
		/**
		 * Fires after the mapping changes, so caches of compiled templates can be dropped.
		 */
		do_action( 'schema_editor_mapping_saved' );
	}

	public static function encode( Mapping $mapping ): string {
		return (string) wp_json_encode( $mapping->toArray(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	}
}
