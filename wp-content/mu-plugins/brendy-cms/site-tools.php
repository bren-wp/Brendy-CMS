<?php
/** Brendigo — original navigation, SEO and security workspace. GPL-2.0-or-later. */
if ( ! defined( 'ABSPATH' ) ) { exit; }
function brendy_navigation_validate( $input ) {
    if ( ! is_array( $input ) || count( $input ) > 100 || ! brendy_model_list( $input ) ) { throw new InvalidArgumentException( 'Neispravna navigacija.' ); }
    $out = array(); $seen = array();
    foreach ( $input as $id ) {
        if ( ! is_int( $id ) || $id < 1 || isset( $seen[$id] ) ) { throw new InvalidArgumentException( 'Neispravna ili ponovljena stranica.' ); }
        $post = get_post( $id );
        if ( ! $post || 'page' !== $post->post_type || 'publish' !== $post->post_status || '' !== $post->post_password ) { throw new InvalidArgumentException( 'Stranica nije javna.' ); }
        $seen[$id] = true; $out[] = $id;
    }
    return $out;
}
function brendy_navigation_render() {
    $saved = get_option( 'brendy_navigation', null );
    $pages = get_pages( array( 'post_status' => 'publish', 'sort_column' => 'post_title', 'number' => 400 ) );
    ?><section class="b-panel"><h2>Glavna navigacija</h2><p>Za temu Brendy:Starter odaberite redoslijed javnih stranica i do tri razine izbornika. Početna poveznica ostaje prva. Isključivanjem vlastite navigacije vraća se postojeći izbornik.</p><form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><input type="hidden" name="action" value="brendy_navigation"><?php wp_nonce_field( 'brendy_navigation' ); ?><input type="hidden" name="revision" value="<?php echo esc_attr( hash( 'sha256', serialize( $saved ) ) ); ?>"><label><input type="checkbox" name="enabled" value="1" <?php checked( is_array( $saved ) ); ?>> Koristi vlastiti izbornik</label><div class="b-nav-preview" aria-label="Pregled odabranog izbornika" data-nav-preview><strong>Početna</strong><span>Odaberite stranice za pregled.</span></div><div class="b-nav-order" data-nav-order><?php
    $map = array(); foreach ( $pages as $page ) { if ( '' === $page->post_password && (int) get_option( 'page_on_front' ) !== (int) $page->ID ) { $map[(int) $page->ID] = $page; } }
    $nodes = brendy_navigation_nodes( $saved ); $parents = array_column( $nodes, 'parent', 'id' );
    // Include selected public pages even outside the first page query.
    foreach ( $nodes as $node ) { $page = get_post( $node['id'] ); if ( $page && 'page' === $page->post_type && 'publish' === $page->post_status && '' === $page->post_password && (int) get_option( 'page_on_front' ) !== (int) $page->ID ) { $map[$node['id']] = $page; } }
    $order = array_unique( array_merge( array_keys( $parents ), array_keys( $map ) ) );
    foreach ( $order as $id ) { if ( ! isset( $map[$id] ) ) { continue; } ?><div class="b-actions" data-nav-item><span class="b-nav-grip" draggable="true" data-nav-grip aria-hidden="true">⠿</span><label><input type="checkbox" name="pages[]" value="<?php echo esc_attr( $id ); ?>" <?php checked( isset( $parents[$id] ) ); ?>> <span data-nav-label><?php echo esc_html( $map[$id]->post_title ); ?></span></label><label>Nadređena stranica <select data-nav-parent name="parents[<?php echo esc_attr( $id ); ?>]"><option value="0">Glavna razina</option><?php if ( ! empty( $parents[$id] ) ) { ?><option selected value="<?php echo esc_attr( $parents[$id] ); ?>"><?php echo esc_html( $map[$parents[$id]]->post_title ?? 'Nedostupna stranica' ); ?></option><?php } ?></select></label><button type="button" class="b-button b-secondary" data-nav-move="up" aria-label="Pomakni gore">↑</button><button type="button" class="b-button b-secondary" data-nav-move="down" aria-label="Pomakni dolje">↓</button></div><?php } ?></div><button class="b-button" type="submit">Spremi navigaciju</button></form></section><?php
}
add_action( 'admin_post_brendy_navigation', static function () {
    if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_theme_options' ) ) { wp_die( 'Pristup nije dopušten.', 'Brendy:CMS', array( 'response' => 403 ) ); }
    check_admin_referer( 'brendy_navigation' ); if ( ! brendy_write_lock( 'navigation' ) ) { wp_die( 'Navigacija je zauzeta.', 'Brendy:CMS', array( 'response' => 409 ) ); } brendy_fresh_option( 'brendy_navigation' ); $current = get_option( 'brendy_navigation', null );
    if ( ! is_string( $_POST['revision'] ?? null ) || ! hash_equals( hash( 'sha256', serialize( $current ) ), $_POST['revision'] ) ) { wp_die( 'Navigacija je u međuvremenu izmijenjena.', 'Brendy:CMS', array( 'response' => 409 ) ); }
    try { $ids = $_POST['pages'] ?? array(); if ( ! is_array( $ids ) ) { throw new InvalidArgumentException(); } $ids = array_map( static function ( $id ) { if ( ! is_string( $id ) || ! preg_match( '/^[1-9][0-9]{0,9}$/D', $id ) ) { throw new InvalidArgumentException(); } return (int) $id; }, $ids ); $value = brendy_navigation_validate_tree( $ids, $_POST['parents'] ?? array() ); } catch ( Throwable $e ) { wp_die( 'Neispravna navigacija.', 'Brendy:CMS', array( 'response' => 400 ) ); }
    if ( '1' === ( $_POST['enabled'] ?? null ) ) { update_option( 'brendy_navigation', $value, false ); if ( get_option( 'brendy_navigation', null ) !== $value ) { wp_die( 'Spremanje nije potvrđeno.', 'Brendy:CMS', array( 'response' => 500 ) ); } } else { delete_option( 'brendy_navigation' ); if ( is_array( get_option( 'brendy_navigation', null ) ) ) { wp_die( 'Isključivanje nije potvrđeno.', 'Brendy:CMS', array( 'response' => 500 ) ); } }
    wp_safe_redirect( brendy_workspace_url( 'navigation' ) ); exit;
} );
function brendy_seo_render() {
    brendy_seo_document_render();
    ?><section class="b-panel"><h2>Opis za tražilice</h2><p>Ugrađeni opis početne stranice, bez dupliciranja s drugim aktivnim dodacima. Postavke indeksiranja, kanonske poveznice i karta weba ostaju pod nadzorom jezgre.</p><form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><input type="hidden" name="action" value="brendy_seo"><?php wp_nonce_field( 'brendy_seo' ); ?><label class="b-field">Opis početne stranice<textarea name="description" maxlength="300" rows="3"><?php echo esc_textarea( get_option( 'brendy_seo_description', '' ) ); ?></textarea></label><button class="b-button">Spremi opis</button></form></section><section class="b-panel"><h2>Vidljivost</h2><p><?php echo get_option( 'blog_public' ) ? 'Indeksiranje je omogućeno.' : 'Indeksiranje je obeshrabreno postavkama web-stranice.'; ?></p><a href="<?php echo esc_url( admin_url( 'options-reading.php' ) ); ?>">Postavke indeksiranja</a></section><?php
}
add_action( 'admin_post_brendy_seo', static function () {
    if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! current_user_can( 'manage_options' ) ) { wp_die( 'Pristup nije dopušten.', 'Brendy:CMS', array( 'response' => 403 ) ); } check_admin_referer( 'brendy_seo' );
    $raw = $_POST['description'] ?? null; if ( ! is_string( $raw ) || strlen( $raw ) > 1200 ) { wp_die( 'Neispravan opis.', 'Brendy:CMS', array( 'response' => 400 ) ); }
    $value = sanitize_text_field( wp_unslash( $raw ) ); update_option( 'brendy_seo_description', $value, false ); if ( get_option( 'brendy_seo_description', '' ) !== $value ) { wp_die( 'Spremanje nije potvrđeno.', 'Brendy:CMS', array( 'response' => 500 ) ); } wp_safe_redirect( brendy_workspace_url( 'seo' ) ); exit;
} );
add_action( 'wp_head', static function () {
    if ( ! is_front_page() || is_preview() || isset( $_GET['brendy_edit'] ) || ( is_singular() && ( ! brendy_seo_public_post( get_queried_object() ) || ! empty( brendy_seo_document()['description'] ) ) ) || 'brendy-starter' !== get_stylesheet() || ! brendy_only_local_extensions() || is_multisite() ) { return; }
    $desc = get_option( 'brendy_seo_description', '' ); if ( is_string( $desc ) && '' !== $desc ) { echo '<meta name="description" content="' . esc_attr( $desc ) . '">' . "\n"; }
}, 5 );
function brendy_security_render() {
    brendy_integrity_render();
    $checks = array( 'HTTPS trenutnog zahtjeva' => is_ssl(), 'Javna registracija isključena' => ! get_option( 'users_can_register' ), 'Uređivanje izvršnog koda u administraciji zabranjeno' => defined( 'DISALLOW_FILE_EDIT' ) && DISALLOW_FILE_EDIT, 'OpenSSL dostupan' => function_exists( 'openssl_verify' ), 'ZIP podrška dostupna' => class_exists( 'ZipArchive' ), 'Dijagnostički prikaz isključen' => ! defined( 'WP_DEBUG' ) || ! WP_DEBUG || ( defined( 'WP_DEBUG_DISPLAY' ) && ! WP_DEBUG_DISPLAY ) );
    ?><section class="b-panel"><h2>Sigurnosne provjere konfiguracije</h2><p>Ovo su provjere trenutne konfiguracije, ne skeniranje ranjivosti ili potvrda sigurnosti hostinga.</p><table class="b-table"><thead><tr><th>Provjera</th><th>Stanje</th></tr></thead><tbody><?php foreach ( $checks as $label => $ok ) { ?><tr><td><?php echo esc_html( $label ); ?></td><td><?php echo $ok ? 'U redu' : 'Potrebna provjera'; ?></td></tr><?php } ?></tbody></table><p><a href="<?php echo esc_url( brendy_workspace_url( 'updates' ) ); ?>">Centar nadogradnje i oporavka</a></p></section><?php
}
