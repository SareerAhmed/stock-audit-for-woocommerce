# Verify notes

Checked against the installed source in `../woocommerce/` (WooCommerce **11.3.2**) and WordPress **7.2** on 2026-12-14.

## M1

| SPEC item | Finding | Source | Decision |
|---|---|---|---|
| PHP minimum (11.1 "match current WooCommerce minimum") | WooCommerce 11.3.2 header: `Requires PHP: 7.4` | `woocommerce/woocommerce.php` header, `readme.txt` line 6 | `Requires PHP: 7.4`. Code must stay 7.4 compatible (no enums, readonly, match, named-arg-only APIs). PHPCompatibilityWP `testVersion 7.4-` in `phpcs.xml.dist`. |
| WordPress minimum | WooCommerce 11.3.2 needs WP ≥ 7.0; installed WP is 7.2 | `woocommerce/woocommerce.php` | "Latest two" WP = 7.1 and 7.2 → `Requires at least: 7.1`, `Tested up to: 7.2`. |
| WooCommerce minimum (7.12 "latest two versions") | Installed 11.3.2; previous minor line is 11.2. Core COGS exists since 10.3. | `woocommerce/woocommerce.php` | `WC requires at least: 11.2`, `WC tested up to: 11.3`. |
| HPOS declaration (11.1) | `FeaturesUtil::declare_compatibility( string $feature_id, string $plugin_file, bool $positive = true )`; must run inside `before_woocommerce_init`; pass the main plugin file. Feature id `custom_order_tables`. | `src/Utilities/FeaturesUtil.php:87`, `src/Utilities/PluginUtil.php:225` | Declared from `EXT_SIA\ext_sia_declare_compatibility()` on `before_woocommerce_init` with `EXT_SIA_FILE`. |
| Cart/Checkout blocks declaration | Feature id `cart_checkout_blocks` exists | `src/Internal/Features/FeaturesController.php:361` | Declared alongside HPOS. |
| Action Scheduler API (11.1) | `as_enqueue_async_action( $hook, $args, $group, $unique, $priority )`, `as_schedule_recurring_action( $ts, $interval, $hook, $args, $group, $unique, $priority )`, `as_unschedule_all_actions( $hook, $args, $group )`, `as_next_scheduled_action()`, `as_has_scheduled_action()` | `packages/action-scheduler/functions.php` lines 19, 122, 312, 346, 399 | Wrapped by `EXT_SIA\Core\Scheduler`, group `sia`. |
| WC admin page connection (11.1 "register pages through the WooCommerce admin navigation") | `wc_admin_connect_page( $options )` exists | `includes/react-admin/page-controller-functions.php:16` | Used from M5 when the React pages are added. |
| HPOS-aware order screen id | `wc_get_page_screen_id( 'shop-order' )` exists | `includes/admin/wc-admin-functions.php:76` | Used by `OrderController` in M5. |

## M2 — stock capture (SPEC 11.3)

