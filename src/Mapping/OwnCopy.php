<?php
/**
 * "Make it my own": turns a page type into an ordinary template that no longer follows the guide.
 *
 * @package SchemaEditor
 */

declare(strict_types=1);

namespace JoeriVanhamel\SchemaEditor\Mapping;

use InvalidArgumentException;
use JoeriVanhamel\SchemaEditor\Blueprint\PackStore;
use JoeriVanhamel\SchemaEditor\Template\Repository;

/**
 * Shared by WP-CLI (`mapping own`) and the Site setup screen. The template is saved first and the page type removed
 * only after that worked, so a failure never loses the page type.
 */
final class OwnCopy {

	public function __construct(
		private readonly MappingStore $mappings,
		private readonly PackStore $packs,
		private readonly Repository $repository
	) {
	}

	/**
	 * @return array{postId:int,name:string}
	 *
	 * @throws InvalidArgumentException When there is no such page type or it cannot be built.
	 */
	public function make( string $id ): array {
		$mapping   = $this->mappings->get();
		$page_type = $mapping->pageType( $id );
		if ( null === $page_type ) {
			throw new InvalidArgumentException( sprintf( 'There is no page type "%s".', $id ) );
		}
		$index    = (int) array_search( $id, array_column( $mapping->pageTypes, 'id' ), true );
		$document = ( new MappingCompiler( $this->packs->get(), Defaults::bundled() ) )->document( $mapping, $page_type, $index );
		// A name of its own, so it is not mistaken for the page type it came from.
		$document['name'] = $page_type['label'] . ' (own copy)';
		$post_id          = $this->repository->save( $document );
		$this->mappings->save( $mapping->without( $id ) );
		return [
			'postId' => $post_id,
			'name'   => $document['name'],
		];
	}
}
