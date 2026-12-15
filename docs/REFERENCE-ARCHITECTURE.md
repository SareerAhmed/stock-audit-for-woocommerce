# Reference Architecture — `ai-image-generator-try-on`

> Studied read-only on 2026-12-14 from `../ai-image-generator-try-on/` (version 1.0.0, ~13,400 lines of PHP/JS/CSS).
> Every pattern below is quoted from the real files. Line numbers are approximate.
> Quirks are listed at the end (section 17) so we can decide which ones *not* to copy.

---

## 1. Folder tree and purpose

```
ai-image-generator-try-on/
├── ai-image-generator-try-on.php   Main plugin file: header, constants, activation/deactivation,
│                                    HPOS declaration, text domain, bootstrap (procedural, namespaced)
├── plugin.json                     Plugin metadata read at runtime: namespace, version, label
├── Plugin.php                      Root class FME_AIPIG\Plugin (singleton, extends Core\BasePlugin):
│                                    starts controllers, settings tab, AJAX routes, admin/front assets
├── uninstall.php                   Guards WP_UNINSTALL_PLUGIN, calls Core\Uninstaller::uninstall()
├── readme.txt                      WordPress/Woo readme (Description, Installation, FAQ, Privacy,
│                                    Uninstall, Third-Party Services…)
├── changelog.txt                   Woo-style changelog
│
├── Core/                           Reusable in-house framework ("FME Core"), shared between FME plugins
│   ├── Autoloader.php              spl_autoload_register; namespace → folder/file mapping
│   ├── Plugin.php                  Core\Plugin: reads plugin.json (namespace(), getConfig(), getVersion())
│   ├── PluginInterface.php         Lifecycle contract (onInit, onAdminMenu, onAdminEnqueueScripts, …)
│   ├── BasePlugin.php              Abstract; wires WP lifecycle hooks to the interface methods
│   ├── AjaxRouter.php              Maps admin-ajax actions → Controller::method
│   ├── AssetManager.php            Registers/enqueues CSS/JS from view/*/web/, single localized object
│   ├── ResponseHelper.php          JSON success/error, capability + nonce + required-param guards
│   ├── View.php                    PHP template renderer for view/*/templates/
│   ├── Uninstaller.php             Per-site (and multisite) data removal
│   ├── BaseResource.php            Abstract CPT wrapper with meta helpers (singleton per type)
│   ├── BaseBlock.php               Abstract HTML block / shortcode
│   ├── Interfaces/ResourceInterface.php
│   └── Woo/                        Settings framework that renders a WooCommerce Settings tab
│       ├── WooSettingsTab.php      Adds the tab, section links, render + save
│       ├── WooSettings.php         Singleton; one option holds all sections
│       ├── WooDefaults.php         Merges stored values into the default field definitions
│       ├── WooSettingsRenderer.php Field-type registry; renders <table class="form-table"> rows
│       ├── IWooConfigs.php / IWooField.php   Contracts for config + field classes
│       └── DefaultFields/*.php     One class per field type (Text, Number, Checkbox, Select,
│                                    MultiSelect, Radio, Color, MediaImage, Password, Textarea,
│                                    Button, ButtonGroup, NumberGroup, Heading, GroupField,
│                                    Placeholder) + plugin-specific tables (SmartPromptsTable, …)
│
├── Etc/                            Plugin configuration (not framework)
│   ├── Configs.php                 Etc\Configs::getDefaults(): every settings section + field definition
│   └── CustomFields/Choice.php     Plugin-specific settings field type
│
├── Controllers/                    Request/hook handlers. Each has static init() that adds its hooks
│   ├── BackendController.php       Admin AJAX handlers (save prompts/rules, notices, product search)
│   ├── AIConnectionController.php  API-key save + validate (AJAX)
│   ├── MetaboxController.php       Product data tab + panel + save_post_product
│   ├── GenerationController.php    Image generation AJAX (admin + nopriv)
│   └── FrontendController.php      Storefront hooks (button + modal)
│
├── Services/                       Business logic, mostly static classes, no hooks of their own
│   ├── GeminiService.php           Remote API client
│   ├── VtoQuota.php                Owns its custom table (createTable, maybeInstall, atomic SQL)
│   ├── SettingsReader.php          Reads values out of the settings option shape
│   ├── Flag.php                    Normalises checkbox values
│   ├── SafeError.php               Error catalog → public JSON error with HTTP status
│   └── ImageProcessor, ImageValidator, ProductImage, ShopperUpload, VtoPolicy,
│       WatermarkService, ClientAddress
│
├── Models/
│   └── UsageLogs.php               Custom table: TABLE_NAME const, createTable() with dbDelta, queries
│
├── PostTypes/
│   └── SmartTemplatePostType.php   CPT extending Core\BaseResource
│
├── Utils/
│   └── SettingsHelper.php          Option lists for settings (categories, products, tags)
│
├── view/                           Magento-style split of templates and web assets
│   ├── adminhtml/
│   │   ├── templates/              (empty — admin HTML is printed inline in controllers today)
│   │   └── web/{css,js,images}/    admin.css, media-ai.css, admin.js, ajax-utils.js, ai-connection.js,
│   │                                admin-generation.js, media-ai-extension.js, sample-tshirt.png
│   └── frontend/
│       ├── templates/              (empty)
│       └── web/{css,js,images}/    vto-front.css, vto-front.js
│
├── assets/vendor/select2/          Bundled third-party library (fallback when selectWoo is absent)
└── languages/                      .pot, fr_FR .po/.mo and .l10n.php
```

