<?php
/**
 * Shared helpers for the TST MCP website: config, escaping, sessions, CSRF,
 * spam checks, rate limits, order storage and signed order links.
 */

declare(strict_types=1);

if ( ! defined( 'TST_SITE' ) ) {
	define( 'TST_SITE', true );
}
define( 'TST_ROOT', dirname( __DIR__ ) );
define( 'TST_STORAGE', TST_ROOT . '/storage' );

require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/layout.php';

/** Config: inc/config.php (or the file in TST_SITE_CONFIG), falling back to the sample. */
function cfg( ?string $key = null, $default = null ) {
	static $config = null;
	if ( null === $config ) {
		$file = getenv( 'TST_SITE_CONFIG' ) ?: __DIR__ . '/config.php';
		if ( ! is_file( $file ) ) {
			$file = __DIR__ . '/config.sample.php';
		}
		$config = require $file;
		$config['_configured'] = basename( $file ) !== 'config.sample.php'
			&& strlen( (string) ( $config['secret'] ?? '' ) ) >= 32
			&& false === strpos( (string) $config['secret'], 'CHANGE-ME' );
	}
	if ( null === $key ) {
		return $config;
	}
	return $config[ $key ] ?? $default;
}

function e( $value ): string {
	return htmlspecialchars( (string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
}

/** Absolute URL on this site. */
function site_url( string $path = '' ): string {
	return rtrim( (string) cfg( 'site_url' ), '/' ) . '/' . ltrim( $path, '/' );
}

function redirect( string $path ): void {
	header( 'Location: ' . $path, true, 303 );
	exit;
}

function is_https(): bool {
	return ( ! empty( $_SERVER['HTTPS'] ) && 'off' !== $_SERVER['HTTPS'] )
		|| ( $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '' ) === 'https'
		|| (int) ( $_SERVER['SERVER_PORT'] ?? 0 ) === 443;
}

function start_session(): void {
	if ( PHP_SESSION_ACTIVE === session_status() ) {
		return;
	}
	session_name( 'tstsite' );
	session_set_cookie_params(
		array(
			'lifetime' => 0,
			'path'     => '/',
			'secure'   => is_https(),
			'httponly' => true,
			'samesite' => 'Lax',
		)
	);
	session_start();
}

/** Security headers for every page. */
function send_headers(): void {
	header( 'X-Content-Type-Options: nosniff' );
	header( 'X-Frame-Options: SAMEORIGIN' );
	header( 'Referrer-Policy: strict-origin-when-cross-origin' );
	header( 'Permissions-Policy: camera=(), microphone=(), geolocation=()' );
}

/* ---------------------------------------------------------------------
 * Input
 * ------------------------------------------------------------------- */

/** One line of text: trimmed, no control characters (also blocks header injection), max length. */
function clean_line( $value, int $max = 120 ): string {
	$value = is_string( $value ) ? $value : '';
	$value = preg_replace( '/[\x00-\x1F\x7F]+/u', ' ', $value ) ?? '';
	$value = trim( preg_replace( '/\s+/u', ' ', $value ) ?? '' );
	return mb_substr( $value, 0, $max );
}

/** Multi-line text: keeps newlines, drops other control characters. */
function clean_text( $value, int $max = 3000 ): string {
	$value = is_string( $value ) ? str_replace( array( "\r\n", "\r" ), "\n", $value ) : '';
	$value = preg_replace( '/[\x00-\x08\x0B-\x1F\x7F]+/u', '', $value ) ?? '';
	return mb_substr( trim( $value ), 0, $max );
}

function valid_email( string $email ): bool {
	return strlen( $email ) <= 120 && false !== filter_var( $email, FILTER_VALIDATE_EMAIL );
}

function post( string $key ): string {
	return isset( $_POST[ $key ] ) && is_string( $_POST[ $key ] ) ? $_POST[ $key ] : '';
}

/* ---------------------------------------------------------------------
 * Spam protection: CSRF, honeypot, fill time, rate limit, optional Turnstile
 * ------------------------------------------------------------------- */

function csrf_token(): string {
	start_session();
	if ( empty( $_SESSION['csrf'] ) ) {
		$_SESSION['csrf'] = bin2hex( random_bytes( 32 ) );
	}
	return $_SESSION['csrf'];
}

/** Hidden fields every form carries. */
function form_guard_fields( string $form ): string {
	$ts  = (string) time();
	$sig = hash_hmac( 'sha256', $form . '|' . $ts, (string) cfg( 'secret' ) );
	$out = '<input type="hidden" name="csrf" value="' . e( csrf_token() ) . '">'
		. '<input type="hidden" name="ft" value="' . e( $ts . '.' . $sig ) . '">'
		// Honeypot: hidden from people, bots fill it in.
		. '<div class="hp" aria-hidden="true"><label>Leave this field empty <input type="text" name="website_url" tabindex="-1" autocomplete="off"></label></div>';
	$ts_cfg = cfg( 'turnstile' );
	if ( ! empty( $ts_cfg['site_key'] ) ) {
		$out .= '<div class="cf-turnstile" data-sitekey="' . e( $ts_cfg['site_key'] ) . '" data-theme="auto"></div>';
	}
	return $out;
}

function client_ip(): string {
	$header = cfg( 'trusted_ip_header' );
	if ( $header && ! empty( $_SERVER[ $header ] ) ) {
		return trim( explode( ',', (string) $_SERVER[ $header ] )[0] );
	}
	return (string) ( $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0' );
}

/** True when the IP is still under the limit for this form (and records the attempt). */
function rate_limit_ok( string $form ): bool {
	$limit  = cfg( 'rate_limit', array( 'max' => 5, 'window' => 600 ) );
	$dir    = storage_dir( 'ratelimit' );
	$file   = $dir . '/' . hash( 'sha256', $form . '|' . client_ip() . '|' . cfg( 'secret' ) ) . '.json';
	$now    = time();
	$fp     = fopen( $file, 'c+' );
	if ( ! $fp ) {
		return true; // Never block real customers because of a disk problem.
	}
	flock( $fp, LOCK_EX );
	$hits = json_decode( (string) stream_get_contents( $fp ), true );
	$hits = array_values( array_filter( is_array( $hits ) ? $hits : array(), static fn( $t ) => is_int( $t ) && $t > $now - (int) $limit['window'] ) );
	$ok   = count( $hits ) < (int) $limit['max'];
	if ( $ok ) {
		$hits[] = $now;
	}
	ftruncate( $fp, 0 );
	rewind( $fp );
	fwrite( $fp, json_encode( $hits ) );
	flock( $fp, LOCK_UN );
	fclose( $fp );
	return $ok;
}

function turnstile_ok(): bool {
	$ts = cfg( 'turnstile' );
	if ( empty( $ts['secret_key'] ) ) {
		return true;
	}
	$token = post( 'cf-turnstile-response' );
	if ( '' === $token ) {
		return false;
	}
	$ctx = stream_context_create(
		array(
			'http' => array(
				'method'  => 'POST',
				'header'  => "Content-Type: application/x-www-form-urlencoded\r\n",
				'content' => http_build_query( array( 'secret' => $ts['secret_key'], 'response' => $token, 'remoteip' => client_ip() ) ),
				'timeout' => 8,
			),
		)
	);
	$res = @file_get_contents( 'https://challenges.cloudflare.com/turnstile/v0/siteverify', false, $ctx );
	$res = is_string( $res ) ? json_decode( $res, true ) : null;
	return is_array( $res ) && ! empty( $res['success'] );
}

/**
 * Runs every spam check for a submitted form.
 *
 * @return string '' when the submission may go on, else a message for the visitor.
 */
function spam_check( string $form ): string {
	start_session();
	if ( ! cfg( '_configured' ) ) {
		// Without a private secret, order links and form tokens could be forged.
		site_log( 'setup', 'Form refused: create inc/config.php with a real secret (see inc/config.sample.php).' );
		return 'Online ordering is not set up yet. Please contact us on WhatsApp.';
	}
	if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
		return 'Please submit the form.';
	}
	if ( ! hash_equals( (string) ( $_SESSION['csrf'] ?? '' ), post( 'csrf' ) ) ) {
		return 'Your session expired. Please submit the form again.';
	}
	if ( '' !== post( 'website_url' ) ) {
		return 'Your submission could not be accepted.';
	}
	$parts = explode( '.', post( 'ft' ), 2 );
	$ts    = (int) ( $parts[0] ?? 0 );
	$sig   = (string) ( $parts[1] ?? '' );
	if ( ! hash_equals( hash_hmac( 'sha256', $form . '|' . $ts, (string) cfg( 'secret' ) ), $sig ) ) {
		return 'Your session expired. Please submit the form again.';
	}
	$age = time() - $ts;
	if ( $age < (int) cfg( 'min_fill_seconds', 3 ) ) {
		return 'That was quick! Please check the form and submit it again.';
	}
	if ( $age > 2 * 3600 ) {
		return 'The form was open too long. Please submit it again.';
	}
	if ( ! turnstile_ok() ) {
		return 'Please complete the "I am human" check.';
	}
	if ( ! rate_limit_ok( $form ) ) {
		return 'Too many submissions from your connection. Please wait a few minutes or contact us on WhatsApp.';
	}
	return '';
}

/* ---------------------------------------------------------------------
 * Storage (outside the public folders: storage/ is denied by .htaccess)
 * ------------------------------------------------------------------- */

function storage_dir( string $sub ): string {
	$dir = TST_STORAGE . '/' . $sub;
	if ( ! is_dir( $dir ) ) {
		mkdir( $dir, 0750, true );
	}
	return $dir;
}

function new_order_id(): string {
	$alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
	$tail     = '';
	for ( $i = 0; $i < 5; $i++ ) {
		$tail .= $alphabet[ random_int( 0, strlen( $alphabet ) - 1 ) ];
	}
	return 'ORD-' . gmdate( 'ymd' ) . '-' . $tail;
}

function valid_order_id( string $id ): bool {
	return 1 === preg_match( '/^ORD-\d{6}-[A-Z2-9]{5}$/', $id );
}

/** Signature that lets the customer open their own payment page. */
function order_key( string $id ): string {
	return substr( hash_hmac( 'sha256', 'order|' . $id, (string) cfg( 'secret' ) ), 0, 32 );
}

function order_url( string $id ): string {
	return 'payment.php?order=' . rawurlencode( $id ) . '&key=' . order_key( $id );
}

function order_save( array $order ): bool {
	if ( ! valid_order_id( (string) ( $order['id'] ?? '' ) ) ) {
		return false;
	}
	$file = storage_dir( 'orders' ) . '/' . $order['id'] . '.json';
	return false !== file_put_contents( $file, json_encode( $order, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ), LOCK_EX );
}

function order_load( string $id ): ?array {
	if ( ! valid_order_id( $id ) ) {
		return null;
	}
	$file = TST_STORAGE . '/orders/' . $id . '.json';
	if ( ! is_file( $file ) ) {
		return null;
	}
	$order = json_decode( (string) file_get_contents( $file ), true );
	return is_array( $order ) ? $order : null;
}

/** Appends one line to storage/logs/<name>.log (mail failures, etc.). */
function site_log( string $name, string $line ): void {
	@file_put_contents( storage_dir( 'logs' ) . '/' . $name . '.log', gmdate( 'c' ) . ' ' . $line . "\n", FILE_APPEND | LOCK_EX );
}

/* ---------------------------------------------------------------------
 * Content helpers
 * ------------------------------------------------------------------- */

/** Plans that can be ordered online (custom is "Contact us"). */
function orderable_plans(): array {
	return array_filter( (array) cfg( 'plans' ), static fn( $k ) => 'custom' !== $k, ARRAY_FILTER_USE_KEY );
}

function plan( string $id ): ?array {
	$plans = (array) cfg( 'plans' );
	return isset( $plans[ $id ] ) ? $plans[ $id ] + array( 'id' => $id ) : null;
}

function whatsapp_link( string $text = '' ): string {
	$number = preg_replace( '/\D+/', '', (string) cfg( 'whatsapp' ) );
	return 'https://wa.me/' . $number . ( '' !== $text ? '?text=' . rawurlencode( $text ) : '' );
}

function is_pakistan( string $country ): bool {
	return 'Pakistan' === $country;
}

/** Country list, Pakistan first. */
function countries(): array {
	return array(
		'Pakistan', 'United Arab Emirates', 'Saudi Arabia', 'United Kingdom', 'United States', 'Canada', 'Australia', 'India', 'Bangladesh',
		'Qatar', 'Oman', 'Kuwait', 'Bahrain', 'Germany', 'France', 'Netherlands', 'Italy', 'Spain', 'Ireland', 'Sweden', 'Norway', 'Denmark',
		'Switzerland', 'Belgium', 'Austria', 'Poland', 'Turkey', 'Egypt', 'South Africa', 'Nigeria', 'Kenya', 'Malaysia', 'Singapore',
		'Indonesia', 'Philippines', 'Thailand', 'Vietnam', 'Japan', 'South Korea', 'China', 'Hong Kong', 'New Zealand', 'Brazil', 'Mexico',
		'Argentina', 'Other',
	);
}

/**
 * What each plan includes. Mirrors the plugin's plan gating
 * (rankorbit-mcp/includes/license/class-plan-gate.php): keep both in step.
 *
 * @return array{desc:string, features:string[], plus:string[]}
 */
function plan_details( string $id ): array {
	$details = array(
		'basic'    => array(
			'desc'     => 'For one website: AI builds your Elementor pages and handles on-page SEO.',
			'plus'     => array(),
			'features' => array(
				'AI builds and edits Elementor pages',
				'Yoast SEO and Rank Math control',
				'Schema markup',
				'Posts, pages, menus and content',
				'Media library and images',
				'History with one-click undo',
				'Works with Claude, ChatGPT, Cursor and more',
			),
		),
		'standard' => array(
			'desc'     => 'For freelancers with a few sites, and every plugin integration.',
			'plus'     => array( 'Everything in Basic' ),
			'features' => array(
				'All integrations: ACF, Kadence, Astra, GeneratePress, Spectra, forms, Redirection and more',
				'Block packs for Gutenberg sites',
				'SEO, accessibility and performance audits',
				'Backups, plugins, themes and users',
				'Security scan and hardening',
				'Project memory across chats',
			),
		),
		'premium'  => array(
			'desc'     => 'For agencies: advanced tools and your own brand on the plugin.',
			'plus'     => array( 'Everything in Standard' ),
			'features' => array(
				'White label: your name, logo and menu label',
				'Custom CSS, JS and code snippets',
				'Files, database and WP-CLI tools',
				'Custom widget and block builder',
				'Priority support',
			),
		),
		'custom'   => array(
			'desc'     => 'More sites, special needs or a reseller deal? We will build a plan for you.',
			'plus'     => array( 'Everything in Premium' ),
			'features' => array(
				'Any number of sites',
				'Custom terms and invoicing',
				'Onboarding help for your team',
				'Direct WhatsApp support',
			),
		),
	);
	return $details[ $id ] ?? array( 'desc' => '', 'plus' => array(), 'features' => array() );
}

send_headers();
