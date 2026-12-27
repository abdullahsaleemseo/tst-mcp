<?php
/**
 * WordPress Comments management MCP abilities.
 *
 * Five tools — list-comments, get-comment (read), create-comment,
 * update-comment (write) and delete-comment (destructive) — for full comment
 * management and moderation. All writes require the moderate_comments
 * capability; delete-comment trashes by default and only force-deletes when
 * explicitly asked.
 *
 * @package EMCP_Tools
 * @since   3.30.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and implements the WordPress comment abilities.
 *
 * @since 3.30.0
 */
class EMCP_Tools_Comment_Abilities {

	/** @since 3.30.0 @var string[] */
	private $ability_names = array();

	/** @since 3.30.0 @return string[] */
	public function get_ability_names(): array {
		return $this->ability_names;
	}

	/** @since 3.30.0 */
	public function register(): void {
		$this->register_list_comments();
		$this->register_get_comment();
		$this->register_create_comment();
		$this->register_update_comment();
		$this->register_delete_comment();
	}

	// -------------------------------------------------------------------
	// Permission callbacks
	// -------------------------------------------------------------------

	public function can_read(): bool {
		return current_user_can( 'moderate_comments' ) || current_user_can( 'edit_posts' );
	}
	public function can_moderate(): bool {
		return current_user_can( 'moderate_comments' );
	}

	// -------------------------------------------------------------------
	// Helpers
	// -------------------------------------------------------------------

	/**
	 * Compact public row for a comment.
	 *
	 * @param object $c WP_Comment-like.
	 * @return array
	 */
	private function format_comment( $c ): array {
		return array(
			'id'           => (int) ( $c->comment_ID ?? 0 ),
			'post_id'      => (int) ( $c->comment_post_ID ?? 0 ),
			'parent'       => (int) ( $c->comment_parent ?? 0 ),
			'author'       => (string) ( $c->comment_author ?? '' ),
			'author_email' => (string) ( $c->comment_author_email ?? '' ),
			'author_url'   => (string) ( $c->comment_author_url ?? '' ),
			'date'         => (string) ( $c->comment_date ?? '' ),
			'content'      => (string) ( $c->comment_content ?? '' ),
			'status'       => (string) wp_get_comment_status( (int) ( $c->comment_ID ?? 0 ) ),
			'type'         => (string) ( $c->comment_type ?? 'comment' ),
			'user_id'      => (int) ( $c->user_id ?? 0 ),
		);
	}

	// -------------------------------------------------------------------
	// list-comments
	// -------------------------------------------------------------------

	private function register_list_comments(): void {
		$this->ability_names[] = 'emcp-tools/list-comments';
		emcp_tools_register_ability(
			'emcp-tools/list-comments',
			array(
				'label'               => __( 'List Comments', 'emcp-tools' ),
				'description'         => __( 'Lists comments, newest first. Filter by post ID, status (approve, hold, spam, trash, all), search text, or author email; paginated. Returns id, post, parent, author, date, content, status and type.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				'execute_callback'    => array( $this, 'execute_list_comments' ),
				'permission_callback' => array( $this, 'can_read' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'post_id'  => array( 'type' => 'integer', 'description' => __( 'Only comments on this post.', 'emcp-tools' ) ),
						'status'   => array( 'type' => 'string', 'enum' => array( 'approve', 'hold', 'spam', 'trash', 'all' ), 'description' => __( 'Default: all.', 'emcp-tools' ) ),
						'search'   => array( 'type' => 'string', 'description' => __( 'Search comment content.', 'emcp-tools' ) ),
						'author_email' => array( 'type' => 'string' ),
						'per_page' => array( 'type' => 'integer', 'description' => __( '1-100. Default: 20.', 'emcp-tools' ) ),
						'page'     => array( 'type' => 'integer', 'description' => __( 'Default: 1.', 'emcp-tools' ) ),
					),
				),
				'output_schema'       => array( 'type' => 'object', 'properties' => array(
					'comments' => array( 'type' => 'array', 'items' => array( 'type' => 'object' ) ),
					'total'    => array( 'type' => 'integer' ), 'pages' => array( 'type' => 'integer' ), 'page' => array( 'type' => 'integer' ),
				) ),
				'meta'                => array( 'annotations' => array( 'readonly' => true, 'destructive' => false, 'idempotent' => true ), 'show_in_rest' => true ),
			)
		);
	}