Not present: `composer.json`, `package.json`, build step, `phpcs.xml`, `phpunit.xml`, `tests/`, REST routes,
WP-CLI commands, admin menu pages, Action Scheduler, blocks, React.

---

## 2. Main plugin file

**Header** (`ai-image-generator-try-on.php`), comment style `/* … */`, includes Woo headers and `Requires Plugins`:

```php
/*
 * Plugin Name: FMA AI Image Generator and Virtual try-on
 * Author: FME Addons
 * Author URI: https://woocommerce.com/vendor/fmeaddons
 * Version: 1.0.0
 * Text Domain: ai-image-generator-try-on
 * Domain Path: /languages
 * Requires Plugins: woocommerce
 * WC requires at least: 4.0.0
 * WC tested up to: 11.2.1
 * Requires PHP: 7.4
 * Requires at least: 5.0
 * Tested up to: 7.1
 */
namespace FME_AIPIG;

require_once 'Core/Autoloader.php';

if ( ! defined( 'ABSPATH' ) ) { exit; }
```

**Constants** — each guarded by `defined()`, prefix = namespace:

```php
if ( ! defined( 'FME_AIPIG_VERSION' ) )         { define( 'FME_AIPIG_VERSION', '1.0.1' ); }
if ( ! defined( 'FME_AIPIG_FILE' ) )            { define( 'FME_AIPIG_FILE', __FILE__ ); }
if ( ! defined( 'FME_AIPIG_PLUGIN_DIR' ) )      { define( 'FME_AIPIG_PLUGIN_DIR', plugin_dir_path( __FILE__ ) ); }
if ( ! defined( 'FME_AIPIG_PLUGIN_URL' ) )      { define( 'FME_AIPIG_PLUGIN_URL', plugin_dir_url( __FILE__ ) ); }
if ( ! defined( 'FME_AIPIG_PLUGIN_BASENAME' ) ) { … plugin_basename( __FILE__ ) }
if ( ! defined( 'FME_AIPIG_ASSETS_DIR' ) )      { … FME_AIPIG_PLUGIN_DIR . 'assets/' }
if ( ! defined( 'FME_AIPIG_ASSETS_URL' ) )      { … }
if ( ! defined( 'FME_AIPIG_TEXT_DOMAIN' ) )     { define( 'FME_AIPIG_TEXT_DOMAIN', 'ai-image-generator-try-on' ); }
```

**Bootstrap flow / load order**

1. File load: `require_once 'Core/Autoloader.php'` → which itself `require_once`s `Core/Plugin.php` and calls `Autoloader::register()`.
2. Constants defined.
3. Namespaced procedural functions registered:
   - `register_activation_hook( __FILE__, 'FME_AIPIG\\FME_AIPIG_activate' )` — checks WooCommerce, creates tables, stores table-version option.
   - `register_deactivation_hook( __FILE__, 'FME_AIPIG\\FME_AIPIG_deactivate' )` — clears cron hooks only.
   - `plugin_action_links_{basename}` → Settings link to `wc-settings&tab=…`.
   - `before_woocommerce_init` → `fme_aipig_declare_hpos()` (`FeaturesUtil::declare_compatibility( 'custom_order_tables', FME_AIPIG_FILE, true )`).
   - `init` priority 0 → `load_plugin_textdomain()`.
   - `plugins_loaded` priority 20 → `fme_aipig_bootstrap()`.
