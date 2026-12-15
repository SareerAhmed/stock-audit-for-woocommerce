<?php
/**
 * ZIP writer
 *
 * @package EXT_SIA\Services\Export
 */

namespace EXT_SIA\Services\Export;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class ZipWriter
 *
 * The smallest ZIP archive writer an .xlsx file needs, in plain PHP, so
 * exports work on hosts without the zip extension. Deflates with zlib when
 * it is there, otherwise stores.
 *
 * @package EXT_SIA
 * @subpackage Services\Export
 * @since 1.0.0
 */
class ZipWriter {

	/**
	 * Archive bytes written so far.
	 *
	 * @var string
	 */
	private $data = '';

	/**
	 * Central directory records.
	 *
	 * @var string[]
	 */
	private $central = array();

	/**
	 * Adds a file.
	 *
	 * @param string $name     Path inside the archive.
	 * @param string $contents Contents.
	 * @return void
	 */
	public function add( $name, $contents ) {
		$crc    = crc32( $contents );
		$size   = strlen( $contents );
		$method = 0;
		$body   = $contents;
		if ( function_exists( 'gzdeflate' ) ) {
			$packed = gzdeflate( $contents, 6 );
			if ( false !== $packed ) {
				$method = 8;
				$body   = $packed;
			}
		}
		list( $time, $date ) = self::dosTime( time() );
		$offset              = strlen( $this->data );
		$common              = pack( 'vvvvvVVVvv', 20, 0x0800, $method, $time, $date, $crc, strlen( $body ), $size, strlen( $name ), 0 );

		$this->data     .= "PK\x03\x04" . $common . $name . $body;
		$this->central[] = "PK\x01\x02" . pack( 'v', 20 ) . $common . pack( 'vvvVV', 0, 0, 0, 0, $offset ) . $name;
	}

	/**
	 * The finished archive.
	 *
	 * @return string
	 */
	public function bytes() {
		$directory = implode( '', $this->central );
		$count     = count( $this->central );
		return $this->data . $directory . "PK\x05\x06" . pack( 'vvvvVVv', 0, 0, $count, $count, strlen( $directory ), strlen( $this->data ), 0 );
	}

	/**
	 * MS-DOS time and date.
	 *
	 * @param int $timestamp Unix time.
	 * @return int[] time, date.
	 */
	private static function dosTime( $timestamp ) {
		$d = getdate( $timestamp );
		if ( $d['year'] < 1980 ) {
			return array( 0, 33 );
		}
		return array(
			( $d['hours'] << 11 ) | ( $d['minutes'] << 5 ) | ( $d['seconds'] >> 1 ),
			( ( $d['year'] - 1980 ) << 9 ) | ( $d['mon'] << 5 ) | $d['mday'],
		);
	}
}
