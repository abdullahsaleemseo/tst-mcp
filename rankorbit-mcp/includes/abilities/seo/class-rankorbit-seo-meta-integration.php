<?php
/**
 * Rank Orbit MCP: shared base for the Yoast SEO and Rank Math adapters.
 *
 * Written for this fork (not upstream code). It sits on the upstream
 * EMCP_Tools_SEO_Integration two-dispatcher base and adds what both adapters
 * share: per-object permission checks, argument validation, a site-wide SEO
 * audit, and the common read/write operation map. Each adapter supplies the
 * storage: how a unified field set maps to its plugin's post meta, term meta
 * and settings.
 *
 * Unified post fields (term fields are the subset each plugin supports):
 *   title, description, focus_keyword, canonical, noindex (true|false|null for
 *   the post-type default), nofollow, robots_advanced (noimageindex, noarchive,
 *   nosnippet), breadcrumb_title, cornerstone, primary_category, og_title,
 *   og_description, og_image, og_image_id, twitter_title, twitter_description,
 *   twitter_image, twitter_image_id, plus plugin-specific extras listed in each
 *   adapter's field list. Pass "" or null to clear a field.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Common operation map and helpers for meta-based SEO plugin adapters.
 */
abstract class RankOrbit_MCP_SEO_Meta_Integration extends EMCP_Tools_SEO_Integration {

	/** Largest page the audit operation returns. */
	const AUDIT_MAX = 200;

	/** Advanced robots directives both plugins support. */
	const ROBOTS_ADVANCED = array( 'noimageindex', 'noarchive', 'nosnippet' );

	/**
	 * Unified field names this adapter accepts for posts, with a short type hint.
	 *
	 * @return array<string,string> field => 'string'|'bool'|'tri'|'int'|'url'|'list'
	 */
	abstract protected function post_fields(): array;

	/**
	 * Unified field names this adapter accepts for terms.
	 *
	 * @return array<string,string>
	 */
	abstract protected function term_fields(): array;

	/**
	 * Read a post's SEO as the unified field set.
	 *
	 * @param int $post_id Post id.
	 * @return array<string,mixed>
	 */
	abstract protected function read_post( int $post_id ): array;

	/**
	 * Write unified fields to a post. Only keys present in $fields change.
	 *
	 * @param int   $post_id Post id.
	 * @param array $fields  Validated unified fields.
	 * @return true|WP_Error
	 */
	abstract protected function write_post( int $post_id, array $fields );

	/**
	 * Read a term's SEO as the unified field set.
	 *
	 * @param WP_Term $term Term.
	 * @return array<string,mixed>
	 */
	abstract protected function read_term( $term ): array;

	/**
	 * Write unified fields to a term.
	 *
	 * @param WP_Term $term   Term.
	 * @param array   $fields Validated unified fields.
	 * @return true|WP_Error
	 */
	abstract protected function write_term( $term, array $fields );

	/**
	 * Scores the plugin stored for a post (read-only).
	 *
	 * @param int $post_id Post id.
	 * @return array<string,mixed>
	 */
	abstract protected function post_scores( int $post_id ): array;

	/**
	 * Curated site settings, flat key => value.
	 *
	 * @return array<string,mixed>
	 */
	abstract protected function read_settings(): array;

	/**
	 * Settings keys update-settings accepts (exact keys or `prefix*` patterns).
	 *
	 * @return string[]
	 */
	abstract protected function writable_settings(): array;

	/**
	 * Apply validated settings.
	 *
	 * @param array $settings key => value, all allowlisted.
	 * @return true|WP_Error
	 */
	abstract protected function write_settings( array $settings );

	/**
	 * Warnings about the plugin's state that affect what the site outputs (for
	 * example an unfinished setup). Added to single-object and settings answers.
	 *
	 * @return string[]
	 */
	protected function notices(): array {
		return array();
	}

	/**
	 * Add the plugin notices to an operation answer.
	 *
	 * @param array $out Answer.
	 * @return array
	 */
	private function with_notices( array $out ): array {
		$notices = $this->notices();
		if ( $notices ) {
			$out['notices'] = $notices;
		}
		return $out;
	}

