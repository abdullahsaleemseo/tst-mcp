<?php
/**
 * WordPress transient (cache) MCP abilities.
 *
 * Three tools — get-transient (read), set-transient (write) and
 * delete-transient (destructive) — for the transients cache. All require
 * manage_options, since transients back site-wide state.
 *
 * @package EMCP_Tools
 * @since   3.30.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and implements the WordPress transient abilities.
 *
 * @since 3.30.0
 */
class EMCP_Tools_Transient_Abilities {

	/** @since 3.30.0 @var string[] */
	private $ability_names = array();

	/** @since 3.30.0 @return string[] */
	public function get_ability_names(): array {
		return $this->ability_names;
	}

	/** @since 3.30.0 */
	public function register(): void {
		$this->register_get_transient();
		$this->register_set_transient();
		$this->register_delete_transient();
	}

	public function can_manage(): bool {
		return current_user_can( 'manage_options' );
	}

	// -------------------------------------------------------------------
	// get-transient
	// -------------------------------------------------------------------

	private function register_get_transient(): void {
		$this->ability_names[] = 'emcp-tools/get-transient';
		emcp_tools_register_ability(
			'emcp-tools/get-transient',
			array(
				'label'               => __( 'Get Transient', 'emcp-tools' ),
				'description'         => __( 'Reads a transient (cached value) by name. Returns the value and whether it exists; an expired or missing transient reports exists false.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				'execute_callback'    => array( $this, 'execute_get_transient' ),
				'permission_callback' => array( $this, 'can_manage' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array( 'name' => array( 'type' => 'string', 'description' => __( 'The transient name (without the _transient_ prefix).', 'emcp-tools' ) ) ),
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
	public function execute_get_transient( $input ) {
		$name = sanitize_key( (string) ( $input['name'] ?? '' ) );
		if ( '' === $name ) {
			return new \WP_Error( 'missing_params', __( 'A transient "name" is required.', 'emcp-tools' ) );
		}
		$value = get_transient( $name );
		return array(
			'name'   => $name,
			'exists' => ( false !== $value ),
			'value'  => ( false === $value ) ? null : $value,
		);
	}

	// -------------------------------------------------------------------
	// set-transient
	// -------------------------------------------------------------------

	private function register_set_transient(): void {
		$this->ability_names[] = 'emcp-tools/set-transient';
		emcp_tools_register_ability(
			'emcp-tools/set-transient',
			array(
				'label'               => __( 'Set Transient', 'emcp-tools' ),
				'description'         => __( 'Creates or updates a transient (cached value) with an optional expiry in seconds (0 or omitted means no expiry).', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				'execute_callback'    => array( $this, 'execute_set_transient' ),
				'permission_callback' => array( $this, 'can_manage' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'name'       => array( 'type' => 'string', 'description' => __( 'The transient name.', 'emcp-tools' ) ),
						'value'      => array( 'description' => __( 'The value to cache.', 'emcp-tools' ) ),
						'expiration' => array( 'type' => 'integer', 'description' => __( 'Seconds until expiry. Default: 0 (no expiry).', 'emcp-tools' ) ),
					),
					'required'   => array( 'name', 'value' ),
				),
				'output_schema'       => array( 'type' => 'object', 'properties' => array(
					'name' => array( 'type' => 'string' ), 'saved' => array( 'type' => 'boolean' ), 'expiration' => array( 'type' => 'integer' ),
				) ),
				'meta'                => array( 'annotations' => array( 'readonly' => false, 'destructive' => false, 'idempotent' => true ), 'show_in_rest' => true ),
			)
		);
	}

	/**
	 * @param array $input
	 * @return array|\WP_Error
	 */
	public function execute_set_transient( $input ) {
		$name = sanitize_key( (string) ( $input['name'] ?? '' ) );
		if ( '' === $name ) {
			return new \WP_Error( 'missing_params', __( 'A transient "name" is required.', 'emcp-tools' ) );
		}
		$expiration = max( 0, absint( $input['expiration'] ?? 0 ) );
		$ok         = set_transient( $name, $input['value'] ?? '', $expiration );
		return array( 'name' => $name, 'saved' => (bool) $ok, 'expiration' => $expiration );
	}

	// -------------------------------------------------------------------
	// delete-transient
	// -------------------------------------------------------------------

	private function register_delete_transient(): void {
		$this->ability_names[] = 'emcp-tools/delete-transient';
		emcp_tools_register_ability(
			'emcp-tools/delete-transient',
			array(
				'label'               => __( 'Delete Transient', 'emcp-tools' ),
				'description'         => __( 'Deletes a transient (cached value) by name. Useful to force a cache refresh.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				'execute_callback'    => array( $this, 'execute_delete_transient' ),
				'permission_callback' => array( $this, 'can_manage' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array( 'name' => array( 'type' => 'string', 'description' => __( 'The transient name.', 'emcp-tools' ) ) ),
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
	public function execute_delete_transient( $input ) {
		$name = sanitize_key( (string) ( $input['name'] ?? '' ) );
		if ( '' === $name ) {
			return new \WP_Error( 'missing_params', __( 'A transient "name" is required.', 'emcp-tools' ) );
		}
		$ok = delete_transient( $name );
		return array( 'name' => $name, 'deleted' => (bool) $ok );
	}
}
