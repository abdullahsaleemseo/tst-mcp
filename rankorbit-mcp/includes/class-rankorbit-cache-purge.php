<?php
/**
 * Rank Orbit MCP: clear page caches after MCP writes.
 *
 * Written for this fork. Some MCP writes change a page without going through
 * wp_update_post() (Elementor data written straight to post meta, Yoast /
 * Rank Math / schema meta, settings), so the `save_post` hook that page-cache
 * plugins listen to never fires and visitors keep getting the old HTML. After
 * such a write this class asks the active cache plugins to drop the page (or,
 * for site-wide changes, everything).
 *
 * Purging is immediate rather than on shutdown: a long-running MCP process
 * (WP-CLI stdio) may never reach shutdown. Each post is purged once per
 * request. Every call is guarded, so a missing or changed cache plugin API
 * never breaks the write.
 *
 * APIs used were read from each plugin's source: 10Web Booster 2.34
 * (OptimizerWebPageCache), WP-Optimize 4.7 (WPO_Page_Cache), LiteSpeed Cache,
 * WP Rocket, W3 Total Cache, WP Super Cache, WP Fastest Cache, SiteGround
 * Speed Optimizer, Breeze.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Page cache purger.
 */
final class RankOrbit_MCP_Cache_Purge {

	/** @var array<int,bool> Posts already purged in this request. */
	private static $done = array();

	/** @var bool Whether a full purge already ran in this request. */
	private static $all_done = false;

	/**
	 * Drop the cached copy of one post (and its object cache).
	 *
	 * @param int $post_id Post id.
	 */
	public static function post( int $post_id ): void {
		if ( $post_id <= 0 || isset( self::$done[ $post_id ] ) || self::$all_done ) {
			return;
		}
		self::$done[ $post_id ] = true;

		if ( function_exists( 'clean_post_cache' ) ) {
			clean_post_cache( $post_id );
		}
		if ( function_exists( 'get_post' ) && ! get_post( $post_id ) ) {
			// Deleted (for example by an undo): its page is gone; cache plugins
			// expect an existing post and drop stale entries on their own.
			return;
		}
		$url = function_exists( 'get_permalink' ) ? (string) get_permalink( $post_id ) : '';

		self::attempt(
			static function () use ( $post_id ) {
				$class = '\\TenWebOptimizer\\WebPageCache\\OptimizerWebPageCache';
				if ( class_exists( $class ) && method_exists( $class, 'delete_cache_by_post_id' ) ) {
					$class::delete_cache_by_post_id( $post_id );
				}
			}
		);
		self::attempt(
			static function () use ( $post_id ) {
				if ( class_exists( 'WPO_Page_Cache' ) && method_exists( 'WPO_Page_Cache', 'delete_single_post_cache' ) ) {
					WPO_Page_Cache::delete_single_post_cache( $post_id );
				}
			}
		);
		self::attempt(
			static function () use ( $post_id ) {
				do_action( 'litespeed_purge_post', $post_id );
			}
		);
		self::attempt(
			static function () use ( $post_id ) {
				if ( function_exists( 'rocket_clean_post' ) ) {
					rocket_clean_post( $post_id );
				}
			}
		);
		self::attempt(
			static function () use ( $post_id ) {
				if ( function_exists( 'w3tc_flush_post' ) ) {
					w3tc_flush_post( $post_id );
				}
			}
		);
		self::attempt(
			static function () use ( $post_id ) {
				if ( function_exists( 'wp_cache_post_change' ) ) {
					wp_cache_post_change( $post_id );
				}
			}
		);
		self::attempt(
			static function () use ( $post_id ) {
				if ( isset( $GLOBALS['wp_fastest_cache'] ) && is_object( $GLOBALS['wp_fastest_cache'] ) && method_exists( $GLOBALS['wp_fastest_cache'], 'singleDeleteCache' ) ) {
					$GLOBALS['wp_fastest_cache']->singleDeleteCache( false, $post_id );
				}
			}
		);
		self::attempt(
			static function () use ( $url ) {
				if ( '' !== $url && function_exists( 'sg_cachepress_purge_cache' ) ) {
					sg_cachepress_purge_cache( $url );
				}
			}
		);

		/**
		 * Fires after Rank Orbit MCP purged a post's page cache, for cache layers
		 * it does not know (CDN, reverse proxy, host cache).
		 *
		 * @param int    $post_id Post id.
		 * @param string $url     Post URL.
		 */
		do_action( 'rankorbit_mcp_purge_post', $post_id, $url );
	}