	/** @return array<string,array> */
	protected function operations(): array {
		$edit_posts = static function (): bool {
			return current_user_can( 'edit_posts' );
		};
		$manage     = static function (): bool {
			return current_user_can( 'manage_options' );
		};
		$label      = $this->label();
		$post_list  = implode( ', ', array_keys( $this->post_fields() ) );
		$term_list  = implode( ', ', array_keys( $this->term_fields() ) );

		return array(
			'get-post-seo'    => array(
				'mode' => 'read',
				'run'  => array( $this, 'op_get_post_seo' ),
				'perm' => $edit_posts,
				'desc' => "Get a post or page's {$label} data by { post_id }: {$post_list}, plus the stored scores.",
			),
			'get-term-seo'    => array(
				'mode' => 'read',
				'run'  => array( $this, 'op_get_term_seo' ),
				'perm' => $edit_posts,
				'desc' => "Get a category, tag or other term's {$label} data by { term_id }: {$term_list}.",
			),
			'audit'           => array(
				'mode' => 'read',
				'run'  => array( $this, 'op_audit' ),
				'perm' => $edit_posts,
				'desc' => 'List posts with their SEO title, description, focus keyword, noindex and score, and what is missing: { post_type?: "page"|"post"|..., status?: "publish" (default, live posts only) | "draft" | "any", missing?: "title"|"description"|"focus_keyword"|"any", limit?: 50 (max 200), offset?: 0 }.',
			),
			'get-settings'    => array(
				'mode' => 'read',
				'run'  => array( $this, 'op_get_settings' ),
				'perm' => $manage,
				'desc' => "Get {$label} site settings (title templates, separator, homepage, social profiles, knowledge graph, per post type and taxonomy defaults).",
			),
			'update-post-seo' => array(
				'mode' => 'write',
				'run'  => array( $this, 'op_update_post_seo' ),
				'perm' => $edit_posts,
				'desc' => "Update a post or page's {$label} data: { post_id, ...fields }. Fields: {$post_list}. Only the fields you pass change; pass \"\" or null to clear one. Setting noindex:true on a published page, the home page or the posts page needs confirm:true. Undoable from History.",
			),
			'update-term-seo' => array(
				'mode' => 'write',
				'run'  => array( $this, 'op_update_term_seo' ),
				'perm' => $edit_posts,
				'desc' => "Update a term's {$label} data: { term_id, ...fields }. Fields: {$term_list}. Setting noindex:true on a term that has published posts needs confirm:true. Undoable from History.",
			),
			'update-settings' => array(
				'mode'    => 'write',
				'run'     => array( $this, 'op_update_settings' ),
				'perm'    => $manage,
				'confirm' => true,
				'desc' => "Update {$label} site settings (site-wide, needs confirm:true): { settings: { key: value }, confirm: true }. Accepted keys: " . implode( ', ', $this->writable_settings() ) . ' (* = post type or taxonomy name). Undoable from History.',
			),
		);
	}

	/**
	 * @param array $args { post_id }.
	 * @return array|WP_Error
	 */
	public function op_get_post_seo( array $args ) {
		$post = $this->require_post( $args, false );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		return $this->with_notices(
			array(
				'post_id' => (int) $post->ID,
				'title'   => (string) $post->post_title,
				'type'    => (string) $post->post_type,
				'seo'     => $this->read_post( (int) $post->ID ),
				'scores'  => $this->post_scores( (int) $post->ID ),
			)
		);
	}

	/**
	 * @param array $args { term_id }.
	 * @return array|WP_Error
	 */
	public function op_get_term_seo( array $args ) {
		$term = $this->require_term( $args, false );
		if ( is_wp_error( $term ) ) {
			return $term;
		}
		return $this->with_notices(
			array(
				'term_id'  => (int) $term->term_id,
				'name'     => (string) $term->name,
				'taxonomy' => (string) $term->taxonomy,
				'seo'      => $this->read_term( $term ),
			)
		);
	}