4. `fme_aipig_bootstrap()`: if WooCommerce missing → `deactivate_plugins()` + admin notice; else registers a cron callback and calls `\FME_AIPIG\Plugin::boot()`.
5. `Plugin::boot()` creates the singleton; its constructor runs `BasePlugin::__construct()` (wires lifecycle hooks) and adds:
   - `init` priority 5 → `initializePlugin()` → each `Controllers\*::init()`.
   - `init` priority 10 → `initializeSettings()` → `WooSettingsTab::init( slug, label )`.
   - `init` (via BasePlugin) → `onInit()` → CPT registration, table `maybeInstall()`, cron scheduling, AJAX routes.
   - `admin_enqueue_scripts` → `onAdminEnqueueScripts()`; `wp_enqueue_scripts` → `onEnqueueScripts()`.

```php
function fme_aipig_bootstrap() {
	if ( ! class_exists( 'WooCommerce', false ) ) {
		fme_aipig_deactivate_for_missing_woocommerce();
		return;
	}
	add_action( 'fme_aipig_prune_vto_quota', array( '\FME_AIPIG\Services\VtoQuota', 'pruneExpired' ) );
	\FME_AIPIG\Plugin::boot();
}
add_action( 'before_woocommerce_init', 'FME_AIPIG\\fme_aipig_declare_hpos' );
add_action( 'init', 'FME_AIPIG\\fme_aipig_load_textdomain', 0 );
add_action( 'plugins_loaded', 'FME_AIPIG\\fme_aipig_bootstrap', 20 );
```

---

## 3. Autoloading and naming conventions

- **No Composer.** Custom `Core/Autoloader.php` with `spl_autoload_register`.
- The root namespace is read from `plugin.json` (`"namespace": "FME_AIPIG"`) by `Core\Plugin::namespace()`.
- Mapping: `FME_AIPIG\Core\X\Y` → `{plugin}/Core/X/Y.php`; any other `FME_AIPIG\A\B` → `{plugin}/A/B.php`.
  This is PSR-4 shaped (namespace segment = folder, class = file name), with a character whitelist and a `realpath` containment check. Separate Windows/Linux branches.

```php
private static function autoloadLinux( $class ) {
	$plugin_path = explode('/plugins/', __DIR__);
	$plugin_name = explode('/', end($plugin_path))[0];
	if (strpos($class, 'FME_AIPIG\\Core\\') === 0) {
		$prefix = 'FME_AIPIG\\Core\\';
		$base_dir = WP_PLUGIN_DIR . '/' . $plugin_name . '/Core/';
	} else {
		$prefix = '' . Plugin::namespace();
		$base_dir = WP_PLUGIN_DIR . '/' . $plugin_name . '/';
	}
	…
	$relative_class = preg_replace('/[^A-Za-z0-9_\/]/', '', str_replace('\\', '/', $relative_class));
	$file = $base_dir . $relative_class . '.php';
	if (file_exists($file) && strpos(realpath($file), realpath($base_dir)) === 0) {
		require $file; // nosemgrep
	}
}
```

**Conventions**

| Item | Convention | Example |
|---|---|---|
| Root namespace | `VENDOR_PLUGINABBR` upper case | `FME_AIPIG` |
| Sub-namespaces | PascalCase = folder | `FME_AIPIG\Core\Woo\DefaultFields` |
| Folders | PascalCase (except `view/`, `assets/`, `languages/`) | `Controllers/`, `Services/` |
| Class files | `ClassName.php` (no `class-` prefix) | `Services/VtoQuota.php` |
| Class names | PascalCase, suffix by role | `BackendController`, `SmartTemplatePostType`, `UsageLogs` |
| Methods | camelCase mostly (`initializePlugin`, `createTable`, `sendSuccess`); some snake_case in WC-hook callbacks (`add_settings_tab`, `save_settings`, `render_ai_builder_panel`) | |
| Lifecycle methods | `onInit`, `onAdminMenu`, `onAdminEnqueueScripts` | `PluginInterface` |
| Constants | class `const` in UPPER_SNAKE | `VtoQuota::TABLE`, `UsageLogs::TABLE_NAME` |
| Procedural functions | namespaced, prefixed | `FME_AIPIG\fme_aipig_bootstrap()` |
| Options | `FME_AIPIG_settings`, `fme_aipig_quota_table_version` | |
| Hooks (own) | `fme_aipig_*` | `fme_aipig_vto_quota_limits`, `fme_aipig_trusted_proxies` |
| AJAX actions | `FME_AIPIG_*` (some `fme_ai_*`) | `FME_AIPIG_save_vto_rules_ajax` |
| Nonce actions | `FME_AIPIG_admin_actions`, `FME_AIPIG_frontend_actions` | |
| Asset handles | `{plugin-dir}-{file-name}` (auto) | `ai-image-generator-try-on-admin` |
| JS globals | `FME_AIPIG_localizedData`, `FME_AIPIG_admin`, `FME_AIPIG_frontend` | |
| CSS classes | `fme-ai-*`, `fme-aipig-*` | |

