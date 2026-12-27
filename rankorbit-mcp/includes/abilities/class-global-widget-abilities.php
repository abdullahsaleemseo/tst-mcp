<?php
/**
 * Elementor Pro global-widgets MCP abilities.
 *
 * Three tools — list-global-widgets, get-global-widget (read) and
 * delete-global-widget (destructive) — over Elementor Pro global widgets,
 * which are stored as elementor_library posts of template type "widget".
 * When none exist the read tools simply return an empty list.
 *
 * @package EMCP_Tools
 * @since   3.32.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and implements the Elementor global-widget abilities.
 *
 * @since 3.32.0
 */
class EMCP_Tools_Global_Widget_Abilities {

	const CPT = 'elementor_library';

	/** @since 3.32.0 @var string[] */
	private $ability_names = array();

	/** @since 3.32.0 @return string[] */
	public function get_ability_names(): array {
		return $this->ability_names;
	}

	/** @since 3.32.0 */
	public function register(): void {
		$this->register_list();
		$this->register_get();
		$this->register_delete();
	}

	public function can_read(): bool {
		return current_user_can( 'edit_posts' );
	}
	public function can_manage(): bool {
		return current_user_can( 'edit_posts' );
	}

	/** @return string[] The template types that mean "global widget". */
	private static function types(): array {
		return array( 'widget', 'global-widget' );
	}

	private function is_global_widget( int $id ): bool {
		$p = get_post( $id );
		if ( ! $p || self::CPT !== $p->post_type ) {
			return false;
		}
		$type = (string) get_post_meta( $id, '_elementor_template_type', true );
		return in_array( $type, self::types(), true );
	}

	// -------------------------------------------------------------------
	// list-global-widgets
	// -------------------------------------------------------------------

	private function register_list(): void {
		$this->ability_names[] = 'emcp-tools/list-global-widgets';
		emcp_tools_register_ability(
			'emcp-tools/list-global-widgets',
			array(
				'label'               => __( 'List Global Widgets', 'emcp-tools' ),
				'description'         => __( 'Lists Elementor Pro global widgets (reusable widgets saved once and used across pages): id, title and date. Requires Elementor Pro.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				'execute_callback'    => array( $this, 'execute_list' ),
				'permission_callback' => array( $this, 'can_read' ),
				'input_schema'        => array( 'type' => 'object', 'properties' => array() ),
				'output_schema'       => array( 'type' => 'object', 'properties' => array(
					'available' => array( 'type' => 'boolean' ),
					'widgets'   => array( 'type' => 'array', 'items' => array( 'type' => 'object' ) ),
				) ),
				'meta'                => array( 'annotations' => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ), 'show_in_rest' => true ),
			)
		);
	}

	/**
	 * @param array $input
	 * @return array
	 */
	public function execute_list( $input ): array {
		if ( ! post_type_exists( self::CPT ) ) {
			return array( 'available' => false, 'widgets' => array() );
		}
		$posts = get_posts( array(
			'post_type'      => self::CPT,
			'post_status'    => 'any',
			'posts_per_page' => 200,
			'orderby'        => 'title',
			'order'          => 'ASC',
			'meta_query'     => array(
				array(
					'key'     => '_elementor_template_type',
					'value'   => self::types(),
					'compare' => 'IN',
				),
			),
		) );
		$rows = array();
		foreach ( (array) $posts as $p ) {
			$rows[] = array(
				'id'    => (int) $p->ID,
				'title' => (string) $p->post_title,
				'date'  => (string) $p->post_date,
			);
		}
		return array( 'available' => true, 'widgets' => $rows );
	}

	// -------------------------------------------------------------------
	// get-global-widget
	// -------------------------------------------------------------------

	private function register_get(): void {
		$this->ability_names[] = 'emcp-tools/get-global-widget';
		emcp_tools_register_ability(
			'emcp-tools/get-global-widget',
			array(
				'label'               => __( 'Get Global Widget', 'emcp-tools' ),
				'description'         => __( 'Returns one Elementor Pro global widget: its title and its Elementor element data (the saved widget definition). Requires Elementor Pro.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				'execute_callback'    => array( $this, 'execute_get' ),
				'permission_callback' => array( $this, 'can_read' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array( 'id' => array( 'type' => 'integer', 'description' => __( 'Global widget (post) ID.', 'emcp-tools' ) ) ),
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
	public function execute_get( $input ) {
		$id = absint( $input['id'] ?? 0 );
		if ( ! $id || ! $this->is_global_widget( $id ) ) {
			return new \WP_Error( 'widget_not_found', __( 'Global widget not found.', 'emcp-tools' ) );
		}
		$p    = get_post( $id );
		$data = get_post_meta( $id, '_elementor_data', true );
		$decoded = is_string( $data ) ? json_decode( $data, true ) : $data;
		return array(
			'id'    => $id,
			'title' => (string) $p->post_title,
			'data'  => ( null === $decoded ) ? array() : $decoded,
		);
	}

	// -------------------------------------------------------------------
	// delete-global-widget
	// -------------------------------------------------------------------

	private function register_delete(): void {
		$this->ability_names[] = 'emcp-tools/delete-global-widget';
		emcp_tools_register_ability(
			'emcp-tools/delete-global-widget',
			array(
				'label'               => __( 'Delete Global Widget', 'emcp-tools' ),
				'description'         => __( 'Deletes an Elementor Pro global widget. By default it is trashed, pass force true to delete it permanently. Pages using it will fall back to their own copy. Requires Elementor Pro.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				'execute_callback'    => array( $this, 'execute_delete' ),
				'permission_callback' => array( $this, 'can_manage' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'id'    => array( 'type' => 'integer', 'description' => __( 'Global widget (post) ID.', 'emcp-tools' ) ),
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
	public function execute_delete( $input ) {
		$id = absint( $input['id'] ?? 0 );
		if ( ! $id || ! $this->is_global_widget( $id ) ) {
			return new \WP_Error( 'widget_not_found', __( 'Global widget not found.', 'emcp-tools' ) );
		}
		$res = wp_delete_post( $id, ! empty( $input['force'] ) );
		return array( 'id' => $id, 'deleted' => (bool) $res );
	}
}
