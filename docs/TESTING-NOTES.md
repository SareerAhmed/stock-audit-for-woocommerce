# Testing notes — static analysis

Set up on 2026-12-15. All tools are development dependencies only: their configs, `vendor/`, `node_modules/` and `bin/` are listed in `.distignore`, so nothing here is in the release zip.

## Commands and final counts

| Tool | Command | Scope | Errors | Warnings |
|---|---|---|---|---|
| PHP lint | `composer lint` | every PHP file outside `vendor/`, `assets/vendor/`, `node_modules/` (185 files) | 0 | 0 |
| PHPCS (WordPress + WooCommerce + PHPCompatibility, PHP 7.4+) | `composer phpcs` / `composer phpcbf` | whole plugin, incl. tests and `bin/` | 0 | 0 |
| PHPStan level 6 (WordPress, WooCommerce, WP-CLI stubs) | `composer phpstan` | shipped PHP code (see "PHPStan scope") | 0 | — (PHPStan has no warnings) |
| ESLint (`@wordpress/eslint-plugin/recommended`) | `npm run lint:js` | all JS: React sources, the plain product-screen script, configs | 0 | 0 |

Dev packages: `squizlabs/php_codesniffer`, `wp-coding-standards/wpcs`, `woocommerce/woocommerce-sniffs`, `phpcompatibility/phpcompatibility-wp`, `dealerdirect/phpcodesniffer-composer-installer` (already there), and new: `phpstan/phpstan` 2.4, `szepeviktor/phpstan-wordpress` 2.0, `php-stubs/woocommerce-stubs` 11.3, plus **`php-stubs/wp-cli-stubs`** (not in the request; without it every `WP_CLI` call in the 7 command files is "unknown class"). npm: `@wordpress/eslint-plugin` is now an explicit dev dependency (it was already installed through `@wordpress/scripts`).

Composer runs on the system PHP 8.3 (`composer …`); XAMPP's PHP 8.2 cannot run this Composer. `config.platform.php` stays 7.4.33, so packages still resolve for PHP 7.4.

## Differences from the request, and why

- **Prefix `ext_sia_` / `EXT_SIA`, not `sia_` / `SIA`.** The prefix was changed earlier the same day on the owner's instruction (CLAUDE.md rule 5, `docs/PREFIX-CHANGE-PLAN.md`). With `sia` PHPCS stops at "short prefix" and checks nothing.
- **ESLint lints the whole project** (`wp-scripts lint-js .`), not only `src/`: the product-screen script `view/adminhtml/web/js/product-reason.js` is shipped without a build step and was never linted before. `.eslintignore` skips `build/`, `node_modules/`, `vendor/`, `assets/vendor/`.

## PHPCS

Nothing was fixed by silencing. What changed:

- `bin/check-version.php`: variables prefixed, alignment fixed.
- 10 WooCommerce email hooks (`woocommerce_email_header`, `…_footer`, `…_footer_text`, `woocommerce_email_attachments`) in our email templates and `ScheduledReportEmail`: every WooCommerce email must fire these hooks with these names, so their lines carry `PrefixAllGlobals.NonPrefixedHooknameFound` next to the existing ignore, with the reason.
- `tests/` is excluded from `PrefixAllGlobals` in `phpcs.xml.dist`: tests fire WooCommerce and Action Scheduler hooks on purpose. Already excluded before: `AlternativeFunctions` (tests, `bin/`) and `DirectDatabaseQuery` (tests).

**Every `phpcs:ignore` / `phpcs:disable` now states its reason after `--`** (453 in all: 266 in shipped code, 182 in tests, 5 in `bin/`). 175 had no reason and got one in this pass; they were:
- 147 `WordPress.DB` lines in tests — test-only queries on the test's own data.
- 4 in `Core/AjaxRouter.php` (from the reference plugin) — reads only the sanitized action name to pick a handler; a handler checks its own nonce. No AJAX action is registered: the plugin uses REST.
- `Core/Woo/WooSettingsTab.php` — the settings field classes escape what they output.
- Main plugin file: `load_plugin_textdomain()` (sold on WooCommerce.com, so WordPress does not load the bundled translations itself); `unset( $_GET['activate'] )` (only hides the "Plugin activated" notice, value not read).
- Tests: temporary files, WP-CLI in a separate process, `$_POST` filled to simulate the product form, `SHOW COLUMNS` with a model table name.

Most common ignores in shipped code: `WordPress.DB.DirectDatabaseQuery` (178) — the plugin's own custom tables (ledger, counts, …) have no WordPress API; every value goes through `$wpdb->prepare()`, table names are class constants plus the site prefix.

## PHPStan

