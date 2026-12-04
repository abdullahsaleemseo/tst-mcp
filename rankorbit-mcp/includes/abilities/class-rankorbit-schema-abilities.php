<?php
/**
 * Rank Orbit MCP: schema (structured data) tools.
 *
 * Written for this fork. Two dispatcher tools on the upstream SEO
 * two-dispatcher base (which records post meta before-images in History):
 * `schema-read` and `schema-write`. They manage the site business profile
 * (LocalBusiness / Organization / Person) and per-page schema items of any
 * schema.org type, and inspect what a page actually outputs.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Schema tools.
 */
class RankOrbit_MCP_Schema_Abilities extends EMCP_Tools_SEO_Integration {

	/** @return string */
	public function id(): string {
		return 'schema';
	}

	/** @return string */
	public function label(): string {
		return 'Schema';
	}

	/** @return bool */
	public function is_active(): bool {
		return class_exists( 'RankOrbit_MCP_Schema' );
	}

	/** Registered only while the Schema module is on. */
	public function is_available(): bool {
		return $this->is_active() && class_exists( 'RankOrbit_MCP_Schema_Module' ) && RankOrbit_MCP_Schema_Module::is_enabled();
	}

	/** Post meta snapshotted for History before page writes. */
	protected function recordable_meta_keys( string $object ): array {
		return 'post' === $object ? array( RankOrbit_MCP_Schema::META_KEY ) : array();
	}

	/** @return string */
	protected function read_description(): string {
		return 'Schema (JSON-LD structured data): list supported types, read the site business profile and a page\'s schema items, audit which pages have schema, and inspect the JSON-LD a page actually outputs. Call with no operation to list operations.';
	}

	/** @return string */
	protected function write_description(): string {
		return 'Schema (JSON-LD structured data): set the site business profile (LocalBusiness and its subtypes, Organization or Person) and add, update or remove schema items of any schema.org type on a page (Service, FAQPage, ContactPage, Product, Event, Article, VideoObject...). Joins the Yoast SEO or Rank Math graph when present. Every change is undoable from History. Call with no operation to list operations.';
	}

	/** @return array<string,array> */
	protected function operations(): array {
		$edit   = static function (): bool {
			return current_user_can( 'edit_posts' );
		};
		$manage = static function (): bool {
			return current_user_can( 'manage_options' );
		};
		return array(
			'list-types'          => array(
				'mode' => 'read',
				'run'  => array( $this, 'op_list_types' ),
				'perm' => $edit,
				'desc' => 'Supported schema types with their required and recommended properties, the LocalBusiness subtypes, and how output joins the site\'s SEO plugin. Any other schema.org type can be added as a custom item.',
			),
			'get-site-profile'    => array(
				'mode' => 'read',
				'run'  => array( $this, 'op_get_site_profile' ),
				'perm' => $edit,
				'desc' => 'The site business profile (type and data) output on every page.',
			),
			'get-page-schema'     => array(
				'mode' => 'read',
				'run'  => array( $this, 'op_get_page_schema' ),
				'perm' => $edit,
				'desc' => 'A page\'s schema items by { post_id }, with the JSON-LD nodes they produce.',
			),
			'audit'               => array(
				'mode' => 'read',
				'run'  => array( $this, 'op_audit' ),
				'perm' => $edit,
				'desc' => 'List pages with the schema types set on them: { post_type?: "page"|"post"|..., status?: "publish" (default, live pages only) | "draft" | "any" (drafts are NOT listed unless you pass status), without_schema?: true, limit?: 50 (max 200), offset?: 0 }.',
			),
			'inspect-page'        => array(
				'mode' => 'read',
				'run'  => array( $this, 'op_inspect_page' ),
				'perm' => $edit,
				'desc' => 'Fetch a published page\'s front-end HTML ({ post_id } or { url } on this site; none = home page) and list every JSON-LD block in it: types found, parse errors, and the raw graph.',
			),
			'update-site-profile' => array(
				'mode'    => 'write',
				'run'     => array( $this, 'op_update_site_profile' ),
				'perm'    => $manage,
				'confirm' => true,
				'desc'    => 'Set the site business profile (shown on every page, needs confirm:true): { confirm: true, type: "LocalBusiness"|"Dentist"|"LegalService"|"Restaurant"|...|"Organization"|"Person", data: { name, address: {streetAddress, addressLocality, addressRegion, postalCode, addressCountry}, telephone, email, url, logo, image, priceRange, geo: {latitude, longitude}, openingHoursSpecification: [{dayOfWeek: ["Monday",...], opens: "09:00", closes: "18:00"}], sameAs: [...], areaServed, description }, merge?: true }. merge keeps properties you do not pass. Undoable from History.',
			),
			'clear-site-profile'  => array(
				'mode'    => 'write',
				'run'     => array( $this, 'op_clear_site_profile' ),
				'perm'    => $manage,
				'confirm' => true,
				'desc'    => 'Remove the site business profile. Undoable from History. Needs confirm:true.',
			),
			'add-page-schema'     => array(
				'mode' => 'write',
				'run'  => array( $this, 'op_add_page_schema' ),
				'perm' => $edit,
				'desc' => 'Add a schema item to a page: { post_id, type: "Service"|"FAQPage"|"ContactPage"|"Product"|"Event"|"Article"|any schema.org type, data: { schema.org properties }, faqs?: [{question, answer}] for FAQPage }. Returns schema_id. Undoable from History.',
			),
			'update-page-schema'  => array(
				'mode' => 'write',
				'run'  => array( $this, 'op_update_page_schema' ),
				'perm' => $edit,
				'desc' => 'Change a page\'s schema item: { post_id, schema_id, data?, faqs?, enabled?, merge?: true }. merge keeps properties you do not pass. Undoable from History.',
			),
			'remove-page-schema'  => array(
				'mode' => 'write',
				'run'  => array( $this, 'op_remove_page_schema' ),
				'perm' => $edit,
				'desc' => 'Remove a schema item from a page: { post_id, schema_id }. Undoable from History.',
			),
		);
	}

