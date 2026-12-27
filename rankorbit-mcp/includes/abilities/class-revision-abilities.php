<?php
/**
 * WordPress post-revision MCP abilities.
 *
 * Three tools — list-revisions, get-revision (read) and restore-revision
 * (write) — over WordPress's native revision history. Reads require the
 * ability to edit the parent post; restore requires edit_post on it too.
 *
 * @package EMCP_Tools
 * @since   3.30.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and implements the WordPress revision abilities.
 *
 * @since 3.30.0
 */
class EMCP_Tools_Revision_Abilities {

	/** @since 3.30.0 @var string[] */
	private $ability_names = array();

	/** @since 3.30.0 @return string[] */
	public function get_ability_names(): array {
		return $this->ability_names;
	}

	/** @since 3.30.0 */
	public function register(): void {
		$this->register_list_revisions();
		$this->register_get_revision();
		$this->register_restore_revision();
	}

	public function can_edit_posts(): bool {
		return current_user_can( 'edit_posts' );
	}

	// -------------------------------------------------------------------
	// list-revisions
	// -------------------------------------------------------------------

	private function register_list_revisions(): void {
		$this->ability_names[] = 'emcp-tools/list-revisions';
		emcp_tools_register_ability(
			'emcp-tools/list-revisions',
			array(
				'label'               => __( 'List Revisions', 'emcp-tools' ),
				'description'         => __( 'Lists the stored revisions of a post or page, newest first: revision id, author, date and title. Use restore-revision to roll the post back to one of these.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				'execute_callback'    => array( $this, 'execute_list_revisions' ),
				'permission_callback' => array( $this, 'can_edit_posts' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array( 'post_id' => array( 'type' => 'integer', 'description' => __( 'The parent post/page ID.', 'emcp-tools' ) ) ),
					'required'   => array( 'post_id' ),
				),
				'output_schema'       => array( 'type' => 'object', 'properties' => array(
					'post_id'   => array( 'type' => 'integer' ),
					'revisions' => array( 'type' => 'array', 'items' => array( 'type' => 'object' ) ),
				) ),
				'meta'                => array( 'annotations' => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ), 'show_in_rest' => true ),
			)
		);
	}

	/**
	 * @param array $input
	 * @return array|\WP_Error
	 */
	public function execute_list_revisions( $input ) {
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

		$rows = array();
		foreach ( (array) wp_get_post_revisions( $post_id, array( 'orderby' => 'date', 'order' => 'DESC' ) ) as $rev ) {
			$rows[] = array(
				'id'        => (int) $rev->ID,
				'author'    => (int) $rev->post_author,
				'date'      => (string) $rev->post_date,
				'title'     => (string) $rev->post_title,
				'autosave'  => (bool) ( false !== strpos( (string) $rev->post_name, 'autosave' ) ),
			);
		}
		return array( 'post_id' => $post_id, 'revisions' => $rows );
	}

	// -------------------------------------------------------------------
	// get-revision
	// -------------------------------------------------------------------

	private function register_get_revision(): void {
		$this->ability_names[] = 'emcp-tools/get-revision';
		emcp_tools_register_ability(
			'emcp-tools/get-revision',
			array(
				'label'               => __( 'Get Revision', 'emcp-tools' ),
				'description'         => __( 'Returns the full stored content of one revision: title, content, excerpt, author and date, so it can be compared before restoring.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				'execute_callback'    => array( $this, 'execute_get_revision' ),
				'permission_callback' => array( $this, 'can_edit_posts' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array( 'id' => array( 'type' => 'integer', 'description' => __( 'Revision ID.', 'emcp-tools' ) ) ),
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
	public function execute_get_revision( $input ) {
		$id = absint( $input['id'] ?? 0 );
		if ( ! $id ) {
			return new \WP_Error( 'missing_params', __( 'A revision "id" is required.', 'emcp-tools' ) );
		}
		$rev = wp_get_post_revision( $id );
		if ( ! $rev ) {
			return new \WP_Error( 'revision_not_found', __( 'Revision not found.', 'emcp-tools' ) );
		}
		$parent = (int) $rev->post_parent;
		if ( ! current_user_can( 'edit_post', $parent ) ) {
			return new \WP_Error( 'forbidden', __( 'You cannot edit the parent post.', 'emcp-tools' ) );
		}
		return array(
			'id'       => (int) $rev->ID,
			'post_id'  => $parent,
			'title'    => (string) $rev->post_title,
			'content'  => (string) $rev->post_content,
			'excerpt'  => (string) $rev->post_excerpt,
			'author'   => (int) $rev->post_author,
			'date'     => (string) $rev->post_date,
		);
	}

	// -------------------------------------------------------------------
	// restore-revision
	// -------------------------------------------------------------------

	private function register_restore_revision(): void {
		$this->ability_names[] = 'emcp-tools/restore-revision';
		emcp_tools_register_ability(
			'emcp-tools/restore-revision',
			array(
				'label'               => __( 'Restore Revision', 'emcp-tools' ),
				'description'         => __( 'Rolls a post or page back to one of its stored revisions. The current state is itself saved as a new revision first, so the change is reversible.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				'execute_callback'    => array( $this, 'execute_restore_revision' ),
				'permission_callback' => array( $this, 'can_edit_posts' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array( 'id' => array( 'type' => 'integer', 'description' => __( 'Revision ID to restore.', 'emcp-tools' ) ) ),
					'required'   => array( 'id' ),
				),
				'output_schema'       => array( 'type' => 'object', 'properties' => array(
					'post_id'     => array( 'type' => 'integer' ), 'restored_from' => array( 'type' => 'integer' ), 'restored' => array( 'type' => 'boolean' ),
				) ),
				'meta'                => array( 'annotations' => array( 'readonly' => false, 'destructive' => false, 'idempotent' => false ), 'show_in_rest' => true ),
			)
		);
	}

	/**
	 * @param array $input
	 * @return array|\WP_Error
	 */
	public function execute_restore_revision( $input ) {
		$id = absint( $input['id'] ?? 0 );
		if ( ! $id ) {
			return new \WP_Error( 'missing_params', __( 'A revision "id" is required.', 'emcp-tools' ) );
		}
		$rev = wp_get_post_revision( $id );
		if ( ! $rev ) {
			return new \WP_Error( 'revision_not_found', __( 'Revision not found.', 'emcp-tools' ) );
		}
		$parent = (int) $rev->post_parent;
		if ( ! current_user_can( 'edit_post', $parent ) ) {
			return new \WP_Error( 'forbidden', __( 'You cannot edit the parent post.', 'emcp-tools' ) );
		}
		$restored = wp_restore_post_revision( $id );
		if ( ! $restored ) {
			return new \WP_Error( 'restore_failed', __( 'The revision could not be restored.', 'emcp-tools' ) );
		}
		return array( 'post_id' => $parent, 'restored_from' => $id, 'restored' => true );
	}
}
