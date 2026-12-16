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
| 2 | Data integrity command (`wp ext-sia verify`) | not started |
| 3 | PHPUnit integration tests | not started |
| 4 | Security audit | not started |
| 5 | E2E tests (Playwright) | not started |
| 6 | Load and concurrency | not started |
| 7 | Compatibility matrix | not started |
| 8 | Production build + QIT | not started |
| 9 | Final review | not started |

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

## Waiting for Sareer

(nothing yet)
