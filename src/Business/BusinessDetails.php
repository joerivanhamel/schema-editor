<?php
/**
 * The business's own facts (name, logo, address, phone, hours, profiles), kept by the plugin itself so the
 * structured data needs no other plugin.
 *
 * @package SchemaEditor
 */

declare(strict_types=1);

namespace JoeriVanhamel\SchemaEditor\Business;

/**
 * Option "schema_editor_business". Read as business.* in templates and blueprint sources:
 *
 *   business.name | legal_name | description | phone | email | vat_id
 *   business.logo                 the logo as stored: an attachment ID or an address (use "| image" for the URL)
 *   business.street | locality | region | postcode | country
 *   business.profiles             profile addresses (LinkedIn, Wikidata…), as a list
 *   business.opening_hours        rows {day, time}; "| opening_hours" groups them for openingHoursSpecification
 *
 * sanitize() and value() are pure, so the rules are tested without WordPress.
 */
final class BusinessDetails {

	public const OPTION = 'schema_editor_business';

	/** Field => label, in the order the settings page shows them. */
	public const FIELDS = [
		'name'          => 'Business name',
		'legal_name'    => 'Legal name',
		'description'   => 'Short description',
		'logo'          => 'Logo',
		'phone'         => 'Phone',
		'email'         => 'Email',
		'street'        => 'Street address',
		'locality'      => 'Town or city',
		'region'        => 'County or region',
		'postcode'      => 'Postcode',
		'country'       => 'Country (two-letter code, e.g. GB)',
		'vat_id'        => 'VAT number',
		'profiles'      => 'Profile links (one address per line)',
		'opening_hours' => 'Opening hours (one per line, e.g. "Monday 09:00-17:30")',
	];

	private const DAYS = [ 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday' ];

	/**
	 * @param array<string,mixed> $data Stored details.
	 */
	public function __construct( private readonly array $data = [] ) {
	}

	public static function load(): self {
		$stored = get_option( self::OPTION, [] );
		return new self( is_array( $stored ) ? $stored : [] );
	}

	/**
	 * A business.* value; null when not filled in, so the property is left out.
	 *
	 * @param array<int,string> $segments Path after "business.".
	 */
	public function value( array $segments ): mixed {
		$key = (string) ( $segments[0] ?? '' );
		if ( ! array_key_exists( $key, self::FIELDS ) ) {
			return null;
		}
		$raw = trim( (string) ( $this->data[ $key ] ?? '' ) );
		if ( '' === $raw ) {
			return null;
		}
		if ( 'profiles' === $key ) {
			return self::lines( $raw );
		}
		if ( 'opening_hours' === $key ) {
			return self::hours( $raw );
		}
		if ( 'logo' === $key && ctype_digit( $raw ) ) {
			return (int) $raw;
		}
		return $raw;
	}

	/**
	 * Clean a submitted form: text fields trimmed and stripped of tags, addresses checked, unknown keys dropped.
	 *
	 * @param mixed $input Raw input.
	 * @return array<string,string>
	 */
	public static function sanitize( mixed $input ): array {
		$input = is_array( $input ) ? $input : [];
		$out   = [];
		foreach ( array_keys( self::FIELDS ) as $key ) {
			$value = trim( (string) ( $input[ $key ] ?? '' ) );
			$value = (string) preg_replace( '/<[^>]*>/', '', $value );
			switch ( $key ) {
				case 'email':
					$value = filter_var( $value, FILTER_VALIDATE_EMAIL ) ? $value : '';
					break;
				case 'country':
					$value = preg_match( '/^[A-Za-z]{2}$/', $value ) ? strtoupper( $value ) : '';
					break;
				case 'logo':
					$value = ctype_digit( $value ) || self::isUrl( $value ) ? $value : '';
					break;
				case 'profiles':
					$value = implode( "\n", array_filter( self::lines( $value ), [ self::class, 'isUrl' ] ) );
					break;
				case 'opening_hours':
				case 'description':
					$value = implode( "\n", self::lines( $value ) );
					break;
				default:
					$value = (string) preg_replace( '/\s+/', ' ', $value );
			}
			$out[ $key ] = $value;
		}
		return $out;
	}

	/**
	 * "Monday 09:00-17:30" lines as rows {day, time}; lines that are not a day and a span are skipped.
	 *
	 * @return array<int,array{day:string,time:string}>
	 */
	private static function hours( string $text ): array {
		$rows = [];
		foreach ( self::lines( $text ) as $line ) {
			if ( preg_match( '/^([A-Za-z]+)\s+(\d{1,2}:\d{2}\s*-\s*\d{1,2}:\d{2})$/', $line, $m ) && in_array( strtolower( $m[1] ), self::DAYS, true ) ) {
				$rows[] = [
					'day'  => ucfirst( strtolower( $m[1] ) ),
					'time' => (string) preg_replace( '/\s+/', '', $m[2] ),
				];
			}
		}
		return $rows;
	}

	/**
	 * @return array<int,string>
	 */
	private static function lines( string $text ): array {
		return array_values( array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', $text ) ?: [] ), static fn( string $l ): bool => '' !== $l ) );
	}

	private static function isUrl( string $value ): bool {
		return (bool) preg_match( '#^https?://[^\s]+$#', $value );
	}
}
