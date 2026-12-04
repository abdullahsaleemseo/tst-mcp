<?php
/**
 * Rank Orbit MCP: keeps Yoast SEO indexables in step with MCP writes and undo.
 *
 * Loaded on every request (it is tiny and has no dependencies) so that an undo
 * from the admin History screen, which does not load the MCP tool classes,
 * still refreshes the Yoast indexables of the posts and terms it restores.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Yoast indexable refresh helpers.
 */
final class RankOrbit_MCP_Yoast_Sync {

	/** Post meta prefix Yoast uses. */
	const PREFIX = '_yoast_wpseo_';

	/** Option holding every term's Yoast data. */
	const TAX_OPTION = 'wpseo_taxonomy_meta';

	/**
	 * Keep indexables current when History restores Yoast data. Called once
	 * from the bootstrap, so it also covers undo from the admin History screen.
	 */
	public static function boot(): void {
		if ( ! defined( 'WPSEO_VERSION' ) ) {
			return;
		}
		$on_meta = static function ( $meta_id, $object_id, $meta_key ) {
			if ( self::restoring() && is_string( $meta_key ) && 0 === strpos( $meta_key, self::PREFIX ) ) {
				self::rebuild_post( (int) $object_id );
			}
		};
		add_action( 'added_post_meta', $on_meta, 20, 3 );
		add_action( 'updated_post_meta', $on_meta, 20, 3 );
		add_action( 'deleted_post_meta', $on_meta, 20, 3 );
		add_action(
			'update_option_' . self::TAX_OPTION,
			static function ( $old, $new ) {
				if ( ! self::restoring() ) {
					return;
				}
				foreach ( self::changed_terms( is_array( $old ) ? $old : array(), is_array( $new ) ? $new : array() ) as $term_id ) {
					self::rebuild_term( $term_id );
				}
			},
			20,
			2
		);
	}

	/** Whether History is applying an undo right now. */
	private static function restoring(): bool {
		return class_exists( 'EMCP_Tools_Change_Log' ) && EMCP_Tools_Change_Log::$suppress;
	}

	/**
	 * Term ids whose entry differs between two wpseo_taxonomy_meta values.
	 *
	 * @param array $old Previous option value.
	 * @param array $new New option value.
	 * @return int[]
	 */
	public static function changed_terms( array $old, array $new ): array {
		$ids = array();
		foreach ( array_unique( array_merge( array_keys( $old ), array_keys( $new ) ) ) as $tax ) {
			if ( ! is_string( $tax ) || 'wpseo_already_validated' === $tax ) {
				continue;
			}
			$a = isset( $old[ $tax ] ) && is_array( $old[ $tax ] ) ? $old[ $tax ] : array();
			$b = isset( $new[ $tax ] ) && is_array( $new[ $tax ] ) ? $new[ $tax ] : array();
			foreach ( array_unique( array_merge( array_keys( $a ), array_keys( $b ) ) ) as $term_id ) {
				if ( ( $a[ $term_id ] ?? null ) !== ( $b[ $term_id ] ?? null ) ) {
					$ids[] = (int) $term_id;
				}
			}
		}
		return array_values( array_unique( array_filter( $ids ) ) );
	}

	/**
	 * Rebuild a post's Yoast indexable now.
	 *
	 * @param int $post_id Post id.
	 */
	public static function rebuild_post( int $post_id ): void {
		self::rebuild( '\\Yoast\\WP\\SEO\\Integrations\\Watchers\\Indexable_Post_Watcher', $post_id );
	}

	/**
	 * Rebuild a term's Yoast indexable now.
	 *
	 * @param int $term_id Term id.
	 */
	public static function rebuild_term( int $term_id ): void {
		self::rebuild( '\\Yoast\\WP\\SEO\\Integrations\\Watchers\\Indexable_Term_Watcher', $term_id );
	}

	/**
	 * @param string $watcher Yoast watcher class.
	 * @param int    $id      Object id.
	 */
	private static function rebuild( string $watcher, int $id ): void {
		if ( $id <= 0 || ! function_exists( 'YoastSEO' ) || ! class_exists( $watcher ) ) {
			return;
		}
		try {
			// Yoast's container keys class names without a leading backslash.
			$instance = YoastSEO()->classes->get( ltrim( $watcher, '\\' ) );
			if ( $instance && method_exists( $instance, 'build_indexable' ) ) {
				$instance->build_indexable( $id );
			}
		} catch ( \Throwable $e ) {
			// Yoast rebuilds on its own later (shutdown, next save or reindex).
			return;
		}
	}
}
