<?php
/**
 * Which slots of a page type come out empty on one page, for the Site setup preview.
 *
 * @package SchemaEditor
 */

declare(strict_types=1);

namespace JoeriVanhamel\SchemaEditor\Admin\SiteSetup;

use JoeriVanhamel\SchemaEditor\Blueprint\SlotSourcesInterface;
use JoeriVanhamel\SchemaEditor\Render\Expression;

/**
 * Pure: the expression is evaluated through a callable, so the rule is tested without WordPress. A slot is empty
 * when it has no source, or its source gives nothing on this page; switched-off and fixed slots are never listed.
 * Empty slots are left out of the graph (G-01), so this list is where a person sees what is missing.
 */
final class EmptySlots {

	/**
	 * @param array<int,array<string,mixed>> $rows     SlotTable rows of the page type (not removed ones).
	 * @param callable(string):mixed         $evaluate Evaluates an expression on the page.
	 * @return array<int,array{path:string,reason:string}>
	 */
	public static function find( array $rows, SlotSourcesInterface $sources, callable $evaluate ): array {
		$out = [];
		foreach ( $rows as $row ) {
			if ( $row['removed'] || ! in_array( $row['kind'], [ 'value', 'list' ], true ) || preg_match( '/\.\d+(\.|$)/', (string) $row['path'] ) ) {
				continue; // list entries are reported through their list
			}
			$source = $sources->lookup( (string) $row['path'], (array) $row['types'], (string) $row['property'], $row['raw'] ?? null, false );
			if ( false === $source || ( is_array( $source ) && ( array_key_exists( 'fixed', $source ) || array_key_exists( 'template', $source ) ) ) ) {
				continue;
			}
			if ( null === $source ) {
				$out[] = [
					'path'   => (string) $row['path'],
					'reason' => 'no source chosen',
				];
				continue;
			}
			$expression = is_array( $source ) ? (string) ( $source['each'] ?? '' ) : (string) $source;
			if ( str_contains( $expression, '{{' ) ) {
				$expression = trim( (string) preg_replace( '/^\{\{\s*|\s*\}\}$/', '', $expression ) );
				if ( str_contains( $expression, '{{' ) ) {
					continue; // template text with several parts: the graph shows the result
				}
			}
			if ( '' !== $expression && Expression::isEmpty( $evaluate( $expression ) ) ) {
				$out[] = [
					'path'   => (string) $row['path'],
					'reason' => 'empty on this page: ' . $expression,
				];
			}
		}
		return $out;
	}
}