	// ------------------------------------------------------------------ reads

	/** @return array */
	public function op_list_types( array $args ): array {
		$groups = array();
		foreach ( RankOrbit_MCP_Schema_Types::known() as $type => $def ) {
			if ( in_array( $type, RankOrbit_MCP_Schema_Types::LOCAL_BUSINESS, true ) && 'LocalBusiness' !== $type ) {
				continue;
			}
			$groups[ $def['group'] ][ $type ] = array_filter(
				array(
					'required'    => $def['required'],
					'recommended' => $def['recommended'],
					'note'        => $def['note'] ?? null,
				)
			);
		}
		return array(
			'output'             => RankOrbit_MCP_Schema::output_mode(),
			'output_note'        => $this->output_note(),
			'site_profile_types' => array_merge( array( 'Organization', 'Person' ), RankOrbit_MCP_Schema_Types::LOCAL_BUSINESS ),
			'business'           => $groups['business'] ?? array(),
			'page'               => $groups['page'] ?? array(),
			'content'            => $groups['content'] ?? array(),
			'custom'             => 'Any other schema.org type (for example MedicalProcedure, Offer, Place) is accepted with structural checks only.',
		);
	}

	/** @return array */
	public function op_get_site_profile( array $args ): array {
		$profile = RankOrbit_MCP_Schema::get_profile();
		return array(
			'profile' => $profile,
			'output'  => RankOrbit_MCP_Schema::output_mode(),
			'note'    => $profile ? $this->output_note() : 'No site profile yet. Set one with schema-write update-site-profile.',
		);
	}

	/** @return array|WP_Error */
	public function op_get_page_schema( array $args ) {
		$post = $this->require_post( $args );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$id    = (int) $post->ID;
		$nodes = array_values( RankOrbit_MCP_Schema::merge( array(), $id ) );
		return array(
			'post_id' => $id,
			'title'   => (string) get_the_title( $post ),
			'items'   => RankOrbit_MCP_Schema::get_items( $id ),
			'preview' => $nodes,
			'note'    => 'preview shows this module\'s nodes only; inspect-page shows the full graph the page outputs, including the SEO plugin\'s.',
		);
	}

