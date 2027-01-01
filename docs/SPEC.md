# Product History and Inventory Audit for WooCommerce — Product and Feature Specification

> Source: "Product History and Inventory Audit for WooCommerce - Competitor Research and Feature List" (Google Doc, 11 December 2026).
> Audience: Claude Code, or a developer, who will plan and build this plugin.
> Scope: **every feature in this file ships in version 1.0.** Nothing is held back for later releases.
> Sections 1 to 9 restate the research doc. Sections 10 to 14 are a suggested technical plan added for the build; anything marked **"verify"** must be checked against the current WooCommerce source before relying on it.

---

## 1. Product summary

**What it is:** a WooCommerce extension that keeps a permanent stock ledger (every unit in and out, with its source and reason), runs physical stock counts that find the difference between expected and real stock, and puts a value on what went missing.

**Core purpose (one sentence for the marketplace reviewer):**
> The stock audit trail for WooCommerce: every unit in and out with its source and reason, physical counts that find the difference, and the cost of what went missing.

**How it works in one paragraph:** from activation, every stock change on every product and variation is written to an append-only ledger with the old quantity, the change, the new quantity, who made it, where it came from (checkout, refund, REST API, import, WP-CLI, another plugin, a direct database write) and why. Manual changes must carry a reason from the merchant's own list. On activation the plugin also rebuilds past sales and refunds from WooCommerce order notes, so the first report is not empty. Merchants run full, partial, cycle or blind counts on a phone browser with a camera or a scanner, recounts and approval included, and apply the result with a backup they can undo. Variance and shrinkage are reported in units, at cost and at retail, by reason, product, category, location and staff member, and every period has an opening and closing balance an accountant can use.

**Target:** WooCommerce.com Marketplace submission.
**Suggested price:** $79 per year.
**Vendor:** Extendons / FmeAddons.
**Working name:** see section 8. Until the name is chosen, use the working slug `stock-audit-for-woocommerce`, text domain `stock-audit-for-woocommerce`, and PHP/DB prefix `sia_` (rename later in one pass).

---

## 2. Why this plugin exists (market context)

WooCommerce keeps no stock history. "Inventory history" has been an open request on the WooCommerce feature board since May 2023 (18 votes). Core adds an order note such as "Stock levels reduced" to each order, but there is no product-side history and nothing for manual edits, imports or other plugins. Core's Cost of Goods field (since WooCommerce 10.3) stores only today's cost, with no cost history.

On WooCommerce.com, four listings log stock. None asks why stock was changed, none runs a count, and none values a loss. Two products outside the marketplace already run physical counts (Stocktake by Eren Labs and ATUM Stock Takes), but neither keeps a full stock ledger with required reasons, and neither values missing stock by reason, staff member and location.

**This plugin is the first to do all of it in one product, and it must beat both count tools at counting.**

The logging category on WooCommerce.com is already busy, so the marketplace submission must **lead with counts, reasons and shrinkage value, not with the log.**

### Gaps in the market this plugin closes

- WooCommerce core keeps no stock history and no cost history.
- On WooCommerce.com, the four stock loggers (GP Product History and Inventory Logs, Product and Order Change Log, Smart Stock and Inventory Manager, Product Stock Manager) have no reasons, no counts and no loss value.
- Every logger starts recording on activation. GP's documentation says "Only changes made after activation are logged"; Stock Alibi, Stock Desk and Inventory History say the same.
- GP Product History and Inventory Logs has no export and no retention setting. Its logs are only removed when the plugin is deleted.
- Stocktake keeps its best features in Pro: approval, multiple counters, the full audit trail, valuation, shrinkage trend, PDF and Excel. Its free version keeps only the last restore point and does not mention multiple locations or reason codes.
- ATUM Stock Takes needs ATUM and costs about €210 a year for one site. It does not describe scanning beyond showing barcodes, assigning counts to staff, or undoing an applied count.
- Shopify has reason codes but keeps only 180 days of history per variant and cannot export it. Merchants there say they cannot report shrinkage for tax by date range.
- Scanventory, the only WooCommerce.com product built around scanning, is rated 2.3 from 6 reviews, with complaints that its app is hard to use.

### WooCommerce.com Marketplace competitors

| Plugin | Vendor | Price | Traction | What it does | Reasons, counts, value |
|---|---|---|---|---|---|
| GP Product History and Inventory Logs | Goal Prevail | $49/yr | v1.0.4, published 28 Oct 2026, no ratings, no feature requests | Stock log with old and new quantity, user and order; order status and notes log per product; 30-day sales and low stock analytics; 3 optional emails; 7 shortcodes; product exclusions | None. No export or retention described; logs deleted only on uninstall; reads the latest 5,000 order notes by default |
| Product and Order Change Log | Nuvirro | $49/yr | v1.0.1, published 12 Sep 2026, no ratings | Logs title, price, sale price and stock edits plus order status and address edits, with old and new value, user, email and IP; CSV export; retention setting | None. Only wp-admin edits described; API, imports and bulk edits not mentioned |
| Smart Stock and Inventory Manager | StoreApps | $49/yr | v1.5.0, no ratings | Bulk stock and price editor with a stock log page; CSV export and import | None. Log fields not described; page warns the import "needs refactoring" |
| Product Stock Manager | Addify | $49/yr | 100+ installs, 3.0 (3 reviews) | Stock grid, restock history, log of changes made in the extension, stock value dashboard | None. Reviews report bugs with variations and saving |
| Scanventory | eStudios Designs | $159/yr | 300+ installs, 2.3 (6 reviews) | QR labels, mobile app to raise or lower stock, log of who changed what | No reason codes, variance or value; app called hard to use |
| Bulk Stock Management | Woo | $49/yr | 3K+ installs, 3.5 (2 ratings) | Bulk stock editing and a printable stock report | No history, counts or export |

