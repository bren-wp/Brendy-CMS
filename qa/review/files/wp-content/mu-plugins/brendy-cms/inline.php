<?php
/** Authenticated editing on the actual Brendy:Starter page. */
if ( ! defined( 'ABSPATH' ) ) { exit; }
require_once __DIR__ . '/element-model.php';
function brendy_inline_model( $content ) {
    if ( '' === trim( $content ) ) { return brendy_model_empty(); }
    if ( '<p>Dobro došli na našu web-stranicu.</p>' === $content ) {
        $model = brendy_model_empty();
        $model['sections'][0]['items'][] = array( 'id' => brendy_model_id(), 'type' => 'paragraph', 'text' => 'Dobro došli na našu web-stranicu.' );
        return $model;
    }
    return brendy_model_decode( $content );
}
function brendy_inline_allowed( $post ) {
    return $post instanceof WP_Post && 'page' === $post->post_type && 'publish' === $post->post_status && '' === $post->post_password && ! is_multisite() && 'brendy-starter' === get_stylesheet() && current_user_can( 'manage_options' ) && current_user_can( 'edit_post', $post->ID ) && ( '' === trim( $post->post_content ) || '<p>Dobro došli na našu web-stranicu.</p>' === $post->post_content || null !== brendy_model_decode( $post->post_content ) );
}
function brendy_inline_active() {
    return is_page() && isset( $_GET['brendy_edit'] ) && '1' === $_GET['brendy_edit'] && brendy_inline_allowed( get_queried_object() );
}
function brendy_inline_url( $post ) { return add_query_arg( 'brendy_edit', '1', get_permalink( $post ) ); }
add_action( 'template_redirect', static function () {
    if ( ! isset( $_GET['brendy_edit'] ) ) { return; }
    nocache_headers();
    if ( ! brendy_inline_active() ) { wp_die( 'Uređivanje nije dostupno za ovu stranicu.', 'Brendy:CMS', array( 'response' => 403 ) ); }
    if ( ! defined( 'DONOTCACHEPAGE' ) ) { define( 'DONOTCACHEPAGE', true ); }
    header( 'X-Robots-Tag: noindex, nofollow', true );
    header( 'Referrer-Policy: same-origin', true );
}, 0 );
add_action( 'wp_enqueue_scripts', static function () {
    if ( ! brendy_inline_active() ) { return; }
    $base = brendy_route_url( WPMU_PLUGIN_URL . '/brendy-cms/' );
    wp_enqueue_style( 'brendy-inline', $base . 'inline.css', array(), BRENDY_DISTRIBUTION_VERSION );
    wp_enqueue_script( 'brendy-inline', $base . 'inline.js', array(), BRENDY_DISTRIBUTION_VERSION, true );
} );
function brendy_inline_toolbar( $post ) {
    if ( ! brendy_inline_active() ) { return; }
    $model = brendy_inline_model( $post->post_content );
    $payload = array( 'model' => $model, 'recoveryScope' => hash( 'sha256', serialize( array( get_option( 'siteurl' ), get_current_user_id(), (int) $post->ID ) ) ), 'id' => $post->ID, 'revision' => brendy_page_revision( $post ), 'nonce' => wp_create_nonce( 'brendy_inline_' . $post->ID ), 'endpoint' => admin_url( 'admin-ajax.php' ), 'layout' => brendy_layout(), 'layoutRevision' => hash( 'sha256', serialize( brendy_layout() ) ), 'canLayout' => current_user_can( 'edit_theme_options' ), 'media' => brendy_media_catalog( $model ), 'mediaEnabled' => current_user_can( 'upload_files' ), 'extensions' => function_exists( 'brendy_extension_editor_catalog' ) ? brendy_extension_editor_catalog() : array(), 'siteName' => get_bloginfo( 'name' ), 'footerDefault' => '© ' . wp_date( 'Y' ) . ' ' . get_bloginfo( 'name' ) );
    ?><div id="brendy-inline-bar" class="edit-bar"><strong>Brendy:CMS · Uređivanje</strong><button type="button" data-action="section">Dodaj odjeljak</button><button type="button" data-action="undo" disabled>Poništi</button><button type="button" data-action="redo" disabled>Ponovi</button><button type="button" data-action="save">Spremi stranicu</button><a href="<?php echo esc_url( get_permalink( $post ) ); ?>">Završi</a><a href="<?php echo esc_url( brendy_workspace_url( 'revisions', array( 'id' => $post->ID ) ) ); ?>">Povijest</a><span role="status" id="brendy-inline-status"></span></div><script type="application/json" id="brendy-inline-data"><?php echo wp_json_encode( $payload, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ); ?></script><?php
}
add_action( 'wp_ajax_brendy_inline_save', static function () {
    if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! current_user_can( 'manage_options' ) ) { wp_send_json_error( array( 'message' => 'Pristup nije dopušten.' ), 403 ); }
    $id = is_string( $_POST['id'] ?? null ) ? absint( $_POST['id'] ) : 0;
    if ( ! check_ajax_referer( 'brendy_inline_' . $id, 'nonce', false ) ) { wp_send_json_error( array( 'message' => 'Sesija je istekla.' ), 403 ); }
    if ( ! brendy_write_lock( 'page:' . $id ) ) { wp_send_json_error( array( 'message' => 'Spremanje je zauzeto. Pokušajte ponovno.' ), 409 ); }
    $post = brendy_fresh_post( $id );
    if ( ! brendy_inline_allowed( $post ) ) { wp_send_json_error( array( 'message' => 'Stranica nije podržana.' ), 409 ); }
    if ( ! is_string( $_POST['revision'] ?? null ) || ! hash_equals( brendy_page_revision( $post ), $_POST['revision'] ) ) { wp_send_json_error( array( 'message' => 'Stranica je izmijenjena u drugoj sesiji. Osvježite prikaz.' ), 409 ); }
    if ( ! function_exists( 'wp_check_post_lock' ) ) { require_once ABSPATH . 'wp-admin/includes/post.php'; }
    if ( wp_check_post_lock( $id ) ) { wp_send_json_error( array( 'message' => 'Stranicu uređuje drugi administrator.' ), 409 ); }
    try {
        if ( ! is_string( $_POST['model'] ?? null ) || strlen( $_POST['model'] ) > 1100000 ) { throw new InvalidArgumentException(); }
        $incoming = brendy_model_validate( json_decode( wp_unslash( $_POST['model'] ), true, 12, JSON_THROW_ON_ERROR ) );
        $previous = brendy_model_decode( $post->post_content ); $existing = array();
        foreach ( $previous['sections'] ?? array() as $section ) { foreach ( $section['items'] as $item ) { if ( in_array( $item['type'], array( 'image', 'video', 'audio' ), true ) ) { $existing[$item['type'] . ':' . $item['media']] = true; } } }
        foreach ( $incoming['sections'] as $section ) { foreach ( $section['items'] as $item ) { if ( in_array( $item['type'], array( 'image', 'video', 'audio' ), true ) && ! isset( $existing[$item['type'] . ':' . $item['media']] ) && ( ! current_user_can( 'upload_files' ) || ! current_user_can( 'edit_post', $item['media'] ) || ! brendy_media_public( $item['media'], $item['type'] ) ) ) { throw new InvalidArgumentException( 'Medij nije dostupan.' ); } } }
        $content = brendy_model_encode( $incoming );
        if ( ! is_string( $_POST['title'] ?? null ) || strlen( $_POST['title'] ) > 1000 ) { throw new InvalidArgumentException(); }
        $title = sanitize_text_field( wp_unslash( $_POST['title'] ) );
    } catch ( Throwable $e ) { wp_send_json_error( array( 'message' => 'Podaci nisu valjani ili su preveliki.' ), 400 ); }
    // Fail closed before any changed content is written if an exact recovery revision is unavailable.
    if ( ( $post->post_content !== $content || $post->post_title !== $title ) && ! brendy_revision_checkpoint( $post ) ) { wp_send_json_error( array( 'message' => 'Sigurnosna revizija nije potvrđena. Stranica nije promijenjena.' ), 500 ); }
    if ( ! brendy_recovery_begin( $post, $title, $content ) ) { wp_send_json_error( array( 'message' => 'Postoji nedovršeno spremanje ili dnevnik nije dostupan. Otvorite Oporavak uz stranicu.' ), 409 ); }
    // Use the native content API, preserving status, author, metadata and revision hooks.
    $result = wp_update_post( wp_slash( array( 'ID' => $id, 'post_content' => $content, 'post_title' => $title ) ), true );
    $saved = brendy_fresh_post( $id );
    if ( is_wp_error( $result ) || ! $result || ! $saved || $saved->post_content !== $content || $saved->post_title !== $title ) { wp_send_json_error( array( 'message' => 'Spremanje nije potvrđeno. Provjerite povijest izmjena.' ), 500 ); }
    if ( ! brendy_recovery_finish( $saved ) ) { wp_send_json_error( array( 'message' => 'Sadržaj je spremljen, ali dnevnik nije zatvoren. Otvorite Oporavak.' ), 500 ); }
    wp_send_json_success( array( 'revision' => brendy_page_revision( $saved ) ) );
} );
add_action( 'wp_ajax_brendy_inline_layout', static function () {
    $id = is_string( $_POST['id'] ?? null ) ? absint( $_POST['id'] ) : 0;
    if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! brendy_inline_allowed( get_post( $id ) ) || ! current_user_can( 'edit_theme_options' ) || ! check_ajax_referer( 'brendy_inline_' . $id, 'nonce', false ) ) { wp_send_json_error( array( 'message' => 'Pristup nije dopušten.' ), 403 ); }
    if ( ! brendy_write_lock( 'layout' ) ) { wp_send_json_error( array( 'message' => 'Izgled je zauzet.' ), 409 ); }
    brendy_fresh_option( 'brendy_site_layout' );
    if ( ! is_string( $_POST['revision'] ?? null ) || ! hash_equals( hash( 'sha256', serialize( brendy_layout() ) ), $_POST['revision'] ) ) { wp_send_json_error( array( 'message' => 'Izgled je izmijenjen u drugoj sesiji.' ), 409 ); }
    if ( ! is_string( $_POST['layout'] ?? null ) || strlen( $_POST['layout'] ) > 5000 ) { wp_send_json_error( array( 'message' => 'Neispravan izgled.' ), 400 ); }
    $input = json_decode( wp_unslash( $_POST['layout'] ), true );
    if ( ! is_array( $input ) ) { wp_send_json_error( array( 'message' => 'Neispravan izgled.' ), 400 ); }
    $layout = brendy_layout_validate( array_replace( brendy_layout(), $input ) ); update_option( 'brendy_site_layout', $layout, false );
    if ( brendy_layout() !== $layout ) { wp_send_json_error( array( 'message' => 'Izgled nije spremljen.' ), 500 ); }
    wp_send_json_success( array( 'revision' => hash( 'sha256', serialize( $layout ) ), 'layout' => $layout ) );
} );
// Metadata is stored with content for revisions, but never emitted by public rendering.
add_filter( 'the_content', static function ( $html ) {
    $model = brendy_model_decode( $html );
    if ( null !== $model && ! post_password_required() ) { return brendy_model_html( $model, true ); }
    return preg_replace( '/<!--brendy-layout-v1:[A-Za-z0-9+\/=]+-->/', '', $html ) ?? $html;
}, 1 );
add_filter( 'the_excerpt', static function ( $html ) { return preg_replace( '/<!--brendy-layout-v1:[A-Za-z0-9+\/=]+-->/', '', $html ) ?? $html; }, 1 );

add_action( 'wp_ajax_brendy_inline_media', static function () {
    $id = is_string( $_POST['id'] ?? null ) ? absint( $_POST['id'] ) : 0;
    if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! brendy_inline_allowed( get_post( $id ) ) || ! current_user_can( 'upload_files' ) || ! check_ajax_referer( 'brendy_inline_' . $id, 'nonce', false ) ) { wp_send_json_error( array( 'message' => 'Pristup nije dopušten.' ), 403 ); }
    $search = is_string( $_POST['search'] ?? null ) ? substr( sanitize_text_field( wp_unslash( $_POST['search'] ) ), 0, 180 ) : '';
    $page = is_string( $_POST['page'] ?? null ) ? min( 10000, max( 1, absint( $_POST['page'] ) ) ) : 1;
     $kind = is_string( $_POST['kind'] ?? null ) ? $_POST['kind'] : 'image';
    wp_send_json_success( brendy_media_search( $search, $page, $kind ) );
} );
