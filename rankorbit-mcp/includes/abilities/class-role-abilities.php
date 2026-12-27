<?php
/**
 * WordPress roles & capabilities MCP abilities.
 *
 * Four tools — list-roles (read), create-role, update-role-caps (write) and
 * delete-role (destructive). These are high-privilege: every write needs
 * manage_options + promote_users, admin-grade capabilities can only be granted
 * with an explicit allow_admin flag, and the administrator role can never be
 * deleted.
 *
 * @package EMCP_Tools
 * @since   3.31.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and implements the WordPress role abilities.
 *
 * @since 3.31.0
 */
class EMCP_Tools_Role_Abilities {

	/** @since 3.31.0 @var string[] */
	private $ability_names = array();

	/** @since 3.31.0 @return string[] */
	public function get_ability_names(): array {
		return $this->ability_names;
	}

	/** @since 3.31.0 */
	public function register(): void {
		$this->register_list_roles();
		$this->register_create_role();
		$this->register_update_role_caps();
		$this->register_delete_role();
	}

	public function can_manage_roles(): bool {
		return current_user_can( 'manage_options' ) && current_user_can( 'promote_users' );
	}

	/**
	 * Capabilities that mark a role as admin-grade.
	 *
	 * @return string[]
	 */
	private static function protected_caps(): array {
		return array( 'manage_options', 'promote_users', 'edit_users', 'delete_users', 'manage_network', 'unfiltered_html', 'edit_files', 'install_plugins', 'activate_plugins', 'install_themes' );
	}

	/**
	 * @param array $caps  Capability map or list.
	 * @return string[] The admin-grade caps present.
	 */
	private function admin_caps_in( array $caps ): array {
		$flat = array();
		foreach ( $caps as $k => $v ) {
			// Accept both ['edit_posts'=>true] and ['edit_posts'] shapes.
			$name = is_int( $k ) ? (string) $v : (string) $k;
			if ( is_int( $k ) || $v ) {
				$flat[] = $name;
			}
		}
		return array_values( array_intersect( $flat, self::protected_caps() ) );
	}

	// -------------------------------------------------------------------
	// list-roles
	// -------------------------------------------------------------------

	private function register_list_roles(): void {
		$this->ability_names[] = 'emcp-tools/list-roles';
		emcp_tools_register_ability(
			'emcp-tools/list-roles',
			array(
				'label'               => __( 'List Roles', 'emcp-tools' ),
				'description'         => __( 'Lists every WordPress role with its display name, the number of users who have it, and its granted capabilities. An is_admin flag marks roles that hold admin-level capabilities.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				'execute_callback'    => array( $this, 'execute_list_roles' ),
				'permission_callback' => array( $this, 'can_manage_roles' ),
				'input_schema'        => array( 'type' => 'object', 'properties' => array() ),
				'output_schema'       => array( 'type' => 'object', 'properties' => array(
					'roles' => array( 'type' => 'array', 'items' => array( 'type' => 'object' ) ),
				) ),
				'meta'                => array( 'annotations' => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ), 'show_in_rest' => true ),
			)
		);
	}

	/**
	 * @param array $input
	 * @return array
	 */
	public function execute_list_roles( $input ): array {
		$wp_roles = function_exists( 'wp_roles' ) ? wp_roles() : new \WP_Roles();
		$counts   = function_exists( 'count_users' ) ? (array) count_users() : array();
		$by_role  = (array) ( $counts['avail_roles'] ?? array() );

		$rows = array();
		foreach ( (array) $wp_roles->roles as $slug => $role ) {
			$caps = array_keys( array_filter( (array) ( $role['capabilities'] ?? array() ) ) );
			$rows[] = array(
				'slug'         => (string) $slug,
				'name'         => (string) ( $role['name'] ?? $slug ),
				'user_count'   => (int) ( $by_role[ $slug ] ?? 0 ),
				'capabilities' => $caps,
				'is_admin'     => ! empty( $this->admin_caps_in( (array) ( $role['capabilities'] ?? array() ) ) ),
			);
		}
		return array( 'roles' => $rows );
	}

	// -------------------------------------------------------------------
	// create-role
	// -------------------------------------------------------------------