Every PHP file starts with the namespace and the `ABSPATH` guard:

```php
namespace FME_AIPIG\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
```

---

## 4. How classes are instantiated

No DI container and no loader class. Three patterns are used:

1. **Root singleton** — `Plugin::boot()` with private constructor.

```php
public static function boot() {
	if ( null === self::$instance ) {
		self::$instance = new self( 'AI Product Image Generator', '1.0.1' );
	}
	return self::$instance;
}
```

2. **Controller `init()`** — either a true singleton (`BackendController`, `AIConnectionController`) or "new self + add hooks" (`MetaboxController`, `GenerationController`, `FrontendController`):

```php
class MetaboxController {
	public static function init() {
		$instance = new self();
		add_filter( 'woocommerce_product_data_tabs', array( $instance, 'add_ai_builder_tab' ) );
		add_action( 'woocommerce_product_data_panels', array( $instance, 'render_ai_builder_panel' ) );
		add_action( 'save_post_product', array( $instance, 'saveProductMeta' ) );
	}
}
```

3. **Static service classes** — `VtoQuota::reserve()`, `SettingsReader::value()`, `SafeError::send()`. Instance services only where they hold state (`new GeminiService( $api_key )`). Settings classes are singletons (`WooSettings::getInstance()`, `WooSettingsRenderer::getInstance()`, `WooSettingsTab::init()` with a `static $instance`).

`AjaxRouter` resolves handlers by calling `$class::init()` if it exists, else `new $class()`.

---

## 5. Hooks, actions and filters

- **Lifecycle hooks** are wired once in `Core\BasePlugin::init_hooks()` and dispatched to overridable methods:

```php
protected function init_hooks() {
	add_action( 'plugins_loaded', array( $this, 'onPluginsLoaded' ) );
	add_action( 'init', array( $this, 'onInit' ) );
	add_action( 'wp_enqueue_scripts', array( $this, 'onEnqueueScripts' ) );
	add_action( 'admin_enqueue_scripts', array( $this, 'onAdminEnqueueScripts' ) );
	add_action( 'wp_head', array( $this, 'onWpHead' ) );
	add_action( 'wp_footer', array( $this, 'onWpFooter' ) );
	add_action( 'admin_menu', array( $this, 'onAdminMenu' ) );
	add_action( 'admin_init', array( $this, 'onAdminInit' ) );
	add_filter( 'the_content', array( $this, 'onTheContent' ) );
}
```

  `BasePlugin` also offers thin wrappers (`addAction`, `addFilter`, `getOption`, `registerPostType`, …).
- **Feature hooks** live in each controller's `init()` (section 4).
- **Own extension hooks**: few, `apply_filters( 'fme_aipig_vto_quota_limits', $limits, $user_id )`, `apply_filters( 'fme_aipig_trusted_proxies', array() )`. No custom actions are fired.
- Root `Plugin` adds a few direct hooks in its constructor (`init` p5/p10, `admin_footer`).

---

## 6. Admin UI

### 6.1 Menus and pages
- **No `add_menu_page` / `add_submenu_page`.** All admin UI is:
  - a **WooCommerce → Settings tab** (Core/Woo framework),
  - a **product data tab** (`woocommerce_product_data_tabs` + `woocommerce_product_data_panels`),
  - a **Media modal extension** (Underscore `tmpl-*` templates printed in `admin_footer`).
- A hidden CPT (`show_ui => false`) for legacy templates.
- Plugin row "Settings" link points to `admin.php?page=wc-settings&tab=ai-image-generator`.

