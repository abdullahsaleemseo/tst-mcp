<?php
/**
 * TST MCP: schema storage and front-end output.
 *
 * Written for TST MCP. Storage:
 * - Site business profile: option `emcp_tools_schema_profile` = { type, data, updated }.
 * - Page items: post meta `_emcp_tools_schema` = list of { id, type, data, enabled, updated }.
 *
 * Output joins the SEO plugin's own schema graph when there is one, so a page
 * carries one connected @graph instead of two:
 * - Yoast SEO: `wpseo_schema_graph` filter.
 * - Rank Math: `rank_math/json_ld` filter.
 * - Neither: one <script type="application/ld+json"> in wp_head.
 * The profile is merged into the SEO plugin's Organization node (keeping its
 * @id, so its own references stay valid) and page types are merged into its
 * WebPage node; everything else is added as new nodes linked by @id.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Schema store and graph builder.
 */
final class EMCP_Tools_Schema {

	const PROFILE_OPTION = 'emcp_tools_schema_profile';
	const META_KEY       = '_emcp_tools_schema';
	const MAX_ITEMS      = 20;

	/** Legacy storage keys, migrated once to the current keys. */
	const LEGACY_PROFILE_OPTION  = 'rankorbit_schema_profile';
	const LEGACY_META_KEY        = '_rankorbit_schema';
	const LEGACY_DEFAULTS_OPTION = 'rankorbit_mcp_defaults_version';
	const MIGRATED_FLAG          = 'emcp_tools_schema_migrated';

	/** Whether the output hooks are installed. */
	private static $booted = false;

