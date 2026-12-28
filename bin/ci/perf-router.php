<?php
/**
 * Router for the speed-budget server: compress static text assets, as the
 * production CDN does, so the budgets measure what a visitor downloads.
 * Everything else is served by PHP's built-in server as usual.
 *
 * @package Aggressive_Apparel
 */

declare(strict_types=1);

// WordPress is not loaded here: this runs inside PHP's server, on CI only, and
// only reads files under the document root.
// phpcs:disable WordPress.Security, WordPress.WP.AlternativeFunctions, WordPressVIPMinimum.Performance.FetchingRemoteData

$aa_types = array(
	'css'  => 'text/css; charset=utf-8',
	'js'   => 'text/javascript; charset=utf-8',
	'svg'  => 'image/svg+xml',
	'json' => 'application/json',
);
$aa_path  = rawurldecode( (string) parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH ) );
$aa_type  = $aa_types[ pathinfo( $aa_path, PATHINFO_EXTENSION ) ] ?? null;
$aa_file  = $_SERVER['DOCUMENT_ROOT'] . $aa_path;

if ( null === $aa_type || str_contains( $aa_path, '..' ) || ! is_file( $aa_file )
	|| ! str_contains( $_SERVER['HTTP_ACCEPT_ENCODING'] ?? '', 'gzip' ) ) {
	return false;
}

header( 'Content-Type: ' . $aa_type );
header( 'Content-Encoding: gzip' );
header( 'Cache-Control: max-age=31536000' );
echo gzencode( (string) file_get_contents( $aa_file ), 6 );
return true;
