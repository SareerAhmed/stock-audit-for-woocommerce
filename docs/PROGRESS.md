# Progress — Stock Audit for WooCommerce

> Read this first in every new session. Build order follows SPEC section 12 (see `docs/BUILD-PLAN.md` section 7).

## Status

| # | Module | Status | Notes |
|---|---|---|---|
| M1 | Plugin skeleton, tables and migrations, capabilities, HPOS/blocks declaration | **done** (2026-12-14) | PHPCS clean, 12 tests / 188 assertions pass. See log. |
| M2 | Ledger writer and source detection (all 7.1 sources, no-duplicate registry) | **done** (2026-12-14) | PHPCS clean, 32 tests / 306 assertions pass (20 new). See log. |
| M3 | Reasons and manual-change reason prompts (product, quick edit, bulk edit, REST, WP-CLI) | **done** (2026-12-14) | PHPCS clean, 49 tests / 422 assertions pass. Checked in a browser on all four screens. See log. |
| M4 | Price and cost history; cost source (core COGS + fallback) | **done** (2026-12-14) | PHPCS clean, 63 tests / 486 assertions pass (14 new). Cost field not checked in a browser. See log. |
| M5 | Ledger UI: filters, saved views, product history panel, order stock movements box | **done** (2026-12-14) | PHPCS and JS lint clean, 75 tests / 563 assertions pass (12 new). Load check: slowest page 250 ms on 1M lines. Checked in a browser. See log. |
| M6 | Adjustment screen, goods received, approval thresholds, undo of bulk adjustments | **done** (2026-12-14) | PHPCS and JS lint clean, 83 tests / 627 assertions pass (8 new) + slow batch test (1,050 products) passed. Checked in a browser. Two owner decisions to confirm (BUILD-PLAN §5.7). See log. |
| M7 | Counts: builder, ABC plans, scheduling, assignment, blind mode, phone screen, scanning, tally/quantity, concurrency, recount, approval, apply/undo, PDF sheets | **Done** (2026-12-14) | 7a back end + 7b screens, sheets, ABC plan, scheduling. PHPCS and JS lint clean, 97 tests / 831 assertions pass. Camera scanning still to try on real phones. See log and BUILD-PLAN §5.8. |
| M8 | Variance report | **done** (2026-12-14) | PHPCS and JS lint clean, 100 tests / 899 assertions pass (3 new). DB version 6. Checked in a browser, exports opened (CSV, Excel in LibreOffice, PDF). See log and BUILD-PLAN §5.9. |
| M9 | Period report, stock as of a date, valuation | **done** (2026-12-14) | PHPCS and JS lint clean, 106 tests / 1002 assertions pass (6 new). Checked in a browser, exports download. See log and BUILD-PLAN §5.10. |
| M10 | Shrinkage dashboard | **done** (2026-12-15) | PHPCS and JS lint clean, 110 tests / 1171 assertions pass (4 new). DB version 7. Checked in a browser. See log and BUILD-PLAN §5.11. |
| M11 | Anomalies, direct DB check, alerts | **done** (2026-12-15) | PHPCS and JS lint clean, 119 tests / 1268 assertions pass (9 new). DB version 8. Checked in a browser. See log and BUILD-PLAN §5.12. |
| M12 | Rebuilt history | **done** (2026-12-15) | PHPCS and JS lint clean, 123 tests / 1345 assertions pass (4 new). No DB change. Checked in a browser on the dev site's real orders. See log and BUILD-PLAN §5.13. Cancel and order edit lines kept (confirmed 2026-12-15). |
| M13 | Exports and scheduled reports | **done** (2026-12-15) | PHPCS and JS lint clean, 128 tests / 1464 assertions pass (5 new). DB version 9. Checked in a browser. See log and BUILD-PLAN §5.14. PDF line cap kept (confirmed 2026-12-15). |
| M14 | Integrations | **done, two parts deferred** (2026-12-15) | Multi Locations (with transfers), Composite, Subscriptions done and tested: 135 tests / 1531 assertions pass (7 new). Deferred by the user: Barcode & QR Code labels, Product Bundles check (plugin files not available yet). See log and BUILD-PLAN §5.15. |
| M15 | Retention, uninstall, privacy, multisite, status | **done** (2026-12-15) | PHPCS clean, 138 tests / 2012 assertions pass (3 new + uninstall check). DB version 10. Checked in a browser. See log and BUILD-PLAN §5.16. |
| M16 | Translations, QIT, reviewer flows, demo data | **done, QIT left to the user** (2026-12-15) | 138 tests pass on PHP 8.2 and 8.3, HPOS on and off; PHPCS clean; PHP 7.4–8.4 compatibility clean; Plugin Check errors fixed (prefix warnings for the user to decide). `.pot` + fr_FR and ur samples. Reviewer instructions in readme; `wp sia demo`. See BUILD-PLAN §5.17. |
| Prefix | Prefix change `sia` → `ext_sia` | **done** (2026-12-15) | 139 tests / 2034 assertions pass (1 new); PHPCS and JS lint clean. DB version 11 moves existing data. Plugin Check on shipped files: 0 errors, 0 prefix warnings. Dev site moved and checked in a browser. See log and BUILD-PLAN §5.18. |
| Static analysis | PHPCS, PHPStan level 6, ESLint | **done** (2026-12-15) | lint 0, PHPCS 0/0, PHPStan 0, ESLint 0/0. 139 tests pass (6 skipped: Multi Locations and Subscriptions inactive). See `docs/TESTING-NOTES.md`. |

## Log

- 2026-12-14 — Studied reference plugin; wrote `docs/REFERENCE-ARCHITECTURE.md`, `docs/BUILD-PLAN.md`, this file. Waiting for approval of the plan and answers to Conflicts C1–C14 and questions Q1–Q5. No plugin code written.
- 2026-12-14 — The owner approved the plan with every proposed answer, recorded in `docs/BUILD-PLAN.md` §5.1. Next: M1 (skeleton, tables, capabilities, HPOS/blocks), starting with the version checks in `docs/VERIFY-NOTES.md`.
- 2026-12-14 — **M1 done.**
  - Built: main file (header, `SIA_*` constants, activation/deactivation, HPOS + cart/checkout blocks declaration, textdomain, bootstrap), `plugin.json`, `Plugin.php`, `uninstall.php`, `readme.txt`, `changelog.txt`.
  - Core: Autoloader (finds the plugin folder from its own location), Plugin, PluginInterface, BasePlugin (+ `rest_api_init`), AjaxRouter, AssetManager (version = `SIA_VERSION`), ResponseHelper, View (no `extract()`; templates get `$data`), Installer, Capabilities, BaseModel, Uninstaller, and the Woo settings framework with sanitise-on-save.
  - 13 table models with `createTable()` (one schema version option, `sia_db_version`), the WC Settings tab "Stock Audit" with 7 sections (`Etc/Configs.php`), and the 5 capabilities plus the Stock Counter role.
  - Multisite: network activation installs on every site; new sites are installed through `wp_initialize_site`; deleted sites drop their tables through `wpmu_drop_tables`.
  - Uninstall keeps everything unless "Remove all data on uninstall" is ticked. Scheduled actions in group `sia` are always removed.
  - Tooling: `composer.json` (dev only), `phpcs.xml.dist`, `phpunit.xml.dist`, `.distignore`, `.gitignore`, `bin/check-version.php`, and `package.json` (scripts only; React deps come in M5).
  - Checks run: `composer lint` clean; `vendor/bin/phpcs` 0 errors and 0 warnings; `/opt/lampp/bin/php vendor/bin/phpunit` 12 tests OK; `composer check-version` OK. Settings sections rendered as admin with WP-CLI; no debug.log entries.
  - **How to run tests:** use XAMPP PHP, because the system `php` cannot reach the database socket: `/opt/lampp/bin/php vendor/bin/phpunit`. The tests load the local site through `wp-load.php`; a separate test database was not set up because direct MySQL access was not permitted. The uninstall test drops and reinstalls this plugin's tables (empty) and caps on the dev site.
  - Deferred to the module that first uses them: `Core/BaseRestController` (M2/M3), `Core/BaseCommand` (M2/M3), `Core/Scheduler` (M2/M6), `Etc/CustomFields/*` (M3/M11; M1 uses the plain multi-select and text fields), and default reason seeding (M3).
  - Not checked: settings page in a browser (rendered through WP-CLI only); network activation on a real multisite (this install is single-site, so it was not tested); deactivation when WooCommerce is missing (the code path was copied from the reference, not tested).