No count, stocktake or shrinkage extension is listed on WooCommerce.com today.

### WordPress.org and other sellers

| Plugin | Vendor / where sold | Price | Traction | What it does and its limits |
|---|---|---|---|---|
| Stocktake | Eren Labs, WordPress.org and own site | Free; Pro $79/yr (1 site), $249 (5), $499 (20) | 10+ installs, no reviews, updated weekly | Full, partial and cycle counts; blind counts; USB and phone camera scanning (camera in beta); counts while the store trades; one-click apply with backup and undo; variance in units and money. Pro only: approval, multiple counters, full restore history, valuation, shrinkage trend, PDF and Excel, count reminders. No reason codes or locations mentioned; undo cannot bring back a product deleted after the apply |
| ATUM Inventory Management | Stock Management Labs, WordPress.org | Free; add-ons paid | 10,000+ installs, 4.7 (128 reviews) | Stock Central, suppliers, purchase orders, purchase price, locations; Inventory Logs with fixed types (Reserved Stock, Lost in Post, Customer Returns, Inbound Stock, Warehouse Damages). No full stock history view. Reviews mention counts that stopped matching after months and a high price |
| ATUM Stock Takes | Stock Management Labs, own site | About €210/yr for 1 site | Not shown | Count lists filtered by category, supplier and location; ATUM quantity beside each count; summary of differences and value; one-step reconcile; printable PDF count sheets. Needs ATUM. No undo, staff assignment or scanning described |
| ATUM Action Logs | Stock Management Labs, own site | Paid, price not shown | Not shown | Records changes across ATUM add-ons and WooCommerce actions |
| Stock Alibi | Archimidis Mertzanos, WordPress.org | Free | Fewer than 10 installs, v1.0.1 | Stock and price change log with the source of each change (order, REST key, CSV file, WP-CLI, cron, other plugin by name); detects direct database changes; flags anomalies such as double reductions; CSV export; 180-day default retention. Read only: no reasons, counts or values |
| Stock Desk | YoOhw Studio, WordPress.org | Free; Premium not priced | Fewer than 10 installs | Bulk adjustments that require a reason, stock history with source and reason, CSV export. At most 25 products at a time; no counts or values |
| Stockkeeper | Dimdul, WordPress.org | Free | Fewer than 10 installs | Stock dashboard, low stock emails, audit log with before, after and reason; no counts or cost |
| Stock History and Reports Manager | WPFactory, WordPress.org | Free; Pro not priced | 100+ installs, 5.0 (1 review) | Stock snapshots at set intervals; emails in Pro. No movement ledger or counts |
| Stock Manager for WooCommerce | StoreApps, WordPress.org | Free | 20,000+ installs, 4.2 (131 reviews) | Stock and price editor with a stock log and stock as of a date; import warned as unsafe |
| Inventory History | Yashar, WordPress.org | Free | 100+ installs, 4.1 (8 reviews) | Simple stock log; last updated 6 years ago, tested to WordPress 5.4 |
| WC Price History | Konrad Karpieszuk, WordPress.org | Free; Pro | 5,000+ installs, 5.0 (27 reviews) | Stores price changes to show the lowest 30-day price (EU Omnibus); no stock, cost or user record |
| WooCommerce Activity Log | nikanwp, CodeCanyon | $89 one-time | 17 sales | Logs price, stock, stock status and SKU changes by user; tested only to WordPress 6.8 |

WP Activity Log's WooCommerce extension was closed on WordPress.org in October 2024. No dedicated stock audit or stocktake plugin was found on CodeCanyon.

### Already in WooCommerce and Shopify (do not duplicate; read and extend)

- **WooCommerce order notes:** core adds "Stock levels reduced" / "Stock levels increased" notes per order. No product-side history; nothing for manual edits, imports or other plugins. **We parse these notes to rebuild history on activation.**
- **WooCommerce Cost of Goods Sold (core since 10.3):** cost field on products and variations, cost saved on each order item. Stores only the current cost; no cost history, no stock valuation, no multi-currency in the first version. **We read this field as the default cost source.**
- **WooCommerce Analytics > Stock:** current stock status only, no movements or dates.
- **Shopify inventory history:** reasons on adjustments (Correction, Count, Received, Return restock, Damaged, Theft or loss, Promotion or donation) and who made each change, but only 180 days per variant, one variant at a time, no export, no date-range report.

---

## 3. Feature comparison of the main competitors

| Feature | GP Logs | Change Log (Nuvirro) | Stock Alibi | Stocktake (free / Pro) | ATUM + Stock Takes | **Ours** |
|---|---|---|---|---|---|---|
| Stock change log with user and order | Yes | wp-admin edits | Yes, every source | Applied counts only | Inventory Logs; Action Logs paid | **Yes, every source** |
| History before activation | No | No | No | No | No | **Rebuilt from past order notes** |
| Reason on manual changes | No | No | No | No | 5 fixed log types | **Required, custom list** |
| Opening and closing balance by period | No | No | No | No | No | **Yes** |
| Physical counts | No | No | No | Yes | Yes (add-on) | **Yes** |
| Blind counts and scanning | No | No | No | Yes, camera in beta | Not described | **Yes** |
| Approval and recount | No | No | No | Pro | Not described | **Yes** |
| Undo an applied count | No | No | No | Last one free, all in Pro | Not described | **Any count** |
| Variance at cost | No | No | No | Yes | Value discrepancy | **Cost and retail** |
| Shrinkage by reason, staff, location | No | No | No | Pro trend only | No | **Yes** |
| Price and cost history | No | Price only | Price only | No | No | **Price and cost** |
| Anomaly detection | No | No | Yes | Negative stock warning | No | **Yes** |
| Alerts | 3 emails | No | No | Pro reminders | No | **Thresholds, email, Slack, webhook** |
| Export | Not described | CSV | CSV | CSV; PDF and Excel Pro | PDF | **CSV, Excel, PDF, scheduled** |
| Multiple locations | No | No | No | Not mentioned | With Multi-Inventory | **Built-in storage locations, or our Multi Locations Inventory** |
| HPOS | Yes | Yes | Yes | Not stated | Yes | **Yes** |

