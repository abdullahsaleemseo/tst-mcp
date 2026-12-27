<?php
/**
 * WordPress post-meta (custom fields) MCP abilities.
 *
 * Three tools — get-post-meta (read), set-post-meta (write) and
 * delete-post-meta (destructive). Protected keys (those starting with "_")
 * are refused unless allow_protected is explicitly set, because they back
 * internal/plugin state. Every write requires edit_post on the target.
 *
 * @package EMCP_Tools
 * @since   3.30.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and implements the WordPress post-meta abilities.
 *
 * @since 3.30.0
 */
class EMCP_Tools_Post_Meta_Abilities {

	/** @since 3.30.0 @var string[] */
	private $ability_names = array();

	/** @since 3.30.0 @return string[] */
	public function get_ability_names(): array {
		return $this->ability_names;
	}

	/** @since 3.30.0 */
	public function register(): void {
		$this->register_get_post_meta();
		$this->register_set_post_meta();
		$this->register_delete_post_meta();
	}

	public function can_edit_posts(): bool {
		return current_user_can( 'edit_posts' );
	}

	/**
	 * Guard: a key is protected if it starts with an underscore.
	 *
	 * @param string $key
	 * @param bool   $allow_protected
	 * @return true|\WP_Error
	 */
	private function guard_key( string $key, bool $allow_protected ) {
		if ( '' === $key ) {
			return new \WP_Error( 'missing_params', __( 'A meta "key" is required.', 'emcp-tools' ) );
		}
		if ( ! $allow_protected && is_protected_meta( $key, 'post' ) ) {
			return new \WP_Error( 'protected_key', __( 'That meta key is protected. Pass allow_protected true to read or change it.', 'emcp-tools' ) );
		}
		return true;
	}

	// -------------------------------------------------------------------
	// get-post-meta
	// -------------------------------------------------------------------

