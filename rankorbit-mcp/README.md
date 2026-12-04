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
3. Open **TST MCP > Connection** and follow the steps.

MCP endpoint: `https://your-site.com/wp-json/mcp/tst-mcp-server`

Updates are manual: upload the newer zip and choose "Replace current with uploaded".

## Build a release

Releases are built by GitHub Actions (`.github/workflows/release.yml`): push a tag such as `v3.22.0` and the workflow builds the admin UI, packages the zip and attaches it to a GitHub release.

To build locally:

```bash
npm ci
npm run build
bash scripts/build-release.sh
```

The zip is written to `dist/` (git-ignored). `build-release.sh` packages the committed files, so commit first.

## Tests

```bash
npx wp-scripts test-unit-jest --config jest.config.js
phpunit -c tests/phpunit.xml
```

## Pulling upstream changes

See [UPSTREAM.md](UPSTREAM.md).
