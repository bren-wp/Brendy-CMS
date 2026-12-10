<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
function brendy_extension_catalog() {
    return array(
        'brendy-faq/brendy-faq.php' => array( 'Brendy:FAQ', 'Pristupačna pitanja i odgovori.', '[brendy_faq question="Kako naručiti?"]Pošaljite upit.[/brendy_faq]' ),
        'brendy-contact/brendy-contact.php' => array( 'Brendy:Kontakt', 'Kontaktne poveznice bez vanjskih servisa i prikupljanja podataka.', '[brendy_contact email="info@example.com" phone="+385 51 123 456"]' ),
        'brendy-hours/brendy-hours.php' => array( 'Brendy:Radno vrijeme', 'Prikaz tjednog radnog vremena u čitljivoj tablici.', '[brendy_hours mon="08:00–16:00" tue="08:00–16:00" wed="08:00–16:00" thu="08:00–16:00" fri="08:00–15:00"]' ),
        'brendy-notice/brendy-notice.php' => array( 'Brendy:Obavijesti', 'Istaknute obavijesti na odabranim stranicama.', '[brendy_notice title="Važna obavijest" tone="info"]Radimo prema novom rasporedu.[/brendy_notice]' ),
        'brendy-reading/brendy-reading.php' => array( 'Brendy:Vrijeme čitanja', 'Procjena vremena čitanja trenutačne objave.', '[brendy_reading]' ),
        'brendy-sitemap/brendy-sitemap.php' => array( 'Brendy:Karta stranice', 'Popis javnih stranica s izravnim poveznicama.', '[brendy_sitemap limit="50"]' ),
    );
}
function brendy_builtin_extensions_only( $active ) {
    return is_array( $active ) && ! array_diff( $active, array_keys( brendy_extension_catalog() ) );
}
function brendy_extensions_render() {
    if ( ! current_user_can( 'activate_plugins' ) ) { return; }
    echo '<section class="b-panel"><h2>Brendy dodaci</h2><p>Šest lokalnih dodataka tvrtke Brendigo. Aktivirajte željeni dodatak u popisu instaliranih paketa. U vizualnom studiju odaberite aktivirani dodatak iz biblioteke elemenata i prilagodite njegova vizualna polja. Napredni kratki kod ostaje dostupan. Kod možete koristiti i u kompatibilnom uređivaču.</p><div class="b-tablewrap"><table class="b-table"><thead><tr><th>Dodatak</th><th>Primjer uporabe</th><th>Stanje</th></tr></thead><tbody>';
    foreach ( brendy_extension_catalog() as $file => $info ) {
        echo '<tr><td><strong>' . esc_html( $info[0] ) . '</strong><br>' . esc_html( $info[1] ) . '</td><td><code class="b-shortcode">' . esc_html( $info[2] ) . '</code></td><td>' . ( is_plugin_active( $file ) ? 'Aktivno' : 'Neaktivno' ) . '</td></tr>';
    }
    echo '</tbody></table></div></section>';
}

/** Only a single bundled element is accepted; never execute arbitrary or nested shortcodes. */
function brendy_extension_parse( $code ) {
    if ( ! is_string( $code ) || strlen( $code ) > 16000 || ! function_exists( 'get_shortcode_regex' ) || ! function_exists( 'shortcode_parse_atts' ) ) { return null; }
    $names = array( 'brendy_faq', 'brendy_contact', 'brendy_hours', 'brendy_notice', 'brendy_reading', 'brendy_sitemap' );
    if ( ! preg_match( '/^' . get_shortcode_regex( $names ) . '$/sD', trim( $code ), $match ) || ! empty( $match[1] ) || ! empty( $match[6] ) || false !== strpos( $match[5] ?? '', '[' ) || false !== strpos( $match[3], '[' ) ) { return null; }
    $attributes = shortcode_parse_atts( $match[3] );
    if ( ! is_array( $attributes ) ) { return null; }
    $allowed = array( 'brendy_faq'=>array( 'question' ), 'brendy_contact'=>array( 'email', 'phone' ), 'brendy_hours'=>array( 'mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun' ), 'brendy_notice'=>array( 'title', 'tone' ), 'brendy_reading'=>array(), 'brendy_sitemap'=>array( 'limit' ) );
    foreach ( $attributes as $key => $value ) { if ( ! in_array( $key, $allowed[$match[2]], true ) || ! is_string( $value ) ) { return null; } }
    return array( $match[2], $attributes, $match[5] ?? '' );
}
function brendy_extension_output( $code ) {
    $element = brendy_extension_parse( $code );
    if ( null === $element ) { return ''; }
    // Dispatch to our own renderer, not to the global shortcode registry.
    $callback = $element[0] . '_shortcode';
    if ( ! function_exists( $callback ) ) { return ''; }
    return $callback( $element[1], $element[2] );
}
function brendy_extension_editor_catalog() {
    $result = array();
    $active = get_option( 'active_plugins', array() );
    foreach ( brendy_extension_catalog() as $file => $info ) {
        if ( in_array( $file, (array) $active, true ) ) { $result[] = array( 'name'=>$info[0], 'code'=>$info[2] ); }
    }
    return $result;
}
