<?php
/**
 * TST MCP license server configuration.
 *
 * Copy this file to config/config.php on the server and fill in real values.
 * config/config.php is git-ignored: never commit real credentials.
 */
return array(
	'db'          => array(
		'host'    => 'localhost',
		'port'    => 3306,
		'name'    => 'u000000000_tstlicense',   // Hostinger: hPanel > Databases > MySQL Databases.
		'user'    => 'u000000000_tstlicense',
		'pass'    => 'CHANGE_ME',
		'charset' => 'utf8mb4',
	),

	// Ed25519 keypair made by bin/generate-keypair.php. Keep the private key
	// OUTSIDE public_html, readable only by your account (chmod 600).
	'signing'     => array(
		'private_key_path' => __DIR__ . '/../keys/private.key',
		'public_key_path'  => __DIR__ . '/../keys/public.key',
	),

	// Goes into every signed response so the plugin can check who signed it.
	'server_id'   => 'mcp.trickysofttech.com',

	// Refuse plain-HTTP API calls (keep true in production).
	'require_https' => true,

	// Activations that have not called /validate (or /activate) for this many
	// days are removed by bin/cron.php, freeing their slot.
	'stale_days'  => 30,

	// Max API requests per IP per minute (0 = off).
	'rate_limit_per_minute' => 60,

	// $_SERVER key holding the real client IP when the site sits behind a proxy
	// or CDN you trust, e.g. 'HTTP_CF_CONNECTING_IP' for Cloudflare. null = REMOTE_ADDR.
	'trusted_ip_header' => null,

	// Development / staging hosts: they can always activate and never use a slot.
	'dev_domains' => array(
		'exact'    => array( 'localhost' ),
		'suffixes' => array( '.localhost', '.test', '.local', '.invalid', '.example' ),
		'prefixes' => array( 'staging.', 'dev.' ),
		// Private and loopback IPs (127.0.0.1, 10.x, 192.168.x, ::1) are always dev.
	),

	// Server-side error log (no details are ever sent to clients).
	'log_file'    => __DIR__ . '/../logs/error.log',
);