- 2026-12-14 — **M2 done.**
  - Verified every SPEC 11.3 hook in WooCommerce 11.3.2 (`docs/VERIFY-NOTES.md` "M2"). Better hooks than the SPEC lists were found for orders: `woocommerce_order_item_quantity` (per line, before the write), `woocommerce_can_restore_order_stock`, `woocommerce_can_restock_refunded_items`, `woocommerce_prevent_adjust_line_item_product_stock`.
  - Built `Services/Ledger/`: `LedgerWriter` (only writer; one prepared INSERT; `sia_ledger_entry_data` / `sia_ledger_entry_added`), `RequestContext` (request frames plus one-shot per-product context), `RequestRegistry` (pending change per product so one change = one line), `SourceDetector` (`sia_detect_source`), `PluginResolver` (call stack → plugin folder, cached names), `EventGrouper`, `Correction`. `Controllers/StockCaptureController` connects them to WooCommerce.
  - Schema version 2: `setting`, `old_value`, `new_value` columns for stock status / manage stock / backorder lines (BUILD-PLAN §5.2). Decisions in BUILD-PLAN §5.3.
  - Tests (`tests/Integration/StockCaptureTest.php`, 20): sale (one line per order line, and exactly one INSERT per line with nothing else written), cancel, failed, refund with restock (refund id stored), admin order item edit, product screen, quick edit, bulk edit (one event, line_count 2), CSV import through WooCommerce's real importer (file name as source), REST with a WooCommerce API key (key description as source; separate process), WP-CLI through a real `wp eval`, a third-party plugin calling `wc_update_product_stock()`, an Action Scheduler action, direct `update_post_meta`, running balance across five mixed changes, variation under its parent, setting changes, corrections, append-only writer.
  - Checks: `composer lint` clean, PHPCS 0/0, PHPUnit 32 tests OK, `check-version` OK, no debug.log entries. The plugin-caller test writes a temporary folder into `wp-content/plugins/` and removes it; the import test writes a temporary CSV in the system temp folder.
  - Not covered yet: application-password REST naming (code path exists, not tested: application passwords need HTTPS or a local environment type); plain WP-Cron without Action Scheduler (one-line check, not tested); the direct database check is M11; the history rebuild is in its own module.
  - Known limit: for non-order changes the before quantity is read from the database at the "before" hook, so two requests changing the same product's stock in the same instant could show a combined change on one line. Order lines are not affected (they carry the known quantity).
- 2026-12-14 — **M3 done.**
  - Verified the screen, variation, quick/bulk edit, REST and WooCommerce CLI hooks (`docs/VERIFY-NOTES.md` "M3").
  - Built `Services/Reasons/ReasonRepository` (11 default reasons seeded on install; create, update, archive; delete only when unused) and `ReasonPolicy` (required per role on screens, `sia_reason_required`; direction, note and photo rules). Schema version 3 (seeds the reasons on existing sites; no table change).
  - Built `Controllers/ProductController`: reason, note and photo fields on the product inventory tab and each variation; reason and note in quick edit and bulk edit; server checks before anything is saved; REST/CLI fields `sia_reason`, `sia_note`, `sia_attachment_id`; the reason reaches the ledger line through `RequestContext`. Setting lines never carry the reason.
  - Built `Core/BaseRestController` (N2) and `sia/v1/reasons` (GET, POST, GET/PATCH/DELETE `{id}`; read with view ledger / adjust / count, write with manage settings).
  - Front end: `view/adminhtml/web/js/product-reason.js` (shows fields when stock changes, offers only reasons that fit the direction, stops the save inline), templates `product/reason-fields.php`, `product/reason-fields-inline.php`, styles in `admin.css`. Loaded only on product edit and product list screens.
  - Tests (`tests/Integration/ReasonsTest.php`, 16): defaults seeded once; custom reason fields and validation; archive-not-delete; per-role requirement and filter; direction/note/photo rules; product save without a reason saves **nothing** (post title and stock unchanged, through `wp_update_post`); product screen reason on the ledger line; role without requirement; variation blocked then saved with reason; quick edit stopped before save; quick edit reason on the line; bulk edit rules and notice; REST with reason, wrong direction rejected with stock unchanged, filter-required REST; real `wp wc product update --sia_reason --sia_note`; `sia/v1/reasons` routes and permissions; setting lines without reason.
  - Checks: `composer lint` clean, PHPCS 0/0, PHPUnit 48 tests OK, `check-version` OK, no debug.log entries.
  - **Browser check (2026-12-14):** with the user's approval, ran `wp core update-db` (WordPress's pending core DB update), and the user signed in. On the product screen, variations, quick edit and bulk edit: the fields appear only when stock changes; reasons are filtered by direction; saving without a reason is stopped with an inline message; saving with a reason writes one ledger line with the right reason, note, source and quantities. Test products 2183/2184/2185 and their ledger rows were deleted afterwards.
  - **Fixed from the browser check:**
    - Variation saves were labelled `bulk_edit`. WooCommerce fires `woocommerce_product_bulk_and_quick_edit` on every product `save_post`, so the quick/bulk label is now set only when WooCommerce's `woocommerce_quick_edit_nonce` verifies. New regression test `test_product_save_is_not_labelled_bulk_edit`.
    - The quick edit reason box floated beside other fields; it now sits on its own line.
    - The inline error now clears as soon as the user changes the reason, note or photo.
  - Deferred: reasons management screen (React `Reasons` page, M5); bulk edit of 1,000+ products in background batches and approvals (M6); `Core/BaseCommand` (M6).