`phpstan.neon.dist`: level 6, PHP 7.4–8.4, `szepeviktor/phpstan-wordpress` extension, WooCommerce + WP-CLI stubs, the bundled dompdf (`assets/vendor/dompdf`), and two dev-only files in `bin/`:
- `bin/phpstan-bootstrap.php` — the plugin's `EXT_SIA_*` constants (defined at run time by the main file) and WordPress's `DB_NAME` (from `wp-config.php`, not in the stubs).
- `bin/stubs/multi-locations.php` — the five methods we call from the optional Multi Locations plugin, signatures copied from its version 1.0.2. The integration checks `class_exists()` before calling them.

**Scope:** the main file, `uninstall.php`, `Plugin.php`, `Cli/`, `Controllers/`, `Core/`, `Etc/`, `Models/`, `Services/`, `Utils/`, `view/adminhtml/templates/`. Not analysed: `tests/` (checked by running PHPUnit: 139 tests) and `bin/` (build and benchmark scripts).

**First run: 648 errors.** How they were resolved:

1. **529 `missingType.iterableValue`** (a docblock said `array` without saying what is in it). Value types were written into every docblock: `array<string, mixed>` for maps (filters, args, rows, settings), lists as `array<int, …>`, `string[]` / `int[]` where clear, `\WC_Order_Item[]` for order items. PHPStan then checked each guess against the code; about 60 were wrong, and those were set to the type PHPStan infers, e.g. `array<int, float>` for stock by product id. Where PHPStan cannot see the content (values from hooks, REST or the database), the type stays `array<string, mixed>`.
2. **19 `missingType.return`** in `Core/AssetManager.php` (from the reference plugin): none return a value → `@return void`.
3. **About 60 "always true / always false"** (`instanceof`, `is_array()`, `!== null` on values whose docblock already names the type). In WordPress docblock types are not enforced at run time: hook callbacks get whatever WooCommerce or another plugin passes. These defensive checks stay, and `treatPhpDocTypesAsCertain: false` is set (reason in the config). PHPStan still uses docblock types for everything else. Checks that were dead by the code itself, not by docblocks, were removed: `null` checks right after `isset()` (`AdjustmentService`, `StockReportExport`), `isset( $frame['function'] )` on a `debug_backtrace()` frame (always set), `method_exists( 'WP_CLI', 'get_runner' )` (exists in every WP-CLI version).
4. **Real fixes in code:**
   - `DemoSeeder::seed()` cast a possible `WP_Error` from `wp_insert_term()` to int → now returns the error (and restores the alert hook it had switched off).
   - Order items: `get_product()`, `get_product_id()`, `get_variation_id()` are only on `WC_Order_Item_Product` → `instanceof` check (`HistoryRebuilder`, `MultiLocations`, `DemoSeeder`).
   - `WC_Email::trigger()` called on a mailer entry of unknown class → `instanceof AlertEmail` / `CountOpenedEmail` / `ScheduledReportEmail`; a missing scheduled-report email now counts as not sent instead of a fatal error.
   - `array_filter( …, 'strlen' )` → a callback that keeps non-empty strings (`LedgerQuery`, `PrivacyService`).
   - Ints where strings were passed: image id, category term id. Demo meta value is now the string `'1'` (`update_meta_data()` takes `array|string`; queries compare `meta_value = 1` and still match).
   - `rest_sanitize_boolean()` gets a bool or a string only (`CyclePlanner`).
   - `PdfWriter`: the page footer names the DejaVu Sans font file instead of `null` (dompdf treated `null` as "keep the current font"; same font, now explicit).
   - `BaseRestController`: `@phpstan-consistent-constructor` (subclasses keep the no-argument constructor that `new static()` needs).
   - `ProductsController`: `WC_Data_Store::load( 'product' )` is a proxy; an inline `@var \WC_Product_Data_Store_CPT` (with the reason) tells PHPStan which store it forwards to, so `search_products()` is known.

**16 inline `@phpstan-ignore`, each with its reason on the line; no baseline, no `ignoreErrors`:**
- 2 × `argument.type` on `wc_update_product_stock()` (`StockChanger`, `Correction`): WooCommerce documents `int|null`, but passes the value to `wc_stock_amount()`, which keeps decimals for stores that allow decimal stock (`woocommerce_stock_amount`). Checked in WooCommerce 11.3.2 (`includes/wc-stock-functions.php`, `includes/data-stores/class-wc-product-data-store-cpt.php::update_product_stock()`, `includes/wc-formatting-functions.php::wc_stock_amount()`).
- 14 × `return.void` on `add_action()` lines: the callbacks (export step, rebuild batch, alert send, retention run, …) return a value that WP-CLI, REST and the tests use; WordPress ignores what an action callback returns. Splitting each into a void wrapper would add 14 methods with no change in behaviour.

