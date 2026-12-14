<?php
/**
 * Where the compiler asks which database source fills a slot.
 *
 * @package SchemaEditor
 */

declare(strict_types=1);

namespace JoeriVanhamel\SchemaEditor\Blueprint;

/**
 * A slot is one value of a blueprint, named by its path ("service.offers.0.price"). The answer decides what
 * the compiled template prints there:
 *
 *   null                                   no source here: the compiler looks inside (objects and lists) or
 *                                          leaves the value out (plain values)
 *   false                                  switched off: leave it out, even when a default exists
 *   "expression"                           a placeholder expression, e.g. "acf.price || meta._price"
 *   ['fixed' => value]                     a fixed value, printed as given
 *   ['each' => "expression", 'slots' => [] ] one entry per item of a list source; 'slots' maps paths relative
 *                                          to one entry ("name", "item") to sources of their own
 *   ['template' => value]                  a value in template syntax, used as given
 */
interface SlotSourcesInterface {

	/**
	 * @param string            $path     Slot path, e.g. "organization.address.postalCode".
	 * @param array<int,string> $types    The @type(s) of the object holding the value (may be empty).
	 * @param string            $property The property name ("postalCode").
	 * @param mixed             $example  The blueprint's example value at this path.
	 * @param bool              $entry    True for an entry of a list (type-level defaults do not apply again).
	 */
	public function lookup( string $path, array $types, string $property, mixed $example, bool $entry ): mixed;

	/**
	 * The sources for one entry of an "each" list, with paths relative to the entry.
	 *
	 * @param array<string,mixed> $slots Relative path => source.
	 */
	public function forEntries( array $slots ): self;

	/**
	 * The same sources without defaults: for a node about another page (a service an article links to), where
	 * this page's title or URL would be wrong.
	 */
	public function explicitOnly(): self;
}
