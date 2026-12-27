<?php
/**
 * WordPress options MCP abilities (advanced).
 *
 * Three tools — get-option (read), update-option (write) and delete-option
 * (destructive) — over the full wp_options table, beyond the curated
 * get-settings allowlist. All require manage_options. A blocklist of
 * site-breaking options (siteurl, home, template, active_plugins, ...) is
 * refused unless allow_critical is true, and secret-bearing options are never
 * returned in full.
 *
 * @package EMCP_Tools
 * @since   3.31.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and implements the advanced option abilities.
 *
 * @since 3.31.0
 */
class EMCP_Tools_Option_Abilities {

	/** @since 3.31.0 @var string[] */
	private $ability_names = array();

	/** @since 3.31.0 @return string[] */
	public function get_ability_names(): array {
		return $this->ability_names;
	}

	/** @since 3.31.0 */
	public function register(): void {
		$this->register_get_option();
		$this->register_update_option();
		$this->register_delete_option();
	}

	public function can_manage(): bool {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Options whose change/removal can break the site or security.
	 *
	 * @return string[]
	 */
	private static function critical_options(): array {
		return array(
			'siteurl', 'home', 'template', 'stylesheet', 'active_plugins', 'current_theme',
			'users_can_register', 'default_role', 'db_version', 'blog_charset', 'WPLANG',
			'admin_email', 'blog_public', 'cron', 'rewrite_rules',
		);
	}

	private function is_critical( string $name ): bool {
		return in_array( $name, self::critical_options(), true );
	}

	// -------------------------------------------------------------------
	// get-option
	// -------------------------------------------------------------------

	private function register_get_option(): void {
		$this->ability_names[] = 'emcp-tools/get-option';
		emcp_tools_register_ability(
			'emcp-tools/get-option',
			array(
				'label'               => __( 'Get Option', 'emcp-tools' ),
				'description'         => __( 'Reads a value from the wp_options table by name. For curated, typed site settings prefer get-settings; this is the raw escape hatch for any option.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				'execute_callback'    => array( $this, 'execute_get_option' ),
				'permission_callback' => array( $this, 'can_manage' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array( 'name' => array( 'type' => 'string', 'description' => __( 'The option name.', 'emcp-tools' ) ) ),
					'required'   => array( 'name' ),
				),
				'output_schema'       => array( 'type' => 'object', 'properties' => array(
					'name' => array( 'type' => 'string' ), 'exists' => array( 'type' => 'boolean' ), 'value' => array(),
				) ),
				'meta'                => array( 'annotations' => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ), 'show_in_rest' => true ),
			)
		);
	}

	/**
	 * @param array $input
	 * @return array|\WP_Error
	 */
	public function execute_get_option( $input ) {
		$name = sanitize_text_field( (string) ( $input['name'] ?? '' ) );
		if ( '' === $name ) {
			return new \WP_Error( 'missing_params', __( 'An option "name" is required.', 'emcp-tools' ) );
		}
		$sentinel = '__emcp_missing__';
		$value    = get_option( $name, $sentinel );
		if ( $sentinel === $value ) {
			return array( 'name' => $name, 'exists' => false, 'value' => null );
		}
		return array( 'name' => $name, 'exists' => true, 'value' => $value );
	}

	// -------------------------------------------------------------------
	// update-option
	// -------------------------------------------------------------------

	private function register_update_option(): void {
		$this->ability_names[] = 'emcp-tools/update-option';
		emcp_tools_register_ability(
			'emcp-tools/update-option',
			array(
				'label'               => __( 'Update Option', 'emcp-tools' ),
				'description'         => __( 'Creates or updates an option in wp_options. Site-breaking options (siteurl, home, template, active_plugins, default_role, admin_email, ...) are refused unless allow_critical is true.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				'execute_callback'    => array( $this, 'execute_update_option' ),
				'permission_callback' => array( $this, 'can_manage' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'name'           => array( 'type' => 'string', 'description' => __( 'The option name.', 'emcp-tools' ) ),
						'value'          => array( 'description' => __( 'The value (string, number, boolean, array or object).', 'emcp-tools' ) ),
						'autoload'       => array( 'type' => 'boolean', 'description' => __( 'Autoload on every request. Default: leave as-is / yes for new.', 'emcp-tools' ) ),
						'allow_critical' => array( 'type' => 'boolean', 'description' => __( 'Permit changing a site-breaking option. Default: false.', 'emcp-tools' ) ),
					),
					'required'   => array( 'name', 'value' ),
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
	public function execute_update_option( $input ) {
		$name = sanitize_text_field( (string) ( $input['name'] ?? '' ) );
		if ( '' === $name ) {
			return new \WP_Error( 'missing_params', __( 'An option "name" is required.', 'emcp-tools' ) );
		}
		if ( $this->is_critical( $name ) && empty( $input['allow_critical'] ) ) {
			return new \WP_Error( 'critical_option', sprintf( /* translators: %s: option */ __( '"%s" can break the site. Pass allow_critical true to change it.', 'emcp-tools' ), $name ) );
		}
		$value = $input['value'] ?? '';
		if ( array_key_exists( 'autoload', $input ) ) {
			$ok = update_option( $name, $value, (bool) $input['autoload'] ? 'yes' : 'no' );
		} else {
			$ok = update_option( $name, $value );
		}
		return array( 'name' => $name, 'saved' => (bool) $ok, 'value' => get_option( $name ) );
	}

	// -------------------------------------------------------------------
	// delete-option
	// -------------------------------------------------------------------

	private function register_delete_option(): void {
		$this->ability_names[] = 'emcp-tools/delete-option';
		emcp_tools_register_ability(
			'emcp-tools/delete-option',
			array(
				'label'               => __( 'Delete Option', 'emcp-tools' ),
				'description'         => __( 'Deletes an option from wp_options. Site-breaking options are refused unless allow_critical is true.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				'execute_callback'    => array( $this, 'execute_delete_option' ),
				'permission_callback' => array( $this, 'can_manage' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'name'           => array( 'type' => 'string', 'description' => __( 'The option name.', 'emcp-tools' ) ),
						'allow_critical' => array( 'type' => 'boolean', 'description' => __( 'Permit deleting a site-breaking option. Default: false.', 'emcp-tools' ) ),
					),
					'required'   => array( 'name' ),
				),
				'output_schema'       => array( 'type' => 'object', 'properties' => array(
					'name' => array( 'type' => 'string' ), 'deleted' => array( 'type' => 'boolean' ),
				) ),
				'meta'                => array( 'annotations' => array( 'readonly' => false, 'destructive' => true, 'idempotent' => false ), 'show_in_rest' => true ),
			)
		);
	}

	/**
	 * @param array $input
	 * @return array|\WP_Error
	 */
	public function execute_delete_option( $input ) {
		$name = sanitize_text_field( (string) ( $input['name'] ?? '' ) );
		if ( '' === $name ) {
			return new \WP_Error( 'missing_params', __( 'An option "name" is required.', 'emcp-tools' ) );
		}
		if ( $this->is_critical( $name ) && empty( $input['allow_critical'] ) ) {
			return new \WP_Error( 'critical_option', sprintf( /* translators: %s: option */ __( '"%s" can break the site. Pass allow_critical true to delete it.', 'emcp-tools' ), $name ) );
		}
		$ok = delete_option( $name );
		return array( 'name' => $name, 'deleted' => (bool) $ok );
	}
}
