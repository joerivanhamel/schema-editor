<?php
/**
 * The Site setup preview: one page type, as saved, built for one page.
 *
 * @package SchemaEditor
 */

declare(strict_types=1);

namespace JoeriVanhamel\SchemaEditor\Admin\SiteSetup;

use InvalidArgumentException;
use JoeriVanhamel\SchemaEditor\Admin\Preview;
use JoeriVanhamel\SchemaEditor\Blueprint\PackStore;
use JoeriVanhamel\SchemaEditor\Blueprint\SourceTable;
use JoeriVanhamel\SchemaEditor\Mapping\Defaults;
use JoeriVanhamel\SchemaEditor\Mapping\MappingCompiler;
use JoeriVanhamel\SchemaEditor\Mapping\MappingStore;
use JoeriVanhamel\SchemaEditor\Output\Engine;
use JoeriVanhamel\SchemaEditor\Output\GraphChecks;
use JoeriVanhamel\SchemaEditor\Output\GraphMerger;
use JoeriVanhamel\SchemaEditor\Output\GraphPruner;
use JoeriVanhamel\SchemaEditor\Render\Context;
use JoeriVanhamel\SchemaEditor\Render\Expression;
use JoeriVanhamel\SchemaEditor\Render\Renderer;
use JoeriVanhamel\SchemaEditor\Render\WordPressResolver;
use JoeriVanhamel\SchemaEditor\Template\Template;
use WP_Post;

/**
 * AJAX. Builds the page type even when the page is not one it applies to (so a page type can be tried before its
 * targets are right) and says which page type the site actually gives that page. Returns the graph, the slots that
 * came out empty, and the guide's structural checks.
 */
final class SetupPreview {

	public const NONCE  = 'schema_editor_setup_preview';
	public const ACTION = 'schema_editor_setup_preview';

	public function __construct(
		private readonly MappingStore $mappings,
		private readonly PackStore $packs,
		private readonly Engine $engine
	) {
	}

	public function register(): void {
		add_action( 'wp_ajax_' . self::ACTION, [ $this, 'handle' ] );
	}

	public function handle(): void {
		check_ajax_referer( self::NONCE, 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'Not allowed.', 'schema-editor' ) ], 403 );
		}
		$target  = sanitize_text_field( (string) wp_unslash( $_POST['target'] ?? '' ) );
		$id      = sanitize_key( (string) wp_unslash( $_POST['page_type'] ?? '' ) );
		$post_id = is_numeric( $target ) ? (int) $target : (int) url_to_postid( $target );
		$post    = $post_id ? get_post( $post_id ) : null;
		if ( ! $post instanceof WP_Post ) {
			wp_send_json_error( [ 'message' => __( 'No post or page found for that ID or address.', 'schema-editor' ) ] );
		}
		$mapping   = $this->mappings->get();
		$page_type = $mapping->pageType( $id );
		if ( null === $page_type ) {
			wp_send_json_error( [ 'message' => __( 'Save the page type first.', 'schema-editor' ) ] );
		}
		$pack     = $this->packs->get();
		$defaults = Defaults::bundled();
		$index    = (int) array_search( $id, array_column( $mapping->pageTypes, 'id' ), true );
		try {
			$template = Template::fromArray( ( new MappingCompiler( $pack, $defaults ) )->document( $mapping, $page_type, $index ) );
		} catch ( InvalidArgumentException $e ) {
			wp_send_json_error( [ 'message' => $e->getMessage() ] );
		}
		$request  = Preview::requestFor( $post );
		$context  = ( new Context( $post ) )->withRequest( $request );
		$resolver = new WordPressResolver();
		$graph    = array_values( GraphPruner::prune( GraphMerger::apply( [], ( new Renderer( $resolver ) )->render( $template, $context ) ) ) );
		$applies  = $this->engine->pageTypeTemplate( $request );

		$empty     = [];
		$blueprint = $pack->blueprint( (string) $page_type['blueprint'] );
		if ( null !== $blueprint ) {
			$rows       = SlotTable::rows( $blueprint, $pack->picks(), $page_type['slots'], $mapping->siteSlots, $defaults, (array) ( $page_type['changes']['remove'] ?? [] ) );
			$expression = new Expression( $resolver );
			$empty      = EmptySlots::find(
				$rows,
				new SourceTable( $page_type['slots'], $mapping->siteSlots, $defaults->paths, $defaults->types ),
				static fn( string $source ): mixed => $expression->evaluate( $source, $context )
			);
		}
		wp_send_json_success(
			[
				'applies'  => null === $applies ? '' : $applies->name,
				'graph'    => [
					'@context' => 'https://schema.org',
					'@graph'   => $graph,
				],
				'empty'    => $empty,
				'problems' => GraphChecks::problems( $graph ),
			]
		);
	}
}
