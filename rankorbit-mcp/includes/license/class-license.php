<?php
/**
 * TST MCP license client.
 *
 * Talks to the TST MCP license server (https://mcp.trickysofttech.com/license),
 * verifies every answer with the Ed25519 public key below, keeps the last
 * verified answer, and decides whether the plugin may run.
 *
 * Trust model:
 * - Only answers signed by the license server's private key count. A fake
 *   server, a proxy that edits the JSON, or an unsigned answer is ignored.
 * - The stored state is the signed answer itself and is verified again on every
 *   request, so editing the option in the database does not unlock anything.
 * - Offline grace: when the server cannot be reached (timeout, DNS, 5xx, rate
 *   limit, or an answer that fails verification), the last verified "active"
 *   answer stays valid for GRACE_DAYS after the server signed it.
 * - A verified "expired", "suspended", "cancelled", "pending", unknown key or
 *   "not activated" answer locks the plugin at once (kill switch).
 *
 * @package EMCP_Tools
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class EMCP_Tools_License {

	/**
	 * License server's Ed25519 PUBLIC key (base64, 32 bytes).
	 *
	 * Replace the placeholder with the contents of license-server/keys/public.key
	 * (printed by `php bin/generate-keypair.php`) before building a release.
	 * It is a class constant on purpose: wp-config.php cannot override it.
	 * Never put the private key here.
	 */
	const PUBLIC_KEY = 'Zt39kXxkloscgkdWItu1YchHNWPymAKT6ixJfXre9Zg=';

	/** License API base URL (no trailing slash). */
	const API_URL = 'https://mcp.trickysofttech.com/license';

	/** Server id the license server puts in every signed answer. */
	const SERVER_ID = 'mcp.trickysofttech.com';

	/** Days the last verified "active" answer stays valid while the server is unreachable. */
	const GRACE_DAYS = 7;

	/** Option holding the key and the last verified answer. */
	const OPTION = 'emcp_tools_license';

	/** Daily validation event (emcp_tools_ prefix: the deactivator clears it). */
	const CRON_HOOK = 'emcp_tools_license_check';

	/** Answers that mean "this license may not run here" (kill switch). */
	const DEFINITIVE_FAILURES = array( 'invalid_key', 'invalid_domain', 'license_pending', 'license_suspended', 'license_expired', 'license_cancelled', 'not_activated' );

	/** Answers that mean "this site is licensed". */
	const SUCCESS_CODES = array( 'activated', 'already_active', 'valid' );

	/** @var array|null Per-request cache of state(). */
	private static $state = null;

	// ----------------------------------------------------------------- setup

	/** Hooks that must exist whether or not the plugin is licensed. */
	public static function init(): void {
		add_action( self::CRON_HOOK, array( __CLASS__, 'cron_check' ) );
		add_action( 'init', array( __CLASS__, 'ensure_cron' ) );
		if ( is_admin() ) {
			require_once __DIR__ . '/class-license-admin.php';
			EMCP_Tools_License_Admin::init();
		}
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			require_once __DIR__ . '/class-license-cli.php';
			WP_CLI::add_command( 'tst-mcp license', 'EMCP_Tools_License_CLI' );
		}
	}

	/** Whether the plugin's tools and features may run on this request. */
	public static function is_active(): bool {
		return 'active' === self::state()['status'];
	}

	/**
	 * Current license state, from the stored signed answer.
	 *
	 * @return array{status:string, reason:string, key:string, masked_key:string, license:array, checked_at:int, grace_until:int, in_grace:bool, last_error:string, last_attempt:int}
	 *   status: none | active | locked
	 */
	public static function state(): array {
		if ( null !== self::$state ) {
			return self::$state;
		}
		$opt   = self::option();
		$state = array(
			'status'       => 'none',
			'reason'       => '',
			'key'          => $opt['key'],
			'masked_key'   => self::mask( $opt['key'] ),
			'license'      => array(),
			'checked_at'   => 0,
			'grace_until'  => 0,
			'in_grace'     => false,
			'last_error'   => $opt['last_error'],
			'last_attempt' => $opt['last_attempt'],
		);
		if ( '' === $opt['key'] ) {
			$state['reason'] = __( 'Enter your TST MCP license key to turn the plugin on.', 'emcp-tools' );
			return self::$state = $state;
		}
		$state['status'] = 'locked';
		if ( ! self::public_key_configured() ) {
			$state['reason'] = __( 'This copy of TST MCP has no license public key configured. Install an official build from mcp.trickysofttech.com.', 'emcp-tools' );
			return self::$state = $state;
		}
		$p = is_array( $opt['signed'] ) ? self::verify( $opt['signed'] ) : null;
		if ( null === $p ) {
			$state['reason'] = is_array( $opt['signed'] )
				? __( 'The stored license answer failed its signature check. Click "Check now" or activate the license again.', 'emcp-tools' )
				: __( 'This site has not been activated yet.', 'emcp-tools' );
			return self::$state = $state;
		}
		$state['license']    = is_array( $p['license'] ?? null ) ? $p['license'] : array();
		$state['checked_at'] = (int) ( $p['issued_at'] ?? 0 );
		$state['grace_until'] = $state['checked_at'] + self::GRACE_DAYS * DAY_IN_SECONDS;

		$problem = self::payload_problem( $p, $opt['key'] );
		if ( null !== $problem ) {
			$state['reason'] = $problem;
			return self::$state = $state;
		}
		$now = time();
		if ( $state['checked_at'] > $now + DAY_IN_SECONDS ) {
			$state['reason'] = __( 'The last license check is dated in the future. Check this server\'s clock, then check the license again.', 'emcp-tools' );
			return self::$state = $state;
		}
		if ( $now > $state['grace_until'] ) {
			$state['reason'] = sprintf(
				/* translators: %d: number of days. */
				__( 'The license server could not be reached for more than %d days. Check the license again once this site can reach mcp.trickysofttech.com.', 'emcp-tools' ),
				self::GRACE_DAYS
			);
			return self::$state = $state;
		}
		$expiry = (string) ( $state['license']['expiry_date'] ?? '' );
		if ( '' !== $expiry && $expiry < gmdate( 'Y-m-d' ) ) {
			/* translators: %s: expiry date. */
			$state['reason'] = sprintf( __( 'This license expired on %s. Renew it, then check the license again.', 'emcp-tools' ), $expiry );
			return self::$state = $state;
		}
		$state['status']   = 'active';
		$state['in_grace'] = $now - $state['checked_at'] > 2 * DAY_IN_SECONDS;
		return self::$state = $state;
	}

	// --------------------------------------------------------------- actions

	/**
	 * Activates this site. Returns [ok, message].
	 *
	 * @return array{0:bool,1:string}
	 */
	public static function activate( string $key ): array {
		$key = strtoupper( trim( $key ) );
		if ( 1 !== preg_match( '/^TST-[A-Z0-9]{4}-[A-Z0-9]{4}-[A-Z0-9]{4}$/', $key ) ) {
			return array( false, __( 'Enter the key in the form TST-XXXX-XXXX-XXXX.', 'emcp-tools' ) );
		}
		if ( ! self::public_key_configured() ) {
			return array( false, self::state()['reason'] ?: __( 'No license public key is configured.', 'emcp-tools' ) );
		}
		$r = self::request( 'activate', $key );
		if ( null === $r['payload'] ) {
			return array( false, $r['error'] );
		}
		$p = $r['payload'];
		if ( true === ( $p['ok'] ?? false ) && in_array( $p['code'] ?? '', self::SUCCESS_CODES, true ) ) {
			self::save( array( 'key' => $key, 'signed' => $r['signed'], 'last_error' => '' ) );
			self::ensure_cron();
			return array( true, __( 'License activated. TST MCP is on.', 'emcp-tools' ) );
		}
		return array( false, self::message_for( $p ) );
	}

	/**
	 * Frees this site's slot on the server and removes the key here.
	 * With $force the key is removed here even when the server cannot be reached.
	 *
	 * @return array{0:bool,1:string}
	 */
	public static function deactivate( bool $force = false ): array {
		$key = self::option()['key'];
		if ( '' === $key ) {
			return array( true, __( 'No license key is stored.', 'emcp-tools' ) );
		}
		$r  = self::request( 'deactivate', $key );
		$ok = null !== $r['payload'] && true === ( $r['payload']['ok'] ?? false );
		if ( ! $ok && ! $force ) {
			return array( false, ( null === $r['payload'] ? $r['error'] : self::message_for( $r['payload'] ) ) . ' ' . __( 'The license was not deactivated. You can remove the key from this site only; its slot is then freed by the server after 30 days without checks.', 'emcp-tools' ) );
		}
		self::clear();
		return array( true, $ok ? __( 'License deactivated and its site slot freed. TST MCP is off on this site.', 'emcp-tools' ) : __( 'License key removed from this site. The server could not be told, so the slot is freed automatically after 30 days.', 'emcp-tools' ) );
	}

	/**
	 * Asks the server for the current status (daily cron, "Check now", admin fallback).
	 *
	 * @return array{0:bool,1:string}
	 */
	public static function validate(): array {
		$opt = self::option();
		if ( '' === $opt['key'] ) {
			return array( false, __( 'No license key is stored.', 'emcp-tools' ) );
		}
		$r = self::request( 'validate', $opt['key'] );
		if ( null === $r['payload'] ) {
			// Unreachable or unverifiable: keep the last verified answer (offline grace).
			self::save( array( 'last_error' => $r['error'] ) );
			return array( false, $r['error'] );
		}
		$p = $r['payload'];
		if ( true === ( $p['ok'] ?? false ) && in_array( $p['code'] ?? '', self::SUCCESS_CODES, true ) ) {
			self::save( array( 'signed' => $r['signed'], 'last_error' => '' ) );
			return array( true, __( 'License is active.', 'emcp-tools' ) );
		}
		if ( in_array( $p['code'] ?? '', self::DEFINITIVE_FAILURES, true ) ) {
			// Signed refusal: store it, which locks the plugin (kill switch).
			self::save( array( 'signed' => $r['signed'], 'last_error' => self::message_for( $p ) ) );
			return array( false, self::message_for( $p ) );
		}
		self::save( array( 'last_error' => self::message_for( $p ) ) );
		return array( false, self::message_for( $p ) );
	}

	/**
	 * Ask the license server whether a newer plugin version exists. Returns the
	 * verified update payload (version, package, requires, tested, changelog...)
	 * or null when there is no key, the site is not active, the server can't be
	 * reached, or the answer fails signature/binding checks. Only an active,
	 * activated license is ever offered an update (the server enforces this).
	 *
	 * @param string $version The plugin's current version.
	 * @return array<string,mixed>|null
	 */
	public static function check_update( string $version ): ?array {
		if ( ! self::is_active() ) {
			return null;
		}
		$opt = self::option();
		if ( '' === $opt['key'] ) {
			return null;
		}
		$r = self::request( 'update-check', $opt['key'], array( 'version' => $version ) );
		if ( null === $r['payload'] ) {
			return null;
		}
		$p = $r['payload'];
		if ( true !== ( $p['ok'] ?? false ) ) {
			return null;
		}
		return $p;
	}

	/** Daily WP-Cron callback. */
	public static function cron_check(): void {
		self::validate();
	}

	/** Keeps the daily event scheduled while a key is stored. */
	public static function ensure_cron(): void {
		$scheduled = wp_next_scheduled( self::CRON_HOOK );
		if ( '' === self::option()['key'] ) {
			if ( $scheduled ) {
				wp_clear_scheduled_hook( self::CRON_HOOK );
			}
			return;
		}
		if ( ! $scheduled ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	/**
	 * Fallback for sites whose WP-Cron does not run: an admin page view checks
	 * when the last attempt is older than $max_age seconds.
	 */
	public static function maybe_check( int $max_age ): void {
		$opt = self::option();
		if ( '' !== $opt['key'] && time() - $opt['last_attempt'] > $max_age ) {
			self::validate();
		}
	}

	// -------------------------------------------------------------- internals

	/** This site's host as the license server stores it (lower case, no www.). */
	public static function site_domain(): string {
		$host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$host = rtrim( $host, '.' );
		return 0 === strpos( $host, 'www.' ) ? substr( $host, 4 ) : $host;
	}

	public static function public_key_configured(): bool {
		$raw = base64_decode( self::PUBLIC_KEY, true );
		return false !== $raw && 32 === strlen( $raw );
	}

	/** API base URL; TST_MCP_LICENSE_API in wp-config.php can point to a test server (answers must still be signed). */
	public static function api_url(): string {
		$url = defined( 'TST_MCP_LICENSE_API' ) && is_string( TST_MCP_LICENSE_API ) && '' !== TST_MCP_LICENSE_API ? TST_MCP_LICENSE_API : self::API_URL;
		return untrailingslashit( $url );
	}

	/**
	 * POSTs to the license server and verifies the answer.
	 *
	 * @return array{payload:?array, signed:?array, error:string}
	 */
	private static function request( string $action, string $key, array $extra = array() ): array {
		self::save( array( 'last_attempt' => time() ) );
		$nonce    = wp_generate_password( 32, false, false );
		$domain   = self::site_domain();
		$response = wp_remote_post(
			self::api_url() . '/' . $action,
			array(
				'timeout'     => 15,
				'redirection' => 0,
				'headers'     => array(
					'Content-Type' => 'application/json',
					'Accept'       => 'application/json',
				),
				'body'        => wp_json_encode(
					array_merge(
						$extra,
						array(
							'license_key' => $key,
							'domain'      => $domain,
							'nonce'       => $nonce,
						)
					)
				),
				'user-agent'  => 'TST-MCP/' . ( defined( 'EMCP_TOOLS_VERSION' ) ? EMCP_TOOLS_VERSION : '0' ) . '; ' . home_url( '/' ),
			)
		);
		$fail = static function ( string $error ): array {
			return array( 'payload' => null, 'signed' => null, 'error' => $error );
		};
		if ( is_wp_error( $response ) ) {
			/* translators: %s: error message. */
			return $fail( sprintf( __( 'Could not reach the license server: %s', 'emcp-tools' ), $response->get_error_message() ) );
		}
		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( ! is_array( $body ) || ! is_array( $body['signature'] ?? null ) ) {
			/* translators: %d: HTTP status code. */
			return $fail( sprintf( __( 'The license server sent an unexpected answer (HTTP %d). Try again later.', 'emcp-tools' ), $code ) );
		}
		$p = self::verify( $body['signature'] );
		if ( null === $p ) {
			return $fail( __( 'The license server\'s answer could not be verified (bad signature). It was ignored.', 'emcp-tools' ) );
		}
		// Bind the answer to this request: action, key, site and our nonce.
		if ( ( $p['action'] ?? '' ) !== $action || ( $p['nonce'] ?? '' ) !== $nonce
			|| ! hash_equals( hash( 'sha256', $key ), (string) ( $p['license_key_hash'] ?? '' ) )
			|| ( null !== ( $p['domain'] ?? null ) && $p['domain'] !== $domain ) ) {
			return $fail( __( 'The license server\'s answer does not match this request. It was ignored.', 'emcp-tools' ) );
		}
		return array( 'payload' => $p, 'signed' => $body['signature'], 'error' => '' );
	}

	/** Verifies a signature block; returns the signed payload or null. */
	public static function verify( array $signature ): ?array {
		if ( ! self::public_key_configured() || 'Ed25519' !== ( $signature['alg'] ?? '' ) || ! function_exists( 'sodium_crypto_sign_verify_detached' ) ) {
			return null;
		}
		$json = base64_decode( (string) ( $signature['payload'] ?? '' ), true );
		$sig  = base64_decode( (string) ( $signature['sig'] ?? '' ), true );
		if ( false === $json || false === $sig || 64 !== strlen( $sig ) ) {
			return null;
		}
		try {
			if ( ! sodium_crypto_sign_verify_detached( $sig, $json, base64_decode( self::PUBLIC_KEY, true ) ) ) {
				return null;
			}
		} catch ( \Throwable $e ) {
			return null;
		}
		$p = json_decode( $json, true );
		return is_array( $p ) && self::SERVER_ID === ( $p['server'] ?? '' ) ? $p : null;
	}

	/** Why a verified stored answer does not license this site, or null when it does. */
	private static function payload_problem( array $p, string $key ): ?string {
		if ( ! hash_equals( hash( 'sha256', $key ), (string) ( $p['license_key_hash'] ?? '' ) ) ) {
			return __( 'The stored answer belongs to another key. Check the license again.', 'emcp-tools' );
		}
		if ( ( $p['domain'] ?? '' ) !== self::site_domain() ) {
			/* translators: %s: domain. */
			return sprintf( __( 'This site\'s address changed (the license was activated for %s). Activate the license again.', 'emcp-tools' ), (string) ( $p['domain'] ?? '?' ) );
		}
		if ( true !== ( $p['ok'] ?? false ) || ! in_array( $p['code'] ?? '', self::SUCCESS_CODES, true ) || 'active' !== ( $p['license']['status'] ?? '' ) ) {
			return self::message_for( $p );
		}
		return null;
	}

	/** Human message for a verified answer. */
	public static function message_for( array $p ): string {
		switch ( (string) ( $p['code'] ?? '' ) ) {
			case 'limit_reached':
				/* translators: %s: server message such as "limit reached (5/5)". */
				return sprintf( __( 'No free site slot on this license: %s. Deactivate it on another site, or upgrade the plan.', 'emcp-tools' ), (string) ( $p['message'] ?? '' ) );
			case 'invalid_key':
				return __( 'This license key does not exist. Check it and try again.', 'emcp-tools' );
			case 'license_pending':
				return __( 'This license is waiting for payment approval.', 'emcp-tools' );
			case 'license_suspended':
				return __( 'This license is suspended. Contact Tricky Soft Tech.', 'emcp-tools' );
			case 'license_expired':
				return __( 'This license has expired. Renew it to turn TST MCP back on.', 'emcp-tools' );
			case 'license_cancelled':
				return __( 'This license has been cancelled.', 'emcp-tools' );
			case 'not_activated':
				return __( 'This site is no longer activated on the license (its slot was freed). Activate it again.', 'emcp-tools' );
			case 'invalid_domain':
				return __( 'The license server did not accept this site\'s address.', 'emcp-tools' );
			case 'rate_limited':
				return __( 'Too many license checks. Try again in a minute.', 'emcp-tools' );
			default:
				return '' !== (string) ( $p['message'] ?? '' ) ? (string) $p['message'] : __( 'The license server refused the request.', 'emcp-tools' );
		}
	}

	/** @return array{key:string, signed:?array, last_error:string, last_attempt:int} */
	private static function option(): array {
		$o = get_option( self::OPTION, array() );
		$o = is_array( $o ) ? $o : array();
		return array(
			'key'          => is_string( $o['key'] ?? null ) ? $o['key'] : '',
			'signed'       => is_array( $o['signed'] ?? null ) ? $o['signed'] : null,
			'last_error'   => is_string( $o['last_error'] ?? null ) ? $o['last_error'] : '',
			'last_attempt' => (int) ( $o['last_attempt'] ?? 0 ),
		);
	}

	private static function save( array $changes ): void {
		update_option( self::OPTION, array_merge( self::option(), $changes ), true );
		self::$state = null;
	}

	private static function clear(): void {
		delete_option( self::OPTION );
		wp_clear_scheduled_hook( self::CRON_HOOK );
		self::$state = null;
	}

	private static function mask( string $key ): string {
		return '' === $key ? '' : substr( $key, 0, 4 ) . '••••-••••-' . substr( $key, -4 );
	}

	/**
	 * While locked, keep the MCP endpoint answering so AI clients show a clear
	 * reason instead of a 404.
	 */
	public static function register_locked_endpoint(): void {
		add_action(
			'rest_api_init',
			static function () {
				register_rest_route(
					'mcp',
					'/tst-mcp-server',
					array(
						'methods'             => array( 'GET', 'POST', 'DELETE' ),
						'permission_callback' => '__return_true',
						'callback'            => static function () {
							return new WP_REST_Response(
								array(
									'jsonrpc' => '2.0',
									'id'      => null,
									'error'   => array(
										'code'    => -32001,
										'message' => self::brand_text( 'TST MCP is paused on this site: ' . wp_strip_all_tags( self::state()['reason'] ) . ' A site administrator can fix this under TST MCP > License.' ),
									),
								),
								403
							);
						},
					)
				);
			}
		);
	}

	/**
	 * Best-effort slot release when the plugin is deleted (called by the uninstaller).
	 */
	/** White-label name for plain (non-gettext) text. */
	private static function brand_text( string $text ): string {
		return class_exists( 'EMCP_Tools_White_Label' ) ? EMCP_Tools_White_Label::rebrand( $text ) : $text;
	}

	public static function release_on_uninstall(): void {
		$opt = self::option();
		if ( '' === $opt['key'] ) {
			return;
		}
		wp_remote_post(
			self::api_url() . '/deactivate',
			array(
				'timeout'  => 5,
				'blocking' => true,
				'headers'  => array( 'Content-Type' => 'application/json' ),
				'body'     => wp_json_encode( array( 'license_key' => $opt['key'], 'domain' => self::site_domain() ) ),
			)
		);
		delete_option( self::OPTION );
	}
}
