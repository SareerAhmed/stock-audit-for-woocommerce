# Final review — Stock Audit for WooCommerce 1.0

Testing phase 9, 2026-12-16. One row per feature in SPEC section 7. "How verified"
names the PHPUnit test (class::method) or the phase in `docs/TESTING-PROGRESS.md`
where it was checked. Status:

- **done**: built and checked by an automated test or a recorded run.
- **done, local run**: built; the check exists but needs the owner's laptop (browser
  download or a paid plugin is not available in the test session).
- **partial**: built, with a gap described in the row and listed at the end.

Test totals at the end of phase 9: 178 tests (172 run, 6 skip themselves because
WooCommerce Multi Locations Inventory and WooCommerce Subscriptions are paid plugins
that are not installed here), 0 failures, on PHP 7.4, 8.1 and 8.3, WordPress 7.1 and
7.2, WooCommerce 11.2 and 11.3, HPOS on, off and with sync, single site and multisite.

## 7.1 Stock ledger

| Feature | Status | Main file | How verified |
|---|---|---|---|
| Every change recorded with before, change, after, date, user, source, reason, note, reference | done | `Services/Ledger/LedgerWriter.php` | `InstallerTest::test_ledger_matches_spec`, `StockCaptureTest::*` |
| Checkout and order status changes | done | `Controllers/StockCaptureController.php` | `StockCaptureTest::test_sale_writes_one_line_per_order_line`, `test_sale_uses_one_insert_per_order_line` |
| Cancelled and failed orders | done | same | `StockCaptureTest::test_cancel_returns_stock_in_one_line`, `test_failed_order_returns_stock` |
| Refund with restock | done | same | `StockCaptureTest::test_refund_with_restock` |
| Admin order item edits | done | same | `StockCaptureTest::test_admin_order_item_edit` |
| Product screen, quick edit, bulk edit | done | `Controllers/ProductController.php` | `StockCaptureTest::test_product_screen_edit`, `test_quick_edit`, `test_bulk_edit_groups_lines_in_one_event` |
| REST API with key description | done | `Services/Ledger/SourceDetector.php` | `StockCaptureTest::test_rest_update_names_api_key` |
| CSV import with file name | done | same | `StockCaptureTest::test_csv_import_tags_file_name` |
| WP-CLI | done | same | `StockCaptureTest::test_wp_cli_update` |
| Scheduled tasks | done | same | `StockCaptureTest::test_scheduled_action` |
| Other plugins, by plugin name | done (bug 14 fixed in phase 9) | `Services/Ledger/PluginResolver.php` | `StockCaptureTest::test_third_party_plugin_is_named`, `test_third_party_plugin_is_shown_by_name` |
| Direct `_stock` meta writes | done | `Controllers/StockCaptureController.php` | `StockCaptureTest::test_direct_meta_write` |
| Direct database changes (background check) | done | `Services/Anomalies/DirectDbCheck.php` | `AnomaliesTest::test_direct_database_change`, `test_direct_database_check_with_location_lines` |
| One request grouped as one event | done | `Services/Ledger/EventGrouper.php` | `StockCaptureTest::test_bulk_edit_groups_lines_in_one_event`, `AdjustmentsTest::test_large_adjustment_runs_in_batches_as_one_event` |
| Period view (opening, sales, refunds, receipts, adjustments, transfers, closing) | done | `Services/Reports/PeriodReport.php` | `StockReportsTest::test_period_report_balances` |
| Stock and value as of any date | done for stores without locations; partial with Multi Locations | `Services/Reports/StockAsOf.php` | `StockReportsTest::test_stock_as_of_replays_the_ledger`; location balances: Waiting item 1 |
| Stock status, manage stock, backorders recorded | done | `Controllers/StockCaptureController.php` | `StockCaptureTest::test_setting_changes_are_recorded` |
| History rebuilt from order notes | done | `Services/History/HistoryRebuilder.php` | `HistoryRebuildTest::*` (5 tests) |
| No edit or delete; corrections link to the original | done | `Services/Ledger/Correction.php` | `StockCaptureTest::test_corrections_link_to_original`, `test_ledger_writer_is_append_only`, `LedgerUiTest::test_rest_correction` |
| Filters, saved views, filters in the URL | done | `Services/Ledger/LedgerQuery.php`, `SavedViews.php` | `LedgerUiTest::test_each_filter`, `test_saved_views`, `test_ledger_page_and_links`; browser: phase 5 |
| Product history panel and order "Stock movements" box | done | `Controllers/ProductController.php`, `OrderController.php` | `LedgerUiTest::test_product_history_panel`, `test_order_stock_movements_box` |
| Bundles, composites, kits linked to the parent order line | done | `Services/Integrations/OrderItemLinks.php` | `EdgeCasesTest::test_bundled_items_link_to_their_bundle` (Product Bundles itself not installed; the links are tested with the same order item meta) |
| Running balance matches live stock | done | `Services/Ledger/IntegrityCheck.php` | `StockCaptureTest::test_running_balance_matches_live_stock`, `IntegrityCheckTest::*`, `wp ext-sia verify` after every phase |
| Variations have their own ledger under the parent | done | `Services/Ledger/LedgerQuery.php` | `StockCaptureTest::test_variation_has_own_ledger_under_parent` |