	/**
	 * Site-wide audit: one page of posts with their key SEO fields.
	 *
	 * @param array $args Filters.
	 * @return array|WP_Error
	 */
	public function op_audit( array $args ) {
		$type   = isset( $args['post_type'] ) ? sanitize_key( (string) $args['post_type'] ) : 'any';
		$status = isset( $args['status'] ) ? sanitize_key( (string) $args['status'] ) : 'publish';
		if ( 'any' === $status ) {
			$status = array( 'publish', 'draft', 'pending', 'future', 'private' );
		}
		$limit  = isset( $args['limit'] ) ? max( 1, min( self::AUDIT_MAX, absint( $args['limit'] ) ) ) : 50;
		$offset = isset( $args['offset'] ) ? absint( $args['offset'] ) : 0;
		$filter = isset( $args['missing'] ) ? sanitize_key( (string) $args['missing'] ) : '';
		if ( '' !== $filter && ! in_array( $filter, array( 'title', 'description', 'focus_keyword', 'any' ), true ) ) {
			return $this->error( 'invalid_argument', __( 'missing must be title, description, focus_keyword or any.', 'emcp-tools' ), 400 );
		}
		if ( 'any' !== $type && ! post_type_exists( $type ) ) {
			return $this->error( 'invalid_argument', __( 'Unknown post_type.', 'emcp-tools' ), 400 );
		}
		$types = 'any' === $type ? array_values( get_post_types( array( 'public' => true ) ) ) : array( $type );
		$types = array_values( array_diff( $types, array( 'attachment' ) ) );

		$query = new WP_Query(
			array(
				'post_type'              => $types,
				'post_status'            => $status,
				'posts_per_page'         => -1,
				'fields'                 => 'ids',
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
			)
		);

		$rows    = array();
		$matched = 0;
		$ids     = array_map( 'intval', $query->posts );
		foreach ( array_chunk( $ids, 500 ) as $chunk ) {
			// One query per 500 posts for their meta instead of one per post.
			update_meta_cache( 'post', $chunk );
		}
		foreach ( $ids as $id ) {
			if ( ! current_user_can( 'edit_post', $id ) ) {
				continue;
			}
			$seo     = $this->read_post( $id );
			$missing = array();
			foreach ( array( 'title', 'description', 'focus_keyword' ) as $field ) {
				if ( '' === (string) ( $seo[ $field ] ?? '' ) ) {
					$missing[] = $field;
				}
			}
			if ( '' !== $filter && ( 'any' === $filter ? ! $missing : ! in_array( $filter, $missing, true ) ) ) {
				continue;
			}
			++$matched;
			if ( $matched <= $offset || count( $rows ) >= $limit ) {
				continue;
			}
			$rows[] = array(
				'post_id'       => $id,
				'post_title'    => (string) get_the_title( $id ),
				'type'          => (string) get_post_type( $id ),
				'url'           => (string) get_permalink( $id ),
				'title'         => (string) ( $seo['title'] ?? '' ),
				'description'   => (string) ( $seo['description'] ?? '' ),
				'focus_keyword' => (string) ( $seo['focus_keyword'] ?? '' ),
				'noindex'       => $seo['noindex'] ?? null,
				'scores'        => $this->post_scores( $id ),
				'missing'       => $missing,
			);
		}

		return $this->with_notices(
			array(
				'total'  => $matched,
				'offset' => $offset,
				'count'  => count( $rows ),
				'posts'  => $rows,
				'note'   => 'Empty title or description means the plugin falls back to the site-wide template for that post type.',
			)
		);
	}

	/**
	 * @param array $args Unused.
	 * @return array
	 */
	public function op_get_settings( array $args ): array {
		return $this->with_notices(
			array(
				'settings' => $this->read_settings(),
				'writable' => $this->writable_settings(),
			)
		);
	}

	/**
	 * @param array $args { post_id, ...fields }.
	 * @return array|WP_Error
	 */
	public function op_update_post_seo( array $args ) {
		$post = $this->require_post( $args, true );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$fields = $this->collect_fields( $args, $this->post_fields(), array( 'post_id', '_confirmed', 'confirm' ) );
		if ( is_wp_error( $fields ) ) {
			return $fields;
		}
		if ( true === ( $fields['fields']['noindex'] ?? null ) && empty( $args['_confirmed'] ) && $this->is_live_page( $post ) ) {
			return $this->error(
				'confirmation_required',
				__( 'This page is live (published, or the home or posts page). Setting noindex removes it from search results. If that is intended, call again with confirm:true. Drafts need no confirmation.', 'emcp-tools' ),
				400
			);
		}
		$result = $this->write_post( (int) $post->ID, $fields['fields'] );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( class_exists( 'RankOrbit_MCP_Cache_Purge' ) ) {
			RankOrbit_MCP_Cache_Purge::post( (int) $post->ID );
		}
		$out = array(
			'updated' => array_keys( $fields['fields'] ),
			'post_id' => (int) $post->ID,
			'seo'     => $this->read_post( (int) $post->ID ),
		);
		if ( $fields['ignored'] ) {
			$out['ignored'] = $fields['ignored'];
		}
		return $this->with_notices( $out );
	}

