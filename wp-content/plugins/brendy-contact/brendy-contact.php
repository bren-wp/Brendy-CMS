<?php
/**
 * Plugin Name: Brendy:Kontakt
 * Description: Kontaktne poveznice bez vanjskih servisa i prikupljanja podataka.
 * Version: 2.0.4
 * Author: Brendigo
 * Author URI: https://brendigo.com
 * Plugin URI: https://brendigo.com
 * License: GPL-2.0-or-later
 * Text Domain: brendy-contact
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
function brendy_contact_shortcode( $atts ) {
    $a = shortcode_atts( array( 'email' => '', 'phone' => '' ), $atts, 'brendy_contact' );
    $links = array(); $email = sanitize_email( $a['email'] );
    if ( $email && is_email( $email ) ) { $links[] = '<a href="' . esc_url( 'mailto:' . $email ) . '">' . esc_html( $email ) . '</a>'; }
    $phone = trim( $a['phone'] ); $number = preg_replace( '/[ ().-]/', '', $phone );
    if ( preg_match( '/^\+?[0-9]{5,15}$/D', $number ) ) { $links[] = '<a href="' . esc_url( 'tel:' . $number ) . '">' . esc_html( $phone ) . '</a>'; }
    return $links ? '<address class="brendy-contact">' . implode( ' · ', $links ) . '</address>' : '';
}
add_shortcode( 'brendy_contact', 'brendy_contact_shortcode' );