## 7.2 Reason codes and adjustments

| Feature | Status | Main file | How verified |
|---|---|---|---|
| Default and custom reasons, archive not delete | done | `Services/Reasons/ReasonRepository.php` | `ReasonsTest::test_default_reasons_are_seeded_once`, `test_custom_reason_fields_and_validation`, `test_used_reason_is_archived_not_deleted` |
| Reason asked on product screen, quick and bulk edit, required per role | done | `Services/Reasons/ReasonPolicy.php` | `ReasonsTest::test_product_screen_without_reason_saves_nothing`, `test_quick_edit_without_reason_is_stopped`, `test_bulk_edit_rules_and_notice`, `test_role_without_requirement_saves_without_reason` |
| Reason and note through REST and WP-CLI | done | `Controllers/Rest/`, `Cli/AdjustCommand.php` | `ReasonsTest::test_rest_product_update_with_reason`, `test_wp_cli_update_with_reason` |
| Adjustment screen: set, add, remove, preview, no product limit | done | `Services/Adjustments/AdjustmentService.php` | `AdjustmentsTest::test_set_add_remove_with_one_reason`, `test_preview_and_line_errors`, `test_large_adjustment_runs_in_batches_as_one_event` |
| Goods received by scan or by hand | done | same | `AdjustmentsTest::test_goods_received_by_code` |
| Transfers between locations | done, local run | `Services/Adjustments/TransferService.php` | `IntegrationsTest::test_transfers` (skips without Multi Locations) |
| Approval above a quantity or value | done | `Services/Adjustments/ApprovalPolicy.php` | `AdjustmentsTest::test_threshold_holds_until_approved`, `test_value_threshold` |
| Undo a bulk adjustment, keeping later sales | done | `Services/Adjustments/AdjustmentService.php` | `AdjustmentsTest::test_undo_keeps_later_sales` |

## 7.3 Stock counts

| Feature | Status | Main file | How verified |
|---|---|---|---|
| Full, partial, cycle counts built by filters, best sellers, slow movers, sample | done | `Services/Counts/CountBuilder.php` | `CountsTest::test_builder_filters_and_stock_owners`, `test_best_sellers_and_slow_movers` |
| Cycle plans (A, B, C) | done | `Services/Counts/CyclePlanner.php` | `CountsTest::test_cycle_plan_classifies_and_creates_counts` |
| Scheduled counts that notify staff | done | `Services/Counts/CountScheduler.php` | `CountsTest::test_scheduled_count_opens_and_emails_staff` (the REST route `counts/{id}/schedule` is called only from the browser specs, phase 5) |
| Assignment and who counted each line | done | `Services/Counts/CountSession.php` | `CountsTest::test_rest_routes_and_assignment` |
| Blind mode | done | same | `CountsTest::test_blind_mode_sends_no_stock_to_counters`, `SecurityTest::test_counter_cannot_read_stock_through_own_count` |
| Counting while trading | done | `Services/Counts/CountApplier.php` | `CountsTest::test_sale_during_count_is_not_a_loss` |
| Phone and tablet count screen with local queue and retry | done, local run | `Controllers/CountScreenController.php`, React count app | `CountsTest::test_tally_quantity_retry_and_added_products`; screen in the browser specs (phase 5) |
| Camera, USB and Bluetooth scanning; SKU, GTIN, UPC, EAN, ISBN, own labels | partial: camera needs real phones | count app, `Services/Labels/` | Code matching: `AdjustmentsTest::test_goods_received_by_code`, `LabelsTest::test_label_codes_scan_back_to_the_product`. Camera in Chrome (Android) and Safari (iOS): manual checklist |
| Tally and quantity mode | done | `Services/Counts/CountSession.php` | `CountsTest::test_tally_quantity_retry_and_added_products` |
| Pause, resume, several counters at once | done | same | `CountsTest::test_two_counters_at_once_never_lose_or_double_a_scan`, phase 6 concurrency run |
| Recounts, second counter, partial approval | done | same | `CountsTest::test_recounts_second_counter_and_partial_approval` |
| Apply with backup, undo any past count | done | `Services/Counts/CountApplier.php` | `CountsTest::test_undo_any_past_count`, `IntegrityCheckTest::test_undo_without_reverse_line` |
| Printable count sheets (PDF) and entry afterwards | done | `Services/Counts/CountSheetPdf.php` | `CountsTest::test_count_sheet_html_and_pdf` |
| Count lifecycle states | done | `Services/Counts/CountSession.php` | `CountsTest::test_lifecycle_is_enforced` |

