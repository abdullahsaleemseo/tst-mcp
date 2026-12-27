<?php
/**
 * WordPress content import (WXR) MCP ability.
 *
 * One tool — import-content — that parses a WordPress eXtended RSS (WXR)
 * export and recreates its posts, pages and custom post types, with their
 * taxonomy terms and custom fields. It is a focused content importer: it does
 * not download media files or remap authors, and by default imports everything
 * as a draft so nothing goes live unreviewed. Requires the import capability.
 *
 * @package EMCP_Tools
 * @since   3.31.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers and implements the WXR import ability.
 *
 * @since 3.31.0
 */
class EMCP_Tools_Import_Abilities {

	/** @since 3.31.0 @var string[] */
	private $ability_names = array();

	/** @since 3.31.0 @return string[] */
	public function get_ability_names(): array {
		return $this->ability_names;
	}

	/** @since 3.31.0 */
	public function register(): void {
		$this->register_import_content();
	}

	public function can_import(): bool {
		return current_user_can( 'import' ) && current_user_can( 'edit_posts' );
	}

	private function register_import_content(): void {
		$this->ability_names[] = 'emcp-tools/import-content';
		emcp_tools_register_ability(
			'emcp-tools/import-content',
			array(
				'label'               => __( 'Import Content (WXR)', 'emcp-tools' ),
				'description'         => __( 'Imports posts, pages and custom post types from a WordPress WXR export, including their categories, tags and custom fields. Provide the export as "xml" (the file contents) or "url" (a link to download it). Items are imported as drafts by default, pass as_draft false to keep their original status. Media files are not downloaded and authors are not remapped.', 'emcp-tools' ),
				'category'            => 'emcp-tools',
				'execute_callback'    => array( $this, 'execute_import_content' ),
				'permission_callback' => array( $this, 'can_import' ),
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'xml'      => array( 'type' => 'string', 'description' => __( 'The WXR export file contents.', 'emcp-tools' ) ),
						'url'      => array( 'type' => 'string', 'description' => __( 'A URL to download the WXR export from.', 'emcp-tools' ) ),
						'as_draft' => array( 'type' => 'boolean', 'description' => __( 'Import everything as draft. Default: true.', 'emcp-tools' ) ),
						'limit'    => array( 'type' => 'integer', 'description' => __( 'Maximum items to import (1-500). Default: 200.', 'emcp-tools' ) ),
					),
				),
				'output_schema'       => array( 'type' => 'object', 'properties' => array(
					'imported'   => array( 'type' => 'integer' ),
					'skipped'    => array( 'type' => 'integer' ),
					'terms'      => array( 'type' => 'integer' ),
					'post_ids'   => array( 'type' => 'array', 'items' => array( 'type' => 'integer' ) ),
				) ),
				'meta'                => array( 'annotations' => array( 'readonly' => false, 'destructive' => false, 'idempotent' => false ), 'show_in_rest' => true ),
			)
		);
	}

	/**
	 * @param array $input
	 * @return array|\WP_Error
	 */
	public function execute_import_content( $input ) {
		$xml = (string) ( $input['xml'] ?? '' );
		if ( '' === $xml && ! empty( $input['url'] ) ) {
			$resp = wp_remote_get( esc_url_raw( (string) $input['url'] ), array( 'timeout' => 30 ) );
			if ( is_wp_error( $resp ) ) {
				return $resp;
			}
			if ( 200 !== (int) wp_remote_retrieve_response_code( $resp ) ) {
				return new \WP_Error( 'download_failed', __( 'The export could not be downloaded.', 'emcp-tools' ) );
			}
			$xml = (string) wp_remote_retrieve_body( $resp );
		}
		if ( '' === trim( $xml ) ) {
			return new \WP_Error( 'missing_params', __( 'Provide the export as "xml" or a "url".', 'emcp-tools' ) );
		}

		$as_draft = ! array_key_exists( 'as_draft', $input ) || ! empty( $input['as_draft'] );
		$limit    = max( 1, min( 500, absint( $input['limit'] ?? 200 ) ) );

		// Parse without network/entity expansion (XXE-safe).
		$prev = libxml_use_internal_errors( true );
		// LIBXML_NONET blocks network access; entity substitution is left off (XXE-safe).
		$doc  = simplexml_load_string( $xml, 'SimpleXMLElement', LIBXML_NONET );
		libxml_use_internal_errors( $prev );
		if ( false === $doc || ! isset( $doc->channel ) ) {
			return new \WP_Error( 'invalid_wxr', __( 'That does not look like a valid WXR export.', 'emcp-tools' ) );
		}

		$wp_ns      = 'http://wordpress.org/export/1.2/';
		$content_ns = 'http://purl.org/rss/1.0/modules/content/';
		$excerpt_ns = 'http://wordpress.org/export/1.2/excerpt/';

		$imported = 0;
		$skipped  = 0;
		$terms    = 0;
		$post_ids = array();

		foreach ( $doc->channel->item as $item ) {
			if ( $imported >= $limit ) {
				break;
			}
			$wp      = $item->children( $wp_ns );
			$content = $item->children( $content_ns );
			$excerpt = $item->children( $excerpt_ns );

			$post_type = (string) ( $wp->post_type ?? 'post' );
			$post_type = '' !== $post_type ? sanitize_key( $post_type ) : 'post';
			// Only import real content types, never nav items, attachments or revisions here.
			if ( in_array( $post_type, array( 'attachment', 'revision', 'nav_menu_item', '' ), true ) || ! post_type_exists( $post_type ) ) {
				++$skipped;
				continue;
			}

			$status = $as_draft ? 'draft' : sanitize_key( (string) ( $wp->status ?? 'draft' ) );
			if ( ! in_array( $status, array( 'draft', 'publish', 'pending', 'private', 'future' ), true ) ) {
				$status = 'draft';
			}

			$postarr = array(
				'post_title'   => sanitize_text_field( (string) $item->title ),
				'post_content' => (string) ( $content->encoded ?? '' ),
				'post_excerpt' => (string) ( $excerpt->encoded ?? '' ),
				'post_status'  => $status,
				'post_type'    => $post_type,
				'post_name'    => sanitize_title( (string) ( $wp->post_name ?? '' ) ),
			);
			$date = (string) ( $wp->post_date ?? '' );
			if ( '' !== $date && '0000-00-00 00:00:00' !== $date ) {
				$postarr['post_date'] = $date;
			}

			// Collect taxonomy terms declared on the item.
			$tax_input = array();
			foreach ( $item->category as $cat ) {
				$domain = (string) ( $cat['domain'] ?? '' );
				$slug   = (string) ( $cat['nicename'] ?? '' );
				$label  = trim( (string) $cat );
				if ( '' === $domain || ! taxonomy_exists( $domain ) || ( '' === $slug && '' === $label ) ) {
					continue;
				}
				$tax_input[ $domain ][] = '' !== $label ? $label : $slug;
			}

			$post_id = wp_insert_post( wp_slash( $postarr ), true );
			if ( is_wp_error( $post_id ) || ! $post_id ) {
				++$skipped;
				continue;
			}
			$post_id = (int) $post_id;

			// Assign terms (create missing ones).
			foreach ( $tax_input as $taxonomy => $names ) {
				$ids = array();
				foreach ( array_unique( $names ) as $name ) {
					$term = term_exists( $name, $taxonomy );
					if ( ! $term ) {
						$term = wp_insert_term( $name, $taxonomy );
						if ( ! is_wp_error( $term ) ) {
							++$terms;
						}
					}
					if ( ! is_wp_error( $term ) && isset( $term['term_id'] ) ) {
						$ids[] = (int) $term['term_id'];
					}
				}
				if ( ! empty( $ids ) ) {
					wp_set_object_terms( $post_id, $ids, $taxonomy );
				}
			}

			// Custom fields (skip protected/internal keys).
			foreach ( $wp->postmeta as $meta ) {
				$key = (string) ( $meta->meta_key ?? '' );
				if ( '' === $key || is_protected_meta( $key, 'post' ) ) {
					continue;
				}
				add_post_meta( $post_id, $key, maybe_unserialize( (string) ( $meta->meta_value ?? '' ) ) );
			}

			$post_ids[] = $post_id;
			++$imported;
		}

		return array(
			'imported' => $imported,
			'skipped'  => $skipped,
			'terms'    => $terms,
			'post_ids' => $post_ids,
		);
	}
}
