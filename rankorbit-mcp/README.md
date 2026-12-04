# TST MCP

**MCP by Tricky Soft Tech**: https://mcp.trickysofttech.com (Tricky Soft Tech: https://trickysofttech.com)

WordPress plugin that turns a site into an MCP (Model Context Protocol) server, so AI clients such as Claude, Cursor and ChatGPT can build Elementor pages and manage WordPress content.

This is Tricky Soft Tech's private fork of [EMCP Tools](https://github.com/msrbuilds/elementor-mcp) by Mian Shahzad Raza, used under the GNU GPL v2 or later (see `LICENSE`). It keeps the upstream free feature set and removes:

- the Freemius licensing SDK (a local stub answers every licence check with "no")
- EMCP Cloud and Static Site (they depend on emcptools.com)
- the upstream GitHub updater (it would replace this fork with the original plugin)
- Pro upgrade banners, locked Pro tabs and Pro-only tools

Added in this fork:

- free Yoast SEO and Rank Math tools (`includes/abilities/seo/class-rankorbit-*.php`)
- a Schema module for JSON-LD structured data (`includes/schema/`, `includes/modules/class-rankorbit-schema-module.php`, `includes/abilities/class-rankorbit-schema-abilities.php`)

Internal PHP class names, option keys and the MCP tool names (`emcp-tools-*`) keep their upstream names on purpose, so upstream fixes can be merged. Because of that, this plugin and the original EMCP Tools must not be active on the same site; TST MCP pauses itself and shows a notice if they are.

## Install on a site

1. Download `rankorbit-mcp-<version>.zip` from this repository's **Releases**.
2. In WordPress: Plugins > Add New > Upload Plugin, choose the zip, activate.
3. Open **TST MCP > License**, enter the license key and click Activate.
4. Open **TST MCP > Connection** and follow the steps.

MCP endpoint: `https://your-site.com/wp-json/mcp/tst-mcp-server`

Updates are manual: upload the newer zip and choose "Replace current with uploaded".

## License (TST MCP license server)

TST MCP runs only on sites with an active license from the TST MCP license server (`license-server/` in this repository, served at `https://mcp.trickysofttech.com/license`). The client lives in `includes/license/`:

| File | What it does |
| --- | --- |
| `class-license.php` | `EMCP_Tools_License`: activate, validate, deactivate, signature checks, grace period, kill switch, daily cron |
| `class-license-admin.php` | The **TST MCP > License** screen (key field, Activate, Check now, Deactivate) and admin notices |
| `class-license-cli.php` | `wp tst-mcp license status | activate <key> | deactivate [--force] | check` |

### Public key: put it in before building a release

Every answer from the license server is signed with its Ed25519 private key. The plugin verifies each answer with the matching **public** key and ignores anything it cannot verify, so a fake license server cannot unlock the plugin.

The public key is the class constant `EMCP_Tools_License::PUBLIC_KEY` in **`includes/license/class-license.php`**. The repository ships the placeholder `REPLACE_WITH_TST_MCP_LICENSE_PUBLIC_KEY`. Before you build a release:

1. Get the public key from `license-server/keys/public.key` on the server, or from the output of `php bin/generate-keypair.php` (a base64 string of 44 characters ending in `=`).
2. Replace the placeholder with it:
   ```php
   const PUBLIC_KEY = 'your-44-character-public-key=';
   ```
3. Build the zip as usual.

Only the public key goes in the plugin. `private.key` never leaves the license server. A build that still has the placeholder stays locked and says that no license public key is configured. If you ever generate a new key pair, every installed copy needs a build with the new public key.

### How the client behaves

- **Activate**: TST MCP > License, enter the `TST-XXXX-XXXX-XXXX` key. The plugin sends the key and the site's domain (the host of the WordPress address, lowercase, without `www.`) to `/activate`, verifies the signed answer and stores it. The screen shows the plan, expiry date and sites used / limit.
- **Daily check**: a WP-Cron event (`emcp_tools_license_check`) calls `/validate` once a day. If WP-Cron does not run, the first admin page load after 24 hours does the check. **Check now** runs it at once.
- **Offline grace**: if the license server cannot be reached (network error, timeout, 5xx, rate limit, an answer with a bad signature), the last verified "active" answer stays valid for **7 days** from the time the server signed it. Admins see a notice while the plugin runs on that grace.
- **Kill switch**: when the server answers that the license is expired, suspended, cancelled, pending, unknown or not activated for this domain, or the grace period has run out, TST MCP pauses itself. Nothing of the plugin loads except the License screen: the MCP endpoint answers `403` with the reason, admin tools and all front-end features (Themer templates, redirects, schema, snippets, etc.) are off. Settings and data are kept and everything comes back as soon as the license is active again (Check now, or activate again). The plugin also locks itself when the site's address changes or the stored answer has been edited, because the stored answer is re-verified on every request.
- **Deactivate**: calls `/deactivate`, which frees the site slot, then removes the key from the site. **Remove the key from this site only** forgets the key without calling the server (for example when the server is unreachable); free the slot in the license server's admin panel, or the server frees it after 30 days without checks. Deleting the plugin also releases its slot.
- **Testing**: define `TST_MCP_LICENSE_API` in `wp-config.php` to point the client at a test license server, for example `define( 'TST_MCP_LICENSE_API', 'http://localhost:9090' );`. The answers must still be signed by the key whose public half is in the plugin.

