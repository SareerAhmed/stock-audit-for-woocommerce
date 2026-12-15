<?php
/**
 * View
 *
 * @package EXT_SIA\Core
 */

namespace EXT_SIA\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders PHP templates from view/{adminhtml|frontend}/templates/.
 *
 * View names use dots for folders: 'order.stock-movements' →
 * view/adminhtml/templates/order/stock-movements.php.
 *
 * Templates receive one array, $data. (The reference plugin used extract();
 * WPCS forbids it, so values are read as $data['key'].) Templates must escape
 * everything they print.
 *
 * @package EXT_SIA\Core
 * @since 1.0.0
 */
class View {

	/**
	 * The view file path.
	 *
	 * @var string
	 */
	protected $viewFile = '';

	/**
	 * Constructor that accepts the view name and type.
	 *
	 * @since 1.0.0
	 * @param string $viewName The name of the view.
	 * @param string $viewType The type of view ('admin' or 'frontend').
	 */
	public function __construct( $viewName, $viewType = 'frontend' ) {
		if ( 'frontend' === $viewType ) {
			$this->viewFile = self::getFrontendViewFile( $viewName );
		} elseif ( 'admin' === $viewType ) {
			$this->viewFile = self::getAdminViewFile( $viewName );
		}
	}

	/**
	 * Build the view with the given data.
	 *
	 * @since 1.0.0
	 * @param array<string, mixed> $data The data passed to the template as $data.
	 * @return string The rendered view.
	 * @throws \Exception If the view file is not found.
	 */
	public function build( $data = array() ) {
		return self::render( $this->viewFile, $data );
	}

	/**
	 * Get the admin view file path.
	 *
	 * @since 1.0.0
	 * @param string $viewName The name of the view.
	 * @return string
	 */
	protected static function getAdminViewFile( $viewName ) {
		return self::resolve( 'adminhtml', $viewName );
	}

	/**
	 * Get the frontend view file path.
	 *
	 * @since 1.0.0
	 * @param string $viewName The name of the view.
	 * @return string
	 */
	protected static function getFrontendViewFile( $viewName ) {
		return self::resolve( 'frontend', $viewName );
	}

	/**
	 * Build a template path. Only letters, digits, "-", "_" and "." are allowed in the name.
	 *
	 * @param string $area     'adminhtml' or 'frontend'.
	 * @param string $viewName Dotted view name.
	 * @return string
	 */
	private static function resolve( $area, $viewName ) {
		$viewName = preg_replace( '/[^A-Za-z0-9_.\-]/', '', (string) $viewName );
		$viewPath = str_replace( '.', '/', $viewName );
		return Plugin::getPluginPath() . '/view/' . $area . '/templates/' . $viewPath . '.php';
	}

	/**
	 * Include a template with $data in scope and return its output.
	 *
	 * @param string               $viewFile Template path.
	 * @param array<string, mixed> $data     Template data.
	 * @return string
	 * @throws \Exception If the view file is not found.
	 */
	private static function render( $viewFile, $data ) {
		if ( '' === $viewFile || ! file_exists( $viewFile ) ) {
			throw new \Exception( esc_html( 'View file not found: ' . $viewFile ) );
		}
		$data = (array) $data;
		ob_start();
		include $viewFile; // nosemgrep -- path built from a sanitised view name inside the plugin folder.
		return (string) ob_get_clean();
	}

	/**
	 * Render an admin template and return the output.
	 *
	 * @since 1.0.0
	 * @param string               $viewName The name of the view.
	 * @param array<string, mixed> $data     The data passed to the template as $data.
	 * @return string
	 * @throws \Exception If the admin view file is not found.
	 */
	public static function admin( $viewName, $data = array() ) {
		return self::render( self::getAdminViewFile( $viewName ), $data );
	}

	/**
	 * Render a frontend template and return the output.
	 *
	 * @since 1.0.0
	 * @param string               $viewName The name of the view.
	 * @param array<string, mixed> $data     The data passed to the template as $data.
	 * @return string
	 * @throws \Exception If the frontend view file is not found.
	 */
	public static function front( $viewName, $data = array() ) {
		return self::render( self::getFrontendViewFile( $viewName ), $data );
	}

	/**
	 * Render an admin template and print it. The template escapes its own output.
	 *
	 * @since 1.0.0
	 * @param string               $viewName The name of the view.
	 * @param array<string, mixed> $data     The data passed to the template as $data.
	 * @return void
	 * @throws \Exception If the admin view file is not found.
	 */
	public static function adminEcho( $viewName, $data = array() ) {
		echo self::admin( $viewName, $data ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Templates escape their own output.
	}

	/**
	 * Render a frontend template and print it. The template escapes its own output.
	 *
	 * @since 1.0.0
	 * @param string               $viewName The name of the view.
	 * @param array<string, mixed> $data     The data passed to the template as $data.
	 * @return void
	 * @throws \Exception If the frontend view file is not found.
	 */
	public static function frontEcho( $viewName, $data = array() ) {
		echo self::front( $viewName, $data ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Templates escape their own output.
	}
}
