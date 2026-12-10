<?php
/**
 * Plugin Name: Brendy:Radno vrijeme
 * Description: Prikaz tjednog radnog vremena u čitljivoj tablici.
 * Version: 2.0.2
 * Author: Brendigo
 * Author URI: https://brendigo.com
 * Plugin URI: https://brendigo.com
 * License: GPL-2.0-or-later
 * Text Domain: brendy-hours
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
function brendy_hours_shortcode( $atts ) {
    $days = array( 'mon'=>'Ponedjeljak', 'tue'=>'Utorak', 'wed'=>'Srijeda', 'thu'=>'Četvrtak', 'fri'=>'Petak', 'sat'=>'Subota', 'sun'=>'Nedjelja' );
    $a = shortcode_atts( array_fill_keys( array_keys( $days ), 'Zatvoreno' ), $atts, 'brendy_hours' );
    $html = '<table class="brendy-hours"><caption>Radno vrijeme</caption><tbody>';
    foreach ( $days as $key => $label ) { $html .= '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . esc_html( $a[$key] ) . '</td></tr>'; }
    return $html . '</tbody></table>';
}
add_shortcode( 'brendy_hours', 'brendy_hours_shortcode' );
