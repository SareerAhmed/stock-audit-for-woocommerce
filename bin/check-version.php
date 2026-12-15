<?php
/**
 * Fails when the version in the plugin header, EXT_SIA_VERSION, plugin.json and readme.txt "Stable tag" differ.
 *
 * Usage: composer check-version
 *
 * @package EXT_SIA
 */

$ext_sia_root   = dirname( __DIR__ );
$ext_sia_main   = (string) file_get_contents( $ext_sia_root . '/stock-audit-for-woocommerce.php' );
$ext_sia_json   = json_decode( (string) file_get_contents( $ext_sia_root . '/plugin.json' ), true );
$ext_sia_readme = (string) file_get_contents( $ext_sia_root . '/readme.txt' );

$ext_sia_found = array(
	'header'          => preg_match( '/^\s*\*\s*Version:\s*(\S+)/m', $ext_sia_main, $ext_sia_m ) ? $ext_sia_m[1] : '',
	'EXT_SIA_VERSION' => preg_match( "/define\(\s*'EXT_SIA_VERSION',\s*'([^']+)'/", $ext_sia_main, $ext_sia_m ) ? $ext_sia_m[1] : '',
	'plugin.json'     => is_array( $ext_sia_json ) && isset( $ext_sia_json['version'] ) ? (string) $ext_sia_json['version'] : '',
	'readme.txt'      => preg_match( '/^Stable tag:\s*(\S+)/m', $ext_sia_readme, $ext_sia_m ) ? $ext_sia_m[1] : '',
);

foreach ( $ext_sia_found as $ext_sia_where => $ext_sia_version ) {
	echo str_pad( $ext_sia_where, 15 ) . ' ' . ( '' === $ext_sia_version ? '(missing)' : $ext_sia_version ) . PHP_EOL; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CLI output.
}

if ( count( array_unique( $ext_sia_found ) ) !== 1 || in_array( '', $ext_sia_found, true ) ) {
	echo 'Version mismatch.' . PHP_EOL;
	exit( 1 );
}
echo 'Versions match.' . PHP_EOL;
