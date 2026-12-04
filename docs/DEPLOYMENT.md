# TST MCP — Deployment guide

How to put the whole product live on Hostinger at `mcp.trickysofttech.com`:
the website, the license server, the admin panel, and the first plugin release.

There are four parts. Do them in order.

```
1. License server + admin panel   → mcp.trickysofttech.com/license
2. Signing keypair                → connects the server to the plugin
3. Website                        → mcp.trickysofttech.com
4. First plugin release           → so sites can download and auto-update
```

Repository layout (what goes where):

| Repo folder      | Purpose                         |
|------------------|---------------------------------|
| `rankorbit-mcp/` | the WordPress plugin            |
| `license-server/`| license API + admin panel       |
| `website/`       | the public site + order flow    |

---

## 1. License server + admin panel

Address: the API answers at `https://mcp.trickysofttech.com/license`.

1. **Subdomain / folder.** Point `mcp.trickysofttech.com` at a folder, e.g.
   `public_html/` of the subdomain. The license server's **`public/`** folder
   will become `public_html/license/`.
2. **Upload.** Put the `license-server/` contents on the server so that:
   - `license-server/public/` → `public_html/license/`
   - everything else (`src/`, `config/`, `keys/`, `bin/`, `sql/`, `logs/`,
     `releases/`, `uploads/`, `sessions/`) stays **outside** `public_html`.
   - If `public/` ends up separated from the rest, create `public/app-root.php`
     from `app-root.sample.php` to say where the app lives.
3. **Database.** In hPanel → MySQL Databases, create a database + user. Import
   `sql/schema.sql`, then `sql/migrations/002_admin_panel.sql`, via phpMyAdmin.
4. **Config.** Copy `config/config.sample.php` → `config/config.php` and fill in:
   - `db` (host, name, user, pass)
   - `server_id` = `mcp.trickysofttech.com`
   - `public_base_url` = `https://mcp.trickysofttech.com/license`
   - keep `require_https => true`
   - `admin` settings are fine as-is.
   `config.php` is git-ignored — never commit it.
5. **Writable folders.** Make `uploads/`, `sessions/`, `logs/`, `releases/`
   writable by PHP.
6. **Admin user.** Over SSH:
   ```bash
   php bin/admin-user.php create yourname
   ```
   No SSH? Run `php bin/admin-user.php hash` on your own computer and run the
   printed `INSERT` in phpMyAdmin.
7. **Upload limits** (for payment screenshots): in hPanel set
   `upload_max_filesize` and `post_max_size` to at least `6M`.
8. **(Recommended) Lock the admin folder** to your IP: uncomment the `Require ip`
   lines in `public/admin/.htaccess`.

Check: open `https://mcp.trickysofttech.com/license/admin/` → you should get the
login page. The API is at `.../license/activate` etc. (POST only).

## 2. Signing keypair (connects server ↔ plugin)

This is what makes the plugin trust only your server.

1. On the server, over SSH:
   ```bash
   php bin/generate-keypair.php
   ```
   It writes `keys/private.key` (secret, stays on the server) and `keys/public.key`.
   No SSH? Run it on your own computer and upload only `public.key` into `keys/`.
2. **Copy the public key into the plugin.** Open
   `rankorbit-mcp/includes/license/class-license.php` and replace:
   ```php
   const PUBLIC_KEY = 'REPLACE_WITH_TST_MCP_LICENSE_PUBLIC_KEY';
   ```
   with the base64 the keypair script printed (its "Public key (base64)" line).
3. **Back up `private.key` offline.** If it leaks, forged "active" answers become
   possible; if it is lost, every installed plugin needs a new public key.

Until the real public key is in the plugin, the plugin stays locked and says
"no public key configured" — that is expected.

## 3. Website

Address: `https://mcp.trickysofttech.com`.

1. Upload the `website/` contents to the subdomain's `public_html/` (the website
   and the `license/` folder can live on the same subdomain).
2. Copy `website/inc/config.sample.php` → `website/inc/config.php` (git-ignored)
   and fill in:
   - `secret` — a long random string (forms refuse orders until this is set)
   - the **PKR prices** for Basic / Standard / Premium
   - **JazzCash** and **Easypaisa** numbers + account names
   - **Payoneer** email
   - your **WhatsApp** number
   - `admin_email`
   - SMTP: `smtp.hostinger.com`, port 465, and the mailbox password
3. Add 4 screenshots to `website/assets/img/screenshots/`:
   `hero-chat`, `elementor-result`, `history-undo`, `seo-panel` (png/jpg/webp).
4. The logo is already in place (`tst-mcp-logo-*.png`, `tst-mcp-icon.png`).

Check: open `https://mcp.trickysofttech.com`, place a test order, and confirm the
payment-instructions page and the order email to `admin_email` both work.

## 4. First plugin release (enables auto-update)

1. **Bump the version** (optional but recommended for a first commercial
   release): edit the `Version:` header and `EMCP_TOOLS_VERSION` in
   `rankorbit-mcp/emcp-tools.php` (they must match), and move the "Unreleased"
   notes in `readme.txt` under the new version.
2. **Build the plugin zip.** The zip's top folder must be `rankorbit-mcp/`:
   ```bash
   cd /path/to/repo
   zip -r tst-mcp-<version>.zip rankorbit-mcp \
       -x '*/node_modules/*' '*/.git/*'
   ```
   Make sure the real `PUBLIC_KEY` (step 2 above) is in this build.
3. **Publish it** on the server:
   ```bash
   php bin/publish-release.php tst-mcp-<version>.zip <version> \
       --requires=6.9 --tested=7.1 --requires-php=8.1 --changelog="First release."
   ```
   This copies the zip into `releases/` (outside `public_html`) and writes
   `releases/manifest.json`.

Now an active site sees updates in its dashboard and installs them in one click.

---

## Customer install (what you tell buyers)

1. Upload `tst-mcp-<version>.zip` in **Plugins → Add New → Upload Plugin**,
   activate.
2. Open **TST MCP → License**, paste the license key, **Activate**.
3. Connect the AI client to `https://their-site/wp-json/mcp/tst-mcp-server`.

Future updates arrive in their dashboard automatically while the license is active.

---

## Go-live order (summary)

1. License server + admin live, admin user created.
2. Keypair generated, **public key pasted into the plugin**, private key backed up.
3. Website live with real config + screenshots.
4. First release built (with the real public key) and published.
5. Run `docs/TEST-CHECKLIST.md` end to end on a test site.
6. Announce.