---

## 4. Where we beat every competitor

Every competitor feature worth having is in our version 1.0.

| Capability | Best competitor today | Ours |
|---|---|---|
| Source of each change | Stock Alibi: order, REST key, CSV file, WP-CLI, cron, plugin name, direct database changes | The same sources, plus a required reason and note on every manual change |
| History before install | None: every logger starts at activation | Past movements rebuilt from WooCommerce order notes, marked as rebuilt |
| Reasons | Shopify: 7 fixed reasons; ATUM: 5 fixed log types | Default list plus custom reasons, each set as stock in or out and as shrinkage or not |
| Counts | Stocktake: full, partial, cycle and blind counts, counting while trading | The same, plus scheduled counts, ABC cycle plans, per location counts and staff assignment |
| Scanning | Stocktake: USB scanners, phone camera in beta | USB, Bluetooth and phone camera in the browser, reading our Barcode and QR Code labels and core GTIN |
| Approval | Stocktake Pro: recount and approval | Recount on mismatch, approval above a set value, included in the one price |
| Undo | Stocktake: last apply free, history in Pro; ignores products deleted later | Undo any applied count or bulk adjustment, keeping sales made since, with a clear note on anything that cannot return |
| Loss value | Stocktake Pro: shrinkage trend; ATUM: value discrepancy per count | Shrinkage dashboard by reason, product, category, location and staff, at cost and retail, over any dates |
| Period report | None | Opening stock, sales, refunds, receipts, adjustments and closing stock per period, in units and value |
| Stock as of a date | Stock Manager for WooCommerce | Stock and stock value as of any date, per product, category or location |
| Anomalies | Stock Alibi: double reductions, negative stock, syncs overwriting sales | The same checks, plus large adjustments, changes out of hours and repeated adjustments by one user |
| History length and export | Shopify: 180 days, no export; GP: no export | Kept as long as the merchant chooses; CSV, Excel and PDF, on demand or emailed on a schedule |
| Price and cost history | WC Price History and Stock Alibi: price only | Regular, sale and cost price history with who, when and source |
| Price and scope | $49 for a log; $79 for Stocktake Pro; about €210 plus ATUM for ATUM Stock Takes | One plugin at $79 covering all of the above |

---

## 5. Pain points from listings, reviews and forums

- **Nobody knows who changed stock:** a WordPress.org thread asked for product history showing who changed what; product revisions did not record price or stock, and WooCommerce support suggested hiring a developer.
- **History starts too late:** every logger records only from activation, so a merchant who installs it after a problem still cannot see the cause.
- **Loss cannot be reported:** Shopify merchants cannot list adjustments by date range to record shrinkage for tax, cannot export history, and cannot see who made an adjustment in Stocky.
- **Counts drift:** an ATUM reviewer found stock counts no longer matched after eight months and went back to spreadsheets.
- **Paywalls inside paid tools:** Stocktake's approval, multiple counters and valuation are Pro only; ATUM Stock Takes needs ATUM plus about €210 a year.
- **Apps nobody wants to install:** Scanventory needs a phone app that reviewers call hard to use. Stocktake's camera scanning is still in beta.
- **Fragile imports and editors:** two StoreApps listings warn that their import needs refactoring; Addify reviewers report saves that do not stick on variations.
- **Weak demand signals on the marketplace:** GP and Nuvirro have no ratings and no feature requests yet; the core request has 18 votes. Demand is real but quiet, another reason to lead with counts and shrinkage rather than logging.

**Build implications:** capture every source (not only wp-admin), never lose history on uninstall, make variations first-class everywhere, no app install, and include every trust feature (blind count, recount, approval, undo) in the one price.

---

## 6. Differentiators (lead with these in the submission and product page)

1. **One plugin from log to loss value.** Ledger, reasons, counts, variance and shrinkage in one product, where today a merchant needs a logger plus a count tool and still has no loss report.
2. **History from before install.** On activation the plugin reads past order notes and rebuilds sales and refund movements, so the first report is not empty.
3. **Every manual change has a reason.** Product screen, quick edit, bulk edit, REST API and our own adjustment screen all ask why, using the merchant's own list.
4. **Period report an accountant can use.** Opening and closing stock with every movement between, in units and at cost, for any month or year.
5. **Counts without an app.** Count on a phone browser by camera, or with any USB or Bluetooth scanner, while the store keeps selling.
6. **Blind counts, recounts and approval included.** No Pro tier for the features that make a count trustworthy.
7. **Undo any applied count or bulk adjustment,** not only the last one.
8. **Shrinkage dashboard.** Value of missing stock by reason, product, category, location and staff member, with the shrinkage rate as a share of sales.
9. **Anomaly alerts.** Large adjustments, unexplained changes, double reductions, negative stock and changes out of hours are flagged with evidence.
10. **Price and cost history in the same ledger,** with core's cost field read automatically.
11. **Works with our catalog.** Per location ledgers, counts and transfers with our Multi Locations Inventory, and scanning of labels printed by our Barcode and QR Code plugin.
12. **Entries cannot be edited or deleted.** A wrong adjustment is fixed by a new entry, so the record stays complete.

---

## 7. Feature specification (all in version 1.0)

Each module lists features, then **acceptance criteria** the build must meet.