## Plans (tool gating)

The plan comes from the license server's signed answer (`EMCP_Tools_Plan_Gate::plan()`), never from a setting on the site. The whole map lives in **`includes/license/class-plan-gate.php`**; edit the constants there to move a tool between plans.

| Plan | Tools and features |
| --- | --- |
| **Basic** | SEO (Yoast SEO, Rank Math), Schema, Elementor and Gutenberg page building (pages, layout, widgets, templates, Themer, global styles, brand kits), content (posts, pages, terms, menus, settings, search), media and stock images, redirects, History and undo |
| **Standard** | Basic, plus every plugin, theme and block-pack integration (tools named `<integration>-read` / `-write`, ACF, WooCommerce, Kadence, Astra, Spectra, Kadence Blocks, GenerateBlocks, Blocksy...), SEO and accessibility audits, performance and security audits, backups and migrate, content export, plugins, themes, users, project memory |
| **Premium** | Standard, plus advanced tools: filesystem, database / SQL, WP-CLI, server processes and access log, custom code (CSS, JS, code snippets, PHP snippets, custom widgets and blocks, Themer PHP templates), and **white label** |
| **Custom** | Everything |

A tool that is in none of the lists is Basic. Rules, in order (`required_plan()`): `ALWAYS` and `BASIC_EXCEPTIONS` → Basic; `PREMIUM_TOOLS` / `PREMIUM_PATTERNS` → Premium; `STANDARD_TOOLS` / `STANDARD_PATTERNS` → Standard. The filter `emcp_tools_plan_gate_required_plan` can raise a tool's plan, never lower it.

How it is enforced (so it cannot be bypassed from the site):

1. **Tool list**: out-of-plan tools leave the `emcp_tools_ability_names` list at priority 50, after the Tools screen toggles. They are missing from MCP `tools/list`, compact mode `list-tools`, and the admin bar count.
2. **Execution**: every TST MCP ability is registered through `EMCP_Tools_Schema_Compat::register_ability()`, which wraps its execute callback with the plan check. A call by any path (MCP, compact mode `call-tool`, the WordPress Abilities REST API, PHP) returns the error `emcp_tools_plan_required`.
3. **Clear message**: an MCP `tools/call` for an out-of-plan tool gets a tool result with `isError: true` and the text *"The "list-tables" tool is not included in your TST MCP Basic plan. It needs the Premium plan or higher. Upgrade your plan at https://mcp.trickysofttech.com to use it."* The MCP server instructions also tell the AI client which plan the site is on.

Gating is a layer on top of the **Tools screen toggles** and never writes to `emcp_tools_disabled_tools`. A locked tool shows its plan ("Premium plan") on the Tools screen and its toggle cannot be switched on; its stored on/off state is kept, so after an upgrade every tool comes back exactly as the admin left it. The "X of Y tools" counts only include the tools the plan has.

## White label (Premium and Custom)

**TST MCP > White label** lets an agency show its own brand on client sites:

- **Display name**: replaces "TST MCP" everywhere: admin screens (also the React screens), notices, the admin bar, the Plugins screen and the MCP server name and instructions AI clients see.
- **Admin menu label** and **logo** (from the Media Library): used for the WordPress admin menu, the plugin's sidebar, and the License and White label screens.
- **Hide TST MCP branding**: also replaces "MCP by Tricky Soft Tech", "Tricky Soft Tech" and the mcp.trickysofttech.com links with the **company name** and **support URL**. This covers the plugin author and links on the Plugins screen, the "Get help" link, license and upgrade messages, and the OAuth `resource_documentation` link. It also takes the White label screen out of the menus; it stays at `wp-admin/admin.php?page=tst-mcp-white-label`.

Text is rebranded through the plugin's own text domain (`emcp-tools`): PHP `gettext_emcp-tools` filters plus `wp.i18n` `i18n.gettext_emcp-tools` filters for the prebuilt React screens, so no screen needed its own change. Internal identifiers stay as they are: the `TST-` license key prefix, page slugs, the REST route `mcp/tst-mcp-server` and tool names `emcp-tools-*`.

White label follows the verified plan. If the plan drops below Premium, the plugin shows its own branding again and the settings are kept for a later upgrade. On a paused (expired or suspended) Premium license, the License screen stays white-labelled. Settings live in the `emcp_tools_white_label` option.

## Build a release

Releases are built by GitHub Actions (`.github/workflows/release.yml`): push a tag such as `v3.22.0` and the workflow builds the admin UI, packages the zip and attaches it to a GitHub release.

To build locally:

```bash
npm ci
npm run build
bash scripts/build-release.sh
```

Put the license public key in first (see [License](#public-key-put-it-in-before-building-a-release)). The zip is written to `dist/` (git-ignored). `build-release.sh` packages the committed files, so commit first.

## Tests

```bash
npx wp-scripts test-unit-jest --config jest.config.js
phpunit -c tests/phpunit.xml
```

## Pulling upstream changes

See [UPSTREAM.md](UPSTREAM.md).