| SPEC item | Finding | Source | Decision |
|---|---|---|---|
| `woocommerce_product_before_set_stock` / `woocommerce_variation_before_set_stock` | Exist. Fired by `wc_update_product_stock()` **and** inside the data store's `update_post_meta()` loop when `stock_quantity` is in the product's changes. In the `wc_update_product_stock()` path they can fire twice (explicitly, then again in the inner `save()`). Not fired if the meta write is skipped. | `includes/wc-stock-functions.php:46-54`; `includes/data-stores/class-wc-product-data-store-cpt.php:822-845` | Used as the "before" point. The before quantity is read once from `_stock` in the database; a second before call for the same product is ignored. |
| `woocommerce_product_set_stock` / `woocommerce_variation_set_stock` | Exist. Fired by `wc_update_product_stock()` after the DB write, and by `handle_updated_props()` only when the `_stock` meta actually changed. A product passed in is the one holding the stock (a parent when the variation's stock is managed by the parent). | `wc-stock-functions.php:68-76`; data store `:939-958` | Used as the "after" point. A pending "before" that never gets an "after" (value unchanged) is settled on `woocommerce_after_product_object_save`. |
| `wc_update_product_stock()` DB write | Raw `UPDATE {$wpdb->postmeta}` (no meta hooks fire), then `read_stock_quantity()` and, unless `$updating`, `save()`. | data store `:1878-1939` | Direct meta write detection (`update_postmeta`/`updated_postmeta`/`added_post_meta`) only sees writes that bypass WooCommerce; it ignores a product while a WooCommerce stock change is pending for it. |
| `woocommerce_reduce_order_item_stock` | Exists, fires **after** `wc_update_product_stock()`. `woocommerce_order_item_quantity` filter (`$qty, $order, $item`) fires per item **before** it. | `wc-stock-functions.php:170-230` | Order + item context set from the filter so the line is written once, already tagged (11.3 performance rule: one INSERT per order line). |
| `woocommerce_restore_order_item_stock` | Exists, fires after the write. Before the loop: `woocommerce_can_restore_order_stock` filter (`$can, $order`). Triggered from `woocommerce_order_status_cancelled`, `_pending`, `_failed`. | `wc-stock-functions.php:136-162, 360-410` | Context (type `cancel`, order) set from the filter; the order item is matched by product id among items with `_reduced_stock`. |
| `woocommerce_restock_refunded_item` | Exists, fires after the write. Before the loop: `woocommerce_can_restock_refunded_items` (`$can, $order, $line_items`). Refund object is created and saved first; `woocommerce_create_refund` (`$refund, $args`) fires before save. | `wc-order-functions.php:680-702`, `wc_restock_refunded_items()` | Context type `refund`, ref_type `refund` + refund id (captured from `woocommerce_refund_created`), item matched from `$line_items`. |
| `wc_maybe_adjust_line_item_product_stock` | Exists; first applies `woocommerce_prevent_adjust_line_item_product_stock` (`$prevent, $item, $qty`). | `includes/admin/wc-admin-functions.php:232-296` | Context type `order_edit` with order + item set from that filter. |
| Product screen | `woocommerce_admin_process_product_object` (`$product`) and `woocommerce_admin_process_variation_object` (`$variation, $i`) fire before `save()`. | `includes/admin/meta-boxes/class-wc-meta-box-product-data.php:447, 635` | Context type `manual`, source `product_screen` / `variation_screen`. |
| Quick / bulk edit | Saved from `save_post` via `bulk_and_quick_edit_save_post`; request has `woocommerce_quick_edit` or `woocommerce_bulk_edit` set. Bulk edit uses `wc_update_product_stock( …, true )`. | `includes/admin/class-wc-admin-post-types.php:359-692` | Detected from the request (read-only, WC already checked the nonce). Source `quick_edit` / `bulk_edit`. |
| CSV import | `woocommerce_product_import_before_process_item` (`$data`) fires per row; the importer's `$file` is protected. AJAX import posts `file` (path) and WC validates it. | `includes/import/abstract-wc-product-importer.php:314`; `includes/admin/importers/class-wc-product-csv-importer-controller.php:537` | Context type `import`, source = file base name from the request. |
| REST key description | WC REST auth keeps the key in a private property. Keys are in `{prefix}woocommerce_api_keys` with `consumer_key = wc_api_hash( ck )` and a `description`. Application passwords: `rest_get_authenticated_app_password()` + `WP_Application_Passwords::get_user_application_password()`. | `includes/class-wc-rest-authentication.php:395-780`; `wp-includes/rest-api.php:1351` | Looked up lazily, once per request, only when a REST line is written; the key must belong to the current user. |
| Action Scheduler context | `action_scheduler_begin_execute` (`$action_id, $context`), `action_scheduler_after_execute`, `action_scheduler_failed_execution`. | `packages/action-scheduler/classes/abstracts/ActionScheduler_Abstract_QueueRunner.php:98-188` | Context type `cron`, source = action hook name; cleared after each action. |
| Stock status / manage stock / backorders | `woocommerce_before_product_object_save` gives the object with original values in `get_data()` and new ones in `get_changes()`; `woocommerce_product_object_updated_props` lists props actually written. | `includes/abstracts/abstract-wc-data.php`; data store `:930-990` | Recorded as ledger lines with `type = 'setting'`, quantity change 0 and new columns `setting`, `old_value`, `new_value` (DB version 2). |

## M3 — reason prompts (SPEC 7.2)

| SPEC item | Finding | Source | Decision |
|---|---|---|---|
| Product screen field | `woocommerce_product_options_stock_fields` inside the inventory panel; form posts `_stock` and `_original_stock`. Product data is saved on `woocommerce_process_product_meta` (priority 10), **after** `wp_update_post()` has already saved the post. | `includes/admin/meta-boxes/views/html-product-data-inventory.php:134`; `includes/admin/class-wc-admin-meta-boxes.php:54`; meta box `:344` | Fields rendered there. Blocking happens on `pre_post_update` (before anything is written) for an `editpost` request on a product, then redirect back with a WooCommerce meta-box error, so nothing is saved. JavaScript blocks the submit first. |
| Variation field | `woocommerce_variation_options_inventory( $loop, $variation_data, $variation )`; posts `variable_stock[i]` and `variable_original_stock[i]`. Variations are saved by AJAX `woocommerce_save_variations`; errors in `WC_Admin_Meta_Boxes::$meta_box_errors` are printed in the response. | `includes/admin/meta-boxes/views/html-variation-admin.php:335`; `includes/class-wc-ajax.php:3200-3239` | Fields per variation. Server check in `woocommerce_admin_process_variation_object`: the stock change is put back and an error added. |
| Quick edit | `woocommerce_product_quick_edit_end`; saved by core `wp_ajax_inline-save` (priority 1). A response that is not a table row is shown as the error. | `includes/admin/views/html-quick-edit-product.php:254`; `wp-admin/includes/ajax-actions.php` | Server check on `wp_ajax_inline-save` priority 0 with `wp_die( message )` before core saves anything. |
| Bulk edit | `woocommerce_product_bulk_edit_end`; posts `change_stock` (1 set, 2 increase, 3 decrease) and `_stock`. Core handles bulk edit in `edit.php`, after `load-edit.php`. | `includes/admin/views/html-bulk-edit-product.php:380`; `class-wc-admin-post-types.php:553-692` | Server check on `load-edit.php`: redirect back with a notice, nothing saved. Direction is checked for increase/decrease only (for "set" the direction differs per product). |
| REST reason fields | `woocommerce_rest_pre_insert_product_object` / `woocommerce_rest_pre_insert_product_variation_object( $object, $request, $creating )`; CRUD controller returns a `WP_Error` from it as the response. `woocommerce_rest_insert_{type}_object` fires after save. Item schema includes fields added with `register_rest_field()`. | `includes/rest-api/Controllers/Version3/class-wc-rest-products-controller.php:1185`, `class-wc-rest-product-variations-controller.php:460`, `class-wc-rest-crud-controller.php:221-268` | `ext_sia_reason` (id or slug), `ext_sia_note`, `ext_sia_attachment_id` registered as schema-only fields; read and validated in the pre-insert filter. |
| WP-CLI reason | WooCommerce CLI (`wp wc product update`) builds its arguments from the REST item schema and runs the REST controller. | `includes/cli/class-wc-cli-runner.php`, `class-wc-cli-rest-command.php` | `wp wc product update <id> --stock_quantity=… --ext_sia_reason=… --ext_sia_note=…` works through the REST fields. |

### Quick/bulk edit detection (found in the M3 browser check)
- `woocommerce_product_bulk_and_quick_edit` is fired from `WC_Admin_Post_Types::bulk_and_quick_edit_hook()` on `save_post` for every product, not only quick/bulk edit (variation AJAX saves, REST and plugins trigger it too).
- Quick and bulk edit forms both post `woocommerce_quick_edit_nonce` (action `woocommerce_quick_edit_nonce`): `includes/admin/views/html-quick-edit-product.php:257`, `html-bulk-edit-product.php:383`; WooCommerce checks it at `class-wc-admin-post-types.php:374`. We use the same check before labelling a line `quick_edit` / `bulk_edit`.

## M4 — cost source and price history (SPEC 7.6, 7.7, 11.4)

Checked in WooCommerce 11.3.2 (`../woocommerce/`).

- **Is COGS on?** Public API `Automattic\WooCommerce\Utilities\FeaturesUtil::feature_is_enabled( 'cost_of_goods_sold' )` (`src/Utilities/FeaturesUtil.php:41`). It reads option `woocommerce_feature_cost_of_goods_sold_enabled` (`FeaturesController::feature_is_enabled()`, `:951`, option name from `feature_enable_option_name()`, `:1251`). Off on this site.
- **Product cost** (`includes/abstracts/abstract-wc-product.php`):
  - `get_cogs_value(): ?float` (`:2551`) is the value as entered; null when empty or when COGS is off. On simple products, `set_cogs_value( 0.0 )` is stored as null (`adjust_cogs_value_before_set`, `:2537`), so null means "no cost".
  - `get_cogs_total_value(): float` (`:2599`) is the value used on orders; it is passed through the `woocommerce_get_product_cogs_total_value` filter. It returns 0 (not null) when there is no cost.
- **Variation cost** (`includes/class-wc-product-variation.php`): zero is kept (`:723`). `get_cogs_total_value_core()` (`:737`) uses parent + variation when the "additive" flag is set; otherwise the variation's own value, or the parent's when the variation has none.
  - We use `get_cogs_total_value()` so our cost matches what WooCommerce puts on orders. The cost counts as missing only when neither the variation nor its parent has a value.
- **Storage:** meta `_cogs_total_value` (`includes/data-stores/class-wc-product-data-store-cpt.php:870`), written only when COGS is on, through `update_or_delete_post_meta()` (`:730`): an empty value deletes the meta.
  - The prices use the same helper: `_regular_price`, `_sale_price`, `_sale_price_dates_from`, `_sale_price_dates_to` (`:754–760`). The sale dates are Unix timestamps.
  - So price history listens to `update_postmeta` / `updated_postmeta`, `added_post_meta` and `delete_post_meta` / `deleted_post_meta` on these keys. That one path covers product saves, REST, imports, scheduled sales and direct meta writes.

## M5 — admin pages and order screen (SPEC 7.1 UI)

Checked in WooCommerce 11.3.2 (`../woocommerce/`).

- **WooCommerce admin header on our pages:** `wc_admin_connect_page( $options )` (`includes/react-admin/page-controller-functions.php:16` → `PageController::connect_page()`, `src/Admin/PageController.php:92`).
  - Options: `id`, `title`, `parent`, `screen_id`, `path`.
  - It matches `screen_id` against `get_current_screen()->id` plus the action (`get_current_screen_id()`, `:261`). For a submenu under `woocommerce`, that id is `woocommerce_page_{slug}` (WordPress `get_plugin_page_hookname()`). The core examples are in `includes/react-admin/connect-existing-pages.php:129`.
- **Order edit screen id:** `Automattic\WooCommerce\Utilities\OrderUtil::get_order_admin_screen()` (`src/Utilities/OrderUtil.php:29`). It returns `woocommerce_page_wc-orders` with HPOS and `shop_order` without it.
- **Meta boxes:** the HPOS editor fires the standard `add_meta_boxes` action with `( $screen_id, $order )` (`src/Internal/Admin/Orders/Edit.php:170`). The legacy screen fires it with `( 'shop_order', $post )`. So one `add_meta_boxes` callback registered on `get_order_admin_screen()` covers both. Its render callback gets either a `WC_Order` or a `WP_Post`, and we resolve both with `wc_get_order()`.
- **`@woocommerce/components`:** not externalized by `@wordpress/scripts`; that would need `@woocommerce/dependency-extraction-webpack-plugin`. Decision: the React pages use only `@wordpress/*` packages (externalized to core scripts), so there is no extra bundle weight and no dependency on wc-admin's script handles.

## M6 — adjustments, goods received, background batches (SPEC 7.2)

- **Changing stock:** `wc_update_product_stock( $product, $qty, 'set'|'increase'|'decrease' )` (`includes/wc-stock-functions.php:30`). It writes through the data store in one query, saves the product (stock status and caches stay in sync) and fires `woocommerce_product_set_stock` / `woocommerce_variation_set_stock`, which our capture already records. Adjustments therefore never write `_stock` themselves; they set `RequestContext` (type, source, reason, note, ref, event, user) and call this function.
- **Variations with parent-managed stock:** `WC_Product_Variation::get_stock_managed_by_id()` (`includes/class-wc-product-variation.php:91`) returns the parent id when manage stock is `parent`. An adjustment line for such a variation is stored against the stock owner (the parent), so preview, apply and undo all read and change the same number.
- **Stock amounts:** `wc_stock_amount()` (`includes/wc-formatting-functions.php:496`) is integers by default and can be filtered to allow decimals; quantities typed in an adjustment go through it.
- **Scan lookup (goods received):** `wc_get_product_id_by_sku()` and `wc_get_product_id_by_global_unique_id()` (since 9.1, `includes/wc-product-functions.php:1174`; the GTIN/UPC/EAN/ISBN field). Lookup tries SKU first, then the global unique id.
- **Action Scheduler:** `as_enqueue_async_action( $hook, $args, $group, $unique, $priority )`, `as_has_scheduled_action()`, `as_unschedule_all_actions()` (`packages/action-scheduler/functions.php:19, 399, 312`). Each returns 0 / false / nothing before Action Scheduler is initialised, so `Core\Scheduler` checks the return value.

## M7 — counts (SPEC 7.3)

- **Which products have their own stock:** `_manage_stock = 'yes'` on `product` and `product_variation` posts. A variation with `_manage_stock = 'no'` whose parent manages stock is counted as the parent (`WC_Product_Variation::get_stock_managed_by_id()`, `includes/class-wc-product-variation.php:91`). The builder therefore lists stock owners only, so one shelf quantity never appears on two lines. Products are posts in every WooCommerce version (HPOS only moves orders), so the builder may read `wp_posts` / `wp_postmeta` for products.
- **Best sellers, slow movers, ABC by sales value:** two sources exist.
  - `total_sales` post meta (`includes/data-stores/class-wc-product-data-store-cpt.php:47`) counts all time, has no dates and no value.
  - `wc_order_product_lookup` (`includes/class-wc-install.php:2126`, filled by the Analytics import in the background) can lag or be switched off.
  - **Decision:** use this plugin's own ledger `sale` and `refund` lines (units = −qty_change; value = units × `unit_price` captured on the line). They have dates and values, are written at checkout on every store with HPOS on or off, and include rebuilt history once M12 has run. On a new install with no ledger history yet, the builder falls back to `total_sales` for best sellers, and says so in the count's scope note.
- **Scan codes:** same lookup as M6 (SKU, then `global_unique_id`, then filter `ext_sia_product_lookup` for the Barcode and QR Code plugin, M14).
- **Stock change on apply:** `wc_update_product_stock( …, 'increase'|'decrease' )` with the count's own delta (counted − expected at the moment counted), inside a `RequestContext` with type `count` (undo: `count_undo`). Never 'set', so sales between counting and applying are kept (SPEC 7.3 "Counting while trading").
- **Category and tag pickers (M7b):** `product_cat` and `product_tag` are registered with `show_in_rest => true` (`includes/class-wc-post-types.php` ~lines 126 and 172), so the New count form reads them from `/wp/v2/product_cat` and `/wp/v2/product_tag`.
- **Count email (M7b):** `WC_Email` subclass added through `woocommerce_email_classes`; templates loaded with `wc_get_template_html( $template, $args, '', $template_base )` as core emails do, using the `woocommerce_email_header` / `woocommerce_email_footer` actions.

## M8 — variance report (SPEC 7.4)

- **Categories of a variation (WooCommerce 11.3.2):** `product_cat` is registered for `product` only (`includes/class-wc-post-types.php`, `woocommerce_taxonomy_objects_product_cat` default `array( 'product' )`). The product data store reads `category_ids` from terms (`class-wc-product-data-store-cpt.php` ~line 508); the variation data store's `read_product_data()` does not, and `WC_Product_Variation` does not take them from `parent_data`. So a variation has no categories of its own; the report groups and filters a variation by its parent's `product_cat` terms (`post_parent` of the `product_variation` post).
- **Price kept on the line:** `$product->get_price( 'edit' )` (the active price, sale price included), the same value the ledger stores as `unit_price`.

## M9 — period report, stock as of a date, valuation (SPEC 7.1, 7.6)

- **Where stock lives (WooCommerce 11.3.2):** `_stock` post meta of the stock owner. `WC_Product_Data_Store_CPT::update_product_stock()` (~line 1878) writes it with a direct `UPDATE {$wpdb->postmeta}` and reads it back from postmeta; `wc_product_meta_lookup.stock_quantity` is updated afterwards from it. "Stock now" in the valuation report therefore reads `_stock` of every stock owner (`CountBuilder::owners()`, same rules as counts), in one query.
- **Replay:** every ledger line stores `qty_before` / `qty_after` read from `_stock` at the change (M2), so stock at a moment = `qty_after` of the product's last line at or before it (ordered by `created_at`, then `id`, because rebuilt history lines (M12) get later ids with older dates). Before its first line: that line's `qty_before`. No line at all: stock now. `setting` lines (stock status, manage stock, backorders) are left out: they carry the stock unchanged.
- **Products are posts** in every WooCommerce version (HPOS moves orders only), so reading `_stock` and `post_parent` from `wp_posts` / `wp_postmeta` is allowed by CLAUDE.md rule 8.

## M11 — anomalies, direct database check, alerts (SPEC 7.1, 7.8)

- **Reduce once per item (WooCommerce 11.3.2):** `wc_reduce_stock_levels()` (`includes/wc-stock-functions.php` ~line 170) skips an order item that has `_reduced_stock` meta and sets it after reducing; `wc_maybe_reduce_stock_levels()` also checks the order's `get_stock_reduced()` flag. A second reduction for the same item therefore means something went around these guards (another plugin, a payment gateway calling `wc_update_product_stock()` itself). The "reduced twice" rule compares, per `order_item_id`, the units taken away by sale and order-edit lines (net of cancel and refund lines) with the item's quantity, read through `WC_Order_Factory::get_order_item()` (HPOS-safe), and fires only when a second sale line exists for the item.
- **Backorders:** `$product->backorders_allowed()` (`abstract-wc-product.php` ~line 1987) is true for `yes` and `notify`. "Negative stock without backorders" = `qty_after < 0` and `! backorders_allowed()` on the stock owner.
- **Where a raw SQL change lands:** `_stock` post meta (see M9). The direct database check reads `_stock` for every stock owner in one query per 1,000 and compares it with the `qty_after` of each product's last ledger line; a product with no line yet has no baseline and is skipped.

## M12 — rebuilt history (SPEC 7.1 "Rebuilt history")

Order notes WooCommerce 11.3.2 writes for stock (all `note_group` `product_stock`, private notes):

| When | Function (file ~line) | Wording | Item part |
|---|---|---|---|
| Stock reduced for an order | `wc_trigger_stock_change_notifications()` (`includes/wc-stock-functions.php` ~311) | `Stock levels reduced: …` | `{product name} ({from}&rarr;{to})`, joined by `, ` |
| Stock restored (cancel, failed, back to pending) | `wc_increase_stock_levels()` (~417) | `Stock levels increased: …` | `{product name} ({old}&rarr;{new})` |
| Admin edits order item quantities | `wc_save_order_items()` (`includes/admin/wc-admin-functions.php` ~491) | `Adjusted stock: …` | `{item name} ({from}&rarr;{to})`, or `{item name} &ndash; {from}&rarr;{to}` when the quantity is set to 0 |
| Refund with restock | `wc_restock_refunded_items()` (`includes/wc-order-functions.php` ~861, filter `woocommerce_refund_restock_note`) | `Item #{product id} stock increased from {old} to {new}.` | — |

- The text before the items is translated; the item part is not (`→` is the HTML entity `&rarr;`, stored as is or decoded). The parser therefore ignores the translated words: it finds `(from→to)` (or `– from→to`) after the item's product name, and takes the direction from the numbers. For refunds it takes `#{product id}` and the last two numbers of the note, so word order in a translation does not matter.
- Notes are read with `wc_get_order_notes( array( 'order_id' => …, 'type' => 'internal' ) )` (HPOS-safe; notes are comments in every storage mode).
- Fallback when an order has no stock notes: the item meta `_reduced_stock` (units still reduced, set by `wc_reduce_stock_levels()` ~214) gives a sale at the order's paid (else created) date, and `_restock_refunded_items` (set by `wc_restock_refunded_items()`) a refund at the date of the last refund. Order status history is not stored by WooCommerce except as translated notes, so the order's own dates are used.

## M14 — integrations (SPEC 11.5)

Checked against the plugins' own code on this machine (read only).

**Extendons Multi Locations Inventory Management 1.0.2** (`multi-location-inventory-management/`, namespace `EXT_MIM`):
- Locations are posts of type `ext_mim_location`.
- Per product (or variation): `_ext_mim_use_multi_inventory` = `yes`; `_ext_mim_default_inventory` (array: `quantity`, `location_id`, …) and `_ext_mim_location_inventories` (list of rows: `location_id`, `stock_quantity`, dates, …). `ProductInventoryModel::getLocationSlices()` gives each location's slice; `getResolvedDefaultLocationId()` the default location; `getAssignedProductIds( $location )` the products at a location.
- `StockMovementService::adjust( $post_id, $location_id, $qty_change, $movement_type, $context )` changes one slice under a lock (clamped at 0, whole units), saves the meta (`ProductInventoryModel::save()`: three `update_post_meta` calls), then `ProductInventoryService::syncWooStock()` sets `_stock` to the total of the date-active slices with `$product->save()`, then logs to `{prefix}ext_mim_stock_logs`. Movement types used: `order_placed`, `order_cancelled`, `order_refunded`, `manual_adjust` (with an order id when a line's location is reassigned).
- It fires **no** action or filter for stock movements (only `ext_mim_supplier_low_stock_notified`, forecast filters), so the integration reads the meta before/after each save and, for its order movements, the arguments of the `StockMovementService::adjust` call on the stack.
- On orders it sets WooCommerce's own reduction to 0 for its products (`woocommerce_order_item_quantity` filter `OrderInventoryService::filterNativeStockQuantity`) and deducts on `woocommerce_checkout_order_processed` / `woocommerce_store_api_checkout_order_processed`, restocks on `woocommerce_order_status_cancelled` / `_refunded`. Stock Audit's sale arming runs last on the same filter (PHP_INT_MAX) and so sees the 0.
- It has no transfer feature.

**WooCommerce Composite Products 11.1.0** (read from `woocommerce-composite-products_v11.1.0.zip`, unpacked in a scratch folder): each component is its own order line item; `wc_cp_get_composited_order_item_container( $item, $order, $return_id = true )` returns the container's order item id (`includes/wc-cp-functions.php` ~182). Stock is reduced per item by WooCommerce as usual.

**WooCommerce Subscriptions 8.3.1:** renewal orders copy the subscription's items without `_reduced_stock` (`wcs_copy_order_item()`), so their stock is reduced like any order. Synced and switched items set the stock quantity to 0 through `woocommerce_order_item_quantity` (`WC_Subscriptions_Synchroniser::maybe_do_not_reduce_stock`, `WC_Subscriptions_Switcher::maybe_do_not_reduce_stock`). `wcs_get_subscriptions_for_order( $order, array( 'order_type' => array( 'parent', 'renewal', 'resubscribe', 'switch' ) ) )` finds the subscription (`includes/core/wcs-order-functions.php` ~33).

**Not on this machine (waiting for the user):** Product Bundles (code uses `wc_pb_get_bundled_order_item_container()` only if it exists — not yet checked) and the FmeAddons Barcode & QR Code plugin.

## 5.21 — admin pages without React (2026-12-17)

| Item | Finding | Source | Decision |
|---|---|---|---|
| Enhanced selects on our admin pages | WooCommerce registers the script handle `selectWoo` (also a dependency of `wc-enhanced-select`) and the style handle `woocommerce_admin_styles` (`assets/css/admin.css`, which styles `.select2`) for its admin screens. | `includes/admin/class-wc-admin-assets.php` lines 102, 336 (WooCommerce 11.3.2) | `Plugin::onAdminEnqueueScripts()` enqueues both on the plugin's pages; `behaviors.js` turns `select.ext-sia-select` and the product search into selectWoo boxes when it is loaded. |


## 5.22 — QA findings B14 and B17 (2026-12-29)

| Item | Finding | Source | Decision |
|---|---|---|---|
| `_stock` stored as `777.000000` after `wp ext-sia adjust --mode=set` (B14) | WooCommerce's own `wc_update_product_stock( $product, $qty, 'set' )` writes `number_format( $new_stock, WC_ROUNDING_PRECISION, '.', '' )` into `_stock`; `WC_ROUNDING_PRECISION` is 6. The product edit screen writes through `set_stock_quantity()` + `save()`, which stores `777`. WooCommerce reads both with `wc_stock_amount()`, so they are the same stock. | `includes/data-stores/class-wc-product-data-store-cpt.php` `update_product_stock()` ~1932; `includes/class-woocommerce.php` line 598 (WooCommerce 11.4.1) | No change. Stock is changed only through WooCommerce's function (SPEC rule); writing the meta ourselves would bypass it. |
| Product save refused on the server shows "no message" (B17) | `WC_Admin_Meta_Boxes::add_error()` keeps the message and `append_to_error_store()` saves it on `shutdown`, which runs after our redirect's `exit`. The edit screen prints it in `#wp__notice-list`, which WooCommerce's admin script moves above the form after the page loads. The QA script read the notices before that move. | `includes/admin/class-wc-admin-meta-boxes.php` lines 64–65, 95–117 | Message works; it now starts "The product was not saved." The real B17 layout fault was `css/admin.css` still using the old `sia-` class prefix, so none of its rules applied (quick edit "Reason *" beside "Backorders"). |

## 5.23 — help tips (2027-01-01, WooCommerce 11.4.2)

- `wc_help_tip( $tip, $allow_html = false )` (`includes/wc-core-functions.php`) returns `<span class="woocommerce-help-tip" tabindex="0" aria-label="…" data-tip="…"></span>`, text escaped with `esc_attr()`, and runs the `wc_help_tip` filter. `AdminUi::tipHtml()` uses it (plain text only).
- The tipTip script is registered in `includes/admin/class-wc-admin-assets.php` as `wc-jquery-tiptip`, with the old handle `jquery-tiptip` kept as `legacy_handle`. WooCommerce starts it (`$( '.tips, .help_tip, .woocommerce-help-tip' ).tipTip( { attribute: 'data-tip', … } )` in `assets/js/admin/woocommerce_admin.js`) only on `wc_get_screen_ids()` screens; the plugin pages are not on that list, so the plugin enqueues the handle itself and `tips.js` starts it. The settings, product and order screens are WooCommerce screens, so their tips start there. The icon style comes from `woocommerce_admin_styles`, already loaded on the plugin pages.

## 5.24 — pages for users without the WooCommerce menu (2027-01-01, WordPress 7.2, WooCommerce 11.4.2)

- `WC_Admin_Menus::admin_menu()` adds the WooCommerce top-level menu with `edit_others_shop_orders` (class-wc-admin-menus.php:97).
- `WC_Admin::prevent_admin_access()` lets a user into wp-admin with `edit_posts`, `manage_woocommerce` or `view_admin_dashboard` (class-wc-admin.php:195), then the `woocommerce_prevent_admin_access` filter.
- When the user cannot open a top-level menu, wp-admin/includes/menu.php makes its first allowed submenu the parent. `WC_Admin_Menus::menu_order_count()` then runs `unset( $submenu['woocommerce'][0] )` (line 303), which removed the Stock Ledger link, and `wp_admin_page_exists()` (new in WordPress 7.2, plugin.php:2202) computed `admin_page_ext-sia-ledger` instead of the registered `woocommerce_page_ext-sia-ledger` and answered 404. Hence the own "Stock Audit" menu for such users (BUILD-PLAN 5.25).
