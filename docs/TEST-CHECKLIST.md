# TST MCP — End-to-end test checklist

Run this once before launch, and again after any change to the license server or
the plugin. It walks the whole system: issue a license → activate → limits →
move → expiry/kill switch → offline grace → auto-update.

You need: the license server live (or a local test server), one or more test
WordPress sites, and the admin panel login.

Tip: on a test WordPress site you can point the plugin at a test license server
by adding to `wp-config.php`:

```php
define( 'TST_MCP_LICENSE_API', 'https://your-test-server/license' );
```

The public key embedded in the plugin must match that server's `public.key`.

---

## A. Issue and activate

- [ ] In the admin panel, **create a license** (plan: Basic, 1 site, expiry 1
      month, activate now). A `TST-XXXX-XXXX-XXXX` key is generated.
- [ ] On a test site: **TST MCP → License**, paste the key, **Activate**.
- [ ] The License screen shows the plan, expiry, and **1 / 1 site used**.
- [ ] In the admin panel, the license shows the site's domain under activations.
- [ ] Connect an MCP client (Claude/Cursor/ChatGPT) to
      `https://that-site/wp-json/mcp/tst-mcp-server` and confirm tools load.

## B. Site limit (the core rule)

- [ ] **Basic (1 slot):** try to activate the **same key on a 2nd site**. It is
      refused with `limit reached (1/1)`.
- [ ] Create a **Standard** license (5 slots). Activate on 5 sites — all succeed.
      The 6th is refused with `limit reached (5/5)`.
- [ ] Dev hosts are free: activate on `localhost` / `dev.something.com` and
      confirm it does **not** use a slot.

## C. Move a site (deactivate → reactivate)

- [ ] On site #1 (Basic), click **Deactivate**. The slot frees (admin shows
      0 used).
- [ ] Confirm site #1's tools now **stop** (kill switch — License screen only).
- [ ] Activate the same key on a **different** site — it succeeds.
- [ ] (Alternative) In the admin panel, use **Free slot** on a domain and confirm
      that site drops to the kill switch on its next check.

## D. Expiry and kill switch

- [ ] In the admin panel, **suspend** a license. On the site, click **Check now**
      — the plugin locks (`license_suspended`), MCP endpoint returns 403, only the
      License screen works.
- [ ] **Un-suspend** (activate) and **Check now** — the plugin unlocks, tools return.
- [ ] Set an **expiry in the past** (or wait) and **Check now** — the plugin
      locks as expired. **Renew (+1 month)** in the admin panel and re-check — it
      unlocks.
- [ ] **Cancel** a license — the site locks (`license_cancelled`) and all its
      slots are removed.
- [ ] Confirm a locked site keeps its **settings, History and tool toggles** —
      nothing is lost; everything returns when the license is active again.

## E. Offline grace (7 days)

- [ ] With an active license, make the license server unreachable (wrong
      `TST_MCP_LICENSE_API`, or stop the server).
- [ ] **Check now** — the site **stays active** (uses the last verified answer).
- [ ] Confirm the grace window is honoured: a check older than **7 days** locks
      the plugin; within 7 days it stays active. (You can test this by editing the
      stored `checked_at`, or trust the Phase 3 automated test, which covers it.)

## F. Plan gating (Phase 4)

- [ ] On **Basic**, confirm advanced tools (filesystem, database/SQL, WP-CLI,
      custom code) are **not** in the tool list and refuse to run with an
      "upgrade your plan" message.
- [ ] Upgrade the license to **Premium** (edit plan in admin), **Check now**, and
      confirm those tools appear and run.
- [ ] Round-trip Basic → Standard → Premium → Custom → Basic and confirm the
      site's own **tool toggles are unchanged** after each change.

## G. White-label (Premium / Custom)

- [ ] On Premium, open **TST MCP → White label**, set a display name, logo and
      support URL, enable **Hide TST MCP branding**.
- [ ] Confirm no admin screen (including the Plugins screen and page source)
      shows "TST MCP" or "Tricky Soft Tech"; the MCP server name the client sees
      is the agency's.
- [ ] Downgrade to Standard and confirm TST MCP branding returns (settings kept).

## H. Auto-update

- [ ] Publish a newer version: `php bin/publish-release.php tst-mcp-<new>.zip <new>`
      on the server.
- [ ] On an **active** site, go to **Dashboard → Updates** (or Plugins). The
      update appears as **TST MCP <new>**.
- [ ] Click **Update now** — it downloads from the license server and installs.
      The site keeps working; the version updates.
- [ ] On an **inactive/expired** site, confirm **no update** is offered.
- [ ] Security (covered by automated tests, re-check if you changed the server):
      a tampered download link → 403, an expired link → 410, a suspended license
      → download blocked.

## I. Uninstall

- [ ] Delete the plugin from a site. Confirm its slot is **freed** on the server
      (deactivate-on-uninstall).

---

When every box is ticked on a staging setup, you are ready to launch.
The automated tests back this up: license server `tests/smoke-test.php` (API),
`tests/admin-test.php` (panel), and the Phase 3 plugin license-client tests.