### 7.1 Stock ledger

**Features**

- A record of every stock change for products and variations: old quantity, change, new quantity, date, user, source, reason, note and reference (order, refund, count, adjustment batch, import file, API key).
- Sources recorded:
  - checkout and order status changes;
  - cancellations and failed orders that return stock;
  - refunds with restock;
  - order item edits in the admin order screen;
  - product edit screen, quick edit, bulk edit;
  - REST API (with the API key description or application password name);
  - CSV product import (with the file name);
  - WP-CLI;
  - scheduled tasks (cron / Action Scheduler);
  - other plugins, identified by plugin name;
  - direct `_stock` meta writes that bypass WooCommerce functions;
  - direct database changes found by a background check (see 7.1 "Direct database check").
- Changes from one request grouped together, so a bulk edit or import shows as one event with its lines.
- Period view per product, category or whole store: opening balance, sales, refunds, receipts, adjustments, transfers and closing balance, in units and at cost.
- Stock and stock value as of any past date.
- Stock status, manage stock and backorder setting changes recorded alongside quantities.
- History rebuilt from past order notes on activation, marked as rebuilt, with an opening balance worked back from today's stock.
- Entries cannot be edited or deleted from the screens; corrections are new entries that point to the original.
- Filters by product, SKU, category, source, reason, user, order, location and dates; saved views and linkable filtered views (filters in the URL).
- History panel on the product edit screen (per variation too) and a "Stock movements" box on each order.
- Bundles, composite products and kits: component stock changes linked to the parent order line.

**Direct database check**

- Background job (interval set in settings) compares current `_stock` for every managed product against the last ledger balance.
- Any difference is written as a ledger entry with source "Unknown / direct database change" and raises an anomaly flag.

**Rebuilt history**

- Runs once on activation in the background (Action Scheduler), with progress shown, and can be re-run from Tools.
- Parses core order notes for stock reductions and increases per order item (verify current note wording, including translated sites; fall back to order items plus order status history where notes are missing).
- Builds sale and refund movements only (core does not record manual edits), each marked `is_rebuilt = 1`.
- Works out the opening balance backwards from today's stock; the oldest rebuilt point is shown as "Rebuilt opening balance".
- Merchant can set how far back to rebuild (default: 12 months) and skip it entirely.

**Acceptance criteria**

- A sale, cancel, refund with restock, admin order item edit, product screen edit, quick edit, bulk edit, REST update, CSV import, WP-CLI update and a third-party plugin calling `wc_update_product_stock()` each produce exactly one ledger line with the correct source.
- A direct `update_post_meta( $id, '_stock', ... )` produces a line with source "Direct meta write".
- A raw SQL change to `_stock` is detected by the next background check.
- Running balance on every line matches the product's live stock after the line.
- No line can be edited or deleted through the UI, REST or WP-CLI; corrections create a new line linked to the original.
- Variations have their own ledger and appear grouped under the parent.

### 7.2 Reason codes and adjustments

**Features**

- Default reasons: Damaged, Lost, Theft, Count correction, Received, Customer return, Supplier return, Sample, Promotion or donation, Expired, Internal use.
- Custom reasons. Each reason has: direction (stock in, stock out, either), counts as shrinkage (yes/no), note required (yes/no), photo required (yes/no), active/archived. Reasons in use can be archived, not deleted.
- A reason is asked for on the product screen, quick edit and bulk edit when stock changes by hand; required or optional per role.
- REST API and WP-CLI accept a reason and note with each stock change.
- Adjustment screen for many products at once: set, add or remove stock with one reason, with a preview of the change and **no limit on product count** (Stock Desk is limited to 25).
- Goods received entry by scan or by hand, with supplier and reference.
- Transfers between locations, recorded as out of one location and into another: with our Multi Locations Inventory for the products it manages, and with Stock Audit's own simple locations for every other product (2026-12-30).
- Approval needed for adjustments above a set quantity or value (threshold in settings).
- Undo any bulk adjustment, keeping sales and receipts made since.

**Acceptance criteria**

- Saving a product with a changed stock quantity and no reason is blocked when the reason is required for that role, with a clear inline message; nothing is saved.
- Bulk edit of 1,000+ products with a reason completes in background batches and shows as one grouped event.
- An adjustment above the approval threshold is held as "Pending approval" and changes no stock until approved.
- Undoing a bulk adjustment reverses only the adjustment's own deltas; sales made since stay counted.

### 7.3 Stock counts

**Features**

- Full, partial and cycle counts, built by category, tag, location, supplier, stock status, best sellers, slow movers or a random sample.
- Cycle count plans that split products into A, B and C groups by sales value and count each group at its own frequency.
- Scheduled counts that open on a set day and notify the assigned staff.
- Assign counts or sections of a count to staff members; each counted line records who counted it.
- Blind count mode that hides expected quantities from counters.
- Counting while the store trades: each line records the stock at the moment it was counted, so sales during the count are not treated as missing.
- Count screen that works in a phone or tablet browser with no app (responsive, large touch targets, works on a poor connection with local queue and retry).
- Scanning by phone camera, USB or Bluetooth scanner. Codes matched by SKU, core GTIN, UPC, EAN or ISBN, and labels printed by our Barcode and QR Code plugin.
- Tally mode (each scan adds one) and quantity mode (enter the number).
- Pause and resume; several staff counting the same session at once.
- Recount requested automatically when a line differs by more than a set amount, and by a second counter if the merchant chooses.
- Approval before stock is updated, with the option to accept some lines and send others back.
- Apply with a backup, and undo any applied count later.
- Printable count sheets in PDF for counting on paper, with entry of the results afterwards.

**Count lifecycle (states)**

`Draft → Open → Counting → In review (recounts) → Awaiting approval → Applied → (Undone)`; also `Cancelled`.

