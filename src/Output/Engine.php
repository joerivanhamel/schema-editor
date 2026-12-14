<?php
/**
 * Applies every matching template to a graph.
 *
 * @package SchemaEditor
 */

declare(strict_types=1);

namespace JoeriVanhamel\SchemaEditor\Output;

use JoeriVanhamel\SchemaEditor\Render\Context;
use JoeriVanhamel\SchemaEditor\Render\Renderer;
use JoeriVanhamel\SchemaEditor\Template\PageTypeTemplatesInterface;
use JoeriVanhamel\SchemaEditor\Template\Repository;
use JoeriVanhamel\SchemaEditor\Template\RequestContext;
use JoeriVanhamel\SchemaEditor\Template\Targets;
use JoeriVanhamel\SchemaEditor\Template\Template;

/**
 * The one place templates meet a request: pick the ones that apply, render them in priority order, merge.
 *
 * The output mode ("rankmath" when the templates edit Rank Math's graph, "standalone" when the plugin prints its
 * own) decides which templates run: a template marked "output": "standalone" only builds what Rank Math would
 * otherwise provide, so it stays out of Rank Math's graph. Null means "every template" (the Preview, the CLI).
 */
final class Engine {

	public const MODE_RANKMATH   = 'rankmath';
	public const MODE_STANDALONE = 'standalone';

	/**
	 * @param PageTypeTemplatesInterface|null $pageTypes The template the site's mapping builds for a request.
	 */
	public function __construct(
		private readonly Repository $repository,
		private readonly Renderer $renderer,
		private readonly ?PageTypeTemplatesInterface $pageTypes = null
	) {
	}

	/**
	 * Templates that apply to the request, in the order they will run.
	 *
	 * @return array<int,Template>
	 */
	public function matching( RequestContext $request, ?string $mode = null ): array {
		$list = array_values(
			array_filter(
				$this->repository->all(),
				static fn( Template $t ): bool => ( null === $mode || $t->runsIn( $mode ) ) && Targets::applies( $t, $request )
			)
		);
		$page_type = $this->pageTypeTemplate( $request );
		if ( null !== $page_type && ( null === $mode || $page_type->runsIn( $mode ) ) ) {
			$list[] = $page_type;
			usort( $list, static fn( Template $a, Template $b ): int => [ $a->priority, $a->name ] <=> [ $b->priority, $b->name ] );
		}
		return $list;
	}

	/**
	 * The template the site's mapping builds for this request, if a page type matches it.
	 */
	public function pageTypeTemplate( RequestContext $request ): ?Template {
		return $this->pageTypes?->first( $request );
	}

	/**
	 * The graph the plugin prints on its own: every standalone template applied to an empty graph; when a page type
	 * applies, broken references and nodes left with only links are then removed (GraphPruner).
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public function standaloneGraph( RequestContext $request, Context $context ): array {
		$graph = $this->apply( [], $request, $context, self::MODE_STANDALONE );
		// Only a graph a page type took part in is pruned, so a site without a mapping prints what 0.2.0 printed.
		return null === $this->pageTypeTemplate( $request ) ? $graph : GraphPruner::prune( $graph );
	}

	/**
	 * Rendered operations for the request, template by template.
	 *
	 * @return array<int,array{template:Template,operations:array<int,array<string,mixed>>}>
	 */
	public function operations( RequestContext $request, Context $context, ?string $mode = null ): array {
		$out     = [];
		$context = $context->withRequest( $request );
		foreach ( $this->matching( $request, $mode ) as $template ) {
			$out[] = [
				'template'   => $template,
				'operations' => $this->renderer->render( $template, $context ),
			];
		}
		return $out;
	}

	/**
	 * The graph after every matching template has been applied.
	 *
	 * @param array<string,array<string,mixed>> $graph Keyed nodes to start from (Rank Math's, or empty).
	 * @return array<string,array<string,mixed>>
	 */
	public function apply( array $graph, RequestContext $request, Context $context, ?string $mode = null ): array {
		foreach ( $this->operations( $request, $context, $mode ) as $entry ) {
			$graph = GraphMerger::apply( $graph, $entry['operations'] );
		}
		return $graph;
	}
}
