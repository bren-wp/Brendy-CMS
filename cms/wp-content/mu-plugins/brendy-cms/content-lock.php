<?php
/** Brendigo — serialization of cooperating Brendy writers. GPL-2.0-or-later. */
if ( ! defined( 'ABSPATH' ) ) { exit; }
function brendy_lock_name( $resource ) {
    global $wpdb;
    return 'brendy:' . substr( hash( 'sha256', DB_NAME . ':' . $wpdb->prefix . ':' . $resource ), 0, 56 );
}
function brendy_write_lock( $resource ) {
    global $wpdb;
    static $held = array();
    $name = brendy_lock_name( $resource );
    if ( isset( $held[$name] ) ) { return true; }
    $result = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 3)', $name ) );
    if ( '1' !== (string) $result ) { return false; }
    $held[$name] = true;
    register_shutdown_function( static function () use ( $wpdb, $name ) { $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) ); } );
    return true;
}
function brendy_fresh_post( $id ) { clean_post_cache( $id ); return get_post( $id ); }
function brendy_fresh_option( $name ) {
    wp_cache_delete( $name, 'options' );
    wp_cache_delete( 'alloptions', 'options' );
    wp_cache_delete( 'notoptions', 'options' );
}
/** An exact native revision is required before changing a supported classic page. */
function brendy_classic_checkpoint( $post ) {
    if ( ! wp_revisions_enabled( $post ) ) { return false; }
    $backup = wp_save_post_revision( $post->ID );
    if ( is_wp_error( $backup ) ) { return false; }
    $items = $backup ? array( get_post( $backup ) ) : wp_get_post_revisions( $post->ID, array( 'posts_per_page' => 5 ) );
    foreach ( $items as $item ) {
        if ( $item instanceof WP_Post && 'revision' === $item->post_type && (int) $item->post_parent === (int) $post->ID && ! wp_is_post_autosave( $item ) && $item->post_content === $post->post_content && $item->post_title === $post->post_title ) { return true; }
    }
    return false;
}
