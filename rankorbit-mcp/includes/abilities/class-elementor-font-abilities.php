<?php
/**
 * Elementor Pro custom-fonts MCP abilities.
 *
 * Four tools — list-custom-fonts, get-custom-font (read), create-custom-font
 * (write) and delete-custom-font (destructive) — over Elementor Pro's custom
 * fonts (the elementor_font post type). When Elementor Pro custom fonts are not
 * present the tools report that cleanly. Writes require manage_options.
 *
 * @package EMCP_Tools
 * @since   3.32.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and implements the Elementor custom-font abilities.
 *
 * @since 3.32.0
 */
class EMCP_Tools_Elementor_Font_Abilities {

	const CPT       = 'elementor_font';
	const FILES_KEY = 'elementor_font_files';

	/** @since 3.32.0 @var string[] */
	private $ability_names = array();

	/** @since 3.32.0 @return string[] */
	public function get_ability_names(): array {
		return $this->ability_names;
	}

	/** @since 3.32.0 */
	public function register(): void {
		$this->register_list_fonts();
		$this->register_get_font();
		$this->register_create_font();
		$this->register_delete_font();
	}

	public function can_read(): bool {
		return current_user_can( 'edit_posts' );
	}
	public function can_manage(): bool {
		return current_user_can( 'manage_options' );
	}

	private function available(): bool {
		return post_type_exists( self::CPT );
	}

	// -------------------------------------------------------------------
	// list-custom-fonts
	// -------------------------------------------------------------------

	private function register_list_fonts(): void {
		$this->ability_names[] = 'emcp-tools/list-custom-fonts';
		emcp_tools_register_ability(
			'emcp-tools/list-custom-fonts',
			array(
				'label'               => __( 'List Custom Fonts', 'emcp-tools' ),
				'description'         => __( 'Lists Elementor Pro custom fonts: id, family name and how many weight/style variations each has. Requires Elementor Pro.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				'execute_callback'    => array( $this, 'execute_list_fonts' ),
				'permission_callback' => array( $this, 'can_read' ),
				'input_schema'        => array( 'type' => 'object', 'properties' => array() ),
				'output_schema'       => array( 'type' => 'object', 'properties' => array(
					'available' => array( 'type' => 'boolean' ),
					'fonts'     => array( 'type' => 'array', 'items' => array( 'type' => 'object' ) ),
				) ),
				'meta'                => array( 'annotations' => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ), 'show_in_rest' => true ),
			)
		);
	}

	/**
	 * @param array $input
	 * @return array
	 */
	public function execute_list_fonts( $input ): array {
		if ( ! $this->available() ) {
			return array( 'available' => false, 'fonts' => array() );
		}
		$posts = get_posts( array(
			'post_type'      => self::CPT,
			'post_status'    => 'any',
			'posts_per_page' => 200,
			'orderby'        => 'title',
			'order'          => 'ASC',
		) );
		$rows = array();
		foreach ( (array) $posts as $p ) {
			$files = get_post_meta( $p->ID, self::FILES_KEY, true );
			$rows[] = array(
				'id'         => (int) $p->ID,
				'family'     => (string) $p->post_title,
				'variations' => is_array( $files ) ? count( $files ) : 0,
			);
		}
		return array( 'available' => true, 'fonts' => $rows );
	}

	// -------------------------------------------------------------------
	// get-custom-font
	// -------------------------------------------------------------------

	private function register_get_font(): void {
		$this->ability_names[] = 'emcp-tools/get-custom-font';
		emcp_tools_register_ability(
			'emcp-tools/get-custom-font',
			array(
				'label'               => __( 'Get Custom Font', 'emcp-tools' ),
				'description'         => __( 'Returns one Elementor Pro custom font: family name and its variations (weight, style and file URLs). Requires Elementor Pro.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				'execute_callback'    => array( $this, 'execute_get_font' ),
				'permission_callback' => array( $this, 'can_read' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array( 'id' => array( 'type' => 'integer', 'description' => __( 'Font (post) ID.', 'emcp-tools' ) ) ),
					'required'   => array( 'id' ),
				),
				'output_schema'       => array( 'type' => 'object' ),
				'meta'                => array( 'annotations' => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ), 'show_in_rest' => true ),
			)
		);
	}

	/**
	 * @param array $input
	 * @return array|\WP_Error
	 */
	public function execute_get_font( $input ) {
		if ( ! $this->available() ) {
			return new \WP_Error( 'not_available', __( 'Elementor Pro custom fonts are not available on this site.', 'emcp-tools' ) );
		}
		$id = absint( $input['id'] ?? 0 );
		$p  = $id ? get_post( $id ) : null;
		if ( ! $p || self::CPT !== $p->post_type ) {
			return new \WP_Error( 'font_not_found', __( 'Custom font not found.', 'emcp-tools' ) );
		}
		$files = get_post_meta( $id, self::FILES_KEY, true );
		return array(
			'id'         => $id,
			'family'     => (string) $p->post_title,
			'variations' => is_array( $files ) ? array_values( $files ) : array(),
		);
	}

	// -------------------------------------------------------------------
	// create-custom-font
	// -------------------------------------------------------------------

