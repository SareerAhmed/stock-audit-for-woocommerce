# Build Plan — Stock Audit for WooCommerce

> Status: **approved** (2026-12-14). The owner told us to apply the proposed answers to every conflict (C1–C14) and open question (Q1–Q5). See section 5.1.
> Inputs: `docs/SPEC.md`, `docs/REFERENCE-ARCHITECTURE.md`, `CLAUDE.md`.
> Names: namespace `SIA`, constants `SIA_*`, everything else lower-case `ext_sia_*`.

---

## 1. Naming map (reference → this plugin)

| Reference | This plugin |
|---|---|
| Folder / slug `ai-image-generator-try-on` | `stock-audit-for-woocommerce` |
| Main file `ai-image-generator-try-on.php` | `stock-audit-for-woocommerce.php` |
| Text domain `ai-image-generator-try-on` | `stock-audit-for-woocommerce` |
| Namespace `FME_AIPIG` (from `plugin.json`) | `EXT_SIA` (see C1; was `SIA` until the prefix change, 5.18) |
| Constants `FME_AIPIG_*` | `SIA_*` (`EXT_SIA_VERSION`, `EXT_SIA_FILE`, `EXT_SIA_PLUGIN_DIR`, `EXT_SIA_PLUGIN_URL`, `EXT_SIA_PLUGIN_BASENAME`, `EXT_SIA_ASSETS_DIR`, `EXT_SIA_ASSETS_URL`, `EXT_SIA_TEXT_DOMAIN`) |
| Procedural functions `fme_aipig_*` | `ext_sia_*` (`EXT_SIA\ext_sia_activate`, `EXT_SIA\ext_sia_bootstrap`, …) |
| Option `FME_AIPIG_settings` | `ext_sia_settings` |
| Table-version options | `ext_sia_db_version` (one schema version for all tables) |
| Own hooks `fme_aipig_*` | `ext_sia_*` |
| AJAX actions `FME_AIPIG_*` | `ext_sia_*` |
| Nonce actions `FME_AIPIG_admin_actions` | `ext_sia_admin_actions`, `ext_sia_count_actions` |
| JS globals `FME_AIPIG_localizedData` / `FME_AIPIG_admin` | `EXT_SIA_localizedData` / `EXT_SIA_admin` / `EXT_SIA_count` |
| CSS prefix `fme-ai-` | `ext-sia-` |
| WC settings tab `ai-image-generator` | `stock-audit` |
| Tables `wp_fme_ai_usage_logs` | `wp_sia_*` |
| REST | `ext-sia/v1` |
| CLI | `wp ext-sia …` |
| Capabilities | `ext_sia_view_ledger`, `ext_sia_adjust_stock`, `ext_sia_count_stock`, `ext_sia_approve`, `ext_sia_manage_settings` |
| Role | `ext_sia_stock_counter` ("Stock Counter") |

---

## 2. Complete folder / file tree

Legend: `[ref]` copied from the reference with renamed namespace; `[ref*]` copied with a fix listed in Conflicts; `[new]` new file in reference style; `[new-pattern]` pattern the reference does not have (section 4).

```
stock-audit-for-woocommerce/
├── stock-audit-for-woocommerce.php      [ref*] header, SIA_* constants, activate/deactivate, HPOS + blocks
│                                                declaration, textdomain, bootstrap on plugins_loaded:20
├── plugin.json                           [ref]  {"namespace":"EXT_SIA","version":"1.0.0",…}
├── Plugin.php                            [ref]  EXT_SIA\Plugin extends Core\BasePlugin — boot(), initializePlugin(),
│                                                initializeSettings(), onInit() (AJAX routes), onAdminMenu(),
│                                                onAdminEnqueueScripts() with adminAssetContext()
├── uninstall.php                         [ref]  → Core\Uninstaller::uninstall()
├── readme.txt                            [ref]
├── changelog.txt                         [ref]
├── composer.json                         [new-pattern] dev tools + scoped runtime libs (N4, N11)
├── package.json                          [new-pattern] @wordpress/scripts build (N1)
├── webpack.config.js                     [new-pattern] two entries: admin app, count app
├── phpcs.xml.dist                        [new-pattern] WPCS + WooCommerce sniffs (N11)
├── phpunit.xml.dist                      [new-pattern]
├── playwright.config.js                  [new-pattern]
├── .distignore                           [new-pattern] excludes src/, tests/, node_modules, dev files from zip
│
├── Core/                                 FME Core framework
│   ├── Autoloader.php                    [ref*] (C9: plugin dir from constant, not "/plugins/" split)
│   ├── Plugin.php                        [ref]
│   ├── PluginInterface.php               [ref]  (+ onRestApiInit, see N2)
│   ├── BasePlugin.php                    [ref*] (+ rest_api_init dispatch; C10)
│   ├── AjaxRouter.php                    [ref]
│   ├── AssetManager.php                  [ref*] (+ createScriptFromBuild() for *.asset.php; version = EXT_SIA_VERSION; C8)
│   ├── ResponseHelper.php                [ref]
│   ├── View.php                          [ref]
│   ├── Uninstaller.php                   [ref*] (keep-or-remove choice; C6)
│   ├── Installer.php                     [new-pattern] N5 — creates/upgrades all tables, caps, role, default reasons
│   ├── Capabilities.php                  [new]  cap + role constants, add/remove helpers
│   ├── BaseModel.php                     [new-pattern] N5 — shared table name / insert / prepare helpers
│   ├── BaseRestController.php            [new-pattern] N2 — permission callback, schema, pagination
│   ├── BaseCommand.php                   [new-pattern] N3 — WP-CLI base
│   ├── Scheduler.php                     [new-pattern] N6 — Action Scheduler wrapper (group "ext_sia")
│   └── Woo/                              [ref]  settings framework, unchanged API
│       ├── WooSettingsTab.php            [ref*] (sanitise on save; C7)
│       ├── WooSettings.php, WooDefaults.php, WooSettingsRenderer.php, IWooConfigs.php, IWooField.php
│       └── DefaultFields/                [ref]  Text, Number, Checkbox, Select, MultiSelect, Radio, Textarea,
│                                                Heading, GroupField, Placeholder, Button, Password
│                                                (AI-specific fields not copied)
│
├── Etc/
│   ├── Configs.php                       [ref]  sections: general, reasons_and_approvals, counts, alerts,
│   │                                            background_checks, history_rebuild, cost, retention, uninstall
│   └── CustomFields/
│       ├── RoleMatrix.php                [new]  "reason required per role" grid (7.2, 7.11)
│       ├── BusinessHours.php             [new]  weekday + from/to grid (7.8)
│       └── RecipientList.php             [new]  emails / roles for alerts and scheduled reports
│
├── Controllers/                          hook listeners & screens (static init() pattern)
│   ├── BackendController.php             [ref]  admin menu pages (server-rendered, see 5.21), notices, plugin links
│   ├── StockCaptureController.php        [new]  7.1 — every WC stock hook → Ledger\LedgerWriter
│   ├── PriceCaptureController.php        [new]  7.7 — price/sale/date/cost changes → PriceHistory
│   ├── ProductController.php             [new]  7.1/7.2 — reason fields (product, variation, quick & bulk
│   │                                            edit), save validation, history panel, price chart, _ext_sia_cost field
│   ├── OrderController.php               [new]  7.1 — "Stock movements" meta box (HPOS + legacy screen)
│   ├── CountScreenController.php         [new]  7.3 — full-screen count page for Stock Counter role
│   ├── ImportController.php              [new]  7.1 — CSV importer hooks (file name tagging)
│   ├── StatusController.php              [new]  7.12 — WC System Status section + Site Health tests
│   ├── PrivacyController.php             [new]  7.12 — personal data exporter / eraser
│   ├── IntegrationsController.php        [new]  7.12/11.5 — boots active integrations
│   └── Rest/                             [new-pattern] N2
│       ├── LedgerController.php
│       ├── AdjustmentsController.php
│       ├── CountsController.php
│       ├── ReportsController.php
│       ├── ExportsController.php
│       ├── ReasonsController.php
│       ├── AnomaliesController.php       (added for UI, see 3.2)
│       ├── SavedViewsController.php      (added for UI)
│       ├── SchedulesController.php       (added for UI)
│       ├── ToolsController.php           (added for UI: rebuild history, run DB check)
│       └── ProductsController.php        (added for UI: product search / code lookup)
│
├── Cli/                                  [new-pattern] N3
│   ├── LedgerCommand.php                 wp ext-sia ledger list|export
│   ├── AdjustCommand.php                 wp ext-sia adjust
│   ├── CountCommand.php                  wp ext-sia count create|apply|undo
│   ├── RebuildHistoryCommand.php         wp ext-sia rebuild-history
│   └── CheckDbCommand.php                wp ext-sia check-db
│
├── Models/                               one class per table (UsageLogs pattern)
│   ├── Ledger.php                        ext_sia_ledger
│   ├── Events.php                        ext_sia_events
│   ├── Reasons.php                       ext_sia_reasons
│   ├── PriceHistory.php                  ext_sia_price_history
│   ├── Counts.php                        ext_sia_counts
│   ├── CountLines.php                    ext_sia_count_lines
│   ├── CountScans.php                    ext_sia_count_scans
│   ├── Adjustments.php                   ext_sia_adjustments
│   ├── AdjustmentLines.php               ext_sia_adjustment_lines
│   ├── Anomalies.php                     ext_sia_anomalies
│   ├── PeriodTotals.php                  ext_sia_period_totals
│   ├── ReportsSchedule.php               ext_sia_reports_schedule
│   └── Exports.php                       ext_sia_exports (Q1 — not in SPEC 11.2)
│
├── Services/                             business logic (static where stateless)
│   ├── SettingsReader.php                [ref]
│   ├── Flag.php                          [ref]
│   ├── SafeError.php                     [ref]  error catalog for REST/AJAX
│   ├── Ledger/
│   │   ├── LedgerWriter.php              single prepared INSERT per line; running balance
│   │   ├── RequestRegistry.php           per-request "already logged" registry (no duplicates)
│   │   ├── RequestContext.php            reason / note / event / ref carried through a request
│   │   ├── SourceDetector.php            checkout, REST key, CSV, CLI, cron/AS, plugin name, direct meta
│   │   ├── PluginResolver.php            backtrace → plugin name (cached map)
│   │   ├── EventGrouper.php              one ext_sia_events row per request/batch
│   │   ├── LedgerQuery.php               filters, cursor pagination, URL-filter parsing
│   │   └── Correction.php                correction lines (corrects_id)
│   ├── Reasons/
│   │   ├── ReasonRepository.php          defaults, CRUD, archive-not-delete
│   │   └── ReasonPolicy.php              required per role/direction, note/photo rules
│   ├── Cost/
│   │   ├── CostResolver.php              core COGS → _ext_sia_cost fallback → none (flag gap)
│   │   └── PriceSnapshot.php             unit_cost / unit_price for a ledger line
│   ├── Adjustments/
│   │   ├── AdjustmentService.php         create, preview, approve, apply (batched), undo
│   │   ├── ApprovalPolicy.php            quantity / value thresholds
│   │   ├── GoodsReceived.php             receipts with supplier + reference
│   │   └── TransferService.php           paired transfer_out / transfer_in
│   ├── Counts/
│   │   ├── CountBuilder.php              full / partial / cycle; filters (category, tag, location, supplier,
│   │   │                                 status, best sellers, slow movers, random)
│   │   ├── CyclePlanner.php              ABC classes by sales value, frequencies
│   │   ├── CountScheduler.php            scheduled open + staff notification
│   │   ├── CountSession.php              lifecycle state machine
│   │   ├── ScanService.php               atomic scan insert, tally/quantity, concurrency
│   │   ├── CodeResolver.php              SKU, GTIN/UPC/EAN/ISBN, Barcode plugin codes
│   │   ├── RecountPolicy.php             tolerance, second counter
│   │   ├── CountApplier.php              apply with backup, undo
│   │   ├── BlindModeGuard.php            strips expected qty from every payload
│   │   └── CountSheetPdf.php             printable count sheets
│   ├── Reports/
│   │   ├── VarianceReport.php
│   │   ├── PeriodReport.php
│   │   ├── StockAsOf.php
│   │   ├── ValuationReport.php
│   │   ├── ShrinkageReport.php
│   │   └── PriceHistoryReport.php
│   ├── Anomalies/
│   │   ├── AnomalyEngine.php             rule registry (filter ext_sia_anomaly_rules)
│   │   ├── Rules/*.php                   NegativeStock, DoubleReduction, SyncOverwrite, UnknownSource,
│   │   │                                 LargeAdjustment, OutOfHours, RepeatedAdjustment, CountVariance
│   │   ├── AnomalyRecorder.php
│   │   └── DirectDbCheck.php             background _stock vs ledger comparison
│   ├── Alerts/
│   │   ├── AlertDispatcher.php           immediate / daily / weekly digest
│   │   ├── EmailChannel.php              WC_Email subclass (N8)
│   │   ├── SlackChannel.php              wp_safe_remote_post to merchant URL
│   │   └── WebhookChannel.php            signed JSON to merchant URL
│   ├── History/
│   │   ├── HistoryRebuilder.php          batched via Action Scheduler, progress option
│   │   └── OrderNoteParser.php           note wording (incl. translated), fallback to items + status
│   ├── Exports/
│   │   ├── ExportBuilder.php             background chunks, ext_sia_export_columns filter
│   │   ├── CsvWriter.php
│   │   ├── XlsxWriter.php                (N4)
│   │   ├── PdfWriter.php                 (N4)
│   │   └── ScheduledReports.php
│   ├── Retention/
│   │   └── RetentionService.php          summarise into ext_sia_period_totals, trim
│   └── Integrations/
│       ├── MultiLocations.php
│       ├── BarcodeLabels.php
│       ├── Bundles.php
│       ├── Composite.php
│       └── Subscriptions.php
│
├── Utils/
│   ├── SettingsHelper.php                [ref]  categories, tags, roles, users lists
│   ├── Quantity.php                      [new]  DECIMAL(18,4) safe maths (string/bcmath-free)
│   └── DateRange.php                     [new]  site-TZ ↔ UTC, period boundaries
│
├── view/
│   └── adminhtml/
│       ├── templates/                    PHP templates via Core\View::admin()
│       │   ├── count/screen.php          full-screen count shell
│       │   ├── product/reason-fields.php, product/variation-reason-fields.php,
│       │   │   product/quick-edit-reason.php, product/bulk-edit-reason.php,
│       │   │   product/history-panel.php, product/cost-field.php
│       │   ├── order/stock-movements.php
│       │   ├── pdf/count-sheet.php, pdf/report.php
│       │   ├── emails/alert.php, emails/plain/alert.php, emails/scheduled-report.php
│       │   └── status/system-report.php
│       └── web/
│           ├── css/                      admin.css, product.css (plain, reference style)
│           ├── js/                       ajax-utils.js [ref], product-reason.js, quick-bulk-edit.js,
│           │                             order-movements.js (plain jQuery, reference style)
│           ├── images/
│           ├── src/                      [new-pattern] N1 — plain JS sources (not shipped)
│           │   ├── admin/                index.js, pages/{Ledger,Adjustments,Counts,Variance,Period,
│           │   │                         Valuation,Shrinkage,Anomalies,Reasons,Reports,Tools}.js,
│           │   │                         components/, api/, store/
│           │   └── count/                index.js, Scanner (BarcodeDetector + fallback), OfflineQueue,
│           │                             TallyMode, QuantityMode
│           └── build/                    [new-pattern] compiled admin.js/.asset.php, count.js/.asset.php, css
│
├── assets/vendor/                        [ref]  bundled third-party (scoped PHP libs, see N4)
├── languages/                            [ref]  .pot + ≥20 locales (.po/.mo/.l10n.php + JS .json) (N9)
└── tests/                                [new-pattern] N11
    ├── bootstrap.php
    ├── Unit/                             LedgerWriter, SourceDetector, running balance, period totals,
    │                                     shrinkage/variance maths, undo logic
    ├── Integration/                      WC test framework: each 7.1 source produces exactly one line
    ├── e2e/                              Playwright: the 8 reviewer flows (SPEC 10)
    └── load/                             seed 1–5M lines / 50k products scripts
```