	/** @return array|WP_Error */
	public function op_audit( array $args ) {
		$type    = isset( $args['post_type'] ) ? sanitize_key( (string) $args['post_type'] ) : 'any';
		$status  = isset( $args['status'] ) ? sanitize_key( (string) $args['status'] ) : 'publish';
		if ( 'any' === $status ) {
			// Rank Orbit MCP: every editable status except the trash.
			$status = array( 'publish', 'draft', 'pending', 'future', 'private' );
		}
		$limit   = isset( $args['limit'] ) ? max( 1, min( 200, absint( $args['limit'] ) ) ) : 50;
		$offset  = isset( $args['offset'] ) ? absint( $args['offset'] ) : 0;
		$without = ! empty( $args['without_schema'] );
		if ( 'any' !== $type && ! post_type_exists( $type ) ) {
			return new WP_Error( 'invalid_argument', 'Unknown post_type.', array( 'status' => 400 ) );
		}
		$types = 'any' === $type ? array_values( array_diff( get_post_types( array( 'public' => true ) ), array( 'attachment' ) ) ) : array( $type );
		$ids   = get_posts(
			array(
				'post_type'      => $types,
				'post_status'    => $status,
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'orderby'        => 'ID',
				'order'          => 'ASC',
			)
		);
		foreach ( array_chunk( array_map( 'intval', $ids ), 500 ) as $chunk ) {
			update_meta_cache( 'post', $chunk );
		}
		$rows    = array();
		$matched = 0;
		foreach ( $ids as $id ) {
			$id = (int) $id;
			if ( ! current_user_can( 'edit_post', $id ) ) {
				continue;
			}
			$items = RankOrbit_MCP_Schema::get_items( $id );
			if ( $without && $items ) {
				continue;
			}
			++$matched;
			if ( $matched <= $offset || count( $rows ) >= $limit ) {
				continue;
			}
			$rows[] = array(
				'post_id' => $id,
				'title'   => (string) get_the_title( $id ),
				'type'    => (string) get_post_type( $id ),
				'url'     => (string) get_permalink( $id ),
				'schema'  => array_values(
					array_map(
						static function ( $i ) {
							return $i['type'] . ( $i['enabled'] ? '' : ' (off)' );
						},
						$items
					)
				),
			);
		}
		return array(
			'status'       => $status,
			'site_profile' => RankOrbit_MCP_Schema::get_profile() ? RankOrbit_MCP_Schema::get_profile()['type'] : null,
			'total'        => $matched,
			'offset'       => $offset,
			'count'        => count( $rows ),
			'posts'        => $rows,
		);
	}

	/** @return array|WP_Error */
	public function op_inspect_page( array $args ) {
		if ( ! class_exists( 'EMCP_Tools_Frontend_Page_Fetcher' ) ) {
			return new WP_Error( 'unavailable', 'The page fetcher is not loaded.', array( 'status' => 500 ) );
		}
		$fetcher = new EMCP_Tools_Frontend_Page_Fetcher();
		$target  = $fetcher->resolve_target( $args );
		if ( is_wp_error( $target ) ) {
			return $target;
		}
		$res = $fetcher->fetch( $target['requested_url'] );
		if ( empty( $res['ok'] ) ) {
			return new WP_Error( 'fetch_failed', 'Could not load the page: ' . (string) ( $res['error'] ?? 'unknown error' ), array( 'status' => 502 ) );
		}
		$html   = (string) ( $res['body'] ?? '' );
		$blocks = array();
		if ( preg_match_all( '#<script[^>]+type=["\']application/ld\+json["\'][^>]*>(.*?)</script>#is', $html, $m ) ) {
			foreach ( $m[1] as $raw ) {
				$json = json_decode( trim( html_entity_decode( $raw, ENT_NOQUOTES ) ), true );
				if ( null === $json ) {
					$json = json_decode( trim( $raw ), true );
				}
				if ( ! is_array( $json ) ) {
					$blocks[] = array(
						'valid_json' => false,
						'error'      => json_last_error_msg(),
						'excerpt'    => substr( trim( $raw ), 0, 300 ),
					);
					continue;
				}
				$nodes = isset( $json['@graph'] ) && is_array( $json['@graph'] ) ? $json['@graph'] : ( array_is_list( $json ) ? $json : array( $json ) );
				$types = array();
				foreach ( $nodes as $node ) {
					foreach ( (array) ( $node['@type'] ?? array() ) as $t ) {
						$types[] = (string) $t;
					}
				}
				$blocks[] = array(
					'valid_json' => true,
					'types'      => array_values( array_unique( $types ) ),
					'nodes'      => count( $nodes ),
					'json'       => $json,
				);
			}
		}
		$all = array();
		foreach ( $blocks as $b ) {
			$all = array_merge( $all, $b['types'] ?? array() );
		}
		return array(
			'url'         => (string) ( $res['final_url'] ?? $target['requested_url'] ),
			'status_code' => (int) ( $res['status_code'] ?? 0 ),
			'blocks'      => count( $blocks ),
			'types'       => array_values( array_unique( $all ) ),
			'jsonld'      => $blocks,
			'note'        => 'Check rich result eligibility with Google\'s Rich Results Test (search.google.com/test/rich-results).',
		);
	}

	// ----------------------------------------------------------------- writes

