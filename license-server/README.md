# TST MCP license server

Standalone license server for **TST MCP by Tricky Soft Tech**. Plain PHP 8.1+ and MySQL/MariaDB, no framework and no Composer, so it runs on Hostinger shared hosting at `https://mcp.trickysofttech.com`.

Every API response is signed with the server's **Ed25519 private key**. The TST MCP plugin carries the matching public key and trusts only responses it can verify.

## Folder layout

```
license-server/
├── public/            the only folder that goes into public_html
│   ├── index.php      front controller
│   ├── .htaccess      HTTPS redirect + routing to index.php
│   └── app-root.sample.php
├── src/               PHP classes (Api, LicenseService, Signer, Domain, LicenseKey, Db, RateLimiter)
├── config/            config.sample.php (copy to config.php; git-ignored)
├── keys/              private.key / public.key (git-ignored)
├── sql/schema.sql     MySQL tables
├── bin/               generate-keypair.php, cron.php, license-admin.php
├── tests/smoke-test.php
└── logs/              server-side error log (git-ignored)
```

Every folder except `public/` has an `.htaccess` that denies web access, in case it ever ends up under `public_html`.

## API

Base URL after deployment: `https://mcp.trickysofttech.com/license`

All endpoints are `POST` and take JSON (`Content-Type: application/json`) or form fields.

| Endpoint | Fields | What it does |
|----------|--------|--------------|
| `/activate` | `license_key`, `domain`, `nonce` (optional) | Key must be `active` and not expired. A domain that is already on the license is fine. Otherwise it needs a free slot (`activations < site_limit`); without one the answer is `limit reached (used/limit)`. |
| `/validate` | `license_key`, `domain`, `nonce` (optional) | Updates `last_check_at` and returns the license status and expiry. |
| `/deactivate` | `license_key`, `domain`, `nonce` (optional) | Removes the domain and frees its slot. Works for licenses in any status. |

`domain` can be a host or a full URL. It is lower-cased and `www.`, the scheme, port and path are removed, so `https://www.Shop.com/wp-admin` is stored as `shop.com`.

**Development sites never use a slot:** `localhost`, `*.localhost`, `*.test`, `*.local`, `*.invalid`, `*.example`, hosts starting with `staging.` or `dev.`, and private or loopback IPs. They always activate, and are stored with `is_dev = 1`. The list is in `config.php` (`dev_domains`).

**The last slot is race-safe:** `/activate` locks the license row (`SELECT … FOR UPDATE`) inside a transaction for the whole check-and-insert, and `(license_id, domain)` is unique. In the smoke test, 20 parallel activations on a 3-site license store exactly 3; without the lock 6 or 7 got in.

### Response

```json
{
  "ok": false,
  "code": "limit_reached",
  "message": "limit reached (1/1)",
  "license": { "status": "active", "plan": "basic", "expiry_date": "2027-12-31", "site_limit": 1, "sites_used": 1 },
  "action": "activate",
  "license_key_hash": "sha256 of the key",
  "domain": "shop-two.com",
  "nonce": "the nonce you sent",
  "issued_at": 1796352000,
  "server": "mcp.trickysofttech.com",
  "signature": {
    "alg": "Ed25519",
    "kid": "first 16 hex of sha256(public key)",
    "payload": "<base64 of the exact signed JSON>",
    "sig": "<base64 Ed25519 signature>"
  }
}
```

The top-level fields are an unsigned copy for reading and logs. **The plugin must verify `sig` over the base64-decoded `payload` bytes and use only that decoded payload**, then check that its `action`, `license_key_hash`, `domain` and `nonce` match the request and that `issued_at` is recent. That stops forged answers, edited answers and replaying an old "active" answer.