**Counting while trading (how)**

- Each counted line stores `expected_at_count` = live stock at the moment the line was saved.
- On apply, the change written is `counted − expected_at_count`, applied as a delta to the live stock, so sales between counting and applying are kept.

**Undo an applied count**

- Reverses the count's own deltas as new ledger lines (source "Count undone").
- Sales, refunds and receipts made since stay counted.
- Products or variations deleted since the apply are listed with a clear note that they cannot be restored.

**Acceptance criteria**

- Two counters scanning the same session at the same time never lose a scan or double count a line.
- In blind mode no expected quantity reaches the counter's browser (not in HTML, JSON or JS).
- A sale during a count does not show as a loss after apply.
- Camera scanning works in current Chrome (Android) and Safari (iOS) without installing anything.
- Undo of any past applied count (not only the last) produces correct final stock.

### 7.4 Variance report

- Expected against counted stock per line, with the difference in units, at cost and at retail price.
- Totals by category, location and counter, with count accuracy as a percentage.
- Each difference given a reason when the count is approved; default "Count correction".
- History of counts per product, to show items that are often wrong.
- Export as CSV, Excel or PDF.

**Acceptance criteria:** totals on screen equal the sum of exported lines; accuracy % = lines with zero difference ÷ lines counted (also show value accuracy).

### 7.5 Shrinkage dashboard

- Value of missing stock over any date range, at cost and retail, by reason, product, category, location and staff member.
- Shrinkage = sum of ledger lines whose reason is marked "counts as shrinkage" (including count corrections that reduce stock).
- Shrinkage rate as a share of sales for the same period, and comparison with the previous period.
- Top products and categories by loss value.
- Trend chart by month.
- Drill down from any figure to the ledger entries behind it.

**Acceptance criteria:** every figure on the dashboard links to a filtered ledger view whose total equals that figure.

### 7.6 Valuation and cost

- Cost read from core's Cost of Goods field by default, with our own cost field as a fallback for stores that do not use it.
- Cost history kept in the ledger, so past reports use the cost that applied at the time (cost snapshot stored on each ledger line).
- Stock value at cost and at retail on any date, by product, category and location.
- Where cost is missing, value at selling price with the gap flagged.

### 7.7 Price and cost history

- Regular price, sale price, sale dates and cost changes for products and variations, with who, when and source.
- Price history chart on the product screen.
- Export with the rest of the ledger.

### 7.8 Anomalies and alerts

- Flags:
  - negative stock without backorders;
  - orders that reduced stock twice;
  - syncs that overwrote stock after a sale (a set-stock that ignores a sale recorded seconds earlier);
  - changes with no known source;
  - adjustments above a set quantity or value;
  - changes outside business hours;
  - repeated adjustments by one user on one product (count and window set in settings).
- Each flag links to the entries that support it, and can be marked as reviewed with a note.
- Alerts by email, Slack or webhook, sent at once or as a daily or weekly digest.
- Variance alerts when a count differs by more than a set value.

### 7.9 Reports and exports

- Ledger, period report, variance, shrinkage, valuation and price history, each as CSV, Excel (.xlsx) or PDF.
- Scheduled reports emailed to chosen people or roles, for example a monthly stock reconciliation for the accountant.
- Exports with no row limit, built in the background for large stores; download link when ready.

### 7.10 Permissions