## 7.4 to 7.9 Reports, valuation, anomalies, exports

| Feature | Status | Main file | How verified |
|---|---|---|---|
| Variance report: units, cost, retail; totals; accuracy %; exports | done | `Services/Reports/VarianceReport.php` | `CountsTest::test_variance_report_totals_lines_and_exports`, `test_variance_rest_routes` |
| Shrinkage dashboard, rate, previous period, top items, trend | done | `Services/Reports/ShrinkageReport.php` | `ShrinkageTest::test_shrinkage_figures` |
| Every shrinkage figure links to a ledger view with the same total | done | same | `ShrinkageTest::test_every_figure_matches_its_ledger_view` |
| Cost from core Cost of Goods, own field as fallback | done | `Services/Cost/CostResolver.php` | `PriceCostTest::test_core_cogs_cost_when_on`, `test_fallback_cost_when_cogs_is_off` |
| Cost snapshot on each line; missing cost flagged | done | same | `PriceCostTest::test_ledger_line_keeps_cost_at_write_time`, `test_missing_cost_is_flagged` |
| Stock value at cost and retail on any date | done (locations: Waiting item 1) | `Services/Reports/ValuationReport.php` | `StockReportsTest::test_valuation` |
| Price and cost history with who and source; chart | done | `Services/Cost/PriceHistoryRepository.php`, `PriceChart.php` | `PriceCostTest::test_price_changes_are_recorded_with_who_and_source`, `LedgerUiTest::test_price_chart_geometry` |
| Anomaly flags (7 kinds) linked to their entries, reviewable | done | `Services/Anomalies/AnomalyEngine.php`, `Rules/` | `AnomaliesTest::test_negative_stock`, `test_double_reduction_and_sync_overwrite`, `test_adjustment_rules`, `test_rest` |
| Alerts by email, Slack, webhook, at once or digest | done | `Services/Alerts/AlertDispatcher.php` | `AnomaliesTest::test_immediate_alerts`, `test_digest_and_no_urls`, `SecurityTest::test_alert_webhooks_refuse_internal_addresses` |
| Count variance alerts | done | same | `AnomaliesTest::test_count_variance_alert` |
| All reports as CSV, Excel, PDF; no row limit; background build | done | `Services/Export/ExportBuilder.php` | `ExportsTest::test_every_report_and_format`, `test_ledger_csv_in_steps`, `test_pdf_cap` |
| Scheduled reports by email | done | `Services/Export/ScheduledReports.php` | `ExportsTest::test_scheduled_reports` |

## 7.10 to 7.12 Permissions, settings, compatibility

