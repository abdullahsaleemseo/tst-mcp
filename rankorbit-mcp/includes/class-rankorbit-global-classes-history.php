<?php
/**
 * Rank Orbit MCP: History (undo) for Elementor global class writes.
 *
 * Written for this fork. create-, update-, delete- and reorder-global-class
 * write through Elementor's Global_Classes_Repository and were not recorded
 * in History, so they could not be undone and left no audit trail. Each write
 * now records the whole class set (items and order) as it was before, and an
 * undo puts that set back through the same repository (frontend and preview).
 * Undo is refused when the class set changed after the recorded write, unless
 * forced, like every other History entry.
 *
 * Deleting a class also makes Elementor strip it from every page that used it
 * (elementor/global_classes/cleanup). Those pages' Elementor data is kept with
 * the History entry and put back by the undo, so the restored class is applied
 * to the same elements again.
 *
 * Hooks into the upstream change log through its extension filters
 * (emcp_tools_change_apply_rollback, emcp_tools_change_current_hash), so it
 * also works for an undo from the admin History screen.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Global class History.
 */
final class RankOrbit_MCP_Global_Classes_History {

	const TYPE       = 'rankorbit-global-classes';
	const REPOSITORY = '\\Elementor\\Modules\\GlobalClasses\\Global_Classes_Repository';

	/** Register the undo handlers. */
	public static function boot(): void {
		add_filter( 'emcp_tools_change_apply_rollback', array( __CLASS__, 'apply_rollback' ), 10, 3 );
		add_filter( 'emcp_tools_change_current_hash', array( __CLASS__, 'current_hash' ), 10, 2 );
	}

	/**
	 * The class set as { items, order }, or null when unavailable.
	 *
	 * @return array|null
	 */
	public static function state(): ?array {
		$repo_class = self::REPOSITORY;
		if ( ! class_exists( $repo_class ) ) {
			return null;
		}
		try {
			$repo  = $repo_class::make();
			$all   = $repo->all();
			$items = method_exists( $all, 'get_items' ) ? $all->get_items() : $all;
			if ( is_object( $items ) && method_exists( $items, 'all' ) ) {
				$items = $items->all();
			}
			$items = (array) $items;
			foreach ( $items as $k => $v ) {
				$items[ $k ] = (array) $v;
			}
			$order = (array) $repo->get_order();
			if ( empty( $order ) ) {
				$order = array_keys( $items );
			}
			return array(
				'items' => $items,
				'order' => array_values( $order ),
			);
		} catch ( \Throwable $e ) {
			return null;
		}
	}

	/**
	 * @param array $state { items, order }.
	 * @return string
	 */
	public static function hash_state( array $state ): string {
		// Elementor returns items in storage order, not id order.
		$items = (array) ( $state['items'] ?? array() );
		ksort( $items );
		return md5( (string) wp_json_encode( array( 'items' => $items, 'order' => array_values( (array) ( $state['order'] ?? array() ) ) ) ) );
	}

	/**
	 * Raw Elementor data of the pages that use any of the given classes.
	 * Call before deleting the classes.
	 *
	 * @param string[] $class_ids Class ids.
	 * @return array<int,string> post id => raw _elementor_data.
	 */
	public static function pages_using( array $class_ids ): array {
		global $wpdb;
		$pages = array();
		foreach ( array_filter( array_map( 'strval', $class_ids ) ) as $class_id ) {
			// The id is stored as a JSON string in the element's classes prop.
			$like = '%' . $wpdb->esc_like( '"' . $class_id . '"' ) . '%';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_elementor_data' AND meta_value LIKE %s", $like ) );
			foreach ( $ids as $pid ) {
				$pid = (int) $pid;
				if ( ! isset( $pages[ $pid ] ) && 'revision' !== get_post_type( $pid ) ) {
					$raw = get_post_meta( $pid, '_elementor_data', true );
					if ( is_string( $raw ) && '' !== $raw ) {
						$pages[ $pid ] = $raw;
					}
				}
			}
		}
		return $pages;
	}

	/**
	 * Put a page's Elementor data back. Saved through the Elementor document
	 * when possible, so Elementor also rebuilds its index of which page uses
	 * which class (a raw meta write left it stale, and a later class removal
	 * then skipped the page).
	 *
	 * @param int    $pid Post id.
	 * @param string $raw Raw _elementor_data.
	 */
	private static function restore_page( int $pid, string $raw ): void {
		$elements = json_decode( $raw, true );
		try {
			if ( is_array( $elements ) && class_exists( '\\Elementor\\Plugin' ) && isset( \Elementor\Plugin::$instance->documents ) ) {
				$document = \Elementor\Plugin::$instance->documents->get( $pid, false );
				if ( $document && $document->save( array( 'elements' => $elements ) ) ) {
					if ( get_post_meta( $pid, '_elementor_data', true ) === $raw ) {
						return;
					}
				}
			}
		} catch ( \Throwable $e ) {
			// Fall through to the raw write.
			unset( $e );
		}
		update_post_meta( $pid, '_elementor_data', wp_slash( $raw ) );
	}

