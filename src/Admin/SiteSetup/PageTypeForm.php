<?php
/**
 * The Site setup forms: add a page type, edit one, and edit the site-wide settings.
 *
 * @package SchemaEditor
 */

declare(strict_types=1);

namespace JoeriVanhamel\SchemaEditor\Admin\SiteSetup;

use JoeriVanhamel\SchemaEditor\Blueprint\Pack;
use JoeriVanhamel\SchemaEditor\Blueprint\SlotPath;
use JoeriVanhamel\SchemaEditor\Mapping\Advice;
use JoeriVanhamel\SchemaEditor\Mapping\Defaults;
use JoeriVanhamel\SchemaEditor\Mapping\Mapping;
use JoeriVanhamel\SchemaEditor\Mapping\MappingCompiler;
use JoeriVanhamel\SchemaEditor\Mapping\SourceCatalogue;
use JoeriVanhamel\SchemaEditor\Mapping\SourceFacts;
use JoeriVanhamel\SchemaEditor\Template\Targets;

/**
 * Output only: every value is escaped where it is printed. The slot table lists every part of the blueprint, so any
 * part can be given a source, switched off or removed; "Add or change parts" sets any path and adds whole nodes.
 */
final class PageTypeForm {

	private const PICK_HELP = [
		'Core'     => 'The guide always includes this.',
		'Option'   => 'Include it when the page shows it.',
		'Sign-off' => 'The guide asks for sign-off before including this.',
		'Never'    => 'The guide advises never to include this.',
	];

	private const TARGET_LABELS = [
		'all'               => 'Every page',
		'singular'          => 'Any single post or page',
		'post_type'         => 'Single posts of type',
		'page_template'     => 'Pages using template',
		'post'              => 'One post (ID)',
		'slug'              => 'Post with slug',
		'term'              => 'Posts with term (taxonomy:slug)',
		'front_page'        => 'The home page',
		'posts_page'        => 'The blog page',
		'post_type_archive' => 'Archive of post type',
		'taxonomy'          => 'Term archives of taxonomy',
		'search'            => 'Search results',
		'404'               => 'Page not found',
		'author'            => 'Author archives',
	];

	public function __construct( private readonly Mapping $mapping, private readonly Pack $pack ) {
	}

	/**
	 * Targets in words, for the overview.
	 *
	 * @param array<int,array<string,mixed>> $targets Targets.
	 */
	public static function describeTargets( array $targets ): string {
		if ( [] === $targets ) {
			return __( 'nothing yet', 'schema-editor' );
		}
		return implode(
			'; ',
			array_map(
				static fn( array $t ): string => ( self::TARGET_LABELS[ $t['type'] ] ?? $t['type'] ) . ( isset( $t['value'] ) && '' !== (string) $t['value'] ? ' ' . $t['value'] : '' ),
				$targets
			)
		);
	}

	public function renderNew(): void {
		$this->back();
		echo '<h2>' . esc_html__( 'Add a page type', 'schema-editor' ) . '</h2>';
		if ( $this->pack->isEmpty() ) {
			echo '<p>' . esc_html__( 'Load a guide pack first.', 'schema-editor' ) . '</p>';
			return;
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		SetupActions::fields( 'add' );
		echo '<table class="form-table" role="presentation"><tbody>';
		echo '<tr><th scope="row"><label for="se_label">' . esc_html__( 'Name', 'schema-editor' ) . '</label></th><td><input type="text" class="regular-text" id="se_label" name="label" required placeholder="' . esc_attr__( 'Service pages', 'schema-editor' ) . '"></td></tr>';
		echo '<tr><th scope="row"><label for="se_blueprint">' . esc_html__( 'Blueprint', 'schema-editor' ) . '</label></th><td>';
		$this->blueprintSelect( '' );
		echo '</td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Applies to', 'schema-editor' ) . '</th><td>';
		$this->targetRows( 'targets', [], 'se_targets' );
		echo '</td></tr></tbody></table>';
		submit_button( __( 'Add and choose sources', 'schema-editor' ) );
		echo '</form>';
		$this->datalists();
	}

