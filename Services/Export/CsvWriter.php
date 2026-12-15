<?php
/**
 * CSV writer
 *
 * @package EXT_SIA\Services\Export
 */

namespace EXT_SIA\Services\Export;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CsvWriter
 *
 * Writes UTF-8 CSV (with a byte order mark so Excel reads accents) to a
 * stream. Text that a spreadsheet would run as a formula (starting with
 * = + - @, tab or carriage return) gets a leading apostrophe; numbers are
 * written as numbers.
 *
 * @package EXT_SIA
 * @subpackage Services\Export
 * @since 1.0.0
 */
class CsvWriter {

	/**
	 * Stream.
	 *
	 * @var resource
	 */
	private $handle;

	/**
	 * Opens a stream (default: the response body).
	 *
	 * @param string $target Stream or file path.
	 * @param bool   $append Add to an existing file (background exports
	 *                       written in chunks); the byte order mark is only
	 *                       written at the start of a file.
	 */
	public function __construct( $target = 'php://output', $append = false ) {
		$fresh        = ! $append || ! file_exists( $target ) || 0 === (int) filesize( $target );
		$this->handle = fopen( $target, $append ? 'a' : 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Streaming a download or a temporary export file.
		if ( $fresh ) {
			fwrite( $this->handle, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Byte order mark.
		}
	}

	/**
	 * Writes one row.
	 *
	 * @param array<int, mixed> $cells Values (string, int, float, bool or null).
	 * @return void
	 */
	public function row( array $cells ) {
		fputcsv( $this->handle, array_map( array( __CLASS__, 'cell' ), array_values( $cells ) ), ',', '"', '\\' );
	}

	/**
	 * Closes the stream.
	 *
	 * @return void
	 */
	public function close() {
		fclose( $this->handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closing the stream opened above.
	}

	/**
	 * One cell's text.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function cell( $value ) {
		if ( null === $value ) {
			return '';
		}
		if ( is_bool( $value ) ) {
			return $value ? '1' : '0';
		}
		if ( is_int( $value ) || is_float( $value ) ) {
			return self::number( $value );
		}
		$value = (string) $value;
		if ( '' !== $value && false !== strpos( "=+-@\t\r", $value[0] ) ) {
			return "'" . $value;
		}
		return $value;
	}

	/**
	 * Number without exponent or trailing zeros.
	 *
	 * @param int|float $value Number.
	 * @return string
	 */
	public static function number( $value ) {
		if ( is_int( $value ) ) {
			return (string) $value;
		}
		$text = rtrim( rtrim( number_format( (float) $value, 6, '.', '' ), '0' ), '.' );
		return '-0' === $text ? '0' : $text;
	}
}
