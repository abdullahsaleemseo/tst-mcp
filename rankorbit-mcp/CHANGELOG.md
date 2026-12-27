# Changelog

> TST MCP (MCP by Tricky Soft Tech). All notable changes are listed here; the user-facing summary is in `readme.txt`.

## [3.32.0] - 2026

> Elementor Pro tools (batch 3, final batch of the "every operation" coverage work).

- New ability group **Form Submissions** (`class-form-submissions-abilities.php`): `list-form-submissions`, `get-form-submission`, `delete-form-submission` over the Elementor Pro `e_submissions` / `e_submissions_values` tables; a `SHOW TABLES` guard returns `available:false` when Pro is absent. Standard plan.
- New ability group **Custom Fonts** (`class-elementor-font-abilities.php`): `list-custom-fonts`, `get-custom-font`, `create-custom-font`, `delete-custom-font` over the `elementor_font` post type and its `elementor_font_files` meta. Create uses already-uploaded font files (no upload step).
- New ability group **Global Widgets** (`class-global-widget-abilities.php`): `list-global-widgets`, `get-global-widget`, `delete-global-widget` over `elementor_library` posts of template type `widget`/`global-widget`.
- All three groups register only when Elementor is active (registrar `$elementor_active` guard) and self-check their data store at runtime. Shown in three new `trait-admin-catalog.php` Elementor categories.
- Deliberately **not** added as separate tools: Elementor **motion effects** (already settable via `update-element` / `get-element-settings`) and Elementor **native revisions** (Elementor rides WordPress revisions, handled by `list-revisions` / `restore-revision` from 3.30.0).
- No existing tool, protocol name or OAuth endpoint changed.

## [3.31.0] - 2026

> Sensitive WordPress-core tools (batch 2 of the "every operation" coverage work).

- New ability group **Roles & Capabilities** (`class-role-abilities.php`): `list-roles`, `create-role`, `update-role-caps`, `delete-role`. Admin-grade caps need `allow_admin`; core roles and the administrator role are protected; roles in use need `force`.
- New ability group **User Administration** (`class-user-admin-abilities.php`): `set-user-role`, `delete-user`. Administrators are off-limits, self-deletion is blocked, promotions to admin-grade need `allow_admin`, and delete supports `reassign_to`.
- New ability group **Options (advanced)** (`class-option-abilities.php`): `get-option`, `update-option`, `delete-option` over the full wp_options table; a critical-option blocklist (siteurl, home, template, active_plugins, default_role, admin_email, ...) is refused unless `allow_critical`.
- New ability **Content import** (`class-import-abilities.php`): `import-content` parses a WXR export (via `xml` or `url`) and recreates posts/pages/CPTs with terms and non-protected meta; imports as drafts by default; XXE-safe parse (`LIBXML_NONET`); no media download or author remap.
- Wiring: all 10 tools required in `class-bootstrap.php`, registered in `class-ability-registrar.php`, shown in four new `trait-admin-catalog.php` categories. Plan gate: roles, user-admin and options are **Premium**; import is **Standard**. No existing tool, protocol name or OAuth endpoint changed.

## [3.30.0] - 2026

> New dedicated WordPress-core tools (batch 1 of the "every operation" coverage work).

- New ability group **Comments** (`class-comment-abilities.php`): `list-comments`, `get-comment`, `create-comment`, `update-comment` (approve/hold/spam/trash/untrash + content edit), `delete-comment` (trash or force). Writes require `moderate_comments`.
- New ability group **Post Revisions** (`class-revision-abilities.php`): `list-revisions`, `get-revision`, `restore-revision` over native WP revisions; `edit_post` enforced on the parent.
- New ability group **Post meta** (`class-post-meta-abilities.php`): `get-post-meta`, `set-post-meta`, `delete-post-meta`; protected underscore keys refused unless `allow_protected`.
- New ability group **Transients** (`class-transient-abilities.php`): `get-transient`, `set-transient`, `delete-transient` (`manage_options`).
- New ability group **WP-Cron** (`class-cron-abilities.php`): `list-cron-events`, `run-cron-event`, `schedule-cron-event`, `unschedule-cron-event` (`manage_options`).
- Wiring: all 18 tools required in `class-bootstrap.php`, registered in `class-ability-registrar.php`, shown in five new `trait-admin-catalog.php` categories, and placed on the Standard plan in `class-plan-gate.php`. Destructive tools carry the `destructive` annotation/badge. No existing tool, protocol name or OAuth endpoint changed.