- Separate capabilities: view ledger, adjust stock, count, approve counts and adjustments, manage settings.
- A "Stock Counter" role that sees only the count screen.
- A "Stock Clerk" role that views the ledger and reports, changes stock and counts, but cannot approve or change settings (owner's decision 2027-01-01, BUILD-PLAN 5.25).
- A Roles settings section: every role with a checkbox per plugin capability (owner's decision 2027-01-01, BUILD-PLAN 5.26).
- Administrators and shop managers get full access on activation.

Suggested capability names: `sia_view_ledger`, `sia_adjust_stock`, `sia_count_stock`, `sia_approve`, `sia_manage_settings`.

### 7.11 Settings

- History retention: keep forever (default) or for a set period, with older entries summarised into period totals so reports still work.
- Reason list, required reasons per role, approval thresholds, alert thresholds and business hours.
- Direct database check interval.
- Rebuild past history: on/off and how far back.
- Uninstall always keeps the history (counts, settings and the Stock Counter and Stock Clerk roles too); there is no option to remove it (owner's decision 2026-12-31, BUILD-PLAN 5.23).

### 7.12 Compatibility, performance and developer

- HPOS and legacy order storage; Cart and Checkout blocks.
- Compatible with the latest two versions of WordPress and WooCommerce; passes QIT.
- Our Multi Locations Inventory: ledger, counts and transfers per location.
- Our Barcode and QR Code: labels scan straight into counts and adjustments.
- Product Bundles, Composite Products and WooCommerce Subscriptions handled correctly.
- Custom database tables with indexes, tested with millions of entries; **one small write per order line at checkout**.
- Background jobs through Action Scheduler.
- Personal data export and erase: user details removed from entries, stock history kept.
- No calls to outside servers (Slack/webhook alerts only go to URLs the merchant enters).
- Modern React admin that matches the WooCommerce admin screens.
- REST API for ledger, adjustments, counts and reports; WP-CLI commands; hooks on every entry, adjustment and count.
- Translation ready, with translations for at least 20 languages.
- Multisite: separate history per site.
- Status shown in WooCommerce Status and Site Health, with a system report section for support.

---

## 8. Pricing and name

- **Price:** $79 per year. Loggers are $49, Stocktake Pro is $79, ATUM Stock Takes is about €210 on top of ATUM. $99 is possible if the period report and shrinkage dashboard test well with buyers.
- **Name ideas:** "Inventory Audit and Stock History for WooCommerce", "Stock Audit and Shrinkage for WooCommerce", "Stock Ledger and Counts for WooCommerce". Audit or counts in the name tells the reviewer this is more than a log. Check each against existing listings first. "Inventory Logs", "Change Log" and "Stock Manager" are taken in some form.

---

## 9. Out of scope (on purpose)

- **Purchase orders and suppliers.** Separate product; our planned Supplier and Purchase Order plugin can feed receipts into the ledger later. (Goods received entry with a supplier name/reference is in scope.)
- **Selling from several locations.** Storefront location choice and per-location order allocation stay with our Multi Locations Inventory. Stock Audit keeps only simple storage locations (where the stock sits) so transfers, counts and reports work without it (decided 2026-12-30, BUILD-PLAN 5.22).
- **Reordering and demand forecasts.** Outside an audit tool's purpose.
- **Lowest 30-day price display (EU Omnibus).** Storefront feature that free plugins handle.
- **General activity log for orders, customers and settings.** Stock, price and cost only.
- **Point of sale.** Sales from POS plugins are recorded as a source; we do not sell at the till.

---

## 10. Marketplace approval checklist

- Business review: four listings already log stock, so lead with counts, reasons and shrinkage value, include the comparison table, and explain why this is not a copy of GP Product History and Inventory Logs or Product and Order Change Log.
- UX review: single core purpose (an audit of stock), works out of the box, only necessary settings. Logging starts on activation; counts and reasons need no setup beyond the default list.
- Latest two WordPress and WooCommerce versions; QIT activation, security and E2E tests pass.
- Critical flows tested and documented for reviewers:
  1. manual change with reason;
  2. bulk adjustment and undo;
  3. full count with scanning;
  4. blind count;
  5. recount and approval;
  6. applying and undoing a count;
  7. shrinkage report;
  8. period report export.
- Name follows Woo trademark guidelines and is distinct from existing listings.
- Demo site with sample history, a finished count and shrinkage data, plus testing instructions.

---

## 11. Suggested architecture (technical plan for the build)

### 11.1 Stack

- PHP 7.4+ (match current WooCommerce minimum; verify), PSR-4 autoloading via Composer, namespaced classes.
- Admin UI in React using `@wordpress/scripts`, `@wordpress/components` and `@woocommerce/components` so screens match WooCommerce admin. Register pages through the WooCommerce admin navigation.
- Count screen: a separate lightweight React page that works full-screen on phones; camera scanning via the browser's `BarcodeDetector` API where available with a bundled JS fallback library (no external CDN).
- Background work: Action Scheduler (bundled with WooCommerce).
- Declare HPOS (`custom_order_tables`) and Cart/Checkout blocks compatibility with `FeaturesUtil::declare_compatibility`.

### 11.2 Suggested database tables

All tables use `$wpdb->prefix . 'sia_...'`, created with `dbDelta`, versioned with a schema option for upgrades.

**`sia_ledger`** (append-only; the heart of the plugin)

| Column | Type | Notes |
|---|---|---|
| id | BIGINT UNSIGNED PK AI | |
| product_id | BIGINT UNSIGNED | variation ID for variations |
| parent_id | BIGINT UNSIGNED | parent product for variations, else 0 |
| location_id | BIGINT UNSIGNED NULL | Multi Locations Inventory location |
| event_id | BIGINT UNSIGNED NULL | groups lines from one request/batch |
| type | VARCHAR(32) | sale, cancel, refund, order_edit, manual, adjustment, count, count_undo, adjustment_undo, transfer_out, transfer_in, receipt, import, api, cli, cron, plugin, direct_meta, direct_db, rebuilt, correction |
| source | VARCHAR(64) | screen / API key name / file name / plugin slug |
| reason_id | BIGINT UNSIGNED NULL | |
| qty_before | DECIMAL(18,4) | decimals allowed for stores using fractional stock |
| qty_change | DECIMAL(18,4) | |
| qty_after | DECIMAL(18,4) | |
| unit_cost | DECIMAL(18,6) NULL | cost at the time |
| unit_price | DECIMAL(18,6) NULL | retail at the time |
| user_id | BIGINT UNSIGNED NULL | 0 for guest/system |
| order_id | BIGINT UNSIGNED NULL | |
| order_item_id | BIGINT UNSIGNED NULL | |
| ref_type / ref_id | VARCHAR(32) / BIGINT | count, adjustment, refund, import |
| corrects_id | BIGINT UNSIGNED NULL | points to the line it corrects |
| note | TEXT NULL | |
| attachment_id | BIGINT UNSIGNED NULL | photo evidence |
| is_rebuilt | TINYINT(1) | 1 for history rebuilt from notes |
| created_at | DATETIME (UTC) | |

Indexes: `(product_id, created_at)`, `(created_at)`, `(order_id)`, `(reason_id, created_at)`, `(user_id, created_at)`, `(location_id, created_at)`, `(event_id)`, `(type, created_at)`.

**Other tables**

- `sia_events` — one row per request/batch: id, kind, source, user_id, line_count, created_at.
- `sia_reasons` — id, label, slug, direction, is_shrinkage, note_required, photo_required, sort, status.
- `sia_price_history` — id, product_id, field (regular, sale, sale_from, sale_to, cost), old_value, new_value, user_id, source, created_at.
- `sia_counts` — id, title, kind (full, partial, cycle), scope (JSON filters), location_id, blind, status, scheduled_for, created_by, approved_by, applied_at, undone_at, created_at.
- `sia_count_lines` — id, count_id, product_id, section, assigned_to, counted_by, expected_at_count, counted_qty, recount_qty, recount_by, status, reason_id, note, counted_at.
- `sia_count_scans` — id, count_id, line_id, code, qty, user_id, device, created_at (raw scan log for concurrency and audit).
- `sia_adjustments` — id, status (pending, approved, rejected, applied, undone), reason_id, note, created_by, approved_by, applied_at, undone_at.
- `sia_adjustment_lines` — id, adjustment_id, product_id, location_id, mode (set, add, remove), qty, qty_before, qty_after.
- `sia_anomalies` — id, rule, product_id, ledger_ids (JSON), severity, status (open, reviewed), reviewed_by, review_note, created_at.
- `sia_period_totals` — summarised totals when retention trims old lines: period, product_id, location_id, opening, sales, refunds, receipts, adjustments, transfers, closing, value fields.
- `sia_reports_schedule` — id, report, filters (JSON), format, recipients, frequency, next_run.

### 11.3 Capturing stock changes (hooks to use; verify each against current WooCommerce)

- Before/after quantity on any `wc_update_product_stock()` call: `woocommerce_product_before_set_stock` / `woocommerce_variation_before_set_stock` and `woocommerce_product_set_stock` / `woocommerce_variation_set_stock`.
- Order reductions/restores per item: `woocommerce_reduce_order_item_stock`, `woocommerce_restore_order_item_stock`.
- Refund restock: `woocommerce_restock_refunded_item`.
- Admin order item edits: the stock adjustment WooCommerce makes when line items change (`wc_maybe_adjust_line_item_product_stock`) — detect and tag as `order_edit`.
- Product saves and price changes: `woocommerce_product_object_updated_props` / `woocommerce_update_product` / `woocommerce_update_product_variation` (compare old vs new for price, sale, dates, cost, stock status, manage stock, backorders).
- Direct meta writes: `update_post_meta` / `updated_post_meta` / `added_post_meta` on `_stock` where the change did not come through the hooks above (use a per-request "already logged" registry to avoid duplicates).
- CSV import: WooCommerce product importer hooks to tag lines with the file name.
- REST: detect REST requests and record the API key description or application password name.
- WP-CLI: `defined( 'WP_CLI' )`; cron: `wp_doing_cron()` / Action Scheduler context.
- Other plugins: inspect the call stack once per request and map the calling file to a plugin name (cache the map; keep cost low).
- Reason on manual edits: inject a reason/note field next to the stock field on the product screen, quick edit and bulk edit; validate before save and pass to the ledger writer through a request-scoped context.

**Performance rule:** at checkout, write exactly one `sia_ledger` row per order line with a single prepared `INSERT`; no extra queries for reports. Anomaly checks that need history run in the background.

### 11.4 Cost source

- Default: core Cost of Goods value (verify the API, expected to be `$product->get_cogs_value()` when the COGS feature is enabled).
- Fallback: our own `_sia_cost` meta field on products and variations, shown only when core COGS is not enabled.
- Every ledger line stores `unit_cost` at the time so past reports never change when cost changes.

### 11.5 Integrations

- **Own locations (built in, 2026-12-30):** see BUILD-PLAN 5.22. A product is kept either by Extendons (its "Use Multi Inventory" is on) or by Stock Audit's own locations, never both.
- **Multi Locations Inventory (Extendons):** read its locations and per-location stock; write `location_id` on ledger lines; transfers as paired `transfer_out` / `transfer_in` lines sharing one `event_id`.
- **Barcode and QR Code for WooCommerce (FmeAddons):** read the code/meta it prints so scans resolve to products.
- **Product Bundles / Composite Products / Subscriptions:** link component stock lines to the parent order line via `order_item_id`.

### 11.6 REST API (namespace `sia/v1`, verify naming once the plugin name is final)

- `GET /ledger` (filters, pagination, cursor), `GET /ledger/{id}`
- `POST /adjustments`, `POST /adjustments/{id}/approve`, `POST /adjustments/{id}/undo`
- `GET|POST /counts`, `POST /counts/{id}/scans`, `POST /counts/{id}/lines/{line}`, `POST /counts/{id}/approve`, `POST /counts/{id}/apply`, `POST /counts/{id}/undo`
- `GET /reports/{period|variance|shrinkage|valuation|price-history}`, `POST /exports`
- `GET|POST /reasons`
- All routes check the capabilities in 7.10.

### 11.7 WP-CLI

- `wp sia ledger list`, `wp sia ledger export`
- `wp sia adjust --product=<id> --qty=<n> --mode=set|add|remove --reason=<slug> --note=<text>`
- `wp sia count create|apply|undo`
- `wp sia rebuild-history --months=<n>`
- `wp sia check-db`

### 11.8 Developer hooks (examples)

- Actions: `sia_ledger_entry_added`, `sia_adjustment_applied`, `sia_adjustment_undone`, `sia_count_applied`, `sia_count_undone`, `sia_anomaly_flagged`.
- Filters: `sia_ledger_entry_data`, `sia_detect_source`, `sia_reason_required`, `sia_anomaly_rules`, `sia_export_columns`.

---

## 12. Suggested build order (for planning only; all ships in 1.0)

1. Plugin skeleton, tables and migrations, capabilities, HPOS/blocks compatibility declaration.
2. Ledger writer and source detection for every source in 7.1, with the no-duplicate request registry. Everything else depends on it.
3. Reasons and manual-change reason prompts (product screen, quick edit, bulk edit, REST, WP-CLI).
4. Price and cost history; cost source (core COGS + fallback).
5. Ledger UI: filters, saved views, product history panel, order stock movements box.
6. Adjustment screen, goods received, approval thresholds, undo of bulk adjustments.
7. Counts: builder, ABC cycle plans, scheduling, assignment, blind mode, phone count screen, scanning (camera, USB, Bluetooth), tally/quantity modes, concurrency, recount, approval, apply with backup, undo, PDF count sheets.
8. Variance report.
9. Period report, stock as of a date, valuation.
10. Shrinkage dashboard with drill-down.
11. Anomaly rules, direct database check, alerts (email, Slack, webhook, digests).
12. Rebuilt history from order notes.
13. Exports (CSV, Excel, PDF), scheduled reports, background export jobs.
14. Integrations: Multi Locations Inventory, Barcode and QR Code, Bundles, Composite, Subscriptions.
15. Retention and period summarising, uninstall (keeps history), privacy export/erase, multisite, Site Health/status report.
16. Translations, QIT, reviewer test flows, demo site with sample data.

---

## 13. Testing plan

- Unit tests (PHPUnit with the WooCommerce test framework) for the ledger writer, source detection, running balance, period totals, shrinkage and variance maths, undo logic.
- E2E tests (Playwright, as QIT uses) for the 8 reviewer flows in section 10.
- Load test: seed 1–5 million ledger lines and 50,000 products; ledger filters and reports must stay responsive (target under 2 seconds for a filtered page) and checkout must add no noticeable time.
- Concurrency test: two or more counters scanning the same count session at once.
- Compatibility matrix: latest two WordPress and WooCommerce versions, HPOS on/off, compatibility mode, block and classic checkout, PHP 7.4–8.3 (verify current range).

---

## 14. Decisions to settle before development

These are Zain's to decide. Until he does, build with the suggested default and keep it easy to change.

1. **Name and positioning.** The proposal's name leads with history, which is the crowded part. Decide whether to lead with audit or counts. *Default for the build:* working slug from section 1.
2. **Rebuilding past history.** Order notes give past sales and refunds but not manual edits. Test on real stores how reliable the rebuilt history is before promising it on the product page. *Default:* build it, mark every rebuilt line clearly.
3. **Cost source.** Core Cost of Goods as main source and our own field only as a fallback, or also read popular cost plugins. *Default:* core plus our fallback only.
4. **Scanning.** Build camera scanning into this plugin, or require our Barcode and QR Code plugin for it. *Default:* build scanning in (keeps the plugin complete on its own); label printing stays in the Barcode plugin.
5. **Overlap with Store Reports.** The Store Reports proposal also has a profit and cost report and low stock. Decide which plugin owns cost entry so the two do not conflict when a store buys both. *Default:* read core COGS first in both.
6. **Release plan.** Shipping every feature in 1.0 makes the first build and the review larger. Set the release date with the current team size (5 people) in mind, and test each module fully before submission.

---

## 15. Sources

- New Plugins Proposal for WooCommerce (Product History and Inventory Audit section): https://docs.google.com/document/d/1FB4jY0rLOZKyuQpOUgSAyumM32d9t-_TFqfMwumY-Uc/edit
- Research doc: https://docs.google.com/document/d/1jzvSTYX_Kc7A2Ptk-UIAS814ViBJO7OolX6i2n2dv_w/edit
- GP Product History and Inventory Logs: https://woocommerce.com/products/gp-inventory-logs/ · docs: https://woocommerce.com/document/gp-inventory-logs/ · feature requests: https://woocommerce.com/feature-requests/gp-inventory-logs
- Product and Order Change Log: https://woocommerce.com/products/product-order-change-log/
- Smart Stock and Inventory Manager: https://woocommerce.com/products/smart-stock-inventory-manager/
- Product Stock Manager (Addify): https://woocommerce.com/products/product-stock-manager/
- Scanventory: https://woocommerce.com/products/scanventory/
- Bulk Stock Management: https://woocommerce.com/products/bulk-stock-management/
- WooCommerce feature request, Inventory history: https://woocommerce.com/feature-request/inventory-history
- Stocktake: https://wordpress.org/plugins/stocktake-for-woocommerce/ · free and Pro: https://erenlabs.net/plugins/stocktake/ · comparison: https://erenlabs.net/stocktaking-software/
- ATUM Inventory Management: https://wordpress.org/plugins/atum-stock-manager-for-woocommerce/ · Stock Takes: https://stockmanagementlabs.com/addons/atum-stock-takes/ · add-ons: https://stockmanagementlabs.com/addons/ · Action Logs: https://stockmanagementlabs.crunch.help/en/atum-action-logs/action-logs-overview
- Stock Alibi: https://wordpress.org/plugins/stock-alibi/
- Stock Desk: https://wordpress.org/plugins/yoohw-stock-desk/
- Stockkeeper: https://wordpress.org/plugins/stockkeeper/
- Stock History and Reports Manager (WPFactory): https://id.wordpress.org/plugins/stock-snapshot-for-woocommerce/
- Stock Manager for WooCommerce: https://wordpress.org/plugins/woocommerce-stock-manager/
- Inventory History: https://wordpress.org/plugins/inventory-history/
- WC Price History: https://bo.wordpress.org/plugins/wc-price-history/
- WooCommerce Activity Log (CodeCanyon): https://codecanyon.net/item/woocommerce-activity-log/40184992
- WP Activity Log for WooCommerce (closed): https://fao.wordpress.org/plugins/wp-activity-log-for-woocommerce/
- WooCommerce 10.3, COGS in core: https://developer.woocommerce.com/2025/10/22/woocommerce-10-3-cogs-comes-to-core-and-mcp-beta/ · https://developer.woocommerce.com/2024/12/04/cogs-in-core/
- Shopify adjustment history: https://help.shopify.com/en/manual/inventory-and-locations/adjusting-inventory/adjustment-history · merchant thread: https://community.shopify.com/t/shopify-not-providing-ability-to-run-report-on-inventory-adjustments-no-report-no-help-in-apps/340099
- WordPress.org thread, product history: https://wordpress.org/support/topic/product-history-2/
