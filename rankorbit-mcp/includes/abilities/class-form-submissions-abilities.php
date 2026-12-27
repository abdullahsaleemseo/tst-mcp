<?php
/**
 * Elementor Pro form-submissions MCP abilities.
 *
 * Three tools — list-form-submissions, get-form-submission (read) and
 * delete-form-submission (destructive) — over the Elementor Pro submissions
 * store (the e_submissions / e_submissions_values tables). When Elementor Pro
 * (or its submissions feature) is not present the tools report that cleanly
 * instead of erroring. All require manage_options.
 *
 * @package EMCP_Tools
 * @since   3.32.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and implements the Elementor form-submissions abilities.
 *
 * @since 3.32.0
 */
class EMCP_Tools_Form_Submissions_Abilities {

	/** @since 3.32.0 @var string[] */
	private $ability_names = array();

	/** @since 3.32.0 @return string[] */
	public function get_ability_names(): array {
		return $this->ability_names;
	}

	/** @since 3.32.0 */
	public function register(): void {
		$this->register_list_submissions();
		$this->register_get_submission();
		$this->register_delete_submission();
	}

	public function can_manage(): bool {
		return current_user_can( 'manage_options' );
	}

	/**
	 * The submissions table name, or '' when the feature is not installed.
	 *
	 * @return string
	 */
	private function submissions_table(): string {
		global $wpdb;
		$table = $wpdb->prefix . 'e_submissions';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
		return ( $found === $table ) ? $table : '';
	}