	/**
	 * Hash of the class set plus the current Elementor data of the given pages.
	 *
	 * @param array|null $state    Class set.
	 * @param int[]      $page_ids Page ids.
	 * @return string
	 */
	private static function full_hash( ?array $state, array $page_ids ): string {
		if ( null === $state ) {
			return '';
		}
		$hash = self::hash_state( $state );
		if ( empty( $page_ids ) ) {
			return $hash;
		}
		$pages = array();
		foreach ( $page_ids as $pid ) {
			$pages[ (int) $pid ] = md5( (string) get_post_meta( (int) $pid, '_elementor_data', true ) );
		}
		ksort( $pages );
		return md5( $hash . wp_json_encode( $pages ) );
	}

	/**
	 * Record a global class write. Call after the write, with the state read
	 * before it.
	 *
	 * @param array|null $before  State before the write.
	 * @param string     $action  Tool action, e.g. create-global-class.
	 * @param string     $summary History summary.
	 * @param array      $pages   pages_using() of deleted classes, read before the write.
	 * @return string Change id, or ''.
	 */
	public static function record( ?array $before, string $action, string $summary, array $pages = array() ): string {
		if ( null === $before || ! class_exists( 'EMCP_Tools_Change_Log' ) || EMCP_Tools_Change_Log::$suppress ) {
			return '';
		}
		$after = self::state();
		return EMCP_Tools_Change_Log::record(
			array(
				'domain'   => 'elementor',
				'action'   => $action,
				'target'   => 'Global classes',
				'summary'  => $summary,
				'rollback' => array(
					'type'       => self::TYPE,
					'before'     => $before,
					'pages'      => $pages,
					'after_hash' => self::full_hash( $after, array_keys( $pages ) ),
				),
			)
		);
	}

	/**
	 * emcp_tools_change_current_hash: the current class set's hash.
	 *
	 * @param string $hash Hash so far.
	 * @param array  $rb   Rollback ref.
	 * @return string
	 */
	public static function current_hash( $hash, $rb ) {
		if ( ! is_array( $rb ) || self::TYPE !== ( $rb['type'] ?? '' ) ) {
			return $hash;
		}
		$pages = isset( $rb['pages'] ) && is_array( $rb['pages'] ) ? array_keys( $rb['pages'] ) : array();
		return self::full_hash( self::state(), $pages );
	}

	/**
	 * emcp_tools_change_apply_rollback: put the recorded class set back.
	 *
	 * @param mixed $result Result so far (null when unhandled).
	 * @param array $rb     Rollback ref.
	 * @param bool  $force  Force flag.
	 * @return mixed true|WP_Error when handled.
	 */
	public static function apply_rollback( $result, $rb, $force = false ) {
		if ( ! is_array( $rb ) || self::TYPE !== ( $rb['type'] ?? '' ) ) {
			return $result;
		}
		$before     = isset( $rb['before'] ) && is_array( $rb['before'] ) ? $rb['before'] : null;
		$repo_class = self::REPOSITORY;
		if ( null === $before || ! class_exists( $repo_class ) ) {
			return new WP_Error( 'rollback_failed', __( 'The global class snapshot or Elementor Global Classes is not available.', 'emcp-tools' ) );
		}
		$items = (array) ( $before['items'] ?? array() );
		$order = array_values( (array) ( $before['order'] ?? array() ) );
		try {
			$repo_class::make()->put( $items, $order );
			$preview = $repo_class::make();
			if ( method_exists( $preview, 'set_preview' ) ) {
				$preview->set_preview( true )->put( $items, $order );
			}
		} catch ( \Throwable $e ) {
			return new WP_Error( 'rollback_failed', $e->getMessage() );
		}
		$now = self::state();
		if ( null === $now || self::hash_state( $now ) !== self::hash_state( array( 'items' => $items, 'order' => $order ) ) ) {
			return new WP_Error( 'rollback_failed', __( 'The global classes could not be restored exactly.', 'emcp-tools' ) );
		}
		// Put back the pages Elementor stripped the deleted classes from.
		$pages = isset( $rb['pages'] ) && is_array( $rb['pages'] ) ? $rb['pages'] : array();
		foreach ( $pages as $pid => $raw ) {
			if ( is_string( $raw ) && get_post( (int) $pid ) ) {
				self::restore_page( (int) $pid, $raw );
				if ( class_exists( 'RankOrbit_MCP_Cache_Purge' ) ) {
					RankOrbit_MCP_Cache_Purge::post( (int) $pid );
				}
			}
		}
		if ( ! empty( $pages ) && class_exists( '\\Elementor\\Plugin' ) && isset( \Elementor\Plugin::$instance->files_manager ) ) {
			\Elementor\Plugin::$instance->files_manager->clear_cache();
		}
		if ( class_exists( 'RankOrbit_MCP_Cache_Purge' ) ) {
			RankOrbit_MCP_Cache_Purge::all();
		}
		return true;
	}
}