- 2026-12-14 — **M4 done.**
  - Verified WooCommerce's COGS API, feature flag, variation cost rules and price/cost meta keys (`docs/VERIFY-NOTES.md` "M4").
  - Built `Services/Cost/CostResolver`:
    - COGS on → `get_cogs_total_value()`; COGS off → `_sia_cost`, with the parent's as fallback for variations; null when there is no cost.
    - `valuationCost()`: price plus a gap flag when there is no cost.
    - `sia_unit_cost` filter.
  - Built `Services/Cost/PriceSnapshot`; every ledger line now stores `unit_cost` and `unit_price` at write time.
  - Built `Services/Cost/PriceHistoryRepository` and `Controllers/PriceCaptureController`: regular, sale, sale dates and cost changes on products and variations, recorded from the post meta hooks with who and source.
  - `ProductController`: "Cost" field on the product General tab and on each variation, shown only when COGS is off; REST/CLI field `sia_cost`.
  - REST `GET sia/v1/products/{id}/price-history` (data for the M5 chart).
  - Tests (`tests/Integration/PriceCostTest.php`, 14):
    - price, sale and date rows with who and source; unchanged values write nothing; cleared sale price; direct meta write;
    - variation history and the REST endpoint, including permissions;
    - fallback cost and inheritance; COGS on (own, inherited and additive cost; `_sia_cost` ignored); ledger keeps the old cost after a change; missing cost flagged; filter;
    - cost field: save, clear, hidden with COGS on, nonce required; variation field; REST `sia_cost`.
  - The M2/M3 tests now also delete the price history rows written by their own products. I removed 70 rows left by earlier runs, all belonging to deleted test products.
  - Checks: `composer lint` clean, PHPCS 0/0, PHPUnit 63 tests OK, `check-version` OK, no debug.log entries.
  - **Not checked:** the cost field in a browser. It is drawn with WooCommerce's own `woocommerce_wp_text_input()`, and its output was tested in PHPUnit.
  - Deferred: price history chart (M5, product history panel); price history export (M13); valuation reports (M9).
- 2026-12-14 — **M5 done.**
  - Verified `wc_admin_connect_page`, the order edit screen id (HPOS and legacy), and `add_meta_boxes` on both order screens. Decided to use `@wordpress/*` packages only, not `@woocommerce/components` (`docs/VERIFY-NOTES.md` "M5").
  - Built:
    - `Services/Ledger/LedgerQuery` (filters, keyset pages, totals, presentation, cached filter options);
    - `Services/Ledger/SavedViews`, `Services/Ledger/Labels`, `Services/Cost/PriceChart`;
    - REST: `Controllers/Rest/LedgerController` (list, totals, one line, filter options, corrections), `SavedViewsController`, `ProductsController` (search);
    - `Controllers/BackendController` (WooCommerce → Stock Ledger, connected to the WooCommerce header) and `Controllers/OrderController` ("Stock movements" box);
    - in `ProductController`: the "Stock history" box (lines, link, price chart, price/cost table) and the variation history;
    - templates `app/root`, `product/{ledger-rows,history-panel,variation-history}`, `order/stock-movements`;
    - the React app in `view/adminhtml/web/src/admin/` (filter bar, product picker, saved views, copy link, ledger table, correction dialog, Load more), built with `@wordpress/scripts` (`npm run build`) into `view/adminhtml/web/build/`.
  - `AssetManager::createScriptFromBuild()` loads a built bundle. The bundle's CSS uses handle `{handle}-app` with an RTL file. The browser check found that sharing a handle with `admin.css` dropped the bundle CSS, so the handles are now separate.
  - Tests: `tests/Integration/LedgerUiTest.php` (12). It covers every filter including parent → variations, cursor pages with equal times, REST read/no-edit/permissions, totals, corrections, saved views per user, product search, filter options, the product panel and chart geometry, the order box, and page/link/boot data. Every test teardown now also removes the price-history and event rows the tests created.
  - Load check (`bin/bench-ledger.php`, dev only, not shipped): 1,000,000 rows on this XAMPP MariaDB.
    - Slowest page: 250 ms (no filter, page 200 by cursor). Every filtered first page was 13–115 ms.
    - Totals over wide filters can take 1–3.6 s, so totals are a separate request (`GET /ledger/totals`) that never holds up the list.
    - All bench rows were removed afterwards.
  - Checked in a browser:
    - the ledger page: filters, URL-synced link, product chip name, totals, correction dialog (adds a linked line; totals refresh — this was a bug found in the check and fixed);
    - the product "Stock history" box with the chart and price table;
    - the HPOS order "Stock movements" box.
    - Screenshots of the panels were not taken because the pane did not paint; the check read the rendered DOM. The check data was deleted.
  - Not checked: saved views and Copy link in the browser (covered by REST tests only); the legacy (non-HPOS) order screen (HPOS is on here); variation history in the browser (render covered by code path only); RTL.
- 2026-12-14 — **M6 in progress (stopped at the usage limit).**
  - Done:
    - VERIFY-NOTES "M6".
    - DB version 4: `sia_adjustments` gains source, event_id, undo_event_id, undone_by, line_count, qty_total, value_total. `sia_adjustment_lines` gains result, ledger_id, undo_ledger_id.
    - `Core/Scheduler` and `Core/BaseCommand`; `EventGrouper::open()` and `bump()`. Capture now passes `event_id` and `user_id` from the context.
    - `Services/Adjustments/ApprovalPolicy` and `AdjustmentService`:
      - plan, preview, create, approve, reject, undo;
      - batches of 100 through Action Scheduler;
      - lines can be given by SKU or GTIN code.
    - REST `Controllers/Rest/AdjustmentsController` and `GET /products/lookup`.
    - `wp sia adjust`.
    - The React "Stock Adjustments" page (new adjustment, goods received, list with approve/reject/undo).
    - Smoke-tested by hand: an adjustment and its undo work, and a sale made in between stays counted. The CLI works and rejects a reason with the wrong direction. The JS build and lint are clean.
  - Decisions to confirm with the owner:
    - Users with `sia_approve` are not held for approval (recorded as approved by themselves).
    - Goods received are never held.
    - Both can be changed with the filter `sia_adjustment_needs_approval`.
    - Transfers wait for M14 (Multi Locations).
  - Left:
    - fix 1 PHPCS warning;
    - write `tests/Integration/AdjustmentsTest.php` (threshold hold, approve/reject, undo keeps sales, 1,000+ lines in batches as one event, permissions, code lookup);
    - full PHPUnit run;
    - browser check;
    - BUILD-PLAN §5.7 and the hooks rows (`sia_adjustment_needs_approval`, `sia_product_lookup`).
- 2026-12-14 — **M6 done.**
  - Finished after the stop:
    - PHPCS warning fixed;
    - `tests/Integration/AdjustmentsTest.php` written;
    - BUILD-PLAN §5.7 and the hook rows updated.
  - Tests: 9 in `AdjustmentsTest`, 8 in the normal run and 1 slow. They cover:
    - set / add / remove with one reason, one event, ref to the adjustment;
    - preview changes nothing and reports each line's problem (missing, not tracked, listed twice, unknown code, wrong direction);
    - a variation that uses its parent's stock is adjusted on the parent;
    - goods received by SKU with supplier, reference and the default reason, plus `/products/lookup`;
    - the quantity threshold: held, approved (403 for a clerk, 409 twice) or rejected; an approver is not held;
    - the value threshold at cost; receipts are not held;
    - undo keeps sales made since, needs adjust + approve, and works once;
    - the REST routes and their permissions.
  - **Slow test** (`@group slow`, left out of the normal run by `phpunit.xml.dist`): a large adjustment in Action Scheduler batches as one event, then undo in batches.
    - Default size is 250 products. Run it with `/opt/lampp/bin/php vendor/bin/phpunit --group slow`.
    - `SIA_BATCH_TEST_SIZE=1050` checks SPEC 7.2's 1,000+ case. That run **passed** (11 batches, one event of 1,050 lines, undo restored stock) in 21m 42s; most of the time is creating and deleting the 1,050 test products on XAMPP.
  - Checked in a browser on WooCommerce → Stock Adjustments:
    - adding by SKU + Enter;
    - remove 3 / Damaged with the preview (20 → 17);
    - apply (ledger line `adjustment`), the list with lines, and undo (line `adjustment_undo` pointing to the original);
    - goods received: two scans gave quantity 2, with a supplier (line `receipt`, reason Received).
    - Fixed during the check: the page heading showed twice (the template already prints it).
    - The check data was deleted.
  - **Data loss on the dev site (found in this run):** `InstallerTest::test_uninstall_removes_everything_when_chosen` (M1) runs the real uninstaller and drops every plugin table, then reinstalls them empty. The full test run therefore deleted adjustment #3 ("Goods received · Count correction", note "album", made by hand on the dev site) and the 5 ledger lines that existed. Product stock in WooCommerce itself was not changed. Reason ids are reseeded too. Until that test backs up and restores the tables, do not keep data you need in the plugin tables on this site while running the full suite.
  - Not checked: approve/reject in the browser (REST tests only); the background batches with the real Action Scheduler runner (the test calls the batch hook directly); RTL.