	/**
	 * Clear everything when MCP tools (or a History undo) change the Elementor
	 * kit: global colors, fonts, classes and variables show on every page, and
	 * several global tools write the kit without a post save.
	 */
	public static function boot(): void {
		$on_meta = static function ( $meta_id, $object_id ) {
			if ( ! self::mcp_writing() ) {
				return;
			}
			$kit = (int) get_option( 'elementor_active_kit' );
			if ( $kit > 0 && (int) $object_id === $kit ) {
				self::all();
			}
		};
		add_action( 'added_post_meta', $on_meta, 99, 2 );
		add_action( 'updated_post_meta', $on_meta, 99, 2 );
		add_action( 'deleted_post_meta', $on_meta, 99, 2 );
	}

	/** Whether an MCP tool or a History undo is running in this request. */
	private static function mcp_writing(): bool {
		return ( class_exists( 'EMCP_Tools_Schema_Compat' ) && method_exists( 'EMCP_Tools_Schema_Compat', 'executing' ) && EMCP_Tools_Schema_Compat::executing() )
			|| ( class_exists( 'EMCP_Tools_Change_Log' ) && EMCP_Tools_Change_Log::$suppress );
	}

	/**
	 * Drop every cached page: for site-wide changes (global colors, fonts, SEO
	 * settings, the schema site profile) that show on every page.
	 */
	public static function all(): void {
		if ( self::$all_done ) {
			return;
		}
		self::$all_done = true;

		self::attempt(
			static function () {
				$class = '\\TenWebOptimizer\\WebPageCache\\OptimizerWebPageCache';
				if ( class_exists( $class ) && method_exists( $class, 'delete_all_cached_pages' ) ) {
					$class::delete_all_cached_pages();
				}
			}
		);
		self::attempt(
			static function () {
				if ( function_exists( 'WP_Optimize' ) && is_object( WP_Optimize() ) && method_exists( WP_Optimize(), 'get_page_cache' ) ) {
					$cache = WP_Optimize()->get_page_cache();
					if ( is_object( $cache ) && method_exists( $cache, 'purge' ) ) {
						$cache->purge();
					}
				}
			}
		);
		self::attempt(
			static function () {
				do_action( 'litespeed_purge_all' );
			}
		);
		self::attempt(
			static function () {
				if ( function_exists( 'rocket_clean_domain' ) ) {
					rocket_clean_domain();
				}
			}
		);
		self::attempt(
			static function () {
				if ( function_exists( 'w3tc_flush_all' ) ) {
					w3tc_flush_all();
				}
			}
		);
		self::attempt(
			static function () {
				if ( function_exists( 'wp_cache_clear_cache' ) ) {
					wp_cache_clear_cache();
				}
			}
		);
		self::attempt(
			static function () {
				if ( isset( $GLOBALS['wp_fastest_cache'] ) && is_object( $GLOBALS['wp_fastest_cache'] ) && method_exists( $GLOBALS['wp_fastest_cache'], 'deleteCache' ) ) {
					$GLOBALS['wp_fastest_cache']->deleteCache( false );
				}
			}
		);
		self::attempt(
			static function () {
				if ( function_exists( 'sg_cachepress_purge_everything' ) ) {
					sg_cachepress_purge_everything();
				}
			}
		);
		self::attempt(
			static function () {
				do_action( 'breeze_clear_all_cache' );
			}
		);

		/**
		 * Fires after Rank Orbit MCP purged all page caches.
		 */
		do_action( 'rankorbit_mcp_purge_all' );
	}

	/**
	 * Run one cache plugin call; a failure never breaks the MCP write.
	 *
	 * @param callable $fn Call.
	 */
	private static function attempt( callable $fn ): void {
		try {
			$fn();
		} catch ( \Throwable $e ) {
			return;
		}
	}

	/** Test seam: forget what was purged in this request. */
	public static function reset(): void {
		self::$done     = array();
		self::$all_done = false;
	}
}