## ESLint

`.eslintrc.js` extends `plugin:@wordpress/eslint-plugin/recommended`; plain scripts in `view/adminhtml/web/js/` get the `jquery` environment (they run on WordPress's jQuery, not a build).

First run: 138 errors, all but 2 in `product-reason.js` (never linted before) and 2 in `webpack.config.js`. 132 fixed by `--fix` (formatting, `var` → `let`/`const`). By hand: the file docblock (`@param {Function} $`), and three variables moved below an early `return` (`no-unused-vars-before-return`) — same behaviour.

The 6 existing `eslint-disable` comments now say why after `--`:
- `jsx-a11y/no-autofocus` ×2 — the phone count screen: the scan / amount field must take input at once.
- `no-alert` ×2 — native confirm for irreversible actions (apply, undo, approve); works with keyboard and screen readers.
- `react-hooks/exhaustive-deps` ×2 — fetch only when the chosen ids change (`ProductPicker`); filters compared by value so a new object each render does not reload in a loop (`ReportParts`).

## Test run after these changes

139 tests, 1970 assertions, **0 failures; 6 skipped**: on the dev site Multi Locations and WooCommerce Subscriptions were found **inactive** (both were active before this work, and that earlier run had no skips). The 5 Multi Locations tests and the Subscriptions test skip themselves then. The `MultiLocations` changes from this pass (order-item check, backtrace frame check, property types) are therefore covered by PHPStan only until those tests run again.

Product screen script checked in the browser after the lint changes (`product-reason.js`): the reason box stays hidden while stock is unchanged and appears on a change; a decrease offers only outgoing reasons and an increase only incoming ones; a save without a reason is stopped with "Choose a reason for this stock change." and goes through once a reason is chosen. Note: the browser had kept an old copy of the script from before the prefix change, because the version (`?ver=1.0.0`) did not change. A release with a new version number avoids that; on the dev site a hard reload is enough.

## Not covered by these tools

Plugin Check (a separate tool, run in M16 and after the prefix change) still reports 122 "unescaped DB parameter" and 11 direct-query warnings in shipped files: table names from class constants inside prepared SQL, and multi-line `$wpdb` calls whose ignore comment is on another line. Unchanged by this work; see BUILD-PLAN §5.18.

# Testing notes — PHPUnit integration tests (phase 3)

## How the tests run

- `WP_LOAD_PATH=/path/to/wp-load.php vendor/bin/phpunit`, once with
  `EXT_SIA_TEST_HPOS=on` and once with `EXT_SIA_TEST_HPOS=off`. `on-sync` and
  `off-sync` do the same with WooCommerce's compatibility mode (orders kept in
  both tables) turned on. On multisite, also set `HTTP_HOST` to the network's
  host (for example `HTTP_HOST=localhost:8082`). The tests run
  against a throw-away test site (never a real store's database) and remove
  everything they create in `tear_down()`.
- Every test class uses `tests/Support/VerifiesLedger.php`. After each passing test
  it runs the `wp ext-sia verify` checks 1–6 on that test's products and fails the
  test if the ledger does not add up. Tests that plant made-up lines on purpose
  (to test the checks, reports and exports themselves) opt out with
  `ledgerMayNotAddUp( '<reason>' )`, and the reason is written in each one.
- `@group slow` (excluded by default) is the 1,000+ product batch test:
  `EXT_SIA_BATCH_TEST_SIZE=1050 vendor/bin/phpunit --group slow`.

## SPEC 7 acceptance criteria → tests

All results are from 2026-12-16, WordPress 7.2, WooCommerce 11.3.2, PHP 8.3, with
HPOS on and off (both runs: 164 tests, 2322 assertions, 6 skipped, 0 failures).

| SPEC | Criterion | Test(s) | Result |
|---|---|---|---|
| 7.1 | Sale, cancel, refund with restock, order item edit, product screen, quick edit, bulk edit, REST, CSV import, WP-CLI and a third-party `wc_update_product_stock()` each write exactly one line with the right source | `StockCaptureTest::test_sale_writes_one_line_per_order_line`, `test_cancel_returns_stock_in_one_line`, `test_refund_with_restock`, `test_admin_order_item_edit`, `test_product_screen_edit`, `test_quick_edit`, `test_bulk_edit_groups_lines_in_one_event`, `test_rest_update_names_api_key`, `test_csv_import_tags_file_name`, `test_wp_cli_update`, `test_third_party_plugin_is_named` | pass |
| 7.1 | Direct `update_post_meta( $id, '_stock' )` → "Direct meta write" | `StockCaptureTest::test_direct_meta_write` | pass |
| 7.1 | Raw SQL change to `_stock` caught by the next background check | `AnomaliesTest::test_direct_database_change`, `test_direct_database_check_with_location_lines` | pass |
| 7.1 | Running balance matches live stock | `StockCaptureTest::test_running_balance_matches_live_stock`, plus the verify check after every test | pass |
| 7.1 | Lines cannot be edited or deleted (UI, REST, WP-CLI); corrections link to the original | `StockCaptureTest::test_ledger_writer_is_append_only`, `test_corrections_link_to_original`, `LedgerUiTest::test_rest_ledger_and_permissions` (PUT, PATCH, DELETE refused) | pass |
| 7.1 | Variations have their own ledger, grouped under the parent | `StockCaptureTest::test_variation_has_own_ledger_under_parent` | pass |
| 7.2 | Save with changed stock and no required reason is blocked, nothing saved | `ReasonsTest::test_product_screen_without_reason_saves_nothing`, `test_quick_edit_without_reason_is_stopped`, `test_bulk_edit_rules_and_notice` | pass |
| 7.2 | Bulk change of 1,000+ products runs in background batches as one event | `AdjustmentsTest::test_large_adjustment_runs_in_batches_as_one_event` (slow group, run with 1,050 products: 3 min 12 s), `StockCaptureTest::test_bulk_edit_groups_lines_in_one_event` | pass |
| 7.2 | Above the approval threshold → "Pending approval", no stock change until approved | `AdjustmentsTest::test_threshold_holds_until_approved`, `test_value_threshold` | pass |
| 7.2 | Undoing a bulk adjustment reverses only its own deltas | `AdjustmentsTest::test_undo_keeps_later_sales` | pass |
| 7.3 | Two counters at once never lose or double a scan | `CountsTest::test_two_counters_at_once_never_lose_or_double_a_scan` (two real PHP processes) | pass |
| 7.3 | Blind mode: no expected quantity in HTML, JSON or JS | `CountsTest::test_blind_mode_sends_no_stock_to_counters` | pass |
| 7.3 | A sale during a count is not a loss after apply | `CountsTest::test_sale_during_count_is_not_a_loss` | pass |
| 7.3 | Camera scanning in Chrome (Android) and Safari (iOS) | not testable in PHPUnit; phase 5 (Playwright, 390x844) and the manual checklist | — |
| 7.3 | Undo of any past applied count gives the right stock; deleted products are skipped | `CountsTest::test_undo_any_past_count`, `IntegrityCheckTest::test_undo_skipped_for_existing_product` | pass |
| 7.4 | Totals on screen = sum of exported lines; accuracy % and value accuracy | `CountsTest::test_variance_report_totals_lines_and_exports` (asserts accuracy 33.33 % and value accuracy 86.45 %) | pass |
| 7.5 | Every dashboard figure equals its filtered ledger view | `ShrinkageTest::test_every_figure_matches_its_ledger_view` | pass |
| — | Rebuilt history | `HistoryRebuildTest::test_rebuild`, `test_live_ledger_wins`, `test_background_activation_and_rest` | pass |
| — | HPOS on and off | whole suite run both ways | pass |

## Edge cases → tests

| Case | Test | Result |
|---|---|---|
| Decimal stock (store sells by weight) | `EdgeCasesTest::test_decimal_stock` | pass |
| Negative stock and backorders | `EdgeCasesTest::test_backorders_and_negative_stock`, `AnomaliesTest::test_negative_stock` | pass |
| Manage stock off | `EdgeCasesTest::test_stock_not_tracked` | pass |
| Deleted product | `EdgeCasesTest::test_deleted_product_keeps_history`, `CountsTest::test_undo_any_past_count` | pass |
| Guest checkout | `EdgeCasesTest::test_guest_checkout` | pass |
| Change of zero | `EdgeCasesTest::test_zero_change_writes_nothing` | pass |
| Same product twice in one order | `EdgeCasesTest::test_same_product_twice_in_one_order` | pass |
| Bundles | `EdgeCasesTest::test_bundled_items_link_to_their_bundle` (Product Bundles is not installed: its container lookup is stood in for by `tests/fixtures/product-bundles-stand-in.php`, same name and arguments) | pass |
| Composite Products | not installed; same code path as bundles (`OrderItemLinks::link`) | not run |
| Subscriptions | `IntegrationsTest::test_subscription_link`, skipped: WooCommerce Subscriptions is a paid plugin and not installed | skipped |

The other skipped tests need WooCommerce Multi Locations (not installed).
