<?php
/**
 * Where a site's blueprint pack lives: an imported pack in the database, else the one shipped in a private build.
 *
 * @package SchemaEditor
 */

declare(strict_types=1);

namespace JoeriVanhamel\SchemaEditor\Blueprint;

use InvalidArgumentException;

/**
 * The pack is kept in an option that is not autoloaded (about 360 KB), never in a public folder: the guide's
 * templates are not published by installing the plugin (decision D1). An imported pack wins over the bundled
 * file, so a site can move to a newer guide without a plugin update.
 */
final class PackStore {

	public const OPTION = 'schema_editor_blueprint_pack';

	/** A short fingerprint of the imported pack, so caches can tell packs apart without reading the pack. */
	public const FINGERPRINT_OPTION = 'schema_editor_blueprint_pack_fingerprint';

	private ?Pack $pack = null;

	/** Why the stored pack could not be read, when it could not (shown on the Site setup screen). */
	private string $error = '';

	public function __construct( private readonly string $bundledFile ) {
	}

	public static function forPlugin(): self {
		return new self( SCHEMA_EDITOR_DIR . '/blueprints/guide-pack.json' );
	}

	public function get(): Pack {
		if ( null !== $this->pack ) {
			return $this->pack;
		}
		$stored = get_option( self::OPTION, '' );
		if ( is_string( $stored ) && '' !== $stored ) {
			try {
				return $this->pack = Pack::fromJson( $stored );
			} catch ( InvalidArgumentException $e ) {
				$this->error = 'The imported blueprint pack could not be read: ' . $e->getMessage();
			}
		}
		if ( is_readable( $this->bundledFile ) ) {
			try {
				return $this->pack = Pack::fromJson( (string) file_get_contents( $this->bundledFile ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- file shipped with the plugin.
			} catch ( InvalidArgumentException $e ) {
				$this->error = 'The bundled blueprint pack could not be read: ' . $e->getMessage();
			}
		}
		return $this->pack = Pack::empty();
	}

	/**
	 * Changes whenever the pack in use changes, without loading the pack: the imported pack's checksum, else the
	 * bundled file's size and date.
	 */
	public function fingerprint(): string {
		$stored = get_option( self::FINGERPRINT_OPTION, '' );
		if ( is_string( $stored ) && '' !== $stored ) {
			return 'imported:' . $stored;
		}
		return is_readable( $this->bundledFile ) ? 'bundled:' . filesize( $this->bundledFile ) . ':' . filemtime( $this->bundledFile ) : 'none';
	}

	public function error(): string {
		$this->get();
		return $this->error;
	}

	/**
	 * Where the pack in use came from: "imported", "bundled" or "none".
	 */
	public function origin(): string {
		$stored = get_option( self::OPTION, '' );
		if ( is_string( $stored ) && '' !== $stored && '' === $this->error() ) {
			return 'imported';
		}
		return $this->get()->isEmpty() ? 'none' : 'bundled';
	}

	/**
	 * Store a pack after checking it.
	 *
	 * @throws InvalidArgumentException When the JSON is not a pack.
	 */
	public function import( string $json ): Pack {
		$pack = Pack::fromJson( $json );
		update_option( self::OPTION, $json, false );
		update_option( self::FINGERPRINT_OPTION, md5( $json ), false );
		$this->pack  = $pack;
		$this->error = '';
		return $pack;
	}

	/**
	 * Forget the imported pack, going back to the bundled one (if any).
	 */
	public function clear(): void {
		delete_option( self::OPTION );
		delete_option( self::FINGERPRINT_OPTION );
		$this->pack  = null;
		$this->error = '';
	}
}
