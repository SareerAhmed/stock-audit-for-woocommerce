# Stock Audit for WooCommerce — project rules

## Sources of truth
- Features and requirements: docs/SPEC.md (every feature ships in 1.0).
- Code architecture and structure: ../ai-image-generator-try-on/ (reference plugin).
- Reference architecture notes: docs/REFERENCE-ARCHITECTURE.md
- Build plan: docs/BUILD-PLAN.md
- Progress log: docs/PROGRESS.md (read this first in every new session)

## Hard rules
1. NEVER modify anything inside ../ai-image-generator-try-on/. Read only.
2. Copy the reference plugin's architecture exactly: folder layout, main plugin
   file bootstrap, autoloading, namespaces, class naming, file naming, how hooks
   are registered, how admin pages/menus are built, how assets are built and
   enqueued, how REST routes, AJAX, settings, DB tables, activation/deactivation/
   uninstall and i18n are handled, coding standards and doc-block style.
3. If SPEC.md needs something the reference plugin has no pattern for (custom
   tables, Action Scheduler, React admin, WP-CLI, PDF/XLSX export), follow the
   reference plugin's style as closely as possible and note it in
   docs/BUILD-PLAN.md under "New patterns".
4. If the reference architecture and SPEC.md conflict, do NOT decide silently.
   List the conflict and ask me.
5. Names: slug and text domain `stock-audit-for-woocommerce`, PHP/DB/option/hook
   prefix `ext_sia_` (namespace and constants `EXT_SIA`, slugs and handles
   `ext-sia-`), REST namespace `ext-sia/v1`, capabilities as in SPEC 7.10 with the
   `ext_sia_` prefix. Changed from `sia` on 2026-12-15: see docs/PREFIX-CHANGE-PLAN.md.
6. Anything marked "verify" in SPEC.md must be checked against the installed
   WooCommerce source code (../woocommerce/) before using it. Write what you
   found in docs/VERIFY-NOTES.md.
7. Security: nonces, capability checks, sanitize input, escape output,
   $wpdb->prepare on every query. WooCommerce Marketplace / QIT standards.
8. HPOS compatible: never query wp_posts for orders; use WC order APIs.
9. Work one module at a time (order: SPEC section 12). After each module:
   run PHP lint / PHPCS / tests, update docs/PROGRESS.md, then stop and
   report to me.