	/** @return array|WP_Error */
	public function op_update_site_profile( array $args ) {
		$type = isset( $args['type'] ) ? (string) $args['type'] : '';
		if ( ! RankOrbit_MCP_Schema_Types::is_business( $type ) ) {
			return new WP_Error( 'invalid_argument', 'type must be Organization, Person, LocalBusiness or a LocalBusiness subtype. See list-types.', array( 'status' => 400 ) );
		}
		$data    = isset( $args['data'] ) && is_array( $args['data'] ) ? $args['data'] : array();
		$current = RankOrbit_MCP_Schema::get_profile();
		if ( ( ! isset( $args['merge'] ) || $args['merge'] ) && $current ) {
			$data = array_merge( $current['data'], $data );
		}
		$check = RankOrbit_MCP_Schema_Types::validate( $type, $data );
		if ( isset( $check['errors'] ) ) {
			return new WP_Error( 'invalid_schema', implode( ' ', $check['errors'] ), array( 'status' => 400 ) );
		}
		$before = get_option( RankOrbit_MCP_Schema::PROFILE_OPTION, '__ABSENT__' );
		$clean  = $check['data'];
		unset( $clean['@type'] );
		RankOrbit_MCP_Schema::save_profile( $type, $clean );
		$this->record_profile( $before, 'Updated schema site profile' );
		return array(
			'updated'  => true,
			'profile'  => RankOrbit_MCP_Schema::get_profile(),
			'warnings' => $check['warnings'],
			'output'   => RankOrbit_MCP_Schema::output_mode(),
		);
	}

	/** @return array */
	public function op_clear_site_profile( array $args ): array {
		$before = get_option( RankOrbit_MCP_Schema::PROFILE_OPTION, '__ABSENT__' );
		delete_option( RankOrbit_MCP_Schema::PROFILE_OPTION );
		if ( class_exists( 'RankOrbit_MCP_Cache_Purge' ) ) {
			RankOrbit_MCP_Cache_Purge::all();
		}
		if ( '__ABSENT__' !== $before ) {
			$this->record_profile( $before, 'Removed schema site profile' );
		}
		return array( 'cleared' => true );
	}

	/** @return array|WP_Error */
	public function op_add_page_schema( array $args ) {
		$post = $this->require_post( $args );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$id    = (int) $post->ID;
		$type  = isset( $args['type'] ) ? (string) $args['type'] : '';
		$items = RankOrbit_MCP_Schema::get_items( $id );
		if ( count( $items ) >= RankOrbit_MCP_Schema::MAX_ITEMS ) {
			return new WP_Error( 'too_many', 'A page can hold at most 20 schema items.', array( 'status' => 400 ) );
		}
		$page_like = RankOrbit_MCP_Schema_Types::is_page_type( $type ) || 'FAQPage' === $type;
		foreach ( $items as $existing ) {
			if ( $existing['type'] === $type && $page_like ) {
				return new WP_Error( 'duplicate', sprintf( 'This page already has a %s item (%s). Update it instead.', $type, $existing['id'] ), array( 'status' => 409 ) );
			}
			if ( $page_like && 'FAQPage' !== $type && RankOrbit_MCP_Schema_Types::is_page_type( $existing['type'] ) ) {
				return new WP_Error( 'duplicate', sprintf( 'This page already has the page type %s (%s). Update or remove it first.', $existing['type'], $existing['id'] ), array( 'status' => 409 ) );
			}
		}
		$faqs  = isset( $args['faqs'] ) && is_array( $args['faqs'] ) ? $args['faqs'] : array();
		$check = RankOrbit_MCP_Schema_Types::validate( $type, $args['data'] ?? array(), $faqs );
		if ( isset( $check['errors'] ) ) {
			return new WP_Error( 'invalid_schema', implode( ' ', $check['errors'] ), array( 'status' => 400 ) );
		}
		$item    = array(
			'id'      => RankOrbit_MCP_Schema::new_id(),
			'type'    => $type,
			'data'    => $check['data'],
			'enabled' => true,
			'updated' => time(),
		);
		$items[] = $item;
		RankOrbit_MCP_Schema::save_items( $id, $items );
		return array(
			'added'     => true,
			'post_id'   => $id,
			'schema_id' => $item['id'],
			'item'      => $item,
			'warnings'  => $check['warnings'],
			'output'    => RankOrbit_MCP_Schema::output_mode(),
		);
	}