	/**
	 * @param array $args { term_id, ...fields }.
	 * @return array|WP_Error
	 */
	public function op_update_term_seo( array $args ) {
		$term = $this->require_term( $args, true );
		if ( is_wp_error( $term ) ) {
			return $term;
		}
		$fields = $this->collect_fields( $args, $this->term_fields(), array( 'term_id', '_confirmed', 'confirm' ) );
		if ( is_wp_error( $fields ) ) {
			return $fields;
		}
		if ( true === ( $fields['fields']['noindex'] ?? null ) && empty( $args['_confirmed'] ) && (int) $term->count > 0 ) {
			return $this->error(
				'confirmation_required',
				__( 'This term has published posts. Setting noindex removes its archive from search results. If that is intended, call again with confirm:true.', 'emcp-tools' ),
				400
			);
		}
		$result = $this->write_term( $term, $fields['fields'] );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( class_exists( 'RankOrbit_MCP_Cache_Purge' ) ) {
			RankOrbit_MCP_Cache_Purge::all(); // Term archives and the posts listing it.
		}
		$fresh = get_term( (int) $term->term_id );
		$out   = array(
			'updated' => array_keys( $fields['fields'] ),
			'term_id' => (int) $term->term_id,
			'seo'     => $this->read_term( $fresh instanceof WP_Term ? $fresh : $term ),
		);
		if ( $fields['ignored'] ) {
			$out['ignored'] = $fields['ignored'];
		}
		return $this->with_notices( $out );
	}

	/**
	 * @param array $args { settings: { key: value } }.
	 * @return array|WP_Error
	 */
	public function op_update_settings( array $args ) {
		$settings = ( isset( $args['settings'] ) && is_array( $args['settings'] ) ) ? $args['settings'] : array();
		if ( ! $settings ) {
			return $this->error( 'missing_argument', __( 'Pass settings as an object of key => value.', 'emcp-tools' ), 400 );
		}
		$rejected = array();
		foreach ( array_keys( $settings ) as $key ) {
			if ( ! $this->setting_allowed( (string) $key ) ) {
				$rejected[] = (string) $key;
			}
		}
		if ( $rejected ) {
			return $this->error(
				'setting_not_allowed',
				sprintf(
					/* translators: %s: comma separated setting keys */
					__( 'These settings cannot be changed through this tool: %s. Call get-settings for the accepted keys.', 'emcp-tools' ),
					implode( ', ', $rejected )
				),
				400
			);
		}
		$result = $this->write_settings( $settings );
		if ( class_exists( 'RankOrbit_MCP_Cache_Purge' ) ) {
			RankOrbit_MCP_Cache_Purge::all(); // Templates and site-wide SEO output (also after a partial save).
		}
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$now = $this->read_settings();
		return array(
			'updated'  => array_keys( $settings ),
			'settings' => array_intersect_key( $now, $settings ),
		);
	}

	/**
	 * Whether a settings key matches the allowlist (`prefix*` patterns allowed).
	 *
	 * @param string $key Settings key.
	 * @return bool
	 */
	protected function setting_allowed( string $key ): bool {
		foreach ( $this->writable_settings() as $allowed ) {
			if ( false === strpos( $allowed, '*' ) ) {
				if ( $allowed === $key ) {
					return true;
				}
				continue;
			}
			$regex = '/^' . str_replace( '\\*', '[a-z0-9_-]+', preg_quote( $allowed, '/' ) ) . '$/';
			if ( preg_match( $regex, $key ) ) {
				return true;
			}
		}
		return false;
	}