	private function values_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'e_submissions_values';
	}

	// -------------------------------------------------------------------
	// list-form-submissions
	// -------------------------------------------------------------------

	private function register_list_submissions(): void {
		$this->ability_names[] = 'emcp-tools/list-form-submissions';
		emcp_tools_register_ability(
			'emcp-tools/list-form-submissions',
			array(
				'label'               => __( 'List Form Submissions', 'emcp-tools' ),
				'description'         => __( 'Lists Elementor Pro form submissions, newest first. Filter by form name, the page they came from (post_id) or read/unread status; paginated. Returns id, form, page, status, and when they were received. Requires Elementor Pro.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				'execute_callback'    => array( $this, 'execute_list_submissions' ),
				'permission_callback' => array( $this, 'can_manage' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'form_name' => array( 'type' => 'string', 'description' => __( 'Only this form.', 'emcp-tools' ) ),
						'post_id'   => array( 'type' => 'integer', 'description' => __( 'Only submissions from this page.', 'emcp-tools' ) ),
						'is_read'   => array( 'type' => 'boolean', 'description' => __( 'Filter by read (true) or unread (false).', 'emcp-tools' ) ),
						'per_page'  => array( 'type' => 'integer', 'description' => __( '1-100. Default: 20.', 'emcp-tools' ) ),
						'page'      => array( 'type' => 'integer', 'description' => __( 'Default: 1.', 'emcp-tools' ) ),
					),
				),
				'output_schema'       => array( 'type' => 'object', 'properties' => array(
					'available'   => array( 'type' => 'boolean' ),
					'submissions' => array( 'type' => 'array', 'items' => array( 'type' => 'object' ) ),
					'total'       => array( 'type' => 'integer' ), 'pages' => array( 'type' => 'integer' ), 'page' => array( 'type' => 'integer' ),
				) ),
				'meta'                => array( 'annotations' => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ), 'show_in_rest' => true ),
			)
		);
	}

	/**
	 * @param array $input
	 * @return array
	 */
	public function execute_list_submissions( $input ): array {
		global $wpdb;
		$table = $this->submissions_table();
		if ( '' === $table ) {
			return array( 'available' => false, 'submissions' => array(), 'total' => 0, 'pages' => 0, 'page' => 1 );
		}

		$per_page = max( 1, min( 100, absint( $input['per_page'] ?? 20 ) ) );
		$page     = max( 1, absint( $input['page'] ?? 1 ) );
		$offset   = ( $page - 1 ) * $per_page;

		$where  = array( '1=1' );
		$params = array();
		if ( ! empty( $input['form_name'] ) ) {
			$where[]  = 'form_name = %s';
			$params[] = sanitize_text_field( (string) $input['form_name'] );
		}
		if ( ! empty( $input['post_id'] ) ) {
			$where[]  = 'post_id = %d';
			$params[] = absint( $input['post_id'] );
		}
		if ( array_key_exists( 'is_read', $input ) ) {
			$where[]  = 'is_read = %d';
			$params[] = empty( $input['is_read'] ) ? 0 : 1;
		}
		$where_sql = implode( ' AND ', $where );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$count_sql = "SELECT COUNT(*) FROM `{$table}` WHERE {$where_sql}";
		$total     = (int) $wpdb->get_var( $params ? $wpdb->prepare( $count_sql, $params ) : $count_sql );

		$list_params = array_merge( $params, array( $per_page, $offset ) );
		$list_sql    = "SELECT id, form_name, post_id, status, is_read, created_at, main_meta_id FROM `{$table}` WHERE {$where_sql} ORDER BY id DESC LIMIT %d OFFSET %d";
		$rows        = (array) $wpdb->get_results( $wpdb->prepare( $list_sql, $list_params ), ARRAY_A );
		// phpcs:enable

		$out = array();
		foreach ( $rows as $r ) {
			$out[] = array(
				'id'         => (int) $r['id'],
				'form_name'  => (string) $r['form_name'],
				'post_id'    => (int) $r['post_id'],
				'status'     => (string) $r['status'],
				'is_read'    => (bool) $r['is_read'],
				'created_at' => (string) $r['created_at'],
			);
		}

		return array(
			'available'   => true,
			'submissions' => $out,
			'total'       => $total,
			'pages'       => (int) ceil( $total / $per_page ),
			'page'        => $page,
		);
	}

	// -------------------------------------------------------------------
	// get-form-submission
	// -------------------------------------------------------------------

	private function register_get_submission(): void {
		$this->ability_names[] = 'emcp-tools/get-form-submission';
		emcp_tools_register_ability(
			'emcp-tools/get-form-submission',
			array(
				'label'               => __( 'Get Form Submission', 'emcp-tools' ),
				'description'         => __( 'Returns one Elementor Pro form submission with all its submitted field names and values. Requires Elementor Pro.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				'execute_callback'    => array( $this, 'execute_get_submission' ),
				'permission_callback' => array( $this, 'can_manage' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array( 'id' => array( 'type' => 'integer', 'description' => __( 'Submission ID.', 'emcp-tools' ) ) ),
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
	public function execute_get_submission( $input ) {
		global $wpdb;
		$table = $this->submissions_table();
		if ( '' === $table ) {
			return new \WP_Error( 'not_available', __( 'Elementor Pro form submissions are not available on this site.', 'emcp-tools' ) );
		}
		$id = absint( $input['id'] ?? 0 );
		if ( ! $id ) {
			return new \WP_Error( 'missing_params', __( 'A submission "id" is required.', 'emcp-tools' ) );
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `{$table}` WHERE id = %d", $id ), ARRAY_A );
		if ( ! $row ) {
			// phpcs:enable
			return new \WP_Error( 'submission_not_found', __( 'Submission not found.', 'emcp-tools' ) );
		}
		$values_table = $this->values_table();
		$fields       = array();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$vals = (array) $wpdb->get_results( $wpdb->prepare( "SELECT `key`, `value` FROM `{$values_table}` WHERE submission_id = %d", $id ), ARRAY_A );
		// phpcs:enable
		foreach ( $vals as $v ) {
			$fields[ (string) $v['key'] ] = (string) $v['value'];
		}

		return array(
			'id'         => (int) $row['id'],
			'form_name'  => (string) ( $row['form_name'] ?? '' ),
			'post_id'    => (int) ( $row['post_id'] ?? 0 ),
			'status'     => (string) ( $row['status'] ?? '' ),
			'is_read'    => (bool) ( $row['is_read'] ?? 0 ),
			'created_at' => (string) ( $row['created_at'] ?? '' ),
			'user_ip'    => (string) ( $row['user_ip'] ?? '' ),
			'fields'     => $fields,
		);
	}

	// -------------------------------------------------------------------
	// delete-form-submission
	// -------------------------------------------------------------------

	private function register_delete_submission(): void {
		$this->ability_names[] = 'emcp-tools/delete-form-submission';
		emcp_tools_register_ability(
			'emcp-tools/delete-form-submission',
			array(
				'label'               => __( 'Delete Form Submission', 'emcp-tools' ),
				'description'         => __( 'Permanently deletes an Elementor Pro form submission and its stored field values. Requires Elementor Pro.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				'execute_callback'    => array( $this, 'execute_delete_submission' ),
				'permission_callback' => array( $this, 'can_manage' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array( 'id' => array( 'type' => 'integer', 'description' => __( 'Submission ID.', 'emcp-tools' ) ) ),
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
	public function execute_delete_submission( $input ) {
		global $wpdb;
		$table = $this->submissions_table();
		if ( '' === $table ) {
			return new \WP_Error( 'not_available', __( 'Elementor Pro form submissions are not available on this site.', 'emcp-tools' ) );
		}
		$id = absint( $input['id'] ?? 0 );
		if ( ! $id ) {
			return new \WP_Error( 'missing_params', __( 'A submission "id" is required.', 'emcp-tools' ) );
		}
		$values_table = $this->values_table();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$wpdb->delete( $values_table, array( 'submission_id' => $id ), array( '%d' ) );
		$ok = $wpdb->delete( $table, array( 'id' => $id ), array( '%d' ) );
		// phpcs:enable
		return array( 'id' => $id, 'deleted' => (bool) $ok );
	}
}