## [3.29.6] - 2026

> White label: hide the raw tool-identifier chip on the Tools screen.

- White label: hide the `.eui-tool__slug` chip (e.g. `emcp-tools/create-page`) via the CSS overlay. The chip is the technical ability name the MCP adapter exposes to AI clients (`wp_register_ability( 'emcp-tools/…' )`) and the enable/disable key, so the markup, payload and 451 hardcoded identifiers are left untouched — only the display is hidden. Each tool keeps its friendly name, description, badge and toggle. Display-only and reversible; no functional, protocol or OAuth-endpoint change.

## [3.29.5] - 2026

> Fixes an overlap between the top navigation bar and the breadcrumb bar.

- Fix: in the Midnight top-nav layout the sidebar kept a `inset-block-start: 32px` offset from the old left-rail layout; made `position: relative`, that shifted the bar down while its flow box stayed, so the breadcrumb bar rendered ~32px too high and overlapped the first two rows. The sidebar now uses `inset-block-start: auto`, so the two bars stack cleanly. Version bumped so the cached stylesheet is refreshed. Appearance only.

## [3.29.4] - 2026

> A new "Midnight" admin theme with a top navigation, and housekeeping.

- New: a dark "Midnight" admin theme loaded as a CSS/JS overlay. The left sidebar becomes a horizontal top navigation with a "More" overflow menu; the appearance changes only. No React, PHP logic or markup was touched, so every screen, tool, setting and MCP connection behaves exactly as before, and the look reverts if the overlay is removed.
- Housekeeping: removed unused internal files (dead admin-notice and element-validator code and their assets) and hid the now-redundant sidebar-collapse control.

## [3.29.1] - 2026

> Branding and MCP client connection fixes.

- Branded admin, admin bar and MCP server (`tst-mcp-server`). AI clients connected to an older endpoint must be reconnected to `/wp-json/mcp/tst-mcp-server`.
- Fix: connecting an MCP client (claude.ai connector, Claude Desktop) could fail at the WordPress sign-in on sites where another plugin answers every `/.well-known/oauth-*` address. TST MCP now answers the discovery addresses for its own endpoint and sign-in server first.

## [3.29.0] - 2026

> Backslash-safe writes, a clear-cache tool, protected file backups and History fixes.

- Keeps backslashes in custom fields, ACF values and SEO fields; adds a clear-cache tool, protected backups before file edits (File backups panel under History), `update-code-snippet`, `delete-code-snippet` and background site backups. Tools that delete, purge or change code stay off by default.
- Fix: changing only the page template with `update-page-settings` is now recorded in History and restored on undo.
- Security: `query` (raw SQL reads), `read-file`, `search-files` and `add-custom-js` ship switched off by default.
- Fix: terms created by `set-post-terms`, `create-post` and `update-post` are recorded in History so undo removes them.

## [3.28.0] - 2026

> Repeater-widget ids, global-class History and safer defaults.

- Fix: forms and other repeater widgets saved through MCP tools get the row ids Elementor expects; form fields get valid, unique ids.
- Fix: creating, updating, deleting and reordering global classes is recorded in History and can be undone.
- Change: `delete-post`, `delete-page-content`, WordPress `update-settings` and menu writes ship switched off by default.

## [3.27.0] - 2026

> SEO-safe preset and safety confirmations.

- SEO write tools (Yoast, Rank Math, Schema, create/update redirect) are on by default; risky tools stay off.
- Yoast / Rank Math site settings and the schema site profile need `confirm:true`; setting noindex on a published page, home page, posts page or a term with published posts needs `confirm:true`.

## [3.26.0] - 2026

> Cache clearing after changes and clearer undo errors.

- Page caches are cleared after MCP changes across common caching plugins; History undo clears caches too.
- When an undo is refused because of newer changes, the error lists those change ids, newest first.

## [3.24.0] - 2026

> Schema (JSON-LD) module.

- Site business profile on every page (LocalBusiness and subtypes), and page schema of any schema.org type (Service, FAQPage, Product, Event, Article and more). Joins the Yoast / Rank Math schema graph when present. Every change is undoable.

## [3.23.0] - 2026

> Yoast SEO and Rank Math tools.

- Read and change post, page and term SEO (title, description, focus keyphrase, canonical, robots, social, schema), with a site-wide audit of what is missing, and allowlisted SEO settings. Write tools ship switched off.

## [3.22.0] - 2026

> First TST MCP release.

- Branded admin, admin bar and MCP server (`tst-mcp-server`).
