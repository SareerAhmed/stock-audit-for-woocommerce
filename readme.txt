=== Stock Audit for WooCommerce ===
Contributors: extendons
Tags: woocommerce, stock audit, inventory count, stocktake, shrinkage
Requires at least: 7.1
Tested up to: 7.2
Stable tag: 1.0.0
Requires PHP: 7.4
WC requires at least: 11.2
WC tested up to: 11.3
License: GPL-2.0+
License URI: http://www.gnu.org/licenses/gpl-2.0.txt

Every stock change with its source and reason, stock counts on a phone, and the cost of what went missing.

== Description ==

Count your stock, see what went missing and what it cost, and know the reason for every change.

**Stock counts on a phone.** Full, partial, cycle and blind counts in the browser with the phone camera, a USB or Bluetooth scanner, or a printed sheet. Several people can count at once. Differences go to recount and approval, and an applied count can be undone.

**A reason for every change.** Manual changes, bulk adjustments and goods received ask for a reason from your own list (damaged, theft, lost, count correction and more). Large changes made by staff who may not approve wait for an approver; administrators and shop managers can approve, so their own changes apply at once. Every adjustment can be undone.

**Shrinkage and variance in money.** The value of missing stock at cost and retail by reason, product, category, location and staff member, the shrinkage rate against sales, count accuracy, and the products that are often wrong. Every figure opens the ledger lines behind it.

**A stock ledger you can trust.** Every change to every product and variation is recorded with the stock before and after, who made it and where it came from: checkout, refund, admin, REST API, CSV import, WP-CLI, another plugin, or a direct database change. Lines are never edited; corrections are new lines.

**Reports an accountant can use.** Period report (opening + movements = closing, in units and at cost), stock as of any date, stock valuation, price and cost history. CSV, Excel and PDF, built in the background with no row limit, and scheduled reports by email.

**Alerts.** Negative stock, orders that reduced stock twice, syncs that overwrote a sale, changes with no known source, large, repeated or out-of-hours adjustments and count variances, by email, Slack or webhook.

Also: rebuilt history from past orders on activation, history retention with monthly totals, personal data export and erase, WP-CLI commands, Multi Locations (per-location ledger, counts and transfers), Composite Products and WooCommerce Subscriptions.

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/` or install the zip from Plugins → Add New.
2. Activate the plugin. WooCommerce must be active. Stock changes are recorded from this moment; past sales and refunds are rebuilt from your orders in the background.
3. Optional: review WooCommerce → Settings → Stock Audit (reasons, approvals, alerts, retention).

New screens: WooCommerce → Stock Ledger, Stock Adjustments, Stock Counts, Stock Reports, Stock Anomalies, Stock Audit Tools; and the full-screen count page for phones.

== Testing instructions ==

Use a test site. To get sample data, run `wp ext-sia demo --user=admin` (WP-CLI). It adds eight products in a "Stock Audit demo" category with goods received, orders (one refunded), shrinkage adjustments (one undone) and an applied count with differences. `wp ext-sia demo --remove` takes it all out again.

1. **Manual change with a reason.** Products → edit "Demo ceramic mug" → Inventory: change the stock and pick a reason (for example Damaged) → Update. WooCommerce → Stock Ledger shows the line with the stock before and after, your name, "Product screen" and the reason.
2. **Bulk adjustment and undo.** WooCommerce → Stock Adjustments → New adjustment: choose "Remove from stock", reason Damaged, add two demo products with quantities, Preview changes, Apply adjustment. Open "Adjustments and approvals", find it and click Undo. The ledger shows both the adjustment and its undo.
3. **Full count with scanning.** WooCommerce → Stock Counts → New count: "Full", Create and open. Click "Open the count screen" (or open it on a phone). Type or scan SKUs such as DEMO-TOTE (Tally mode adds 1 per scan), or switch to Quantity mode and type how many. The count page shows progress.
4. **Blind count.** Create a count with "Blind count" ticked. On the count screen the expected stock is not shown to counters.
5. **Recount and approval.** Finish counting. Lines with a difference are marked for recount; count them again on the count screen, then on the count page select lines and "Accept selected" (or "Accept all and apply").
6. **Applying and undoing a count.** "Apply to stock" sets the counted quantities; the ledger shows count lines with the reason "Count correction". "Undo count" puts the stock back.
7. **Shrinkage report.** WooCommerce → Stock Reports → Shrinkage (this month). Loss at cost and retail, rate of sales, by reason, top products. Click any figure: the Stock Ledger opens with the lines behind it and the same total.
8. **Period report export.** Stock Reports → Period report (this month): opening + movements = closing. Click CSV, Excel or PDF; the file is built in the background and downloads when ready (also listed under Stock Audit Tools → Your exports).

== WP-CLI ==

* `wp ext-sia adjust` — adjustments and goods received.
* `wp ext-sia count` — create, apply and undo counts.
* `wp ext-sia export <report> --file=…` — ledger, period, variance, shrinkage, valuation or price history as CSV, Excel or PDF.
* `wp ext-sia rebuild-history [--months=<n>]` — rebuild past sales and refunds from orders.
* `wp ext-sia demo [--remove]` — sample data for testing.
* `wp ext-sia verify [--product=<ids>]` — check that the stock ledger adds up (exit code 1 if not). Changes nothing.

== Frequently Asked Questions ==

= Does it slow down checkout? =

No. One small database write per order line; everything else (alerts, exports, checks) runs in the background with Action Scheduler.

= Does it work with HPOS? =

Yes, with both the High-Performance Order Storage and the legacy posts storage, and with the Cart and Checkout blocks.

= Is my stock history deleted when I delete the plugin? =

No. Deleting the plugin never deletes the stock history. If you install it again, the same ledger continues.

= Does it call outside servers? =

No. Slack and webhook alerts go only to the URLs you enter.

= Why did my large adjustment not wait for approval? =

The approval thresholds hold adjustments made by people who may not approve. Administrators and shop managers have the "approve" permission, so their own adjustments apply at once. To make a staff member's large changes wait, give them a role with "adjust stock" but without "approve" (for example with a role editor plugin).

== Changelog ==

= 1.0.0 =
* Initial release.

== Uninstall ==

Deleting the plugin removes its scheduled background tasks only. Stock history, counts, settings and the Stock Counter and Stock Clerk roles are always kept, so the audit trail is never lost by accident. Products, orders and stock levels are never changed.

== Privacy Policy ==

The plugin records who changed stock, counted, changed a price or cost, or reviewed an alert, with any note they wrote. It adds its data to WordPress's personal data export and erase tools: erasing removes the person's details and keeps the stock figures. It does not send data to outside servers; alerts go only to the Slack or webhook URLs the store owner enters.
