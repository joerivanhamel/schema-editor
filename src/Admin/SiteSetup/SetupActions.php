<?php
/**
 * What the Site setup forms do when submitted: each one changes the mapping document (or the guide pack) and
 * returns to the screen with a message.
 *
 * @package SchemaEditor
 */

declare(strict_types=1);

namespace JoeriVanhamel\SchemaEditor\Admin\SiteSetup;

use InvalidArgumentException;
use JoeriVanhamel\SchemaEditor\Blueprint\PackStore;
use JoeriVanhamel\SchemaEditor\Blueprint\Slots;
use JoeriVanhamel\SchemaEditor\Mapping\Mapping;
use JoeriVanhamel\SchemaEditor\Mapping\MappingStore;
use JoeriVanhamel\SchemaEditor\Mapping\OwnCopy;
use JoeriVanhamel\SchemaEditor\Template\Repository;

/**
 * One admin-post action; the form's "do" field says which change. Every change checks manage_options and a nonce
 * of its own, and goes through Mapping's validation, so the screen can store nothing the JSON import would refuse.
 */
final class SetupActions {

	public const ACTION = 'schema_editor_setup';

	private const DOES = [ 'site_type', 'add', 'save', 'save_site', 'move', 'delete', 'own', 'pack_import', 'pack_clear' ];

	public function __construct(
		private readonly MappingStore $mappings,
		private readonly PackStore $packs,
		private readonly Repository $repository
	) {
	}

	public function register(): void {
		add_action( 'admin_post_' . self::ACTION, [ $this, 'handle' ] );
	}

	/**
	 * The hidden fields a form needs: the action, which change, and its nonce.
	 */
	public static function fields( string $do ): void {
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '"><input type="hidden" name="do" value="' . esc_attr( $do ) . '">';
		wp_nonce_field( self::ACTION . '_' . $do, '_se_nonce' );
	}

