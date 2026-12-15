<?php
/**
 * Patches the renamed third-party code in vendor-prefixed/ after Strauss runs.
 *
 * The php-rrule 3.0.0 library calls is_integer(), which PHP 8.6 deprecates. It is
 * called for every rule, so on PHP 8.6 every site would log a deprecation notice
 * for each event save. Upstream has a php8.6 branch but no release yet; drop
 * this patch once a release that uses is_int() is out.
 *
 * Runs from Composer (see "prefix-namespaces" in composer.json), never in WordPress.
 *
 * @package Datelark
 */

// phpcs:disable WordPress.WP.AlternativeFunctions -- build script, runs outside WordPress.

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

$datelark_dir = dirname( __DIR__ ) . '/vendor-prefixed/rlanvin/php-rrule/src';
$datelark_it  = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $datelark_dir, FilesystemIterator::SKIP_DOTS ) );

foreach ( $datelark_it as $datelark_file ) {
	if ( 'php' !== $datelark_file->getExtension() ) {
		continue;
	}
	$datelark_path   = $datelark_file->getPathname();
	$datelark_source = file_get_contents( $datelark_path );
	$datelark_new    = preg_replace( '/\bis_integer\(/', 'is_int(', $datelark_source );
	if ( $datelark_new !== $datelark_source ) {
		file_put_contents( $datelark_path, $datelark_new );
		echo 'Patched is_integer() in ' . basename( $datelark_path ) . PHP_EOL; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
}
