<?php
/** Brendigo — local search metadata for public pages and posts. GPL-2.0-or-later. */
if ( ! defined( 'ABSPATH' ) ) { exit; }
function brendy_seo_public_post( $post ) {
    return $post instanceof WP_Post && in_array( $post->post_type, array( 'page', 'post' ), true ) && 'publish' === $post->post_status && '' === $post->post_password;
}
function brendy_seo_validate( $input ) {
    $out = array();
    foreach ( array( 'title' => 120, 'description' => 320 ) as $key => $limit ) {
        if ( ! is_string( $input[$key] ?? null ) || strlen( $input[$key] ) > $limit * 4 ) { throw new InvalidArgumentException(); }
        $out[$key] = wp_html_excerpt( sanitize_text_field( $input[$key] ), $limit, '' );
    }
    return $out;
}
function brendy_seo_get( $id ) {
    $stored = get_post_meta( $id, '_brendy_search', true );
    try { return is_array( $stored ) ? brendy_seo_validate( $stored ) : array( 'title' => '', 'description' => '' ); }
    catch ( Throwable $e ) { return array( 'title' => '', 'description' => '' ); }
}
function brendy_seo_revision( $value ) { return hash( 'sha256', serialize( $value ) ); }
function brendy_seo_document_render() {
    $id = is_string( $_GET['id'] ?? null ) ? absint( $_GET['id'] ) : 0;
    $post = $id ? get_post( $id ) : null;
    ?><section class="b-panel"><h2>SEO stranice ili objave</h2><p>Prilagodite naslov i opis rezultata pretraživanja. Metapodaci se ispisuju samo na javnim dokumentima teme Brendy:Starter bez drugih aktivnih dodataka, kako ne bi nastali duplikati.</p><?php if ( brendy_seo_public_post( $post ) && current_user_can( 'edit_post', $id ) ) { $value = brendy_seo_get( $id ); ?><h3><?php echo esc_html( $post->post_title ); ?></h3><form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><input type="hidden" name="action" value="brendy_seo_document"><input type="hidden" name="id" value="<?php echo esc_attr( $id ); ?>"><input type="hidden" name="revision" value="<?php echo esc_attr( brendy_seo_revision( $value ) ); ?>"><?php wp_nonce_field( 'brendy_seo_document_' . $id ); ?><label class="b-field">SEO naslov<input name="title" maxlength="120" value="<?php echo esc_attr( $value['title'] ); ?>"></label><label class="b-field">SEO opis<textarea name="description" maxlength="320" rows="3"><?php echo esc_textarea( $value['description'] ); ?></textarea></label><button class="b-button" type="submit">Spremi metapodatke</button></form><p><a href="<?php echo esc_url( get_permalink( $post ) ); ?>">Otvori javnu stranicu</a> · <a href="<?php echo esc_url( brendy_workspace_url( 'seo' ) ); ?>">Odaberi drugi dokument</a></p><?php } else { ?><p>Odaberite SEO uz javnu stranicu ili objavu u popisu sadržaja.</p><div class="b-actions"><a href="<?php echo esc_url( brendy_workspace_url( 'pages' ) ); ?>">Stranice</a><a href="<?php echo esc_url( brendy_workspace_url( 'posts' ) ); ?>">Objave</a></div><?php } ?></section><?php
}
add_action( 'admin_post_brendy_seo_document', static function () {
    $id = is_string( $_POST['id'] ?? null ) ? absint( $_POST['id'] ) : 0;
    if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_post', $id ) ) { wp_die( 'Pristup nije dopušten.', 'Brendy:CMS', array( 'response' => 403 ) ); }
    check_admin_referer( 'brendy_seo_document_' . $id );
    if ( ! brendy_write_lock( 'page:' . $id ) ) { wp_die( 'Dokument je zauzet.', 'Brendy:CMS', array( 'response' => 409 ) ); }
    if ( ! brendy_seo_public_post( brendy_fresh_post( $id ) ) || ! is_string( $_POST['revision'] ?? null ) || ! hash_equals( brendy_seo_revision( brendy_seo_get( $id ) ), $_POST['revision'] ) ) { wp_die( 'Dokument ili metapodaci su izmijenjeni.', 'Brendy:CMS', array( 'response' => 409 ) ); }
    try { $value = brendy_seo_validate( wp_unslash( $_POST ) ); } catch ( Throwable $e ) { wp_die( 'Neispravni metapodaci.', 'Brendy:CMS', array( 'response' => 400 ) ); }
    update_post_meta( $id, '_brendy_search', wp_slash( $value ) );
    if ( brendy_seo_get( $id ) !== $value ) { wp_die( 'Spremanje nije potvrđeno.', 'Brendy:CMS', array( 'response' => 500 ) ); }
    wp_safe_redirect( brendy_workspace_url( 'seo', array( 'id' => $id ) ) ); exit;
} );
function brendy_seo_document() {
    if ( ! is_singular() || is_preview() || isset( $_GET['brendy_edit'] ) || is_multisite() || 'brendy-starter' !== get_stylesheet() || ! brendy_only_local_extensions() ) { return null; }
    $post = get_queried_object();
    if ( ! brendy_seo_public_post( $post ) ) { return null; }
    $data = brendy_seo_get( $post->ID );
    if ( '' === $data['description'] && '' === $data['title'] ) { return null; }
    return $data;
}
add_filter( 'pre_get_document_title', static function ( $title ) {
    $data = brendy_seo_document(); return $data && '' !== $data['title'] ? esc_html( $data['title'] ) : $title;
}, 20 );
add_action( 'wp_head', static function () {
    $data = brendy_seo_document(); if ( ! $data ) { return; }
    $post = get_queried_object();
    $title = $data['title'] ?: get_the_title( $post );
    $url = get_permalink( $post );
    if ( '' !== $data['description'] ) { echo '<meta name="description" content="' . esc_attr( $data['description'] ) . '">' . "\n"; }
    foreach ( array( 'og:title' => $title, 'og:description' => $data['description'], 'og:url' => $url, 'og:type' => 'post' === $post->post_type ? 'article' : 'website', 'og:site_name' => get_bloginfo( 'name' ) ) as $key => $value ) {
        if ( $value ) { echo '<meta property="' . esc_attr( $key ) . '" content="' . esc_attr( $value ) . '">' . "\n"; }
    }
    $schema = array( '@context' => 'https://schema.org', '@type' => 'post' === $post->post_type ? 'Article' : 'WebPage', 'name' => $title, 'url' => $url, 'inLanguage' => get_bloginfo( 'language' ) );
    if ( 'post' === $post->post_type ) { $schema['headline'] = $title; $schema['datePublished'] = get_post_time( DATE_W3C, true, $post ); $schema['dateModified'] = get_post_modified_time( DATE_W3C, true, $post ); }
    if ( '' !== $data['description'] ) { $schema['description'] = $data['description']; }
    $json = wp_json_encode( $schema, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
    if ( false !== $json ) { echo '<script type="application/ld+json">' . $json . '</script>' . "\n"; }
}, 6 );

// Add a truthful site-level entity on the indexable front page, without third-party duplication.
add_action( 'wp_head', static function () {
    if ( ! is_front_page() || ! get_option( 'blog_public' ) || is_preview() || isset( $_GET['brendy_edit'] ) || is_multisite() || 'brendy-starter' !== get_stylesheet() || ! brendy_only_local_extensions() ) { return; }
    if ( is_singular() && ! brendy_seo_public_post( get_queried_object() ) ) { return; }
    $schema = array( '@context' => 'https://schema.org', '@type' => 'WebSite', 'name' => get_bloginfo( 'name' ), 'url' => home_url( '/' ), 'inLanguage' => get_bloginfo( 'language' ) );
    $json = wp_json_encode( $schema, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
    if ( false !== $json ) { echo '<script type="application/ld+json">' . $json . '</script>' . "\n"; }
}, 7 );
