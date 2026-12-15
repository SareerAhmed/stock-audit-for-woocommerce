# Prefix change plan

Status: **done** (2026-12-15). The user chose the prefix **`ext_sia`**; the rename covers everything in code and data (scope 2, as recommended). Capabilities and the Stock Counter role were renamed too, so every stored name uses one prefix. What was done: BUILD-PLAN §5.18. The options below are the proposal as written before that choice.

## Why

Plugin Check 2.1.0 guesses a plugin's prefixes from its code and **drops every prefix shorter than 4 characters** (`includes/Scanner/Prefix_Scanner.php`: `strlen( $item ) >= 4`). Our prefix `sia` / `SIA` is 3 characters, so it is dropped and everything we name is reported as "not prefixed": ~139 namespace, ~55 global variable and ~32 hook name warnings (even `$sia_alert`). They are warnings, not errors, but QIT and marketplace reviewers see them. A prefix of 4+ characters removes them.

## Decision 1 — the new prefix

| Option | PHP / hooks / options | Namespace / constants | Notes |
|---|---|---|---|
| **A. `siawc` (recommended)** | `siawc_` | `SIAWC\`, `SIAWC_` | Closest to today's names (SIA + WooCommerce); short; not on Plugin Check's rejected list. |
| B. `stockaudit` | `stockaudit_` | `StockAudit\`, `STOCKAUDIT_` | Most readable, matches the slug; long hook names. |
| C. `staudit` | `staudit_` | `STAudit\`, `STAUDIT_` | Shorter than B, less obvious. |

The text domain and slug `stock-audit-for-woocommerce` do not change.

## Decision 2 — how far to rename

| Scope | What changes | What stays `sia` |
|---|---|---|
| **1. What Plugin Check reports (minimum)** | PHP namespace (`SIA\` → new, 174 files, ~800 references, Composer/autoloader map, tests); constants (`SIA_VERSION`, `SIA_PLUGIN_DIR` … 13); hook names (32 actions/filters: `sia_ledger_entry_added`, `sia_anomaly_rules`, …); global variables in templates and the main file (`$sia_…`, 33). | Options, transients, meta keys, tables, Action Scheduler hooks and group, capabilities, role, REST namespace, admin page slugs, JS globals, CSS classes. Mixed naming afterwards. |
| **2. Everything in code and data (recommended)** | Scope 1 plus: options and transients (`sia_settings`, `sia_db_version`, `sia_rebuild_progress`, `sia_webhook_secret`, …), meta keys (`_sia_cost`, `sia_saved_views`, `_sia_demo`), the 13 tables (`{prefix}sia_ledger` …), Action Scheduler hooks and group, admin-post actions, nonce names, admin page slugs (`sia-ledger` …), JS globals (`SIA_admin`, `SIA_count`), REST namespace (`sia/v1` → e.g. `siawc/v1`; SPEC 11.6 says to settle it once the name is final). | Capabilities and the Stock Counter role, because SPEC 7.10 names them (`sia_view_ledger` …) — unless you want them renamed too. CSS classes (`sia-…`, not checked, only internal). |

Scope 2 is one consistent name; since nothing has been released, there is no outside user to keep working. Scope 1 is smaller but leaves two prefixes in the code for good.

## Data on existing sites (scope 2)

The plugin is not released, so only development and test sites hold data. A one-time upgrade step (DB version 11) keeps that data:

1. Rename the 13 tables (`RENAME TABLE`, per site on a network), only if the new names do not exist.
2. Copy then delete the options, transients and meta keys under their new names (`_sia_cost` holds merchants' costs — copied, never lost).
3. Unschedule the old Action Scheduler actions and schedule the new ones (group change).
4. Capabilities and role: unchanged in scope 2 (if renamed: grant the new ones to the same roles and users, then remove the old).
5. Uninstall and privacy cleanup look for both old and new names for one version.

## Steps

1. You decide 1 and 2 and update CLAUDE.md rule 5 (I give the exact text).
2. One mechanical rename (script with a fixed list of old → new names, no free search and replace), module by module order not needed.
3. The upgrade step above, with a test that runs it on a copy of the old tables and options.
4. Rebuild JS, regenerate the `.pot` (hook names are not translated, so translations are not affected; JSON file names stay).
5. Checks: PHP lint, PHPCS (prefix setting in `phpcs.xml.dist`), full test suite (HPOS on/off), Plugin Check again — target zero prefix warnings — and a browser check of every page, the count screen and an export.
6. Docs: BUILD-PLAN (names everywhere), VERIFY-NOTES unchanged, PROGRESS.

## Risks

- A missed reference breaks one feature quietly; the fixed list, the full test suite (138 tests), PHPCS and a final search for the old prefix catch it.
- Third-party code using our hooks: none yet (unreleased).
- Dev site data (phone-test count #73, demo data) is carried over by the upgrade step; it is also a live test of that step.
