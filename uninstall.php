<?php
/**
 * Uninstall Stock Audit for WooCommerce.
 *
 * The stock history, counts, settings, saved views, the fallback cost field
 * and the Stock Counter role are always kept. Scheduled actions are removed.
 * Products, orders and stock levels are never changed.
 *
 * @package EXT_SIA
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/Core/Autoloader.php';

\EXT_SIA\Core\Uninstaller::uninstall();
