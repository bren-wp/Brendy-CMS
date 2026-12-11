<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
/** Keep the existing public endpoint policy outside the official core files. */
function brendy_blocked_legacy_script( $script, $root ) {
    if ( ! is_string( $script ) || '' === $script || ! is_string( $root ) || '' === $root ) { return false; }
    $normalize = static function ( $path ) {
        $resolved = realpath( $path );
        $path = str_replace( chr( 92 ), '/', false === $resolved ? $path : $resolved );
        return 'Windows' === PHP_OS_FAMILY ? strtolower( $path ) : $path;
    };
    $script = $normalize( $script );
    $root = rtrim( $normalize( $root ), '/' );
    foreach ( array( 'wp-mail.php', 'wp-trackback.php', 'wp-links-opml.php' ) as $entry ) {
        if ( $script === $root . '/' . $entry ) { return true; }
    }
    return false;
}
if ( brendy_blocked_legacy_script( $_SERVER['SCRIPT_FILENAME'] ?? '', ABSPATH ) ) {
    http_response_code( 404 );
    header( 'Cache-Control: no-store' );
    exit;
}
/** Preserve the upstream fatal-error lifecycle and its technical support
 * links. Branding is additive; early bootstrap failures retain core fallback. */
add_filter( 'wp_php_error_message', static function ( $message ) {
    return $message . '<p><a href="https://brendigo.com" rel="noopener noreferrer">Brendy:CMS by Brendigo</a></p>';
}, 1 );

/** Return a transport status before the native XML-RPC dispatcher executes. */
function brendy_xmlrpc_request_status( $enabled, $method, $rsd ) {
    if ( '1' !== (string) $enabled ) { return 404; }
    if ( $rsd ) { return 'GET' === $method ? 200 : 405; }
    return 'POST' === $method ? 200 : 405;
}
add_action( 'wp_loaded', static function () {
    if ( ! defined( 'XMLRPC_REQUEST' ) || ! XMLRPC_REQUEST ) { return; }
    $rsd = isset( $_GET['rsd'] );
    $status = brendy_xmlrpc_request_status( get_option( 'brendy_xmlrpc_enabled', '0' ), $_SERVER['REQUEST_METHOD'] ?? '', $rsd );
    nocache_headers();
    // Never enable the deprecated raw request/response logging in core.
    $GLOBALS['xmlrpc_logging'] = false;
    if ( 200 === $status ) { return; }
    if ( 405 === $status ) { header( 'Allow: ' . ( $rsd ? 'GET' : 'POST' ) ); }
    status_header( $status );
    exit;
}, PHP_INT_MAX );

// Registration follows core site/network settings (disabled by default on new installations).
// Comment visibility, moderation, registration and post-type support follow core settings.
// Remote publishing is opt-in. Pingbacks remain disabled independently.
add_filter( 'pre_option_default_ping_status', static function () { return 'closed'; }, 99 );
add_filter( 'pings_open', '__return_false', 99 );
add_filter( 'xmlrpc_enabled', static function ( $enabled ) {
    return $enabled && '1' === (string) get_option( 'brendy_xmlrpc_enabled', '0' );
}, 99 );
add_filter( 'xmlrpc_methods', static function ( $methods ) {
    if ( '1' !== (string) get_option( 'brendy_xmlrpc_enabled', '0' ) ) { return array(); }
    unset( $methods['pingback.ping'], $methods['pingback.extensions.getPingbacks'] );
    return $methods;
}, PHP_INT_MAX );
/** Remove only our local authentication entries; never discard an unrelated external link. */
function brendy_local_auth_menu_url( $url ) {
    if ( ! is_string( $url ) || '' === $url ) { return false; }
    $parts = wp_parse_url( $url );
    if ( ! is_array( $parts ) || empty( $parts['path'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) || ( isset( $parts['scheme'] ) && ! in_array( strtolower( $parts['scheme'] ), array( 'http', 'https' ), true ) ) ) { return false; }
    foreach ( array( get_option( 'siteurl' ), get_option( 'home' ) ) as $base_url ) {
        $base = wp_parse_url( $base_url );
        if ( ! is_array( $base ) || empty( $base['host'] ) ) { continue; }
        if ( isset( $parts['host'] ) && ( 0 !== strcasecmp( $parts['host'], $base['host'] ) || ( $parts['port'] ?? null ) !== ( $base['port'] ?? null ) ) ) { continue; }
        $root = rtrim( $base['path'] ?? '', '/' );
        $path = $parts['path'];
        if ( 0 !== strpos( $path, $root . '/' ) ) { continue; }
        if ( preg_match( '#^(?:wp-login\.php|wp-signup\.php|wp-activate\.php|login|register)/?$#iD', substr( $path, strlen( $root ) + 1 ) ) ) { return true; }
    }
    return false;
}
add_filter( 'wp_nav_menu_objects', static function ( $items ) {
    if ( get_option( 'users_can_register' ) || is_multisite() ) { return $items; }
    return array_filter( $items, static function ( $item ) { return ! brendy_local_auth_menu_url( $item->url ?? '' ); } );
}, 99 );
/** Administrative privilege only. Authentication, cookie validation and application
 * passwords must use the standard core contracts for all existing roles. */
function brendy_account_allowed( $id ) {
    return $id > 0 && ( user_can( $id, 'manage_options' ) || ( is_multisite() && is_super_admin( $id ) ) );
}