	private function register_create_font(): void {
		$this->ability_names[] = 'emcp-tools/create-custom-font';
		emcp_tools_register_ability(
			'emcp-tools/create-custom-font',
			array(
				'label'               => __( 'Create Custom Font', 'emcp-tools' ),
				'description'         => __( 'Registers an Elementor Pro custom font from already-uploaded font files. Provide a family name and one or more variations, each with a weight, style and file URLs (woff2, woff, ttf, svg, eot). The files must already exist in the Media Library; this tool does not upload them. Requires Elementor Pro.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				'execute_callback'    => array( $this, 'execute_create_font' ),
				'permission_callback' => array( $this, 'can_manage' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'family'     => array( 'type' => 'string', 'description' => __( 'The font family name.', 'emcp-tools' ) ),
						'variations' => array(
							'type'        => 'array',
							'description' => __( 'One entry per weight/style, each: weight (e.g. 400), style (normal/italic), and URLs woff2/woff/ttf/svg/eot.', 'emcp-tools' ),
							'items'       => array( 'type' => 'object' ),
						),
					),
					'required'   => array( 'family', 'variations' ),
				),
				'output_schema'       => array( 'type' => 'object' ),
				'meta'                => array( 'annotations' => array( 'readonly' => false, 'destructive' => false, 'idempotent' => false ), 'show_in_rest' => true ),
			)
		);
	}

	/**
	 * @param array $input
	 * @return array|\WP_Error
	 */
	public function execute_create_font( $input ) {
		if ( ! $this->available() ) {
			return new \WP_Error( 'not_available', __( 'Elementor Pro custom fonts are not available on this site.', 'emcp-tools' ) );
		}
		$family = sanitize_text_field( (string) ( $input['family'] ?? '' ) );
		if ( '' === $family ) {
			return new \WP_Error( 'missing_params', __( 'A font "family" is required.', 'emcp-tools' ) );
		}
		$variations = (array) ( $input['variations'] ?? array() );
		if ( empty( $variations ) ) {
			return new \WP_Error( 'missing_params', __( 'At least one variation is required.', 'emcp-tools' ) );
		}

		$files = array();
		foreach ( $variations as $v ) {
			$v   = (array) $v;
			$row = array(
				'font_weight' => isset( $v['weight'] ) ? sanitize_text_field( (string) $v['weight'] ) : '400',
				'font_style'  => isset( $v['style'] ) ? sanitize_text_field( (string) $v['style'] ) : 'normal',
			);
			foreach ( array( 'woff2', 'woff', 'ttf', 'svg', 'eot' ) as $fmt ) {
				if ( ! empty( $v[ $fmt ] ) ) {
					$row[ $fmt ] = esc_url_raw( (string) $v[ $fmt ] );
				}
			}
			$files[] = $row;
		}

		$post_id = wp_insert_post( array(
			'post_title'  => $family,
			'post_type'   => self::CPT,
			'post_status' => 'publish',
		), true );
		if ( is_wp_error( $post_id ) || ! $post_id ) {
			return is_wp_error( $post_id ) ? $post_id : new \WP_Error( 'create_failed', __( 'The font could not be created.', 'emcp-tools' ) );
		}
		$post_id = (int) $post_id;
		update_post_meta( $post_id, self::FILES_KEY, $files );

		return array( 'id' => $post_id, 'family' => $family, 'variations' => count( $files ), 'created' => true );
	}

	// -------------------------------------------------------------------
	// delete-custom-font
	// -------------------------------------------------------------------

	private function register_delete_font(): void {
		$this->ability_names[] = 'emcp-tools/delete-custom-font';
		emcp_tools_register_ability(
			'emcp-tools/delete-custom-font',
			array(
				'label'               => __( 'Delete Custom Font', 'emcp-tools' ),
				'description'         => __( 'Deletes an Elementor Pro custom font. By default it is trashed, pass force true to delete it permanently. Requires Elementor Pro.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				'execute_callback'    => array( $this, 'execute_delete_font' ),
				'permission_callback' => array( $this, 'can_manage' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'id'    => array( 'type' => 'integer', 'description' => __( 'Font (post) ID.', 'emcp-tools' ) ),
						'force' => array( 'type' => 'boolean', 'description' => __( 'Permanently delete. Default: false.', 'emcp-tools' ) ),
					),
					'required'   => array( 'id' ),
				),
				'output_schema'       => array( 'type' => 'object', 'properties' => array(
					'id' => array( 'type' => 'integer' ), 'deleted' => array( 'type' => 'boolean' ),
				) ),
				'meta'                => array( 'annotations' => array( 'readonly' => false, 'destructive' => true, 'idempotent' => false ), 'show_in_rest' => true ),
			)
		);
	}

	/**
	 * @param array $input
	 * @return array|\WP_Error
	 */
	public function execute_delete_font( $input ) {
		if ( ! $this->available() ) {
			return new \WP_Error( 'not_available', __( 'Elementor Pro custom fonts are not available on this site.', 'emcp-tools' ) );
		}
		$id = absint( $input['id'] ?? 0 );
		$p  = $id ? get_post( $id ) : null;
		if ( ! $p || self::CPT !== $p->post_type ) {
			return new \WP_Error( 'font_not_found', __( 'Custom font not found.', 'emcp-tools' ) );
		}
		$res = wp_delete_post( $id, ! empty( $input['force'] ) );
		return array( 'id' => $id, 'deleted' => (bool) $res );
	}
}
