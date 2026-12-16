# Security audit (testing phase 4)

Date: 2026-12-16. Code: branch `claude/project-thread-npa67j` after phase 3.
Site: WordPress 7.2, WooCommerce 11.3.2, PHP 8.3, HPOS on and off.
Standard: WooCommerce Marketplace / QIT security checks and the WordPress plugin
handbook (capabilities, nonces, sanitising, escaping, prepared queries).

Tests for this phase are in `tests/Integration/SecurityTest.php` (6 tests). The
whole suite passes with HPOS on and off (170 tests, 2,623 assertions, 6 skipped for
plugins that are not installed).

## Summary

| Severity | Found | Fixed |
|---|---|---|
| Critical | 0 | — |
| High | 0 | — |
| Medium | 2 | 2 (each with a test that failed before the fix) |
| Low | 4 | listed below, not changed |

## Findings fixed

### S1 (medium) — A Stock Counter could open, pause, resume or finish counts they cannot see

- **Where:** `Controllers/Rest/CountsController.php`, `actionOpen()`, `actionPause()`,
  `actionResume()`, `actionFinish()`.
- **Cause:** the routes check `ext_sia_count_stock`, but the four actions then called
  `CountSession::open/pause/resume/finish( $id )` straight away. Every other count
  route (read, lines, scans, line entry, sheet, labels) first calls `visible()`,
  which limits a counter to counts they created and counts being counted that are
  unassigned or have lines assigned to them. Reproduced on the test site: a counter
  got 404 when reading another person's draft, but could open it, pause it, resume it
  and finish it (it moved to "Awaiting approval").
- **Fix:** the four actions call `visible()` first and answer 404 like the read route.
  Searched for the same mistake: no other code calls these service methods for a
  user (only the demo seeder and the services themselves).
