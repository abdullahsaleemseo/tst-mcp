# TST MCP — Security Review (Phase 6)

This is the security review of the TST MCP plugin and its license server, done
before selling the product. It records what was examined, what the conclusion
was, and a short operational checklist for the owner.

Scope:

- **Plugin** (`rankorbit-mcp/`): the powerful tool groups and the auth model.
- **License server** (`license-server/`): the public API, the admin panel, and
  the new auto-update endpoint.

Date: Phase 6. Reviewer: automated review during the build.

---

## 1. Plugin — the powerful tools

The plugin lets an AI client act on a site, so the review focused on the tools
that can do the most damage and on how access is granted.

### Authentication and authorization — sound

- Every MCP request authenticates through an **OAuth bearer token** that maps to
  a real WordPress user (`includes/oauth/class-oauth-bearer.php`). The check is
  **fail-closed**: an absent/invalid/expired token is rejected (401), and the
  token's `resource` must match this site, so a token issued for one resource
  cannot be replayed against another.
- The Bearer header is parsed with a **strict grammar** (regex), rejecting
  malformed credentials.
- **Every tool has its own `permission_callback`** that checks a WordPress
  capability (`current_user_can`). Reads require `edit_posts`/`read`; writes and
  dangerous actions require `manage_options`, `edit_theme_options`,
  `activate_plugins`, etc. There is no tool that runs for an unauthenticated or
  under-privileged user.

### Dangerous tools default to OFF

- There is a large **default-disabled list** (`trait-admin-settings.php`): every
  `*-write` integration, filesystem writes, SQL, WP-CLI, custom code, process
  control, backup/migrate, delete tools and more ship **switched off**. The
  owner opts in per tool on the Tools screen.
- **Plan gating (Phase 4)** sits on top: the filesystem, database/SQL, WP-CLI and
  custom-code tools are **Premium-only**, enforced from the license server's
  signed plan, and cannot be unlocked by editing the database.

### Specific tool guards — present and purpose-built

- **Filesystem** (`class-filesystem-guard.php`): every path is resolved with
  `realpath` and **confined to `ABSPATH`**, blocking `../` traversal. `wp-config.php`,
  `.htaccess`, and `wp-config.*` backup/editor variants are write/delete-protected.
  Backups are stored outside the web-reachable path with deny files.
- **Database** (`class-database-guard.php`, `includes/sql/`): the `query` tool is
  **read-only**, enforced by a dedicated fail-closed SQL **lexer + policy** (not a
  regex). Write keywords, variable assignment and multi-statements are refused;
  `users`/`usermeta` are treated as protected; there is a statement timeout. The
  lexer was built against comment/null-byte injection tricks.
- **WP-CLI** (`class-wpcli-abilities.php`): **disabled by default**, requires
  `manage_options`, refuses dangerous commands (`eval`, `shell`, raw db query,
  config writes, package install), and audit-logs every run.
- **Custom code / PHP snippets** (`class-php-snippet-*`, `class-custom-code-abilities.php`):
  disabled by default. Crucially, **an AI can only create an INACTIVE draft
  snippet** — a human admin must activate it before it can run. So AI access
  alone cannot execute arbitrary PHP (no remote code execution by the AI).

### Conclusion (plugin)

The plugin is a mature, security-conscious codebase. The auth chain is
fail-closed, dangerous capabilities are off by default and gated by both
capability and plan, and the highest-risk feature (running PHP) requires a human
in the loop. **No high-risk vulnerability was found** in this review.

---

## 2. License server

### API (`license-server/src/`) — sound

- **SQL**: all queries use **PDO prepared statements** with
  `ATTR_EMULATE_PREPARES = false` (true server-side prepares). The admin list
  screen builds its `WHERE` from fixed fragments with `?` placeholders; user
  values are always bound; `LIKE` input is escaped; status is whitelisted;
  `OFFSET` is an integer. **No SQL injection surface found.**
- **Transport**: HTTPS can be required (`require_https`), POST-only for the
  write routes, a route whitelist, per-IP rate limiting, and a capped request
  body (8 KB).
- **Responses are signed** (Ed25519) and bound to the request (action, key hash,
  domain, nonce, issued-at), so a signed answer cannot be replayed for another
  key, site or action. The only unsigned reply is a generic "misconfigured"
  500 that reveals nothing.
- **No error leakage**: internal exceptions are logged server-side; clients get a
  generic message.
- Security headers on API responses (`nosniff`, `no-store`) and, added in this
  phase, **HSTS** when served over HTTPS.

### Admin panel (`license-server/src/Admin/`) — sound

- Passwords hashed with **Argon2id**; minimum length enforced.
- **Login lockout** per IP and per username within a window.
- Sessions: idle + absolute timeout, **id regenerated at sign-in** (no fixation),
  cookies `HttpOnly` + `SameSite=Strict`.
- **CSRF token on every form**; cross-origin posts refused.
- Strong **CSP** (`default-src 'none'`), `X-Frame-Options: DENY`,
  `frame-ancestors 'none'` (clickjacking), `nosniff`, `noindex`, and HSTS
  (added this phase).
- Payment screenshots are validated by **real file type** (a `.png`-named PHP
  file is refused), stored outside the web root with a random name, and served
  only to a signed-in admin through a sandboxed, `nosniff` responder.

### Auto-update (added this phase) — reviewed as built

- `update-check` reuses the full license+domain validation, so **only an active,
  activated license is ever offered an update**.
- The download link is a **short-lived (2 h) HMAC token** bound to the license
  key and version; the secret is derived from the signing key and never leaves
  the server. The download endpoint **re-checks the license is active** at
  download time, so suspending/cancelling a license immediately stops downloads.
- Release zips live **outside the web root**, with a deny `.htaccess` as defence
  in depth.
- Verified by tests: tampered token → 403, expired token → 410, suspended
  license → download blocked, signature + binding verified by the plugin's
  embedded public key.

### Conclusion (license server)

The license server is injection-safe, fail-closed and signs/binds everything.
**No high-risk vulnerability was found.** HSTS was added on the API and admin as
a hardening improvement.

---

## 3. Operational checklist for the owner

These are not code bugs — they are things only you control:

1. **Back up `private.key` offline.** If it leaks, anyone can forge "active"
   answers; if it is lost, every installed plugin needs a new public key.
2. **Serve everything over HTTPS** and keep `require_https => true`. With HSTS
   now set, do not serve the subdomain over plain HTTP after launch.
3. **Strong admin password**, and if your IP is static, restrict the admin
   folder with `Require ip` in `public/admin/.htaccess`.
4. Keep `config.php`, `keys/`, `uploads/`, `sessions/`, `logs/` and `releases/`
   **outside `public_html`** (the layout already does this).
5. **Only publish release zips you built**, with `bin/publish-release.php`. The
   zip's top folder must be `rankorbit-mcp/`.
6. Consider a professional third-party audit once you have paying customers —
   this review is a solid baseline, not a substitute for a paid pentest of a
   product that can write files and run SQL on customer sites.