	/**
	 * @param array $input
	 * @return array
	 */
	public function execute_list_comments( $input ): array {
		$per_page = max( 1, min( 100, absint( $input['per_page'] ?? 20 ) ) );
		$page     = max( 1, absint( $input['page'] ?? 1 ) );
		$status   = in_array( $input['status'] ?? 'all', array( 'approve', 'hold', 'spam', 'trash', 'all' ), true ) ? ( $input['status'] ?? 'all' ) : 'all';

		$args = array(
			'number'  => $per_page,
			'paged'   => $page,
			'orderby' => 'comment_date_gmt',
			'order'   => 'DESC',
			'status'  => $status,
		);
		if ( ! empty( $input['post_id'] ) ) {
			$args['post_id'] = absint( $input['post_id'] );
		}
		if ( ! empty( $input['search'] ) ) {
			$args['search'] = sanitize_text_field( (string) $input['search'] );
		}
		if ( ! empty( $input['author_email'] ) ) {
			$args['author_email'] = sanitize_email( (string) $input['author_email'] );
		}

		$query = new \WP_Comment_Query();
		$rows  = array();
		foreach ( (array) $query->query( $args ) as $c ) {
			$rows[] = $this->format_comment( $c );
		}

		$count_args           = $args;
		$count_args['number'] = 0;
		$count_args['paged']  = 0;
		$count_args['count']  = true;
		$total                = (int) ( new \WP_Comment_Query() )->query( $count_args );

		return array(
			'comments' => $rows,
			'total'    => $total,
			'pages'    => (int) ceil( $total / $per_page ),
			'page'     => $page,
		);
	}

	// -------------------------------------------------------------------
	// get-comment
	// -------------------------------------------------------------------

