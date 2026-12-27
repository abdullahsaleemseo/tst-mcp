=== TST MCP ===
Contributors: trickysofttech
Tags: mcp, ai, elementor, page-builder, automation
Requires at least: 6.9
Tested up to: 7.1
Stable tag: 3.32.0
Requires PHP: 8.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

TST MCP (MCP by Tricky Soft Tech) connects AI agents (Claude, Cursor, ChatGPT and other MCP clients) to your WordPress site to build Elementor pages and manage content.

== Description ==

TST MCP (MCP by Tricky Soft Tech) turns a WordPress site into an MCP (Model Context Protocol) server. An AI client connected to it can read and edit Elementor pages, WordPress content, media, menus, settings and more, with a History screen to review and undo changes.

TST MCP is developed by Tricky Soft Tech and distributed under the GNU GPL v2 or later.

**Main features**

* Elementor pages, containers, widgets, atomic elements (Elementor 4), templates, global colors and fonts, and whole pages built from one JSON structure.
* WordPress content: posts, pages, custom post types, taxonomy terms, media, menus, users, settings, plugins and themes.
* Yoast SEO and Rank Math: post, page and category SEO (title, description, focus keyword, canonical, robots, social, schema), a site-wide audit of what is missing, and SEO settings, all undoable from History.
* Schema (JSON-LD): a site business profile (LocalBusiness and 50+ subtypes such as Dentist, LegalService, Restaurant, RealEstateAgent, Organization or Person) on every page, and Service, FAQ, Contact, Product, Event, Article, HowTo, VideoObject or any schema.org type on single pages. Works on its own or joins the Yoast SEO / Rank Math schema graph.
* Integrations with ACF, Meta Box, Contact Form 7, Slim SEO, Kadence, Astra, Spectra, GeneratePress, Redirection, LiteSpeed Cache, Wordfence and others when those plugins are active.
* Performance analyzer and security scanner.
* Stock images from Unsplash, Pexels and Pixabay (API keys required).
* History with undo, MCP log, redirects, prompts and brand kits.

SEO-safe preset: the SEO write tools (Yoast SEO, Rank Math, Schema, creating and updating redirects) are on, together with the Elementor, page, post and media tools. Plugin and theme installs, users, files and file reads, raw database queries, WP-CLI, deleting posts, page content, media, terms or redirects, WordPress settings, menu changes and custom code (including custom JavaScript) stay switched off. Site-wide SEO changes and noindexing a live page need confirm:true. Adjust any tool under TST MCP > Tools.

== Installation ==

1. Upload the zip under Plugins > Add New > Upload Plugin and activate it.
2. Open TST MCP > Connection and follow the four steps to connect your AI client.
3. Create a separate WordPress user and Application Password for the AI client where possible, and revoke it when you no longer need it.

The MCP endpoint is `https://your-site.com/wp-json/mcp/tst-mcp-server`.

Do not run TST MCP alongside another plugin that shares its internal code base on the same site; TST MCP pauses itself if a conflicting copy is active.

== Updates ==

This plugin does not update itself. Download the new zip from the GitHub releases of the TST MCP repository and upload it under Plugins > Add New > Upload Plugin (choose "Replace current with uploaded").

Product site: https://mcp.trickysofttech.com. Company: Tricky Soft Tech, https://trickysofttech.com.

== External services ==

The plugin only contacts outside services for features you use:

* wordpress.org: plugin and theme installs, core file checksums for the security scanner.
* Unsplash, Pexels, Pixabay: stock image search, with your own API keys.
* The URL you ask a tool to fetch, for example when sideloading an image.

== Changelog ==

= 3.32.0 =
* New tools (Elementor Pro): Form Submissions (list, view with all field values, delete), Custom Fonts (list, view, create from uploaded files, delete) and Global Widgets (list, view, delete). They appear only when Elementor Pro is active and report cleanly when a feature is not installed. Note: Elementor motion effects are already handled by the existing element tools, and Elementor revisions by the Post Revisions tools, so no separate tools were added for those. Nothing existing changed.