### 2.1 Admin pages (SPEC 11.1: WooCommerce navigation; PHP-rendered since 2026-12-17, see 5.21)

All registered in `BackendController::registerPages()` (called from `Plugin::onAdminMenu()`) as submenus of **WooCommerce**, and connected to the WooCommerce admin header with `wc_admin_connect_page()` (verify) so they look like WooCommerce screens. Each is rendered in PHP by its `Controllers/Admin/*Page.php` class and templates under `view/adminhtml/templates/admin/`, with the plain JavaScript `admin` bundle (5.21).

| Page slug | Title | Capability |
|---|---|---|
| `ext-sia-ledger` | Stock Ledger | `ext_sia_view_ledger` |
| `ext-sia-adjustments` | Adjustments (incl. goods received, transfers, approvals) | `ext_sia_adjust_stock` |
| `ext-sia-counts` | Stock Counts (builder, plans, review, approval) | `ext_sia_count_stock` (approve actions `ext_sia_approve`) |
| `ext-sia-count` | Count screen (full screen, phone) | `ext_sia_count_stock` |
| `ext-sia-reports` | Reports: variance, period, stock as of, valuation, shrinkage, price history | `ext_sia_view_ledger` |
| `ext-sia-anomalies` | Anomalies | `ext_sia_view_ledger` |
| `ext-sia-tools` | Tools: rebuild history, DB check, reasons, scheduled reports | `ext_sia_manage_settings` |
| Settings | WooCommerce → Settings → **Stock Audit** tab (Core/Woo framework) | `manage_woocommerce` + `ext_sia_manage_settings` |

---

## 3. Where each SPEC item lives

### 3.1 Tables (SPEC 11.2)

All created by `Core\Installer::install()` which calls each model's `createTable()` (dbDelta), versioned by option `ext_sia_db_version`.

| Table | Model class | File | Main writers |
|---|---|---|---|
| `ext_sia_ledger` | `EXT_SIA\Models\Ledger` | `Models/Ledger.php` | `Services\Ledger\LedgerWriter` |
| `ext_sia_events` | `EXT_SIA\Models\Events` | `Models/Events.php` | `Services\Ledger\EventGrouper` |
| `ext_sia_reasons` | `EXT_SIA\Models\Reasons` | `Models/Reasons.php` | `Services\Reasons\ReasonRepository` |
| `ext_sia_price_history` | `EXT_SIA\Models\PriceHistory` | `Models/PriceHistory.php` | `Controllers\PriceCaptureController` |
| `ext_sia_counts` | `EXT_SIA\Models\Counts` | `Models/Counts.php` | `Services\Counts\CountSession` |
| `ext_sia_count_lines` | `EXT_SIA\Models\CountLines` | `Models/CountLines.php` | `Services\Counts\ScanService`, `CountApplier` |
| `ext_sia_count_scans` | `EXT_SIA\Models\CountScans` | `Models/CountScans.php` | `Services\Counts\ScanService` |
| `ext_sia_adjustments` | `EXT_SIA\Models\Adjustments` | `Models/Adjustments.php` | `Services\Adjustments\AdjustmentService` |
| `ext_sia_adjustment_lines` | `EXT_SIA\Models\AdjustmentLines` | `Models/AdjustmentLines.php` | `Services\Adjustments\AdjustmentService` |
| `ext_sia_anomalies` | `EXT_SIA\Models\Anomalies` | `Models/Anomalies.php` | `Services\Anomalies\AnomalyRecorder` |
| `ext_sia_period_totals` | `EXT_SIA\Models\PeriodTotals` | `Models/PeriodTotals.php` | `Services\Retention\RetentionService` |
| `ext_sia_reports_schedule` | `EXT_SIA\Models\ReportsSchedule` | `Models/ReportsSchedule.php` | `Services\Exports\ScheduledReports` |
| `ext_sia_exports` *(Q1, approved)* | `EXT_SIA\Models\Exports` | `Models/Exports.php` | `Services\Exports\ExportBuilder` |

### 3.2 REST routes (SPEC 11.6, namespace `ext-sia/v1`)

Registered from `Plugin::onRestApiInit()` → each `Controllers\Rest\*::init()->registerRoutes()`; all extend `Core\BaseRestController`.

| Route | Method | Class::method | Capability |
|---|---|---|---|
| `/ledger` | GET | `Rest\LedgerController::getItems` | `ext_sia_view_ledger` |
| `/ledger/{id}` | GET | `Rest\LedgerController::getItem` | `ext_sia_view_ledger` |
| `/adjustments` | POST | `Rest\AdjustmentsController::createItem` | `ext_sia_adjust_stock` |
| `/adjustments/{id}/approve` | POST | `Rest\AdjustmentsController::approve` | `ext_sia_approve` |
| `/adjustments/{id}/undo` | POST | `Rest\AdjustmentsController::undo` | `ext_sia_adjust_stock` + `ext_sia_approve` |
| `/counts` | GET, POST | `Rest\CountsController::getItems` / `createItem` | `ext_sia_count_stock` / `ext_sia_approve`* |
| `/counts/{id}/scans` | POST | `Rest\CountsController::addScan` | `ext_sia_count_stock` |
| `/counts/{id}/lines/{line}` | POST | `Rest\CountsController::updateLine` | `ext_sia_count_stock` |
| `/counts/{id}/approve` | POST | `Rest\CountsController::approve` | `ext_sia_approve` |
| `/counts/{id}/apply` | POST | `Rest\CountsController::apply` | `ext_sia_approve` |
| `/counts/{id}/undo` | POST | `Rest\CountsController::undo` | `ext_sia_approve` |
| `/reports/period` | GET | `Rest\ReportsController::period` | `ext_sia_view_ledger` |
| `/reports/variance` | GET | `Rest\ReportsController::variance` | `ext_sia_view_ledger` |
| `/reports/variance/products`, `/reports/variance/products/{id}` | GET | `Rest\ReportsController::products`, `::history` | `ext_sia_view_ledger` |
| `/reports/shrinkage` | GET | `Rest\ReportsController::shrinkage` | `ext_sia_view_ledger` |
| `/reports/valuation` | GET | `Rest\ReportsController::valuation` (stock as of a date = `?date=`) | `ext_sia_view_ledger` |
| `/reports/price-history` | GET | `Rest\ReportsController::priceHistory` | `ext_sia_view_ledger` |
| `/exports` | POST | `Rest\ExportsController::createItem` | `ext_sia_view_ledger` |
| `/exports`, `/exports/{id}` | GET | `Rest\ExportsController::items`, `::item` | `ext_sia_view_ledger` (own exports) |
| `/schedules`, `/schedules/{id}`, `/schedules/{id}/send` | GET, POST, DELETE | `Rest\SchedulesController` | `ext_sia_manage_settings` |
| `/locations` | GET | `Rest\LocationsController::items` | `ext_sia_view_ledger`, `ext_sia_adjust_stock` or `ext_sia_count_stock` |
| `/transfers` | POST | `Rest\LocationsController::transfer` | `ext_sia_adjust_stock` |
| `/reasons` | GET, POST | `Rest\ReasonsController::getItems` / `createItem` | `ext_sia_view_ledger` / `ext_sia_manage_settings` |

\* Who may *create* a count is not stated in SPEC 7.10 — see Q3.

Added for the UI (not in SPEC 11.6; same style): `GET /exports/{id}` + download, `PATCH /reasons/{id}` (archive), `GET /anomalies`, `POST /anomalies/{id}/review`, `GET|POST|DELETE /saved-views`, `GET|POST|DELETE /schedules`, `POST /tools/rebuild-history`, `GET /tools/rebuild-history` (progress), `POST /tools/check-db`, `GET /products/search`, `GET /products/lookup?code=`, `GET /counts/{id}`, `POST /counts/{id}/{open|pause|resume|cancel}`, `GET /adjustments`, `POST /adjustments/{id}/reject`, `GET /adjustments/preview`.

### 3.3 WP-CLI (SPEC 11.7)

Registered in the main bootstrap when `defined( 'WP_CLI' ) && WP_CLI`, via `WP_CLI::add_command()`.

| Command | Class | File |
|---|---|---|
| `wp ext-sia ledger list` / `wp ext-sia ledger export` | `EXT_SIA\Cli\LedgerCommand` (`list_`, `export`) | `Cli/LedgerCommand.php` |
| `wp ext-sia adjust --product --qty --mode --reason --note` | `EXT_SIA\Cli\AdjustCommand` (`__invoke`) | `Cli/AdjustCommand.php` |
| `wp ext-sia count create|apply|undo` | `EXT_SIA\Cli\CountCommand` | `Cli/CountCommand.php` |
| `wp ext-sia rebuild-history --months=<n>` | `EXT_SIA\Cli\RebuildHistoryCommand` | `Cli/RebuildHistoryCommand.php` |
| `wp ext-sia export <report> --file=…` | `EXT_SIA\Cli\ExportCommand` | `Cli/ExportCommand.php` |
| `wp ext-sia demo [--remove]` | `EXT_SIA\Cli\DemoCommand` | `Cli/DemoCommand.php` |
| `wp ext-sia check-db` | `EXT_SIA\Cli\CheckDbCommand` | `Cli/CheckDbCommand.php` |
| `wp ext-sia verify [--product=<ids>] [--format=…]` | `EXT_SIA\Cli\VerifyCommand` (added 2026-12-16, testing phase 2; check in `Services/Ledger/IntegrityCheck.php`) | `Cli/VerifyCommand.php` |

There is deliberately no CLI command that edits or deletes a ledger line (7.1 acceptance).

### 3.4 Developer hooks (SPEC 11.8)

| Hook | Type | Fired in |
|---|---|---|
| `ext_sia_ledger_entry_data` | filter | `Services\Ledger\LedgerWriter::write()` before INSERT |
| `ext_sia_ledger_entry_added` | action | `Services\Ledger\LedgerWriter::write()` after INSERT |
| `ext_sia_detect_source` | filter | `Services\Ledger\SourceDetector::detect()` |
| `ext_sia_ignored_caller_plugins` | filter | `Services\Ledger\PluginResolver` — plugin folders never named as a stock-change source (added in M2) |
| `ext_sia_reason_required` | filter | `Services\Reasons\ReasonPolicy::isRequired()` — args `$required, $user_id, $context` (product_screen, variation_screen, quick_edit, bulk_edit, rest, cli) |
| `ext_sia_reason_created` | action | `Services\Reasons\ReasonRepository::create()` (added in M3) |
| `ext_sia_block_redirect` | filter | `Controllers\ProductController` — return false to stop the redirect + exit after a blocked save (added in M3, used by tests) |
| `ext_sia_unit_cost` | filter | `Services\Cost\CostResolver::unitCost()` — args `$cost, $product, $source` ('cogs' / 'sia'); null = no cost (added in M4) |
| `ext_sia_price_history_entry_data` | filter | `Services\Cost\PriceHistoryRepository::record()` before INSERT; empty array skips (added in M4) |
| `ext_sia_price_history_added` | action | `Services\Cost\PriceHistoryRepository::record()` after INSERT (added in M4) |
| `ext_sia_adjustment_applied` | action | `Services\Adjustments\AdjustmentService::applyBatch()` when the last batch is done — args `$id, $row` |
| `ext_sia_adjustment_needs_approval` | filter | `Services\Adjustments\ApprovalPolicy::needsApproval()` — args `$needs, $kind, $qty_total, $value_total, $user_id` (added in M6) |
| `ext_sia_product_lookup` | filter | `Services\Adjustments\AdjustmentService::findByCode()` — args `$id, $code`; scanned-code lookup for goods received, pasted lists and `GET /products/lookup` (added in M6) |
| `ext_sia_adjustment_undone` | action | `Services\Adjustments\AdjustmentService::undoBatch()` when the last batch is done — args `$id, $row` |
| `ext_sia_count_applied` | action | `Services\Counts\CountApplier::applyBatch()` when the last batch is done — args `$id, $row` |
| `ext_sia_count_undone` | action | `Services\Counts\CountApplier::undoBatch()` when the last batch is done — args `$id, $row` |
| `ext_sia_count_scope_products` | filter | `Services\Counts\CountBuilder::build()` — args `$ids, $kind, $scope`; supplier, location and integration filters (added in M7) |
| `ext_sia_anomaly_rules` | filter | `Services\Anomalies\AnomalyEngine::rules()` |
| `ext_sia_anomaly_flagged` | action | `Services\Anomalies\AnomalyRecorder::record()` |
| `ext_sia_export_columns` | filter | `Services\Exports\ExportBuilder::columns()` |

### 3.5 SPEC section 7 modules → structure