	private function register_get_comment(): void {
		$this->ability_names[] = 'emcp-tools/get-comment';
		emcp_tools_register_ability(
			'emcp-tools/get-comment',
			array(
				'label'               => __( 'Get Comment', 'emcp-tools' ),
				'description'         => __( 'Returns one comment in full: post, parent, author details, date, content, status and type.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				'execute_callback'    => array( $this, 'execute_get_comment' ),
				'permission_callback' => array( $this, 'can_read' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array( 'id' => array( 'type' => 'integer', 'description' => __( 'Comment ID.', 'emcp-tools' ) ) ),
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
	public function execute_get_comment( $input ) {
		$id = absint( $input['id'] ?? 0 );
		if ( ! $id ) {
			return new \WP_Error( 'missing_params', __( 'A comment "id" is required.', 'emcp-tools' ) );
		}
		$c = get_comment( $id );
		if ( ! $c ) {
			return new \WP_Error( 'comment_not_found', __( 'Comment not found.', 'emcp-tools' ) );
		}
		return $this->format_comment( $c );
	}

	// -------------------------------------------------------------------
	// create-comment
	// -------------------------------------------------------------------

	private function register_create_comment(): void {
		$this->ability_names[] = 'emcp-tools/create-comment';
		emcp_tools_register_ability(
			'emcp-tools/create-comment',
			array(
				'label'               => __( 'Create Comment', 'emcp-tools' ),
				'description'         => __( 'Adds a comment to a post (or a reply when "parent" is given). Content is required; author name/email/url are optional and default to the current user. The comment is approved by default, pass status "hold" to queue it for moderation.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				'execute_callback'    => array( $this, 'execute_create_comment' ),
				'permission_callback' => array( $this, 'can_moderate' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'post_id'      => array( 'type' => 'integer', 'description' => __( 'The post to comment on.', 'emcp-tools' ) ),
						'content'      => array( 'type' => 'string', 'description' => __( 'The comment text.', 'emcp-tools' ) ),
						'parent'       => array( 'type' => 'integer', 'description' => __( 'Parent comment ID for a reply.', 'emcp-tools' ) ),
						'author'       => array( 'type' => 'string' ),
						'author_email' => array( 'type' => 'string' ),
						'author_url'   => array( 'type' => 'string' ),
						'status'       => array( 'type' => 'string', 'enum' => array( 'approve', 'hold' ), 'description' => __( 'Default: approve.', 'emcp-tools' ) ),
					),
					'required'   => array( 'post_id', 'content' ),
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
	public function execute_create_comment( $input ) {
		$post_id = absint( $input['post_id'] ?? 0 );
		$content = (string) ( $input['content'] ?? '' );
		if ( ! $post_id || '' === trim( $content ) ) {
			return new \WP_Error( 'missing_params', __( 'Both "post_id" and "content" are required.', 'emcp-tools' ) );
		}
		if ( ! get_post( $post_id ) ) {
			return new \WP_Error( 'post_not_found', __( 'That post does not exist.', 'emcp-tools' ) );
		}

		$user = wp_get_current_user();
		$data = array(
			'comment_post_ID'      => $post_id,
			'comment_content'      => wp_kses_post( $content ),
			'comment_parent'       => absint( $input['parent'] ?? 0 ),
			'comment_author'       => isset( $input['author'] ) ? sanitize_text_field( (string) $input['author'] ) : (string) ( $user->display_name ?? 'Admin' ),
			'comment_author_email' => isset( $input['author_email'] ) ? sanitize_email( (string) $input['author_email'] ) : (string) ( $user->user_email ?? '' ),
			'comment_author_url'   => isset( $input['author_url'] ) ? esc_url_raw( (string) $input['author_url'] ) : '',
			'user_id'              => (int) ( $user->ID ?? 0 ),
			'comment_approved'     => ( 'hold' === ( $input['status'] ?? 'approve' ) ) ? 0 : 1,
		);

		$comment_id = wp_insert_comment( wp_slash( $data ) );
		if ( ! $comment_id ) {
			return new \WP_Error( 'create_failed', __( 'The comment could not be created.', 'emcp-tools' ) );
		}
		$c = get_comment( (int) $comment_id );
		return $this->format_comment( $c );
	}

	// -------------------------------------------------------------------
	// update-comment
	// -------------------------------------------------------------------

	private function register_update_comment(): void {
		$this->ability_names[] = 'emcp-tools/update-comment';
		emcp_tools_register_ability(
			'emcp-tools/update-comment',
			array(
				'label'               => __( 'Update Comment', 'emcp-tools' ),
				'description'         => __( 'Moderates or edits a comment. Change its status (approve, hold, spam, trash, untrash) and/or edit its content and author fields in one call.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				'execute_callback'    => array( $this, 'execute_update_comment' ),
				'permission_callback' => array( $this, 'can_moderate' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'id'           => array( 'type' => 'integer', 'description' => __( 'Comment ID.', 'emcp-tools' ) ),
						'status'       => array( 'type' => 'string', 'enum' => array( 'approve', 'hold', 'spam', 'trash', 'untrash' ), 'description' => __( 'New moderation status.', 'emcp-tools' ) ),
						'content'      => array( 'type' => 'string' ),
						'author'       => array( 'type' => 'string' ),
						'author_email' => array( 'type' => 'string' ),
						'author_url'   => array( 'type' => 'string' ),
					),
					'required'   => array( 'id' ),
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
	public function execute_update_comment( $input ) {
		$id = absint( $input['id'] ?? 0 );
		if ( ! $id ) {
			return new \WP_Error( 'missing_params', __( 'A comment "id" is required.', 'emcp-tools' ) );
		}
		$c = get_comment( $id );
		if ( ! $c ) {
			return new \WP_Error( 'comment_not_found', __( 'Comment not found.', 'emcp-tools' ) );
		}

		$updated = array();

		// Content / author edits.
		$edit = array( 'comment_ID' => $id );
		if ( array_key_exists( 'content', $input ) ) {
			$edit['comment_content'] = wp_kses_post( (string) $input['content'] );
			$updated[]               = 'content';
		}
		if ( array_key_exists( 'author', $input ) ) {
			$edit['comment_author'] = sanitize_text_field( (string) $input['author'] );
			$updated[]              = 'author';
		}
		if ( array_key_exists( 'author_email', $input ) ) {
			$edit['comment_author_email'] = sanitize_email( (string) $input['author_email'] );
			$updated[]                    = 'author_email';
		}
		if ( array_key_exists( 'author_url', $input ) ) {
			$edit['comment_author_url'] = esc_url_raw( (string) $input['author_url'] );
			$updated[]                  = 'author_url';
		}
		if ( count( $edit ) > 1 ) {
			$ok = wp_update_comment( wp_slash( $edit ) );
			if ( is_wp_error( $ok ) ) {
				return $ok;
			}
		}

		// Status change.
		if ( ! empty( $input['status'] ) ) {
			$status = sanitize_key( (string) $input['status'] );
			$map    = array( 'approve' => 'approve', 'hold' => 'hold', 'spam' => 'spam', 'trash' => 'trash', 'untrash' => 'untrash' );
			if ( ! isset( $map[ $status ] ) ) {
				return new \WP_Error( 'invalid_status', __( 'status must be approve, hold, spam, trash or untrash.', 'emcp-tools' ) );
			}
			$ok = wp_set_comment_status( $id, $map[ $status ], true );
			if ( is_wp_error( $ok ) ) {
				return $ok;
			}
			$updated[] = 'status';
		}

		if ( empty( $updated ) ) {
			return new \WP_Error( 'nothing_to_update', __( 'Provide a status and/or content to change.', 'emcp-tools' ) );
		}

		return array(
			'id'      => $id,
			'updated' => $updated,
			'comment' => $this->format_comment( get_comment( $id ) ),
		);
	}

	// -------------------------------------------------------------------
	// delete-comment
	// -------------------------------------------------------------------

	private function register_delete_comment(): void {
		$this->ability_names[] = 'emcp-tools/delete-comment';
		emcp_tools_register_ability(
			'emcp-tools/delete-comment',
			array(
				'label'               => __( 'Delete Comment', 'emcp-tools' ),
				'description'         => __( 'Deletes a comment. By default it is moved to the Trash (recoverable), pass force true to delete it permanently.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				'execute_callback'    => array( $this, 'execute_delete_comment' ),
				'permission_callback' => array( $this, 'can_moderate' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'id'    => array( 'type' => 'integer', 'description' => __( 'Comment ID.', 'emcp-tools' ) ),
						'force' => array( 'type' => 'boolean', 'description' => __( 'Permanently delete instead of trashing. Default: false.', 'emcp-tools' ) ),
					),
					'required'   => array( 'id' ),
				),
				'output_schema'       => array( 'type' => 'object', 'properties' => array(
					'id' => array( 'type' => 'integer' ), 'deleted' => array( 'type' => 'boolean' ), 'forced' => array( 'type' => 'boolean' ),
				) ),
				'meta'                => array( 'annotations' => array( 'readonly' => false, 'destructive' => true, 'idempotent' => false ), 'show_in_rest' => true ),
			)
		);
	}

	/**
	 * @param array $input
	 * @return array|\WP_Error
	 */
	public function execute_delete_comment( $input ) {
		$id = absint( $input['id'] ?? 0 );
		if ( ! $id ) {
			return new \WP_Error( 'missing_params', __( 'A comment "id" is required.', 'emcp-tools' ) );
		}
		if ( ! get_comment( $id ) ) {
			return new \WP_Error( 'comment_not_found', __( 'Comment not found.', 'emcp-tools' ) );
		}
		$force = ! empty( $input['force'] );
		$ok    = wp_delete_comment( $id, $force );
		if ( ! $ok ) {
			return new \WP_Error( 'delete_failed', __( 'The comment could not be deleted.', 'emcp-tools' ) );
		}
		return array( 'id' => $id, 'deleted' => true, 'forced' => $force );
	}
}