### 6.2 Page rendering
- Settings pages are rendered by `WooSettingsTab::settings_tab()` → `WooSettingsRenderer::renderSection()` → per-type `IWooField::renderFieldRow()` (returns HTML strings, escaped with `esc_attr`/`esc_html`).
- Section navigation is a `ul.subsubsub` built from the keys of `Etc\Configs::getDefaults()`.
- Metabox/panel HTML is printed inline in controller methods with `esc_html_e()` etc.
- `Core\View::admin( 'dot.path', $data )` renders `view/adminhtml/templates/dot/path.php` (used by the `Placeholder` field type). Template folders are present but empty.

```php
public static function admin( $viewName, $data = array() ) {
	$viewFile = self::getAdminViewFile( $viewName );   // view/adminhtml/templates/{a/b}.php
	ob_start();
	extract( (array) $data );
	include $viewFile; // nosemgrep
	return ob_get_clean();
}
```

### 6.3 Settings storage
- **One option** `FME_AIPIG_settings` (`Etc\Configs::EXT_SETTINGS_KEY`) holding every section.
- Defaults are a nested definition array (value + label + type + description + options):

```php
'api_configurations' => array(
	'default_engine' => array(
		'value'       => 'gemini',
		'label'       => __( 'Default AI Engine', 'ai-image-generator-try-on' ),
		'description' => __( 'Choose the default engine for image generation.', 'ai-image-generator-try-on' ),
		'type'        => 'select',
		'options'     => array( 'gemini' => __( 'Google Gemini (Imagen)', 'ai-image-generator-try-on' ) ),
	),
```

- Stored shape is `[section][field] = array( 'value' => … )` (`WooSettingsTab::changeIntoValueKey()`), merged back into the definitions by `WooDefaults::getRenderableSettings()`.
- Save: `woocommerce_settings_save_{slug}` → `save_settings()` → `WooSettings::updateSection()` → `update_option()`. WooCommerce's settings page verifies its own nonce and `manage_woocommerce` before this runs.
- Read: `Services\SettingsReader::value( $section, $key, $default )` unwraps `value`; `Services\Flag::isOn()` normalises checkbox values.
- Custom field types: `WooSettingsTab::RegisterCustomFieldType( $type, IWooField $field )`; plugin-specific ones live in `Etc/CustomFields/`.
- Sections that save over AJAX hide the main WooCommerce save button with inline CSS.

