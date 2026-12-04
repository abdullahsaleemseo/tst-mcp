<?php
/**
 * Plugin auto-update client.
 *
 * Hooks WordPress's own update machinery so an active, licensed site sees
 * "update available" on the Plugins and Dashboard > Updates screens and can
 * update in one click. The new version and the signed, time-limited download
 * link come from the TST MCP license server (see EMCP_Tools_License::check_update()),
 * so only an active license is ever offered an update.
 *
 * @package EMCP_Tools
 */

defined( 'ABSPATH' ) || exit;

final class EMCP_Tools_Updater {

	/** Plugin folder slug (used by plugins_api and the update item). */
	const SLUG = 'rankorbit-mcp';

	/** Site transient caching the server's update-check answer. */
	const TRANSIENT = 'emcp_tools_update_check';

	/** How long to cache the answer. Must be shorter than the server's download-token life (2 h). */
	const CACHE_HOURS = 1;

	public static function init(): void {
		add_filter( 'pre_set_site_transient_update_plugins', array( __CLASS__, 'inject' ) );
		add_filter( 'plugins_api', array( __CLASS__, 'details' ), 20, 3 );
		add_action( 'upgrader_process_complete', array( __CLASS__, 'flush' ), 10, 0 );
		add_action( 'emcp_tools_license_check', array( __CLASS__, 'flush' ) ); // Re-check for updates when the daily license cron runs.
	}

	private static function plugin_file(): string {
		return defined( 'EMCP_TOOLS_BASENAME' ) ? EMCP_TOOLS_BASENAME : self::SLUG . '/emcp-tools.php';
	}

	private static function current_version(): string {
		return defined( 'EMCP_TOOLS_VERSION' ) ? EMCP_TOOLS_VERSION : '0';
	}

	/** Clears the cached answer (after an update, or on the daily cron). */
	public static function flush(): void {
		delete_site_transient( self::TRANSIENT );
	}

	/**
	 * The server's verified update payload, cached. Returns null when there is
	 * no update to offer (no license, offline, or already current).
	 *
	 * @return array<string,mixed>|null
	 */
	private static function payload(): ?array {
		$cached = get_site_transient( self::TRANSIENT );
		if ( false !== $cached ) {
			return is_array( $cached ) ? $cached : null;
		}
		$p = EMCP_Tools_License::check_update( self::current_version() );
		// Cache the array, or a scalar marker for "nothing to offer", so a logged-out
		// or offline site does not call the server on every admin page load.
		set_site_transient( self::TRANSIENT, is_array( $p ) ? $p : 0, self::CACHE_HOURS * HOUR_IN_SECONDS );
		return is_array( $p ) ? $p : null;
	}

	/**
	 * Add our update to the plugin update transient when a newer version exists.
	 *
	 * @param mixed $transient The update_plugins transient.
	 * @return mixed
	 */
	public static function inject( $transient ) {
		if ( ! is_object( $transient ) ) {
			return $transient;
		}
		$p = self::payload();
		$file = self::plugin_file();
		if (
			null === $p
			|| empty( $p['update_available'] )
			|| empty( $p['package'] )
			|| empty( $p['version'] )
			|| ! version_compare( (string) $p['version'], self::current_version(), '>' )
		) {
			// No update: make sure we leave no stale entry of ours behind.
			if ( isset( $transient->response[ $file ] ) ) {
				unset( $transient->response[ $file ] );
			}
			return $transient;
		}

		$item = array(
			'slug'         => self::SLUG,
			'plugin'       => $file,
			'new_version'  => (string) $p['version'],
			'package'      => (string) $p['package'],
			'url'          => (string) ( $p['homepage'] ?? '' ),
			'tested'       => (string) ( $p['tested'] ?? '' ),
			'requires'     => (string) ( $p['requires'] ?? '' ),
			'requires_php' => (string) ( $p['requires_php'] ?? '' ),
			'icons'        => array(
				'1x' => EMCP_TOOLS_URL . 'assets/img/icon-sm.png',
				'2x' => EMCP_TOOLS_URL . 'assets/img/icon-sm.png',
			),
		);

		if ( ! isset( $transient->response ) || ! is_array( $transient->response ) ) {
			$transient->response = array();
		}
		$transient->response[ $file ] = (object) $item;
		return $transient;
	}

	/**
	 * Fill the "View details" popup for our plugin.
	 *
	 * @param mixed  $result The plugins_api result.
	 * @param string $action The requested action.
	 * @param object $args   Request args.
	 * @return mixed
	 */
	public static function details( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || empty( $args->slug ) || self::SLUG !== $args->slug ) {
			return $result;
		}
		$p = self::payload();
		if ( null === $p || empty( $p['version'] ) ) {
			return $result;
		}
		$name = class_exists( 'EMCP_Tools_White_Label' ) && method_exists( 'EMCP_Tools_White_Label', 'name' )
			? (string) EMCP_Tools_White_Label::name()
			: 'TST MCP';

		return (object) array(
			'name'          => $name,
			'slug'          => self::SLUG,
			'version'       => (string) $p['version'],
			'requires'      => (string) ( $p['requires'] ?? '' ),
			'tested'        => (string) ( $p['tested'] ?? '' ),
			'requires_php'  => (string) ( $p['requires_php'] ?? '' ),
			'homepage'      => (string) ( $p['homepage'] ?? '' ),
			'download_link' => (string) ( $p['package'] ?? '' ),
			'sections'      => array(
				'changelog' => wpautop( esc_html( (string) ( $p['changelog'] ?? '' ) ) ),
			),
		);
	}
}