	/**
	 * Pick the known fields out of the arguments and validate their types.
	 *
	 * @param array    $args    Operation arguments.
	 * @param array    $allowed field => type.
	 * @param string[] $skip    Argument names that are not fields.
	 * @return array{fields:array,ignored:string[]}|WP_Error
	 */
	protected function collect_fields( array $args, array $allowed, array $skip ) {
		$fields  = array();
		$ignored = array();
		foreach ( $args as $name => $value ) {
			$name = (string) $name;
			if ( in_array( $name, $skip, true ) ) {
				continue;
			}
			if ( ! isset( $allowed[ $name ] ) ) {
				$ignored[] = $name;
				continue;
			}
			$clean = $this->validate_field( $name, $allowed[ $name ], $value );
			if ( is_wp_error( $clean ) ) {
				return $clean;
			}
			$fields[ $name ] = $clean;
		}
		if ( ! $fields ) {
			return $this->error(
				'missing_argument',
				sprintf(
					/* translators: %s: comma separated field names */
					__( 'Pass at least one field to change. Fields: %s.', 'emcp-tools' ),
					implode( ', ', array_keys( $allowed ) )
				),
				400
			);
		}
		return array(
			'fields'  => $fields,
			'ignored' => $ignored,
		);
	}

	/**
	 * Validate one field value. null means "clear".
	 *
	 * @param string $name  Field.
	 * @param string $type  Type hint.
	 * @param mixed  $value Raw value.
	 * @return mixed|WP_Error
	 */
	protected function validate_field( string $name, string $type, $value ) {
		if ( null === $value || ( '' === $value && 'tri' !== $type ) ) {
			return null;
		}
		switch ( $type ) {
			case 'bool':
				if ( ! is_bool( $value ) && ! in_array( $value, array( 0, 1, '0', '1' ), true ) ) {
					return $this->invalid( $name, 'true or false' );
				}
				return (bool) $value;
			case 'tri':
				if ( '' === $value || 'default' === $value ) {
					return null;
				}
				if ( ! is_bool( $value ) ) {
					return $this->invalid( $name, 'true, false, or null for the default' );
				}
				return $value;
			case 'int':
				if ( ! is_numeric( $value ) || (int) $value < 0 ) {
					return $this->invalid( $name, 'a positive integer id' );
				}
				return (int) $value;
			case 'url':
				if ( ! is_string( $value ) ) {
					return $this->invalid( $name, 'a URL' );
				}
				$url = esc_url_raw( trim( $value ) );
				if ( '' === $url ) {
					return $this->invalid( $name, 'a valid http(s) URL' );
				}
				return $url;
			case 'list':
				if ( is_string( $value ) ) {
					$value = array_filter( array_map( 'trim', explode( ',', $value ) ), 'strlen' );
				}
				if ( ! is_array( $value ) ) {
					return $this->invalid( $name, 'a list of strings' );
				}
				$list = array();
				foreach ( $value as $item ) {
					if ( ! is_scalar( $item ) ) {
						return $this->invalid( $name, 'a list of strings' );
					}
					$item = sanitize_text_field( (string) $item );
					if ( '' !== $item ) {
						$list[] = $item;
					}
				}
				return array_values( array_unique( $list ) );
			case 'robots':
				if ( is_string( $value ) ) {
					$value = array_filter( array_map( 'trim', explode( ',', $value ) ), 'strlen' );
				}
				if ( ! is_array( $value ) ) {
					return $this->invalid( $name, 'a list of: ' . implode( ', ', self::ROBOTS_ADVANCED ) );
				}
				$value = array_values( array_unique( array_map( 'strval', $value ) ) );
				$bad   = array_diff( $value, self::ROBOTS_ADVANCED );
				if ( $bad ) {
					return $this->invalid( $name, 'a list of: ' . implode( ', ', self::ROBOTS_ADVANCED ) );
				}
				return $value;
			default:
				if ( ! is_scalar( $value ) ) {
					return $this->invalid( $name, 'text' );
				}
				return trim( wp_strip_all_tags( (string) $value ) );
		}
	}

	/**
	 * Rank Orbit MCP: whether noindexing this post would hide a live page.
	 *
	 * @param WP_Post $post Post.
	 * @return bool
	 */
	protected function is_live_page( $post ): bool {
		$id = (int) $post->ID;
		if ( $id === (int) get_option( 'page_on_front' ) || $id === (int) get_option( 'page_for_posts' ) ) {
			return true;
		}
		return 'publish' === $post->post_status;
	}

