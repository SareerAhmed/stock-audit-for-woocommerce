<?php
/**
 * PDF writer
 *
 * @package EXT_SIA\Services\Export
 */

namespace EXT_SIA\Services\Export;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class PdfWriter
 *
 * Turns plugin HTML templates into PDF with the bundled, prefixed dompdf
 * (BUILD-PLAN N4): DejaVu Sans for every script it covers, remote files,
 * PHP and JavaScript off, files only from the plugin folder, page numbers.
 *
 * @package EXT_SIA
 * @subpackage Services\Export
 * @since 1.0.0
 */
class PdfWriter {

	/**
	 * Renders HTML as PDF.
	 *
	 * @param string               $html        Complete HTML document.
	 * @param string               $orientation 'portrait' or 'landscape'.
	 * @param array<string, mixed> $settings    paper (dompdf paper name, default A4), page_numbers (default true).
	 * @return string|\WP_Error PDF bytes.
	 */
	public static function render( $html, $orientation = 'portrait', array $settings = array() ) {
		if ( ! self::load() ) {
			return new \WP_Error( 'ext_sia_pdf_missing', __( 'The PDF library is missing. Reinstall the plugin.', 'stock-audit-for-woocommerce' ) );
		}
		$options = new \EXT_SIA\Vendor\Dompdf\Options();
		$options->setDefaultFont( 'DejaVu Sans' );
		$options->setIsRemoteEnabled( false );
		$options->setIsPhpEnabled( false );
		$options->setIsJavascriptEnabled( false );
		$options->setChroot( array( EXT_SIA_PLUGIN_DIR ) );
		$fonts = self::fontCache();
		if ( $fonts ) {
			$options->setFontCache( $fonts );
		}
		$landscape = 'landscape' === $orientation;
		$pdf       = new \EXT_SIA\Vendor\Dompdf\Dompdf( $options );
		$pdf->setPaper( isset( $settings['paper'] ) ? (string) $settings['paper'] : 'A4', $landscape ? 'landscape' : 'portrait' );
		$pdf->loadHtml( $html, 'UTF-8' );
		$pdf->render();
		if ( isset( $settings['page_numbers'] ) && ! $settings['page_numbers'] ) {
			return (string) $pdf->output();
		}
		/* translators: 1: page number, 2: page count (dompdf placeholders) */
		$pdf->getCanvas()->page_text( $landscape ? 765 : 520, $landscape ? 570 : 815, sprintf( __( 'Page %1$s of %2$s', 'stock-audit-for-woocommerce' ), '{PAGE_NUM}', '{PAGE_COUNT}' ), (string) $pdf->getFontMetrics()->getFont( 'DejaVu Sans' ), 8, array( 0.4, 0.4, 0.4 ) );
		return (string) $pdf->output();
	}

	/**
	 * Loads the bundled library.
	 *
	 * @return bool
	 */
	public static function load() {
		if ( class_exists( '\EXT_SIA\Vendor\Dompdf\Dompdf' ) ) {
			return true;
		}
		$autoload = EXT_SIA_PLUGIN_DIR . 'assets/vendor/autoload.php';
		if ( ! file_exists( $autoload ) ) {
			return false;
		}
		require_once $autoload;
		return class_exists( '\EXT_SIA\Vendor\Dompdf\Dompdf' );
	}

	/**
	 * Writable folder for dompdf's font metrics, in uploads (the plugin
	 * folder may be read-only). Empty when uploads is not writable.
	 *
	 * @return string
	 */
	private static function fontCache() {
		$uploads = wp_upload_dir( null, false );
		if ( ! empty( $uploads['error'] ) ) {
			return '';
		}
		$dir = trailingslashit( $uploads['basedir'] ) . 'stock-audit-for-woocommerce/fonts';
		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return '';
		}
		if ( ! file_exists( $dir . '/index.php' ) ) {
			file_put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- One empty guard file.
		}
		return $dir;
	}
}
