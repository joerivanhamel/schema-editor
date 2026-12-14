<?php
/**
 * Turns a site's mapping into ordinary templates: one per page type, built from its blueprint.
 *
 * @package SchemaEditor
 */

declare(strict_types=1);

namespace JoeriVanhamel\SchemaEditor\Mapping;

use InvalidArgumentException;
use JoeriVanhamel\SchemaEditor\Blueprint\Changes;
use JoeriVanhamel\SchemaEditor\Blueprint\Compiler;
use JoeriVanhamel\SchemaEditor\Blueprint\Pack;
use JoeriVanhamel\SchemaEditor\Blueprint\SlotPath;
use JoeriVanhamel\SchemaEditor\Blueprint\SourceTable;
use JoeriVanhamel\SchemaEditor\Template\Template;

/**
 * Pure: no WordPress. For each page type: compile its blueprint against its slots, the site-wide slots and the
 * defaults, apply the site-wide changes and then its own, and wrap the nodes in a template document with the page
 * type's targets. The result runs through the same Renderer and graph rules as a hand-written template, which is
 * also what "make it my own" saves.
 */
final class MappingCompiler {

	public function __construct( private readonly Pack $pack, private readonly Defaults $defaults ) {
	}

	/**
	 * Every page type, compiled. A page type that cannot be built carries the reason instead of a template.
	 *
	 * @return array<int,array{id:string,label:string,template:?Template,error:?string}>
	 */
	public function compileAll( Mapping $mapping ): array {
		$out = [];
		foreach ( $mapping->pageTypes as $index => $page_type ) {
			try {
				$template = Template::fromArray( $this->document( $mapping, $page_type, $index ) );
				$error    = null;
			} catch ( InvalidArgumentException $e ) {
				$template = null;
				$error    = $e->getMessage();
			}
			$out[] = [
				'id'       => $page_type['id'],
				'label'    => $page_type['label'],
				'template' => $template,
				'error'    => $error,
			];
		}
		return $out;
	}

	/**
	 * The template document for one page type.
	 *
	 * @param array<string,mixed> $page_type A normalised page type from the mapping.
	 * @return array<string,mixed>
	 *
	 * @throws InvalidArgumentException When the blueprint is missing or a change cannot be applied.
	 */
	public function document( Mapping $mapping, array $page_type, int $index = 0 ): array {
		$blueprint = $this->pack->blueprint( (string) $page_type['blueprint'] );
		if ( null === $blueprint ) {
			throw new InvalidArgumentException( sprintf( 'The blueprint "%s" is not in the loaded blueprint pack.', $page_type['blueprint'] ) );
		}
		$sources = new SourceTable( $page_type['slots'], $mapping->siteSlots, $this->defaults->paths, $this->defaults->types );
		$nodes   = ( new Compiler( $this->defaults->required ) )->compile( $blueprint, $sources );
		$known   = array_values( SlotPath::nodeNames( is_array( $blueprint['@graph'] ?? null ) ? $blueprint['@graph'] : [] ) );
		$nodes   = Changes::apply( $nodes, $mapping->siteChanges, true, $known );
		$nodes   = Changes::apply( $nodes, $page_type['changes'], false, $known );
		return [
			'name'     => 'Blueprint: ' . $page_type['label'],
			'enabled'  => (bool) $page_type['enabled'],
			// Page types run first, in their own order, so a hand-written template (priority 10 by default) can
			// still edit what they built.
			'priority' => $index + 1,
			'output'   => Template::OUTPUT_STANDALONE,
			'targets'  => $page_type['targets'],
			'exclude'  => $page_type['exclude'],
			'nodes'    => $nodes,
		];
	}
}
