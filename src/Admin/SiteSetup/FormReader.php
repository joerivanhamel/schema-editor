<?php
/**
 * Reads the Site setup form into mapping parts, and writes mapping sources back into form fields.
 *
 * @package SchemaEditor
 */

declare(strict_types=1);

namespace JoeriVanhamel\SchemaEditor\Admin\SiteSetup;

use InvalidArgumentException;

/**
 * Pure, so the rules a person relies on when they click are tested. Per slot the form has a kind and a value:
 *
 *   default  nothing stored: the default (if any) applies
 *   off      false: left out, even when a default exists
 *   source   an expression ("acf.hero_subtitle || page.description") or template text ("{{ x }} tax")
 *   fixed    a fixed value; a number or true/false when the guide's example is one
 *   json     any source as JSON, for lists ({"each": …}) and other advanced cases
 *
 * Changes: "remove" ticks, "set" rows (path, kind, value) and "add" (JSON nodes in template syntax).
 */
final class FormReader {

	public const KINDS = [ 'default', 'off', 'source', 'fixed', 'json' ];

	/**
	 * Slot sources from the form.
	 *
	 * @param array<string,mixed> $slots    Path => [kind, value] as posted.
	 * @param array<string,mixed> $examples Path => the guide's example value (decides number or text).
	 * @return array<string,mixed>
	 *
	 * @throws InvalidArgumentException When a JSON source does not parse.
	 */
	public static function slots( array $slots, array $examples = [] ): array {
		$out = [];
		foreach ( $slots as $path => $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}
			$path  = (string) $path;
			$kind  = (string) ( $field['kind'] ?? 'default' );
			$value = trim( (string) ( $field['value'] ?? '' ) );
			// The form shows a stored source as text; when that text came back unchanged, keep the stored source
			// exactly (a fixed 5, false or "" from an import stays as it was).
			$was = self::unchanged( $field, $kind, $value );
			if ( null !== $was ) {
				$out[ $path ] = $was[0];
				continue;
			}
			switch ( $kind ) {
				case 'off':
					$out[ $path ] = false;
					break;
				case 'source':
					if ( '' !== $value ) {
						$out[ $path ] = $value;
					}
					break;
				case 'fixed':
					if ( '' !== $value ) {
						$out[ $path ] = [ 'fixed' => self::typed( $value, $examples[ $path ] ?? null ) ];
					}
					break;
				case 'json':
					if ( '' !== $value ) {
						$out[ $path ] = self::json( $value, sprintf( 'The value for "%s"', $path ) );
					}
					break;
			}
		}
		return $out;
	}

	/**
	 * Changes from the form.
	 *
	 * @param array<int,mixed>   $remove    Ticked paths.
	 * @param array<int,mixed>   $set_paths "Set" row paths.
	 * @param array<int,mixed>   $set_kinds "Set" row kinds (source or fixed).
	 * @param array<int,mixed>   $set_values "Set" row values.
	 * @return array<string,mixed>
	 *
	 * @throws InvalidArgumentException When the added nodes are not JSON.
	 */
	public static function changes( array $remove, array $set_paths, array $set_kinds, array $set_values, string $add_json ): array {
		$changes = [];
		$remove  = array_values( array_unique( array_filter( array_map( static fn( mixed $p ): string => trim( (string) $p ), $remove ) ) ) );
		if ( [] !== $remove ) {
			$changes['remove'] = $remove;
		}
		$set = [];
		foreach ( $set_paths as $i => $path ) {
			$path  = trim( (string) $path );
			$value = trim( (string) ( $set_values[ $i ] ?? '' ) );
			if ( '' === $path || '' === $value ) {
				continue;
			}
			$kind = (string) ( $set_kinds[ $i ] ?? 'source' );
			if ( 'json' === $kind ) {
				$set[ $path ] = self::json( $value, sprintf( 'The value set for "%s"', $path ) );
			} elseif ( 'fixed' === $kind ) {
				$set[ $path ] = self::scalar( $value );
			} else {
				$set[ $path ] = str_contains( $value, '{{' ) ? $value : '{{ ' . $value . ' }}';
			}
		}
		if ( [] !== $set ) {
			$changes['set'] = $set;
		}
		$add_json = trim( $add_json );
		if ( '' !== $add_json ) {
			$add            = self::json( $add_json, 'The added nodes' );
			$changes['add'] = is_array( $add ) && ! array_is_list( $add ) ? [ $add ] : $add;
		}
		return $changes;
	}

	/**
	 * The stored sources after a save: what the form posted for the parts it showed, and the earlier sources of
	 * parts it did not show (a part the new blueprint lacks), so switching blueprint loses nothing.
	 *
	 * @param array<string,mixed> $stored Sources saved before.
	 * @param array<string,mixed> $posted Sources from the form.
	 * @param array<int,mixed>    $shown  Paths the form showed.
	 * @return array<string,mixed>
	 */
	public static function merge( array $stored, array $posted, array $shown ): array {
		$shown = array_flip( array_map( 'strval', $shown ) );
		$kept  = array_filter( $stored, static fn( string $path ): bool => ! isset( $shown[ $path ] ), ARRAY_FILTER_USE_KEY );
		return $kept + $posted;
	}

	/**
	 * Removed paths after a save: the ticks in the form, plus earlier removals of parts the form did not show.
	 *
	 * @param array<int,mixed> $stored Removals saved before.
	 * @param array<int,mixed> $ticked Ticked in the form.
	 * @param array<int,mixed> $shown  Paths the form showed.
	 * @return array<int,string>
	 */
	public static function mergeRemoved( array $stored, array $ticked, array $shown ): array {
		$shown = array_flip( array_map( 'strval', $shown ) );
		$kept  = array_filter( array_map( 'strval', $stored ), static fn( string $path ): bool => ! isset( $shown[ $path ] ) );
		return array_values( array_unique( array_merge( $kept, array_map( 'strval', $ticked ) ) ) );
	}

	/**
	 * Target rows from the form; rows without a type are skipped, a value is kept only when given.
	 *
	 * @param array<int,mixed> $types  Target types.
	 * @param array<int,mixed> $values Target values.
	 * @return array<int,array{type:string,value?:string}>
	 */
	public static function targets( array $types, array $values ): array {
		$out = [];
		foreach ( $types as $i => $type ) {
			$type = trim( (string) $type );
			if ( '' === $type ) {
				continue;
			}
			$value  = trim( (string) ( $values[ $i ] ?? '' ) );
			$target = [ 'type' => $type ];
			if ( '' !== $value ) {
				$target['value'] = $value;
			}
			$out[] = $target;
		}
		return $out;
	}

	/**
	 * Form fields for a stored source: [kind, value].
	 *
	 * @return array{0:string,1:string}
	 */
	public static function field( mixed $source ): array {
		if ( null === $source ) {
			return [ 'default', '' ];
		}
		if ( false === $source ) {
			return [ 'off', '' ];
		}
		if ( is_string( $source ) ) {
			return [ 'source', $source ];
		}
		if ( is_array( $source ) && [ 'fixed' ] === array_keys( $source ) && is_scalar( $source['fixed'] ) ) {
			$fixed = $source['fixed'];
			return [ 'fixed', is_bool( $fixed ) ? ( $fixed ? 'true' : 'false' ) : (string) $fixed ];
		}
		return [ 'json', (string) json_encode( $source, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ];
	}

	/**
	 * "Set" rows for stored set changes: [path, kind, value].
	 *
	 * @param array<string,mixed> $set Stored "set" changes.
	 * @return array<int,array{0:string,1:string,2:string}>
	 */
	public static function setRows( array $set ): array {
		$rows = [];
		foreach ( $set as $path => $value ) {
			if ( is_string( $value ) && preg_match( '/^\{\{\s*(.+?)\s*\}\}$/s', $value, $m ) && ! str_contains( $m[1], '{{' ) ) {
				$rows[] = [ (string) $path, 'source', $m[1] ];
			} elseif ( is_string( $value ) ) {
				$rows[] = [ (string) $path, str_contains( $value, '{{' ) ? 'source' : 'fixed', $value ];
			} elseif ( is_bool( $value ) || is_int( $value ) || is_float( $value ) ) {
				$rows[] = [ (string) $path, 'fixed', is_bool( $value ) ? ( $value ? 'true' : 'false' ) : (string) $value ];
			} else {
				$rows[] = [ (string) $path, 'json', (string) json_encode( $value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ];
			}
		}
		return $rows;
	}

	/**
	 * The stored source, wrapped in a list, when the posted kind and text are what the form showed for it.
	 *
	 * @param array<string,mixed> $field Posted field with "was": the stored source as JSON.
	 * @return array{0:mixed}|null
	 */
	private static function unchanged( array $field, string $kind, string $value ): ?array {
		if ( ! isset( $field['was'] ) || ! is_string( $field['was'] ) || '' === $field['was'] ) {
			return null;
		}
		$stored = json_decode( $field['was'], true );
		if ( null === $stored && 'null' !== trim( $field['was'] ) ) {
			return null;
		}
		[ $shown_kind, $shown_value ] = self::field( $stored );
		return 'default' !== $kind && $shown_kind === $kind && trim( $shown_value ) === $value ? [ $stored ] : null;
	}

	/**
	 * A fixed value typed in a "set" row: a JSON number or true/false becomes one, anything else stays text.
	 */
	private static function scalar( string $value ): mixed {
		if ( in_array( $value, [ 'true', 'false' ], true ) ) {
			return 'true' === $value;
		}
		if ( preg_match( '/^-?(0|[1-9]\d*)(\.\d+)?$/', $value ) ) {
			return str_contains( $value, '.' ) ? (float) $value : (int) $value;
		}
		return $value;
	}

	/**
	 * A fixed value as a number or true/false when the guide's example for that slot is one.
	 */
	private static function typed( string $value, mixed $example ): mixed {
		if ( is_bool( $example ) && in_array( strtolower( $value ), [ 'true', 'false' ], true ) ) {
			return 'true' === strtolower( $value );
		}
		if ( ( is_int( $example ) || is_float( $example ) ) && is_numeric( $value ) ) {
			return str_contains( $value, '.' ) ? (float) $value : (int) $value;
		}
		return $value;
	}

	/**
	 * @throws InvalidArgumentException When the text is not JSON.
	 */
	private static function json( string $text, string $what ): mixed {
		$decoded = json_decode( $text, true );
		if ( null === $decoded && 'null' !== $text ) {
			throw new InvalidArgumentException( sprintf( '%s: this is not valid JSON (%s).', $what, json_last_error_msg() ) );
		}
		return $decoded;
	}
}