| HTTP | `code` | Meaning |
|------|--------|---------|
| 200 | `activated`, `already_active`, `valid`, `deactivated`, `not_activated` (deactivate) | Success (`ok: true`) |
| 400 | `invalid_domain`, `invalid_json` | Bad input |
| 403 | `license_pending`, `license_suspended`, `license_expired`, `not_activated` (validate), `https_required` | License cannot be used here |
| 404 | `invalid_key`, `not_found` | Unknown key or endpoint |
| 405 | `method_not_allowed` | Not POST |
| 409 | `limit_reached` | No free slot |
| 429 | `rate_limited` | More than `rate_limit_per_minute` calls from one IP |
| 500 | `server_error` | Logged in `logs/error.log`, no details sent |

All of these are signed. The single unsigned answer is `500 server_misconfigured`, sent when the config or the private key cannot be loaded; the plugin must treat any unsigned or unverifiable answer as a failure.

### Verifying in the plugin (PHP)

```php
const TST_LICENSE_PUBLIC_KEY = 'paste keys/public.key here';

function tst_verify_license_response( array $body, string $action, string $key, string $domain, string $nonce ): ?array {
	$s    = $body['signature'] ?? array();
	$json = base64_decode( (string) ( $s['payload'] ?? '' ), true );
	$sig  = base64_decode( (string) ( $s['sig'] ?? '' ), true );
	$pub  = base64_decode( TST_LICENSE_PUBLIC_KEY, true );
	if ( false === $json || false === $sig || 'Ed25519' !== ( $s['alg'] ?? '' )
		|| SODIUM_CRYPTO_SIGN_BYTES !== strlen( $sig )
		|| ! sodium_crypto_sign_verify_detached( $sig, $json, $pub ) ) {
		return null; // Forged, edited or unsigned.
	}
	$p = json_decode( $json, true );
	if ( ! is_array( $p ) || $p['action'] !== $action || $p['nonce'] !== $nonce
		|| ! hash_equals( hash( 'sha256', strtoupper( trim( $key ) ) ), (string) $p['license_key_hash'] )
		|| abs( time() - (int) $p['issued_at'] ) > 600 ) {
		return null; // Answer for another request, or replayed.
	}
	return $p; // Use $p['ok'], $p['code'], $p['license'] ...
}
```

The plugin should send its own normalised domain and compare it with `$p['domain']` too. WordPress has had sodium (or its polyfill) since 5.2, so `sodium_crypto_sign_verify_detached()` is available.

## Deploying on Hostinger (mcp.trickysofttech.com)

The paths below use Hostinger's usual layout, `/home/u000000000/domains/mcp.trickysofttech.com/`. Replace `u000000000` with your account's user (hPanel > Files > File Manager shows it in the path, or `pwd` over SSH).

1. **PHP version.** hPanel > Advanced > PHP Configuration: choose PHP 8.1 or newer. Leave `sodium`, `pdo_mysql` and `mbstring` on (they are by default).
2. **SSL.** hPanel > Security > SSL: make sure `mcp.trickysofttech.com` has an active certificate. The API refuses plain HTTP.
3. **Database.** hPanel > Databases > MySQL Databases: create a database and a user with a strong password. Then open phpMyAdmin for it, choose **Import**, and upload `sql/schema.sql`.
4. **Upload the app outside the web root.** Upload the `license-server` folder (everything except `public/` is enough, but the whole folder is fine) to
   `/home/u000000000/domains/mcp.trickysofttech.com/license-server/`
   (next to `public_html`, not inside it).
5. **Upload the public folder.** Create `public_html/license/` and upload the contents of `public/` into it (`index.php`, `.htaccess`, `app-root.sample.php`). The API is then `https://mcp.trickysofttech.com/license/…`, and the rest of the website keeps working.
6. **Tell index.php where the app is.** In `public_html/license/`, copy `app-root.sample.php` to `app-root.php` and set the path:
   ```php
   <?php return '/home/u000000000/domains/mcp.trickysofttech.com/license-server';
   ```