	/**
	 * Resolve and authorise the post named by the arguments.
	 *
	 * @param array $args  Arguments.
	 * @param bool  $write Whether the caller will change it.
	 * @return WP_Post|WP_Error
	 */
	protected function require_post( array $args, bool $write ) {
		$id = isset( $args['post_id'] ) ? absint( $args['post_id'] ) : 0;
		if ( ! $id ) {
			return $this->error( 'missing_argument', __( 'Missing required argument: post_id.', 'emcp-tools' ), 400 );
		}
		$post = get_post( $id );
		if ( ! $post || 'revision' === $post->post_type ) {
			/* translators: %d: post id */
			return $this->error( 'not_found', sprintf( __( 'No post with id %d.', 'emcp-tools' ), $id ), 404 );
		}
		if ( ! current_user_can( 'edit_post', $id ) ) {
			return $this->error( 'forbidden', __( 'You cannot edit this post.', 'emcp-tools' ), 403 );
		}
		return $post;
	}

	/**
	 * Resolve and authorise the term named by the arguments.
	 *
	 * @param array $args  Arguments.
	 * @param bool  $write Whether the caller will change it.
	 * @return WP_Term|WP_Error
	 */
	protected function require_term( array $args, bool $write ) {
		$id = isset( $args['term_id'] ) ? absint( $args['term_id'] ) : 0;
		if ( ! $id ) {
			return $this->error( 'missing_argument', __( 'Missing required argument: term_id.', 'emcp-tools' ), 400 );
		}
		$term = get_term( $id );
		if ( ! $term instanceof WP_Term ) {
			/* translators: %d: term id */
			return $this->error( 'not_found', sprintf( __( 'No term with id %d.', 'emcp-tools' ), $id ), 404 );
		}
		if ( ! current_user_can( 'edit_term', $id ) ) {
			return $this->error( 'forbidden', __( 'You cannot edit this term.', 'emcp-tools' ), 403 );
		}
		return $term;
	}

	/**
	 * Image URL for an attachment id, or '' when it is not an image.
	 *
	 * @param int $id Attachment id.
	 * @return string
	 */
	protected function attachment_url( int $id ): string {
		if ( $id <= 0 || ! wp_attachment_is_image( $id ) ) {
			return '';
		}
		return (string) wp_get_attachment_url( $id );
	}

	/**
	 * Fill a missing image URL from its attachment id (and check the id).
	 *
	 * @param array  $fields Fields (by reference).
	 * @param string $prefix 'og' or 'twitter'.
	 * @return true|WP_Error
	 */
	protected function resolve_image( array &$fields, string $prefix ) {
		$id_key  = $prefix . '_image_id';
		$url_key = $prefix . '_image';
		if ( ! array_key_exists( $id_key, $fields ) || null === $fields[ $id_key ] ) {
			return true;
		}
		$url = $this->attachment_url( (int) $fields[ $id_key ] );
		if ( '' === $url ) {
			return $this->invalid( $id_key, 'the id of an image in the Media Library' );
		}
		if ( ! array_key_exists( $url_key, $fields ) || null === $fields[ $url_key ] ) {
			$fields[ $url_key ] = $url;
		}
		return true;
	}

	/**
	 * @param string $field    Field name.
	 * @param string $expected What the field accepts.
	 * @return WP_Error
	 */
	protected function invalid( string $field, string $expected ): WP_Error {
		return $this->error(
			'invalid_argument',
			/* translators: 1: field name, 2: what it accepts */
			sprintf( __( '%1$s must be %2$s.', 'emcp-tools' ), $field, $expected ),
			400
		);
	}

	/**
	 * @param string $code    Code.
	 * @param string $message Message.
	 * @param int    $status  HTTP status.
	 * @return WP_Error
	 */
	protected function error( string $code, string $message, int $status ): WP_Error {
		return new WP_Error( $code, $message, array( 'status' => $status ) );
	}

	/** @return string */
	protected function read_description(): string {
		return $this->label() . ': read SEO data (post and term SEO, a site-wide audit of missing titles, descriptions and focus keywords, and site settings). Call with no operation to list operations.';
	}

	/** @return string */
	protected function write_description(): string {
		return $this->label() . ': change SEO data (post and term SEO title, description, focus keyword, canonical, robots, social and schema fields, and site settings). Every change is undoable from History. Call with no operation to list operations.';
	}
}
