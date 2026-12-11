<?php
/**
 * Builder knowledge provider.
 *
 * Serves the curated block/widget catalog maps (Kadence/Spectra TITLES,
 * CATEGORY, HIGHLIGHT, STRUCTURE) from the TST MCP license server, so the full
 * curation need not ship in the plugin. Every map access falls back to the
 * class's own bundled constant, so behaviour is identical when the server is
 * unreachable, the site is unlicensed, or the answer cannot be verified.
 *
 * Design notes:
 *  - Reuses the license client's signed-answer verification
 *    (EMCP_Tools_License::verify) and public key. The answer is Ed25519-signed
 *    and bound to this site's key + domain + our nonce, exactly like /validate.
 *  - NEVER touches license state. It does its own HTTP and does not call the
 *    private request() path, so it cannot disturb the license re-check cadence
 *    (which keys off the license option's last_attempt).
 *  - Caches the verified pack in an option for 24h; on a failed refresh it keeps
 *    the last good pack (stale-OK) and backs off for 15 min before retrying, so
 *    a slow or down server never adds latency to more than one build.
 *  - A static per-request cache means the option is read (and a fetch possibly
 *    attempted) at most once per request, however many maps are looked up.
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Fetches and caches the curated builder-knowledge pack.
 */
final class EMCP_Tools_Builder_Knowledge {

	/** Stored verified pack: { pack_version, knowledge, fetched_at, checked_at }. */
	const OPTION = 'emcp_tools_builder_knowledge';

	/** Server route (under the license API base). */
	const ACTION = 'builder-knowledge';

	/** Refresh the pack when the stored copy is older than this (seconds). */
	const MAX_AGE = DAY_IN_SECONDS;

	/** After a failed fetch, wait this long before trying again (seconds). */
	const RETRY_BACKOFF = 900;

	/** Per-request memo of the knowledge array (null = not computed yet). */
	private static $memo = null;

	/**
	 * Returns a curated map for a catalog, or the caller's bundled fallback.
	 *
	 * @param string $catalog  Catalog key, e.g. 'kadence' or 'spectra'.
	 * @param string $name     Map name, e.g. 'CATEGORY', 'TITLES', 'HIGHLIGHT', 'STRUCTURE'.
	 * @param array  $fallback The class's own bundled constant for this map.
	 * @return array The server map when present and non-empty, else $fallback.
	 */
	public static function map( string $catalog, string $name, array $fallback ): array {
		$knowledge = self::knowledge();
		$server    = $knowledge[ $catalog ][ $name ] ?? null;
		return ( is_array( $server ) && array() !== $server ) ? $server : $fallback;
	}

	/**
	 * The current knowledge array (possibly empty). Computed once per request.
	 *
	 * @return array
	 */
	private static function knowledge(): array {
		if ( null !== self::$memo ) {
			return self::$memo;
		}

		$store     = get_option( self::OPTION, array() );
		$store     = is_array( $store ) ? $store : array();
		$knowledge = isset( $store['knowledge'] ) && is_array( $store['knowledge'] ) ? $store['knowledge'] : array();
		$fetched   = (int) ( $store['fetched_at'] ?? 0 );
		$checked   = (int) ( $store['checked_at'] ?? 0 );
		$now       = time();

		$fresh_enough = array() !== $knowledge && ( $now - $fetched ) < self::MAX_AGE;
		$backing_off  = ( $now - $checked ) < self::RETRY_BACKOFF;

		if ( ! $fresh_enough && ! $backing_off ) {
			$fetched_pack = self::fetch( (string) ( $store['pack_version'] ?? '' ) );
			if ( null !== $fetched_pack ) {
				// Success. 'unchanged' means keep current knowledge, refresh timers.
				if ( true === ( $fetched_pack['unchanged'] ?? false ) ) {
					$store['fetched_at'] = $now;
				} else {
					$store = array(
						'pack_version' => (string) $fetched_pack['pack_version'],
						'knowledge'    => $fetched_pack['knowledge'],
						'fetched_at'   => $now,
					);
					$knowledge = $fetched_pack['knowledge'];
				}
			}
			// Record the attempt either way, so failures back off.
			$store['checked_at'] = $now;
			update_option( self::OPTION, $store, false );
		}

		self::$memo = $knowledge;
		return self::$memo;
	}

	/**
	 * Fetches and verifies the pack from the license server.
	 *
	 * @param string $have_version pack_version already cached ('' for none).
	 * @return array|null { pack_version, knowledge }|{ unchanged:true } on success; null to use the fallback.
	 */
	private static function fetch( string $have_version ): ?array {
		if ( ! class_exists( 'EMCP_Tools_License' )
			|| ! EMCP_Tools_License::public_key_configured()
			|| ! function_exists( 'sodium_crypto_sign_verify_detached' ) ) {
			return null;
		}

		$state = EMCP_Tools_License::state();
		$key   = (string) ( $state['key'] ?? '' );
		if ( '' === $key ) {
			return null; // Unlicensed: no fetch, caller falls back.
		}

		$domain = EMCP_Tools_License::site_domain();
		$nonce  = wp_generate_password( 32, false, false );

		$response = wp_remote_post(
			EMCP_Tools_License::api_url() . '/' . self::ACTION,
			array(
				'timeout'     => 15,
				'redirection' => 0,
				'headers'     => array(
					'Content-Type' => 'application/json',
					'Accept'       => 'application/json',
				),
				'body'        => wp_json_encode(
					array(
						'license_key'  => $key,
						'domain'       => $domain,
						'nonce'        => $nonce,
						'pack_version' => $have_version,
					)
				),
				'user-agent'  => 'TST-MCP/' . ( defined( 'EMCP_TOOLS_VERSION' ) ? EMCP_TOOLS_VERSION : '0' ) . '; ' . home_url( '/' ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return null;
		}
		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $body ) || ! is_array( $body['signature'] ?? null ) ) {
			return null;
		}

		$p = EMCP_Tools_License::verify( $body['signature'] );
		if ( null === $p ) {
			return null; // Bad signature or wrong server.
		}

		// Bind the verified answer to this exact request.
		if ( self::ACTION !== ( $p['action'] ?? '' )
			|| ( $p['nonce'] ?? '' ) !== $nonce
			|| ! hash_equals( hash( 'sha256', $key ), (string) ( $p['license_key_hash'] ?? '' ) )
			|| ( null !== ( $p['domain'] ?? null ) && $p['domain'] !== $domain ) ) {
			return null;
		}

		// Only an ok answer carries a pack; anything else => fall back.
		if ( true !== ( $p['ok'] ?? false ) ) {
			return null;
		}

		if ( true === ( $p['pack_unchanged'] ?? false ) ) {
			return array( 'unchanged' => true );
		}

		if ( ! isset( $p['knowledge'] ) || ! is_array( $p['knowledge'] ) || ! is_string( $p['pack_version'] ?? null ) ) {
			return null;
		}

		return array(
			'pack_version' => (string) $p['pack_version'],
			'knowledge'    => $p['knowledge'],
		);
	}
}
