<?php
/**
 * WP-CLI: wp tst-mcp license <status|activate|deactivate|check>
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Manage the TST MCP license of this site.
 */
final class EMCP_Tools_License_CLI {

	/**
	 * Show the license status.
	 *
	 * @subcommand status
	 */
	public function status(): void {
		$s = EMCP_Tools_License::state();
		WP_CLI::line( 'Status:      ' . $s['status'] . ( $s['in_grace'] ? ' (offline grace)' : '' ) );
		if ( '' !== $s['reason'] && 'active' !== $s['status'] ) {
			WP_CLI::line( 'Reason:      ' . $s['reason'] );
		}
		WP_CLI::line( 'Key:         ' . ( $s['masked_key'] ?: '-' ) );
		WP_CLI::line( 'Site:        ' . EMCP_Tools_License::site_domain() );
		if ( $s['license'] ) {
			$l = $s['license'];
			WP_CLI::line( 'Plan:        ' . ( $l['plan'] ?? '' ) );
			WP_CLI::line( 'Sites used:  ' . (int) ( $l['sites_used'] ?? 0 ) . '/' . (int) ( $l['site_limit'] ?? 0 ) );
			WP_CLI::line( 'Expires:     ' . ( $l['expiry_date'] ?? 'never' ) );
		}
		WP_CLI::line( 'Last check:  ' . ( $s['checked_at'] ? gmdate( 'Y-m-d H:i:s', $s['checked_at'] ) . ' UTC' : '-' ) );
		if ( '' !== $s['last_error'] ) {
			WP_CLI::line( 'Last error:  ' . $s['last_error'] );
		}
	}

	/**
	 * Activate this site.
	 *
	 * ## OPTIONS
	 *
	 * <key>
	 * : License key, TST-XXXX-XXXX-XXXX.
	 *
	 * @subcommand activate
	 */
	public function activate( array $args ): void {
		[ $ok, $message ] = EMCP_Tools_License::activate( (string) ( $args[0] ?? '' ) );
		$ok ? WP_CLI::success( $message ) : WP_CLI::error( $message );
	}

	/**
	 * Deactivate this site and free its slot.
	 *
	 * ## OPTIONS
	 *
	 * [--force]
	 * : Remove the key here even if the server cannot be reached.
	 *
	 * @subcommand deactivate
	 */
	public function deactivate( array $args, array $assoc ): void {
		[ $ok, $message ] = EMCP_Tools_License::deactivate( ! empty( $assoc['force'] ) );
		$ok ? WP_CLI::success( $message ) : WP_CLI::error( $message );
	}

	/**
	 * Ask the license server for the current status now.
	 *
	 * @subcommand check
	 */
	public function check(): void {
		[ $ok, $message ] = EMCP_Tools_License::validate();
		$ok ? WP_CLI::success( $message ) : WP_CLI::warning( $message );
	}
}
