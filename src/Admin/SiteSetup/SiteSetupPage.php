<?php
/**
 * Schema Editor → Site setup: the screen that edits the site's mapping document.
 *
 * @package SchemaEditor
 */

declare(strict_types=1);

namespace JoeriVanhamel\SchemaEditor\Admin\SiteSetup;

use JoeriVanhamel\SchemaEditor\Blueprint\Pack;
use JoeriVanhamel\SchemaEditor\Blueprint\PackStore;
use JoeriVanhamel\SchemaEditor\Mapping\Advice;
use JoeriVanhamel\SchemaEditor\Mapping\Defaults;
use JoeriVanhamel\SchemaEditor\Mapping\Mapping;
use JoeriVanhamel\SchemaEditor\Mapping\MappingCompiler;
use JoeriVanhamel\SchemaEditor\Mapping\MappingStore;
use JoeriVanhamel\SchemaEditor\Output\Engine;
use JoeriVanhamel\SchemaEditor\Plugin;
use JoeriVanhamel\SchemaEditor\Settings;
use JoeriVanhamel\SchemaEditor\Template\Repository;

/**
 * Three views on one URL: the overview (site type, page types, the guide pack), one page type, and the site-wide
 * settings. The screen only reads and writes the mapping document, so what it saves is exactly what
 * `wp schema-editor mapping export` gives (no second truth). Saving goes through SetupActions.
 */
final class SiteSetupPage {

	public const SLUG = 'schema-editor-setup';

	public function __construct(
		private readonly MappingStore $mappings,
		private readonly PackStore $packs,
		private readonly Settings $settings
	) {
	}

	public function register(): void {
		add_action( 'admin_menu', [ $this, 'menu' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'assets' ] );
	}

	public function menu(): void {
		add_submenu_page(
			'edit.php?post_type=' . Repository::POST_TYPE,
			__( 'Site setup', 'schema-editor' ),
			__( 'Site setup', 'schema-editor' ),
			'manage_options',
			self::SLUG,
			[ $this, 'render' ]
		);
	}

	/**
	 * Where the result of the last change waits for this user.
	 */
	public static function noticeKey(): string {
		return 'schema_editor_setup_notice_' . get_current_user_id();
	}

	public static function url( array $args = [] ): string {
		return add_query_arg(
			array_merge(
				[
					'post_type' => Repository::POST_TYPE,
					'page'      => self::SLUG,
				],
				$args
			),
			admin_url( 'edit.php' )
		);
	}

