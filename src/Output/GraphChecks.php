<?php
/**
 * A quick check of a built graph against the guide's main structural rules, for the Site setup preview.
 *
 * @package SchemaEditor
 */

declare(strict_types=1);

namespace JoeriVanhamel\SchemaEditor\Output;

/**
 * A subset of the guide's tools/check-templates.mjs, which stays the authority (run with `npm run check-output`
 * and in the e2e script). The rule codes are the guide's, so a person can look each one up in the rulebook.
 * A site on http (a local copy) gets one note instead of an error per address.
 */
final class GraphChecks {

	/** Types the guide does not use (rulebook section 10 / O-04), as in check-templates.mjs. */
	private const FORBIDDEN_TYPES = [ 'HowTo', 'ProfessionalService', 'SpecialAnnouncement', 'FAQPage' ];

	private const URL_KEYS = [ 'url', 'logo', 'image', 'contentUrl', 'thumbnailUrl', 'sameAs', 'item', 'availability', 'embedUrl' ];

	/**
	 * @param array<int,mixed> $nodes The @graph.
	 * @return array<int,string> Problems in plain English, each with its rule code.
	 */
	public static function problems( array $nodes ): array {
		$out     = [];
		$defined = [];
		$http    = false;
		$seen    = [];
		foreach ( $nodes as $index => $node ) {
			if ( ! is_array( $node ) ) {
				continue;
			}
			$id = $node['@id'] ?? null;
			if ( ! is_string( $id ) || '' === $id ) {
				$out[] = sprintf( 'Node %d (%s) has no @id (ID-01).', $index + 1, implode( '+', (array) ( $node['@type'] ?? [ '?' ] ) ) );
			} elseif ( isset( $seen[ $id ] ) ) {
				// Usually an older hand-written template (such as the standalone-base example) and a page type both build it.
				$out[] = sprintf( '%s is defined twice (ID-04): two templates, or a template and a page type, build the same node. Switch off the template, or remove the part from the page type.', $id );
			} else {
				$seen[ $id ] = true;
			}
		}
		self::walk( $nodes, '', $defined, $out, $http );
		$references = [];
		self::references( $nodes, $references );
		foreach ( array_keys( $references ) as $reference ) {
			if ( ! isset( $defined[ $reference ] ) ) {
				$out[] = sprintf( 'The reference to %s has no node in this graph (ID-05).', $reference );
			}
		}
		if ( $http ) {
			$out[] = 'Some addresses start with http://. The live site must use https (T-06); on a local copy this is expected.';
		}
		return $out;
	}

	/**
	 * @param array<string,bool> $defined Collected @id values.
	 * @param array<int,string>  $out     Problems.
	 */
	private static function walk( mixed $value, string $path, array &$defined, array &$out, bool &$http ): void {
		if ( ! is_array( $value ) ) {
			return;
		}
		if ( ! array_is_list( $value ) ) {
			if ( is_string( $value['@id'] ?? null ) && count( $value ) > 1 ) {
				$defined[ $value['@id'] ] = true;
			}
			foreach ( $value as $key => $item ) {
				$key = (string) $key;
				if ( in_array( $key, self::URL_KEYS, true ) || '@id' === $key ) {
					foreach ( (array) $item as $url ) {
						if ( is_string( $url ) && str_starts_with( $url, 'http://' ) ) {
							$http = true;
						}
					}
				}
				if ( is_string( $item ) && preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2})?$/', $item ) ) {
					$out[] = sprintf( '%s: a date and time needs a timezone offset (T-07).', ltrim( $path . '.' . $key, '.' ) );
				}
				if ( 'price' === $key && ! is_int( $item ) && ! is_float( $item ) && ! ( is_string( $item ) && preg_match( '/^\d+(\.\d+)?$/', $item ) ) ) {
					$out[] = sprintf( '%s: a price must be a plain number (E-04).', ltrim( $path . '.' . $key, '.' ) );
				}
			}
			foreach ( array_intersect( (array) ( $value['@type'] ?? [] ), self::FORBIDDEN_TYPES ) as $type ) {
				$out[] = sprintf( '%s: the guide does not use the type %s (O-04); choose a more specific type.', '' === $path ? 'Node' : $path, $type );
			}
			if ( in_array( 'Offer', (array) ( $value['@type'] ?? [] ), true ) && isset( $value['price'] ) && ! isset( $value['priceCurrency'] ) && ! isset( $value['priceSpecification'] ) ) {
				$out[] = sprintf( '%s: an Offer with a price needs priceCurrency (E-04).', '' === $path ? 'Offer' : $path );
			}
		}
		foreach ( $value as $key => $item ) {
			self::walk( $item, ltrim( $path . '.' . $key, '.' ), $defined, $out, $http );
		}
	}

	/**
	 * Bare references ({"@id": …} and nothing else).
	 *
	 * @param array<string,bool> $found Collected references.
	 */
	private static function references( mixed $value, array &$found ): void {
		if ( ! is_array( $value ) ) {
			return;
		}
		if ( ! array_is_list( $value ) && [ '@id' ] === array_keys( $value ) && is_string( $value['@id'] ) ) {
			$found[ $value['@id'] ] = true;
			return;
		}
		foreach ( $value as $item ) {
			self::references( $item, $found );
		}
	}
}