	/** @return array|WP_Error */
	public function op_update_page_schema( array $args ) {
		$post = $this->require_post( $args );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$id    = (int) $post->ID;
		$sid   = isset( $args['schema_id'] ) ? (string) $args['schema_id'] : '';
		$items = RankOrbit_MCP_Schema::get_items( $id );
		$index = $this->find_item( $items, $sid );
		if ( null === $index ) {
			return new WP_Error( 'not_found', 'No schema item with that schema_id on this page. Call get-page-schema.', array( 'status' => 404 ) );
		}
		$item = $items[ $index ];
		if ( array_key_exists( 'data', $args ) || array_key_exists( 'faqs', $args ) ) {
			$data = isset( $args['data'] ) && is_array( $args['data'] ) ? $args['data'] : array();
			if ( ! isset( $args['merge'] ) || $args['merge'] ) {
				$base = $item['data'];
				unset( $base['@type'] );
				if ( array_key_exists( 'faqs', $args ) ) {
					unset( $base['mainEntity'] );
				}
				$data = array_merge( $base, $data );
			}
			$faqs  = isset( $args['faqs'] ) && is_array( $args['faqs'] ) ? $args['faqs'] : array();
			$check = RankOrbit_MCP_Schema_Types::validate( (string) $item['type'], $data, $faqs );
			if ( isset( $check['errors'] ) ) {
				return new WP_Error( 'invalid_schema', implode( ' ', $check['errors'] ), array( 'status' => 400 ) );
			}
			$item['data'] = $check['data'];
		} elseif ( ! array_key_exists( 'enabled', $args ) ) {
			return new WP_Error( 'missing_argument', 'Pass data, faqs or enabled.', array( 'status' => 400 ) );
		}
		if ( array_key_exists( 'enabled', $args ) ) {
			$item['enabled'] = (bool) $args['enabled'];
		}
		$item['updated'] = time();
		$items[ $index ] = $item;
		RankOrbit_MCP_Schema::save_items( $id, $items );
		return array(
			'updated'  => true,
			'post_id'  => $id,
			'item'     => $item,
			'warnings' => $check['warnings'] ?? array(),
		);
	}

	/** @return array|WP_Error */
	public function op_remove_page_schema( array $args ) {
		$post = $this->require_post( $args );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$id    = (int) $post->ID;
		$items = RankOrbit_MCP_Schema::get_items( $id );
		$index = $this->find_item( $items, isset( $args['schema_id'] ) ? (string) $args['schema_id'] : '' );
		if ( null === $index ) {
			return new WP_Error( 'not_found', 'No schema item with that schema_id on this page.', array( 'status' => 404 ) );
		}
		$removed = $items[ $index ];
		unset( $items[ $index ] );
		RankOrbit_MCP_Schema::save_items( $id, array_values( $items ) );
		return array(
			'removed'   => true,
			'post_id'   => $id,
			'schema_id' => $removed['id'],
			'type'      => $removed['type'],
		);
	}

	// ---------------------------------------------------------------- helpers

	/**
	 * @param array  $items Items.
	 * @param string $sid   Item id.
	 * @return int|null
	 */
	private function find_item( array $items, string $sid ): ?int {
		foreach ( $items as $i => $item ) {
			if ( '' !== $sid && $item['id'] === $sid ) {
				return (int) $i;
			}
		}
		return null;
	}

	/**
	 * @param array $args { post_id }.
	 * @return WP_Post|WP_Error
	 */
	private function require_post( array $args ) {
		$id = isset( $args['post_id'] ) ? absint( $args['post_id'] ) : 0;
		if ( ! $id ) {
			return new WP_Error( 'missing_argument', 'Missing required argument: post_id.', array( 'status' => 400 ) );
		}
		$post = get_post( $id );
		if ( ! $post || in_array( $post->post_type, array( 'revision', 'attachment' ), true ) ) {
			return new WP_Error( 'not_found', sprintf( 'No post with id %d.', $id ), array( 'status' => 404 ) );
		}
		if ( ! current_user_can( 'edit_post', $id ) ) {
			return new WP_Error( 'forbidden', 'You cannot edit this post.', array( 'status' => 403 ) );
		}
		return $post;
	}

	/**
	 * @param mixed  $before  Previous option value or '__ABSENT__'.
	 * @param string $summary History summary.
	 */
	private function record_profile( $before, string $summary ): void {
		if ( class_exists( 'EMCP_Tools_Change_Recorder' ) ) {
			EMCP_Tools_Change_Recorder::record_options( array( RankOrbit_MCP_Schema::PROFILE_OPTION => $before ), $summary, 'schema:profile', 'schema', 'update' );
		}
	}

	/** @return string */
	private function output_note(): string {
		switch ( RankOrbit_MCP_Schema::output_mode() ) {
			case 'yoast':
				return 'Output joins the Yoast SEO schema graph: the profile is merged into Yoast\'s Organization node and page types into its WebPage node.';
			case 'rankmath':
				return 'Output joins the Rank Math schema graph: the profile is merged into Rank Math\'s Organization node and page types into its WebPage node.';
			default:
				return 'No SEO plugin graph: this module prints its own JSON-LD block in the page head.';
		}
	}
}