	public function assets( string $hook ): void {
		if ( ! str_ends_with( $hook, '_page_' . self::SLUG ) ) {
			return;
		}
		$version = static fn( string $file ): string => defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ? (string) filemtime( SCHEMA_EDITOR_DIR . '/assets/' . $file ) : SCHEMA_EDITOR_VERSION;
		wp_enqueue_script( 'schema-editor-setup', plugins_url( 'assets/site-setup.js', SCHEMA_EDITOR_FILE ), [], $version( 'site-setup.js' ), true );
		wp_enqueue_style( 'schema-editor-setup', plugins_url( 'assets/site-setup.css', SCHEMA_EDITOR_FILE ), [], $version( 'site-setup.css' ) );
		wp_localize_script(
			'schema-editor-setup',
			'schemaEditorSetup',
			[
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( SetupPreview::NONCE ),
				'text'    => [
					'working'  => __( 'Building the preview…', 'schema-editor' ),
					'failed'   => __( 'The preview could not be built:', 'schema-editor' ),
					'empty'    => __( 'Empty on this page (left out of the graph)', 'schema-editor' ),
					'none'     => __( 'None.', 'schema-editor' ),
					'problems' => __( 'Checks against the guide', 'schema-editor' ),
					'graph'    => __( 'Graph', 'schema-editor' ),
					'applies'  => __( 'Page type the site gives this page:', 'schema-editor' ),
					'nothing'  => __( 'none of them', 'schema-editor' ),
					'confirm'  => __( 'Delete this page type? Its sources and changes are lost; the blueprint stays in the guide pack.', 'schema-editor' ),
					'badJson'  => __( 'This is not valid JSON, so nothing was saved yet. Correct it and save again.', 'schema-editor' ),
					'noSource' => __( 'You chose "Source" but gave none. Type or pick a source, or choose "Default".', 'schema-editor' ),
					'own'      => __( 'Turn this page type into an ordinary template? It stops following the guide and gets no guide updates. This cannot be turned back.', 'schema-editor' ),
				],
			]
		);
	}

	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'schema-editor' ) );
		}
		$notice = get_transient( self::noticeKey() );
		delete_transient( self::noticeKey() );
		[ $message, $is_error ] = is_array( $notice ) ? [ (string) ( $notice[0] ?? '' ), ! empty( $notice[1] ) ] : [ '', false ];
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- these only choose what to display.
		$view      = isset( $_GET['view'] ) ? sanitize_key( (string) wp_unslash( $_GET['view'] ) ) : '';
		$page_type = isset( $_GET['page_type'] ) ? sanitize_key( (string) wp_unslash( $_GET['page_type'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		echo '<div class="wrap se-setup"><h1>' . esc_html__( 'Site setup', 'schema-editor' ) . '</h1>';
		if ( '' !== $message ) {
			echo '<div class="notice ' . ( $is_error ? 'notice-error' : 'notice-success' ) . ' is-dismissible"><p>' . esc_html( $message ) . '</p></div>';
		}
		if ( '' !== $this->mappings->error() ) {
			echo '<div class="notice notice-error"><p>' . esc_html( sprintf( /* translators: %s: error */ __( 'The saved setup could not be read, so nothing from it is printed: %s', 'schema-editor' ), $this->mappings->error() ) ) . '</p></div>';
		}
		$editor = new PageTypeForm( $this->mappings->get(), $this->packs->get() );
		if ( 'site' === $view ) {
			$editor->renderSite();
		} elseif ( 'new' === $view ) {
			$editor->renderNew();
		} elseif ( '' !== $page_type ) {
			$editor->renderPageType( $page_type );
		} else {
			$this->renderOverview();
		}
		echo '</div>';
	}

	private function renderOverview(): void {
		$mapping = $this->mappings->get();
		$pack    = $this->packs->get();
		echo '<p>' . esc_html__( 'Choose which of the guide\'s blueprints each kind of page gets, and where each value comes from. The plugin then builds the structured data for every page. A value that is empty on a page is left out.', 'schema-editor' ) . '</p>';
		if ( Engine::MODE_STANDALONE !== Plugin::resolveMode( $this->settings ) ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Output is not set to the plugin\'s own graph, so page types do not run on the site yet. Choose "Standalone script" (or Automatic without Rank Math\'s Schema module) under Settings & Import.', 'schema-editor' ) . '</p></div>';
		}
		if ( $pack->isEmpty() ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'No guide pack is loaded, so there are no blueprints to choose from. Upload one below.', 'schema-editor' ) . '</p></div>';
		}

		echo '<h2>' . esc_html__( '1. Kind of site', 'schema-editor' ) . '</h2>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		SetupActions::fields( 'site_type' );
		echo '<label for="se_site_type">' . esc_html__( 'This site is', 'schema-editor' ) . '</label> <select id="se_site_type" name="site_type"><option value="">' . esc_html__( '— choose —', 'schema-editor' ) . '</option>';
		foreach ( $pack->siteTypes() as $site_type ) {
			echo '<option value="' . esc_attr( $site_type['id'] ) . '"' . selected( $mapping->siteType, $site_type['id'], false ) . '>' . esc_html( $site_type['title'] ) . '</option>';
		}
		echo '</select> ';
		submit_button( __( 'Save', 'schema-editor' ), 'secondary', 'submit', false );
		echo '<p class="description">' . esc_html__( 'This decides which blueprints are offered first and which home page the site-wide settings start from.', 'schema-editor' ) . '</p></form>';

		echo '<h2>' . esc_html__( '2. Site-wide: the organisation and the website', 'schema-editor' ) . '</h2>';
		echo '<p>' . esc_html__( 'The Organisation (or Person) and WebSite are the same on every page. Set where their values come from once.', 'schema-editor' ) . ' ';
		echo '<a class="button" href="' . esc_url( self::url( [ 'view' => 'site' ] ) ) . '">' . esc_html__( 'Edit site-wide settings', 'schema-editor' ) . '</a></p>';

		echo '<h2>' . esc_html__( '3. Page types', 'schema-editor' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Each page gets the first page type in this list whose "applies to" matches it, so put the most specific ones first.', 'schema-editor' ) . '</p>';
		$this->renderPageTypeTable( $mapping, $pack );
		$broken = array_filter( ( new MappingCompiler( $pack, Defaults::bundled() ) )->compileAll( $mapping ), static fn( array $r ): bool => null !== $r['error'] );
		if ( [] !== $broken ) {
			echo '<div class="notice notice-error inline"><p><strong>' . esc_html__( 'These page types cannot be built, so their pages get nothing from them:', 'schema-editor' ) . '</strong></p><ul class="se-advice">';
			foreach ( $broken as $result ) {
				echo '<li><a href="' . esc_url( self::url( [ 'page_type' => $result['id'] ] ) ) . '">' . esc_html( $result['label'] ) . '</a>: ' . esc_html( (string) $result['error'] ) . '</li>';
			}
			echo '</ul></div>';
		}
		echo '<p><a class="button button-primary" href="' . esc_url( self::url( [ 'view' => 'new' ] ) ) . '">' . esc_html__( 'Add a page type', 'schema-editor' ) . '</a></p>';

		$warnings = ( new Advice( $pack ) )->warnings( $mapping );
		if ( [] !== $warnings ) {
			echo '<h2>' . esc_html__( 'Advice', 'schema-editor' ) . '</h2><p class="description">' . esc_html__( 'Things the guide advises against. They are saved and used as you set them; you decide.', 'schema-editor' ) . '</p><ul class="se-advice">';
			foreach ( $warnings as $warning ) {
				$where = '' === $warning['pageType'] ? __( 'Site-wide', 'schema-editor' ) : $warning['pageType'];
				echo '<li><strong>' . esc_html( $where ) . ':</strong> ' . esc_html( $warning['message'] ) . '</li>';
			}
			echo '</ul>';
		}

		echo '<h2>' . esc_html__( '4. Guide pack', 'schema-editor' ) . '</h2>';
		$source = $pack->source();
		echo '<p>' . esc_html(
			$pack->isEmpty() ? __( 'None loaded.', 'schema-editor' ) : sprintf(
				/* translators: 1: where it comes from, 2: guide version, 3: number of site types */
				__( 'In use: %1$s, guide version %2$s, %3$d kinds of site.', 'schema-editor' ),
				'imported' === $this->packs->origin() ? __( 'an uploaded pack', 'schema-editor' ) : __( 'the pack that came with the plugin', 'schema-editor' ),
				substr( (string) ( $source['commit'] ?? '?' ), 0, 7 ),
				count( $pack->siteTypes() )
			)
		) . '</p>';
		if ( '' !== $this->packs->error() ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html( $this->packs->error() ) . '</p></div>';
		}
		echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		SetupActions::fields( 'pack_import' );
		echo '<label for="se_pack_file">' . esc_html__( 'Upload a newer pack (guide-pack.json)', 'schema-editor' ) . '</label> <input type="file" id="se_pack_file" name="schema_editor_pack" accept="application/json,.json" required> ';
		submit_button( __( 'Upload', 'schema-editor' ), 'secondary', 'submit', false );
		echo '<p class="description">' . esc_html__( 'Page types keep their sources and changes and pick up the guide\'s other changes.', 'schema-editor' ) . '</p></form>';
		if ( 'imported' === $this->packs->origin() ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			SetupActions::fields( 'pack_clear' );
			submit_button( __( 'Go back to the pack that came with the plugin', 'schema-editor' ), 'link', 'submit', false );
			echo '</form>';
		}
	}

	private function renderPageTypeTable( Mapping $mapping, Pack $pack ): void {
		if ( [] === $mapping->pageTypes ) {
			echo '<p>' . esc_html__( 'No page types yet.', 'schema-editor' ) . '</p>';
			return;
		}
		echo '<table class="widefat striped se-page-types"><thead><tr><th scope="col">' . esc_html__( 'Page type', 'schema-editor' ) . '</th><th scope="col">' . esc_html__( 'Blueprint', 'schema-editor' ) . '</th><th scope="col">' . esc_html__( 'Applies to', 'schema-editor' ) . '</th><th scope="col">' . esc_html__( 'Order and actions', 'schema-editor' ) . '</th></tr></thead><tbody>';
		$last = count( $mapping->pageTypes ) - 1;
		foreach ( $mapping->pageTypes as $index => $page_type ) {
			$id = (string) $page_type['id'];
			echo '<tr><td><a href="' . esc_url( self::url( [ 'page_type' => $id ] ) ) . '"><strong>' . esc_html( (string) $page_type['label'] ) . '</strong></a>' . ( $page_type['enabled'] ? '' : ' <span class="se-badge">' . esc_html__( 'off', 'schema-editor' ) . '</span>' ) . '</td>';
			echo '<td>' . esc_html( $pack->blueprintTitle( (string) $page_type['blueprint'] ) ) . '<br><code>' . esc_html( (string) $page_type['blueprint'] ) . '</code></td>';
			echo '<td>' . esc_html( PageTypeForm::describeTargets( $page_type['targets'] ) ) . ( [] !== $page_type['exclude'] ? '<br><small>' . esc_html( sprintf( /* translators: %s: excluded targets */ __( 'except %s', 'schema-editor' ), PageTypeForm::describeTargets( $page_type['exclude'] ) ) ) . '</small>' : '' ) . '</td><td class="se-actions">';
			foreach ( [
				[ 'move', -1, __( 'Up', 'schema-editor' ), 0 === $index, sprintf( /* translators: %s: page type */ __( 'Move %s up', 'schema-editor' ), $page_type['label'] ) ],
				[ 'move', 1, __( 'Down', 'schema-editor' ), $last === $index, sprintf( /* translators: %s: page type */ __( 'Move %s down', 'schema-editor' ), $page_type['label'] ) ],
			] as [ $action, $step, $label, $disabled, $aria ] ) {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
				SetupActions::fields( $action );
				echo '<input type="hidden" name="page_type" value="' . esc_attr( $id ) . '"><input type="hidden" name="step" value="' . esc_attr( (string) $step ) . '">';
				echo '<button type="submit" class="button button-small" aria-label="' . esc_attr( $aria ) . '"' . disabled( $disabled, true, false ) . '>' . esc_html( $label ) . '</button></form>';
			}
			echo '<a class="button button-small" href="' . esc_url( self::url( [ 'page_type' => $id ] ) ) . '">' . esc_html__( 'Edit', 'schema-editor' ) . '</a>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" data-se-confirm="confirm">';
			SetupActions::fields( 'delete' );
			echo '<input type="hidden" name="page_type" value="' . esc_attr( $id ) . '"><button type="submit" class="button button-small button-link-delete" aria-label="' . esc_attr( sprintf( /* translators: %s: page type */ __( 'Delete %s', 'schema-editor' ), $page_type['label'] ) ) . '">' . esc_html__( 'Delete', 'schema-editor' ) . '</button></form>';
			echo '</td></tr>';
		}
		echo '</tbody></table>';
	}
}
