<?php
/**
 * Plugin Name: Brendy:Karta stranice
 * Description: Popis javnih stranica s izravnim poveznicama.
 * Version: 2.0.4
 * Author: Brendigo
 * Author URI: https://brendigo.com
 * Plugin URI: https://brendigo.com
 * License: GPL-2.0-or-later
 * Text Domain: brendy-sitemap
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
function brendy_sitemap_shortcode( $atts ) {
    $a = shortcode_atts( array( 'limit'=>'50' ), $atts, 'brendy_sitemap' );
    $limit = max( 1, min( 100, (int) $a['limit'] ) );
    $pages = get_posts( array( 'post_type'=>'page', 'post_status'=>'publish', 'has_password'=>false, 'numberposts'=>$limit, 'orderby'=>array( 'menu_order'=>'ASC', 'title'=>'ASC', 'ID'=>'ASC' ), 'no_found_rows'=>true, 'suppress_filters'=>false ) );
    $html = '';
    foreach ( $pages as $page ) {
        if ( 'publish' !== $page->post_status || '' !== $page->post_password || 'page' !== $page->post_type ) { continue; }
        $url = get_permalink( $page ); if ( ! $url ) { continue; }
        $html .= '<li><a href="' . esc_url( $url ) . '">' . esc_html( $page->post_title ?: 'Stranica' ) . '</a></li>';
    }
    return $html ? '<nav class="brendy-sitemap" aria-label="Karta stranice"><ul>' . $html . '</ul></nav>' : '';
}
add_shortcode( 'brendy_sitemap', 'brendy_sitemap_shortcode' );
