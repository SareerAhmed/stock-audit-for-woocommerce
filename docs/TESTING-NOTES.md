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
