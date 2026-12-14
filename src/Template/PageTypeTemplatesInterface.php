<?php
/**
 * Where the Engine finds the template a site's mapping builds for a request.
 *
 * @package SchemaEditor
 */

declare(strict_types=1);

namespace JoeriVanhamel\SchemaEditor\Template;

/**
 * A page gets at most one blueprint graph (rulebook G-13): the first page type, in the mapping's order, whose
 * targets match it.
 */
interface PageTypeTemplatesInterface {

	public function first( RequestContext $request ): ?Template;
}
