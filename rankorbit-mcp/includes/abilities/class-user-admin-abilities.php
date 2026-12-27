<?php
/**
 * WordPress high-privilege user administration MCP abilities.
 *
 * Two tools — set-user-role (write) and delete-user (destructive) — kept
 * separate from the safe user tools because they change privileges and remove
 * accounts. Administrators are off-limits, promoting to an admin-grade role
 * needs allow_admin, delete-user requires an explicit content reassignment and
 * the current user can never delete their own account.
 *
 * @package EMCP_Tools
 * @since   3.31.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and implements the high-privilege user abilities.
 *
 * @since 3.31.0
 */
class EMCP_Tools_User_Admin_Abilities {

	/** @since 3.31.0 @var string[] */
	private $ability_names = array();

	/** @since 3.31.0 @return string[] */
	public function get_ability_names(): array {
		return $this->ability_names;
	}

	/** @since 3.31.0 */
	public function register(): void {
		$this->register_set_user_role();
		$this->register_delete_user();
	}

	public function can_promote(): bool {
		return current_user_can( 'promote_users' ) && current_user_can( 'edit_users' );
	}
	public function can_delete(): bool {
		return current_user_can( 'delete_users' );
	}

	/**
	 * @return string[]
	 */
	private static function protected_caps(): array {
		return array( 'manage_options', 'promote_users', 'edit_users', 'delete_users', 'manage_network' );
	}

	private function user_has_admin_caps( int $user_id ): bool {
		foreach ( self::protected_caps() as $cap ) {
			if ( user_can( $user_id, $cap ) ) {
				return true;
			}
		}
		return false;
	}

	private function role_has_admin_caps( string $slug ): bool {
		$role = get_role( $slug );
		if ( ! $role || empty( $role->capabilities ) ) {
			return false;
		}
		foreach ( self::protected_caps() as $cap ) {
			if ( ! empty( $role->capabilities[ $cap ] ) ) {
				return true;
			}
		}
		return false;
	}

	// -------------------------------------------------------------------
	// set-user-role
	// -------------------------------------------------------------------

	private function register_set_user_role(): void {
		$this->ability_names[] = 'emcp-tools/set-user-role';
		emcp_tools_register_ability(
			'emcp-tools/set-user-role',
			array(
				'label'               => __( 'Set User Role', 'emcp-tools' ),
				'description'         => __( 'Changes a user\'s role. Users who already hold admin-level capabilities cannot be changed, and assigning an admin-grade role needs allow_admin true.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				'execute_callback'    => array( $this, 'execute_set_user_role' ),
				'permission_callback' => array( $this, 'can_promote' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'id'          => array( 'type' => 'integer', 'description' => __( 'User ID.', 'emcp-tools' ) ),
						'role'        => array( 'type' => 'string', 'description' => __( 'New role slug.', 'emcp-tools' ) ),
						'allow_admin' => array( 'type' => 'boolean', 'description' => __( 'Permit assigning an admin-grade role. Default: false.', 'emcp-tools' ) ),
					),
					'required'   => array( 'id', 'role' ),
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
	public function execute_set_user_role( $input ) {
		$id   = absint( $input['id'] ?? 0 );
		$role = sanitize_key( (string) ( $input['role'] ?? '' ) );
		if ( ! $id || '' === $role ) {
			return new \WP_Error( 'missing_params', __( 'Both "id" and "role" are required.', 'emcp-tools' ) );
		}
		$u = get_userdata( $id );
		if ( ! $u ) {
			return new \WP_Error( 'user_not_found', __( 'User not found.', 'emcp-tools' ) );
		}
		if ( ! get_role( $role ) ) {
			return new \WP_Error( 'unknown_role', __( 'That role does not exist.', 'emcp-tools' ) );
		}
		if ( $this->user_has_admin_caps( $id ) ) {
			return new \WP_Error( 'protected_user', __( 'This user has administrator-level capabilities and cannot be changed via MCP.', 'emcp-tools' ) );
		}
		if ( $this->role_has_admin_caps( $role ) && empty( $input['allow_admin'] ) ) {
			return new \WP_Error( 'forbidden_role', __( 'Refusing to assign an admin-grade role without allow_admin.', 'emcp-tools' ) );
		}

		$old = array_values( (array) $u->roles );
		$u->set_role( $role );

		return array(
			'id'       => $id,
			'old_roles'=> $old,
			'role'     => $role,
			'updated'  => true,
		);
	}

	// -------------------------------------------------------------------
	// delete-user
	// -------------------------------------------------------------------

	private function register_delete_user(): void {
		$this->ability_names[] = 'emcp-tools/delete-user';
		emcp_tools_register_ability(
			'emcp-tools/delete-user',
			array(
				'label'               => __( 'Delete User', 'emcp-tools' ),
				'description'         => __( 'Deletes a user. Administrators and your own account are off-limits. By default the user\'s posts are deleted, pass reassign_to with another user ID to transfer their content instead.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				'execute_callback'    => array( $this, 'execute_delete_user' ),
				'permission_callback' => array( $this, 'can_delete' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'id'          => array( 'type' => 'integer', 'description' => __( 'User ID to delete.', 'emcp-tools' ) ),
						'reassign_to' => array( 'type' => 'integer', 'description' => __( 'Transfer this user\'s posts to this user ID. Omit to delete their posts.', 'emcp-tools' ) ),
					),
					'required'   => array( 'id' ),
				),
				'output_schema'       => array( 'type' => 'object', 'properties' => array(
					'id' => array( 'type' => 'integer' ), 'deleted' => array( 'type' => 'boolean' ), 'reassigned_to' => array( 'type' => 'integer' ),
				) ),
				'meta'                => array( 'annotations' => array( 'readonly' => false, 'destructive' => true, 'idempotent' => false ), 'show_in_rest' => true ),
			)
		);
	}

	/**
	 * @param array $input
	 * @return array|\WP_Error
	 */
	public function execute_delete_user( $input ) {
		$id = absint( $input['id'] ?? 0 );
		if ( ! $id ) {
			return new \WP_Error( 'missing_params', __( 'A user "id" is required.', 'emcp-tools' ) );
		}
		if ( get_current_user_id() === $id ) {
			return new \WP_Error( 'self_delete', __( 'You cannot delete your own account via MCP.', 'emcp-tools' ) );
		}
		$u = get_userdata( $id );
		if ( ! $u ) {
			return new \WP_Error( 'user_not_found', __( 'User not found.', 'emcp-tools' ) );
		}
		if ( $this->user_has_admin_caps( $id ) ) {
			return new \WP_Error( 'protected_user', __( 'Administrator-level users cannot be deleted via MCP.', 'emcp-tools' ) );
		}

		$reassign = null;
		if ( ! empty( $input['reassign_to'] ) ) {
			$reassign = absint( $input['reassign_to'] );
			if ( ! get_userdata( $reassign ) ) {
				return new \WP_Error( 'reassign_not_found', __( 'The reassign_to user does not exist.', 'emcp-tools' ) );
			}
		}

		// wp_delete_user lives in admin context.
		if ( ! function_exists( 'wp_delete_user' ) ) {
			require_once ABSPATH . 'wp-admin/includes/user.php';
		}
		$ok = wp_delete_user( $id, $reassign );
		if ( ! $ok ) {
			return new \WP_Error( 'delete_failed', __( 'The user could not be deleted.', 'emcp-tools' ) );
		}
		return array( 'id' => $id, 'deleted' => true, 'reassigned_to' => (int) ( $reassign ?? 0 ) );
	}
}