| SPEC | Controllers | Services | Models | UI |
|---|---|---|---|---|
| 7.1 Ledger | StockCaptureController, ProductController (panel), OrderController, ImportController, Rest\LedgerController | Ledger/*, Anomalies/DirectDbCheck, History/* | Ledger, Events | `Admin\LedgerPage` (5.21); product/order templates |
| 7.2 Reasons & adjustments | ProductController, Rest\ReasonsController, Rest\AdjustmentsController | Reasons/*, Adjustments/* | Reasons, Adjustments, AdjustmentLines | `Admin\AdjustmentsPage` (5.21); jQuery product/quick/bulk reason fields |
| 7.3 Counts | CountScreenController, Rest\CountsController | Counts/* | Counts, CountLines, CountScans | `Admin\CountsPage` + count page (5.20, 5.21) |
| 7.4 Variance | Rest\ReportsController | Reports/VarianceReport | (reads counts) | `Admin\ReportsPage` variance tab |
| 7.5 Shrinkage | Rest\ReportsController | Reports/ShrinkageReport | (reads ledger) | `Admin\ReportsPage` shrinkage tab |
| 7.6 Valuation & cost | ProductController (cost field) | Cost/*, Reports/ValuationReport, Reports/StockAsOf | — | `Admin\ReportsPage` valuation tab |
| 7.7 Price & cost history | PriceCaptureController, ProductController (chart) | Reports/PriceHistoryReport | PriceHistory | product panel chart |
| 7.8 Anomalies & alerts | Rest\AnomaliesController | Anomalies/*, Alerts/* | Anomalies | `Admin\AnomaliesPage` |
| 7.9 Reports & exports | Rest\ExportsController, Rest\SchedulesController | Exports/* | Exports, ReportsSchedule | `Admin\ReportsPage`, `Admin\ToolsPage` |
| 7.10 Permissions | (all) | Core\Capabilities, Core\Installer | — | — |
| 7.11 Settings | Core/Woo tab | SettingsReader | `ext_sia_settings` option | WC Settings tab |
| 7.12 Compatibility | StatusController, PrivacyController, IntegrationsController | Integrations/*, Retention/* | PeriodTotals | — |

---

## 4. New patterns (SPEC needs, reference lacks)

Each is added in the reference's style: namespaced PascalCase class, one file per class, static `init()` entry, doc-blocks, phpcs ignores with reasons, literal text domain.

- **N1 Admin scripts built with `@wordpress/scripts` (no React since 2026-12-17, 5.21).** Sources in `view/adminhtml/web/src/{admin,count}/`, output in `view/adminhtml/web/build/` (keeps the reference's `view/adminhtml/web/` split). `AssetManager::createScriptFromBuild()` reads the `*.asset.php` file for dependencies (now only `wp-api-fetch` and `wp-i18n`) and version, and `setLocalizedData()` gives the boot data (`EXT_SIA_admin`: currency, locale, time zone for formatting). Pages are PHP templates; the scripts add behaviour to their markup (REST forms and buttons, dialogs, selectWoo selects). Product, order and quick-edit screens stay plain jQuery like the reference.
- **N2 REST controllers.** `Core\BaseRestController` (extends `WP_REST_Controller`): namespace `ext-sia/v1`, `permission_callback` from a `CAPABILITY` map per route, argument schemas with `sanitize_callback` / `validate_callback`, cursor + page pagination, `SafeError`-mapped `WP_Error`s. `BasePlugin` gets a `rest_api_init` → `onRestApiInit()` dispatch like the other lifecycle methods.
- **N3 WP-CLI.** `Core\BaseCommand` with helpers for `--format`, progress bars and confirmation; commands in `Cli/`; registered in the bootstrap only under WP-CLI.
- **N4 PDF and XLSX.** Options: (a) bundle `dompdf` (PDF) + a small XLSX writer (OpenSpout) via Composer, **prefixed with Strauss** into `assets/vendor/` under `EXT_SIA\Vendor\…` so they cannot clash with other plugins; (b) write our own minimal XLSX (ZipArchive + XML) and use dompdf only. Recommendation: (a). This is the only runtime Composer use; plugin classes keep the reference autoloader.
- **N5 Central installer and many tables.** The reference has one `createTable()` per model and a version option per table. We keep `createTable()` on every model (same shape as `UsageLogs`) plus `Core\Installer` that calls them all, adds caps/role, seeds default reasons, and runs on activation **and** on `init` when `ext_sia_db_version` differs (the `VtoQuota::maybeInstall()` pattern, one option instead of twelve). `Core\BaseModel` holds the shared `tableName()`, `esc_sql` + backtick wrapping and `insert()` helpers so every query follows the reference's `prepare()` style.
- **N6 Action Scheduler.** `Core\Scheduler` wraps `as_enqueue_async_action` / `as_schedule_recurring_action` / `as_unschedule_all_actions` with group `ext_sia`; callbacks registered in the bootstrap like `fme_aipig_prune_vto_quota`. Replaces WP-Cron for all background work (rebuild, DB check, bulk adjust batches, exports, digests, scheduled counts, retention).
- **N7 Capabilities and role.** `Core\Capabilities` constants; `Installer` grants all to `administrator` and `shop_manager`, creates `ext_sia_stock_counter` with `read` + `ext_sia_count_stock`. `Uninstaller` removes caps/role only when the merchant chose "remove data".
- **N8 Emails.** Alerts and scheduled reports as `WC_Email` subclasses (`Services/Alerts/EmailChannel.php`) with templates in `view/adminhtml/templates/emails/`, so they appear in WooCommerce → Settings → Emails.
- **N9 JS translations.** `wp_set_script_translations()` for the built bundles (JSON files in `languages/`); the jQuery files keep the reference's localized `i18n` array. 20+ locales required by SPEC 7.12.
- **N10 Admin pages.** The reference has no menu pages; we add WooCommerce submenus (section 2.1) through `Plugin::onAdminMenu()` → `BackendController::registerPages()`.
- **N11 Tooling and tests.** `composer.json` (dev: `wp-coding-standards/wpcs`, `woocommerce/woocommerce-sniffs`, `phpcompatibility/phpcompatibility-wp`, `phpunit/phpunit`, `yoast/phpunit-polyfills`; scripts `lint`, `phpcs`, `phpcbf`, `test`), `package.json` (`build`, `start`, `lint:js`, `test:e2e`, `makepot`, `makejson`), `phpcs.xml.dist`, `phpunit.xml.dist`, `playwright.config.js`, `tests/`. `.distignore` keeps dev files out of the release zip.
- **N12 Status / Site Health / Privacy.** `woocommerce_system_status_report` section, `site_status_tests`, `wp_privacy_personal_data_exporters` / `erasers` (erase = set `user_id` to 0 and drop user-identifying notes; quantities stay).
- **N13 Request-scoped context.** `Services\Ledger\RequestContext` and `RequestRegistry` are static per-request stores (no container in the reference); reset between CLI/AS batches.
- **N14 Blocks compatibility.** `FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', EXT_SIA_FILE, true )` next to the HPOS call.
- **N15 End-to-end tests (Playwright).** Added in testing phase 5 (2026-12-16), at Sareer's request, superseding "no Playwright download" in 5.17. `playwright.config.js` and `tests/e2e/` (dev only, kept out of the zip by `.distignore`), `@playwright/test` as a dev dependency, `npm run test:e2e`. Three projects: `api` (the 8 reviewer flows and block/classic checkout over HTTP: REST, Store API, the classic checkout form; needs no browser), `chromium` (the same flows through the screens) and `mobile` (count screen at 390x844). Shared fixtures fail a test on any console error, page error or PHP notice printed in a page, and on PHP notices written to `debug.log` (`EXT_SIA_E2E_DEBUG_LOG`). The reference plugin has no E2E tests; style follows the plugin's JS (WordPress ESLint rules, JSDoc).
- **N16 Load-test data (`wp ext-sia dev seed`).** Added in testing phase 6 (2026-12-16). `Cli/Dev/SeedCommand` and `Cli/Dev/LoadSeeder` fill a test store with simple products ("Load test product N", SKU `SEED-…`, marked `_ext_sia_seed`, in categories "Load test 1–10") and ledger lines whose balances chain correctly (sales, refunds, shrinkage, samples, count corrections, receipts, REST changes), written with multi-row SQL so 2 million lines take minutes. Options `--products`, `--lines`, `--months`, `--seed`, `--yes`. Registered only when `wp_get_environment_type()` is `local` or `development`, and `/Cli/Dev` is kept out of the release zip (`.distignore`), so it never ships. Same command style as the other WP-CLI commands (N3).

---
- **N17 Release zip (`composer zip`).** Added in testing phase 7 (2026-12-16). `bin/build-zip.php` writes `dist/stock-audit-for-woocommerce.zip` with a `stock-audit-for-woocommerce/` top folder, honouring `.distignore` (a leading `/` anchors a rule to the plugin root; other rules match any path segment). It refuses to run until `npm run build` has written the four bundles in `view/adminhtml/web/build/`. No rsync or `wp dist-archive` is needed. The reference plugin ships by hand-made zip; this is the same content rule written down.
- **N18 "Tested up to" only in readme.txt.** Changed in testing phase 7 (2026-12-16). The reference plugin repeats `Tested up to` in the main file header; Plugin Check 2.2 reports that as an ERROR (`plugin_header_tested_up_to_not_allowed`) because the two copies drift. The line now lives only in `readme.txt`. `Requires at least`, `Requires PHP` and the `WC` headers stay in the main file as in the reference.

## 5. Conflicts (reference vs SPEC / CLAUDE.md) — need your decision

| # | Topic | Reference does | SPEC / CLAUDE.md says | My proposal |
|---|---|---|---|---|
| **C1** | Root namespace | `FME_AIPIG` (vendor + plugin abbreviation), read from `plugin.json` | Prefix `ext_sia_` for PHP/DB/options/hooks | Namespace `SIA` (alt: `FME_SIA`). Everything else `ext_sia_`/`SIA_`. |
| **C2** | Constants & option casing | `FME_AIPIG_*` constants, option `FME_AIPIG_settings` (upper case) | prefix `ext_sia_` | Constants `SIA_*`; options, hooks, AJAX actions lower-case `ext_sia_*`. |
| **C3** | Autoloading | Custom `spl_autoload_register`, no Composer | SPEC 11.1: "PSR-4 autoloading via Composer" | Keep the reference autoloader for plugin classes (it is PSR-4-shaped). Composer only for dev tools and Strauss-prefixed PDF/XLSX libs. |
| **C4** | Admin UI technology | PHP-rendered WC Settings tab + plain jQuery, no build | SPEC 11.1/7.12: React with `@wordpress/scripts`, `@woocommerce/components`, WooCommerce admin navigation | React for ledger, adjustments, counts, reports, anomalies, tools and the count screen; **keep settings in the reference's WC Settings tab** (Core/Woo); keep product/order/quick-edit additions in jQuery. |
| **C5** | Transport | admin-ajax via `AjaxRouter` only, no REST | SPEC 11.6: REST `ext-sia/v1` for ledger, adjustments, counts, reports | All data goes through REST (React uses `apiFetch` + `wp_rest` nonce). `AjaxRouter` kept only for small jQuery actions (notice dismiss, product-screen history panel paging). |
| **C6** | Uninstall | Always deletes all plugin data | SPEC 7.11: merchant chooses, **default keep history** | Copy `Uninstaller` structure (multisite loop) but only drop tables/options when the setting says "remove"; otherwise remove nothing but scheduled actions. |
| **C7** | Settings save sanitisation | `save_settings()` stores `$_REQUEST` values unsanitised | CLAUDE.md rule 7: sanitise all input | Fix in our copy: sanitise per field type (`IWooField` gets a `sanitize()` method, default `sanitize_text_field`). |
| **C8** | Asset version | `time()` on every load | Marketplace performance/caching | Use `EXT_SIA_VERSION` (or `*.asset.php` hash for builds). |
| **C9** | Single version source | Version in 4 places, disagreeing | — | Header + `EXT_SIA_VERSION` constant are the source; `plugin.json` kept in sync by a check in `composer lint`; no hard-coded version in `Plugin::boot()`. |
| **C10** | `onPluginsLoaded()` never fires | BasePlugin hooks `plugins_loaded` from inside `plugins_loaded:20` | — | Don't rely on it; call it directly from `boot()` if needed. Also skip the always-on `the_content`/`wp_head`/`wp_footer` hooks (no storefront UI). |
| **C11** | Background jobs | WP-Cron | SPEC 11.1: Action Scheduler | Action Scheduler everywhere (N6). |
| **C12** | Method naming | camelCase methods (reference) | CLAUDE.md rule 7: WooCommerce Marketplace / QIT standards (WPCS flags camelCase) | Copy reference camelCase; exclude `WordPress.NamingConventions.ValidFunctionName.MethodNameInvalid` and file-name sniffs in `phpcs.xml.dist` (QIT security/PHPCS checks do not require them). Alternative: snake_case everywhere. |
| **C13** | Minimum versions | WC ≥ 4.0, WP ≥ 5.0, PHP 7.4 | SPEC 7.12: latest two WP/WC; COGS needs WC 10.3; blocks | Header `WC requires at least` = latest-minus-one major (to be verified in `../woocommerce/`), PHP per current WC minimum (verify). |
| **C14** | Inline scripts/styles | Settings fields print `<script>`/`<style>` inline | QIT / Plugin Check prefer enqueued assets | Our new fields enqueue JS; copied reference fields used as-is only where unavoidable (Checkbox) — or rewrite Checkbox to use the enqueued `admin.js`. |

### 5.1 Decisions (2026-12-14)

The owner accepted every proposal in the table above. The binding choices:

- **C1/C2:** namespace `SIA`; constants `SIA_*`; options, hooks, AJAX actions, tables and handles `ext_sia_*` / `ext-sia-*`.
- **C3:** keep the reference autoloader for plugin classes. Composer is for dev tools, plus the PDF/XLSX libraries prefixed with Strauss.
- **C4:** All admin screens (ledger, adjustments, counts, reports, anomalies, tools and the count screen) are PHP-rendered with plain JavaScript; React was removed on 2026-12-17 at the owner's request (count screen 5.20, the rest 5.21). Settings stay in the WC Settings tab (Core/Woo). Product, order and quick-edit additions stay in jQuery.
- **C5:** REST `ext-sia/v1` for all data; `AjaxRouter` only for small jQuery actions.
- **C6:** uninstall keeps history unless the merchant chose to remove it.
- **C7:** each settings field type sanitises its own value on save.
- **C8:** asset version is `EXT_SIA_VERSION`, or the build's `*.asset.php` hash.
- **C9:** the single version source is the header plus `EXT_SIA_VERSION`, with `plugin.json` checked in lint.
- **C10:** don't copy the dead `plugins_loaded` dispatch or the always-on storefront hooks.
- **C11:** Action Scheduler for all background work.
- **C12:** keep the reference's camelCase methods and exclude the WPCS naming sniffs in `phpcs.xml.dist`.
- **C13:** set minimum WP/WC/PHP after checking `../woocommerce/` in M1 (recorded in `docs/VERIFY-NOTES.md`).
- **C14:** no inline `<script>`/`<style>`. The copied Checkbox field moves its JS into enqueued `admin.js`.
- **Q1:** add the `ext_sia_exports` table.
- **Q2:** saved views go in user meta `ext_sia_saved_views`.
- **Q3:** creating a count needs `ext_sia_count_stock`; creating an adjustment needs `ext_sia_adjust_stock`. Approve, apply and undo need `ext_sia_approve`.
- **Q4:** the `_ext_sia_cost` meta fallback shows only when core COGS is off.
- **Q5:** rebuilding past history starts automatically in the background on activation (12 months by default, can be turned off in settings).

### 5.2 Schema additions beyond SPEC 11.2 (M1, M2)

- `ext_sia_ledger`: extra index `parent_created (parent_id, created_at)` so variations can be grouped under their parent (7.1).
- `ext_sia_count_lines`: `UNIQUE (count_id, product_id)` so a product cannot appear twice in one count (7.3 concurrency).
- `ext_sia_count_scans.client_uuid` + `UNIQUE (count_id, client_uuid)`: a scan retried from the offline queue is stored once (7.3 "never lose a scan or double count").
- `ext_sia_adjustments`: `kind` (adjustment / receipt / transfer), `supplier`, `reference` (goods received, 7.2) and `created_at`.
- `ext_sia_anomalies.reviewed_at`; `ext_sia_reports_schedule.created_by`, `created_at`.
- `ext_sia_period_totals`: `location_id` defaults to 0 (no location) so the unique `(period, product_id, location_id)` key works; value columns per movement type.
- M2 (DB version 2): `ext_sia_ledger.setting`, `old_value`, `new_value` (VARCHAR 32, NULL). Stock status, manage stock and backorder changes (7.1) are ledger lines with the new type `setting` and quantity change 0, so they sit in the same timeline as quantities.

### 5.3 Ledger capture decisions (M2)

- **Types written:** `sale`, `cancel` (cancelled, failed and back-to-pending; the status is the source), `refund`, `order_edit`, `manual` (sources `product_screen`, `variation_screen`, `quick_edit`, `bulk_edit`, `admin`), `import` (file name), `api` (API key description or application password name), `cli` (`wp {command}`), `cron` (Action Scheduler hook or `wp-cron`), `plugin` (plugin folder; `mu:` and `theme:` prefixes; `unknown`), `direct_meta`, `correction`, `setting`. The remaining SPEC types (`adjustment`, `count`, `receipt`, `transfer_*`, `*_undo`, `direct_db`, `rebuilt`) are written by M6, M7, M11 and the history rebuild through the same `RequestContext`.
- **Source priority:** context set by the caller → another plugin or theme in the call stack → WP-CLI → REST → WP-Cron → admin user (`manual`) → `plugin/unknown`.
- **Order lines carry the known quantity** (`expected_change`), so concurrent checkouts cannot skew the change; `qty_after` is the product's stock after the write, so the running balance always ends at live stock.
- **Events:** order lines (and any line with an order id) are grouped by `order_id` and get no `ext_sia_events` row, which keeps checkout at exactly one INSERT per order line (tested). Every other request gets one event, created with its first line; `line_count` is written once at shutdown. Each Action Scheduler action gets its own event.
- **Corrections:** `Services\Ledger\Correction::record()` writes a new line with `corrects_id`; a non-zero correction changes stock through WooCommerce. `LedgerWriter` has no update or delete. The UI, REST and CLI entry points come in M5, M6 and the CLI module.

### 5.4 Reason decisions (M3)

- **Where a reason is required:** the role setting applies to the product screen, variations, quick edit and bulk edit. REST and WP-CLI **accept** `ext_sia_reason` (id or slug), `ext_sia_note` and `ext_sia_attachment_id` but do not require them by default, so existing ERP and sync integrations keep working; `ext_sia_reason_required` can turn that on (context `rest` / `cli`).
- **"Nothing is saved":** the product form is checked on `pre_post_update`, before WordPress writes the post, and the user is sent back with the message. Quick edit is checked before core's `inline-save`; bulk edit on `load-edit.php`. JavaScript stops the form first with an inline message. Variations are saved one by one by WooCommerce's AJAX, so a variation without a reason keeps its old stock and shows the error in the variations panel; its other fields still save.
- **Direction:** a reason marked "in" cannot be used to lower stock and "out" cannot raise it. Bulk "set to" has no single direction, so any reason is accepted there.
- **Photo:** taken from the media library on the product and variation screens. Quick and bulk edit do not offer reasons that need a photo; the message says to use the product screen.
- **New products:** the first stock of a new (auto-draft) product does not need a reason.
- **Labels:** default reasons are stored in the site language when seeded. The slug never changes once created.
- **WP-CLI:** `wp wc product update <id> --stock_quantity=… --ext_sia_reason=… --ext_sia_note=…` (WooCommerce CLI uses the REST schema). `Core/BaseCommand` and `wp ext-sia adjust` come with M6.
- **N2 done:** `Core/BaseRestController` (namespace `ext-sia/v1`, `allowAny( caps )` permission callbacks, `respond()`), first controller `Rest/ReasonsController`.

### 5.5 Price and cost decisions (M4)

- **Capture point:** price history listens to WordPress post meta hooks on `_regular_price`, `_sale_price`, `_sale_price_dates_from`, `_sale_price_dates_to` and the cost key in use (`_cogs_total_value` when COGS is on, otherwise `_ext_sia_cost`). WooCommerce writes each field to its own meta, so this one path covers product screen, quick/bulk edit, REST, CLI, imports, scheduled sales, other plugins and direct meta writes, with no double rows. Who and source come from the same `RequestContext` / `SourceDetector` as the ledger.
- **Values:** stored as text (numbers without trailing zeros; sale dates as Unix timestamps; empty = NULL). "10" → "10.00" is not a change.
- **Cost source:** core COGS when the feature is on, using `get_cogs_total_value()` so our cost equals what WooCommerce puts on orders (variation inherits or adds the parent's cost). The cost counts as missing only when neither the variation nor its parent has one. With COGS off, `_ext_sia_cost` is used, and a variation without one uses its parent's. `_ext_sia_cost` changes made while COGS is on are not cost history, because that cost is not in use.
- **Snapshot:** `StockCaptureController::writeLine()` adds `PriceSnapshot::forProduct()` (`unit_cost`, `unit_price`) to every ledger line. No cost = NULL `unit_cost`. `CostResolver::valuationCost()` gives the price with `gap = true` for the reports (M9). A cost of 0 is a cost, not a gap.
- **Fallback field:** "Cost" in the General tab and in each variation's pricing row, plus REST/CLI field `ext_sia_cost` on products and variations. All are hidden or ignored when COGS is on.
- **Deferred:** the price history **chart** on the product screen goes with the product history panel in M5. M4 ships its data source, `GET ext-sia/v1/products/{id}/price-history` (fields, dates, `include_variations`, paging; needs `ext_sia_view_ledger`). Price history export comes with M13.
- **New file not in §2:** `Services/Cost/PriceHistoryRepository.php` (write + query for `ext_sia_price_history`), like `ReasonRepository`. `Controllers/Rest/PriceHistoryController.php`.

### 5.6 Ledger UI decisions (M5)

- **Query:** `Services/Ledger/LedgerQuery`. One set of filter keys (`product, sku, category, source, type, reason, user, order, location, event, from, to`) is used by the page URL, the REST API and saved views. A product id also matches its variations' lines (`parent_id`). Categories include child categories. Dates are site-time days, converted to UTC.
- **Pages:** keyset cursor on `(created_at, id)`, newest first. Every filter has a `(column, created_at)` index, so a page costs the same at any depth. `totals` (line count, net change) is a separate, optional call. Load check: `bin/bench-ledger.php` (dev only); results in PROGRESS.
- **REST:**
  - `GET ext-sia/v1/ledger`, `GET /ledger/{id}` and `GET /ledger/filter-options` (cached for an hour once the ledger has lines; `ext_sia_view_ledger`).
  - `POST /ledger/{id}/corrections` (`ext_sia_adjust_stock`; uses `Correction::record()`).
  - `GET|POST /saved-views`, `DELETE /saved-views/{id}` (current user only, user meta `ext_sia_saved_views`, at most 50, same name replaces).
  - `GET /products/search` (name/SKU or `include` ids).
  - There is no PUT, PATCH or DELETE for ledger lines.
- **React (N1 done):**
  - `webpack.config.js` extends `@wordpress/scripts`. Entry `src/admin/index.js` → `build/admin.js`, `admin.css`, `admin-rtl.css`, `admin.asset.php`.
  - Only `@wordpress/*` packages are used (externals); no `@woocommerce/components` (VERIFY-NOTES M5).
  - `AssetManager::createScriptFromBuild()` reads the asset file; boot data is `window.EXT_SIA_admin`; script translations come via `wp_set_script_translations()`.
  - The page keeps filters in the URL with `history.replaceState`, so a filtered view is linkable.
- **Admin page:** `Controllers/BackendController` adds WooCommerce → Stock Ledger (`ext_sia_view_ledger`) and connects it to the WooCommerce header with `wc_admin_connect_page()` (screen id `woocommerce_page_sia-ledger`). The other pages are added in their own modules.
- **Panels (server-rendered, plain PHP + admin.css):**
  - "Stock history" box on the product screen: last 10 lines (a variable product includes its variations), a link to the ledger, a price chart (simple products) and the last 10 price/cost changes.
  - A collapsible "Stock history of this variation" in each variation.
  - "Stock movements" box on orders (HPOS and legacy, `OrderController`), reading the ledger by `order_id`.
- **Price chart (7.7):** `Services/Cost/PriceChart` builds a step-line SVG with one price axis: regular = blue `#257de0`, sale = orange `#f47230` (validated with the dataviz palette check; the orange is under 3:1 contrast on white, so the legend and the change table under it carry the values). There is no sale line while no sale price is set. Markers have native `<title>` tooltips. Variable parents show the table only; variation prices are listed there.
### 5.7 Adjustment decisions (M6)

- **One service:** `Services/Adjustments/AdjustmentService` covers adjustments and goods received (`kind` = adjustment / receipt). The planned `GoodsReceived.php` was not needed: a receipt is an adjustment with mode `add`, supplier and reference, and the default reason "Received". `ApprovalPolicy.php` holds the thresholds. `TransferService.php` waits for M14 (Multi Locations Inventory).
- **Stock changes:** always `wc_update_product_stock()` inside a `RequestContext` (type `adjustment` / `receipt` / `adjustment_undo`, ref `adjustment #id`, reason, note, user, event). The normal capture writes the ledger line, so other plugins see an ordinary WooCommerce stock change. A variation that uses its parent's stock is adjusted on the parent.
- **Plan / preview:** `POST /adjustments/preview` (a POST because the product list has no limit). It shows each line's change and result, units moved, value at cost (lines without a cost add nothing) and whether approval is needed. Lines can name a product id or a code (SKU, then GTIN, then the `ext_sia_product_lookup` filter), so a pasted list of any length is one request. Line problems (missing, not tracked, listed twice, wrong direction for the reason, no quantity) are returned per line; create refuses while any remain. Adjustments need a reason; goods received default to "Received".
- **Approval:** above the quantity or value threshold the adjustment is saved as `pending` and changes no stock. `ext_sia_approve` approves (then it is applied) or rejects. **Default (to confirm with the owner):** a user who has `ext_sia_approve` is not held, and is recorded as the approver; goods received are never held. Both can be changed with `ext_sia_adjustment_needs_approval`.
- **Batches:** up to 100 lines are applied in the request. Larger adjustments are applied in Action Scheduler batches of 100 (`ext_sia_adjustment_apply_batch`), with status `applying`. Each line is claimed with a conditional UPDATE, so a retried batch never applies a line twice. All lines share one `ext_sia_events` row opened with `EventGrouper::open()` and counted with `bump()`. WP-CLI applies every batch in the call.
- **Undo:** `ext_sia_adjust_stock` and `ext_sia_approve`, once, only when applied. Each line's own change (`qty_after - qty_before`) is reversed as an increase or decrease, so sales and receipts since stay counted. Undo lines point to the reversed line (`corrects_id`), have their own event, and run in batches too (`ext_sia_adjustment_undo_batch`). A product that was deleted or stopped tracking stock is skipped and marked `undo_skipped`.
- **Schema (DB version 4):** `ext_sia_adjustments` + `source`, `event_id`, `undo_event_id`, `undone_by`, `line_count`, `qty_total`, `value_total`, `error` (reserved). `ext_sia_adjustment_lines` + `result`, `ledger_id`, `undo_ledger_id`, index `(adjustment_id, result)`.
- **SPEC "bulk edit of 1,000+ products completes in background batches":** WordPress core's own bulk edit saves every product in one request, and the plugin cannot move that into batches. The 1,000+ path is the Stock Adjustments screen (and paste), tested with 1,050 products. Core bulk edit stays one grouped event (M2/M3).
- **UI:** WooCommerce → Stock Adjustments (`ext_sia_adjust_stock`), React page `adjustments` with tabs New adjustment, Goods received (scan or type a code + Enter adds or counts up), and Adjustments and approvals (list, lines, approve, reject, undo; refreshes while batches run). The tab is in the URL (`?tab=`).
- **CLI:** `wp ext-sia adjust --product=<ids> --qty --mode --reason --note` (N3 `Core/BaseCommand`).

### 5.8 Count decisions (M7)

- **Delivery (owner, 2026-12-14):** M7 in two parts. **7a** (back end): builder, lifecycle, scans, concurrency, blind mode, recounts, partial approval, apply/undo, REST, CLI, tests. **7b** (screens): admin counts pages, phone count screen with camera/USB scanning and offline queue, ABC cycle plans, scheduled counts with notifications, PDF count sheets with later entry.
- **PDF (owner, 2026-12-14):** N4 option (a): bundle dompdf now (Composer + Strauss into `assets/vendor/`, `EXT_SIA\Vendor\…`), done in 7b; M13 reuses it.
- **Services:** `Services/Counts/CountBuilder` (scope → products), `CountSession` (lifecycle, scans, assignment, recounts, approval, reading), `CountApplier` (apply/undo in batches). The planned `ScanService` and `RecountPolicy` are folded into `CountSession`; 7b added `CountScheduler`, `CyclePlanner`, `CountSheetPdf` and `CountOpenedEmail`.
- **Lines are stock owners only:** a variation using its parent's stock is counted as the parent, a variable product without its own stock as its variations (VERIFY-NOTES M7), so one shelf quantity is never on two lines.
- **Scope keys:** product, category (children included), tag, stock_status, best_sellers / slow_movers `{limit, days}`, random (sample size). Best sellers and slow movers use this plugin's ledger `sale` and `refund` lines (falls back to `total_sales` on a new install, noted on the count). Supplier and location plug in through `ext_sia_count_scope_products` (M14).
- **States:** `draft → open → counting (⇄ paused) → in_review → awaiting_approval → approved → applying → applied → undoing → undone`, `cancelled` from any state before applying. Every move is a conditional UPDATE on the current state. SPEC's "Awaiting approval → Applied" is split into `approved` (all counted lines accepted) and `applying` (batches running).
- **Line states:** pending, counted, recount, recounted, accepted, not_counted (still pending when counting finished; never applied).
- **Scans:** `POST /counts/{id}/scans` takes one scan or `scans[]` (up to 200) from the offline queue; answers per scan. Tally (`mode=add`, qty 1 or a number) and quantity (`mode=set`). Each scan row has a unique `(count_id, client_uuid)`: a retried scan is stored once and answered `duplicate: true`. Quantities change with SQL `counted_qty = COALESCE(counted_qty,0) + n`, so two counters never overwrite each other. A product found on the shelf but not on the list is added (section "added"; unique `(count_id, product_id)` keeps one line). Tested with two real PHP processes scanning the same product at once, each scan sent twice.
- **Counting while trading:** every save of a line stores the live `_stock` at that moment (`expected_at_count`; a recount stores `recount_expected`). Apply writes `counted − expected` as an increase/decrease, never "set". The recount wins over the first count.
- **Recounts:** at finish, counted lines differing from expected by more than `recount_tolerance` go to `recount` (when `recount_enabled`; default on, tolerance 0). With `recount_second_counter`, the first counter's recount is refused. After counting only recount lines can be scanned. The count moves to `awaiting_approval` when no recount is left.
- **Approval:** `POST /counts/{id}/approve` with `accept` (ids or "all"), `send_back` (ids, back to recount), `reason` (default "count-correction") and `reasons {line: reason}`; `apply=true` applies at once when everything counted is accepted.
- **Apply with a backup / undo:** each applied line keeps `applied_change` and its ledger line (qty before and after) in one event; that is the backup. Undo reverses each line's own change as `count_undo` ledger lines with `corrects_id`, so any past count can be undone and later sales stay. Products deleted since are skipped and returned in `skipped` with a note. Over 100 lines run in Action Scheduler batches (`ext_sia_count_apply_batch`, `ext_sia_count_undo_batch`).
- **Capabilities:** create, open, pause, resume, finish, scan, line entry: `ext_sia_count_stock` (Q3). Assign, cancel, approve, apply, undo and full line detail: `ext_sia_approve`. Counters see counts they created and counts being counted with no assignments or some lines assigned to them; their line list is their lines plus unassigned ones.
- **Blind mode:** users without `ext_sia_approve` only ever get `CountSession::counterLine()`, which has no expected or current stock when the count is blind. `GET /products/search` and `/products/lookup` now leave out `stock_quantity` for users who may only count (all counts, not only blind ones). Tested: no `stock_quantity`, no `expected`, and not the stock figure in any response a counter gets. Counts created over REST by such users are always blind, so a count of their own cannot show stock either (testing phase 4, SECURITY-AUDIT S2).
- **Schema (DB version 5):** `ext_sia_counts` + `note`, `line_count`, `undone_by`, `event_id`, `undo_event_id`, `opened_at`, `finished_at`. `ext_sia_count_lines` + `recount_expected`, `recount_at`, `applied_change`, `result`, `ledger_id`, `undo_ledger_id`.
- **Ledger types:** `count` and `count_undo` (label "Count undone"), ref `count #id`, source "Stock count #id".
- **REST added beyond 3.2:** `GET /counts/{id}/lines`, `POST /counts/{id}/{finish|assign}`.
- **CLI:** `wp ext-sia count create [--kind --product --category --tag --stock-status --random --blind --open]`, `wp ext-sia count apply <id> [--approve --reason]`, `wp ext-sia count undo <id>`.
- **7b screens:** WooCommerce → **Stock Counts** (`ext-sia-counts`, capability `ext_sia_approve`; tabs Counts / New count / Cycle count plan; a count's page has the lifecycle buttons, assignment by section or selected lines, sheet printing, "Enter sheet results", per-line review with a reason each, accept selected / send back / accept all and apply, undo). Count-only staff create counts with REST or CLI; the screen is for managers.
- **Count screen (`ext-sia-count`, top-level menu, capability `ext_sia_count_stock`):** React bundle `count` (N1); wp-admin menu and footer hidden by the body class `ext-sia-count-screen`, and the admin bar too on phones. Users whose only plugin capability is counting (`CountScreenController::countOnly()`) are sent there after login and from the dashboard. Pick a count → scan box (USB/Bluetooth scanners type plus Enter), camera, tally (+1) or quantity mode, lines to count / counted with search, pause / resume / finish. A blind count shows no stock on this screen even to managers.
- **Camera:** the browser's `BarcodeDetector` where it exists (Chrome Android), else `@zxing/browser` 0.2.1 + `@zxing/library` 0.23.0 (Apache-2.0), bundled and loaded on demand as `build/count-zxing.js` (471 KB; only when the camera opens on a browser with no detector). No outside requests. Needs HTTPS or localhost; a message says so otherwise.
- **Offline queue:** `count/OfflineQueue.js` keeps scans in localStorage per user and count (`ext_sia_count_queue_{user}_{count}`), sends up to 50 per `POST /counts/{id}/scans`, retries on `online` and with back-off (2 s → 30 s); 4xx answers stop the queue and offer "Try again" / "Discard". The server's unique `client_uuid` makes retries safe.
- **Paper sheets:** `Services/Counts/CountSheetPdf` (admin-post action `ext_sia_count_sheet`, nonce, `ext_sia_count_stock` plus visibility check). Lines still to count (or `all=1`), per section, "In stock" column only when not blind, recount tag, page numbers. dompdf 3.1.6 (LGPL-2.1) with DejaVu Sans, remote/PHP/JS off, chroot to the plugin, font cache in `uploads/stock-audit-for-woocommerce/fonts`. Results are typed back in "Enter sheet results" (`scans[]`, `mode=set`).
- **N4 detail:** Strauss 0.32 (dev) prefixes dompdf and its dependencies into `assets/vendor/` (`EXT_SIA\Vendor\`); `bin/patch-vendor.php` runs after it (`composer prefix-namespaces`) to fix two dynamic class names in php-font-lib and drop unused files. `assets/vendor/` is about 12 MB, mostly fonts.
- **Scheduled counts:** `create` takes `scheduled_for` (store time), `assign_to` and `open`; `POST /counts/{id}/schedule`. `Services/Counts/CountScheduler` stores `scheduled_for` and queues `ext_sia_count_open_scheduled` (Action Scheduler, `Core\Scheduler::at()`); cancelling removes it. On `ext_sia_count_opened` the assigned counters (else the creator) get the `WC_Email` **Stock count opened** (`ext_sia_count_opened`, N8, editable under WooCommerce → Settings → Emails).
- **ABC cycle plan:** `Services/Counts/CyclePlanner`, option `ext_sia_cycle_plan`. Sales value per stock owner from ledger `sale`/`refund` lines × unit price (current price when none) over `lookback_days`; sorted by value, A until `a_share` % (default 80), B until +`b_share` % (15), rest and no sales C. Due when not counted in an applied count for `a_days`/`b_days`/`c_days` (30/90/180) and not in an unfinished count. Daily run `ext_sia_cycle_plan_run` at `run_at` (store time) opens one blind cycle count of up to `max_lines` products (A first, then oldest count), sections "Group A/B/C". REST `GET|POST /cycle-plan`, `POST /cycle-plan/run` (409 when nothing is due), `GET /counts/counters`.
- **Hooks added:** actions `ext_sia_count_opened( $id, $row )`, `ext_sia_count_cancelled( $id, $row )`; Action Scheduler hooks `ext_sia_count_open_scheduled`, `ext_sia_cycle_plan_run`.
- **Licences of bundled code:** dompdf and php-font-lib / php-svg-lib LGPL-2.1, masterminds/html5 MIT, sabberworm/php-css-parser MIT, ZXing Apache-2.0: all GPL-compatible; listed in readme.txt at release (M16).

### 5.9 Variance report decisions (M8)

- **Which lines:** accepted lines of applied counts. Undone counts leave the report and stay in a product's count history (marked "Undone"). Date filters use the count's `applied_at`.
- **Figures:** expected = the recount's expected when there was a recount, else `expected_at_count`; counted = recount, else count; difference = counted − expected (the same as `CountSession::outcome()`, which the apply step uses). The counter is the person whose count was used (recounter when there was one).
- **Values kept on the line (DB version 6):** `ext_sia_count_lines.unit_cost` and `unit_price` are stored when a count is applied (`CountApplier::values()`), so later price or cost changes do not rewrite old reports. Upgrade: `CountApplier::backfillValues()` fills lines applied earlier from their ledger line, else from the product's values now; it only fills empty values. No cost → valued at the selling price and counted in `cost_gaps` (SPEC 7.6 rule).
- **Accuracy:** lines with no difference ÷ lines counted (SPEC 7.4). Value accuracy = 1 − Σ|difference × value| ÷ Σ(expected, floored at 0, × value).
- **Totals = exports:** every figure comes from one set of SQL expressions in `Services/Reports/VarianceReport`. Money is rounded to 4 decimals per line before summing, and exports write the same 4-decimal line values, so totals equal the sum of the exported lines (tested). The screen shows money in the store's decimals.
- **Groups:** category, location, counter, reason, count. A variation uses its parent's categories (VERIFY-NOTES M8). A product in several categories is in each category row (the screen says so). Location names come from the filter `ext_sia_location_label` (M14 Multi Locations); until then there is one "No location" row. "Often wrong" lists only products with at least one difference.
- **Exports:** `Services/Reports/VarianceExport`, admin-post action `ext_sia_export_variance`, nonce `ext_sia_report_export`, `ext_sia_view_ledger`; built synchronously for now (background jobs and scheduled reports are M13). CSV = lines only (UTF-8 with BOM; text starting with = + - @ tab CR gets a leading apostrophe). Excel = Summary sheet (totals, accuracy, by category / location / counter / reason) + Lines sheet with a totals row. PDF = landscape summary, groups and lines.
- **New pattern (N4 detail):** `Services/Export/` holds the shared writers M13 reuses: `CsvWriter`, `XlsxWriter` + `ZipWriter` (own plain-PHP Office Open XML; no zip extension needed; OpenSpout skipped because its current versions need PHP 8.1+ and the plugin supports 7.4), `PdfWriter` (dompdf setup moved out of `CountSheetPdf`).
- **Links in JSON:** `wp_nonce_url()` HTML-escapes (`&amp;`), which breaks links placed in REST responses. Export links and `sheet_url` now add `_wpnonce` with `add_query_arg()` (the 7b sheet link had this bug; fixed and tested).
- **Admin page:** WooCommerce → Stock Reports (`ext-sia-reports`, `ext_sia_view_ledger`), React `pages/ReportsPage.js` + `components/VarianceReport.js`; filters in the URL; a count's page links to its variance once applied. Period, valuation and shrinkage join as tabs in M9 and M10.

### 5.10 Period, stock as of a date and valuation decisions (M9)

- **Replay (stock as of a moment):** `Services/Reports/StockAsOf`. For each product (and location) the `qty_after` of its last ledger line at or before the moment, ordered by `created_at` then `id`; before its first line, that line's `qty_before`; a stock owner with no line at all keeps its stock now. `setting` lines are left out (they carry stock unchanged). A moment in the future (or within 5 s of now) reads live `_stock` instead. One grouped query per edge, then one `IN()` query per 1,000 lines, so it does not load a product per row.
- **Value at a moment:** cost from the product's cost history (`ext_sia_price_history`, field `cost`: last change at or before, else the old value of the first change after), else the cost stored on the ledger line used, else today's cost; price from that ledger line, else today's. No cost = valued at price and flagged (SPEC 7.6). A cost of 0 is a cost.
- **Period:** opening = stock just before the first store day starts (lines at that second excluded), closing = stock at 23:59:59 of the last day (included). Days are store days (`Utils/DateRange`, site time zone ↔ UTC; presets this/last week, month, quarter, year, from `start_of_week`). Movements = ledger lines in between, grouped: sales (`sale`, `order_edit`), cancelled orders, refunds, goods received, adjustments (`adjustment`, `adjustment_undo`, `manual`, `correction`), stock counts (`count`, `count_undo`), transfers (`transfer_in/out`), other (api, import, cli, plugin, direct writes …). Movement values use the cost stored on each line.
- **Balancing:** every row and the totals satisfy opening + movements + not explained = closing in units, and opening value + movement values + not explained value + cost changes = closing value. "Not explained" is a change the ledger did not see (a broken `qty_before` chain, a product deleted); it is shown, never hidden, and valued at the closing unit value. "Cost changes" is the rest of the value difference (stock valued at the new cost). Tested on a hand-worked ledger; consecutive periods join (March closing = April opening).
- **Valuation:** `ValuationReport::run( $date )`: '' or today = live; a past date = end of that store day. Totals: products, units, value at cost, at retail, products without cost and the part of the value at selling price, products with negative stock (they lower the totals; a warning is shown). Zero-stock rows hidden unless asked.
- **Groups:** category (a variation uses its parent's categories, a product in two categories is in both rows, children included when filtering) and location (one "No location" row until M14 writes `location_id`). Rows are keyed product|location already, so per-location stock works without changes once location lines exist.
- **Exports:** `Services/Reports/StockReportExport` (admin-post `ext_sia_export_stock_report`, `report=period|valuation`, same nonce and capability as variance) with the shared writers. CSV = product rows; Excel = Summary (reconciliation + groups) + Products with a totals row; PDF landscape leaves out empty movement columns. Rows come from the same `run()` as the screen (tested: CSV sums = totals).
- **Rebuilt history (M12):** lines with older dates and newer ids are handled by ordering on date first.
- **Retention (M15):** trimmed periods will read `ext_sia_period_totals`; this report is the place that has to switch, noted for M15.
- **Screen:** Stock Reports page now has tabs Count variance / Period report / Stock valuation (`?tab=`, each tab's filters in the URL, cleared when switching). Shared React pieces in `components/ReportParts.js`.
- **Files:** `Utils/DateRange.php` (as planned), `Services/Reports/{StockAsOf,PeriodReport,ValuationReport,ProductInfo,StockReportExport}.php`, `templates/pdf/stock-report.php`.

### 5.11 Shrinkage decisions (M10)

- **What counts:** ledger lines whose reason, as it stands, is marked "counts as shrinkage" and that took stock away (count corrections included), plus undo lines (`count_undo`, `adjustment_undo`) that gave such stock back. An undo that takes stock away reverses a line that added stock, which never counted, so it is left out. Shown as a loss (positive): units, at cost (price when no cost, flagged) and at retail, from the values stored on each line.
- **Reason as it stands:** a zero-quantity correction line (M3, wrong reason put right) changes the line's reason for reports. `LedgerQuery::reasonSql()` = latest such correction's reason, else the line's own. This also changes the Stock Ledger page's reason filter to match the corrected reason (the correction line itself, carrying that reason, matches too). DB version 7 adds the `corrects_id` index for it.
- **Drill-down (acceptance):** every figure (totals, sales, previous period, each group row, each month) is computed from a set of Stock Ledger filters through `LedgerQuery::where()` and carries `Labels::ledgerUrl()` with the same filters, so the ledger view's totals equal the figure (with the opposite sign: the ledger shows stock taken away as negative). Tested for every figure. New ledger filters: `shrinkage`, `no_user`, `no_location` (flags); ledger totals now include value at cost, at retail and lines without cost, shown on the ledger page; chips show the flag filters.
- **Groups:** reason; product by stock owner (a variation's lines under its product, as the ledger's product filter matches); category with its sub-categories (as the ledger's category filter), a product in two categories in both; staff member (`user_id`, "No user (system)" for 0); location (one row until M14). Top 10 on screen, all in exports.
- **Rate:** shrinkage at retail ÷ net sales at retail (`sale`, `order_edit`, `cancel`, `refund` lines) for the same filters except reason and staff member. No sales → no rate. **Previous period:** the same number of days just before; change % at cost.
- **Trend:** the 12 months up to the month the range ends in, at cost, one query pair per month; columns in one hue (dataviz rules: single series, no legend, 4px rounded tops, hover and focus tooltip, click opens the month's ledger lines, table view under it).
- **Screen:** Shrinkage is the first tab of Stock Reports (the default; SPEC says lead with shrinkage). The count page's variance link now names its tab. Exports through `StockReportExport` (`report=shrinkage`): summary, groups and loss per product.
- **Files:** `Services/Reports/ShrinkageReport.php`; React `components/ShrinkageDashboard.js`, `ShrinkageTrend.js`.

### 5.12 Anomalies, direct database check and alerts decisions (M11)

- **When rules run:** every rule checks each new ledger line on `ext_sia_ledger_entry_added` (`Services/Anomalies/AnomalyEngine`), with at most one indexed query each, so a checkout is not slowed; rebuilt history lines (M12) are skipped. Rules are classes under `Services/Anomalies/Rules/` (filter `ext_sia_anomaly_rules` adds more); each returns product, evidence line ids, severity and details. A "key" in the details (order item, user, count) stops the same case being flagged twice while its flag is open.
- **The rules (SPEC 7.8):**
  - negative stock without backorders (`backorders_allowed()`), critical, one open flag per product;
  - order reduced twice: a second sale line for the same order item and more units taken than ordered (VERIFY-NOTES M11), critical;
  - sync overwrote a sale: a change from API, import, plugin, scheduled task, WP-CLI, manual edit or a direct write put stock back to what it was before a sale within 120 s (filter `ext_sia_sync_overwrite_window`), critical;
  - no known source (source `unknown`), warning; critical when the direct database check found it;
  - large adjustment above the quantity or value setting (value at cost, else price); a product's first line (its initial stock) is not an adjustment;
  - outside business days/hours, store time, staff changes only (not customer orders); hours may cross midnight;
  - repeated adjustments by one user on one product (count and window from settings), one flag per window;
  - count variance (on `ext_sia_count_applied`): the count's differences at cost in either direction above "Variance alert above value"; evidence = the count's ledger lines.
- **Direct database check:** `DirectDbCheck` compares every stock owner's `_stock` with its last ledger line's `qty_after` (one query per 1,000) on the "Direct database check" interval (Action Scheduler recurring `ext_sia_direct_db_check`, rescheduled when the setting changes) or now from the Anomalies page (`POST /tools/check-db`, `ext_sia_manage_settings`). A difference is written as a ledger line of type `direct_db`, source `unknown` (shown as "Direct database change"), which the no-known-source rule flags as critical. Products with no ledger line are skipped (no baseline).
- **Review:** `POST /anomalies/{id}/review` with a required note (`ext_sia_approve`); the list is `ext_sia_view_ledger`. A reviewed flag does not block a new one for the same case.
- **Evidence:** new ledger filter `line` (ids, up to 500) with a "N selected lines" chip on the ledger page; every flag links to its lines.
- **Alerts (`Services/Alerts`):** "At once" queues `ext_sia_alerts_send` in Action Scheduler (a checkout never waits on mail or HTTP); daily or weekly digests run at 08:00 store time (weekly on the site's first day of the week), rescheduled when the setting changes. Each flag is sent once (`alerted_at`). Channels: `AlertEmail` (WC_Email `ext_sia_stock_alert`, editable under WooCommerce → Emails; recipients from the setting, else the admin email), Slack (incoming webhook, `wp_safe_remote_post`), webhook (JSON, `X-EXT-SIA-Signature: sha256=` HMAC of the body with a per-site key shown on the Anomalies page to `ext_sia_manage_settings`). No outbound call is made unless the merchant entered that URL (tested by catching every HTTP request).
- **DB version 8:** `ext_sia_anomalies.details` (JSON), `alerted_at` (+ index).
- **Admin page:** WooCommerce → Stock Anomalies (`ext-sia-anomalies`, `ext_sia_view_ledger`): Open / Reviewed / All, filter by rule with open counts, severity colours, "Mark reviewed" dialog with note, "Run the database check now" with last run, webhook signing key. Alert links point to `?flag=ID`.
- **Tests:** the test bootstrap removes flags made during the run and queued alert sends, and turns off Action Scheduler's background request runner (it loaded WordPress in parallel and reinstalled tables the uninstall test had dropped). Products created in a test have no known source, so tests look at the flag for their own line.

### 5.13 Rebuilt history decisions (M12)

- **Window:** from the chosen months (setting, default 12; 1–120) before the ledger's first live line up to that line (the "cutoff"); with an empty ledger, up to now. Orders read with `wc_get_orders()` (HPOS-safe), 25 per Action Scheduler batch (`ext_sia_rebuild_history_batch`), then balances per 200 products (`ext_sia_rebuild_history_balance`). Progress in the option `ext_sia_rebuild_progress`.
- **Source of each movement:** the stock notes WooCommerce wrote (VERIFY-NOTES M12), parsed by `Services/History/OrderNoteParser` without relying on the translated words: `{name} (from→to)` / `{name} – from→to` after ": " or ", " (so "Mug" does not match "Big Mug"), decimal comma accepted, and refund restocks by `#{product id}` and the last two numbers. The note's first words, in English or in the site's language (WooCommerce's own translation), tell order edits and refunds from reductions and restores; otherwise the direction of the numbers decides. Only notes dated before the cutoff are used, so nothing the live ledger has is counted twice. An order item with no readable note falls back to `_reduced_stock` + `_restock_refunded_items` at the order's paid (else created) and last refund dates (source `order_items`).
- **SPEC interpretation (confirmed by the user on 2026-12-15: keep them):** SPEC says "sale and refund movements only". The rebuild also writes stock put back on cancellation (`cancel`) and admin order item edits (`order_edit`), because they are order movements WooCommerce records in the same notes and leaving them out would make the worked-back balances wrong. Manual edits are still not rebuilt (core does not record them).
- **Balances:** worked backwards per product from the first live line's `qty_before` (else today's `_stock`): the newest rebuilt line ends there. Each product then gets a `rebuilt` line ("Rebuilt opening balance", no change) at the start of the window. Rebuilt lines are filled in by the rebuild itself (the only place ledger rows are updated, and only `is_rebuilt = 1` rows during the run).
- **Values:** unit price from the order item (subtotal ÷ quantity); unit cost is today's (no cost history before the plugin).
- **Re-run:** removes all `is_rebuilt = 1` lines first; live lines are never touched. Anomaly rules skip rebuilt lines (M11).
- **Activation:** the first activation queues a rebuild (`queued`), started on the next admin page when Action Scheduler runs; "Rebuild past history" off → `skipped`. Not re-queued on later activations (Q5).
- **Run from:** WooCommerce → Stock Audit Tools (`ext-sia-tools`, `ext_sia_manage_settings`; months, progress bar, result), REST `GET|POST /tools/rebuild-history`, `wp ext-sia rebuild-history [--months=<n>]` (runs in the same process). Like every Action Scheduler job, a background rebuild advances with WP-Cron and admin page loads; the Tools page's progress polling alone does not run the queue.
- **Files:** `Services/History/{HistoryRebuilder,OrderNoteParser}.php`, `Controllers/Rest/ToolsController.php`, `Cli/RebuildHistoryCommand.php`, React `pages/ToolsPage.js`; type label `rebuilt`.

### 5.14 Exports and scheduled reports decisions (M13)

- **One builder:** `Services/Export/ExportBuilder` makes every report (ledger, period, variance, shrinkage, valuation, price history) in every format (CSV, Excel, PDF), reusing the M8/M9/M10 tables and the shared writers, so a file matches its screen. Folder: `Services/Export/` (the writers' folder since M8) rather than the planned `Services/Exports/`.
- **Background, no row limit:** `POST /exports` creates a `ext_sia_exports` row and queues `ext_sia_export_build`. The ledger as CSV is written in steps of 5,000 lines (filter `ext_sia_export_chunk`), appending to the file and keeping the ledger cursor between steps, so any size works; other reports are built in one step. Each step claims the row with one `UPDATE … WHERE status = 'queued'`, so the background action and `GET /exports/{id}` (which also builds a waiting step, so the page does not depend on WP-Cron) never build the same step twice. Excel puts more than 1,000,000 rows on further sheets.
- **PDF cap (confirmed by the user on 2026-12-15: keep it):** a ledger or price history PDF lists the first 5,000 lines (filter `ext_sia_export_pdf_rows`) and says so; its totals cover all lines. CSV and Excel have no limit. Report PDFs (period, valuation, shrinkage, variance) are not capped.
- **Files:** `uploads/ext-sia-exports/` with `.htaccess` deny + `index.php` (direct access 403 on the dev site) and a hashed file name; download only through `admin-post.php?action=ext_sia_export_download` with a per-export nonce, for the creator (or `ext_sia_manage_settings`). Kept 7 days; a daily `ext_sia_exports_cleanup` removes expired files and rows.
- **Columns:** ledger and price history columns can be changed with `ext_sia_export_columns` (key => heading); added keys are filled by `ext_sia_export_cell`.
- **Screens:** CSV / Excel / PDF buttons (`components/ExportButtons.js`) on the ledger page (lines, and price history for the same products and dates) and on every report tab: queue, show progress ("Preparing… n rows"), start the download, keep a link. The M8/M9 instant admin-post downloads stay in the code (and their tests) but the screens use background exports. Tools page: "Your exports" (7 days).
- **Scheduled reports:** `Services/Export/ScheduledReports` (`ext_sia_reports_schedule`, DB version 9 adds `last_run`, `last_status`, `last_error`): report, format, frequency, filters, recipients = email addresses + roles (`RecipientList`, roles read at send time). Each covers the period that just ended (daily = yesterday, weekly = last week, monthly = last month; a valuation = stock at its end) and is sent at 07:00 store time by an hourly Action Scheduler check (`ext_sia_scheduled_reports_run`, only while schedules exist); `next_run` moves before sending so a failing send is not repeated every hour. Email: `ScheduledReportEmail` (WC_Email `ext_sia_scheduled_report`) with the file attached; files over 8 MB become a download under Tools instead. Failures are shown on the schedule. REST `GET|POST /schedules`, `DELETE /schedules/{id}`, `POST /schedules/{id}/send` (`ext_sia_manage_settings`).
- **CLI:** `wp ext-sia export <report> --file=… [--format] [--from --to | --range] [--date] [--product] [--category]` (instead of the planned `wp ext-sia ledger export`).
- **DB version 9:** `ext_sia_exports.error`; schedule columns above.
- **Fixed on the way (all screens):** dates were shown 5 hours early on this site: WordPress's `mysql_to_rfc3339()` gives UTC without a zone and browsers read that as local time. `format.js` `dateTime()` now marks such times as UTC (all plugin API dates are UTC).

### 5.15 Integrations decisions (M14)

Decided with the user on 2026-12-15: the user adds the Barcode & QR Code plugin and the Bundles zip; Composite is read from its zip and every integration uses the plugin's own functions only when they exist; Multi Locations and Subscriptions were activated on the dev site to build and test against; Stock Audit adds transfers (Multi Locations has none).

- **Where:** `Services/Integrations/MultiLocations.php`, `Services/Integrations/OrderItemLinks.php` (Composite, Bundles and Subscriptions in one class, instead of the planned three files), `Services/Adjustments/StockChanger.php`, `Services/Adjustments/TransferService.php`, `Controllers/Rest/LocationsController.php` (`GET /locations`, `POST /transfers`). Each part is inert unless its plugin is active (class or function checks).
- **New pattern — one stock changer:** adjustments, counts, their undos and transfers change stock through `StockChanger::change()` (filter `ext_sia_stock_change`), so a location integration can take over for its products; `stockAt()` (filter `ext_sia_location_stock`) and `locations()` (filter `ext_sia_locations`) give location stock and the list. Without an integration it is exactly `wc_update_product_stock()`.
- **Multi Locations (no hooks of its own, VERIFY-NOTES M14):**
  - *Location on lines:* its per-location meta is read before and after each write; the ledger line for the `_stock` change gets the location that moved. Several locations in one save → the line is split into one line per location (same event, chained balances). If the location changes do not add up to the `_stock` change (a slice outside its dates), no location is set rather than a wrong one.
  - *Its order movements:* identified from the arguments of its `StockMovementService::adjust()` call on the stack (`order_placed` → sale, `order_cancelled` → cancel, `order_refunded` → refund, a reassigned order line → order_edit), with order and order item; source `multi_locations`. This reads another plugin's call stack — it works with 1.0.2 and is covered by tests against the real plugin; a hook in that plugin would be cleaner (to ask Extendons).
  - *Stock Audit's changes:* for a product that uses locations, through its `StockMovementService::adjust()` at the chosen location (else the product's default location), so its figures and `_stock` stay in step. Its whole-unit, never-below-zero rules apply.
  - *Adjustments:* one location per adjustment (form and REST `location`); the plan works from that location's stock. *Counts:* a location in the scope (`scope.location`, stored in `ext_sia_counts.location_id`) covers the products stocked there and expects their stock there; applied there.
  - *Transfers:* `POST /transfers` and a Transfer tab on Adjustments. Its two moves lower and then restore WooCommerce's total, so the ledger records both; run inside the ledger context they become `transfer_out` (source location) and `transfer_in` (destination) under one event, `ref_type` transfer, `ref_id` the other location.
  - *Reports and ledger:* location names through `ext_sia_location_label`; ledger rows carry `location`, the ledger filter lists locations.
- **Composite / Bundles / Subscriptions:** a sale, cancel, refund or order edit line of a component gets `ref_type` composite or bundle and `ref_id` = the parent order line (`wc_cp_get_composited_order_item_container()`, `wc_pb_get_bundled_order_item_container()`); a line of a subscription's parent, renewal, resubscribe or switch order gets `ref_type` subscription and the subscription id. A reference already set is kept. Subscriptions' 0-quantity items (synced, switched) are already respected because the sale capture reads the final quantity.
- **Deferred by the user (2026-12-15):** the Barcode & QR Code plugin (to resolve its labels in counts and adjustments; until then codes resolve by SKU, GTIN and the `ext_sia_product_lookup` filter) and the Product Bundles zip (its helper is used only if it exists, not yet verified).
- **No DB change.**

### 5.16 Retention, uninstall, privacy, multisite and status decisions (M15)

- **Retention (`Services/Retention/RetentionService`):** "Keep history: for a set period" (at least 12 months, default "Forever"). Daily (Action Scheduler `ext_sia_retention_run`, only while on), a few months per run, oldest first: a month's movements per product and location are written to `ext_sia_period_totals` (opening, sales, cancellations, refunds, receipts, adjustments, counts, transfers, other, not explained, closing, each in units and at cost, plus cost changes, a no-cost flag and the number of lines; DB version 10 adds the columns the period report needs), and only then are the month's lines deleted. Action `ext_sia_retention_month_trimmed`.
- **Reports after trimming:** `StockAsOf` uses the latest month total when no kept line is before the moment (closing of a month that has ended, opening of the month the moment falls in); `PeriodReport::movements()` adds the totals of months that lie wholly inside the range. Result (tested): every whole-month period report, every two-month report across the cutoff and every month-end stock and value are the same before and after trimming. Lost by design: single lines, reasons, users, figures inside a trimmed month, and shrinkage / ledger detail for those months.
- **Uninstall (since M1, extended; changed 2026-12-31, 5.23):** always keeps history; it only removes scheduled actions, on every site of a network. Deleting a site on a network drops its tables (`wpmu_drop_tables`). New sites get the tables (`wp_initialize_site`). Tables use the site prefix, so each site has its own history.
- **Privacy (`Services/Privacy/PrivacyService`):** exporter lists the user's stock changes (paged 200), price and cost changes, alert reviews and scheduled reports sent to their address. Eraser: user id → 0 (or NULL) in every table that stores one, the user's email, login and name replaced by "[removed]" in the notes of their own lines and reviews, their address taken off scheduled reports, saved views deleted; quantities, dates and reasons stay (`items_retained`). Suggested privacy policy text added.
- **Status (`Services/Status/StatusReport`):** a "Stock Audit for WooCommerce" section on WooCommerce → Status (included in the copied report) and Site Health → Info: version, DB version, ledger lines (an estimate, so millions are not counted on every view), oldest line, retention, rebuild, database check, overdue and failed background jobs, export folder, active integrations. Site Health tests: tables up to date (critical if not), background jobs overdue by more than 30 minutes (recommended), export folder writable and closed (recommended).

### 5.17 Translations, QIT readiness, reviewer flows and demo data decisions (M16)

Decided with the user on 2026-12-15: a complete `.pot` plus two sample languages (not 20 now); local checks instead of QIT (the user runs QIT with their WooCommerce.com account); the 8 reviewer flows as written instructions checked by hand, no Playwright download (Playwright tests were added later, in testing phase 5: see N15).

- **Translations:** `languages/stock-audit-for-woocommerce.pot` (936 strings) from PHP and the **built** scripts, so the script translation files are named for the files WordPress loads. `npm run i18n` = build, `makepot`, `wp i18n update-po`, `make-mo`, `make-json`. Sample `fr_FR` and `ur`: 486 strings each (the whole count screen, menus, labels and buttons; longer help texts fall back to English), placeholders checked; `.po`, `.mo` and two script JSON files each. Checked: French on PHP and React screens in the browser, Urdu from its `.mo`.
- **Bundle name:** the admin bundle is now `build/admin-app.js` (was `admin.js`): WP-CLI `make-json` treats a file ending in "min.js" as minified and wrote the admin translations for a non-existent `build/a.js`. The script handle is unchanged.
- **Local QIT-like checks (all pass):** Plugin Check 2.1.0 (activated only for the run): its 3 errors were development files now kept out of the release (`.phpunit.result.cache` added to `.distignore`; `phpunit.xml.dist` and `phpcs.xml.dist` were already excluded); readme short description shortened. PHPCompatibilityWP for PHP 7.4–8.4: no findings. Full suite on PHP 8.2 and 8.3; with HPOS on (the site) and off (`EXT_SIA_TEST_HPOS=off|on` forces the order storage for the test process only). PHP 8.1 and 8.4 here have no `mysqli`, so they get the static check only; PHP 7.4 is not installed (static check only).
- **Plugin Check warnings left for the user:** about 250 "not prefixed" warnings, because Plugin Check does not take the 3-letter `sia` / `SIA` prefix that CLAUDE.md rule 5 sets (it flags even `$sia_alert`); about 120 "unescaped DB parameter" warnings for table names built into SQL (prepared values, table names from class constants). The prefix warnings were resolved by the prefix change, §5.18.
- **Reviewer flows:** `readme.txt` rewritten to lead with counts, reasons and shrinkage (SPEC 10), with step-by-step testing instructions for the 8 flows, WP-CLI commands and FAQ. Flow 1 was done in the browser exactly as written and flow 7 checked with the demo data; the other flows use screens checked in their own modules, and every button the instructions name exists with that wording.
- **Demo data:** `wp ext-sia demo --user=admin` / `wp ext-sia demo --remove` (`Services/Demo/DemoSeeder.php`, `Cli/DemoCommand.php`) through the real flows; no alert is sent while seeding; everything is marked and removable.

### 5.18 Prefix change from `sia` to `ext_sia` (2026-12-15)

Why: Plugin Check 2.1.0 ignores prefixes shorter than 4 characters (`Prefix_Scanner`: `strlen( $item ) >= 4`), so the 3-letter `sia` counted as no prefix (~250 warnings). The user chose `ext_sia`; plan and options in `docs/PREFIX-CHANGE-PLAN.md`; CLAUDE.md rule 5 updated.

- **Names now:** namespace and constants `EXT_SIA` (`plugin.json` namespace, `EXT_SIA_VERSION` …); functions, hooks, options, meta, tables, capabilities, role, Action Scheduler hooks `ext_sia_…` (group `ext_sia`); page slugs, script/style handles, CSS classes, export folder `ext-sia-…`; REST `ext-sia/v1`; WP-CLI `wp ext-sia …`; JS globals `EXT_SIA_admin` / `EXT_SIA_count`; webhook header `X-EXT-SIA-Signature` and events `ext_sia.alerts` / `ext_sia.alerts.digest`; cost-source header `X-EXT-SIA-Cost-Source`. Capabilities keep SPEC 7.10's names with the new prefix (`ext_sia_view_ledger` …). Bundled dompdf rebuilt by Strauss under `EXT_SIA\Vendor`.
- **How:** one script with a fixed list of rules (word-boundary matches only, no free search and replace), then a search for anything left and for doubled prefixes. Test product names such as "SIA report A" are labels and stay.
- **Existing data (DB version 11):** `Core/PrefixMigration.php` runs first in `Installer::install()` and in the uninstall cleanup, only while the old option `sia_db_version` exists. It renames the 13 tables (an empty new table created before the move is dropped, old data wins), moves 7 options (keeping autoload), product meta `_sia_cost` / `_sia_demo` (products only), order meta `_sia_demo` through `wc_get_orders()` (HPOS safe), user meta `sia_saved_views`, capabilities on every role and single user, Stock Counter users to the new role, removes the old role, cancels the old group's scheduled actions and renames the export folder. Cached transients are left to expire; unfinished export cursors are removed. Test: `PrefixMigrationTest`.
- **PHPCS:** prefixes `ext_sia` / `EXT_SIA`. With a valid prefix the sniff now really runs (with `sia` it stopped at "short prefix"); WooCommerce's own email hooks fired by our email templates carry a marked ignore, and tests (which fire WooCommerce hooks on purpose) are excluded from that sniff.
- **Result:** Plugin Check on the shipped files: 0 errors, 0 prefix warnings (was ~250). Left: 122 "unescaped DB parameter" warnings (table names from class constants, unchanged since M16) and 11 direct-query warnings on multi-line `$wpdb` calls whose ignore comment sits on another line. Dev site moved with every row (39 ledger lines, counts #73 and #437, 8 costs, 4 demo orders, 5 options).

### 5.19 Barcode labels built in (2026-12-15)

The user chose to print barcode labels from Stock Audit itself instead of depending on the Barcode & QR Code plugin ("khud ke banalo").

- **Where:** `Services/Labels/Code128.php` (encoder), `Services/Labels/LabelSheet.php` (codes, sources, download, products bulk action), template `pdf/labels.php`. Served by `admin-post.php?action=ext_sia_labels` with nonce `ext_sia_labels`, like the count sheet.
- **Symbology:** Code 128 (ISO/IEC 15417), set B for text, set C for runs of digits (4 or more, odd last digit in set B), check symbol mod 103, 10-module quiet zones. No QR code: one 1D code is read by every USB/Bluetooth scanner and by the count screen's camera (BarcodeDetector / zxing).
- **Code on the label:** SKU, else global unique id (GTIN/UPC/EAN/ISBN), each only if printable ASCII and `findByCode()` gives back the same product; else `SIA-<product id>`. A code needing bars narrower than 0.19 mm on the chosen label also falls back to `SIA-<id>`. `findByCode()` resolves `SIA-<id>` (case-insensitive) after SKU and GTIN, before the `ext_sia_product_lookup` filter. Filter `ext_sia_label_code` for another code (must scan back).
- **Sources:** a count (its lines, optional section; counters only their own counts and lines, same rule as the count sheet via `CountSheetPdf::visible()`); an adjustment or goods receipt (receipts link with one label per unit added); products picked on Products → All Products, bulk action "Print stock labels" (variable products → their variations). Permissions: count labels `ext_sia_count_stock` or `ext_sia_approve`; adjustment and product labels `ext_sia_adjust_stock` or `ext_sia_approve`.
- **Sheets:** A4 24 (3 × 8, 70 × 37 mm), A4 21 (3 × 7, 70 × 42.3 mm), A4 40 (4 × 10, 52.5 × 29.7 mm), US Letter 30 (Avery 5160 size). Filter `ext_sia_label_layouts`. Options `skip` (labels already used on the first sheet), `copies` (1–100), max 2,000 labels per PDF. Labels sit at fixed mm positions; no page numbers.
- **PdfWriter:** third argument `$settings` (`paper`, `page_numbers`); existing callers unchanged.
- **Barcode drawing:** an SVG data URI per label (dompdf's php-svg-lib draws it as vectors). Checked by rendering PDFs to PNG and decoding with zxing-cpp; measured bar widths match the encoder.
- **Not done:** right-to-left names (Urdu, Arabic) print with unjoined letters, a dompdf limit shared with the other PDFs.

### 5.20 Count page in normal WordPress admin style (2026-12-17)

The owner saw the count page (`admin.php?page=ext-sia-count`) render bare: no admin menu, a plain "Signed in as" line and an unstyled list of counts. He asked for it to look like the plugin's other pages and said React is not needed there ("mujhe react ke koi khas need nhe he, ap isko normal baqi plugin ke trah design karlo").

- **Why it looked bare:** by design (C4 and SPEC 11 "a separate lightweight React page that works full-screen on phones"). `CountScreenController::bodyClass()` added `ext-sia-count-screen`, and `count.scss` hid `#adminmenumain`, `#wpfooter`, admin notices and, on phones, the admin bar. The React picker drew its own minimal header.
- **Decision (owner's request, changes C4 for this one screen):** the count page is PHP-rendered standard admin markup (`.wrap`, `h1.wp-heading-inline`, `page-title-action`, `notice`, `postbox`, `widefat striped` tables, `subsubsub`, `button`), with the admin menu, admin bar and footer kept on every screen size. SPEC 11's "full-screen" is dropped for this page; everything else in SPEC 7.3 stays (phone and tablet browser, large touch targets, offline queue and retry, camera/USB/Bluetooth scanning, tally and quantity modes, blind mode, recounts).
- **Files:** `Controllers/CountScreenController.php` (page data, no body class), templates `count/screen.php`, `count/list.php` (counts table), `count/counting.php` (scan box, lines table, quantity dialog), `count/line-row.php`. The `count` bundle is plain JavaScript (no React; dependencies `wp-api-fetch` and `wp-i18n` only): `src/count/index.js`, `Scanner.js` (BarcodeDetector, else the zxing chunk loaded on demand), unchanged `OfflineQueue.js` and `feedback.js`. `CountPicker.js` and `CountScreen.js` removed.
- **Server-side lines:** the first paint comes from PHP (all of the user's lines, 500 per query, up to 40 pages); the script refreshes every 20 seconds while nothing waits to be sent. The page uses the counter view for everyone, so approvers see a blind count as a counter does. New REST argument `view=counter` on `GET /counts/{id}/lines` gives that view to approvers.
- **Access:** `CountSession::visibleTo( $id, $user_id )` (approvers: any count; others: counts the REST list shows them). A count the user may not open, or a bad id, shows the list with an error notice.
- **Reference pattern:** the reference plugin renders its admin screens in PHP templates through `View`; this page now follows that pattern. No new pattern.

### 5.21 All admin pages without React (2026-12-17)

After the count page (5.20) the owner asked to remove React from the whole plugin ("i want to remove all react work here").

- **Decision (owner's request, replaces C4's React part):** every admin page is rendered in PHP with standard wp-admin markup, like the reference plugin's screens: `.wrap`, `h1.wp-heading-inline`, `nav-tab-wrapper` tabs, `subsubsub` views, `tablenav` with `tablenav-pages` paging, `widefat striped` tables, `notice`, `button`, `<dialog>` for small forms. All features stay; the REST routes are unchanged and remain the only write path.
- **Files:** `Controllers/Admin/{AdminUi,LedgerPage,AdjustmentsPage,CountsPage,ReportsPage,AnomaliesPage,ToolsPage}.php`; templates `view/adminhtml/templates/admin/{ledger,adjustments,counts,reports,anomalies,tools,parts}/`. `BackendController::pageClass()` maps each page key to its class; `renderPage()` calls its `render()`. `templates/app/root.php` and the React sources (`src/admin/pages/`, `components/`, `api.js`, `filters.js`, `countLabels.js`) are removed.
- **Reads:** a page calls its REST route in-process (`AdminUi::rest()`, `rest_do_request()` as the current user), so the page shows exactly what the API returns, with the same permission checks. Filters, sorting, tabs and paging are GET parameters (links can be shared and bookmarked).
- **Writes:** generic behaviours in `src/admin/behaviors.js`: a form or button with `data-rest="METHOD /path"` sends JSON through `apiFetch` (the `wp_rest` nonce), shows errors in the form's `.ext-sia-form-error`, then reloads and shows the success text as a notice (`data-success`, `data-then`, `data-confirm`). Dialogs open with `data-open`. Page-specific scripts: `adjust.js`, `transfer.js`, `adder.js`, `count-form.js`, `count-detail.js`, `anomalies.js`.
- **Charts:** the shrinkage trend is a server-drawn SVG (bars are links to the ledger lines) with a table version under `<details>`.
- **Enhanced selects:** WooCommerce's own `selectWoo` and `woocommerce_admin_styles` handles (VERIFY-NOTES 5.21).
- **Nothing kept in React:** no block editor or block checkout UI in the plugin needed it. `@wordpress/scripts` stays only as the build tool.
- **Reference pattern:** PHP templates through `View`, as in the reference plugin. New pattern only in the small `data-rest` JS layer (noted under N1).
- **Design polish (2026-12-17, owner: "iske design ache kro button ke color etc alignment etc sabh kuch"):** shared building blocks in `admin.scss`: `.ext-sia-filter-box` (white box, `__grid` of label-above `.ext-sia-field` cells, Apply in the last cell), `.ext-sia-tablenav` (views left, totals and Export right), `.ext-sia-form-row` and `.ext-sia-form-actions`. Exports are one menu per page: `AdminUi::exportMenu( $groups, $row )` renders `admin/parts/export-buttons.php` as a native `<details>` menu with small buttons per report (`AdminUi::exportButtons()` wraps it for one report); `behaviors.js` closes it on an outside click, Escape or a format click. Only one `button-primary` per screen. New pattern: the `<details>` export menu (the reference plugin has no export UI); E2E `08-period-export.spec.js` opens it before choosing a format.

### 5.22 Own storage locations (2026-12-30)

The owner does not want transfers to depend on Extendons Multi Locations ("mujhe Extendons Multi Locations pr depended nhe hona"). Asked and decided on 2026-12-30: own locations; outside stock changes go to the default location; per product, Extendons and own locations can both run; locations are set up on a Locations page and on the product screen.

- **What it is:** simple storage locations (where the stock sits). Stock Audit does not choose a location at checkout. WooCommerce's stock stays the product's total.
- **Default location = no location.** Each product's default location is the "no location" bucket (`location_id` NULL), so sales, refunds, the product screen, REST, imports and other plugins need no change: they land in the default location as before. Default stock = WooCommerce stock − the sum of the product's other locations. It is labelled "Default location" while own locations exist.
- **Locations** are posts of a private post type `ext_sia_location` (no UI of WordPress's own; managed on Stock Audit › Stock Locations). Post ids keep them apart from Extendons location ids in `location_id`.
- **Stock per location:** product meta `_ext_sia_location_stock` = `{ location id: qty }` (other locations only). A key stays at 0 so the product stays "kept there" for counts.
- **One system per product:** a product with Extendons' "Use Multi Inventory" on is Extendons' (as in 5.15); every other stock-tracking product can use own locations. `StockChanger::locationsFor()` (filter `ext_sia_product_locations`) says which locations a product may use; adjustments and transfers refuse others.
- **Changes at a location** (adjustment, goods received, count, undo): WooCommerce's stock changes by the same amount (one ledger line tagged with the location), then the meta. A location never goes below 0.
- **Transfers:** own transfers do not change WooCommerce's stock. They write a `transfer_out` and a `transfer_in` line under one event, the same shape as Extendons transfers (total → total − qty → total), so chains, verify and stock as of a date read them unchanged. Default ↔ location transfers use location 0 in the form and REST (`from` / `to`).
- **Product screen:** the Inventory tab shows each location's stock; editing a location there moves stock between it and the default location (recorded as a transfer, no reason needed; the product total does not change). Variations get the same fields.
- **Counts:** a count at an own location covers the products kept there and expects that location's stock; a count without a location stays a whole-store count.
- **Files:** `PostTypes/LocationPostType.php`, `Services/Locations/OwnLocations.php` (stock, filters, transfers), `Services/Locations/LocationRepository.php`, `Controllers/Admin/LocationsPage.php`, template `admin/locations/page.php`, REST `POST /locations`, `PUT|DELETE /locations/{id}` in `Controllers/Rest/LocationsController.php`, product fields in `Controllers/ProductLocationsController.php` + `product/location-fields.php`.
- **Reference pattern:** the post type follows the reference plugin's `PostTypes/SmartTemplatePostType.php` (`SLUG()`, `registerPostType()`, `show_ui` false). No new pattern.

### 5.23 No "Remove all data on uninstall" (2026-12-31)

The owner asked to remove the Uninstall setting ("mujhe ye feature nhe chahiye").

- **Decision:** the setting and the Settings › Stock Audit › Uninstall section are gone. Deleting the plugin always keeps the tables, settings, saved views, fallback cost meta, export files, capabilities and the Stock Counter role; it removes only the scheduled actions (every site on a network). An old `uninstall.remove_data` value left in the settings option is ignored.
- **Why it is safe:** SPEC's own rule "never lose history on uninstall"; reinstalling continues the same ledger. A store that really wants the data gone drops the `{prefix}ext_sia_*` tables and `ext_sia_*` options itself.
- **Files:** `Etc/Configs.php` (section and field removed), `Core/Uninstaller.php` (delete path removed), `uninstall.php`, `readme.txt`, `InstallerTest` (`test_uninstall_keeps_history` replaces the removal test and its table backup helpers).

### 5.24 Help tips across the plugin (2027-01-01)

The owner asked for tooltips ("implement tool tip"; scope chosen: the whole plugin).

- **Markup:** WooCommerce's own help tip, `wc_help_tip()` (a "?" icon; the text shows on hover and on keyboard focus; `aria-label` for screen readers). `AdminUi::tip()` / `tipHtml()` wrap it; templates call `\EXT_SIA\Controllers\Admin\AdminUi::tip( __( '…' ) )`.
- **Script:** plugin pages enqueue WooCommerce's tipTip (`wc-jquery-tiptip`, else `jquery-tiptip`) and `src/admin/tips.js` starts it (VERIFY-NOTES 5.23). Settings, product and order screens use WooCommerce's own start.
- **Settings:** every field's help text moved from a paragraph under the field to a tip next to the label (`'tooltip'` in `Etc/Configs.php`; the renderer already supported it). This also removes the cut-off description seen at about 1440 px.
- **Where:** ledger filters, column headings and the correction dialog; adjustment form, preview columns, list columns and transfer fields; the location picker; count lines, list, plan and detail; report summary tiles, filters and columns (shrinkage, variance, valuation, period); Stock Locations; Tools; the anomaly review note; the product screen's default location. Form fields that already had a visible description kept it.
- **Reference pattern:** the reference plugin's settings renderer has the `tooltip` key with WooCommerce's help tip; the same markup is used on the pages. No new pattern.

### 5.25 Stock Clerk role (2027-01-01)

Owner: "se default banalo take admin khud ye kise ko bhe assign kr sake" (a clerk role like the one in the demo, ready to assign). Beyond SPEC 7.10, which has only Stock Counter.

- `Capabilities::roles()` creates `ext_sia_stock_clerk` "Stock Clerk" next to Stock Counter: `read`, `view_admin_dashboard` (WooCommerce's capability that lets a user without `edit_posts` into wp-admin), view ledger, adjust stock, count. No approve, no settings, so adjustments over the thresholds wait for a manager. DB version 12 so existing sites get the role on upgrade; uninstall keeps it (5.23).
- Users who cannot open the WooCommerce menu (`edit_others_shop_orders`) get the plugin pages under a top-level "Stock Audit" menu whose slug is the first page they may see. Under WooCommerce, WordPress made that page the menu parent, WooCommerce's `menu_order_count()` removed it from the list, and WordPress 7.2's `wp_admin_page_exists()` answered it with 404 (VERIFY-NOTES 5.24). Administrators and shop managers keep the pages under WooCommerce.
- After login a user with the ledger but without `edit_posts`/`manage_woocommerce` starts on the Stock Ledger instead of the profile screen or My account.

### 5.26 Roles settings section (2027-01-01)

Owner: "jo jo roles is plugin se related hen wo setting me", choice "Checkbox table".

- WooCommerce › Settings › Stock Audit › Roles (`Controllers/Admin/RolesSettings.php`, `admin/settings/roles.php`): every role (the plugin's first, then WordPress's), its number of users, and a checkbox per capability (View ledger and reports, Change stock, Count stock, Approve, Settings and tools) with help tips. Rendered and saved inside WooCommerce's settings form (its nonce); `WooSettingsTab` hands the `roles` section to this class.
- Stored on the roles (`add_cap` / `remove_cap`), not in the plugin settings. Saving needs `ext_sia_manage_settings` and `promote_users`; others see the table read-only. Administrators' boxes are fixed, and nobody can take "Settings and tools" from their own role.
- After the first save the option `ext_sia_roles_edited` is set and `Capabilities::add()` no longer gives the default capabilities back on upgrade; a deleted plugin role is still created again.
- `CountScreenController::allowAdminAccess()` now lets any user with a plugin capability into wp-admin (it was count-only users), so a role such as Customer given a permission here reaches the plugin's pages instead of My account.

## 6. Open questions (gaps in SPEC, not reference conflicts) — all decided, see 5.1

- **Q1** Background exports need a job record (status, file path, owner, expiry). SPEC 11.2 has no table for it. Proposal: add `ext_sia_exports`.
- **Q2** Saved views (7.1): store per user in user meta `ext_sia_saved_views` (no new table). OK?
- **Q3** SPEC 7.10 does not say which capability may **create** a count or adjustment plan; proposal: create = `ext_sia_count_stock` + `ext_sia_adjust_stock`, approve/apply/undo = `ext_sia_approve`.
- **Q4** Our own cost field `_ext_sia_cost` (7.6) is post meta — shown only when core COGS is off. Confirm.
- **Q5** Rebuilt history default depth: 12 months (SPEC). Rebuild starts automatically on activation in background — confirm it should not wait for a click.

---

## 7. Build order (SPEC 12) with acceptance criteria

Every module ends with: `php -l` on changed files, `composer phpcs`, unit/integration tests for that module, `docs/PROGRESS.md` updated, report, stop. Criteria marked *(derived)* come from the SPEC 7 feature bullets because that section has no explicit acceptance list.

### M1 — Skeleton, tables, migrations, capabilities, HPOS/blocks
Files: main file, `plugin.json`, `Plugin.php`, `Core/*`, `Core/Installer.php`, `Core/Capabilities.php`, all `Models/*::createTable()`, `uninstall.php`, `Etc/Configs.php` (empty sections), tooling (N11), `docs/VERIFY-NOTES.md` started.
Acceptance *(derived from 7.10, 7.12, 11.1–11.2)*:
- Activates only with WooCommerce; deactivates with a notice if WooCommerce is removed.
- All 12 (+Q1) tables created with the SPEC columns and indexes; re-running install is a no-op; bumping `ext_sia_db_version` upgrades on next `init`.
- Admins and shop managers get all five caps; "Stock Counter" role exists with only `ext_sia_count_stock` (+ `read`).
- HPOS and cart/checkout blocks compatibility declared; no compatibility warning in WooCommerce → Status → Features.
- Multisite: each site gets its own tables on activation (network activation loops sites).
- PHPCS clean, PHPUnit bootstrap runs.

### M2 — Ledger writer and source detection
Acceptance (SPEC 7.1):
- A sale, cancel, refund with restock, admin order item edit, product screen edit, quick edit, bulk edit, REST update, CSV import, WP-CLI update and a third-party plugin calling `wc_update_product_stock()` each produce exactly one ledger line with the correct source.
- A direct `update_post_meta( $id, '_stock', … )` produces a line with source "Direct meta write".
- Running balance on every line matches the product's live stock after the line.
- No line can be edited or deleted through the UI, REST or WP-CLI; corrections create a new line linked to the original.
- Variations have their own ledger and appear grouped under the parent.
- Changes from one request are grouped as one event; status / manage-stock / backorder changes recorded.
- Checkout writes exactly one prepared INSERT per order line (11.3 performance rule).

### M3 — Reasons and manual-change prompts
Acceptance (SPEC 7.2):
- Default reasons seeded; custom reasons with direction, shrinkage, note/photo required, archive (not delete if used).
- Saving a product with a changed stock quantity and no reason is blocked when the reason is required for that role, with a clear inline message; nothing is saved.
- Product screen, variation, quick edit, bulk edit, REST and WP-CLI accept reason + note; `ext_sia_reason_required` filter honoured.

### M4 — Price and cost history; cost source
Acceptance *(derived from 7.6, 7.7, 11.4)*:
- Regular, sale, sale dates and cost changes on products and variations recorded with who, when, source.
- Cost read from core COGS when enabled; `_ext_sia_cost` fallback shown only when COGS is off.
- Every ledger line stores `unit_cost` and `unit_price` at write time; changing cost later does not change past lines.
- Missing cost → value at selling price with the gap flagged.

### M5 — Ledger UI
Acceptance *(derived from 7.1)*:
- Filters by product, SKU, category, source, reason, user, order, location, dates; filters live in the URL; saved views.
- History panel on product and each variation; "Stock movements" box on orders (HPOS and legacy screens).
- No edit/delete controls anywhere; "Correct" creates a linked correction line.
- Filtered page < 2 s on 1M lines (13 load target).

### M6 — Adjustments, goods received, approval, undo
Acceptance (SPEC 7.2):
- Adjustment screen: set/add/remove for any number of products with one reason and a preview.
- Bulk edit of 1,000+ products with a reason completes in background batches and shows as one grouped event.
- An adjustment above the approval threshold is held as "Pending approval" and changes no stock until approved.
- Undoing a bulk adjustment reverses only the adjustment's own deltas; sales made since stay counted.
- Goods received by scan or hand with supplier + reference; transfers recorded as paired out/in when Multi Locations is active.

### M7 — Counts
Acceptance (SPEC 7.3):
- Two counters scanning the same session at the same time never lose a scan or double count a line.
- In blind mode no expected quantity reaches the counter's browser (not in HTML, JSON or JS).
- A sale during a count does not show as a loss after apply.
- Camera scanning works in current Chrome (Android) and Safari (iOS) without installing anything.
- Undo of any past applied count (not only the last) produces correct final stock.
- Lifecycle Draft → Open → Counting → In review → Awaiting approval → Applied → (Undone) / Cancelled enforced; full/partial/cycle, ABC plans, scheduling, assignment, tally/quantity modes, pause/resume, recount rules, partial approval, PDF count sheets with later entry, offline queue + retry.

### M8 — Variance report
Acceptance (SPEC 7.4): totals on screen equal the sum of exported lines; accuracy % = lines with zero difference ÷ lines counted (also value accuracy); per-line units/cost/retail; totals by category, location, counter; reason per difference (default "Count correction"); per-product count history; CSV/Excel/PDF.

### M9 — Period report, stock as of a date, valuation
Acceptance *(derived from 7.1, 7.6)*: opening + sales + refunds + receipts + adjustments + transfers = closing, in units and at cost, per product/category/store and per location; stock and value as of any past date equal replaying the ledger to that date; valuation at cost and retail with missing-cost gaps flagged.

### M10 — Shrinkage dashboard
Acceptance (SPEC 7.5): every figure on the dashboard links to a filtered ledger view whose total equals that figure; shrinkage = lines whose reason counts as shrinkage (incl. reducing count corrections); rate vs sales; previous-period comparison; top products/categories; monthly trend.

### M11 — Anomalies, direct DB check, alerts
Acceptance *(derived from 7.1, 7.8)*: a raw SQL change to `_stock` is detected by the next background check and written as source "Unknown / direct database change" with a flag; each rule in 7.8 fires on a seeded case and links to its evidence lines; flags can be reviewed with a note; email/Slack/webhook immediate and daily/weekly digest; variance alerts on counts; no outbound calls except merchant-entered URLs.

### M12 — Rebuilt history
Acceptance *(derived from 7.1 "Rebuilt history")*: runs once in background on activation with progress, re-runnable from Tools/CLI; sale and refund lines only, each `is_rebuilt = 1`; opening balance worked back from today's stock and shown as "Rebuilt opening balance"; configurable depth (default 12 months) or skipped; handles translated note wording and falls back to order items + status history.

### M13 — Exports and scheduled reports
Acceptance *(derived from 7.9)*: ledger, period, variance, shrinkage, valuation, price history as CSV, XLSX, PDF; no row limit, built in background with a download link; scheduled reports emailed to people or roles.

### M14 — Integrations
Acceptance *(derived from 7.12, 11.5)*: with Multi Locations active, ledger lines carry `location_id`, counts per location, transfers paired under one `event_id`; Barcode & QR labels resolve in counts and adjustments; Bundles/Composite/Subscriptions component stock lines linked to the parent order line via `order_item_id`; each integration is inert when its plugin is absent.

### M15 — Retention, uninstall, privacy, multisite, status
Acceptance *(derived from 7.11, 7.12)*: retention trims old lines into `ext_sia_period_totals` and reports for trimmed periods still match; uninstall keeps history by default and removes everything only when chosen (all sites on multisite); privacy export lists a user's entries and erase removes user details but keeps quantities; separate history per site; WooCommerce Status section and Site Health tests present.

### M16 — Translations, QIT, reviewer flows, demo data
Acceptance *(derived from 7.12, 10, 13)*: `.pot` complete, ≥ 20 locales (PHP + JS); QIT activation, security, E2E (8 reviewer flows) pass; PHP 7.4–8.3 (verify range) and HPOS on/off matrix pass; demo seeder with sample history, a finished count and shrinkage; reviewer testing instructions in `readme.txt`.