### 6.4 Assets: build and enqueue
- **No build step.** Plain jQuery files in `view/adminhtml/web/js/` and `view/frontend/web/js/`, plain CSS. Third-party libs bundled in `assets/vendor/` (WooCommerce's `selectWoo` preferred when registered).
- Enqueue only on the screens that need them (`adminAssetContext()` returns `settings` / `product` / `media` / ``).
- `Core\AssetManager` builds the URL from the file name, auto-generates the handle and registers/enqueues; one global localized object per page plus one per data set:

```php
$assetManager = new \FME_AIPIG\Core\AssetManager();
$assetManager->setLocalizedDataPrefix( 'FME_AIPIG' );
$assetManager->createAdminAsset( 'admin.css' );
$assetManager->createAdminAsset( 'ajax-utils.js', array( 'jquery' ), true );
$assetManager->setLocalizedData( 'admin', array(
	'nonce' => wp_create_nonce( 'FME_AIPIG_admin_actions' ),
	'i18n'  => array( 'saving' => __( 'Saving...', 'ai-image-generator-try-on' ), … ),
) );
$assetManager->registerAssets();
$assetManager->enqueueAdminAssets();
```

  → JS reads `FME_AIPIG_localizedData.{nonce,ajaxUrl}` and `FME_AIPIG_admin.i18n`.
- JS translations are passed through the localized `i18n` object, not `wp_set_script_translations()`.
- Shared JS helper `ajax-utils.js` exposes `window.SharedAjaxUtils.handleRequest({action, data, button, onSuccess, polling…})`.

---

## 7. AJAX and REST

### 7.1 AJAX (the only transport used)
Routes are registered in `Plugin::onInit()` through `Core\AjaxRouter`:

```php
$ajaxRouter = new \FME_AIPIG\Core\AjaxRouter();
$ajaxRouter->registerAdminRoute( 'FME_AIPIG_save_vto_rules_ajax', BackendController::class, 'ajaxSaveVtoRules' );
$ajaxRouter->registerAdminRoute( 'FME_AIPIG_product_search_ajax', BackendController::class, 'ajaxProductSearch' );
$ajaxRouter->init();   // add_action( 'wp_ajax_' . $action, … ) (+ wp_ajax_nopriv_ for registerRoute)
```

Some controllers also add `wp_ajax_*` directly in their `init()` (`GenerationController`).

Every handler starts with **nonce then capability**:

```php
public function ajaxSaveVtoRules() {
	check_ajax_referer( 'FME_AIPIG_admin_actions', 'security' );
	ResponseHelper::checkCapability( 'manage_woocommerce', 'manage WooCommerce' );
	$rules_json = sanitize_textarea_field( wp_unslash( $_POST['rules'] ) );
	…
	ResponseHelper::sendSuccess( __( 'Rules saved.', 'ai-image-generator-try-on' ), $rules_array );
}
```

Responses: `ResponseHelper::sendSuccess/sendError` (`wp_send_json_success/error` with a `message` key) or `SafeError::send()` (stable error code + HTTP status, provider details never echoed).
Front-end: `verifyFrontendRequest()` checks `FME_AIPIG_frontend_actions` nonce; comment: *"A valid nonce is not authorization."*

### 7.2 REST
None. No `register_rest_route` anywhere.

---

## 8. Database

- **Options**: `FME_AIPIG_settings` (all settings), `api_configurations` (unprefixed, legacy), `FME_AIPIG_notice_dismissed_{id}`, `fme_aipig_quota_table_version` (autoload false).
- **Meta**: product post meta `_ai_watermark_*` saved in `MetaboxController::saveProductMeta()` with nonce + `edit_post` checks; usage counters in user meta.
- **Custom tables** (2), each owned by its class:

```php
class UsageLogs {
	const TABLE_NAME = 'fme_ai_usage_logs';
	public static function createTable() {
		global $wpdb;
		$table_name      = $wpdb->prefix . self::TABLE_NAME;
		$charset_collate = $wpdb->get_charset_collate();
		$sql = "CREATE TABLE $table_name (
			id bigint(20) NOT NULL AUTO_INCREMENT,
			product_id bigint(20) NOT NULL,
			…
			created_at datetime DEFAULT CURRENT_TIMESTAMP NOT NULL,
			PRIMARY KEY  (id),
			KEY product_id (product_id)
		) $charset_collate;";
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
	}
}
```

- **Upgrades/migrations**: per-table version option checked on `init`:

```php
const OPTION_VERSION = 'fme_aipig_quota_table_version';
const VERSION        = '1';
public static function maybeInstall() {
	if ( get_option( self::OPTION_VERSION ) === self::VERSION ) { return; }
	self::createTable();
	update_option( self::OPTION_VERSION, self::VERSION, false );
}
```

- **Queries**: `$wpdb->prepare()` with the table name concatenated through `esc_sql()` inside backticks; each direct query carries a `phpcs:ignore WordPress.DB.DirectDatabaseQuery…` comment **with a reason**:

```php
$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The conditional increment must run in the database so two requests cannot take the same remaining slot.
	$wpdb->prepare(
		'INSERT INTO `' . esc_sql( $table ) . '` (quota_key, period_key, used_count, updated_at) VALUES (%s, %s, 1, %s) ON DUPLICATE KEY UPDATE …',
		$key, $period, current_time( 'mysql', true ), $limit
	)
);
```

  Atomic single-statement SQL is used for concurrency. Dates stored in UTC (`current_time( 'mysql', true )`).
- **Scheduled tasks**: WP-Cron (`wp_schedule_event( …, 'daily', 'fme_aipig_prune_vto_quota' )` in `onInit`).
- **HPOS**: compatibility declared; `OrderUtil` imported in BackendController; no direct order queries.

---

## 9. Activation, deactivation, uninstall

- **Activation** (namespaced function in main file): require WooCommerce (`wp_die` with back link), `createTable()` for each table, store table version.
- **Deactivation**: `wp_clear_scheduled_hook()` for each cron hook. Settings and data kept.
- **Uninstall**: `uninstall.php` → `Core\Uninstaller::uninstall()`; loops `get_sites()` with `switch_to_blog()` on multisite; `cleanupSite()` deletes options (exact + `LIKE` prefix, re-checked by `strpos`), plugin meta keys, CPT posts, `DROP TABLE IF EXISTS`, cron hooks and stored files. Merchant content (media, products, orders) is kept. Always deletes; no "keep data" option.

```php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) { exit; }
require_once __DIR__ . '/Core/Uninstaller.php';
\FME_AIPIG\Core\Uninstaller::uninstall();
```

---

## 10. Internationalisation

- Text domain = slug; every string uses the literal domain (`__( '…', 'ai-image-generator-try-on' )`), never the constant.
- `load_plugin_textdomain()` on `init` priority 0 (with a phpcs:ignore and a reason comment).
- `/* translators: … */` comments on placeholders.
- `languages/`: `.pot`, `{domain}-fr_FR.po/.mo` and `.l10n.php` (WP 6.5+ PHP translation files). Generated with Loco.
- JS strings passed via `wp_localize_script` `i18n` arrays.
- Shopper-facing defaults saved in English are translated at display time.

---

## 11. Templates

- `Core\View` (`admin()`, `front()`, `adminEcho()`, `frontEcho()`), dot-notation names → `view/{adminhtml|frontend}/templates/{path}.php`.
- In practice most HTML is inline in controllers; Underscore `<script type="text/html" id="tmpl-…">` templates for Backbone media views.

---

## 12. Coding standards (as observed)

- WordPress spacing style (spaces inside parentheses, tabs, Yoda comparisons in most places, `array()` long syntax).
- Doc-blocks on classes and most methods: short description, `@param type $name Description.`, `@return type`, sometimes `@since 1.0.0`, `@package FME_AIPIG`, `@subpackage …`.
- Security: `wp_unslash` + `sanitize_*` on every input, `absint` for IDs, `esc_*` on output, `check_ajax_referer` + `current_user_can`, `wp_verify_nonce` on `save_post`.
- PHPCS suppressions are targeted with sniff names and a `--` reason.
- `// nosemgrep` on `include`/`require` and `wp_verify_nonce` lines (Woo/QIT semgrep).
- Comments in plain English explaining "why".

---

## 13. composer / package.json scripts, tests

None exist. No PHPCS config, no unit tests, no E2E tests, no build scripts. Translation files appear to be generated by Loco Translate.

---

## 14. Extensibility pattern for settings field types

```php
WooSettingsTab::RegisterCustomFieldType( 'choice', new \FME_AIPIG\Etc\CustomFields\Choice() );

class Choice extends \FME_AIPIG\Core\Woo\IWooField {
	public function renderField( $section_key, $field_key, $field ) { … return $html; }
}
```

Field names are `{section}[{field}]`; container-type fields render outside the form table (`WooSettingsRenderer::$containerFieldTypes`).

---

## 15. Error handling

- `SafeError` catalog: stable codes → translated message + HTTP status; diagnostics redacted and never returned.
- `ResponseHelper` for simple success/error JSON.
- `WP_Error` returned from services; controllers convert to JSON.

---

## 16. Multisite

Only in uninstall (loops all sites). Tables use `$wpdb->prefix`, so data is per site automatically.

---

## 17. Quirks found (to decide whether to copy)

1. Version is in four places and they disagree: header `1.0.0`, constant `1.0.1`, `Plugin::boot()` hard-codes `'1.0.1'`, `plugin.json` `1.0.0`.
2. `AssetManager::generateVersion()` returns `time()` — every page load busts the browser cache.
3. `BasePlugin` constructor runs during `plugins_loaded` priority 20, then adds `plugins_loaded` priority 10 → `onPluginsLoaded()` never fires.
4. `BasePlugin` always hooks `the_content`, `wp_head`, `wp_footer` on every request (no-ops).
5. `Plugin::hposCompatibility()` is dead code (the main file does the declaration).
6. The autoloader locates the plugin by splitting `__DIR__` on `/plugins/`; it fails if the plugin folder is not under a path containing `/plugins/` (for example a custom `WP_PLUGIN_DIR`).
7. `WooSettingsTab::save_settings()` stores `wp_unslash( $_REQUEST )` sections **without sanitising** values.
8. `AjaxRouter` passes `map_deep( …, 'sanitize_textarea_field' )` to handlers, but handlers read `$_POST` directly anyway.
9. Inline `<script>`/`<style>` printed by settings fields and the settings tab (not enqueued).
10. `Checkbox` field prints a `<script>` per checkbox.
11. Mixed method naming (camelCase and snake_case) — WPCS naming sniffs would flag camelCase.
12. Uninstall always deletes everything (no keep option).
