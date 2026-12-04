# TST MCP

**MCP by Tricky Soft Tech** — a WordPress plugin that turns a site into an MCP
server, so an AI client (Claude, Cursor, ChatGPT) can build Elementor pages and
handle WordPress SEO, with every change undoable. Sold as a licensed product with
plan tiers, a self-hosted license server, and in-dashboard auto-updates.

Product site: `https://mcp.trickysofttech.com` · Company: `https://trickysofttech.com`

## What's in this repo

| Folder | What it is |
|--------|-----------|
| [`rankorbit-mcp/`](rankorbit-mcp/) | The WordPress plugin (branded TST MCP; license client, plan gating, white-label, auto-update client). |
| [`license-server/`](license-server/) | Self-hosted license server (PHP + MySQL): activation API, admin panel, and the auto-update endpoint. |
| [`website/`](website/) | The public site: landing page, pricing, and the manual order / payment flow. |
| [`docs/`](docs/) | Deployment, testing, onboarding and the security review. |

> The plugin keeps its upstream internal identifiers (PHP classes, option keys,
> text domain, MCP tool names) on purpose, so it is a fork of EMCP Tools under the
> GPL. All customer-facing branding is TST MCP. Internal names are invisible to
> users and are left unchanged to keep functionality intact.

## How the product works

- **License model:** one key per subscription with N activation slots
  (Basic = 1 site, Standard = 5, Premium = 25, Custom = set manually). A key binds
  to each site's domain; moving a site means deactivating it first.
- **Plans:** powerful tools (filesystem, SQL, WP-CLI, custom code) are Premium-only
  and enforced from the server's **signed** plan — editing the database can't
  unlock them. White-label is Premium/Custom.
- **Payments (manual):** customers pay via JazzCash/Easypaisa (Pakistan) or
  Payoneer (international) and send a screenshot; you approve it in the admin panel
  and the license activates.
- **Security:** responses are Ed25519-signed and bound to the request; the plugin
  verifies them with an embedded public key, so a fake license server is rejected.
  A 7-day offline grace keeps sites running through a brief server outage.

## Documentation

- **[docs/DEPLOYMENT.md](docs/DEPLOYMENT.md)** — put it all live on Hostinger.
- **[docs/TEST-CHECKLIST.md](docs/TEST-CHECKLIST.md)** — end-to-end test before launch.
- **[docs/ONBOARDING.md](docs/ONBOARDING.md)** — customer onboarding + demo script.
- **[docs/SECURITY-REVIEW.md](docs/SECURITY-REVIEW.md)** — security review and checklist.

## Go-live, in short

1. Deploy the license server + admin panel, create an admin user.
2. Generate the signing keypair; paste the **public key** into the plugin
   (`includes/license/class-license.php`), back up the private key offline.
3. Deploy the website with real config (prices, payment details, SMTP) + screenshots.
4. Build the plugin zip (with the real public key) and publish the first release.
5. Run the test checklist, then launch.
