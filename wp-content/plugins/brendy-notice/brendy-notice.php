<?php
/**
 * Plugin Name: Brendy:Obavijesti
 * Description: Istaknute obavijesti na odabranim stranicama.
 * Version: 2.0.4
 * Author: Brendigo
 * Author URI: https://brendigo.com
 * Plugin URI: https://brendigo.com
 * License: GPL-2.0-or-later
 * Text Domain: brendy-notice
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
function brendy_notice_shortcode( $atts, $content = '' ) {
    $a = shortcode_atts( array( 'title'=>'Obavijest', 'tone'=>'info' ), $atts, 'brendy_notice' );
    $tone = in_array( $a['tone'], array( 'info', 'warning', 'success' ), true ) ? $a['tone'] : 'info';
    return '<aside class="brendy-notice brendy-notice-' . esc_attr( $tone ) . '"><strong>' . esc_html( $a['title'] ) . '</strong><div>' . wp_kses_post( (string) $content ) . '</div></aside>';
}
add_shortcode( 'brendy_notice', 'brendy_notice_shortcode' );
