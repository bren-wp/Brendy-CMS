<?php
/**
 * Plugin Name: Brendy:Vrijeme čitanja
 * Description: Procjena vremena čitanja trenutačne objave.
 * Version: 2.0.2
 * Author: Brendigo
 * Author URI: https://brendigo.com
 * Plugin URI: https://brendigo.com
 * License: GPL-2.0-or-later
 * Text Domain: brendy-reading
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
function brendy_reading_shortcode( $atts = array() ) {
    if ( ! is_singular() ) { return ''; }
    $post = get_queried_object();
    if ( ! $post instanceof WP_Post || post_password_required( $post ) || 'publish' !== $post->post_status ) { return ''; }
    $text = wp_strip_all_tags( strip_shortcodes( $post->post_content ) );
    $words = preg_match_all( '/[\p{L}\p{N}]+(?:[’\x27-][\p{L}\p{N}]+)*/u', $text );
    if ( ! $words ) { return ''; }
    $minutes = max( 1, (int) ceil( $words / 200 ) );
    return '<p class="brendy-reading">Procijenjeno vrijeme čitanja: ' . esc_html( (string) $minutes ) . ' min</p>';
}
add_shortcode( 'brendy_reading', 'brendy_reading_shortcode' );