= 3.31.0 =
* New tools: Roles & Capabilities (list, create, edit capabilities, delete), high-privilege User Administration (change a user's role, delete a user with content reassignment), advanced Options (read, set, delete any option) and Content Import from a WordPress WXR export. These are powerful: they live on higher plans, keep administrators and site-breaking settings protected behind explicit flags, and import as drafts by default. Nothing existing changed.

= 3.30.0 =
* New tools: full WordPress Comments management (list, view, create/reply, moderate — approve, hold, spam, trash — and delete), Post Revisions (list, view, restore), Custom Fields / post meta (read, set, delete), Transients & cache (get, set, delete), and Scheduled Events / WP-Cron (list, run, schedule, unschedule). All are on the Standard plan and respect the usual permission and on/off controls; nothing existing changed.

= 3.29.6 =
* White label: the technical tool identifier shown under each tool on the Tools screen is now hidden. Each tool still shows its name, description and on/off switch, and nothing about how tools work changes — the identifier is still what AI clients use behind the scenes.

= 3.29.5 =
* Fix: the top navigation bar and the breadcrumb bar could overlap on the first two rows. They now stack cleanly. Appearance only — no change to any feature.

= 3.29.4 =
* New look: a dark "Midnight" admin theme with a top navigation bar and a "More" menu for the extra pages. The appearance changed only — every screen, tool, setting and MCP client connection works exactly as before.
* Housekeeping: removed some unused internal files and an obsolete sidebar-collapse control.

= Unreleased =
* New: TST MCP license. TST MCP > License activates the site with a TST-XXXX-XXXX-XXXX key from mcp.trickysofttech.com and shows the plan, expiry date and sites used. Every answer from the license server must carry a valid Ed25519 signature, otherwise it is ignored. The license is checked once a day; if the server cannot be reached, the last verified check stays valid for 7 days. When the license is expired, suspended, cancelled or not valid for the site, TST MCP pauses: MCP tools and all plugin features are off and only the License screen works. Settings and data are kept. Deactivate frees the site slot. WP-CLI: wp tst-mcp license status|activate|deactivate|check.
* New: plan gating. Tools follow the verified TST MCP plan: Basic (SEO with Yoast and Rank Math, Schema, Elementor and Gutenberg page building, content, media, History and undo), Standard (plus all plugin and theme integrations and SEO audits), Premium (plus filesystem, database / SQL, WP-CLI and custom code tools, and white label), Custom (everything). A tool outside the plan is hidden from AI clients and answers with a clear "not included in your plan, upgrade" message; on the Tools screen it shows the plan it needs. Your tool toggles are kept and apply again after an upgrade.
* New: white label (Premium and Custom). TST MCP > White label sets your own display name, logo and admin menu label, and can hide every TST MCP and Tricky Soft Tech reference, for agencies that put their own brand on client sites.

= 3.29.1 =
* Rebrand: the plugin is now TST MCP (MCP by Tricky Soft Tech), https://mcp.trickysofttech.com. The MCP endpoint is now `/wp-json/mcp/tst-mcp-server`; AI clients connected to the old address must be reconnected with the new one. Settings, History and tool toggles are kept.
* Fix: connecting an MCP client (claude.ai connector, Claude Desktop) failed at the WordPress sign-in on sites where another plugin answers every /.well-known/oauth-* address itself, such as RTMKit for Elementor. TST MCP now answers the discovery addresses that name its own MCP endpoint and sign-in server first; the shared addresses are left to the other plugin.

= 3.29.0 =
* Fix that keeps backslashes in custom fields, ACF values and SEO fields, a clear-cache tool, protected backups before file edits (with a File backups panel under History), update-code-snippet, delete-code-snippet and background site backups. Tools that delete, purge or change code stay off by default.
* Fix: changing only the page template with update-page-settings was not recorded in History; an undo of page settings now also restores the page template.
Full sweep: every tool that is on by default was run on a test site, checked for History, undo (the database must match the state before the change exactly) and PHP warnings, and every admin screen was opened and checked.
* Security: query (raw SQL reads), read-file, search-files and add-custom-js are switched off by default, also once when updating. query could read any plugin's stored secrets, such as SMTP passwords or payment keys. Switch them on under TST MCP > Tools only on sites where you need them.
* Fix: terms created for new names by set-post-terms, create-post and update-post are recorded in History, so an undo also removes them (it left empty terms behind). set-post-terms now reports the created names.
* Fix: the media alt text set by add-atomic-image is recorded in History and restored by an undo.
* Fix: the admin top bar no longer shows a Changelog icon that opened a "not allowed" page, or the empty notifications bell.
* Fix: the 3.28.0 tool preset (delete-post, delete-page-content, WordPress update-settings and menu-write off) is now also applied on the first MCP, REST or front-end request after an update, not only when someone opens wp-admin.
* Fix: undoing a global class delete restores the pages through Elementor, so Elementor's record of which page uses which class is rebuilt. Before, a later undo of the class's creation left the class id on those elements.
* Fix: when a global class undo is refused because of newer class changes, the message lists those change ids, newest first.

= 3.28.0 =
* Fix: forms and other repeater widgets (icon list, price list, slides, tabs, social icons and more) saved through MCP tools now get the row ids Elementor expects. Form fields get a valid, unique custom_id (from the label, or email / tel / message), so inputs no longer render as name="form_fields[]" and submissions map to the right fields. Existing valid ids are never changed.
* Fix: creating, updating, deleting and reordering global classes is now recorded in History and can be undone. Undoing a delete also puts the class back on the pages Elementor removed it from.
* Fix: the notifications panel in the admin no longer fetches remote news or offers. Nothing is fetched and the panel stays empty; a list cached by an earlier version is deleted.
* Change: the confirm message for site-wide SEO changes no longer says the change is irreversible; it can be undone from History.
* Change: delete-post, delete-page-content, WordPress update-settings and menu-write (menu changes have no undo) are switched off by default, also once when updating. Switch any of them on under TST MCP > Tools; a tool you switch on afterwards stays on.

= 3.27.0 =
* New: SEO-safe preset. Yoast SEO write, Rank Math write, Schema write, Create Redirect and Update Redirect are on by default (also switched on once when updating; a tool you switch off afterwards stays off). Delete Redirect and every risky tool stay off.
* New: safety confirmations. Yoast / Rank Math site settings and the schema site profile need confirm:true; setting noindex on a published page, the home page, the posts page or a term with published posts needs confirm:true. Drafts and ordinary SEO edits need no confirmation.

= 3.26.0 =
* New: page caches are cleared after MCP changes, so visitors see the new version at once. A changed page clears only itself; Elementor kit (global colors, fonts, classes, variables), templates, SEO settings, term SEO and the schema site profile clear all pages. Supports 10Web Booster, WP-Optimize, LiteSpeed Cache, WP Rocket, W3 Total Cache, WP Super Cache, WP Fastest Cache, SiteGround Speed Optimizer and Breeze, plus the emcp_tools_purge_post / emcp_tools_purge_all actions for other cache layers. History undo clears caches too.
* New: when an undo is refused because the same page or object has newer changes, the error now lists those change ids, newest first, so you know what to undo first.
* New: schema and Yoast / Rank Math audits accept status "any"; their descriptions say that drafts are only listed when status is passed.

= 3.25.0 =
* Fix: add-atomic-widget and update-atomic-widget stored e-heading, e-paragraph and e-button text in a format Elementor 4.3+ renders as an empty element. Text is now wrapped the way the installed Elementor expects.
* Fix: build-page and save-as-template are recorded in History as creations (undo removes the new page or template); sideload-image and set-post-terms are now recorded and undoable.
* Security: content mirror exports (export-content) moved from the public uploads/emcp-content-mirror folder to a folder with a per-site secret name, with deny files for Apache, LiteSpeed and IIS. An existing folder is moved automatically.
* New: create-page accepts a slug.
* Fix: get-global-settings lists custom colors and fonts next to the system ones.
* Fix: list-widgets search matches multi-word queries and hyphenated names.
* Fix: add-block, insert-pattern and move-block report the path the block actually landed at.

= 3.24.1 =
* Fix: the query tool now reports SQL errors (unknown table, syntax error) instead of answering with 0 rows.

= 3.24.0 =
* New: Schema module (on by default) with schema-read and schema-write tools.
* Site business profile output on every page: Organization, Person, LocalBusiness or a subtype (Dentist, Physician, LegalService, Attorney, Restaurant, RealEstateAgent, Store, AutoRepair, BeautySalon, Plumber and more), with address, phone, opening hours, geo, price range and social profiles.
* Page schema of any schema.org type: Service, FAQPage (from simple question/answer pairs), ContactPage, AboutPage and other page types, Product, Review, Event, HowTo, Article, VideoObject, Course, JobPosting, Recipe, and custom types. Required properties are checked; providers, publishers, dates and authors are filled in automatically.
* One connected graph: with Yoast SEO or Rank Math the profile merges into their Organization node and page types into their WebPage node; without an SEO plugin the module prints its own JSON-LD.
* inspect-page reads the JSON-LD a page actually outputs; audit lists pages with and without schema.
* Every change is undoable from History. The write tool ships switched off.


= 3.23.0 =
* New: Yoast SEO tools (yoast-read, yoast-write). Read and change post, page and term SEO title, description, focus keyphrase, canonical, noindex/nofollow and advanced robots, breadcrumb title, cornerstone, primary category, Open Graph and X fields, and schema page and article type. Reads also show the title and description Yoast actually outputs.
* New: Rank Math tools (rankmath-read, rankmath-write) with the same field set plus secondary keywords, pillar content and X card type. Warns when Rank Math setup is unfinished (Rank Math prints no tags until then).
* New: audit operation for both plugins lists posts with missing SEO titles, descriptions or focus keywords.
* New: update-settings for both plugins (title templates, separator, homepage, knowledge graph, social profiles, per post type and taxonomy templates), limited to an allowlist.
* Every change is recorded in History and can be undone. Yoast indexables are rebuilt at once after a change or an undo.
* Write tools ship switched off; turn them on under TST MCP > Tools.

= 3.22.0 =
* First TST MCP release.
* Branded admin, admin bar and MCP server (`tst-mcp-server`).

The full changelog is in CHANGELOG.md.
