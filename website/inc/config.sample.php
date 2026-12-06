<?php
/**
 * TST MCP website settings.
 *
 * Copy this file to inc/config.php and fill in the real values there.
 * inc/config.php is git-ignored: never commit real numbers, emails or passwords.
 */

return array(

	// ------------------------------------------------------------------
	// Site
	// ------------------------------------------------------------------
	'site_url'     => 'https://mcp.trickysofttech.com',
	'brand'        => 'TST MCP',
	'brand_full'   => 'MCP by Tricky Soft Tech',
	'parent_name'  => 'Tricky Soft Tech',
	'parent_url'   => 'https://trickysofttech.com',

	// SEO: while true, every page carries a <meta name="robots" content="noindex">
	// tag so the site stays out of Google and other search engines before launch.
	// Set to false (or remove this line) to go live and allow indexing.
	'seo_noindex'  => true,

	// Long random string (32+ characters). Signs order links and form tokens.
	// Generate one with:  php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
	'secret'       => 'CHANGE-ME-to-a-long-random-string',

	// ------------------------------------------------------------------
	// Where order and contact emails go
	// ------------------------------------------------------------------
	'admin_email'  => 'orders@example.com',      // You receive every order, payment proof and contact message here.
	'from_email'   => 'no-reply@example.com',    // A mailbox on your own domain (Hostinger: create it in hPanel > Emails).
	'from_name'    => 'TST MCP',
	'send_customer_copy' => true,                // Also email the customer their order and payment instructions.

	// SMTP (recommended on Hostinger). Leave 'host' empty to use PHP mail().
	'smtp' => array(
		'host'       => '',                      // Hostinger: smtp.hostinger.com
		'port'       => 465,                     // 465 = SSL, 587 = STARTTLS
		'encryption' => 'ssl',                   // 'ssl' or 'tls'
		'username'   => '',                      // Full mailbox address, usually the same as from_email
		'password'   => '',
		'timeout'    => 15,
	),

	// ------------------------------------------------------------------
	// Plans and prices (PKR). Prices are text, shown as written.
	// ------------------------------------------------------------------
	'currency_note' => 'Prices in Pakistani Rupees (PKR). International customers pay the PKR amount in USD at the current rate via Payoneer.',
	'plans' => array(
		// price/period/usd = the headline (monthly) price; price_year/usd_year = the yearly option
		// shown under it and offered at checkout. Leave price_year empty to hide the yearly option.
		'basic'    => array( 'name' => 'Basic',    'sites' => '1 site',   'price' => 'Rs. 0,000', 'period' => '/ month', 'usd' => '', 'price_year' => 'Rs. 00,000',  'usd_year' => '' ),
		'standard' => array( 'name' => 'Standard', 'sites' => '5 sites',  'price' => 'Rs. 0,000', 'period' => '/ month', 'usd' => '', 'price_year' => 'Rs. 000,000', 'usd_year' => '' ),
		'premium'  => array( 'name' => 'Premium',  'sites' => '25 sites', 'price' => 'Rs. 0,000', 'period' => '/ month', 'usd' => '', 'price_year' => 'Rs. 000,000', 'usd_year' => '' ),
		'custom'   => array( 'name' => 'Custom',   'sites' => 'Any number of sites', 'price' => 'Contact us', 'period' => '', 'usd' => '', 'price_year' => '', 'usd_year' => '' ),
	),

	// ------------------------------------------------------------------
	// Manual payment details (shown after an order)
	// ------------------------------------------------------------------
	'payments' => array(
		// Pakistan
		'jazzcash'  => array( 'number' => '03XX-XXXXXXX', 'title' => 'Account holder name' ),
		'easypaisa' => array( 'number' => '03XX-XXXXXXX', 'title' => 'Account holder name' ),
		// International
		'payoneer'  => array( 'email' => 'payments@example.com', 'name' => 'Account holder name' ),
		// Expected activation time, shown to the customer.
		'activation_time' => 'a few hours',
	),

	// WhatsApp number in international format, digits only (92 = Pakistan): 923001234567
	'whatsapp' => '920000000000',

	// ------------------------------------------------------------------
	// Spam protection
	// ------------------------------------------------------------------
	// Always on: CSRF token, hidden honeypot field, minimum fill time, per-IP rate limit.
	'rate_limit' => array( 'max' => 5, 'window' => 600 ),   // 5 submissions per 10 minutes per IP and form
	'min_fill_seconds' => 3,

	// Optional Cloudflare Turnstile (free). Leave empty to switch it off.
	// https://dash.cloudflare.com/ > Turnstile > Add site
	'turnstile' => array( 'site_key' => '', 'secret_key' => '' ),

	// Upload limit for payment screenshots (bytes). PHP's upload_max_filesize must allow it too.
	'max_upload_bytes' => 5 * 1024 * 1024,

	// Behind Cloudflare set to 'HTTP_CF_CONNECTING_IP' so rate limits see the visitor's IP.
	'trusted_ip_header' => null,
);
