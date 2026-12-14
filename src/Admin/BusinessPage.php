<?php
/**
 * Schema Editor → Business details: the business's own facts, so the structured data needs no other plugin.
 *
 * @package SchemaEditor
 */

declare(strict_types=1);

namespace JoeriVanhamel\SchemaEditor\Admin;

use JoeriVanhamel\SchemaEditor\Business\BusinessDetails;
use JoeriVanhamel\SchemaEditor\Template\Repository;

/**
 * A Settings API page (capability manage_options; WordPress checks the nonce on options.php). Every field is
 * optional: an empty one is left out of the structured data. Only fill in what the site itself shows.
 */
final class BusinessPage {

	private const SLUG  = 'schema-editor-business';
	private const GROUP = 'schema_editor_business';

	public function register(): void {
		add_action( 'admin_menu', [ $this, 'menu' ] );
		add_action( 'admin_init', [ $this, 'registerSetting' ] );
	}

	public function menu(): void {
		add_submenu_page(
			'edit.php?post_type=' . Repository::POST_TYPE,
			__( 'Business details', 'schema-editor' ),
			__( 'Business details', 'schema-editor' ),
			'manage_options',
			self::SLUG,
			[ $this, 'render' ]
		);
	}

	public function registerSetting(): void {
		register_setting(
			self::GROUP,
			BusinessDetails::OPTION,
			[
				'type'              => 'array',
				'sanitize_callback' => [ BusinessDetails::class, 'sanitize' ],
				'default'           => [],
			]
		);
	}

	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$stored = get_option( BusinessDetails::OPTION, [] );
		$stored = is_array( $stored ) ? $stored : [];
		echo '<div class="wrap"><h1>' . esc_html__( 'Business details', 'schema-editor' ) . '</h1>';
		settings_errors();
		echo '<p>' . esc_html__( 'The facts about the business that the structured data uses on every page (the Organisation). Fill in only what the site itself shows, word for word: structured data must match the visible page. An empty field is left out.', 'schema-editor' ) . '</p>';
		echo '<p class="description">' . esc_html__( 'In Site setup and templates these are read as business.name, business.phone and so on. Where a field is empty, the blueprints fall back to Rank Math\'s settings (if Rank Math is installed) and then to WordPress\'s site title.', 'schema-editor' ) . '</p>';
		echo '<form method="post" action="options.php">';
		settings_fields( self::GROUP );
		echo '<table class="form-table" role="presentation"><tbody>';
		foreach ( BusinessDetails::FIELDS as $key => $label ) {
			$id    = 'se_business_' . $key;
			$name  = BusinessDetails::OPTION . '[' . $key . ']';
			$value = (string) ( $stored[ $key ] ?? '' );
			echo '<tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label></th><td>';
			if ( in_array( $key, [ 'description', 'profiles', 'opening_hours' ], true ) ) {
				echo '<textarea id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" rows="4" class="large-text">' . esc_textarea( $value ) . '</textarea>';
			} else {
				$type = 'email' === $key ? 'email' : 'text';
				echo '<input type="' . esc_attr( $type ) . '" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '" class="regular-text">';
			}
			if ( 'logo' === $key ) {
				echo '<p class="description">' . esc_html__( 'The logo\'s ID or address from the Media Library (open the image there and copy "File URL").', 'schema-editor' ) . '</p>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';
		submit_button();
		echo '</form></div>';
	}
}