	public function handle(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'schema-editor' ), 403 );
		}
		$do = sanitize_key( (string) wp_unslash( $_POST['do'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce for this "do" is checked on the next line.
		if ( ! in_array( $do, self::DOES, true ) ) {
			wp_die( esc_html__( 'Unknown request.', 'schema-editor' ), 400 );
		}
		check_admin_referer( self::ACTION . '_' . $do, '_se_nonce' );
		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sources and JSON are kept as typed and validated by Mapping; ids are sanitize_key'd.
		$post = wp_unslash( $_POST );
		// phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$id = sanitize_key( (string) ( $post['page_type'] ?? '' ) );
		// A form that arrives without its last field was cut short by the server (PHP's max_input_vars); saving it
		// would overwrite the parts that did not arrive.
		if ( in_array( $do, [ 'save', 'save_site' ], true ) && empty( $post['se_complete'] ) ) {
			self::back( __( 'Not saved: the server received only part of the form. Ask the host to raise PHP\'s max_input_vars (3000 is enough), or use WP-CLI.', 'schema-editor' ), 'save' === $do ? [ 'page_type' => $id ] : [ 'view' => 'site' ], true );
		}
		try {
			match ( $do ) {
				'site_type'   => $this->saveMapping( $this->mappings->get()->withSiteType( sanitize_key( (string) ( $post['site_type'] ?? '' ) ) ), __( 'Kind of site saved.', 'schema-editor' ) ),
				'add'         => $this->add( $post ),
				'save'        => $this->save( $id, $post ),
				'save_site'   => $this->saveSite( $post ),
				'move'        => $this->saveMapping( $this->mappings->get()->moved( $id, (int) ( $post['step'] ?? 0 ) < 0 ? -1 : 1 ), __( 'Order saved.', 'schema-editor' ) ),
				'delete'      => $this->saveMapping( $this->mappings->get()->without( $id ), __( 'Page type deleted.', 'schema-editor' ) ),
				'own'         => $this->own( $id ),
				'pack_import' => $this->importPack(),
				'pack_clear'  => $this->clearPack(),
			};
		} catch ( InvalidArgumentException $e ) {
			$back = in_array( $do, [ 'save' ], true ) ? [ 'page_type' => $id ] : ( 'save_site' === $do ? [ 'view' => 'site' ] : ( 'add' === $do ? [ 'view' => 'new' ] : [] ) );
			self::back( sprintf( /* translators: %s: error */ __( 'Not saved: %s', 'schema-editor' ), $e->getMessage() ), $back, true );
		}
	}

	/**
	 * @param array<string,mixed> $post Form.
	 *
	 * @throws InvalidArgumentException When the page type is not valid.
	 */
	private function add( array $post ): never {
		$mapping = $this->mappings->get();
		$label   = sanitize_text_field( (string) ( $post['label'] ?? '' ) );
		$id      = $mapping->newId( $label );
		$mapping = $mapping->withPageType(
			[
				'id'        => $id,
				'label'     => $label,
				'blueprint' => sanitize_text_field( (string) ( $post['blueprint'] ?? '' ) ),
				'targets'   => self::targets( $post, 'targets' ),
			]
		);
		$this->mappings->save( $mapping );
		self::back( __( 'Page type added. Now choose where its values come from.', 'schema-editor' ), [ 'page_type' => $id ] );
	}

	/**
	 * @param array<string,mixed> $post Form.
	 *
	 * @throws InvalidArgumentException When the page type is not valid.
	 */
	private function save( string $id, array $post ): never {
		$mapping = $this->mappings->get();
		$current = $mapping->pageType( $id );
		if ( null === $current ) {
			throw new InvalidArgumentException( __( 'That page type does not exist (any more).', 'schema-editor' ) );
		}
		$blueprint = sanitize_text_field( (string) ( $post['blueprint'] ?? '' ) );
		$examples  = $this->examples( $blueprint );
		$shown     = (array) ( $post['shown'] ?? [] );
		$mapping   = $mapping->withPageType(
			[
				'id'        => $id,
				'label'     => sanitize_text_field( (string) ( $post['label'] ?? '' ) ),
				'blueprint' => $blueprint,
				'enabled'   => ! empty( $post['enabled'] ),
				'targets'   => self::targets( $post, 'targets' ),
				'exclude'   => self::targets( $post, 'exclude' ),
				'slots'     => FormReader::merge( $current['slots'], FormReader::slots( (array) ( $post['slots'] ?? [] ), $examples ), $shown ),
				'changes'   => self::changes( $post, (array) ( $current['changes']['remove'] ?? [] ), $shown ),
			]
		);
		$this->mappings->save( $mapping );
		self::back( __( 'Page type saved.', 'schema-editor' ), [ 'page_type' => $id ] );
	}

	/**
	 * @param array<string,mixed> $post Form.
	 *
	 * @throws InvalidArgumentException When a source or change is not valid.
	 */
	private function saveSite( array $post ): never {
		$mapping = $this->mappings->get();
		$home    = SlotTable::homeBlueprint( $this->packs->get()->siteTypes(), $mapping->siteType );
		$shown   = (array) ( $post['shown'] ?? [] );
		$mapping = $mapping->withSite(
			FormReader::merge( $mapping->siteSlots, FormReader::slots( (array) ( $post['slots'] ?? [] ), $this->examples( $home ) ), $shown ),
			self::changes( $post, (array) ( $mapping->siteChanges['remove'] ?? [] ), $shown )
		);
		$this->mappings->save( $mapping );
		self::back( __( 'Site-wide settings saved.', 'schema-editor' ), [ 'view' => 'site' ] );
	}

	/**
	 * @throws InvalidArgumentException When the page type cannot be built.
	 */
	private function own( string $id ): never {
		$made = ( new OwnCopy( $this->mappings, $this->packs, $this->repository ) )->make( $id );
		self::back( sprintf( /* translators: 1: template name, 2: post ID */ __( 'Template "%1$s" (#%2$d) created and the page type removed. Edit it under Schema Editor; it no longer gets guide updates.', 'schema-editor' ), $made['name'], $made['postId'] ) );
	}

	/**
	 * @throws InvalidArgumentException When the file is not a valid pack.
	 */
	private function importPack(): never {
		$file = $_FILES['schema_editor_pack'] ?? null; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput -- nonce checked in handle(); read as a local file below.
		if ( ! is_array( $file ) || empty( $file['tmp_name'] ) || ! is_uploaded_file( $file['tmp_name'] ) ) {
			throw new InvalidArgumentException( __( 'No file received.', 'schema-editor' ) );
		}
		$pack = $this->packs->import( (string) file_get_contents( $file['tmp_name'] ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- uploaded file.
		do_action( 'schema_editor_mapping_saved' ); // compiled page types depend on the pack too
		self::back( sprintf( /* translators: %s: guide version */ __( 'Guide pack loaded (guide version %s).', 'schema-editor' ), (string) ( $pack->source()['commit'] ?? '?' ) ) );
	}

	private function clearPack(): never {
		$this->packs->clear();
		do_action( 'schema_editor_mapping_saved' );
		self::back( __( 'Back to the guide pack that came with the plugin.', 'schema-editor' ) );
	}

	private function saveMapping( Mapping $mapping, string $message ): never {
		$this->mappings->save( $mapping );
		self::back( $message );
	}

	/**
	 * @param array<string,mixed> $post Form.
	 * @param array<int,mixed>    $stored_removed Removals saved before.
	 * @param array<int,mixed>    $shown Paths the form showed.
	 * @return array<string,mixed>
	 *
	 * @throws InvalidArgumentException When the added nodes are not JSON.
	 */
	private static function changes( array $post, array $stored_removed, array $shown ): array {
		return FormReader::changes(
			FormReader::mergeRemoved( $stored_removed, (array) ( $post['remove'] ?? [] ), $shown ),
			(array) ( $post['set_path'] ?? [] ),
			(array) ( $post['set_kind'] ?? [] ),
			(array) ( $post['set_value'] ?? [] ),
			(string) ( $post['add_json'] ?? '' )
		);
	}

	/**
	 * @param array<string,mixed> $post Form.
	 * @return array<int,array<string,string>>
	 */
	private static function targets( array $post, string $name ): array {
		$rows = (array) ( $post[ $name ] ?? [] );
		return FormReader::targets( array_map( 'sanitize_key', (array) ( $rows['type'] ?? [] ) ), array_map( 'sanitize_text_field', (array) ( $rows['value'] ?? [] ) ) );
	}

	/**
	 * The guide's example value per slot path, so a fixed "189" is stored as the number the guide uses.
	 *
	 * @return array<string,mixed>
	 */
	private function examples( string $blueprint_id ): array {
		$blueprint = '' === $blueprint_id ? null : $this->packs->get()->blueprint( $blueprint_id );
		if ( null === $blueprint ) {
			return [];
		}
		return array_column( Slots::of( $blueprint ), 'example', 'path' );
	}

	/**
	 * @param array<string,string> $args Query arguments for the screen.
	 */
	private static function back( string $message, array $args = [], bool $error = false ): never {
		// The message travels in a short-lived transient for this user, not in the address, so nobody can send an
		// administrator a link that shows a notice of their choosing.
		set_transient( SiteSetupPage::noticeKey(), [ $message, $error ], MINUTE_IN_SECONDS );
		wp_safe_redirect( SiteSetupPage::url( $args ) );
		exit;
	}
}
