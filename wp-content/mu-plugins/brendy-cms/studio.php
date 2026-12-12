<?php
/** Native visual studio for classic page content and the bundled theme. */
if ( ! defined( 'ABSPATH' ) ) { exit; }
function brendy_layout_defaults() { return array( 'header_title' => '', 'footer_text' => '', 'header_color' => '#14263a', 'accent_color' => '#087c80', 'show_navigation' => 1, 'header_layout' => 'split', 'footer_layout' => 'split', 'font' => 'system', 'font_size' => '16', 'body_color' => '#12243a', 'page_color' => '#f6f8fa', 'content_width' => '820' ); }
function brendy_layout() {
    $stored = get_option( 'brendy_site_layout', array() );
    return brendy_layout_validate( is_array( $stored ) ? $stored : array() );
}
function brendy_layout_validate( $input ) {
    $defaults = brendy_layout_defaults(); $out = $defaults;
    foreach ( array( 'header_title', 'footer_text' ) as $key ) { if ( isset( $input[$key] ) && is_string( $input[$key] ) ) { $out[$key] = sanitize_text_field( $input[$key] ); } }
    foreach ( array( 'header_color', 'accent_color', 'body_color', 'page_color' ) as $key ) { if ( isset( $input[$key] ) && is_string( $input[$key] ) ) { $out[$key] = sanitize_hex_color( $input[$key] ) ?: $defaults[$key]; } }
    if ( array_key_exists( 'show_navigation', $input ) ) { $out['show_navigation'] = empty( $input['show_navigation'] ) ? 0 : 1; }
    foreach ( array( 'header_layout', 'footer_layout' ) as $key ) { if ( in_array( $input[$key] ?? null, array( 'split', 'center', 'stack' ), true ) ) { $out[$key] = $input[$key]; } }
    foreach ( array( 'font' => array( 'system', 'serif', 'humanist' ), 'font_size' => array( '16', '18', '20' ), 'content_width' => array( '820', '1000', '1120' ) ) as $key => $allowed ) {
        if ( in_array( $input[$key] ?? null, $allowed, true ) ) { $out[$key] = $input[$key]; }
    }
    return $out;
}
function brendy_page_revision( $post ) { return hash( 'sha256', serialize( array( $post->ID, $post->post_modified_gmt, $post->post_title, $post->post_content, $post->post_status ) ) ); }
/** Restricted classic-content subset: never embed forms, scripts or interactive third-party markup in administration. */
function brendy_studio_html( $html ) {
    $allowed = array_fill_keys( array( 'p', 'div', 'span', 'strong', 'b', 'em', 'i', 'u', 's', 'del', 'br', 'hr', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'ul', 'ol', 'li', 'blockquote', 'pre', 'code', 'sub', 'sup', 'figure', 'figcaption', 'table', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td' ), array() );
    $allowed['a'] = array( 'href' => true, 'title' => true, 'rel' => true );
    $allowed['img'] = array( 'src' => true, 'alt' => true, 'title' => true, 'width' => true, 'height' => true, 'loading' => true );
    return wp_kses( $html, $allowed );
}
function brendy_studio_supported( $post ) {
    return $post instanceof WP_Post && in_array( $post->post_type, array( 'page', 'post' ), true ) && in_array( $post->post_status, array( 'publish', 'draft', 'pending', 'private', 'future' ), true ) && false === strpos( $post->post_content, '<!--brendy-layout-v1:' ) && ! has_blocks( $post ) && '' === $post->post_password && ! preg_match( '/\[[a-zA-Z_][^\]]*\]/', $post->post_content ) && brendy_studio_html( $post->post_content ) === $post->post_content;
}
function brendy_studio_redirect( $state, $id = 0 ) {
    wp_safe_redirect( brendy_workspace_url( 'studio', array( 'state' => $state, 'id' => $id ) ) ); exit;
}
add_action( 'admin_post_brendy_save_page', static function () {
    if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Pristup nije dopušten.', 'Brendy:CMS', array( 'response' => 403 ) ); }
    if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) { wp_die( 'Nedopušten zahtjev.', 'Brendy:CMS', array( 'response' => 405 ) ); }
    $id = isset( $_POST['id'] ) && is_scalar( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
    check_admin_referer( 'brendy_save_page_' . $id );
    if ( ! brendy_write_lock( 'page:' . $id ) ) { brendy_studio_redirect( 'conflict', $id ); }
    $post = brendy_fresh_post( $id );
    if ( ! brendy_studio_supported( $post ) || ! current_user_can( 'edit_post', $id ) ) { brendy_studio_redirect( 'unsupported', $id ); }
    if ( ! function_exists( 'wp_check_post_lock' ) ) { require_once ABSPATH . 'wp-admin/includes/post.php'; }
    $revision = isset( $_POST['revision'] ) && is_string( $_POST['revision'] ) ? $_POST['revision'] : '';
    if ( ! hash_equals( brendy_page_revision( $post ), $revision ) || ( function_exists( 'wp_check_post_lock' ) && wp_check_post_lock( $id ) ) ) { brendy_studio_redirect( 'conflict', $id ); }
    if ( ! isset( $_POST['title'], $_POST['content'] ) || ! is_string( $_POST['title'] ) || ! is_string( $_POST['content'] ) || strlen( $_POST['content'] ) > 2 * 1024 * 1024 ) { brendy_studio_redirect( 'invalid', $id ); }
    $title = sanitize_text_field( wp_unslash( $_POST['title'] ) );
    $content = brendy_studio_html( wp_unslash( $_POST['content'] ) );
    if ( ( $post->post_content !== $content || $post->post_title !== $title ) && ! brendy_classic_checkpoint( $post ) ) { brendy_studio_redirect( 'invalid', $id ); }
    if ( ! brendy_recovery_begin( $post, $title, $content ) ) { brendy_studio_redirect( 'conflict', $id ); }
    $result = wp_update_post( wp_slash( array( 'ID' => $id, 'post_title' => $title, 'post_content' => $content ) ), true );
    $saved = brendy_fresh_post( $id );
    brendy_studio_redirect( is_wp_error( $result ) || ! $result || ! $saved || $saved->post_title !== $title || $saved->post_content !== $content || ! brendy_recovery_finish( $saved ) ? 'invalid' : 'saved', $id );
} );
add_action( 'admin_post_brendy_save_layout', static function () {
    if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_theme_options' ) ) { wp_die( 'Pristup nije dopušten.', 'Brendy:CMS', array( 'response' => 403 ) ); }
    if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) { wp_die( 'Nedopušten zahtjev.', 'Brendy:CMS', array( 'response' => 405 ) ); }
    check_admin_referer( 'brendy_save_layout' );
    if ( ! brendy_write_lock( 'layout' ) ) { brendy_studio_redirect( 'conflict' ); }
    brendy_fresh_option( 'brendy_site_layout' );
    if ( 'brendy-starter' !== get_stylesheet() ) { brendy_studio_redirect( 'unsupported' ); }
    $revision = isset( $_POST['revision'] ) && is_string( $_POST['revision'] ) ? $_POST['revision'] : '';
    if ( ! hash_equals( hash( 'sha256', serialize( brendy_layout() ) ), $revision ) ) { brendy_studio_redirect( 'conflict' ); }
    $input = isset( $_POST['layout'] ) && is_array( $_POST['layout'] ) ? wp_unslash( $_POST['layout'] ) : array();
    foreach ( array( 'header_title', 'footer_text', 'header_color', 'accent_color' ) as $key ) { if ( ! isset( $input[$key] ) || ! is_string( $input[$key] ) || strlen( $input[$key] ) > 1000 ) { brendy_studio_redirect( 'invalid' ); } }
    $input['show_navigation'] = empty( $input['show_navigation'] ) ? 0 : 1;
    $layout = brendy_layout_validate( array_replace( brendy_layout(), $input ) );
    $result = update_option( 'brendy_site_layout', $layout, false );
    brendy_studio_redirect( $result || brendy_layout() === $layout ? 'saved' : 'invalid' );
} );
function brendy_studio_render() {
    $id = isset( $_GET['id'] ) && is_scalar( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
    $state = isset( $_GET['state'] ) && is_string( $_GET['state'] ) ? $_GET['state'] : '';
    $messages = array( 'saved' => 'Promjene su spremljene.', 'conflict' => 'Sadržaj je u međuvremenu izmijenjen ili je zaključan. Ponovno otvorite stranicu i provjerite izmjene.', 'unsupported' => 'Odabrani sadržaj nije podržan u ovom uređivaču.', 'invalid' => 'Spremanje nije uspjelo. Provjerite podatke.' );
    ?><p class="b-lead">Uredite sadržaj stranica i objava te izgled svoje web-stranice.</p><nav class="b-section-links" aria-label="Vizualni studio"><a href="#brendy-studio-content">Sadržaj</a><?php if ( 'brendy-starter' === get_stylesheet() && current_user_can( 'edit_theme_options' ) ) { ?><a href="#brendy-studio-layout">Zaglavlje i podnožje</a><?php } ?></nav><?php if ( isset( $messages[$state] ) ) { ?><div role="status" class="b-notice <?php echo 'saved' !== $state ? 'b-notice-error' : ''; ?>"><?php echo esc_html( $messages[$state] ); ?></div><?php } ?>
    <section class="b-panel b-studio-content" id="brendy-studio-content"><h2>Uređivanje sadržaja</h2><form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>"><input type="hidden" name="page" value="brendy-studio"><label class="b-field">Odaberite sadržaj<select name="id"><option value="0">Odaberite postojeći sadržaj</option><?php foreach ( get_posts( array( 'post_type' => array( 'page', 'post' ), 'post_status' => array( 'publish', 'draft', 'pending', 'private', 'future' ), 'numberposts' => 100, 'orderby' => 'title', 'order' => 'ASC' ) ) as $item ) { if ( ! current_user_can( 'edit_post', $item->ID ) ) { continue; } ?><option value="<?php echo esc_attr( $item->ID ); ?>" <?php selected( $id, $item->ID ); ?>><?php echo esc_html( $item->post_title ?: '(Bez naslova)' ); ?></option><?php } ?></select><small>Prikazuje se do 100 dokumenata. Ostale otvorite iz popisa stranica ili objava.</small></label><div class="b-actions"><button class="b-button b-secondary" type="submit">Otvori</button><a class="b-button b-secondary" href="<?php echo esc_url( brendy_workspace_url( 'create', array( 'kind' => 'page' ) ) ); ?>">Nova stranica</a></div></form>
    <?php $post = $id ? get_post( $id ) : null; if ( $post && in_array( $post->post_type, array( 'page', 'post' ), true ) && current_user_can( 'edit_post', $id ) ) { if ( brendy_inline_allowed( $post ) ) { ?><p><a class="b-button" href="<?php echo esc_url( brendy_inline_url( $post ) ); ?>">Uredi izravno na stranici</a></p><?php } if ( brendy_studio_supported( $post ) && null === brendy_model_decode( $post->post_content ) ) { ?><hr><form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-brendy-editor><input type="hidden" name="action" value="brendy_save_page"><input type="hidden" name="id" value="<?php echo esc_attr( $id ); ?>"><input type="hidden" name="revision" value="<?php echo esc_attr( brendy_page_revision( $post ) ); ?>"><?php wp_nonce_field( 'brendy_save_page_' . $id ); ?><label class="b-field">Naslov<input name="title" value="<?php echo esc_attr( $post->post_title ); ?>"></label><label class="b-field" for="b-content">Sadržaj</label><textarea class="b-editor" id="b-content" name="content" rows="12" style="width:100%" aria-label="HTML sadržaj"><?php echo esc_textarea( $post->post_content ); ?></textarea><div class="b-toolbar" hidden><button type="button" data-command="bold"><strong>Podebljano</strong></button><button type="button" data-command="italic"><em>Kurziv</em></button><button type="button" data-command="formatBlock" data-value="h2">Naslov</button><button type="button" data-command="formatBlock" data-value="p">Odlomak</button><button type="button" data-command="insertUnorderedList">Popis</button><button type="button" data-command="undo">Poništi</button></div><div class="b-editor" id="b-visual" contenteditable="true" role="textbox" aria-label="Vizualni sadržaj" aria-multiline="true" hidden><?php echo brendy_studio_html( $post->post_content ); ?></div><p class="b-subtle">Spremanje ne mijenja stanje objave. Standardni uređivač ostaje dostupan za složene blokove i posebne elemente.</p><div class="b-actions"><button class="b-button" type="submit">Spremi promjene</button><a class="b-button b-secondary" href="<?php echo esc_url( brendy_advanced_edit_url( $id ) ); ?>">Napredno uređivanje</a></div></form><?php brendy_publish_render( $post ); } else { ?><div class="b-notice">Za postojeći složeni sadržaj ili napredne radnje otvorite <a href="<?php echo esc_url( brendy_advanced_edit_url( $id ) ); ?>">napredni uređivač</a>.</div><?php } } ?></section>
    <?php if ( 'brendy-starter' === get_stylesheet() && current_user_can( 'edit_theme_options' ) ) { $layout = brendy_layout(); ?><section class="b-panel b-studio-layout" id="brendy-studio-layout"><h2>Zaglavlje i podnožje</h2><div class="b-grid"><form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-brendy-layout><input type="hidden" name="action" value="brendy_save_layout"><input type="hidden" name="revision" value="<?php echo esc_attr( hash( 'sha256', serialize( $layout ) ) ); ?>"><?php wp_nonce_field( 'brendy_save_layout' ); ?><label class="b-field">Naslov zaglavlja<input name="layout[header_title]" maxlength="180" value="<?php echo esc_attr( $layout['header_title'] ); ?>" placeholder="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>"></label><label class="b-field">Tekst podnožja<input name="layout[footer_text]" maxlength="240" value="<?php echo esc_attr( $layout['footer_text'] ); ?>"></label><div class="b-grid"><label class="b-field">Boja zaglavlja<input type="color" name="layout[header_color]" value="<?php echo esc_attr( $layout['header_color'] ); ?>"></label><label class="b-field">Naglasna boja<input type="color" name="layout[accent_color]" value="<?php echo esc_attr( $layout['accent_color'] ); ?>"></label></div><h3>Globalna tipografija i boje</h3><?php foreach ( array( 'body_color' => 'Boja teksta', 'page_color' => 'Boja pozadine' ) as $key => $label ) { ?><label class="b-field"><?php echo esc_html( $label ); ?><input type="color" name="layout[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $layout[$key] ); ?>"></label><?php } ?><?php foreach ( array( 'font' => array( 'Tipografija', array( 'system' => 'Sistemska', 'serif' => 'Serifna', 'humanist' => 'Humanistička' ) ), 'font_size' => array( 'Veličina teksta', array( '16' => '16 px', '18' => '18 px', '20' => '20 px' ) ), 'content_width' => array( 'Širina sadržaja', array( '820' => '820 px', '1000' => '1000 px', '1120' => '1120 px' ) ) ) as $key => $field ) { ?><label class="b-field"><?php echo esc_html( $field[0] ); ?><select name="layout[<?php echo esc_attr( $key ); ?>]" ><?php foreach ( $field[1] as $value => $name ) { ?><option value="<?php echo esc_attr( $value ); ?>" <?php selected( $layout[$key], $value ); ?>><?php echo esc_html( $name ); ?></option><?php } ?></select></label><?php } ?><?php foreach ( array( 'header_layout' => 'Raspored zaglavlja' , 'footer_layout' => 'Raspored podnožja' ) as $key => $label ) { ?><label class="b-field"><?php echo esc_html( $label ); ?><select name="layout[<?php echo esc_attr( $key ); ?>]"><?php foreach ( array( 'split' => 'Razdvojeno', 'center' => 'Centrirano', 'stack' => 'Okomito' ) as $value => $name ) { ?><option value="<?php echo esc_attr( $value ); ?>" <?php selected( $layout[$key], $value ); ?>><?php echo esc_html( $name ); ?></option><?php } ?></select></label><?php } ?><p><label><input type="checkbox" name="layout[show_navigation]" value="1" <?php checked( $layout['show_navigation'], 1 ); ?>> Prikaži navigaciju</label></p><button class="b-button" type="submit">Spremi izgled</button></form><div><h3>Pregled izgleda</h3><div class="b-preview" id="b-preview" style="--preview-bg:<?php echo esc_attr( $layout['header_color'] ); ?>;--preview-accent:<?php echo esc_attr( $layout['accent_color'] ); ?>" data-site-name="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>"><div class="b-preview-head"><strong data-preview="title"><?php echo esc_html( $layout['header_title'] ?: get_bloginfo( 'name' ) ); ?></strong><span data-preview="nav" <?php if ( ! $layout['show_navigation'] ) { echo 'hidden'; } ?>>Početna · Stranice</span></div><div class="b-preview-body"><strong>Naslov stranice</strong><p>Sadržaj web-stranice</p></div><div class="b-preview-foot"><span data-preview="footer"><?php echo esc_html( $layout['footer_text'] ?: get_bloginfo( 'name' ) ); ?></span><span>Powered by Brendigo</span></div></div><p class="b-subtle">Prikaz boja i rasporeda; stvarni sadržaj ovisi o stranici.</p></div></div></section><?php } else { ?><div class="b-notice">Uređivanje zajedničkog izgleda dostupno je za aktivnu temu Brendy:Starter. Za druge teme koristite njihove postavke.</div><?php }
}
add_filter( 'page_row_actions', static function ( $actions, $post ) {
    if ( current_user_can( 'manage_options' ) && current_user_can( 'edit_post', $post->ID ) ) { $actions['brendy_studio'] = '<a href="' . esc_url( brendy_workspace_url( 'studio', array( 'id' => $post->ID ) ) ) . '">Vizualni studio</a>'; }
    return $actions;
}, 10, 2 );