	/**
	 * One-time move of the site profile, per-page schema meta and the module's
	 * defaults-applied counter from their legacy storage keys to the current
	 * ones. Guarded by a flag so the work runs once per site; safe to call from
	 * several entry points (init and front-end boot).
	 */
	public static function maybe_migrate(): void {
		if ( get_option( self::MIGRATED_FLAG ) ) {
			return;
		}
		global $wpdb;
		// Site business profile (option).
		$old_profile = get_option( self::LEGACY_PROFILE_OPTION, null );
		if ( null !== $old_profile && null === get_option( self::PROFILE_OPTION, null ) ) {
			update_option( self::PROFILE_OPTION, $old_profile, false );
		}
		delete_option( self::LEGACY_PROFILE_OPTION );
		// Module defaults-applied counter (option).
		$old_defaults = get_option( self::LEGACY_DEFAULTS_OPTION, null );
		if ( null !== $old_defaults && null === get_option( EMCP_Tools_Schema_Module::DEFAULTS_OPTION, null ) ) {
			update_option( EMCP_Tools_Schema_Module::DEFAULTS_OPTION, $old_defaults, true );
		}
		delete_option( self::LEGACY_DEFAULTS_OPTION );
		// Per-page schema items (post meta): rename the meta key in place.
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->postmeta} SET meta_key = %s WHERE meta_key = %s", self::META_KEY, self::LEGACY_META_KEY ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		update_option( self::MIGRATED_FLAG, 1, true );
	}

	/**
	 * Install the output hooks for whichever SEO plugin is active.
	 */
	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;
		self::maybe_migrate();
		add_action(
			'wp',
			static function () {
				if ( is_admin() || is_feed() || ( function_exists( 'wp_is_json_request' ) && wp_is_json_request() ) ) {
					return;
				}
				if ( defined( 'WPSEO_VERSION' ) ) {
					add_filter( 'wpseo_schema_graph', array( __CLASS__, 'filter_yoast' ), 99 );
					return;
				}
				if ( self::rankmath_prints_schema() ) {
					add_filter( 'rank_math/json_ld', array( __CLASS__, 'filter_rankmath' ), 99 );
					return;
				}
				add_action( 'wp_head', array( __CLASS__, 'print_standalone' ), 30 );
			}
		);
	}

	/**
	 * Which SEO plugin's graph the schema joins.
	 *
	 * @return string 'yoast'|'rankmath'|'standalone'
	 */
	public static function output_mode(): string {
		if ( defined( 'WPSEO_VERSION' ) ) {
			return 'yoast';
		}
		if ( self::rankmath_prints_schema() ) {
			return 'rankmath';
		}
		return 'standalone';
	}

	/**
	 * Whether Rank Math outputs a JSON-LD graph on the front end: its setup must
	 * be finished or skipped, and its Schema (rich-snippet) module on. When it
	 * does not, this module prints its own graph.
	 */
	public static function rankmath_prints_schema(): bool {
		if ( ! defined( 'RANK_MATH_VERSION' ) || ! class_exists( '\\RankMath\\Helper' ) ) {
			return false;
		}
		try {
			if ( method_exists( '\\RankMath\\Helper', 'is_invalid_registration' ) && \RankMath\Helper::is_invalid_registration() ) {
				return false;
			}
			if ( method_exists( '\\RankMath\\Helper', 'is_module_active' ) && ! \RankMath\Helper::is_module_active( 'rich-snippet' ) ) {
				return false;
			}
		} catch ( \Throwable $e ) {
			return false;
		}
		return true;
	}

	// ----------------------------------------------------------------- storage

	/** @return array{type:string,data:array,updated:int}|null */
	public static function get_profile(): ?array {
		$p = get_option( self::PROFILE_OPTION, null );
		if ( ! is_array( $p ) || empty( $p['type'] ) || ! is_array( $p['data'] ?? null ) ) {
			return null;
		}
		return $p;
	}

	/**
	 * @param string $type Type.
	 * @param array  $data Validated data.
	 */
	public static function save_profile( string $type, array $data ): void {
		update_option(
			self::PROFILE_OPTION,
			array(
				'type'    => $type,
				'data'    => $data,
				'updated' => time(),
			),
			true
		);
		if ( class_exists( 'EMCP_Tools_Cache_Purge' ) ) {
			EMCP_Tools_Cache_Purge::all(); // The profile is on every page.
		}
	}

	/**
	 * Page items.
	 *
	 * @param int $post_id Post id.
	 * @return array<int,array{id:string,type:string,data:array,enabled:bool,updated:int}>
	 */
	public static function get_items( int $post_id ): array {
		$items = get_post_meta( $post_id, self::META_KEY, true );
		if ( ! is_array( $items ) ) {
			return array();
		}
		$out = array();
		foreach ( $items as $item ) {
			if ( is_array( $item ) && ! empty( $item['id'] ) && ! empty( $item['type'] ) && is_array( $item['data'] ?? null ) ) {
				$item['enabled'] = ! isset( $item['enabled'] ) || (bool) $item['enabled'];
				$out[]           = $item;
			}
		}
		return $out;
	}

	/**
	 * @param int   $post_id Post id.
	 * @param array $items   Items.
	 */
	public static function save_items( int $post_id, array $items ): void {
		if ( ! $items ) {
			delete_post_meta( $post_id, self::META_KEY );
		} else {
			update_post_meta( $post_id, self::META_KEY, wp_slash( array_values( $items ) ) );
		}
		if ( class_exists( 'EMCP_Tools_Cache_Purge' ) ) {
			EMCP_Tools_Cache_Purge::post( $post_id );
		}
	}

	/** New short item id. */
	public static function new_id(): string {
		return substr( md5( uniqid( '', true ) . wp_rand() ), 0, 8 );
	}

	// ------------------------------------------------------------------ output

	/**
	 * Yoast graph filter.
	 *
	 * @param array $graph Yoast graph (list of nodes).
	 * @return array
	 */
	public static function filter_yoast( $graph ) {
		if ( ! is_array( $graph ) ) {
			return $graph;
		}
		return array_values( self::merge( array_values( $graph ), self::current_post_id() ) );
	}

	/**
	 * Rank Math JSON-LD filter.
	 *
	 * @param array $data Rank Math nodes keyed by name.
	 * @return array
	 */
	public static function filter_rankmath( $data ) {
		if ( ! is_array( $data ) ) {
			return $data;
		}
		return self::merge( $data, self::current_post_id() );
	}

	/** Print the graph when no SEO plugin provides one. */
	public static function print_standalone(): void {
		$graph = array_values( self::merge( array(), self::current_post_id() ) );
		if ( ! $graph ) {
			return;
		}
		$json = wp_json_encode(
			array(
				'@context' => 'https://schema.org',
				'@graph'   => $graph,
			),
			JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG
		);
		if ( $json ) {
			echo '<script type="application/ld+json" class="mcp-schema">' . $json . '</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON with < and > hex-escaped.
		}
	}

	/** Singular post being viewed, or 0. */
	private static function current_post_id(): int {
		if ( ! is_singular() ) {
			return 0;
		}
		$id = (int) get_queried_object_id();
		return $id > 0 ? $id : 0;
	}

	/**
	 * Merge the profile and the page items into a graph.
	 *
	 * @param array $graph   Existing nodes (list, or keyed for Rank Math).
	 * @param int   $post_id Singular post being viewed, or 0.
	 * @return array
	 */
	public static function merge( array $graph, int $post_id ): array {
		$home    = home_url( '/' );
		$site_id = '';

		$profile = self::get_profile();
		if ( $profile ) {
			$key           = self::find_org( $graph );
			$node          = $profile['data'];
			$node['@type'] = $profile['type'];
			if ( null !== $key ) {
				$site_id       = (string) $graph[ $key ]['@id'];
				$merged        = array_merge( $graph[ $key ], $node );
				$merged['@id'] = $site_id;
				$graph[ $key ] = $merged;
			} else {
				$site_id     = $home . '#business';
				$node['@id'] = $site_id;
				if ( empty( $node['url'] ) ) {
					$node['url'] = $home;
				}
				$graph = self::append( $graph, 'business', $node );
				// The SEO plugin has no Organization (no company set in Yoast, or
				// Rank Math left on its default "person"): its WebSite node names
				// no publisher, or a Person. A business profile is the publisher.
				$persons = array();
				foreach ( $graph as $existing ) {
					if ( is_array( $existing ) && ! empty( $existing['@id'] ) && in_array( 'Person', (array) ( $existing['@type'] ?? array() ), true ) ) {
						$persons[] = (string) $existing['@id'];
					}
				}
				foreach ( $graph as $k => $existing ) {
					if ( ! is_array( $existing ) || ! in_array( 'WebSite', (array) ( $existing['@type'] ?? array() ), true ) ) {
						continue;
					}
					$publisher = (string) ( $existing['publisher']['@id'] ?? '' );
					if ( '' === $publisher || ( 'Person' !== $profile['type'] && in_array( $publisher, $persons, true ) ) ) {
						$graph[ $k ]['publisher'] = array( '@id' => $site_id );
					}
				}
			}
		} else {
			$key = self::find_org( $graph );
			if ( null !== $key ) {
				$site_id = (string) $graph[ $key ]['@id'];
			}
		}

		if ( $post_id <= 0 ) {
			return $graph;
		}
		$items = array_filter(
			self::get_items( $post_id ),
			static function ( $i ) {
				return $i['enabled'];
			}
		);
		if ( ! $items ) {
			return $graph;
		}
		$url  = (string) get_permalink( $post_id );
		$post = get_post( $post_id );

		foreach ( $items as $item ) {
			$type = (string) $item['type'];
			$data = (array) $item['data'];

			if ( EMCP_Tools_Schema_Types::is_page_type( $type ) || 'FAQPage' === $type ) {
				$graph = self::merge_page_type( $graph, $url, $type, $data, $post );
				continue;
			}

			$node        = self::fill_defaults( $type, $data, $post, $url, $site_id );
			$node['@id'] = $url . '#' . strtolower( $type ) . '-' . $item['id'];
			$graph       = self::append( $graph, 'item_' . $item['id'], $node );
		}
		return $graph;
	}

	/**
	 * Apply a page type (and FAQ entities) to the page's WebPage node.
	 *
	 * @param array        $graph Graph.
	 * @param string       $url   Page URL.
	 * @param string       $type  Page type.
	 * @param array        $data  Item data.
	 * @param WP_Post|null $post  Post.
	 * @return array
	 */
	private static function merge_page_type( array $graph, string $url, string $type, array $data, $post ): array {
		unset( $data['@type'] );
		$key = self::find_webpage( $graph, $url );
		if ( null !== $key ) {
			$types = (array) ( $graph[ $key ]['@type'] ?? 'WebPage' );
			if ( ! in_array( $type, $types, true ) ) {
				$types[] = $type;
			}
			$graph[ $key ]          = array_merge( $graph[ $key ], $data );
			$graph[ $key ]['@type'] = count( $types ) === 1 ? $types[0] : array_values( array_unique( $types ) );
			return $graph;
		}
		$node = array_merge(
			array(
				'@type' => $type,
				'@id'   => $url,
				'url'   => $url,
				'name'  => $post ? wp_strip_all_tags( get_the_title( $post ) ) : '',
			),
			$data
		);
		return self::append( $graph, 'page', $node );
	}

	/**
	 * Fill properties the item leaves out from the post and the site profile.
	 *
	 * @param string       $type    Type.
	 * @param array        $data    Item data.
	 * @param WP_Post|null $post    Post.
	 * @param string       $url     Page URL.
	 * @param string       $site_id Site entity @id, or ''.
	 * @return array
	 */
	private static function fill_defaults( string $type, array $data, $post, string $url, string $site_id ): array {
		$site_ref = $site_id ? array( '@id' => $site_id ) : null;
		$set      = static function ( string $prop, $value ) use ( &$data ) {
			if ( null !== $value && '' !== $value && empty( $data[ $prop ] ) ) {
				$data[ $prop ] = $value;
			}
		};
		switch ( $type ) {
			case 'Service':
				$set( 'provider', $site_ref );
				$set( 'url', $url );
				break;
			case 'Event':
				$set( 'organizer', $site_ref );
				$set( 'url', $url );
				break;
			case 'Course':
				$set( 'provider', $site_ref );
				$set( 'url', $url );
				break;
			case 'JobPosting':
				$set( 'hiringOrganization', $site_ref );
				break;
			case 'Product':
			case 'SoftwareApplication':
			case 'Recipe':
			case 'HowTo':
				$set( 'url', $url );
				break;
			case 'Article':
			case 'BlogPosting':
			case 'NewsArticle':
				if ( $post ) {
					$set( 'headline', wp_strip_all_tags( get_the_title( $post ) ) );
					$set( 'datePublished', get_post_time( 'c', true, $post ) );
					$set( 'dateModified', get_post_modified_time( 'c', true, $post ) );
					$author = get_userdata( (int) $post->post_author );
					if ( $author ) {
						$set(
							'author',
							array(
								'@type' => 'Person',
								'name'  => $author->display_name,
							)
						);
					}
					$thumb = get_the_post_thumbnail_url( $post, 'full' );
					$set( 'image', $thumb ? $thumb : null );
				}
				$set( 'publisher', $site_ref );
				$set( 'mainEntityOfPage', array( '@id' => $url ) );
				break;
		}
		$data['@type'] = $type;
		return $data;
	}

	/**
	 * The SEO plugin's Organization / LocalBusiness node, if any.
	 *
	 * @param array $graph Graph.
	 * @return int|string|null Key.
	 */
	private static function find_org( array $graph ) {
		$fallback = null;
		foreach ( $graph as $key => $node ) {
			if ( ! is_array( $node ) || empty( $node['@id'] ) ) {
				continue;
			}
			$id = (string) $node['@id'];
			if ( '#organization' === substr( $id, -13 ) ) {
				return $key;
			}
			$types = (array) ( $node['@type'] ?? array() );
			$is_org = in_array( 'Organization', $types, true ) || EMCP_Tools_Schema_Types::is_business( (string) ( $types[0] ?? '' ) );
			if ( null === $fallback && $is_org && ! in_array( 'Person', $types, true ) ) {
				$fallback = $key;
			}
		}
		return $fallback;
	}

	/**
	 * The WebPage node for a URL, if any.
	 *
	 * @param array  $graph Graph.
	 * @param string $url   Page URL.
	 * @return int|string|null Key.
	 */
	private static function find_webpage( array $graph, string $url ) {
		foreach ( $graph as $key => $node ) {
			if ( ! is_array( $node ) ) {
				continue;
			}
			$types   = (array) ( $node['@type'] ?? array() );
			$is_page = (bool) array_intersect( $types, EMCP_Tools_Schema_Types::PAGE_TYPES );
			if ( ! $is_page ) {
				continue;
			}
			$id = (string) ( $node['@id'] ?? '' );
			$u  = (string) ( $node['url'] ?? '' );
			if ( $id === $url || $u === $url || rtrim( $id, '/' ) === rtrim( $url, '/' ) || rtrim( $u, '/' ) === rtrim( $url, '/' ) || ( '' !== $id && 0 === strpos( $id, $url . '#' ) ) ) {
				return $key;
			}
		}
		return null;
	}

	/**
	 * Append a node, keyed for Rank Math's keyed graph, listed otherwise.
	 *
	 * @param array  $graph Graph.
	 * @param string $key   Key for keyed graphs.
	 * @param array  $node  Node.
	 * @return array
	 */
	private static function append( array $graph, string $key, array $node ): array {
		if ( $graph && ! array_is_list( $graph ) ) {
			$graph[ $key ] = $node;
		} else {
			$graph[] = $node;
		}
		return $graph;
	}
}