	private function register_get_post_meta(): void {
		$this->ability_names[] = 'emcp-tools/get-post-meta';
		emcp_tools_register_ability(
			'emcp-tools/get-post-meta',
			array(
				'label'               => __( 'Get Post Meta', 'emcp-tools' ),
				'description'         => __( 'Reads custom fields (post meta) for a post. With a "key", returns that single value; with no key, returns every non-protected meta key and value. Pass allow_protected true to include underscore-prefixed internal keys.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				'execute_callback'    => array( $this, 'execute_get_post_meta' ),
				'permission_callback' => array( $this, 'can_edit_posts' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'post_id'         => array( 'type' => 'integer', 'description' => __( 'The post ID.', 'emcp-tools' ) ),
						'key'             => array( 'type' => 'string', 'description' => __( 'A single meta key. Omit for all.', 'emcp-tools' ) ),
						'allow_protected' => array( 'type' => 'boolean', 'description' => __( 'Include underscore-prefixed keys. Default: false.', 'emcp-tools' ) ),
					),
					'required'   => array( 'post_id' ),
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
	public function execute_get_post_meta( $input ) {
		$post_id = absint( $input['post_id'] ?? 0 );
		if ( ! $post_id ) {
			return new \WP_Error( 'missing_params', __( 'A "post_id" is required.', 'emcp-tools' ) );
		}
		if ( ! get_post( $post_id ) ) {
			return new \WP_Error( 'post_not_found', __( 'That post does not exist.', 'emcp-tools' ) );
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return new \WP_Error( 'forbidden', __( 'You cannot edit that post.', 'emcp-tools' ) );
		}
		$allow = ! empty( $input['allow_protected'] );

		if ( ! empty( $input['key'] ) ) {
			$key   = (string) $input['key'];
			$guard = $this->guard_key( $key, $allow );
			if ( is_wp_error( $guard ) ) {
				return $guard;
			}
			return array(
				'post_id' => $post_id,
				'key'     => $key,
				'value'   => get_post_meta( $post_id, $key, true ),
			);
		}

		$all  = get_post_meta( $post_id );
		$rows = array();
		foreach ( (array) $all as $k => $vals ) {
			if ( ! $allow && is_protected_meta( (string) $k, 'post' ) ) {
				continue;
			}
			$rows[ (string) $k ] = array_map( 'maybe_unserialize', (array) $vals );
		}
		return array( 'post_id' => $post_id, 'meta' => $rows );
	}

	// -------------------------------------------------------------------
	// set-post-meta
	// -------------------------------------------------------------------

	private function register_set_post_meta(): void {
		$this->ability_names[] = 'emcp-tools/set-post-meta';
		emcp_tools_register_ability(
			'emcp-tools/set-post-meta',
			array(
				'label'               => __( 'Set Post Meta', 'emcp-tools' ),
				'description'         => __( 'Creates or updates a single custom field (post meta) value on a post. Protected underscore-prefixed keys are refused unless allow_protected is true.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				'execute_callback'    => array( $this, 'execute_set_post_meta' ),
				'permission_callback' => array( $this, 'can_edit_posts' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'post_id'         => array( 'type' => 'integer', 'description' => __( 'The post ID.', 'emcp-tools' ) ),
						'key'             => array( 'type' => 'string', 'description' => __( 'The meta key.', 'emcp-tools' ) ),
						'value'           => array( 'description' => __( 'The value (string, number, boolean, array or object).', 'emcp-tools' ) ),
						'allow_protected' => array( 'type' => 'boolean', 'description' => __( 'Allow an underscore-prefixed key. Default: false.', 'emcp-tools' ) ),
					),
					'required'   => array( 'post_id', 'key' ),
				),
				'output_schema'       => array( 'type' => 'object' ),
				'meta'                => array( 'annotations' => array( 'readonly' => false, 'destructive' => false, 'idempotent' => true ), 'show_in_rest' => true ),
			)
		);
	}

	/**
	 * @param array $input
	 * @return array|\WP_Error
	 */
	public function execute_set_post_meta( $input ) {
		$post_id = absint( $input['post_id'] ?? 0 );
		if ( ! $post_id ) {
			return new \WP_Error( 'missing_params', __( 'A "post_id" is required.', 'emcp-tools' ) );
		}
		if ( ! get_post( $post_id ) ) {
			return new \WP_Error( 'post_not_found', __( 'That post does not exist.', 'emcp-tools' ) );
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return new \WP_Error( 'forbidden', __( 'You cannot edit that post.', 'emcp-tools' ) );
		}
		$key   = (string) ( $input['key'] ?? '' );
		$guard = $this->guard_key( $key, ! empty( $input['allow_protected'] ) );
		if ( is_wp_error( $guard ) ) {
			return $guard;
		}
		$value = $input['value'] ?? '';
		$ok    = update_post_meta( $post_id, $key, wp_slash( $value ) );
		if ( false === $ok ) {
			return new \WP_Error( 'set_failed', __( 'The meta value could not be saved.', 'emcp-tools' ) );
		}
		return array(
			'post_id' => $post_id,
			'key'     => $key,
			'value'   => get_post_meta( $post_id, $key, true ),
			'saved'   => true,
		);
	}

	// -------------------------------------------------------------------
	// delete-post-meta
	// -------------------------------------------------------------------

	private function register_delete_post_meta(): void {
		$this->ability_names[] = 'emcp-tools/delete-post-meta';
		emcp_tools_register_ability(
			'emcp-tools/delete-post-meta',
			array(
				'label'               => __( 'Delete Post Meta', 'emcp-tools' ),
				'description'         => __( 'Deletes a custom field (post meta) key from a post. Protected underscore-prefixed keys are refused unless allow_protected is true.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				'execute_callback'    => array( $this, 'execute_delete_post_meta' ),
				'permission_callback' => array( $this, 'can_edit_posts' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'post_id'         => array( 'type' => 'integer', 'description' => __( 'The post ID.', 'emcp-tools' ) ),
						'key'             => array( 'type' => 'string', 'description' => __( 'The meta key to delete.', 'emcp-tools' ) ),
						'allow_protected' => array( 'type' => 'boolean', 'description' => __( 'Allow an underscore-prefixed key. Default: false.', 'emcp-tools' ) ),
					),
					'required'   => array( 'post_id', 'key' ),
				),
				'output_schema'       => array( 'type' => 'object', 'properties' => array(
					'post_id' => array( 'type' => 'integer' ), 'key' => array( 'type' => 'string' ), 'deleted' => array( 'type' => 'boolean' ),
				) ),
				'meta'                => array( 'annotations' => array( 'readonly' => false, 'destructive' => true, 'idempotent' => false ), 'show_in_rest' => true ),
			)
		);
	}

	/**
	 * @param array $input
	 * @return array|\WP_Error
	 */
	public function execute_delete_post_meta( $input ) {
		$post_id = absint( $input['post_id'] ?? 0 );
		if ( ! $post_id ) {
			return new \WP_Error( 'missing_params', __( 'A "post_id" is required.', 'emcp-tools' ) );
		}
		if ( ! get_post( $post_id ) ) {
			return new \WP_Error( 'post_not_found', __( 'That post does not exist.', 'emcp-tools' ) );
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return new \WP_Error( 'forbidden', __( 'You cannot edit that post.', 'emcp-tools' ) );
		}
		$key   = (string) ( $input['key'] ?? '' );
		$guard = $this->guard_key( $key, ! empty( $input['allow_protected'] ) );
		if ( is_wp_error( $guard ) ) {
			return $guard;
		}
		$ok = delete_post_meta( $post_id, $key );
		return array( 'post_id' => $post_id, 'key' => $key, 'deleted' => (bool) $ok );
	}
}
