<?php
/**
 * Runs after Strauss (composer prefix-namespaces): fixes the places in the
 * bundled libraries that build class names from strings, which Strauss
 * cannot rewrite, and removes files the plugin never loads.
 *
 * Usage: php bin/patch-vendor.php
 *
 * @package EXT_SIA
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput.OutputNotEscaped -- CLI build script, not loaded by WordPress.
$ext_sia_root    = dirname( __DIR__ ) . '/assets/vendor/';
$ext_sia_patches = array(
	// Class name built from a string.
	array( 'dompdf/php-font-lib/src/FontLib/TrueType/File.php', '"FontLib\\\\$type\\\\TableDirectoryEntry"', '"EXT_SIA\\\\Vendor\\\\FontLib\\\\$type\\\\TableDirectoryEntry"' ),
	// Font type read from the class name: second part from the end, not index 1.
	array( 'dompdf/php-font-lib/src/FontLib/TrueType/File.php', 'return $class_parts[1];', 'return $class_parts[ count( $class_parts ) - 2 ];' ),
);
$ext_sia_failed = false;
foreach ( $ext_sia_patches as $ext_sia_swap ) {
	$ext_sia_file = array_shift( $ext_sia_swap );
	$ext_sia_path = $ext_sia_root . $ext_sia_file;
	$ext_sia_text = (string) file_get_contents( $ext_sia_path );
	if ( false !== strpos( $ext_sia_text, $ext_sia_swap[1] ) ) {
		continue;
	}
	if ( false === strpos( $ext_sia_text, $ext_sia_swap[0] ) ) {
		fwrite( STDERR, "Patch target not found in {$ext_sia_file}; check the library update.\n" );
		$ext_sia_failed = true;
		continue;
	}
	file_put_contents( $ext_sia_path, str_replace( $ext_sia_swap[0], $ext_sia_swap[1], $ext_sia_text ) );
	echo "Patched {$ext_sia_file}\n";
}

// Not used by the plugin: command-line tools and the HTML readme of the font folder.
foreach ( array( 'masterminds/html5/bin', 'dompdf/dompdf/lib/fonts/mustRead.html' ) as $ext_sia_extra ) {
	$ext_sia_path = $ext_sia_root . $ext_sia_extra;
	if ( is_dir( $ext_sia_path ) ) {
		array_map( 'unlink', glob( $ext_sia_path . '/*' ) );
		rmdir( $ext_sia_path );
	} elseif ( is_file( $ext_sia_path ) ) {
		unlink( $ext_sia_path );
	}
}
exit( $ext_sia_failed ? 1 : 0 );
