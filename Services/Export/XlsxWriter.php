<?php
/**
 * XLSX writer
 *
 * @package EXT_SIA\Services\Export
 */

namespace EXT_SIA\Services\Export;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class XlsxWriter
 *
 * Writes Excel workbooks (Office Open XML) with plain PHP: several sheets,
 * text and numbers, bold headers and money formats. Text is stored as
 * inline strings, never as formulas. OpenSpout was not used because its
 * current versions need PHP 8.1+, and the plugin supports PHP 7.4
 * (BUILD-PLAN §5.9).
 *
 * Cells are plain values, or array( 'v' => value, 's' => style ).
 *
 * @package EXT_SIA
 * @subpackage Services\Export
 * @since 1.0.0
 */
class XlsxWriter {

	/**
	 * Styles.
	 */
	const PLAIN      = 0;
	const BOLD       = 1;
	const MONEY      = 2;
	const BOLD_MONEY = 3;

	/**
	 * Sheets: name, rows XML, widths.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private $sheets = array();

	/**
	 * Index of the sheet being written.
	 *
	 * @var int
	 */
	private $current = -1;

	/**
	 * Starts a sheet.
	 *
	 * @param string $name   Sheet name (31 characters at most, no []:*?/\).
	 * @param int[]  $widths Column widths in characters.
	 * @return void
	 */
	public function sheet( $name, array $widths = array() ) {
		$name           = trim( str_replace( array( '[', ']', ':', '*', '?', '/', '\\' ), ' ', (string) $name ) );
		$this->sheets[] = array(
			'name'   => function_exists( 'mb_substr' ) ? mb_substr( $name, 0, 31 ) : substr( $name, 0, 31 ),
			'rows'   => '',
			'count'  => 0,
			'widths' => $widths,
		);
		$this->current  = count( $this->sheets ) - 1;
	}

	/**
	 * Adds a row to the current sheet.
	 *
	 * @param array<int, mixed> $cells Cells.
	 * @param int               $style Style for cells without their own.
	 * @return void
	 */
	public function row( array $cells, $style = self::PLAIN ) {
		if ( $this->current < 0 ) {
			$this->sheet( 'Sheet1' );
		}
		$sheet = &$this->sheets[ $this->current ];
		$r     = ++$sheet['count'];
		$xml   = '<row r="' . $r . '">';
		foreach ( array_values( $cells ) as $i => $cell ) {
			$value = is_array( $cell ) ? ( isset( $cell['v'] ) ? $cell['v'] : null ) : $cell;
			$s     = is_array( $cell ) && isset( $cell['s'] ) ? (int) $cell['s'] : (int) $style;
			if ( null === $value || '' === $value ) {
				if ( $s ) {
					$xml .= '<c r="' . self::column( $i ) . $r . '" s="' . $s . '"/>';
				}
				continue;
			}
			$ref = self::column( $i ) . $r;
			if ( is_int( $value ) || is_float( $value ) ) {
				$xml .= '<c r="' . $ref . '" s="' . $s . '"><v>' . CsvWriter::number( $value ) . '</v></c>';
			} else {
				$xml .= '<c r="' . $ref . '" s="' . $s . '" t="inlineStr"><is><t xml:space="preserve">' . self::text( $value ) . '</t></is></c>';
			}
		}
		$sheet['rows'] .= $xml . '</row>';
	}

	/**
	 * The workbook file.
	 *
	 * @return string
	 */
	public function bytes() {
		if ( ! $this->sheets ) {
			$this->sheet( 'Sheet1' );
		}
		$zip = new ZipWriter();
		$zip->add( '[Content_Types].xml', $this->contentTypes() );
		$zip->add( '_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>' );

		$sheets = '';
		$rels   = '';
		foreach ( $this->sheets as $i => $sheet ) {
			$n       = $i + 1;
			$sheets .= '<sheet name="' . self::text( $sheet['name'] ) . '" sheetId="' . $n . '" r:id="rId' . $n . '"/>';
			$rels   .= '<Relationship Id="rId' . $n . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $n . '.xml"/>';
			$zip->add( 'xl/worksheets/sheet' . $n . '.xml', $this->sheetXml( $sheet ) );
		}
		$styles_id = count( $this->sheets ) + 1;
		$rels     .= '<Relationship Id="rId' . $styles_id . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';

		$zip->add( 'xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>' . $sheets . '</sheets></workbook>' );
		$zip->add( 'xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $rels . '</Relationships>' );
		$zip->add( 'xl/styles.xml', self::styles() );
		return $zip->bytes();
	}

	/**
	 * One sheet's XML.
	 *
	 * @param array<string, mixed> $sheet Sheet.
	 * @return string
	 */
	private function sheetXml( array $sheet ) {
		$cols = '';
		foreach ( $sheet['widths'] as $i => $width ) {
			$cols .= '<col min="' . ( $i + 1 ) . '" max="' . ( $i + 1 ) . '" width="' . (float) $width . '" customWidth="1"/>';
		}
		return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
			. ( $cols ? '<cols>' . $cols . '</cols>' : '' )
			. '<sheetData>' . $sheet['rows'] . '</sheetData></worksheet>';
	}

	/**
	 * Content types.
	 *
	 * @return string
	 */
	private function contentTypes() {
		$overrides = '';
		foreach ( array_keys( $this->sheets ) as $i ) {
			$overrides .= '<Override PartName="/xl/worksheets/sheet' . ( $i + 1 ) . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
		}
		return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>' . $overrides . '</Types>';
	}

	/**
	 * Styles: plain, bold, money, bold money.
	 *
	 * @return string
	 */
	private static function styles() {
		return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
			. '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts>'
			. '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
			. '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
			. '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
			. '<cellXfs count="4"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/><xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/><xf numFmtId="4" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/><xf numFmtId="4" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1" applyNumberFormat="1"/></cellXfs>'
			. '</styleSheet>';
	}

	/**
	 * Column letters for a 0-based index.
	 *
	 * @param int $index Index.
	 * @return string
	 */
	private static function column( $index ) {
		$name = '';
		for ( $n = $index + 1; $n > 0; $n = intdiv( $n - 1, 26 ) ) {
			$name = chr( 65 + ( $n - 1 ) % 26 ) . $name;
		}
		return $name;
	}

	/**
	 * Escaped XML text without characters XML does not allow.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private static function text( $value ) {
		$value = preg_replace( '/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', (string) $value );
		return htmlspecialchars( (string) $value, ENT_QUOTES | ENT_XML1, 'UTF-8' );
	}
}
