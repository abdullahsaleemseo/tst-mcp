# TST MCP — Continuous deployment to Hostinger

Goal: push to Git, and `mcp.trickysofttech.com` updates itself. The website and
the license server auto-deploy from this repo. The plugin is **not** auto-deployed
to the subdomain — it reaches customer sites through the in-dashboard auto-update
(you publish a release; see DEPLOYMENT.md step 4).

## The layout on the server

Deploy the **whole repo** into one folder outside the web root, and point the
subdomain's document root at the `website/` subfolder. A symlink exposes the
license server's `public/` at `/license`.

```
domains/mcp.trickysofttech.com/
  app/                         <- git repo (Hostinger deploys here)
    website/                   <- DOCUMENT ROOT points here
      license  ->  ../license-server/public   (symlink)
      inc/config.php           <- git-ignored; you create it once, it persists
    license-server/
      public/                  (served at /license via the symlink)
      src/  config/  keys/ ... <- NOT web-served
      config/config.php        <- git-ignored; create once, persists
      keys/private.key         <- git-ignored; create once, persists
    rankorbit-mcp/             <- plugin source (used to build releases, not served)
```

Why this works:
- `config.php` files and `keys/` are **git-ignored**, so `git pull` never
  overwrites or deletes them. You set them up once.
- `license-server/public/index.php` finds the app root as its parent folder
  (`license-server/`), so no `app-root.php` is needed here.
- Only `website/` and `license-server/public/` are reachable from the web;
  everything secret stays outside the document root.

## One-time setup

1. **Pick a deploy branch.** Use a stable branch for production, e.g. `main`.
   (Ask Claude to merge the work into `main` when you want a release to go live;
   day-to-day edits can land there and auto-deploy.)

2. **hPanel → Advanced → Git → Create repository:**
   - Repository: `https://github.com/abdullahsaleemseo/tst-mcp` (private).
   - Branch: your deploy branch (e.g. `main`).
   - Install path: `domains/mcp.trickysofttech.com/app` (outside public_html).
   - The repo is private, so Hostinger shows an **SSH deploy key** — copy it into
     GitHub → repo → Settings → Deploy keys → Add deploy key (read-only is fine).
   - Click **Create** / first **Deploy** to pull the repo into `app/`.

3. **Document root → the website folder.**
   hPanel → Domains → `mcp.trickysofttech.com` → set the document root to
   `domains/mcp.trickysofttech.com/app/website`.

4. **Symlink the license server's public folder** (once; survives pulls).
   Over SSH:
   ```bash
   cd ~/domains/mcp.trickysofttech.com/app/website
   ln -s ../license-server/public license
   ```
   No SSH? Create the symlink from hPanel's file tools if available, or ask your
   host to add it; alternatively serve the license server on its own subdomain
   (e.g. `license.trickysofttech.com` → document root `app/license-server/public`).

5. **Create the configs and keys once** (git-ignored, so they persist):
   - `app/license-server/config/config.php` (from `config.sample.php`) — DB creds,
     `public_base_url`.
   - `app/license-server/keys/` — your `private.key` + `public.key`.
   - `app/website/inc/config.php` (from `config.sample.php`) — prices, payment
     details, SMTP.
   - Import `sql/schema.sql` + `sql/migrations/002_admin_panel.sql`, create the
     admin user, make `uploads/ sessions/ logs/ releases/` writable.
   (This is the normal first-time setup from DEPLOYMENT.md, done once.)

6. **Turn on auto-deploy.**
   - In hPanel's Git page, copy the **Webhook URL** for this repository.
   - GitHub → repo → Settings → Webhooks → Add webhook → paste the URL,
     content type `application/json`, event: *Just the push event*.
   - Now every push to the deploy branch makes Hostinger `git pull` automatically.
   - If your plan's Git tool has no webhook, use the **Deploy** button in hPanel
     after a push (manual, one click).

## Day to day

- Make changes here, commit and push to the deploy branch → Hostinger pulls →
  website and license server are live within seconds.
- **Database changes:** a `git pull` does not run SQL. If a change adds a
  migration (`license-server/sql/migrations/*.sql`), import it once in phpMyAdmin.
- **Plugin changes:** auto-deploy updates the plugin *source* in `app/rankorbit-mcp`,
  but customers get it only when you publish a release:
  ```bash
  cd ~/domains/mcp.trickysofttech.com/app/license-server
  php bin/publish-release.php ../rankorbit-mcp.zip <version>
  ```
  (Zip the `rankorbit-mcp/` folder first, with the real public key in it.) Then
  customer sites see the update in their dashboard. This step is deliberate, so a
  code edit doesn't ship to every customer by accident.

## Alternative: GitHub Actions (more control)

If you'd rather deploy via GitHub Actions (SFTP/SSH to Hostinger on push), that's
possible too — it needs your Hostinger SSH/FTP details stored as GitHub Secrets.
Ask Claude to add a workflow if you prefer this over Hostinger's built-in Git.