7. **Config.** In `license-server/config/`, copy `config.sample.php` to `config.php` and fill in the database name, user and password from step 3. Keep `require_https => true`. If the site is behind Cloudflare, set `trusted_ip_header` to `'HTTP_CF_CONNECTING_IP'`; otherwise leave it `null`.
8. **Signing keys.** Generate them once, either over SSH on the server:
   ```bash
   cd ~/domains/mcp.trickysofttech.com/license-server && php bin/generate-keypair.php
   ```
   or on your own computer with PHP 8.1+ (`php bin/generate-keypair.php`), then upload `keys/private.key` and `keys/public.key` into `license-server/keys/`. In File Manager, set `private.key` permissions to `600`. Copy the printed public key into the plugin. **Back up `private.key` somewhere safe and offline**: if it is lost, every installed plugin needs a new public key; if it leaks, anyone can forge "active" answers.
9. **Daily cron.** hPanel > Advanced > Cron Jobs: add a custom job, once a day:
   ```
   /usr/bin/php /home/u000000000/domains/mcp.trickysofttech.com/license-server/bin/cron.php
   ```
   It frees slots of sites that have not validated for 30 days (`stale_days`), marks overdue licenses as expired, and clears old rate-limit rows.
10. **Create a license and test.** Over SSH:
    ```bash
    php bin/license-admin.php create --plan=basic --email=you@example.com --status=active
    ```
    Then, from any computer:
    ```bash
    curl -s -X POST https://mcp.trickysofttech.com/license/activate -H 'Content-Type: application/json' -d '{"license_key":"TST-XXXX-XXXX-XXXX","domain":"example.com","nonce":"test12345"}'
    ```
    A JSON answer with `"code":"activated"` and a `signature` block means it works. The app folder sits outside `public_html`, so `config.php` and the keys cannot be opened from the web.

Without SSH, run the admin commands on your computer against the same database only if Hostinger's Remote MySQL allows it (hPanel > Databases > Remote MySQL); otherwise use phpMyAdmin to insert licenses until the admin panel exists.

## Managing licenses

```bash
php bin/license-admin.php create --plan=standard --email=a@b.com --name="Ali" --expiry=2027-12-31
php bin/license-admin.php create --plan=custom --limit=50 --email=agency@b.com --status=active
php bin/license-admin.php show TST-XXXX-XXXX-XXXX
php bin/license-admin.php list --status=pending
php bin/license-admin.php payment-add TST-XXXX-XXXX-XXXX --method=jazzcash --note="TRX 998877"
php bin/license-admin.php payment-approve 1        # also activates a pending license
php bin/license-admin.php status TST-XXXX-XXXX-XXXX suspended
php bin/license-admin.php expiry TST-XXXX-XXXX-XXXX 2028-12-31   # renew (re-activates an expired license)
php bin/license-admin.php plan   TST-XXXX-XXXX-XXXX premium
php bin/license-admin.php remove-site TST-XXXX-XXXX-XXXX old-site.com
```

Plans: `basic` = 1 site, `standard` = 5, `premium` = 25, `custom` = the `--limit` you give. New licenses start as `pending` unless `--status=active`. `expiry_date` is inclusive (a license expiring 2027-12-31 works all of that day, UTC); no expiry means lifetime.

## Testing locally

```bash
php bin/generate-keypair.php --dir=/tmp/tst-keys
# test config: copy config.sample.php, point it at a TEST database and /tmp/tst-keys, set require_https => false
TST_LICENSE_CONFIG=/path/test-config.php PHP_CLI_SERVER_WORKERS=8 php -S localhost:9090 -t public public/index.php
TST_LICENSE_CONFIG=/path/test-config.php php tests/smoke-test.php http://localhost:9090
```

The smoke test covers activation, the slot limit message, dev hosts, validate, deactivate, pending/suspended/expired licenses, signature tampering, the parallel last-slot race and the 30-day cleanup. It deletes its own rows, but never point it at the production database.

## Security notes

- Never commit `config/config.php`, `keys/private.key` or `public/app-root.php` (all git-ignored).
- The private key is read only by the server; the plugin gets only `public.key`.
- Keys are random from a 32-character alphabet (no 0/O/1/I), about 60 bits, and the API is rate-limited per IP.
- The `staging.` / `dev.` exemption is a business choice: anyone can name a production site `dev.something.com` to skip the limit. Remove those prefixes from `dev_domains` if that becomes a problem.
- Database errors and stack traces go only to `logs/error.log`.
