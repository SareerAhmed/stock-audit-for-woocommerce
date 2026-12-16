# Testing progress — Stock Audit for WooCommerce

> Read this first after a restart. Continue from the first phase that is not "done".
> The plan is the owner's 9-phase testing task (2026-12-16). Details and numbers go
> to `docs/TESTING-NOTES.md`; security findings to `docs/SECURITY-AUDIT.md`.

## Where the tests run

The owner's laptop site (XAMPP) is not reachable from the cloud session that runs
this plan, so it uses its own throwaway site:

- WordPress 7.2 (from the official `wordpress` Docker image; wordpress.org downloads
  are blocked here), WooCommerce 11.3.2 (GitHub release zip), PHP 8.3 CLI.
- MariaDB 10.11 in Docker, database `ext_sia_test` used only for tests (never a real
  site's database). `WP_HTTP_BLOCK_EXTERNAL` on.
- The plugin folder is a symlink into that site; tests run with
  `WP_LOAD_PATH=/path/to/wp/wp-load.php vendor/bin/phpunit`
  (`EXT_SIA_TEST_HPOS=on|off` forces the order storage).
- Not available here: WooCommerce Multi Locations Inventory and WooCommerce
  Subscriptions (paid plugins), so the 6 tests that need them skip themselves.
- Composer: github.com zip downloads are blocked, so packages were installed with
  `--prefer-source` (git clones) and PHPStan's zip built from a shallow clone. No
  change to `composer.json` / `composer.lock`.

## Status

| # | Phase | Status |
|---|---|---|
| 1 | Static analysis | done |
| 2 | Data integrity command (`wp ext-sia verify`) | done |
| 3 | PHPUnit integration tests | done |
| 4 | Security audit | done |
| 5 | E2E tests (Playwright) | done (browser specs written; they need a local run, see below) |
| 6 | Load and concurrency | done (reports faster but still over 2 s, see item 2 below) |
| 7 | Compatibility matrix | done |
| 8 | Production build + QIT | done, except the QIT run (item 3 below) |
| 9 | Final review | done |

## Phase 1 — Static analysis (done, 2026-12-16)

The tooling was already set up on 2026-12-15 (see `docs/TESTING-NOTES.md`); this
phase re-ran everything on the latest code (main + PR #1 barcode labels).

Ran:
- `composer lint`: 0 errors.
- `composer phpcs`: 0 errors, 0 warnings.
- `composer phpstan` (level 6): **1 error**, in the new `Services/Labels/LabelSheet.php`
  (PR #1). Fixed. Now 0.
- `npm run lint:js`: 0 errors, 0 warnings.
- PHPUnit (144 tests) with HPOS on and off: **2 failing tests**, both depending on
  when or where the suite runs, not on plugin code. Fixed in the tests, without
  weakening any assertion. Now 144 pass, 6 skipped (Multi Locations, Subscriptions).

Prefix: the request says `sia_` / `SIA` and `wp sia verify`. The prefix was changed
to `ext_sia_` / `EXT_SIA` on 2026-12-15 on the owner's instruction (CLAUDE.md rule 5),
and the WP-CLI namespace is `wp ext-sia`. Kept that; the integrity command is
`wp ext-sia verify`.

### Bugs found

1. PHPStan: `array_filter( $lines, 'strlen' )` in `LabelSheet::nameLines()`.
2. Test `AnomaliesTest::test_adjustment_rules` failed whenever the suite ran outside
   09:00–18:00 Mon–Fri store time.
3. Test `HistoryRebuildTest::test_rebuild` failed now and then on a site with an
   empty ledger.

### Bugs fixed

| # | File:line | Cause | Fix | Test |
|---|---|---|---|---|
| 1 | `Services/Labels/LabelSheet.php:612` | `strlen` as an `array_filter` callback (wrong type for PHPStan; the same mistake had been fixed elsewhere on 2026-12-15). | Callback that keeps non-empty strings. Searched: no other `'strlen'` callbacks left. | PHPStan; `LabelsTest` |
| 2 | `tests/Integration/AnomaliesTest.php:256` | The test product was created by the signed-in admin at the real time of the run, so its initial stock line was correctly flagged "outside business hours" at night, and the test then expected no flag. Plugin behaviour is right (SPEC 7.8). | The product is created with no signed-in user; the Monday 10:00 and Sunday 03:00 assertions are unchanged. | `test_adjustment_rules` |
| 3 | `tests/Integration/HistoryRebuildTest.php:300` | With an empty ledger, the test's "base" and the rebuild's "start of the live ledger" were both "now", read a few seconds apart. | When the ledger is empty, the test writes one live line on a third product at "base", so both read the same time. Same assertions. | `test_rebuild` |

## Phase 2 — Data integrity command (done, 2026-12-16)

Added `wp ext-sia verify` (`Cli/VerifyCommand.php`) and the check behind it
(`Services/Ledger/IntegrityCheck.php`, read-only). It prints each problem and exits
with code 1 if there is any; `--product=<ids>` limits it, `--format=table|json|csv|count`.

Checks:
1. The last quantity line of every managed product and variation equals its live
   stock. Balances on lines are the product's total stock, also on lines tagged with
   a Multi Locations location (BUILD-PLAN §5.15), so this is per product. Per-location
   balances are not stored anywhere, so they cannot be verified: see "Waiting for
   Sareer" item 1.
2. qty_before + qty_change = qty_after on every line.
3. Each line starts where the previous line of the same product ended (date, then
   id; `setting` lines carry no movement and are skipped).
4. No order item reduced twice: two or more sale lines without a cancel between, or
   more units taken than ordered (order item read with the HPOS-safe
   `WC_Order_Factory::get_order_item`). Rebuilt history lines are left out.
5. Applied adjustments and counts: per product, the changes recorded on their lines
   equal the ledger lines that point to them; an applied line with no ledger line;
   held, rejected, unapplied or cancelled ones wrote no ledger lines.
6. Undone ones: the reverse lines equal minus what was applied, each undo line points
   to the line it reverses, every applied line was undone, and an undo was skipped
   only for a deleted or no-longer-tracked product.
7. Orphans (store-wide): count lines and scans of missing counts, scans of missing
   lines, adjustment lines of missing adjustments, unknown reason / event / corrected
   line on ledger lines, count and adjustment lines pointing to missing ledger lines,
   unknown reasons on count lines and adjustments.

Lines removed by retention are not reported: a reference below the oldest ledger
line left counts as trimmed.

For phase 3, `tests/Support/VerifiesLedger.php` adds `assertLedgerAddsUp( $products )`
to any test (checks 1–6 for the test's products and the counts/adjustments that
include them).

Ran:
- New `tests/Integration/IntegrityCheckTest.php` (11 tests): clean history (adjustment
  + undo, count + undo, order + refund) has no problems; each check finds a planted
  problem; trimmed lines are not reported.
- On the demo data (`wp ext-sia demo`): clean, exit 0. After planting a direct
  `_stock` change and a broken line with SQL: both listed, exit 1. Demo removed after.
- `composer lint`, `composer phpcs`, `composer phpstan`, `npm run lint:js`: clean.
- PHPUnit with HPOS on and off: 156 tests, 2183 assertions, all pass, 6 skipped
  (Multi Locations, Subscriptions not installed).
- `wp ext-sia verify` on the test site after the suite: clean, exit 0.

### Bugs found

4. The direct database check compared live stock with the newest line that has no
   location, and skipped products whose lines all have a location.
5. With Multi Locations, stock as of a date, period opening/closing and the retention
   summaries add up the product total once per location (needs a decision: "Waiting
   for Sareer" item 1).

### Bugs fixed

| # | File:line | Cause | Fix | Test |
|---|---|---|---|---|
| 4 | `Services/Anomalies/DirectDbCheck.php:104` | It looked up the key `product|0` in `StockAsOf::edgeLines()`, which keeps one newest line per product **and location**. With Multi Locations, a product whose newest line has a location was compared with an older line without one, so every check wrote a false `direct_db` line (it doubled the sale in reports); and a product with only location lines was never checked. | New `StockAsOf::lastLines( $ids )`: each product's newest line whatever its location (balances are totals). The check uses it. Searched the codebase: the integrity check uses the same helper; the other per-location balance uses are item 5 below (waiting). | `AnomaliesTest::test_direct_database_check_with_location_lines` (failed before the fix) |

## Phase 3 — PHPUnit integration tests (done, 2026-12-16)

The suite runs on a throw-away WordPress test site, never a store's database, with
HPOS on and off. The table of SPEC 7 acceptance criteria and edge cases against
their tests is in `docs/TESTING-NOTES.md` (phase 3 section).

Done:
- Every test class now runs the `wp ext-sia verify` checks after each test
  (`VerifiesLedger::assert_post_conditions`). The first run failed 20 tests: 3 were
  the history-rebuild test's own anchor product (made with stock 0, so its synthetic
  0→1 line did not match; now made with stock 1), and 17 are tests that write
  made-up ledger lines on purpose to test reports, exports and the checks
  themselves. Those opt out with a written reason each.
- New `tests/Integration/EdgeCasesTest.php` (8 tests): decimal stock, backorders and
  negative stock, stock not tracked, guest checkout, same product twice in one order,
  change of zero, deleted product, bundles (with a stand-in for the Product Bundles
  lookup, `tests/fixtures/product-bundles-stand-in.php`).
- Every SPEC 7 acceptance bullet already had a test from the build; the mapping was
  checked one by one. Camera scanning can only be tested in a browser (phase 5).

Ran:
- `composer lint`, `composer phpcs`, `composer phpstan`, `npm run lint:js`: clean.
- PHPUnit, HPOS on: 164 tests, 2322 assertions, 6 skipped, 0 failures. HPOS off: the
  same. Skipped: Multi Locations (5) and Subscriptions (1), not installed.
- Slow group with 1,050 products (`EXT_SIA_BATCH_TEST_SIZE=1050`): pass, 3 min 12 s.
- `wp ext-sia verify` on the test site after the suite: clean, exit 0.

Not tested here: Composite Products and Subscriptions (paid plugins, not installed);
camera scanning (phase 5).

### Bugs found

None new in this phase. The edge cases all behaved as SPEC describes.

### Bugs fixed

None (the only failures were test fixtures, described above).

## Phase 4 — Security audit (done, 2026-12-16)

Full report: `docs/SECURITY-AUDIT.md`. Tests: `tests/Integration/SecurityTest.php`.

Done:
- Probed all 65 REST method + route pairs as a visitor and as a Stock Counter on the
  test site (scripts kept outside the repo). Every route has a capability check;
  visitors get 401 everywhere; counters get 403 outside the count screen's routes.
  Every argument has a type or sanitize callback.
- Read every `admin_post_` handler (nonce + capability), every query and every
  `phpcs:ignore` (each has its reason), the ORDER BY paths (whitelisted), the JS for
  unsafe HTML, the PDF engine settings, CSV/XLSX formula handling, the alert
  webhooks and `uninstall.php`. No file uploads, `eval`, obfuscation or calls home.
- New `SecurityTest` (6 tests): every route's permission against the counter
  whitelist and as a visitor; admin screens refused to counters; counts a counter
  cannot see cannot be changed; count-only users cannot read stock through their
  own count; webhooks and Slack refuse internal addresses; CSV formula cells.
- Two medium findings fixed (bugs 6 and 7). No critical or high findings. Four low
  ones listed in the report and left as they are (L1–L4).

Ran:
- `composer lint`, `composer phpcs`, `composer phpstan`: clean.
- PHPUnit, HPOS on: 170 tests, 2623 assertions, 6 skipped, 0 failures. HPOS off: the
  same.
- `wp ext-sia verify`: clean, exit 0.

### Bugs found

| # | Where | What |
|---|---|---|
| 6 | `Controllers/Rest/CountsController.php:596` (open, pause, resume, finish) | A Stock Counter could open, pause, resume or finish a count they cannot see (another person's draft, or a count assigned to others) through `POST /counts/{id}/{action}`. Medium. |
| 7 | `Controllers/Rest/CountsController.php:497` | A user who may only count could create a count that is not blind and read live stock from its lines, which blind mode and the product search hide from them. Medium. |

### Bugs fixed

| # | Where | Cause | Fix | Test |
|---|---|---|---|---|
| 6 | `Controllers/Rest/CountsController.php:596` and the next three actions | The actions called `CountSession::open/pause/resume/finish()` without the `visible()` check that every other count route makes. | Each action calls `visible()` first and answers 404 like the read route. Searched: nothing else calls these service methods for a user. | `SecurityTest::test_counter_cannot_change_counts_they_cannot_see` (failed before the fix) |
| 7 | `Controllers/Rest/CountsController.php:497` | `createItem()` took the request's `blind` flag as sent from any user allowed to create counts. | Counts created over REST by a user who may not see stock (`ProductsController::maySeeStock()`) are always blind; managers still choose. BUILD-PLAN blind-mode line updated. Searched: the other places that show stock (`CountSession::counterLine()`, the count sheet) only do so for counts that are not blind. | `SecurityTest::test_counter_cannot_read_stock_through_own_count` (failed before the fix) |

## Phase 5 — E2E tests (Playwright) (done, 2026-12-16)

New: `playwright.config.js`, `tests/e2e/` and `npm run test:e2e` (BUILD-PLAN N15).
Dev only: `.distignore` keeps all of it out of the zip; `.gitignore` keeps the saved
login and the reports out of git.

Written (21 tests in 12 files):
- **`api` project, needs no browser (10 tests).** The 8 reviewer flows of SPEC
  section 10 through the same REST calls the screens make, plus block checkout (Store
  API) and classic checkout (the `[woocommerce_checkout]` form posted to
  `?wc-ajax=checkout`). Each checkout buys 3 products (qty 1, 2, 3) and checks the
  stock, exactly one `sale` ledger line per item with the right quantity, and that the
  order screen's "Stock movements" box shows one row per item.
  - Flow 4 (blind count) runs as a real Stock Counter user made for the test, and
    checks that no `stock_quantity`, `expected_at_count` or `difference` reaches them.
  - Flow 7 checks the shrinkage report against the ledger filtered by the report's own
    link. Flow 8 checks the period report's identity (closing = opening + the 8
    buckets + not explained) for the totals and every row, and downloads CSV, Excel
    and PDF exports and checks each file's signature.
- **`chromium` project (10 tests).** The same flows and both checkouts through the
  screens, written from the React screens' labels.
- **`mobile` project (1 test).** The count screen at 390x844: scan box and choices on
  screen without scrolling sideways, WordPress menu and admin bar hidden, tally and
  quantity entry, buttons at least 24px.
- **Failure on PHP notices and console errors.** Every browser test fails on a console
  error, an uncaught page error or a PHP notice printed in a page. Every test fails on
  a new PHP Notice/Warning/Deprecated/Fatal line in `debug.log` when
  `EXT_SIA_E2E_DEBUG_LOG` points to it. The one exception, written next to it: the
  "unexpected error" warnings WordPress logs when it cannot reach wordpress.org for
  updates, which happen on any offline site.

Ran:
- `npx playwright test --project=api` with `EXT_SIA_E2E_DEBUG_LOG` set: **10 passed**,
  no PHP notices logged. No test users left behind; cash on delivery set back off.
- The debug.log filter checked against a sample log: it catches Notice and Deprecated
  lines and skips only the offline update warning.
- `npm run lint:js`: clean (the E2E files follow the plugin's ESLint rules).
- `composer lint`, `composer phpcs`, `composer phpstan`: clean. PHPUnit, HPOS on and
  off: 170 tests, 0 failures, 6 skipped (all 6 need Multi Locations or Subscriptions,
  which are paid plugins not installed here). `wp ext-sia verify`: clean
  (41 products, 80 lines, 12 order items, 22 counts and adjustments), exit 0.

Could not run here:
- **The `chromium` and `mobile` projects (11 tests).** This test machine blocks
  browser downloads, and `npx playwright install chromium` was refused, so there is no
  browser to drive. I did not work around that. Also tried on 2026-12-16 after you
  asked whether this could run here: no browser is installed anywhere on the machine,
  and Ubuntu's `chromium-browser` and `firefox` packages are only stubs for snap,
  which cannot run in this container. To run them on your machine:
  `npx playwright install chromium`, then
  `WP_BASE_URL=http://localhost/wordpress EXT_SIA_E2E_DEBUG_LOG=/path/to/wp-content/debug.log npm run test:e2e`
  (`WP_USERNAME` and `WP_PASSWORD` default to admin/admin). These specs have never
  run, so a first failure may be a wrong selector in the test rather than a plugin
  bug.

Found along the way, not a bug: a product deleted outright shows its last stock as
"Not explained" in the period report. The report's class docblock describes this on
purpose (a deleted product has no closing stock to read).

Test made stronger: `IntegrityCheckTest::test_trimmed_lines_are_not_orphans` skipped
itself whenever the site already held older ledger lines (after the E2E run it
skipped every time, so the suite showed 7 skipped instead of 6). It now hides the older
lines inside a database transaction and rolls them back, so it always runs. Checked
that it fails when the "trimmed by retention" rule in `IntegrityCheck::isTrimmed()` is
broken on purpose, and that the site's 80 ledger lines are all still there afterwards.

### Bugs found

None. Three first-run failures were wrong assumptions in the new tests, fixed in the
tests: a manager does see stock in a blind count (only counters must not), a line to
recount has `status: "recount"`, and the period report's `moved` is a gross figure, not
the change in stock.

### Bugs fixed

None in phase 5.

## Phase 6 — Load and concurrency (done, 2026-12-16)

New, dev only: `wp ext-sia dev seed` (`Cli/Dev/SeedCommand.php`, `Cli/Dev/LoadSeeder.php`,
BUILD-PLAN N16). It registers only when `WP_ENVIRONMENT_TYPE` is `local` or
`development`, and `.distignore` keeps `Cli/Dev` out of the zip. Seeded with
`wp ext-sia dev seed --products=50000 --lines=2000000 --yes`: 50,000 products (SKU
`SEED-…`, meta `_ext_sia_seed`, 10 "Load test" categories) and 2,000,000 ledger lines over
24 months (about 1.37M sales). Ledger table: 271 MB data, 549 MB indexes. The site's
database was dumped before seeding and restored afterwards, so the seed is gone again.

Database: MariaDB 10.11, 4 CPUs. Timings are taken with the default 128 MB InnoDB buffer
pool (smaller than the ledger's indexes, so the worst case) and again with a 1 GB pool (a
normal shop host). Each figure is one run; where several are given they are repeat runs.

| Request (2M lines) | Before, 128 MB | After, 128 MB | After, 1 GB |
|---|---|---|---|
| Ledger, no filter (first page) | 46 / 34 / 28 ms | 49 / 48 / 40 ms | 50 / 32 / 35 ms |
| Ledger: reason Damaged + user + last 90 days | 114 ms | 65 / 47 / 48 ms | 55 ms |
| Totals for that filter | 1,706 ms | 209 / 207 / 220 ms | 15 ms |
| Ledger: type sale + category + last 30 days | 273 ms | 288 / 113 / 127 ms | 94 ms |
| Totals for that filter | 2,020 ms | 2,471 / 2,753 / 2,181 ms | 210 / 185 ms |
| Ledger: busiest product + manual + 1 year | 20 ms | 14 ms | 11 ms |
| Ledger: shrinkage + source admin + 12 months | 86 ms | 94 / 73 ms | 60 ms |
| Totals for that filter | 1,905 ms | 3,856 / 3,329 / 3,308 ms | 267 / 253 ms |
| Filter options (cached after the first call) | 1,763 ms, then 5 ms | 7 ms | 606 ms, then 3 ms |
| Shrinkage report, 12 months | **131,832 ms** | 11,322 / 10,347 / 11,620 ms | 3,400–3,700 ms |
| Period report, 1 year | **77,499 ms** | 12,272 / 12,263 / 12,636 ms | 7,432 ms |
| Valuation, today | **74,379 ms** | 3,002 / 3,189 / 3,198 ms | 2,843 ms |
| Valuation, 6 months ago | 7,100 ms | 7,149 / 6,743 / 6,623 ms | 3,208 ms |

Result against the 2 s goal: every ledger page with 3 filters is under 2 s (all under
300 ms). The totals row under the list is under 2 s on a 1 GB pool; on a 128 MB pool two
filters take 2.2–3.9 s. The reports are 10–20 times faster but still above 2 s (see
"Still slow" below).

Checkout: a 10-line order set to processing on the seeded store, 5 runs. Every run wrote
exactly 10 `sale` lines and made exactly 10 writes to the plugin's tables (one INSERT per
line, nothing else). The plugin's queries took 7.6–12 ms of a 262–420 ms status change.

Two counters scanning at once: `CountsTest::test_two_counters_at_once_never_lose_or_double_a_scan`
(two PHP processes, 40 scans each, every scan sent twice like an offline retry) run 100
times in a row on the seeded store: **100 passed**, no scan lost or doubled.

Two shoppers buying the last unit: a new product with stock 1, two Store API carts, and
both checkouts posted at the same moment to a 4-worker PHP server, 21 times. Every time
one checkout got the order (200) and the other was refused with "Not enough units" (403);
stock ended at 0 with exactly one `sale` line (plus the `stock_status` instock →
outofstock setting line) and the ledger sum equal to the stock. `wp ext-sia verify`
afterwards: "The ledger adds up: 50064 products, 2000345 lines, 1424032 order items, 22
counts and adjustments checked." (26 s.)

EXPLAIN: each ledger filter has an index that leads with it (`product_created`,
`parent_created`, `reason_created`, `user_created`, `location_created`, `type_created`,
`order_id`, `event_id`, `corrects_id`, `created_at`). List pages walk the primary key
backwards and stop at the page size; a single product uses `product_created`; an order
uses `order_id`. No index was added or removed. One finding: on a 128 MB pool the
"shrinkage + source admin" totals got slower after bug 9's fix (1.9 s → 3.3 s), because
the optimizer now picks `reason_created` and its 86,000 row lookups miss the small pool.
The same query takes 1.2 s if that index is ignored, but 28–30 s if `created_at` is forced
instead, so an index hint would be a bet on one data shape. I left the optimizer's choice;
with a 1 GB pool the query takes 0.25 s.

Still slow (not fixed, needs your decision, see "Waiting for Sareer" item 2): at 1 GB the
period report spends 2.2 s finding the opening stock, 2.0 s reading closing stock and 2.0 s
summing movements, and the shrinkage report 3.4–3.7 s summing 12 months. All are single
grouped scans over a year of lines now. Going under 2 s needs pre-computed monthly totals.

Ran after the fixes (on the site's own data, restored after the load runs):
`composer lint`, `composer phpcs`, `composer phpstan`: clean. PHPUnit, HPOS on and off:
174 tests (4 new), 0 failures, 6 skipped (the same 6 that need paid plugins).
`wp ext-sia verify`: clean (41 products, 80 lines, 12 order items, 22 counts and
adjustments), exit 0.

### Bugs found

Three, all fixed (8–10).

### Bugs fixed

| # | Where | Cause | Fix | Test |
|---|---|---|---|---|
| 8 | `Services/Reports/StockAsOf.php:367`, now `Services/Cost/CostResolver.php:106` | Valuation "today" and the period report's closing stock loaded every product with `wc_get_product()` to read its price and cost: 50,000 product loads, 74 s. | `CostResolver::currentValues()` reads `_price`, the cost meta and the parents' cost for 1,000 products per query and applies the same rules as `unitCost()` (COGS on or off, additive variations, parent fallback). If a site filters the cost (`ext_sia_unit_cost`) or WooCommerce's COGS loading, it still loads each product so the filters apply. Searched: Valuation and Period details already load only the rows on the page; `CountBuilder` and `CyclePlanner` load only a chosen list. | `PriceCostTest::test_bulk_current_values_match_each_product`, `PriceCostTest::test_current_values_are_read_in_bulk` (87 queries for 40 products before; failed) |
| 9 | `Services/Ledger/LedgerQuery.php:315`, `:368`–`:434`; `Services/Reports/ShrinkageReport.php:101` | The reason filter wrapped every line in a subquery looking for a later reason correction, so MariaDB could not use the reason index and ran the subquery for each of 2M lines. The shrinkage report ran 33 such scans (totals, previous period, each grouping, each month). | Corrections are few, so they are read once (`correctedReasons()`) and the filter becomes `reason_id IN (…)` with the corrected line ids added or removed (`reasonInSql()`); the report reads the ledger in 4 grouped passes. Searched: no other query uses the correlated reason subquery. | `ShrinkageTest::test_report_reads_the_ledger_in_few_passes` (33 queries before; failed) |
| 10 | `Services/Reports/ShrinkageReport.php:270` | The "by product" group looked up a name, SKU and link for every product with a loss (32,540 on the seed, about 97,000 queries) before keeping the top 10. | Sort and cut to the top rows first, then look up only those. Searched: Valuation and Period pages already cut before looking up. | `ShrinkageTest::test_groups_label_only_the_rows_shown` (320 lookups for 40 rows before, 40 for 5; failed) |

## Phase 7 — Compatibility (done, 2026-12-16)

Every row ran the whole PHPUnit suite: 176 tests (2 new in this phase), 0 failures,
the same 6 skipped (they need paid plugins). The rows marked "rerun" were run again
after the last fix of this phase.

| Run | WordPress / WooCommerce | PHP | Order storage | Result |
|---|---|---|---|---|
| Main site | 7.2 / 11.3.2 | 8.3 | HPOS | pass (rerun) |
| Main site | 7.2 / 11.3.2 | 8.3 | posts table | pass (rerun) |
| Main site | 7.2 / 11.3.2 | 8.3 | HPOS + compatibility mode (sync on) | pass (rerun) |
| Main site | 7.2 / 11.3.2 | 8.3 | posts table + compatibility mode | pass (rerun) |
| Main site | 7.2 / 11.3.2 | 7.4 (Docker `wordpress:cli-php7.4`) | HPOS, posts table | pass (rerun) |
| Main site | 7.2 / 11.3.2 | 8.1 (Docker `wordpress:cli-php8.1`) | HPOS, posts table | pass (rerun) |
| Previous versions | 7.1.5 / 11.2.1 | 8.3 | HPOS, posts table | pass (rerun) |
| Multisite (subdirectory, 3 sites, network-active) | 7.2 / 11.3.2 | 8.3 | HPOS | pass (rerun) |

- `EXT_SIA_TEST_HPOS` now also takes `on-sync` and `off-sync` (compatibility mode);
  `tests/bootstrap.php` prints the storage in use. TESTING-NOTES updated.
- Previous WordPress: wordpress.org is blocked here, so 7.1.5 came from the official
  WordPress git mirror on GitHub (tag 7.1.5); WooCommerce 11.2.1 from its GitHub
  release zip.
- Block and classic checkout: the Playwright `api` project (block checkout through the
  Store API, classic checkout through the checkout form, and the 8 reviewer flows)
  passed 10 of 10 on both version pairs. The browser projects still need a local run
  (see phase 5).
- Multisite by hand: network activation made 13 tables on each site, including a site
  created after activation; the Stock Counter role exists on each site; a stock change
  on one site wrote ledger lines only to that site's table; `wp ext-sia verify` passes
  per site.
- Plugin Check 2.2.0 (from GitHub) on the release zip, installed on the 7.1.5 site:
  - 1 ERROR, fixed: "Tested up to" must be only in readme.txt (BUILD-PLAN N18).
  - 11 warnings (`DirectQuery` / `NoCaching`) on 7 write queries, fixed: the existing
    notes were on the closing line of multi-line calls, or left out `NoCaching` on
    inserts. Moved and completed, with the reason kept.
  - Rerun: 0 errors, 141 warnings, all `PluginCheck.Security.DirectDB.UnescapedDBParameter`.
    Every one was read: the variable is a table name (`$wpdb->prefix` plus a class
    constant, through `Model::tableName()`), an SQL string built from those and from
    fragments already passed through `$wpdb->prepare()`, a list of ids cast to integers,
    or a fixed keyword (`MIN`/`MAX`, a column name). None comes from a request. Not
    changed: the sniff flags any variable in a query, and each line already carries a
    phpcs note with its reason. Moving table names to `%i` placeholders (possible since
    WordPress 6.2) would silence it, at the cost of touching 141 queries; left as a
    possible later clean-up.
- Fact noted: right after WooCommerce's first activation, the next WP-CLI
  `plugin activate` can exit 0 without activating anything (WooCommerce's setup
  redirect). Running it again works. Not a plugin bug.

### Bugs found

Three, all fixed (11–13). The test changes below were in the tests, not the plugin.

### Bugs fixed

| # | Where | Cause | Fix | Test |
|---|---|---|---|---|
| 11 | `Core/Uninstaller.php:104` (`removeExportFiles()`) | `glob()` with `GLOB_BRACE`, a flag that does not exist on Alpine Linux or Solaris: uninstall stopped with a fatal error there. The pattern also skipped files whose names start with `,` or `!`. | `scandir()` and delete every file in the export folder. Searched: no other `GLOB_BRACE`; `bin/patch-vendor.php` uses a plain `glob()`. | `InstallerTest::test_uninstall_removes_everything_when_chosen` now also writes a hidden file and names starting with `,` and `!` (failed before) |
| 12 | `Services/History/HistoryRebuilder.php:89`, `:167`, `:184` | Deactivation (`ext_sia_deactivate()`, main file line 86) removes every waiting `ext_sia` step. A history rebuild that was running kept the status "running" with nothing left to carry it on, so after reactivation it refused to start again ("already running"), for good. | New `isStalled()`: running or balancing with no step waiting. `start()` allows a stalled rebuild to start again, and reactivation queues it to restart on the next admin page. | `HistoryRebuildTest::test_rebuild_cut_short_by_deactivation_can_run_again` (failed before) |
| 13 | `Core/Installer.php:39`, `:119`, `:127`, `:137`; `Plugin.php:73`; `Services/Counts/CountApplier.php:98`; `Services/Adjustments/AdjustmentService.php:851` | Same cause as 12: a count being applied or a bulk adjustment being applied or undone stayed "applying"/"undoing" after deactivation, with no step left to finish it. | Activation sets `ext_sia_resume_jobs`; on the next admin page `Installer::resumeJobs()` queues again every count and adjustment left half done (`resumeStalled()`). Each batch skips the lines already done, so nothing is applied twice. Searched: exports and scheduled reports start fresh and have no half-done state. | `InstallerTest::test_jobs_cut_short_by_deactivation_resume_after_reactivation` (failed before) |

Test fixes (plugin unchanged): `SecurityTest::test_counter_cannot_read_stock_through_own_count`
looked for the text "17" in the whole answer and failed when a product id contained
17; it now checks that no stock field is sent and that no value equals 17, which is
stricter (checked by planting a leak). `HistoryRebuildTest` now sets aside the site's
own pending rebuild (multisite activation queues one) and puts it back afterwards.
`tests/fixtures/count-scan-worker.php` keeps the caller's `HTTP_HOST`, so the
concurrency test works on a network.

## Phase 8 — Production build + QIT (done, except the QIT run: item 3 below)

- `composer zip` (new `bin/build-zip.php`, BUILD-PLAN N17) after `npm run build`:
  `dist/stock-audit-for-woocommerce.zip`, 510 files, about 4.7 MB. It follows
  `.distignore`: no tests, docs, sources, `node_modules`, `Cli/Dev` or dev config.
  `dist/` is git-ignored.
- Life cycle on a fresh site (WordPress 7.2, WooCommerce 11.3.2, PHP 8.3, `WP_DEBUG`
  and `WP_DEBUG_LOG` on, environment `production`), with a shell script kept outside the repo:
  1. install from the zip, activate: 13 tables, Stock Counter role, admin caps, ledger
     lines for a product stock change, `wp ext-sia verify` clean. Logged in as admin,
     every plugin page, the settings tab, WooCommerce status and the product screens
     answer 200 with no PHP notice in the page.
  2. deactivate: tables and data kept, 0 waiting `ext_sia` steps.
  3. uninstall with the default setting: plugin folder gone, tables, settings and role
     kept, product stock unchanged.
  4. install again over the kept data: the ledger is still there and adds up.
  5. tick "Remove all data on uninstall", uninstall: 0 tables, 0 options, 0 meta,
     role and caps gone, product stock unchanged.
  `debug.log`: 0 lines from the plugin. The only entries are WordPress's own
  "could not reach WordPress.org" warnings (no internet here) and one core notice
  about temporary backups (no filesystem access here).
- Same on a fresh network (3 sites): network activation set up every
  site; uninstall with "Remove all data" ticked only on the second site removed that
  site's data and kept the other two; after installing again and ticking it on every
  site, uninstall left nothing on any site. Products kept on every site. `debug.log`:
  0 lines from the plugin.
- QIT CLI added as a dev dependency (`woocommerce/qit-cli` 1.4.0; only that package
  added to the lock file). Its servers (qit.woo.com) are blocked from here, and a run
  needs your WooCommerce.com vendor account: item 3 below.
- `composer audit` reports one low advisory in `league/flysystem`, pulled in only by
  the dev tool Strauss (used to prefix dompdf). Nothing of it ships in the zip.

### Bugs found

None in this phase.

## Phase 9 — Final review (done, 2026-12-16)

The feature table is in `docs/FINAL-REVIEW.md`: every SPEC section 7 feature with its
status, main file and the test or run that checks it, plus the sweeps below.

What was run:

- Sweeps for TODO/FIXME, strings that cannot be translated, dead code and functions
  with no test (a name scan, because pcov and Xdebug cannot be downloaded here).
- `npm run makepot` and a compare with the shipped `.pot`.
- After the fixes: the whole matrix again (PHP 8.3 with HPOS on, off, on-sync and
  off-sync; PHP 7.4 and 8.1 on and off; WordPress 7.1 / WooCommerce 11.2 on and off;
  multisite on): **178 tests, 0 failures, 6 skipped** (paid plugins) on every run.
  `composer lint`, `composer phpcs`, `composer phpstan`, `npm run lint:js` clean;
  `wp ext-sia verify`: the ledger adds up. Release zip rebuilt: 510 files, no tests,
  docs or dev commands in it.

Results:

- TODO/FIXME: none in the plugin's own code (only in the bundled PDF libraries under
  `assets/vendor/`).
- Translations: the `.pot` was 39 strings short (939, now 978). Regenerated; fr_FR and
  ur merged with their 486 translations kept; `.mo` and script JSON rebuilt.
  `package.json`: `makepot` also skips `bin`, `docs`, `dist` and `Cli/Dev`; `makejson`
  falls back when WP-CLI has no `--no-purge`.
- Dead code: `PluginResolver::nameFor()` was never called, which was a missing feature
  (bug 14). Everything else that looked unused is called by name or is a reference
  plugin helper kept on purpose.
- No test at all: the demo store (`wp ext-sia demo`). Test added
  (`DemoSeederTest::test_seed_then_remove`); it passed first time, no bug.
  The `counts/{id}/schedule` REST route is called only by the browser specs; the
  scheduling behind it has its own test.

### Bugs found

14. Ledger lines written by other plugins showed the plugin's folder name, not its name.

### Bugs fixed

14. **Other plugins shown by folder name instead of plugin name** (SPEC 7.1 "other
    plugins, identified by plugin name").
    - Cause: the ledger stores the plugin's folder slug as the source (right, it is
      stable), and `PluginResolver::nameFor()` was written to turn it into the name
      from the plugin header, but nothing called it. The ledger page, the filter list,
      the product history panel, exports and the sync-overwrite flag all showed the
      slug.
    - Fix: `Services/Ledger/PluginResolver.php:111` `sourceLabel()`;
      `Services/Ledger/LedgerQuery.php:565` adds `source_label` to every row and `:516`
      / `:521` adds `source_labels` to the filter options; `Services/Export/ExportBuilder.php:569`
      exports the name; `view/adminhtml/web/src/admin/components/LedgerTable.js:135`,
      `FilterBar.js:47` and `view/adminhtml/templates/product/ledger-rows.php:53` show
      it; `Services/Anomalies/Rules/SyncOverwrite.php:77` names the plugin in the flag.
      The stored source stays the slug, so filters and saved views keep working.
    - Test: `StockCaptureTest::test_third_party_plugin_is_shown_by_name` (a temporary
      plugin with a header name; failed before the fix, passes now).
    - Same mistake elsewhere: the price history rows have no source type, so they are
      not affected; no other place shows a plugin source.

## Waiting for Sareer

1. **Stock per location (Multi Locations): reports add the product total once per
   location.** (Found in phase 2, 2026-12-16.)
   - What happens: since M14, a ledger line tagged with a location keeps the
     product's **total** stock in qty_before/qty_after (BUILD-PLAN §5.15, "chained
     balances"). But stock as of a date (`StockAsOf::at()`, used by valuation and the
     period report's opening/closing) and the retention summaries take the newest
     line per product **and location** and add them up.
   - Reproduced here without the paid plugin, by writing the lines the integration
     writes: receipt 6 at location 1 (0→6), receipt 4 at location 2 (6→10), sale 5 at
     location 1 (10→5). Real stock 5; stock as of that time reports 5 + 10 = **15**.
   - Why I stopped: SPEC asks for stock and stock value on any date "by location"
     (SPEC lines 126, 308) and "per location ledgers" (161). The ledger has no
     per-location balance, so a correct per-location figure needs a design choice:
     - **A (I suggest this):** add two columns to the ledger, location balance before
       and after, filled by the Multi Locations integration from the per-location
       stock it already reads around each write. Totals stay as they are; reports use
       the location balance when grouping by location. Needs a DB migration
       (dbDelta) and a re-test on your site with Multi Locations active.
     - **B:** report stock as of a date per product only (total) when locations are
       in use, and keep "by location" for movements (sales, losses), not balances.
       Smaller, but drops the "by location" stock value that SPEC lists.
   - Until you decide: totals are right for stores without Multi Locations (all
     tests pass). The direct database check no longer misreads location lines
     (bug 4, fixed).

2. **Reports on very large stores: pre-computed monthly totals?** (Found in phase 6,
   2026-12-16.)
   - What happens: with 2 million ledger lines, after the phase 6 fixes, the 12-month
     shrinkage report takes about 3.5 s and the 1-year period report about 7.4 s on a
     1 GB database buffer (11 s and 12 s on a 128 MB buffer). Ledger pages are all
     under 0.3 s.
   - Why I stopped: the remaining time is one grouped scan over a year of lines per
     figure. Going under 2 s needs a new table of monthly totals per product (kept up
     to date on every ledger write, with a background job to rebuild it), which is a
     design addition SPEC does not describe.
   - Options: **A (I suggest this):** keep it as it is for 1.0 and note in the docs that
     very large stores should export those reports, which already runs in the
     background (`Services/Export/ExportBuilder.php`).
     **B:** add the monthly totals table in 1.0.

3. **QIT run needs your WooCommerce.com vendor account.** (Phase 8, 2026-12-16.)
   - QIT CLI is installed as a dev dependency, but qit.woo.com is blocked from this
     session and a run needs your vendor login, so I did not run it.
   - On your laptop, in the plugin folder: `composer install`, `npm ci && npm run build`,
     `composer zip`, then `vendor/bin/qit` to sign in with your vendor account. Once
     signed in, `vendor/bin/qit list` shows the test commands (security, PHPStan, API,
     E2E and others); run each on `dist/stock-audit-for-woocommerce.zip`. I couldn't
     see the exact command names here, because the tool lists them only after it
     reaches its servers. Send me any failure and I'll fix it.