- 2026-12-14 — **Test suite no longer deletes dev-site data.**
  - `InstallerTest::test_uninstall_removes_everything_when_chosen` now calls `protectSiteData()` first. It renames every plugin table to `{table}_siabak` (instant at any size), installs empty tables for the uninstaller to remove, and keeps `sia_*` options, saved views, `_sia_cost` meta, each role's plugin capabilities and the Stock Counter role. `tear_down()` puts it all back.
  - If a `_siabak` table is left from an interrupted run, the test stops with instructions instead of overwriting it.
  - `LedgerUiTest` now keeps and restores the admin's saved views; it used to delete them.
  - Proof: marker data was put in every place the uninstaller touches (ledger row, adjustment, option, saved view, fallback cost, a custom capability on Editor). After the full suite (83 tests / 627 assertions, all pass) every marker was still there and no backup tables were left. The markers were then removed.
  - Still removed by the uninstall tests: waiting Action Scheduler actions in group `sia` (the uninstaller unschedules them; there are none on this site today). Adjustment #3 and the 5 ledger lines lost in the earlier run cannot be recovered.
- 2026-12-14 — **M7a done (counts back end).** Owner chose to split M7 (7a back end, 7b screens) and to bundle dompdf for count sheets in 7b.
  - New: `Services/Counts/CountBuilder.php`, `CountSession.php`, `CountApplier.php`; `Controllers/Rest/CountsController.php`; `Cli/CountCommand.php`; DB version 5 (count columns); ledger types `count` / `count_undo`; VERIFY-NOTES "M7"; BUILD-PLAN §5.8.
  - `AdjustmentService::changeStock()` is now public (shared with counts). Ledger label "Adjustment undone" was missing on the PHP side and is added.
  - **Blind-mode leak fixed:** `GET /products/search` and `/products/lookup` returned `stock_quantity` to Stock Counters. They now leave it out for users who may only count.
  - Tests (`tests/Integration/CountsTest.php`, 10): builder filters and stock owners, best sellers/slow movers, lifecycle, tally/quantity/retry/added products, two counters in two PHP processes (80 scans, each sent twice: none lost, none doubled), sale during count, recounts with tolerance and second counter plus partial approval, undo of an older count with a deleted product, blind mode across every counter route, REST and assignment. Helper process: `tests/fixtures/count-scan-worker.php`.
  - Checked by hand: `wp sia count create/apply/undo` on a temporary product (10 → counted 7 → recount → applied 7 → undo 10), then removed. The full suite left no counts, adjustments or backup tables on the site.
  - Not in 7a (comes in 7b): admin counts screens, phone count screen, camera/USB scanning, offline queue in the browser, ABC cycle plans, scheduled counts and notifications, PDF count sheets with later entry. Camera scanning in Chrome Android / Safari iOS can only be checked on real devices.
