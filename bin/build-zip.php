<?php
/**
 * Builds the release zip: dist/stock-audit-for-woocommerce.zip, holding one
 * stock-audit-for-woocommerce/ folder with every file that .distignore does
 * not leave out. Run `npm run build` first; the compiled admin scripts in
 * view/adminhtml/web/build/ are not in git but must be in the zip.
 *
 * Usage: composer zip
 *
 * .distignore rules: a line starting with "/" matches from the plugin folder
 * (that path and everything under it); any other line matches a file or
 * folder of that name anywhere. "*" and "?" work as in a shell.
 *
 * @package EXT_SIA
 */

// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped, WordPress.WP.AlternativeFunctions -- CLI build script, not loaded by WordPress.

$ext_sia_root = dirname( __DIR__ );
$ext_sia_slug = 'stock-audit-for-woocommerce';
$ext_sia_out  = $ext_sia_root . '/dist/' . $ext_sia_slug . '.zip';

foreach ( array( 'admin-app.js', 'admin-app.asset.php', 'count.js', 'count.asset.php' ) as $ext_sia_built ) {
	if ( ! is_file( $ext_sia_root . '/view/adminhtml/web/build/' . $ext_sia_built ) ) {
		echo 'Missing view/adminhtml/web/build/' . $ext_sia_built . ': run `npm run build` first.' . PHP_EOL;
		exit( 1 );
	}
}
if ( ! class_exists( 'ZipArchive' ) ) {
	echo 'The PHP zip extension is needed.' . PHP_EOL;
	exit( 1 );
}

$ext_sia_rules = array();
foreach ( (array) file( $ext_sia_root . '/.distignore', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES ) as $ext_sia_line ) {
	$ext_sia_line = trim( (string) $ext_sia_line );
	if ( '' !== $ext_sia_line && '#' !== $ext_sia_line[0] ) {
		$ext_sia_rules[] = rtrim( $ext_sia_line, '/' );
	}
}

/**
 * Whether .distignore leaves this path out.
 *
 * @param string   $path  Path from the plugin folder, no leading slash.
 * @param string[] $rules .distignore lines.
 * @return bool
 */
function ext_sia_left_out( $path, array $rules ) {
	$parts = explode( '/', $path );
	foreach ( $rules as $rule ) {
		if ( '/' === $rule[0] ) {
			$anchored = ltrim( $rule, '/' );
			if ( fnmatch( $anchored, $path ) || 0 === strpos( $path, $anchored . '/' ) ) {
				return true;
			}
			continue;
		}
		foreach ( $parts as $part ) {
			if ( fnmatch( $rule, $part ) ) {
				return true;
			}
		}
	}
	return false;
}

$ext_sia_files = array();
$ext_sia_walk  = new RecursiveIteratorIterator(
	new RecursiveDirectoryIterator( $ext_sia_root, FilesystemIterator::SKIP_DOTS ),
	RecursiveIteratorIterator::SELF_FIRST
);
foreach ( $ext_sia_walk as $ext_sia_file ) {
	$ext_sia_path = substr( $ext_sia_file->getPathname(), strlen( $ext_sia_root ) + 1 );
	if ( 0 === strpos( $ext_sia_path, 'dist/' ) || 'dist' === $ext_sia_path || $ext_sia_file->isDir() || $ext_sia_file->isLink() ) {
		continue;
	}
	if ( ! ext_sia_left_out( $ext_sia_path, $ext_sia_rules ) ) {
		$ext_sia_files[] = $ext_sia_path;
	}
}
sort( $ext_sia_files );

if ( ! is_dir( dirname( $ext_sia_out ) ) ) {
	mkdir( dirname( $ext_sia_out ), 0755, true );
}
if ( file_exists( $ext_sia_out ) ) {
	unlink( $ext_sia_out );
}
$ext_sia_zip = new ZipArchive();
if ( true !== $ext_sia_zip->open( $ext_sia_out, ZipArchive::CREATE ) ) {
	echo 'Could not write ' . $ext_sia_out . PHP_EOL;
	exit( 1 );
}
foreach ( $ext_sia_files as $ext_sia_path ) {
	$ext_sia_zip->addFile( $ext_sia_root . '/' . $ext_sia_path, $ext_sia_slug . '/' . $ext_sia_path );
}
$ext_sia_zip->close();

echo count( $ext_sia_files ) . ' files, ' . round( filesize( $ext_sia_out ) / 1024 ) . ' KB: dist/' . $ext_sia_slug . '.zip' . PHP_EOL;