- **Test:** `SecurityTest::test_counter_cannot_change_counts_they_cannot_see` (failed
  before the fix: open on another person's draft returned 200). It also checks that
  the assigned counter can still resume and finish, and a counter can still open
  their own draft.

### S2 (medium) — A user who may only count could read stock through a count of their own

- **Where:** `Controllers/Rest/CountsController.php`, `createItem()`.
- **Cause:** count-only users may create counts (BUILD-PLAN Q3), and the request's
  `blind` flag was taken as sent. Product search and lookup leave stock out for
  these users so that a blind count cannot be read another way (BUILD-PLAN M7, SPEC
  7.3), but a counter could create a non-blind count of the same products, open it,
  and read every line's live stock from `GET /counts/{id}/lines`.
- **Fix:** counts created over REST by a user who may not see stock
  (`ProductsController::maySeeStock()`: none of view ledger, adjust stock, approve)
  are always blind. Managers still choose. WP-CLI and scheduled counts are not
  affected. This changes nothing described in SPEC (SPEC does not say who may create
  a count); BUILD-PLAN M7 now says so.
- **Searched for the same mistake:** the other places a counter gets stock are
  `CountSession::counterLine()` and the paper count sheet, both only for counts that
  are not blind, which a count-only user can no longer create.
- **Test:** `SecurityTest::test_counter_cannot_read_stock_through_own_count` (failed
  before the fix: the new count came back with `blind: false`).

## Findings not changed (low)

| # | Finding | Why it is low |
|---|---|---|
| L1 | `GET /products/search?include=<ids>` returns name, SKU and type of any product id, including drafts and private products, to a user who may only count. Text search only returns published ones. | Read-only, no stock or prices, needs a signed-in counter. A fix would be to skip ids the user cannot `read_product`. |
| L2 | A counter whose count has lines assigned to them can also scan lines assigned to someone else in the same count, and products not on the list (added as "found on the shelf"). | By design (SPEC 7.3: several staff counting at once, shelf finds); each line records who counted it and a manager approves before stock changes. |
| L3 | Export files in `uploads/ext-sia-exports/` are protected by `.htaccess` (Apache) and an `index.php`; on nginx the folder is readable if a file name is known. | File names carry `wp_hash()` of the id and time, so they cannot be guessed; files expire and are removed by the cleanup job; downloads go through a nonce and capability check. |
| L4 | Uninstall with "keep history" (the default) keeps the Stock Counter role and the capabilities as well as the data. | Matches SPEC 7.11 (keep is the default); reinstalling then works with the same staff. "Remove" deletes them (tested in `InstallerTest`). |

## What was checked

### REST API (`ext-sia/v1`, 65 method + route pairs)

- Every route has a permission callback built by `BaseRestController::allowAny()`
  from the SPEC 7.10 capabilities. Only the namespace index (`GET /ext-sia/v1`,
  WordPress core) is public.
- Probed on the test site as a visitor and as a Stock Counter, with valid-looking
  arguments so that the permission check, not argument validation, answers: visitors
  get 401 on every route; counters get 403 everywhere except the count screen's own
  routes (reasons list, product search and lookup without stock, counts list and
  create, a count, its lines, scans, line entry, open/pause/resume/finish, locations).
  This is now a test: `SecurityTest::test_counter_is_refused_every_route_outside_counting`
  checks every registered route against that list, so a new route without the right
  capability fails the suite.
- Every argument of every route has a `type` (WordPress validates and sanitises by
  schema) or its own `sanitize_callback`. Ids use `absint`; enums for report,
  format, status and order.
- Per-object checks: exports (`ExportBuilder::canSee`, owner or settings manager),
  saved views (user meta, own only), counts (`visible()`, fixed above), ledger lines
  cannot be changed or deleted (PUT/PATCH/DELETE refused, tested in `LedgerUiTest`).

### AJAX and admin-post

- No `wp_ajax_` handlers are registered through `AjaxRouter` (the plugin uses REST).
  The quick edit guard hooks WooCommerce's own `inline-save` (core checks its nonce).
- Five `admin_post_` downloads (variance export, stock reports, count sheet PDF,
  label sheet, background export): each calls `check_admin_referer()` and a
  capability check, and the count sheet and count labels also check `visible()`.

### Database

- Every query uses `$wpdb->prepare()`, or is built only from table-name constants
  and integers cast with `intval`/`absint` (IN lists) or `esc_sql` on sanitised
  keys. All 202 `phpcs:ignore` notes on query sniffs were read; each has its
  reason next to it.
- ORDER BY: the only variable ORDER BY (`VarianceReport::lines()`) picks from a
  fixed `switch`; the export checks `orderby` against `VarianceReport::ORDERS`.
  The ledger orders by fixed columns (keyset cursor).

### Output

- PHPCS (WordPress-Extra, `EscapeOutput`) passes; every `EscapeOutput` ignore was
  read (binary PDF/XLSX bytes, templates that escape inside, exceptions stored and
  escaped where shown).
- Localised JS data goes through `wp_localize_script()` (JSON encoded). The React
  sources and `product-reason.js` have no `innerHTML`, `dangerouslySetInnerHTML`,
  `insertAdjacentHTML`, jQuery `.html()` or `eval`.
- PDF: bundled dompdf 3.1.6 with remote files, PHP and JavaScript off and chroot
  to the plugin folder; template text is escaped, so product names cannot load
  files or URLs.
- CSV: `CsvWriter::cell()` puts an apostrophe before text starting with
  `= + - @`, tab or carriage return; numbers stay numbers. XLSX writes text as
  inline strings, never formulas. Test: `SecurityTest::test_csv_cells_that_start_a_formula_are_text`.

### Uploads

- The plugin accepts no file uploads (no `$_FILES`, `wp_handle_upload` or media
  handling). CSV product import is WooCommerce's own importer.

### Stock Counter role

- The role has `read` and `ext_sia_count_stock` only. The plugin's admin screens
  require view ledger, adjust stock, approve or manage settings, and the settings
  tab is inside WooCommerce settings (`manage_woocommerce`), so WordPress refuses
  them by URL. Test: `SecurityTest::test_counter_cannot_open_admin_screens`.
- REST: see above. Blind mode: `CountsTest::test_blind_mode_sends_no_stock_to_counters`
  plus S2.

### Outgoing requests and code

- The only outgoing requests are Slack and webhook alerts to the URLs the merchant
  enters, sent with `wp_safe_remote_post()` (loopback, private and link-local
  addresses refused, redirects checked by WordPress). Test:
  `SecurityTest::test_alert_webhooks_refuse_internal_addresses`. Webhook bodies are
  signed (HMAC-SHA256).
- No `eval`, `create_function`, remote includes, obfuscated code or calls home. The
  `base64_` uses are the URL-safe ledger page cursor (decoded strictly and
  validated) and the data URI of a generated barcode image on the label sheet.
- Settings are saved only through WooCommerce's settings page (WooCommerce checks its
  nonce) and `save_settings()` checks `ext_sia_manage_settings`; every field is
  sanitised by its type (URLs with `esc_url_raw`).

### Uninstall

- `uninstall.php` checks `WP_UNINSTALL_PLUGIN`. With "keep history" (default) it only
  unschedules jobs; with "remove" it drops the plugin's own tables and deletes only
  options, user meta and product meta with the plugin's own prefix, its role and
  capabilities and its export folder. Each site of a multisite network is handled.
  Tested in `InstallerTest::test_uninstall_keeps_history_by_default` and
  `test_uninstall_removes_everything_when_chosen`.
