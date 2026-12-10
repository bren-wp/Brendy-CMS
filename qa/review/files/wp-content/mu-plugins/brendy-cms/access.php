<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
// Preserve existing accounts and comments in storage; disable their public use.
add_filter( 'pre_option_users_can_register', '__return_zero', 99 );
add_filter( 'pre_site_option_registration', static function () { return 'none'; }, 99 );
add_filter( 'pre_option_default_comment_status', static function () { return 'closed'; }, 99 );
add_filter( 'pre_option_default_ping_status', static function () { return 'closed'; }, 99 );
add_filter( 'comments_open', '__return_false', 99 );
add_filter( 'pings_open', '__return_false', 99 );
add_filter( 'comments_array', '__return_empty_array', 99 );
add_filter( 'get_comments_number', '__return_zero', 99 );
add_filter( 'xmlrpc_enabled', '__return_false', 99 );
add_filter( 'xmlrpc_methods', '__return_empty_array', 99 );
add_filter( 'pre_comment_approved', static function () { return new WP_Error( 'brendy_comments_disabled', 'Komentari nisu dostupni.', array( 'status' => 403 ) ); }, 99 );
add_action( 'init', static function () {
    foreach ( get_post_types() as $type ) {
        remove_post_type_support( $type, 'comments' );
        remove_post_type_support( $type, 'trackbacks' );
    }
}, 100 );
add_action( 'widgets_init', static function () {
    unregister_widget( 'WP_Widget_Meta' );
    unregister_widget( 'WP_Widget_Recent_Comments' );
}, 99 );
add_action( 'admin_menu', static function () {
    remove_menu_page( 'edit-comments.php' );
    remove_submenu_page( 'options-general.php', 'options-discussion.php' );
}, 999 );
add_action( 'admin_init', static function () {
    global $pagenow;
    if ( in_array( $pagenow, array( 'edit-comments.php', 'comment.php', 'options-discussion.php' ), true ) ) { wp_safe_redirect( admin_url() ); exit; }
}, 99 );
add_filter( 'rest_endpoints', static function ( $endpoints ) {
    foreach ( array_keys( $endpoints ) as $route ) {
        if ( preg_match( '#^/wp/v2/comments(?:/|$)#', $route ) ) { unset( $endpoints[ $route ] ); }
    }
    return $endpoints;
}, 99 );
add_action( 'template_redirect', static function () {
    if ( is_comment_feed() ) { status_header( 404 ); nocache_headers(); exit; }
}, 1 );
add_filter( 'render_block', static function ( $html, $block ) {
    $name = $block['blockName'] ?? '';
    if ( in_array( $name, array( 'core/loginout', 'core/comments', 'core/comments-title', 'core/comment-template', 'core/post-comments-form', 'core/latest-comments', 'core/post-comments', 'core/comments-pagination', 'core/comments-pagination-next', 'core/comments-pagination-previous', 'core/comments-pagination-numbers', 'core/comment-reply-link', 'core/post-comments-count', 'core/post-comments-link' ), true ) ) { return ''; }
    return $html;
}, 99, 2 );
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
    return array_filter( $items, static function ( $item ) { return ! brendy_local_auth_menu_url( $item->url ?? '' ); } );
}, 99 );
// Interactive login is exclusively for administrators. Other existing accounts remain stored.
function brendy_account_allowed( $id ) {
    return $id > 0 && ( user_can( $id, 'manage_options' ) || ( is_multisite() && is_super_admin( $id ) ) );
}
add_filter( 'authenticate', static function ( $user ) {
    if ( $user instanceof WP_User && ! brendy_account_allowed( $user->ID ) ) {
        return new WP_Error( 'brendy_access_denied', 'Prijava je dostupna isključivo administratorima.' );
    }
    return $user;
}, 999 );
add_action( 'login_init', static function () {
    $action = isset( $_REQUEST['action'] ) && is_string( $_REQUEST['action'] ) ? $_REQUEST['action'] : '';
    if ( in_array( $action, array( 'register', 'signup' ), true ) ) { status_header( 404 ); nocache_headers(); exit; }
} );
add_filter( 'allow_password_reset', static function ( $allowed, $id ) { return brendy_account_allowed( $id ) ? $allowed : false; }, 99, 2 );
add_filter( 'wp_is_application_passwords_available_for_user', static function ( $available, $user ) { return $available && brendy_account_allowed( $user->ID ); }, 99, 2 );

// The core administrative redirect validates the raw cookie independently of determine_current_user.
add_action( 'auth_redirect', static function ( $id ) {
    if ( ! brendy_account_allowed( $id ) ) {
        wp_clear_auth_cookie();
        wp_die( 'Prijava je dostupna isključivo administratorima.', 'Brendy:CMS', array( 'response' => 403 ) );
    }
}, 1 );
