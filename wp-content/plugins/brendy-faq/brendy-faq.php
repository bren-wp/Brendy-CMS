<?php
/**
 * Plugin Name: Brendy:FAQ
 * Description: Pristupačna pitanja i odgovori.
 * Version: 2.0.3
 * Author: Brendigo
 * Author URI: https://brendigo.com
 * Plugin URI: https://brendigo.com
 * License: GPL-2.0-or-later
 * Text Domain: brendy-faq
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
function brendy_faq_shortcode( $atts, $content = '' ) {
    $a = shortcode_atts( array( 'question' => '' ), $atts, 'brendy_faq' );
    if ( '' === trim( $a['question'] ) ) { return ''; }
    return '<details class="brendy-faq"><summary>' . esc_html( $a['question'] ) . '</summary><div>' . wp_kses_post( (string) $content ) . '</div></details>';
}
add_shortcode( 'brendy_faq', 'brendy_faq_shortcode' );