- 2026-12-14 — **M7b done (count screens, sheets, ABC plan, scheduling). M7 complete.**
  - Admin: WooCommerce → Stock Counts (`Controllers/BackendController` page `sia-counts`; React `pages/CountsPage.js`, `components/CountList.js`, `CountForm.js`, `CountDetail.js`, `CyclePlan.js`, `countLabels.js`).
  - Count screen: `Controllers/CountScreenController.php` (`sia-count`), React bundle `count` (`src/count/`: `CountPicker`, `CountScreen`, `Scanner`, `OfflineQueue`, `feedback`), webpack entry `count`; zxing loaded on demand only where the browser has no BarcodeDetector.
  - Back end: `Services/Counts/CountSheetPdf.php` + template `pdf/count-sheet.php`; `CountScheduler.php`; `CyclePlanner.php`; `CountOpenedEmail.php` + email templates; `Core/Scheduler::at|recurring|next`; REST `/counts/counters`, `/cycle-plan`, `/cycle-plan/run`, `/counts/{id}/schedule`; create takes `scheduled_for`, `assign_to`, `open`.
  - Tooling: dompdf 3.1.6 bundled with Strauss into `assets/vendor/` (`SIA\Vendor\`), `bin/patch-vendor.php`; npm `@zxing/browser`, `@zxing/library`.
  - Line names in count responses now use the plain product name (the SKU is its own field; it showed twice before).
  - Tests (4 new in `CountsTest`): sheet HTML/PDF (sections, counted lines left off, no stock column when blind, real `%PDF`), scheduled open + email to the assigned counter (captured, not sent), cancel removes the schedule, REST create with a date; ABC classes, plan off/on, run creates an open blind count with "Group A", not due while open or after being counted, validation, REST permissions; count-only login redirect.
  - Checked in the browser (temporary products and count, removed after): admin count page; count screen at 375×812 with typed scans, unknown code, offline queue (scan kept while fetch failed, sent when back online), quantity mode; recounts; sheet results entry; accept all with a per-line reason and apply; undo (stock back to 12/5/30); plan and new-count tabs. No console errors. The full suite left no counts, users, products, plan option or scheduled actions.
  - Not checked here: the camera on real phones (Chrome Android with BarcodeDetector, Safari iOS with zxing). It needs HTTPS or localhost. The PDF was checked visually earlier in 7b.
- 2026-12-14 — **M8 done (variance report).**
  - New: `Services/Reports/VarianceReport.php`, `VarianceExport.php`; `Services/Export/CsvWriter.php`, `XlsxWriter.php`, `ZipWriter.php`, `PdfWriter.php`; `Controllers/Rest/ReportsController.php` (`/reports/variance`, `/reports/variance/products`, `/reports/variance/products/{id}`); template `pdf/variance.php`; admin page Stock Reports (`sia-reports`); React `pages/ReportsPage.js`, `components/VarianceReport.js`; link "Variance report" on an applied count.
  - DB version 6: `sia_count_lines.unit_cost`, `unit_price`, stored at apply; older lines filled on upgrade.
  - Fixed on the way: export and count-sheet links were HTML-escaped by `wp_nonce_url()` and failed with "The link you followed has expired" when clicked (the 7b sheet link too). `CountSheetPdf` now uses the shared `PdfWriter`.
  - Tests (3 new in `CountsTest`): units/cost/retail/accuracy/value accuracy on a hand-checked case (cost −5.50, retail −12, value accuracy 86.45%), product without cost valued at price, categories with children and a variation through its parent, groups, differences filter, "often wrong", values unchanged after price and cost changes, CSV and Excel lines adding up to the totals, PDF, undone count leaving the report but staying in history; REST totals, links not escaped, counters refused; upgrade backfill from the ledger. Two older count tests now ignore other counts on the site (they failed while the phone-test count was open).
  - Checked in the browser on a temporary count (removed after): tiles, totals by group, often wrong, lines, history modal, CSV/Excel/PDF downloads through their links. Excel opened in LibreOffice; PDF looked at.
  - Left on the dev site on purpose: phone-test count #73 and its 4 products (for the later phone camera test).
- 2026-12-14 — **M9 done (period report, stock as of a date, valuation).**
  - New: `Utils/DateRange.php`; `Services/Reports/StockAsOf.php` (ledger replay), `PeriodReport.php`, `ValuationReport.php`, `ProductInfo.php`, `StockReportExport.php`; template `pdf/stock-report.php`; REST `/reports/period`, `/reports/valuation`; Stock Reports page now has tabs (Count variance, Period report, Stock valuation); React `components/PeriodReport.js`, `ValuationReport.js`, `ReportParts.js`.
  - No DB change.
  - Tests (`StockReportsTest`, 6): store-time presets and day boundaries (UTC+5); stock as of a moment equals the ledger replayed (before the first line, the exact second, setting lines ignored, future = now); cost from history over the line's cost; opening + movements + not explained = closing in units and value for every row and the totals on a hand-worked ledger (sales, refunds, receipts, adjustments, counts, a gap outside the ledger, a cost change); consecutive periods join; valuation past/now/no-cost/zero stock; variation categories from the parent; CSV sums = totals, Excel and PDF; REST, bad date 400, customers 403.
  - Browser check: period tab (presets, reconciliation table, groups, products), valuation now and at a past date, CSV/Excel/PDF downloads 200.
  - Note for testing: the uninstall test drops the tables for a moment, so loading admin pages during a full test run can recreate them and fail that test. Run the suite with the site idle.
  - Left on the dev site on purpose: phone-test count #73 and its 4 products.
- 2026-12-15 — **M10 built (shrinkage dashboard).**
  - New: `Services/Reports/ShrinkageReport.php`; REST `/reports/shrinkage`; Shrinkage tab (first, default) on Stock Reports with tiles, monthly trend chart, by reason / top products / top categories / staff / location; React `components/ShrinkageDashboard.js`, `ShrinkageTrend.js`; shrinkage export through `StockReportExport`.
  - Ledger: filters `shrinkage`, `no_user`, `no_location`; reason filter uses the reason as corrected; totals add value at cost / retail and lines without cost (shown on the ledger page). DB version 7: index on `sia_ledger.corrects_id`.
  - Tests (`ShrinkageTest`, 4): a hand-worked March with damaged, theft, lost (no cost), count corrections both ways, an undone adjustment, a count undo, a received line, two reason corrections, sales and refunds, a variation, a child category, a staff member: 9 units, 36 at cost, 75 at retail, rate 187.5%, previous period 4 (+800%); groups and trend; **every figure's ledger link gives ledger totals equal to the figure** (SPEC 7.5 acceptance); REST, 400, 403; CSV sums, Excel, PDF. `LedgerUiTest` totals expectation updated for the new fields.
  - Browser check (2026-12-15) on temporary demo data made through real adjustments (removed after): tiles, monthly chart with tooltip, by reason, top products; clicking the December column opened the Stock Ledger with "Shrinkage lines only" and the same totals (3 lines, −6, $30 at cost, $72 at retail).
  - Left on the dev site on purpose: phone-test count #73 and its 4 products.
- 2026-12-15 — **M11 done (anomalies, direct database check, alerts).**
  - New: `Services/Anomalies/{AnomalyEngine,AnomalyRecorder,DirectDbCheck}.php`, `Rules/` (8 rules + base); `Services/Alerts/{AlertDispatcher,AlertEmail,SlackChannel,WebhookChannel}.php`; email templates `emails/alert.php`, `emails/plain/alert.php`; REST `Controllers/Rest/AnomaliesController.php` (`/anomalies`, `/anomalies/{id}/review`, `/tools/check-db`); admin page Stock Anomalies with React `pages/AnomaliesPage.js`; ledger filter `line` + chip.
  - DB version 8: `sia_anomalies.details`, `alerted_at`.
  - Tests (`AnomaliesTest`, 9): raw SQL change to `_stock` found by the check, written as `direct_db` / `unknown` and flagged once; negative stock (not with backorders, once); an order item reduced twice through `wc_reduce_stock_levels()`; a sync setting stock back after a sale (and not when late or different); large (qty and value, not a product's initial stock), repeated (once per window) and out-of-hours adjustments incl. hours across midnight; unknown source; count variance alert through a real count; immediate alerts by email (recipients list), Slack and signed webhook, each flag sent once, only to the URLs entered; weekly digest scheduling and no outbound calls without URLs; REST list, review with required note, permissions; rebuilt lines ignored.
  - Fixed on the way: the Anomalies page sent an empty `flag` value the API rejected (found in the browser).
  - Browser check (temporary demo products and flags, removed after; flags marked sent first so the dev site sent no alert): list with severities, review dialog and Reviewed tab with the note, evidence link to the ledger with "1 selected line", database check button.
  - Left on the dev site on purpose: phone-test count #73 and its 4 products. The plugin's own daily database check is now scheduled on the dev site (normal behaviour).
- 2026-12-15 — **M12 done (rebuilt history).**
  - New: `Services/History/HistoryRebuilder.php`, `OrderNoteParser.php`; REST `Controllers/Rest/ToolsController.php` (`/tools/rebuild-history`); `Cli/RebuildHistoryCommand.php` (`wp sia rebuild-history`); admin page Stock Audit Tools (`sia-tools`) with React `pages/ToolsPage.js`; first activation queues the rebuild; type label "Rebuilt opening balance".
  - VERIFY-NOTES M12: the four stock note wordings of WooCommerce 11.3.2 and the item meta used as fallback.
  - Tests (`HistoryRebuildTest`, 4): parser (name boundaries, French wording, decimal comma, refund note in German word order, not "#123" for "#12"); a full rebuild of orders dated before the live ledger: sale, refund, sale, cancel, sale (French note), order edit, a no-notes order from item meta, an order outside the window; balances worked back from today's stock with an opening balance of 25; stock as of a past date from the rebuilt lines; re-run replaces; notes after the live ledger starts are skipped and balances anchor on the first live line; background batches, activation queue/skip, REST and permissions.
  - Browser check: Tools page; a real rebuild of the dev site's 12 orders in the background (started, progressed once an admin page ran Action Scheduler, finished: 2 sales of "Album" from their notes, opening balance 11); rebuilt lines in the ledger with the "Rebuilt" badge. The rebuilt lines were removed afterwards to leave the dev site as it was (rerun from Tools any time).
  - Noted: the ledger table is cramped in an 800px-wide window (layout from M5).
  - Left on the dev site on purpose: phone-test count #73 and its 4 products.
  - 2026-12-15: the user confirmed keeping cancellation and order edit lines in the rebuilt history (BUILD-PLAN §5.13).
- 2026-12-15 — **M13 done (exports and scheduled reports).**
  - New: `Services/Export/{ExportBuilder,ScheduledReports,ScheduledReportEmail,RecipientList}.php`; templates `pdf/table.php`, `emails/scheduled-report.php` (+ plain); REST `Controllers/Rest/{ExportsController,SchedulesController}.php`; `Cli/ExportCommand.php` (`wp sia export`); React `components/{ExportButtons,ScheduledReports,RecentExports}.js` on the ledger page, every report tab and the Tools page. `CsvWriter` can append.
  - DB version 9: `sia_exports.error`, `sia_reports_schedule.last_run`, `last_status`, `last_error`.
  - Tests (`ExportsTest`, 5): every report × format; ledger CSV values; price history; custom columns; ledger CSV in steps (650 lines in 4 steps: each line once, byte order mark once, claim); PDF cap vs. Excel without cap; REST queue → built while waiting → download link without `&amp;`, ownership 404/403, bad report 400, `.htaccess`, cleanup of expired exports; schedules: validation, next run in store time (monthly / daily / weekly), period covered, recipients from addresses + roles, email with the attachment present at send time and removed after, hourly due run, failure recorded, REST and permissions.
  - Fixed on the way: `ScheduledReports::create()` read `insert_id` after Action Scheduler's own insert (found by the test); dates on every screen were shown in UTC as if local (found in the browser; `format.js`).
  - Browser check: export buttons on report tabs and the ledger page; three exports through the page's API (period Excel, ledger CSV, price history PDF): queued, built while waiting, downloaded with the right type and name (read by script, no file saved); Tools page: adding a monthly schedule (next run 1 Jan 07:00), removing it, "Your exports". Test exports and the schedule removed after.
  - Left on the dev site on purpose: phone-test count #73 and its 4 products.
  - 2026-12-15: the user confirmed keeping the 5,000-line cap on ledger and price history PDFs (BUILD-PLAN §5.14).
- 2026-12-15 — **M14 part 1 (integrations).**
  - Decided with the user: they add the Barcode & QR Code plugin and the Bundles zip; Composite read from its zip (scratch folder, read only); Multi Locations 1.0.2 and Subscriptions 8.3.1 activated on the dev site (still active); Stock Audit adds transfers.
  - New: `Services/Integrations/{MultiLocations,OrderItemLinks}.php`, `Services/Adjustments/{StockChanger,TransferService}.php`, `Controllers/Rest/LocationsController.php`; React `components/{StockLocationSelect,TransferForm}.js`, Transfer tab on Adjustments, location on the adjustment and count forms, location names and filter on the ledger. Adjustments, counts and undos change stock through `StockChanger`.
  - VERIFY-NOTES M14: how Multi Locations stores and moves stock (no hooks), Composite's container helper, Subscriptions' stock rules and helper.
  - Tests (`IntegrationsTest`, 7, against the real plugins): adjustments at a location / the default location / set at a location / plan from the location's stock, products without locations unchanged; its order movements as sale, cancel and order edit with order, item and location; transfers (paired lines, one event, totals unchanged, short stock, same location, product without locations, REST, stock per location); one save over two locations split into two chained lines; a count at a location (scope, expected = location stock, applied there); subscription link; default stock changer. The whole suite (135) passes with both plugins active.
  - Fixed on the way: transfers were first recorded twice (the plugin's own moves already change WooCommerce's total for a moment; found by the test).
  - Browser check: Transfer tab (stock per location in the choices, 3 moved, ledger link shows Transfer out / in with location names and net 0), location pickers on the adjustment and count forms, Locations filter on the ledger. Demo product removed after.
  - 2026-12-15: the user chose to skip the Barcode & QR Code plugin and the Product Bundles zip for now (files not on this machine). Open: Barcode labels in counts and adjustments (needs that plugin's code); Bundles' `wc_pb_get_bundled_order_item_container()` is used only if it exists and is not verified. Both to pick up when the files are available.
- 2026-12-15 — **M15 done (retention, uninstall, privacy, multisite, status).**
  - New: `Services/Retention/RetentionService.php`, `Services/Privacy/PrivacyService.php`, `Services/Status/StatusReport.php`, template `status-report.php`; `StockAsOf` and `PeriodReport` read the monthly totals; uninstall also removes the export folder.
  - DB version 10: `sia_period_totals` has every movement kind of the period report, values, cost changes, no-cost flag, line count.
  - Tests (`RetentionPrivacyTest`, 3; 480 assertions in the retention test): 18 months of lines for two products, with a change outside the ledger, trimmed with "keep 12 months": lines older than 12 months gone, recent ones kept, and every whole-month and two-month period report and month-end stock and value identical before and after; "forever" trims nothing. Privacy: export groups, erase keeps quantities and removes the person (ids, names in notes and reviews, address on schedules, saved views). Status: section, Site Health tests incl. an overdue job, debug info. `InstallerTest`: uninstall with "remove" deletes the export folder.
  - Browser check: WooCommerce → Status shows the section with the right figures.
  - Checked: real dev data intact after the test runs (phone-test count #73 and its lines). A line on "Album" (+1, source multi-location-inventory-management, 15 Dec 06:54 UTC) is Multi Locations correcting that product's stock when it was activated; recorded correctly.
- 2026-12-15 — **M16 done (translations, QIT readiness, reviewer flows, demo data).**
  - Decided with the user: `.pot` + 2 sample languages; local checks, the user runs QIT; reviewer flows as instructions checked by hand (no Playwright browser download).
  - New: `languages/` (`.pot`, `fr_FR` and `ur` `.po`/`.mo`/script JSON), `npm run i18n`; admin bundle renamed `admin-app.js` (make-json problem); `Services/Demo/DemoSeeder.php`, `Cli/DemoCommand.php` (`wp sia demo [--remove]`); readme rewritten with testing instructions; `.distignore` adds `.phpunit.result.cache`; test bootstrap `SIA_TEST_HPOS=off|on`.
  - Checks: full suite on PHP 8.2 (HPOS on), PHP 8.2 (HPOS off), PHP 8.3 (all pass; two child-process tests needed the MySQL socket in an ini file the children inherit); PHPCompatibility 7.4–8.4 clean; Plugin Check errors only for development files (now excluded); PHPCS clean.
  - Browser: French on the reports screen (PHP and React strings; user language set back after); flow 1 done on the product screen; flow 7 with the demo data.
  - Left on the dev site on purpose: the demo data (8 "Demo …" products, 4 orders, adjustments, count #437 — remove with `wp sia demo --remove`), phone-test count #73, Multi Locations and Subscriptions active. Plugin Check deactivated again.
  - For the user: run QIT with the WooCommerce.com account; decide on the Plugin Check prefix warnings; real translators for more languages; Barcode & QR Code and Product Bundles when their files are available (M14).
- 2026-12-15 — **Prefix changed from `sia` to `ext_sia`** (user's choice; plan in `docs/PREFIX-CHANGE-PLAN.md`, decisions in BUILD-PLAN §5.18, CLAUDE.md rule 5 updated).
  - Renamed everywhere: namespace `EXT_SIA`, hooks, options, meta, tables, capabilities and role, REST `ext-sia/v1`, page slugs, `wp ext-sia …`, JS globals, webhook header; dompdf re-prefixed by Strauss.
  - `Core/PrefixMigration.php` (DB version 11) moves an existing site's data; ran on the dev site: same row counts as before (39 ledger lines, counts #73 and #437, 8 costs, 4 demo orders, 5 options), new scheduled actions only.
  - Checks: 139 tests / 2034 assertions (new `PrefixMigrationTest`; `InstallerTest` sort fix), PHPCS clean, POT regenerated (958 strings, fr/ur 480 translated, unchanged), all admin screens and REST routes load, ledger PDF exports.
  - Plugin Check (shipped files): 0 errors, 0 prefix warnings (was ~250); 122 unescaped-DB-parameter and 11 direct-query warnings remain.
  - Note: one request ran before the migration existed and made empty `ext_sia_` tables; the migration drops such tables and keeps the old data (that case is covered).
  - Remove demo data now with `wp ext-sia demo --remove`.
- 2026-12-15 — **Static analysis set up and clean** (details and every exception's reason: `docs/TESTING-NOTES.md`).
  - Dev deps added: PHPStan 2.4, phpstan-wordpress, WooCommerce stubs, WP-CLI stubs; `@wordpress/eslint-plugin` explicit. New configs: `phpstan.neon.dist`, `.eslintrc.js`, `.eslintignore`, `bin/phpstan-bootstrap.php`, `bin/stubs/multi-locations.php` (all in `.distignore`). Scripts: `composer phpstan`, `npm run lint:js` now lints the whole project.
  - Final counts: PHP lint 0 errors (185 files); PHPCS 0 errors / 0 warnings; PHPStan level 6: 648 → 0; ESLint 138 → 0.
  - Real code fixes found by PHPStan: WP_Error cast in DemoSeeder, order-item type checks, email class checks before trigger(), `array_filter( 'strlen' )`, int casts, explicit PDF footer font. 16 inline `@phpstan-ignore` and all 453 `phpcs:ignore` / 6 `eslint-disable` carry their reason.
  - Prefix in the request was `sia_` / `SIA`; kept `ext_sia_` / `EXT_SIA` (changed earlier today).
  - Tests: 139, 0 failures, 6 skipped because Multi Locations and WooCommerce Subscriptions were found inactive on the dev site (they were active before). Reactivate them to run those 6.
- 2026-12-15 — **Barcode labels built in** (M14 follow-up; decisions in BUILD-PLAN §5.19).
  - New: `Services/Labels/LabelSheet.php`, template `pdf/labels.php`, test `LabelsTest` (5). Already from the laptop session: `Services/Labels/Code128.php`, `SIA-<id>` lookup in `AdjustmentService::findByCode()`, `CountSheetPdf::visible()` public.
  - Wired: `LabelSheet::init()` in `Plugin.php`; `labels_url` on counts and adjustments (REST); boot data `labels` (layouts); count page "Print barcode labels (PDF)" with sheet size and labels already used; adjustments list "Labels" link; Products list bulk action "Print stock labels". `PdfWriter::render()` takes `paper` and `page_numbers`.
  - Fixed: `main` called `LabelSheet::productFromLabelCode()` before the class existed, so any unknown scanned code ended in a fatal error.
  - Checked in a cloud sandbox (no WordPress there): 516 random and edge-case texts encoded and decoded by zxing-cpp with no failure; 60 labels on each of the 4 sheet sizes rendered through the real template and dompdf, rasterised at 300 and 200 dpi, every label cell decoded to its code; bar widths read back from the PDF match the encoder exactly; long names cut to two lines; skipped cells, page breaks, no blank pages. PHP lint clean; ESLint clean on the changed JS; `npm run build` passes.
  - Not run here (no database): `LabelsTest` and the rest of the PHPUnit suite, PHPStan, a real printer and scanner. To do on the dev site.
- 2026-12-17 — **Count page redesigned in normal WordPress admin style** (owner's request; decisions in BUILD-PLAN §5.20).
  - Cause of the bare look: the page was a full-screen React app on purpose; a body class and `count.scss` hid the admin menu, footer and notices (and the admin bar on phones).
  - Now: PHP templates with standard admin markup (count list table, scan box, lines table with To count / Counted tabs and search, quantity dialog, Pause / Resume / Finish counting), admin menu and bar kept; plain JS `count` bundle (no React) for scanning, the offline queue, the camera and refresh. Same features: tally and quantity modes, `SIA-<id>` and SKU / GTIN codes through the scan route, blind mode, recounts, permissions.
  - New: `CountSession::visibleTo()`, REST `view=counter` on lines. Removed `CountPicker.js`, `CountScreen.js`.
  - Tests: 2 new in `CountsTest` (list and lines; blind page has no stock figure; a count the user may not open or a bad id falls back to the list). Full suite 180 tests, 0 failures (6 skipped: Multi Locations / Subscriptions not active on the test site). PHPCS 0, PHPStan level 6 0, ESLint 0. E2E `count-screen-mobile.spec.js` now expects the admin bar; not run here (no browser).
  - Checked on a test site (WordPress 7.2, WooCommerce 11.3.2, PHP built-in server): both screens render inside wp-admin with the menu and no PHP notices; a scan through REST updates the page ("2 of 3 left"); the built script run on the rendered page in jsdom sends tally (+1) and quantity (set 4) scans.
  - To do: `npm run i18n` to refresh the `.pot` and script translations (new strings on the count page).
- 2026-12-17 — **React removed from the whole plugin** (owner: "i want to remove all react work here"; decisions in BUILD-PLAN §5.21). Added to PR #3.
  - Ledger, Stock Adjustments (new adjustment, goods received, transfer, adjustments and approvals), Stock Counts (list, new count, cycle plan, count page with review and approval), Stock Reports (variance, period, valuation, shrinkage), Stock Anomalies and Stock Audit Tools are now PHP pages with standard wp-admin markup; same features, same REST routes.
  - JS: `admin` bundle is plain JavaScript (dependencies `wp-api-fetch`, `wp-i18n`); React sources, `templates/app/root.php` and the React boot data (capabilities, roles, labels) removed. `admin.scss` restyled for the new markup.
  - Tests: new `AdminPagesTest` (every page and tab renders its admin markup, no React root, no notices); `LedgerUiTest` updated. Full suite 193 tests, 2814 assertions, 0 failures (6 skipped: Multi Locations / Subscriptions not active on the test site). PHPCS 0, PHPStan level 6 0, ESLint 0, `npm run build` OK. E2E helpers now wait for `.ext-sia-page`; E2E not run here (no browser installed).
  - Checked on a test site (WordPress 7.2, WooCommerce 11.3.2): every page and tab renders without PHP notices; the built script on the rendered Anomalies and Tools pages (jsdom) sends the review, database check, scheduled report and rebuild requests with the right bodies.
  - To do: `npm run i18n` to refresh the `.pot` and script translations (many strings moved from JS to PHP).

- 2026-12-17 — **Admin page design polish** (owner: "iske design ache kro button ke color etc alignment etc sabh kuch", with a Stock Ledger screenshot; decisions in BUILD-PLAN §5.21). Added to PR #3.
  - Filters: every filter form is a white box with a grid of fields, label above the field, same width; the Apply button sits in the last grid cell and is a normal button (only the page's main action is blue).
  - Exports: the rows of six CSV / Excel / PDF buttons are now one **Export** menu (`<details>`) with small buttons per report; it closes on an outside click, Escape or a format click. Ledger has two groups (these lines; price and cost history).
  - Ledger: toolbar is one row (saved views on the left, totals and Export on the right); fixed column widths so Source and Reason no longer wrap into four lines; paging links on the right.
  - Other pages: same filter box on the four report tabs; one blue button per screen (Preview turns into Save when the preview is ready on New adjustment; Approve, Start counting and row actions are normal buttons); Reject uses the red text style; Tools and Transfer forms aligned; dialog fields label-above.
  - Tests: full suite 193 tests, 2814 assertions, 0 failures (6 skipped, as before). PHPCS 0, PHPStan level 6 0, ESLint 0, `npm run build` OK. E2E `08-period-export.spec.js` now opens the Export menu first; E2E not run here (no browser installed).
  - Checked on the test site: all 14 pages and tabs return 200 without PHP notices; the built script on the rendered ledger (jsdom) opens and closes the Export menu and sends the export request (price history, Excel) with the status shown.

- 2026-12-29 — **Fixes from the owner's QA run** (report outside the plugin: `/home/unitedsol/stock-audit-qa/QA-REPORT.md`; owner: "Fix B1–B4").
  - B1: the Stock Counter role could not reach wp-admin. WooCommerce's `woocommerce_prevent_admin_access` sent it to My account. `CountScreenController` now lets count-only users in (`allowAdminAccess()`) and sends them to the count screen after a My account login (`wooLoginRedirect()`). Other users who may not enter wp-admin are still kept out.
  - B2: every shrinkage drill-down link opened an empty ledger with "Invalid parameter(s): shrinkage". `LedgerQuery::sanitize()` gives flags as int 1, and the REST args typed flags as `string`. Flags (`shrinkage`, `no_user`, `no_location`) are now `boolean` in `LedgerController::get_collection_params()`.
  - B3 (counters may create counts over REST) was **not changed**: it is decision Q3 (BUILD-PLAN §5.1), protected by SECURITY-AUDIT S2 (counts created by count-only users are always blind) and tested by `SecurityTest`. The QA report listed it by mistake.
  - B4 (owner's decision: keep the current rule, document it): approval thresholds hold only adjustments by users who may not approve; administrators and shop managers apply their own at once. Now stated in the two threshold settings' help texts and in readme.txt (features paragraph and a new FAQ). FR and UR translations added.
  - Tests: `LedgerUiTest::test_flag_filters_from_links_and_rest` and `SecurityTest::test_counter_may_enter_wp_admin` (both fail without the fixes). PHP lint, PHPCS 0, PHPStan 0.
- 2026-12-29 — **B5–B9 from the QA run** (owner: "haan B5 se B9 bhi fix karo").
  - B5: sales, cancellations and refunds made while the plugin was off (after the live ledger began) were never rebuilt; the next database check called them "Unknown / direct database change". `DirectDbCheck::run()` now first explains a difference with the order movements the ledger missed: `HistoryRebuilder::missedLines()` reads the notes of orders changed since the product's last line and compares them, per type, with the order's ledger lines. The missing ones are written in time order as rebuilt lines of their orders (source `order_gap`, `is_rebuilt = 1`, note "Recorded later from the order notes…"). Only what is left is a direct database change. A rebuild keeps `order_gap` lines (they sit between live lines) and runs the check when it ends. `StockAsOf::lastLines()` now also returns `created_at`.
  - B6: after deactivate → activate, the daily cycle plan action was gone until the plan was saved. `CyclePlanner::maybeSchedule()` on `admin_init` and `action_scheduler_init` puts it back when the plan is on.
  - B7: after retention trimming, stock as of a date before a product's first kept month used today's stock. `StockAsOf::laterSummaries()` now uses the opening of the product's first later summary.
  - B8: the period export left out products that did not move, so its lines did not add up to the totals. Exports now list every product.
  - B9: the Tools page section `id="exports"` became `window.exports`, and core's hoverintent-js (admin bar menus) failed with "module is not defined". It is now `id="ext-sia-exports"`, and the scheduled report email link follows.
  - Test fix: `DemoSeederTest::tear_down()` removed the site's own demo data when the test found it already there. It now removes only what it seeded. On this site the existing demo store (products 7310–7317) was deleted by the full run; the owner chose to leave it gone.
  - Tests (each fails without its fix): `HistoryRebuildTest::test_sale_while_plugin_was_off`, `CountsTest::test_cycle_plan_classifies_and_creates_counts` (cancel, then `maybeSchedule()`), `RetentionPrivacyTest::test_retention_keeps_reports` (stock before the first month), `ExportsTest::test_period_export_lines_add_up_to_totals`, `AdminPagesTest::test_page_renders` (no `id="exports|module|define|require"` on any page). PHP lint, PHPCS 0, PHPStan 0. FR and UR translations for the new note.
- 2026-12-29 — **B10–B18 from the QA run** (owner: "B10 se B18 bhi fix karo"; B16 decision: "Original person").
  - B10: settings took any value silently. `WooSettingsTab::validate()` now checks fields marked `'validate' => 'time'` (HH:MM, 24-hour; "7:30" is saved as "07:30") and `'validate' => 'emails'`, and number min/max. A bad or empty time keeps the saved value, bad addresses are dropped, a number moved to its limit is saved at the limit; each case shows a WooCommerce settings error naming the field.
  - B11: `Correction::record()` refuses a correction with no quantity change, no reason and no note (`ext_sia_correction_empty`, REST 400).
  - B12: source keys are shown as words (`Labels::source()`: Bulk edit, Quick edit, Checkout (blocks), WordPress admin, Order notes (recorded later)…) on the ledger, product history, order box, ledger filter, exports and price history; free text (count names, CLI commands, file names) is shown as it is. The price history export holds prices as numbers and sale dates as Y-m-d.
  - B13: plural forms for the database check notice and the rebuild "Done" text; before the first batch the rebuild says "Starting in the background: N orders to read"; "Create a count now" shows "Count #N was created…"; products already in an open count are no longer counted as due in the cycle plan table, so it matches the button.
  - B14: not changed. `777.000000` is written by WooCommerce's own `wc_update_product_stock( …, 'set' )` (VERIFY-NOTES §5.22).
  - B15: a plugin that takes an order's stock again is named. If it runs WooCommerce's reduction again for an order that already has sale lines, those lines keep type `sale` (so the double reduction check still finds them) with the plugin's folder as source; if it changes stock itself during an order's run, the line is type `plugin` with the order kept. `PluginResolver::sourceLabel()` names a plugin folder on any line.
  - B16 (owner's decision): an undo counts for the staff member whose change it reverses. New ledger filters `staff` / `no_staff` (`LedgerQuery::staffSql()`: an undo line takes the user of its `corrects_id` line); the shrinkage "By staff member" group, the report's staff filter and its drill-down links use it, so the figures still equal their ledger views. The ledger page shows a chip for it.
  - B17: the server-side refusal message was shown (WooCommerce moves it above the form after load; the QA script read too early); it now starts "The product was not saved.". The quick edit layout fault came from `css/admin.css`, which still used the old `sia-` class prefix, so none of its rules applied; now `ext-sia-`.
  - B18: the ledger "Reason and note" column was 0 px wide at every screen size (the other columns' percentage widths did not include cell padding). Cells use `box-sizing: border-box` and the widths were reduced; the column is 211 / 139 / 111 px at 1280 / 1024 / 800. Headers no longer break inside words.
  - Tests: `InstallerTest::test_settings_save_reports_bad_values`, `LedgerUiTest::test_empty_correction_is_refused`, `LedgerUiTest::test_source_labels`, `StockCaptureTest::test_plugin_reducing_during_an_order_is_named`, `StockCaptureTest::test_repeated_order_reduction_names_the_plugin`, `ShrinkageTest::test_undo_counts_for_the_person_who_made_the_change`, `AdminPagesTest::test_rebuild_status_text`, and new assertions in `CountsTest`, `ExportsTest`, `ReasonsTest`. FR and UR translations for the 30 new strings.
  - Test fix: `HistoryRebuildTest::tear_down()` deleted every rebuilt line on the site, so the full run removed the site's B5 `order_gap` line (product 8214 then failed `wp ext-sia verify`). The test now saves the site's rebuilt lines in `set_up()` and puts them back. The lost line was written again by the database check (line 25540).
  - Full suite: 204 tests, 2931 assertions, 0 failures (7 skipped: Multi Locations / Subscriptions off, and `test_scheduled_reports`, which needs a site without stock counters; the QA run's temporary counter user was there). PHP lint, PHPCS 0, PHPStan 0, `npm run build` OK. Browser: B10 notices, B12 labels, B16 links, B17 quick edit, B18 widths checked.