	private function register_create_role(): void {
		$this->ability_names[] = 'emcp-tools/create-role';
		emcp_tools_register_ability(
			'emcp-tools/create-role',
			array(
				'label'               => __( 'Create Role', 'emcp-tools' ),
				'description'         => __( 'Creates a new role with a slug, display name and a list of capabilities. Admin-level capabilities (manage_options, install_plugins, etc.) are refused unless allow_admin is true.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				'execute_callback'    => array( $this, 'execute_create_role' ),
				'permission_callback' => array( $this, 'can_manage_roles' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'slug'         => array( 'type' => 'string', 'description' => __( 'Role slug (lowercase).', 'emcp-tools' ) ),
						'name'         => array( 'type' => 'string', 'description' => __( 'Display name.', 'emcp-tools' ) ),
						'capabilities' => array( 'type' => 'array', 'items' => array( 'type' => 'string' ), 'description' => __( 'Capabilities to grant.', 'emcp-tools' ) ),
						'clone_from'   => array( 'type' => 'string', 'description' => __( 'Copy the capabilities of this existing role first.', 'emcp-tools' ) ),
						'allow_admin'  => array( 'type' => 'boolean', 'description' => __( 'Permit admin-level capabilities. Default: false.', 'emcp-tools' ) ),
					),
					'required'   => array( 'slug', 'name' ),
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
	public function execute_create_role( $input ) {
		$slug = sanitize_key( (string) ( $input['slug'] ?? '' ) );
		$name = sanitize_text_field( (string) ( $input['name'] ?? '' ) );
		if ( '' === $slug || '' === $name ) {
			return new \WP_Error( 'missing_params', __( 'Both "slug" and "name" are required.', 'emcp-tools' ) );
		}
		if ( get_role( $slug ) ) {
			return new \WP_Error( 'role_exists', __( 'A role with that slug already exists.', 'emcp-tools' ) );
		}

		$caps = array();
		if ( ! empty( $input['clone_from'] ) ) {
			$src = get_role( sanitize_key( (string) $input['clone_from'] ) );
			if ( ! $src ) {
				return new \WP_Error( 'unknown_role', __( 'The clone_from role does not exist.', 'emcp-tools' ) );
			}
			$caps = (array) $src->capabilities;
		}
		foreach ( (array) ( $input['capabilities'] ?? array() ) as $cap ) {
			$caps[ sanitize_key( (string) $cap ) ] = true;
		}

		$admin = $this->admin_caps_in( $caps );
		if ( ! empty( $admin ) && empty( $input['allow_admin'] ) ) {
			return new \WP_Error( 'forbidden_caps', sprintf( /* translators: %s: caps */ __( 'Refusing admin-level capabilities without allow_admin: %s', 'emcp-tools' ), implode( ', ', $admin ) ) );
		}

		$role = add_role( $slug, $name, array_map( static function ( $v ) { return (bool) $v; }, $caps ) );
		if ( ! $role ) {
			return new \WP_Error( 'create_failed', __( 'The role could not be created.', 'emcp-tools' ) );
		}
		return array(
			'slug'         => $slug,
			'name'         => $name,
			'capabilities' => array_keys( array_filter( (array) $role->capabilities ) ),
			'created'      => true,
		);
	}

	// -------------------------------------------------------------------
	// update-role-caps
	// -------------------------------------------------------------------

	private function register_update_role_caps(): void {
		$this->ability_names[] = 'emcp-tools/update-role-caps';
		emcp_tools_register_ability(
			'emcp-tools/update-role-caps',
			array(
				'label'               => __( 'Update Role Capabilities', 'emcp-tools' ),
				'description'         => __( 'Adds or removes capabilities on an existing role. Granting admin-level capabilities needs allow_admin true. The administrator role cannot be modified.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				'execute_callback'    => array( $this, 'execute_update_role_caps' ),
				'permission_callback' => array( $this, 'can_manage_roles' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'slug'        => array( 'type' => 'string', 'description' => __( 'Role slug.', 'emcp-tools' ) ),
						'add'         => array( 'type' => 'array', 'items' => array( 'type' => 'string' ), 'description' => __( 'Capabilities to grant.', 'emcp-tools' ) ),
						'remove'      => array( 'type' => 'array', 'items' => array( 'type' => 'string' ), 'description' => __( 'Capabilities to revoke.', 'emcp-tools' ) ),
						'allow_admin' => array( 'type' => 'boolean', 'description' => __( 'Permit granting admin-level capabilities. Default: false.', 'emcp-tools' ) ),
					),
					'required'   => array( 'slug' ),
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
	public function execute_update_role_caps( $input ) {
		$slug = sanitize_key( (string) ( $input['slug'] ?? '' ) );
		if ( '' === $slug ) {
			return new \WP_Error( 'missing_params', __( 'A role "slug" is required.', 'emcp-tools' ) );
		}
		if ( 'administrator' === $slug ) {
			return new \WP_Error( 'protected_role', __( 'The administrator role cannot be modified via MCP.', 'emcp-tools' ) );
		}
		$role = get_role( $slug );
		if ( ! $role ) {
			return new \WP_Error( 'unknown_role', __( 'That role does not exist.', 'emcp-tools' ) );
		}

		$add = array_map( 'sanitize_key', (array) ( $input['add'] ?? array() ) );
		if ( empty( $input['allow_admin'] ) ) {
			$admin = array_values( array_intersect( $add, self::protected_caps() ) );
			if ( ! empty( $admin ) ) {
				return new \WP_Error( 'forbidden_caps', sprintf( /* translators: %s: caps */ __( 'Refusing admin-level capabilities without allow_admin: %s', 'emcp-tools' ), implode( ', ', $admin ) ) );
			}
		}

		$added   = array();
		$removed = array();
		foreach ( $add as $cap ) {
			if ( '' !== $cap ) {
				$role->add_cap( $cap );
				$added[] = $cap;
			}
		}
		foreach ( array_map( 'sanitize_key', (array) ( $input['remove'] ?? array() ) ) as $cap ) {
			if ( '' !== $cap ) {
				$role->remove_cap( $cap );
				$removed[] = $cap;
			}
		}

		$fresh = get_role( $slug );
		return array(
			'slug'         => $slug,
			'added'        => $added,
			'removed'      => $removed,
			'capabilities' => array_keys( array_filter( (array) $fresh->capabilities ) ),
		);
	}

	// -------------------------------------------------------------------
	// delete-role
	// -------------------------------------------------------------------

	private function register_delete_role(): void {
		$this->ability_names[] = 'emcp-tools/delete-role';
		emcp_tools_register_ability(
			'emcp-tools/delete-role',
			array(
				'label'               => __( 'Delete Role', 'emcp-tools' ),
				'description'         => __( 'Deletes a custom role. The administrator, editor, author, contributor and subscriber core roles are protected. A role that still has users assigned is refused unless force is true.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				'execute_callback'    => array( $this, 'execute_delete_role' ),
				'permission_callback' => array( $this, 'can_manage_roles' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'slug'  => array( 'type' => 'string', 'description' => __( 'Role slug to delete.', 'emcp-tools' ) ),
						'force' => array( 'type' => 'boolean', 'description' => __( 'Delete even if users still have the role. Default: false.', 'emcp-tools' ) ),
					),
					'required'   => array( 'slug' ),
				),
				'output_schema'       => array( 'type' => 'object', 'properties' => array(
					'slug' => array( 'type' => 'string' ), 'deleted' => array( 'type' => 'boolean' ),
				) ),
				'meta'                => array( 'annotations' => array( 'readonly' => false, 'destructive' => true, 'idempotent' => false ), 'show_in_rest' => true ),
			)
		);
	}

	/**
	 * @param array $input
	 * @return array|\WP_Error
	 */
	public function execute_delete_role( $input ) {
		$slug = sanitize_key( (string) ( $input['slug'] ?? '' ) );
		if ( '' === $slug ) {
			return new \WP_Error( 'missing_params', __( 'A role "slug" is required.', 'emcp-tools' ) );
		}
		$core = array( 'administrator', 'editor', 'author', 'contributor', 'subscriber' );
		if ( in_array( $slug, $core, true ) ) {
			return new \WP_Error( 'protected_role', __( 'Core WordPress roles cannot be deleted.', 'emcp-tools' ) );
		}
		if ( ! get_role( $slug ) ) {
			return new \WP_Error( 'unknown_role', __( 'That role does not exist.', 'emcp-tools' ) );
		}

		$counts  = function_exists( 'count_users' ) ? (array) count_users() : array();
		$by_role = (array) ( $counts['avail_roles'] ?? array() );
		if ( ! empty( $by_role[ $slug ] ) && empty( $input['force'] ) ) {
			return new \WP_Error( 'role_in_use', sprintf( /* translators: %d: count */ __( '%d user(s) still have this role. Reassign them or pass force true.', 'emcp-tools' ), (int) $by_role[ $slug ] ) );
		}

		remove_role( $slug );
		return array( 'slug' => $slug, 'deleted' => ! get_role( $slug ) );
	}
}