	public function renderPageType( string $id ): void {
		$this->back();
		$page_type = $this->mapping->pageType( $id );
		if ( null === $page_type ) {
			echo '<p>' . esc_html__( 'That page type does not exist (any more).', 'schema-editor' ) . '</p>';
			return;
		}
		echo '<h2>' . esc_html( sprintf( /* translators: %s: page type */ __( 'Page type: %s', 'schema-editor' ), $page_type['label'] ) ) . '</h2>';
		$blueprint = $this->pack->blueprint( (string) $page_type['blueprint'] );
		foreach ( ( new MappingCompiler( $this->pack, Defaults::bundled() ) )->compileAll( $this->mapping ) as $result ) {
			if ( $result['id'] === $id && null !== $result['error'] ) {
				echo '<div class="notice notice-error inline"><p>' . esc_html( sprintf( /* translators: %s: reason */ __( 'This page type cannot be built, so its pages get nothing from it: %s', 'schema-editor' ), $result['error'] ) ) . '</p></div>';
			}
		}
		$this->advice( $id );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="se-form">';
		SetupActions::fields( 'save' );
		echo '<input type="hidden" name="page_type" value="' . esc_attr( $id ) . '">';
		echo '<table class="form-table" role="presentation"><tbody>';
		echo '<tr><th scope="row"><label for="se_label">' . esc_html__( 'Name', 'schema-editor' ) . '</label></th><td><input type="text" class="regular-text" id="se_label" name="label" required value="' . esc_attr( (string) $page_type['label'] ) . '"></td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'In use', 'schema-editor' ) . '</th><td><label><input type="checkbox" name="enabled" value="1"' . checked( (bool) $page_type['enabled'], true, false ) . '> ' . esc_html__( 'Build structured data for these pages', 'schema-editor' ) . '</label></td></tr>';
		echo '<tr><th scope="row"><label for="se_blueprint">' . esc_html__( 'Blueprint', 'schema-editor' ) . '</label></th><td>';
		$this->blueprintSelect( (string) $page_type['blueprint'] );
		echo '<p class="description">' . esc_html__( 'Changing it keeps your sources; ones the new blueprint has no place for are reported under Advice.', 'schema-editor' ) . '</p></td></tr>';
		echo '<tr><th scope="row">' . esc_html__( 'Applies to', 'schema-editor' ) . '</th><td>';
		$this->targetRows( 'targets', $page_type['targets'], 'se_targets' );
		echo '</td></tr><tr><th scope="row">' . esc_html__( 'Except', 'schema-editor' ) . '</th><td>';
		$this->targetRows( 'exclude', $page_type['exclude'], 'se_exclude' );
		echo '</td></tr></tbody></table>';
		if ( null === $blueprint ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html__( 'This blueprint is not in the loaded guide pack, so there are no parts to show.', 'schema-editor' ) . '</p></div>';
		} else {
			$removed = (array) ( $page_type['changes']['remove'] ?? [] );
			$rows    = SlotTable::rows( $blueprint, $this->pack->picks(), $page_type['slots'], $this->mapping->siteSlots, Defaults::bundled(), $removed );
			$this->nodeTypes( $blueprint );
			$this->slotTable( $rows, $removed );
		}
		$this->changeRows( (array) $page_type['changes'] );
		echo '<input type="hidden" name="se_complete" value="1">';
		submit_button( __( 'Save page type', 'schema-editor' ) );
		echo '</form>';
		$this->previewBox( $id );
		echo '<h2>' . esc_html__( 'Make it my own', 'schema-editor' ) . '</h2>';
		echo '<p>' . esc_html__( 'Turns this page type into an ordinary template you edit as code. It no longer follows the guide and gets no guide updates.', 'schema-editor' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" data-se-confirm="own">';
		SetupActions::fields( 'own' );
		echo '<input type="hidden" name="page_type" value="' . esc_attr( $id ) . '">';
		submit_button( __( 'Make it my own', 'schema-editor' ), 'secondary', 'submit', false );
		echo '</form>';
		$this->datalists( (string) ( $page_type['targets'][0]['value'] ?? '' ) );
	}

	public function renderSite(): void {
		$this->back();
		echo '<h2>' . esc_html__( 'Site-wide settings', 'schema-editor' ) . '</h2>';
		echo '<p>' . esc_html__( 'Sources set here fill the same parts on every page type, unless a page type sets its own. Removed parts are removed everywhere.', 'schema-editor' ) . '</p>';
		$home      = SlotTable::homeBlueprint( $this->pack->siteTypes(), $this->mapping->siteType );
		$blueprint = '' === $home ? null : $this->pack->blueprint( $home );
		$this->advice( '' );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="se-form">';
		SetupActions::fields( 'save_site' );
		if ( null === $blueprint ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Choose the kind of site first: its home page blueprint lists the site-wide parts.', 'schema-editor' ) . '</p></div>';
		} else {
			echo '<p class="description">' . esc_html( sprintf( /* translators: %s: blueprint title */ __( 'Parts taken from the blueprint "%s".', 'schema-editor' ), $this->pack->blueprintTitle( $home ) ) ) . '</p>';
			$removed = (array) ( $this->mapping->siteChanges['remove'] ?? [] );
			$rows    = SlotTable::rows( $blueprint, $this->pack->picks(), $this->mapping->siteSlots, [], Defaults::bundled(), $removed, true );
			$this->nodeTypes( $blueprint, true );
			$this->slotTable( $rows, $removed );
		}
		$this->changeRows( $this->mapping->siteChanges );
		echo '<input type="hidden" name="se_complete" value="1">';
		submit_button( __( 'Save site-wide settings', 'schema-editor' ) );
		echo '</form>';
		$this->datalists();
	}

	/**
	 * The nodes of a blueprint with their types: the types are those of the guide's example business, so a site
	 * that is a different kind of business sets its own (organization.@type) under "Add or change parts".
	 *
	 * @param array<string,mixed> $blueprint Guide document.
	 */
	private function nodeTypes( array $blueprint, bool $site_only = false ): void {
		$nodes = is_array( $blueprint['@graph'] ?? null ) ? $blueprint['@graph'] : [];
		$names = SlotPath::nodeNames( $nodes );
		$keep  = $site_only ? array_unique( array_map( static fn( array $r ): string => SlotPath::split( (string) $r['path'] )[0], SlotTable::rows( $blueprint, [], [], [], new Defaults(), [], true ) ) ) : null;
		$items = [];
		foreach ( $nodes as $index => $node ) {
			$name = $names[ $index ] ?? '';
			if ( ! is_array( $node ) || ( null !== $keep && ! in_array( $name, $keep, true ) ) ) {
				continue;
			}
			$items[] = '<li><code>' . esc_html( $name ) . '</code>: ' . esc_html( implode( ', ', (array) ( $node['@type'] ?? [] ) ) ) . '</li>';
		}
		echo '<h3>' . esc_html__( 'Nodes and their types', 'schema-editor' ) . '</h3><ul class="se-advice">' . implode( '', $items ) . '</ul>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- each item escaped above.
		echo '<p class="description">' . esc_html__( 'These are the types of the guide\'s example business. If this site is a different kind, set its own type under "Add or change parts", for example organization.@type as LegalService.', 'schema-editor' ) . '</p>';
	}

	private function back(): void {
		echo '<p><a href="' . esc_url( SiteSetupPage::url() ) . '">&larr; ' . esc_html__( 'Back to Site setup', 'schema-editor' ) . '</a></p>';
	}

	private function advice( string $page_type ): void {
		$warnings = array_filter( ( new Advice( $this->pack ) )->warnings( $this->mapping ), static fn( array $w ): bool => $w['pageType'] === $page_type );
		if ( [] === $warnings ) {
			return;
		}
		echo '<div class="notice notice-warning inline"><p><strong>' . esc_html__( 'Advice (saved as you set it; you decide):', 'schema-editor' ) . '</strong></p><ul class="se-advice">';
		foreach ( $warnings as $warning ) {
			echo '<li>' . esc_html( $warning['message'] ) . '</li>';
		}
		echo '</ul></div>';
	}

	private function blueprintSelect( string $current ): void {
		echo '<select id="se_blueprint" name="blueprint" required><option value="">' . esc_html__( '— choose —', 'schema-editor' ) . '</option>';
		$site_types = $this->pack->siteTypes();
		usort( $site_types, fn( array $a, array $b ): int => (int) ( $b['id'] === $this->mapping->siteType ) <=> (int) ( $a['id'] === $this->mapping->siteType ) );
		foreach ( $site_types as $site_type ) {
			echo '<optgroup label="' . esc_attr( $site_type['title'] ) . '">';
			foreach ( $site_type['blueprints'] as $blueprint ) {
				echo '<option value="' . esc_attr( $blueprint['id'] ) . '"' . selected( $current, $blueprint['id'], false ) . '>' . esc_html( $blueprint['title'] ) . '</option>';
			}
			echo '</optgroup>';
		}
		if ( '' !== $current && null === $this->pack->blueprint( $current ) ) {
			echo '<option value="' . esc_attr( $current ) . '" selected>' . esc_html( $current . ' ' . __( '(not in the pack)', 'schema-editor' ) ) . '</option>';
		}
		echo '</select>';
	}

	/**
	 * @param array<int,array<string,mixed>> $targets Current targets.
	 */
	private function targetRows( string $name, array $targets, string $id ): void {
		$targets[] = [ 'type' => '' ];
		echo '<fieldset id="' . esc_attr( $id ) . '" class="se-rows"><legend class="screen-reader-text">' . esc_html( 'targets' === $name ? __( 'Applies to', 'schema-editor' ) : __( 'Except', 'schema-editor' ) ) . '</legend>';
		foreach ( $targets as $index => $target ) {
			$type  = (string) ( $target['type'] ?? '' );
			$field = $id . '_' . $index;
			echo '<p class="se-row"><label class="screen-reader-text" for="' . esc_attr( $field ) . '">' . esc_html__( 'Kind of page', 'schema-editor' ) . '</label><select id="' . esc_attr( $field ) . '" name="' . esc_attr( $name ) . '[type][]"><option value="">' . esc_html__( '— none —', 'schema-editor' ) . '</option>';
			foreach ( Targets::TYPES as $option ) {
				echo '<option value="' . esc_attr( $option ) . '"' . selected( $type, $option, false ) . '>' . esc_html( self::TARGET_LABELS[ $option ] ?? $option ) . '</option>';
			}
			echo '</select> <label class="screen-reader-text" for="' . esc_attr( $field . '_v' ) . '">' . esc_html__( 'Value', 'schema-editor' ) . '</label><input type="text" id="' . esc_attr( $field . '_v' ) . '" name="' . esc_attr( $name ) . '[value][]" value="' . esc_attr( (string) ( $target['value'] ?? '' ) ) . '" list="se-target-values" placeholder="' . esc_attr__( 'value, where needed', 'schema-editor' ) . '"></p>';
		}
		echo '<button type="button" class="button button-small" data-se-add-row="' . esc_attr( $id ) . '">' . esc_html__( 'Add another', 'schema-editor' ) . '</button></fieldset>';
	}

	/**
	 * @param array<int,array<string,mixed>> $rows    SlotTable rows.
	 * @param array<int,string>              $removed Paths removed in this view.
	 */
	private function slotTable( array $rows, array $removed ): void {
		echo '<h3>' . esc_html__( 'Where each value comes from', 'schema-editor' ) . '</h3>';
		echo '<p class="description">' . esc_html__( 'Leave "Default" to use the source shown under the field. Type a source or pick one from the list (start typing to filter). "Fixed" prints what you type (a {{ placeholder }} in it is still filled in): use it for codes and constants (GBP, NewCondition), and keep facts about the business in a field or setting that the site shows. Tick "Remove" to leave a part out completely.', 'schema-editor' ) . '</p>';
		echo '<table class="widefat se-slots"><thead><tr><th scope="col">' . esc_html__( 'Part', 'schema-editor' ) . '</th><th scope="col">' . esc_html__( 'Guide', 'schema-editor' ) . '</th><th scope="col">' . esc_html__( 'Guide example', 'schema-editor' ) . '</th><th scope="col">' . esc_html__( 'Source', 'schema-editor' ) . '</th><th scope="col">' . esc_html__( 'Remove', 'schema-editor' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $index => $row ) {
			$path  = (string) $row['path'];
			$field = 'se_slot_' . $index;
			$class = 'se-depth-' . min( 4, (int) $row['depth'] ) . ( $row['removed'] ? ' se-removed' : '' ) . ( 'Never' === $row['pick'] ? ' se-never' : '' );
			echo '<tr class="' . esc_attr( $class ) . '"><th scope="row"><input type="hidden" name="shown[]" value="' . esc_attr( $path ) . '"><span class="se-prop">' . esc_html( (string) $row['property'] ) . '</span><br><code>' . esc_html( $path ) . '</code></th>';
			echo '<td>' . ( '' !== $row['pick'] ? '<span class="se-pick se-pick-' . esc_attr( sanitize_html_class( strtolower( (string) $row['pick'] ) ) ) . '" title="' . esc_attr( self::PICK_HELP[ $row['pick'] ] ?? '' ) . '">' . esc_html( (string) $row['pick'] ) . '</span>' : '' ) . '</td>';
			echo '<td class="se-example">' . esc_html( mb_strimwidth( (string) $row['example'], 0, 80, '…' ) ) . '</td><td>';
			if ( 'object' === $row['kind'] ) {
				echo '<span class="description">' . esc_html__( 'A group of the parts below.', 'schema-editor' ) . '</span>';
			} else {
				[ $kind, $value ] = $row['field'];
				echo '<label class="screen-reader-text" for="' . esc_attr( $field ) . '">' . esc_html( sprintf( /* translators: %s: slot path */ __( 'How %s is filled', 'schema-editor' ), $path ) ) . '</label>';
				echo '<select id="' . esc_attr( $field ) . '" name="slots[' . esc_attr( $path ) . '][kind]" data-se-kind>';
				foreach ( [
					'default' => __( 'Default', 'schema-editor' ),
					'source'  => __( 'Source', 'schema-editor' ),
					'fixed'   => __( 'Fixed', 'schema-editor' ),
					'json'    => __( 'Advanced (JSON)', 'schema-editor' ),
					'off'     => __( 'Off', 'schema-editor' ),
				] as $option => $label ) {
					echo '<option value="' . esc_attr( $option ) . '"' . selected( $kind, $option, false ) . '>' . esc_html( $label ) . '</option>';
				}
				echo '</select> <label class="screen-reader-text" for="' . esc_attr( $field . '_v' ) . '">' . esc_html( sprintf( /* translators: %s: slot path */ __( 'Source for %s', 'schema-editor' ), $path ) ) . '</label>';
				echo '<input type="text" class="regular-text code" id="' . esc_attr( $field . '_v' ) . '" name="slots[' . esc_attr( $path ) . '][value]" value="' . esc_attr( $value ) . '" list="se-sources">';
				if ( '' !== $row['stored'] ) {
					echo '<input type="hidden" name="slots[' . esc_attr( $path ) . '][was]" value="' . esc_attr( (string) $row['stored'] ) . '">';
				}
				$hint = '' !== $row['inherited'] ? sprintf( /* translators: %s: source */ __( 'Site-wide: %s', 'schema-editor' ), $row['inherited'] ) : ( '' !== $row['default'] ? sprintf( /* translators: %s: source */ __( 'Default: %s', 'schema-editor' ), $row['default'] ) : __( 'No default: empty until you choose a source.', 'schema-editor' ) );
				echo '<br><small class="description">' . esc_html( $hint ) . '</small>';
			}
			echo '</td><td><label><input type="checkbox" name="remove[]" value="' . esc_attr( $path ) . '"' . checked( (bool) $row['removed'], true, false ) . '><span class="screen-reader-text">' . esc_html( sprintf( /* translators: %s: slot path */ __( 'Remove %s', 'schema-editor' ), $path ) ) . '</span></label></td></tr>';
		}
		echo '</tbody></table>';
		// Removed parts the table has no row for (a link such as provider, or a part of an earlier blueprint), so
		// every removal can be seen and undone; and a field to remove any part by its path.
		$others = array_values( array_diff( array_map( 'strval', $removed ), array_column( $rows, 'path' ) ) );
		echo '<fieldset class="se-rows"><legend><strong>' . esc_html__( 'Other parts to leave out', 'schema-editor' ) . '</strong></legend>';
		foreach ( $others as $index => $path ) {
			echo '<p class="se-row"><input type="hidden" name="shown[]" value="' . esc_attr( $path ) . '"><label><input type="checkbox" name="remove[]" value="' . esc_attr( $path ) . '" checked> <code>' . esc_html( $path ) . '</code></label></p>';
		}
		echo '<p class="se-row"><label for="se_remove_more">' . esc_html__( 'Leave out another part by its path (a link such as service.provider, or a whole node such as breadcrumb):', 'schema-editor' ) . '</label><br><input type="text" class="regular-text code" id="se_remove_more" name="remove[]" value=""></p></fieldset>';
	}

	/**
	 * @param array<string,mixed> $changes Stored changes.
	 */
	private function changeRows( array $changes ): void {
		echo '<h3>' . esc_html__( 'Add or change parts', 'schema-editor' ) . '</h3>';
		echo '<p class="description">' . esc_html__( 'Set any part, including one the blueprint does not have (organization.slogan) or a different type (service.@type). A source is written as in the table; "Fixed" is printed as typed.', 'schema-editor' ) . '</p>';
		$rows   = FormReader::setRows( is_array( $changes['set'] ?? null ) ? $changes['set'] : [] );
		$rows[] = [ '', 'source', '' ];
		echo '<fieldset id="se_set" class="se-rows"><legend class="screen-reader-text">' . esc_html__( 'Set parts', 'schema-editor' ) . '</legend>';
		foreach ( $rows as $index => [ $path, $kind, $value ] ) {
			$field = 'se_set_' . $index;
			echo '<p class="se-row"><label class="screen-reader-text" for="' . esc_attr( $field ) . '">' . esc_html__( 'Part (path)', 'schema-editor' ) . '</label><input type="text" class="code" id="' . esc_attr( $field ) . '" name="set_path[]" value="' . esc_attr( $path ) . '" placeholder="organization.slogan"> ';
			echo '<label class="screen-reader-text" for="' . esc_attr( $field . '_k' ) . '">' . esc_html__( 'Kind', 'schema-editor' ) . '</label><select id="' . esc_attr( $field . '_k' ) . '" name="set_kind[]">';
			foreach ( [
				'source' => __( 'Source', 'schema-editor' ),
				'fixed'  => __( 'Fixed', 'schema-editor' ),
				'json'   => __( 'Advanced (JSON)', 'schema-editor' ),
			] as $option => $label ) {
				echo '<option value="' . esc_attr( $option ) . '"' . selected( $kind, $option, false ) . '>' . esc_html( $label ) . '</option>';
			}
			echo '</select> <label class="screen-reader-text" for="' . esc_attr( $field . '_v' ) . '">' . esc_html__( 'Value', 'schema-editor' ) . '</label><input type="text" class="regular-text code" id="' . esc_attr( $field . '_v' ) . '" name="set_value[]" value="' . esc_attr( $value ) . '" list="se-sources"></p>';
		}
		echo '<button type="button" class="button button-small" data-se-add-row="se_set">' . esc_html__( 'Add another', 'schema-editor' ) . '</button></fieldset>';
		$add = $changes['add'] ?? [];
		echo '<p><label for="se_add"><strong>' . esc_html__( 'Add whole nodes', 'schema-editor' ) . '</strong></label><br><span class="description">' . esc_html__( 'JSON in the template syntax, one node or a list. Give each node an @id such as {{page.url}}#faq so others can point to it.', 'schema-editor' ) . '</span></p>';
		echo '<textarea id="se_add" name="add_json" class="large-text code" rows="6">' . esc_textarea( [] === $add ? '' : (string) wp_json_encode( $add, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ) . '</textarea>';
	}

	private function previewBox( string $id ): void {
		echo '<h2 id="se-preview-title">' . esc_html__( 'Preview', 'schema-editor' ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Builds this page type, as last saved, for one page. Check every value against what the page shows: structured data must match the visible page.', 'schema-editor' ) . '</p>';
		echo '<p><label for="se_preview_target">' . esc_html__( 'Post ID or address', 'schema-editor' ) . '</label> <input type="text" id="se_preview_target" class="regular-text"> ';
		echo '<button type="button" class="button" id="se_preview_run" data-page-type="' . esc_attr( $id ) . '">' . esc_html__( 'Preview', 'schema-editor' ) . '</button></p>';
		echo '<div id="se_preview_output" aria-live="polite"></div>';
	}

	/**
	 * The lists behind the source and target value fields: every source this site offers, and its post types,
	 * templates and taxonomies.
	 */
	private function datalists( string $post_type = '' ): void {
		$facts = SourceFacts::gather( post_type_exists( $post_type ) ? $post_type : '' );
		echo '<datalist id="se-sources">';
		foreach ( SourceCatalogue::build( $facts ) as $group ) {
			foreach ( $group['sources'] as $source ) {
				echo '<option value="' . esc_attr( $source['expression'] ) . '" label="' . esc_attr( $group['group'] . ': ' . $source['label'] ) . '"></option>';
			}
		}
		echo '</datalist><datalist id="se-target-values">';
		foreach ( array_keys( (array) $facts['postTypes'] ) as $name ) {
			echo '<option value="' . esc_attr( (string) $name ) . '"></option>';
		}
		foreach ( array_keys( (array) $facts['taxonomies'] ) as $name ) {
			echo '<option value="' . esc_attr( (string) $name ) . '"></option>';
		}
		foreach ( array_keys( wp_get_theme()->get_page_templates() ) as $file ) {
			echo '<option value="' . esc_attr( basename( (string) $file ) ) . '"></option>';
		}
		echo '</datalist>';
	}
}
