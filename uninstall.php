<?php
/**
 * Uninstall Stock Audit for WooCommerce.
 *
 * By default the stock history is kept. Tables, settings, saved views, the
 * fallback cost field and the Stock Counter role are deleted only when the
 * merchant ticked "Remove all data on uninstall". Scheduled actions are always
 * removed. Products, orders and stock levels are never changed.
 *
 * @package EXT_SIA
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/Core/Autoloader.php';

\EXT_SIA\Core\Uninstaller::uninstall();