| Feature | Status | Main file | How verified |
|---|---|---|---|
| Five capabilities; Stock Counter role sees only counting | done | `Core/Installer.php` | `InstallerTest::test_full_access_roles_have_all_caps`, `test_stock_counter_role_is_count_only`, `SecurityTest::test_counter_*` |
| Retention with summaries so reports still work | done | `Services/Retention/RetentionService.php` | `RetentionPrivacyTest::test_retention_keeps_reports` |
| Settings: reasons per role, thresholds, business hours, check interval, rebuild | done | `Services/SettingsReader.php` | `InstallerTest::test_settings_save_sanitises`, `test_settings_save_needs_capability` |
| Uninstall keeps history by default; remove when chosen | done | `Core/Uninstaller.php` | `InstallerTest::test_uninstall_keeps_history_by_default`, `test_uninstall_removes_everything_when_chosen`, phase 8 life cycle |
| HPOS and legacy orders; Cart and Checkout blocks | done | `Core/Plugin.php` | Whole suite with HPOS on, off and both sync modes (phase 7); block checkout through the Store API (phase 5 `api` project) |
| Latest two WordPress and WooCommerce versions | done | — | Phase 7 matrix |
| Passes QIT | not run | — | Waiting item 3 (needs the vendor account) |
| Multi Locations: ledger, counts, transfers per location | done, local run; partial for balances | `Services/Integrations/MultiLocations.php` | `IntegrationsTest::test_adjustments_at_locations`, `test_count_at_location`, `test_transfers` (skip without the plugin); Waiting item 1 |
| Barcode and QR Code labels scan into counts and adjustments | done | `Services/Labels/` | `LabelsTest::*` |
| Product Bundles, Composite Products, Subscriptions | done, local run | `Services/Integrations/OrderItemLinks.php` | `EdgeCasesTest::test_bundled_items_link_to_their_bundle`; `IntegrationsTest::test_subscription_link` (skips without Subscriptions) |
| Custom tables with indexes; millions of lines; one write per order line | done (reports over 2 s at 2M lines: Waiting item 2) | `Core/Installer.php` | Phase 6 load run; `StockCaptureTest::test_sale_uses_one_insert_per_order_line` |
| Background jobs through Action Scheduler | done | `Services/History/`, `Services/Export/` | `HistoryRebuildTest::test_background_activation_and_rest`, `InstallerTest::test_jobs_cut_short_by_deactivation_resume_after_reactivation` |
| Personal data export and erase | done | `Services/Privacy/PrivacyService.php` | `RetentionPrivacyTest::test_privacy_export_and_erase` |
| No calls to outside servers | done | `Services/Alerts/` | `AnomaliesTest::test_digest_and_no_urls`; phase 7 Plugin Check; `WP_HTTP_BLOCK_EXTERNAL` on in every run |
| React admin | done, local run | `view/adminhtml/web/src/` | Phase 5 browser specs; `npm run lint:js` |
| REST API, WP-CLI, hooks | done | `Controllers/Rest/`, `Cli/` | REST tests in every module; `ReasonsTest::test_wp_cli_update_with_reason`; `DemoSeederTest::test_seed_then_remove` (demo command) |
| Translation ready, 20 languages | partial: `.pot` complete, 2 languages | `languages/` | Phase 9 i18n sweep. With you on 2026-12-15: `.pot` plus fr_FR and ur; more languages need translators |
| Multisite: separate history per site | done | `Core/Installer.php` | Suite on multisite (phase 7); network life cycle (phase 8) |
| WooCommerce Status and Site Health | done | `Services/Status/StatusReport.php` | `RetentionPrivacyTest::test_status` |

## Sweeps

### TODO and FIXME

None in the plugin's own code. The only matches are inside the bundled third-party
PDF libraries under `assets/vendor/` (dompdf and its parsers), which ship as is and are not ours to change.

### Strings that could not be translated

- No hard-coded English found in PHP or JS output.
- The `.pot` was 39 strings short (939 instead of 978): it had been made before the
  later modules. Regenerated in phase 9; fr_FR and ur `.po` merged (their 486
  translations kept), `.mo` and script JSON rebuilt. `npm run makepot` now also skips
  `bin`, `docs`, `dist` and `Cli/Dev` (dev tools that do not ship).
- `Services/History/HistoryRebuilder.php` uses WooCommerce's own text domain on
  purpose to match WooCommerce's translated order notes; the reason is written next
  to each call.

### Dead code

- `PluginResolver::nameFor()` was never called. It was meant to show plugin names in
  the ledger, so this was a missing feature, not dead code: bug 14, fixed.
- `Core/` framework helpers copied from the reference plugin are kept on purpose
  (CLAUDE.md rule 2).
- `Controllers/Rest/CountsController.php` `action*` methods look unused but are called by name from the
  router. Hook callbacks in the main plugin file look unused for the same reason.
- `ReasonRepository::archive()` and `EventGrouper::currentId()` are used only by tests
  and the REST layer; kept.

### Functions without a test

No coverage driver could be installed here (pcov and Xdebug downloads are blocked),
so this is a name scan: 279 of 649 public methods are not named in a test file. Most
are covered through the REST routes and hooks the tests call. The ones with no test
at all were:

- `Services/Demo/DemoSeeder.php` (`wp ext-sia demo`): test added in phase 9,
  `DemoSeederTest::test_seed_then_remove`.
- REST route `counts/{id}/schedule`: the scheduling it calls is tested
  (`CountsTest::test_scheduled_count_opens_and_emails_staff`); the route itself only by
  the browser specs.

## Not tested here (manual checklist in the final report)

- Browser specs (Playwright) need `npx playwright install chromium` on the laptop.
- Camera scanning on a real Android phone (Chrome) and iPhone (Safari).
- Multi Locations Inventory and WooCommerce Subscriptions (6 tests skip without them).
- QIT (vendor account).
- Translations beyond fr_FR and ur.
