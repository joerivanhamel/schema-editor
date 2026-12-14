<?php
/**
 * The site's page types as templates, compiled once and cached until the mapping or the pack changes.
 *
 * @package SchemaEditor
 */

declare(strict_types=1);

namespace JoeriVanhamel\SchemaEditor\Mapping;

use InvalidArgumentException;
use JoeriVanhamel\SchemaEditor\Blueprint\PackStore;
use JoeriVanhamel\SchemaEditor\Template\PageTypeTemplatesInterface;
use JoeriVanhamel\SchemaEditor\Template\RequestContext;
use JoeriVanhamel\SchemaEditor\Template\Targets;
use JoeriVanhamel\SchemaEditor\Template\Template;

/**
 * Compiling needs the blueprint pack (about 360 KB of JSON), so the compiled template documents are kept in a
 * transient keyed by the mapping, the pack's fingerprint and the plugin version; any change gives a new key and
 * a fresh compile, and saving the mapping or loading a pack deletes the transient outright.
 */
final class CompiledPageTypes implements PageTypeTemplatesInterface {

	public const TRANSIENT = 'schema_editor_compiled_page_types';

	/** @var array<int,Template>|null */
	private ?array $templates = null;

	public function __construct( private readonly MappingStore $mappings, private readonly PackStore $packs ) {
	}

	public function register(): void {
		add_action( 'schema_editor_mapping_saved', [ $this, 'forget' ] );
	}

	public function forget(): void {
		delete_transient( self::TRANSIENT );
		$this->templates = null;
	}

	public function first( RequestContext $request ): ?Template {
		return self::firstMatching( $this->all(), $request );
	}

	/**
	 * The first enabled template in the list whose targets match the request.
	 *
	 * @param array<int,Template> $templates In the mapping's order.
	 */
	public static function firstMatching( array $templates, RequestContext $request ): ?Template {
		foreach ( $templates as $template ) {
			if ( $template->enabled && Targets::applies( $template, $request ) ) {
				return $template;
			}
		}
		return null;
	}

	/**
	 * Every page type that could be built, in the mapping's order.
	 *
	 * @return array<int,Template>
	 */
	public function all(): array {
		if ( null !== $this->templates ) {
			return $this->templates;
		}
		$mapping = $this->mappings->get();
		if ( [] === $mapping->pageTypes ) {
			return $this->templates = [];
		}
		$key    = md5( MappingStore::encode( $mapping ) . '|' . ( defined( 'SCHEMA_EDITOR_VERSION' ) ? SCHEMA_EDITOR_VERSION : '' ) . '|' . $this->packs->fingerprint() );
		$cached = get_transient( self::TRANSIENT );
		if ( is_array( $cached ) && ( $cached['key'] ?? '' ) === $key && is_array( $cached['documents'] ?? null ) ) {
			return $this->templates = self::parse( $cached['documents'] );
		}
		$documents = [];
		foreach ( ( new MappingCompiler( $this->packs->get(), Defaults::bundled() ) )->compileAll( $mapping ) as $result ) {
			if ( null !== $result['template'] ) {
				$documents[] = $result['template']->toArray();
			}
		}
		set_transient(
			self::TRANSIENT,
			[
				'key'       => $key,
				'documents' => $documents,
			],
			DAY_IN_SECONDS
		);
		return $this->templates = self::parse( $documents );
	}

	/**
	 * @param array<int,mixed> $documents Template documents.
	 * @return array<int,Template>
	 */
	private static function parse( array $documents ): array {
		$out = [];
		foreach ( $documents as $document ) {
			if ( ! is_array( $document ) ) {
				continue;
			}
			try {
				$out[] = Template::fromArray( $document );
			} catch ( InvalidArgumentException ) {
				// A cached document that no longer parses (plugin updated in between): skip it; the next save
				// or version change recompiles.
				continue;
			}
		}
		return $out;
	}
}
