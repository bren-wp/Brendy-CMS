<?php
/** Original management screens; native capability-checked adapters for advanced actions. */
if ( ! defined( 'ABSPATH' ) ) { exit; }
function brendy_native_titles() { return array( 'create' => 'Novi sadržaj', 'pages' => 'Stranice', 'posts' => 'Objave', 'categories' => 'Kategorije', 'tags' => 'Oznake', 'accounts' => 'Administratori', 'media' => 'Medijska zbirka', 'themes' => 'Teme', 'plugins' => 'Dodaci', 'shop' => 'Brendy:Shop', 'settings' => 'Postavke', 'reading' => 'Prikaz naslovnice', 'permalinks' => 'Trajne poveznice', 'revisions' => 'Povijest sadržaja', 'content-recovery' => 'Oporavak sadržaja', 'navigation' => 'Navigacija', 'seo' => 'SEO centar', 'security' => 'Sigurnosni centar' ); }
add_action( 'admin_menu', static function () {
    foreach ( brendy_native_titles() as $id => $label ) {
        $hook = add_submenu_page( 'brendy-overview', $label, $label, 'manage_options', 'brendy-' . $id, '__return_null' );
        add_action( 'load-' . $hook, static function () use ( $id ) { brendy_workspace_render( $id ); exit; } );
    }
}, 30 );
function brendy_native_render( $page ) {
    if ( in_array( $page, array( 'categories', 'tags' ), true ) ) { brendy_taxonomy_render( $page ); return; }
    if ( 'shop' === $page ) { brendy_shop_render(); return; }
    if ( 'accounts' === $page ) { brendy_accounts_render(); return; }
    if ( 'create' === $page ) { brendy_create_render(); return; }
    if ( 'navigation' === $page ) { brendy_navigation_render(); return; }
    if ( 'seo' === $page ) { brendy_seo_render(); return; }
    if ( 'security' === $page ) { brendy_security_render(); return; }
    if ( 'media' === $page ) { brendy_media_render(); return; }
    if ( 'content-recovery' === $page ) { brendy_content_recovery_render(); return; }
    if ( 'revisions' === $page ) { brendy_revisions_render(); return; }
    if ( 'settings' === $page ) { brendy_native_settings(); brendy_clock_settings_render(); brendy_media_settings_render(); brendy_rest_settings_render(); brendy_rpc_settings_render(); return; }
    if ( 'permalinks' === $page ) { brendy_permalink_render(); return; }
    if ( 'reading' === $page ) { brendy_reading_render(); brendy_display_render(); return; }
    if ( in_array( $page, array( 'themes', 'plugins' ), true ) ) { brendy_native_packages( $page ); return; }
    $type = array( 'pages' => 'page', 'posts' => 'post' )[$page];
    $number = isset( $_GET['pagenum'] ) && is_string( $_GET['pagenum'] ) ? min( 100000, max( 1, absint( $_GET['pagenum'] ) ) ) : 1;
    $search = isset( $_GET['s'] ) && is_string( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
    $query = new WP_Query( array( 'post_type' => $type, 'post_status' => array( 'publish', 'draft', 'pending', 'private', 'future' ), 'posts_per_page' => 25, 'paged' => $number, 's' => $search, 'orderby' => 'modified', 'order' => 'DESC' ) );
    $create = brendy_workspace_url( 'create', array( 'kind' => $type ) );
    ?><div class="b-actions"><a class="b-button" href="<?php echo esc_url( $create ); ?>">Novi sadržaj</a></div><section class="b-panel"><form class="b-actions" method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>"><input type="hidden" name="page" value="<?php echo esc_attr( 'brendy-' . $page ); ?>"><label class="b-field">Pretraži<input name="s" value="<?php echo esc_attr( $search ); ?>"></label><button class="b-button b-secondary" type="submit">Traži</button></form><div class="b-tablewrap"><table class="b-table"><thead><tr><th>Naslov</th><th>Stanje</th><th>Izmjena</th><th>Radnje</th></tr></thead><tbody><?php foreach ( $query->posts as $post ) { if ( ! current_user_can( 'edit_post', $post->ID ) ) { continue; } $state = get_post_status_object( $post->post_status ); ?><tr><td><?php echo esc_html( $post->post_title ?: '(Bez naslova)' ); ?></td><td><?php echo esc_html( $state ? $state->label : $post->post_status ); ?></td><td><?php echo esc_html( get_post_modified_time( 'd.m.Y. H:i', false, $post, true ) ); ?></td><td><a href="<?php echo esc_url( brendy_content_edit_url( $post ) ); ?>">Uredi</a><?php if ( 'page' === $type && brendy_inline_allowed( $post ) ) { ?> · <a href="<?php echo esc_url( brendy_workspace_url( 'revisions', array( 'id' => $post->ID ) ) ); ?>">Povijest</a><?php } ?><?php if ( 'publish' === $post->post_status ) { ?> · <a href="<?php echo esc_url( get_permalink( $post ) ); ?>">Otvori</a><?php } ?><?php if ( in_array( $type, array( 'page', 'post' ), true ) ) { ?> · <a href="<?php echo esc_url( brendy_workspace_url( 'content-recovery', array( 'id' => $post->ID ) ) ); ?>">Oporavak</a><?php } ?><?php if ( brendy_seo_public_post( $post ) ) { ?> · <a href="<?php echo esc_url( brendy_workspace_url( 'seo', array( 'id' => $post->ID ) ) ); ?>">SEO</a><?php } ?></td></tr><?php } if ( ! $query->posts ) { ?><tr><td colspan="4">Nema rezultata.</td></tr><?php } ?></tbody></table></div><div class="b-actions"><?php if ( $number > 1 ) { ?><a href="<?php echo esc_url( brendy_workspace_url( $page, array( 'pagenum' => $number - 1, 's' => $search ) ) ); ?>">Prethodno</a><?php } ?><span>Stranica <?php echo esc_html( $number ); ?> / <?php echo esc_html( max( 1, $query->max_num_pages ) ); ?></span><?php if ( $number < $query->max_num_pages ) { ?><a href="<?php echo esc_url( brendy_workspace_url( $page, array( 'pagenum' => $number + 1, 's' => $search ) ) ); ?>">Sljedeće</a><?php } ?></div></section><p><a href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . $type . '&brendy_advanced=1' ) ); ?>">Napredne skupne radnje</a></p><?php
}
add_action( 'admin_post_brendy_create_page', static function () {
    if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! current_user_can( 'manage_options' ) || ! current_user_can( 'publish_pages' ) || is_multisite() || 'brendy-starter' !== get_stylesheet() ) { wp_die( 'Pristup nije dopušten.', 'Brendy:CMS', array( 'response' => 403 ) ); }
    check_admin_referer( 'brendy_create_page' );
    // A cached legacy form must not create or publish an empty document.
    wp_safe_redirect( brendy_workspace_url( 'create', array( 'kind' => 'page' ) ) ); exit;
} );
function brendy_settings_revision() { return hash( 'sha256', serialize( array( get_option( 'blogname' ), get_option( 'blogdescription' ) ) ) ); }
function brendy_native_settings() {
    ?><section class="b-panel"><h2>Identitet web-stranice</h2><?php if ( isset( $_GET['saved'] ) && '1' === $_GET['saved'] ) { ?><p class="b-notice" role="status">Postavke su spremljene.</p><?php } ?><form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><input type="hidden" name="action" value="brendy_native_settings"><?php wp_nonce_field( 'brendy_native_settings' ); ?><input type="hidden" name="revision" value="<?php echo esc_attr( brendy_settings_revision() ); ?>"><label class="b-field">Naziv web-stranice<input name="name" maxlength="180" required value="<?php echo esc_attr( get_option( 'blogname' ) ); ?>"></label><label class="b-field">Opis web-stranice<input name="description" maxlength="240" value="<?php echo esc_attr( get_option( 'blogdescription' ) ); ?>"></label><button class="b-button" type="submit">Spremi postavke</button></form></section><section class="b-panel"><h2>Napredne postavke</h2><div class="b-actions"><a href="<?php echo esc_url( brendy_workspace_url( 'reading' ) ); ?>">Prikaz naslovnice</a><a href="<?php echo esc_url( brendy_workspace_url( 'permalinks' ) ); ?>">Struktura poveznica</a><a href="<?php echo esc_url( admin_url( 'options-general.php?brendy_advanced=1' ) ); ?>">Opće postavke</a></div></section><?php
}
add_action( 'admin_post_brendy_native_settings', static function () {
    if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! current_user_can( 'manage_options' ) ) { wp_die( 'Pristup nije dopušten.', 'Brendy:CMS', array( 'response' => 403 ) ); }
    check_admin_referer( 'brendy_native_settings' );
    if ( ! is_string( $_POST['name'] ?? null ) || ! is_string( $_POST['description'] ?? null ) || strlen( $_POST['name'] ) > 1000 || strlen( $_POST['description'] ) > 1500 ) { wp_die( 'Neispravni podaci.', 'Brendy:CMS' ); }
    $name = sanitize_text_field( wp_unslash( $_POST['name'] ) ); if ( '' === $name ) { wp_die( 'Unesite naziv.', 'Brendy:CMS' ); }
    if ( ! brendy_write_lock( 'site-settings' ) ) { wp_die( 'Postavke su zauzete.', 'Brendy:CMS', array( 'response' => 409 ) ); }
    brendy_fresh_option( 'blogname' ); brendy_fresh_option( 'blogdescription' );
    if ( ! is_string( $_POST['revision'] ?? null ) || ! hash_equals( brendy_settings_revision(), $_POST['revision'] ) ) { wp_die( 'Postavke su u međuvremenu izmijenjene.', 'Brendy:CMS', array( 'response' => 409 ) ); }
    $description = sanitize_text_field( wp_unslash( $_POST['description'] ) );
    update_option( 'blogname', $name ); update_option( 'blogdescription', $description );
    brendy_fresh_option( 'blogname' ); brendy_fresh_option( 'blogdescription' );
    if ( get_option( 'blogname' ) !== $name || get_option( 'blogdescription' ) !== $description ) { wp_die( 'Spremanje svih postavki nije potvrđeno. Provjerite trenutačno stanje.', 'Brendy:CMS', array( 'response' => 500 ) ); }
    wp_safe_redirect( brendy_workspace_url( 'settings', array( 'saved' => '1' ) ) ); exit;
} );

/** Route ordinary entry screens, never mutations or arbitrary plugin parameters. */
function brendy_native_entry_target( $screen, array $query, $clean = false ) {
    // Third-party themes/plugins can register columns, metaboxes and workflow controls.
    // Keep their original screens available from the compatibility workspace.
    if ( ! $clean && in_array( $screen, array( 'edit.php', 'edit-tags.php', 'users.php', 'user-new.php', 'upload.php', 'media-new.php', 'options-general.php', 'plugins.php', 'themes.php' ), true ) ) { return null; }
    $map = array( 'upload.php' => 'media', 'media-new.php' => 'media', 'plugins.php' => 'plugins', 'themes.php' => 'themes', 'options-general.php' => 'settings' );
    if ( 'edit-tags.php' === $screen && in_array( $query, array( array( 'taxonomy' => 'category' ), array( 'taxonomy' => 'category', 'post_type' => 'post' ), array( 'taxonomy' => 'post_tag' ), array( 'taxonomy' => 'post_tag', 'post_type' => 'post' ) ), true ) ) { return array( 'category' === $query['taxonomy'] ? 'categories' : 'tags', array() ); }
    // Only read-only searches and pagination; never discard unsupported filters or actions.
    if ( $clean && in_array( $screen, array( 'edit.php', 'edit-tags.php', 'users.php' ), true ) && ! array_diff( array_keys( $query ), array( 'post_type', 'taxonomy', 's', 'paged' ) ) && ( isset( $query['s'] ) || isset( $query['paged'] ) ) ) {
        $type = $query['post_type'] ?? 'post'; $taxonomy = $query['taxonomy'] ?? null;
        $page = null; $args = array();
        if ( 'edit.php' === $screen && null === $taxonomy && in_array( $type, array( 'post', 'page' ), true ) ) { $page = 'page' === $type ? 'pages' : 'posts'; }
        if ( 'edit-tags.php' === $screen && 'post' === $type && in_array( $taxonomy, array( 'category', 'post_tag' ), true ) ) { $page = 'category' === $taxonomy ? 'categories' : 'tags'; }
        if ( 'users.php' === $screen && ! array_key_exists( 'post_type', $query ) && ! array_key_exists( 'taxonomy', $query ) ) { $page = 'accounts'; }
        if ( null === $page ) { return null; }
        if ( array_key_exists( 's', $query ) ) { if ( ! is_string( $query['s'] ) || strlen( $query['s'] ) > 400 ) { return null; } $args['s'] = $query['s']; }
        if ( array_key_exists( 'paged', $query ) ) { if ( ! is_string( $query['paged'] ) || ! preg_match( '/^[1-9][0-9]{0,4}$/D', $query['paged'] ) ) { return null; } $args['pagenum'] = (int) $query['paged']; }
        return array( $page, $args );
    }
    // Existing standard taxonomy edit links open the native workspace.
    if ( 'term.php' === $screen && $clean && ! array_diff( array_keys( $query ), array( 'taxonomy', 'tag_ID', 'post_type' ) ) && in_array( $query['taxonomy'] ?? null, array( 'category', 'post_tag' ), true ) && is_string( $query['tag_ID'] ?? null ) && preg_match( '/^[1-9][0-9]{0,17}$/D', $query['tag_ID'] ) && (string) (int) $query['tag_ID'] === $query['tag_ID'] && 'post' === ( $query['post_type'] ?? 'post' ) ) {
        return array( 'category' === $query['taxonomy'] ? 'categories' : 'tags', array( 'id' => (int) $query['tag_ID'] ) );
    }
    if ( in_array( $screen, array( 'users.php', 'user-new.php' ), true ) && ! $query ) { return array( 'accounts', array() ); }
    if ( $clean && 'options-media.php' === $screen && ! $query ) { return array( 'settings', array() ); }
    if ( $clean && 'options-permalink.php' === $screen && ! $query ) { return array( 'permalinks', array() ); }
    if ( $clean && 'options-reading.php' === $screen && ! $query ) { return array( 'reading', array() ); }
    if ( ! $query && isset( $map[$screen] ) ) { return array( $map[$screen], array() ); }
    if ( 'edit.php' === $screen && ( ! $query || array( 'post_type' => 'page' ) === $query || array( 'post_type' => 'post' ) === $query ) ) { return array( ( $query['post_type'] ?? 'post' ) === 'page' ? 'pages' : 'posts', array() ); }
    // Only the clean starter uses the native draft creation flow by default.
    if ( $clean && 'post-new.php' === $screen && ( ! $query || array( 'post_type' => 'page' ) === $query || array( 'post_type' => 'post' ) === $query ) ) { return array( 'create', array( 'kind' => $query['post_type'] ?? 'post' ) ); }
    // Catalogue entry points use the ZIP manager. Retain the explicit host-credential upload adapters.
    if ( $clean && 'plugin-install.php' === $screen && array( 'tab' => 'upload' ) !== $query ) { return array( 'plugins', array() ); }
    if ( $clean && 'theme-install.php' === $screen && array( 'upload' => '' ) !== $query ) { return array( 'themes', array() ); }
    return null;
}
add_action( 'admin_init', static function () {
    if ( 'GET' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! current_user_can( 'manage_options' ) || is_network_admin() || is_user_admin() || wp_doing_ajax() ) { return; }
    global $pagenow;
    $clean = brendy_clean_public_theme();
    if ( $clean && 'post.php' === $pagenow ) {
        $id = brendy_native_edit_id( $_GET );
        if ( $id && current_user_can( 'edit_post', $id ) ) {
            $post = get_post( $id );
            if ( $post && 'attachment' === $post->post_type && in_array( $post->post_status, array( 'inherit', 'private' ), true ) && current_user_can( 'upload_files' ) ) { wp_safe_redirect( brendy_workspace_url( 'media', array( 'id' => $id ) ) ); exit; }
            if ( $post && ( brendy_inline_allowed( $post ) || brendy_studio_supported( $post ) ) ) { wp_safe_redirect( brendy_content_edit_url( $post ) ); exit; }
        }
    }
    $target = brendy_native_entry_target( $pagenow, $_GET, $clean );
    if ( null !== $target ) { if ( isset( $target[1]['s'] ) ) { $target[1]['s'] = wp_unslash( $target[1]['s'] ); } wp_safe_redirect( brendy_workspace_url( $target[0], $target[1] ) ); exit; }
}, 30 );

/** Only canonical GET edit requests qualify. Explicit advanced links never loop. */
function brendy_native_edit_id( array $query ) {
    if ( count( $query ) !== 2 || 'edit' !== ( $query['action'] ?? null ) || ! is_string( $query['post'] ?? null ) || ! preg_match( '/^[1-9][0-9]{0,17}$/D', $query['post'] ) ) { return 0; }
    $id = (int) $query['post'];
    return (string) $id === $query['post'] ? $id : 0;
}
function brendy_advanced_edit_url( $id ) {
    $url = get_edit_post_link( $id, 'raw' );
    return $url ? add_query_arg( 'brendy_advanced', '1', $url ) : '';
}
function brendy_content_edit_url( $post ) {
    if ( ! brendy_clean_public_theme() ) { return brendy_advanced_edit_url( $post->ID ); }
    if ( brendy_inline_allowed( $post ) ) { return brendy_inline_url( $post ); }
    if ( brendy_studio_supported( $post ) ) { return brendy_workspace_url( 'studio', array( 'id' => $post->ID ) ); }
    return brendy_advanced_edit_url( $post->ID );
}
/** Homepage settings: use existing core options; no migration or URL rewrite. */
function brendy_reading_snapshot() {
    return array( 'show_on_front' => (string) get_option( 'show_on_front' ), 'page_on_front' => (int) get_option( 'page_on_front' ), 'page_for_posts' => (int) get_option( 'page_for_posts' ) );
}
function brendy_reading_revision( array $state ) { return hash( 'sha256', serialize( $state ) ); }
function brendy_reading_page_allowed( $id ) {
    $post = $id > 0 ? get_post( $id ) : null;
    return $post instanceof WP_Post && 'page' === $post->post_type && 'publish' === $post->post_status && '' === $post->post_password;
}
function brendy_reading_validate( array $input, array $old ) {
    $mode = $input['mode'] ?? null;
    if ( ! in_array( $mode, array( 'posts', 'page' ), true ) ) { return null; }
    if ( 'posts' === $mode ) { return array_replace( $old, array( 'show_on_front' => 'posts' ) ); }
    $ids = array();
    foreach ( array( 'front', 'posts' ) as $key ) {
        $value = $input[$key] ?? null;
        if ( ! is_string( $value ) || ! preg_match( '/^(?:0|[1-9][0-9]{0,17})$/D', $value ) || (string) (int) $value !== $value ) { return null; }
        $ids[$key] = (int) $value;
    }
    if ( ! brendy_reading_page_allowed( $ids['front'] ) || ( $ids['posts'] && ( $ids['posts'] === $ids['front'] || ! brendy_reading_page_allowed( $ids['posts'] ) ) ) ) { return null; }
    return array( 'show_on_front' => 'page', 'page_on_front' => $ids['front'], 'page_for_posts' => $ids['posts'] );
}
function brendy_reading_render() {
    if ( ! current_user_can( 'manage_options' ) ) { return; }
    if ( is_multisite() ) { ?><p><a href="<?php echo esc_url( admin_url( 'options-reading.php?brendy_advanced=1' ) ); ?>">Postavke mrežne instalacije</a></p><?php return; }
    $state = brendy_reading_snapshot();
    $pages = get_posts( array( 'post_type' => 'page', 'post_status' => 'publish', 'numberposts' => 100, 'orderby' => 'title', 'order' => 'ASC', 'has_password' => false ) );
    $choices = array( 0 => 'Nije odabrano' );
    foreach ( $pages as $item ) { if ( brendy_reading_page_allowed( $item->ID ) ) { $choices[$item->ID] = $item->post_title ?: '(Bez naslova)'; } }
    foreach ( array( 'page_on_front', 'page_for_posts' ) as $key ) { $id = $state[$key]; if ( $id && ! isset( $choices[$id] ) ) { $item = get_post( $id ); $choices[$id] = brendy_reading_page_allowed( $id ) ? ( $item->post_title ?: '(Bez naslova)' ) : 'Trenutačni odabir nije dostupan (' . $id . ')'; } }
    ?><section class="b-panel"><h2>Što prikazati na naslovnici?</h2><?php if ( '1' === ( $_GET['saved'] ?? null ) ) { ?><p class="b-notice" role="status">Postavke su spremljene.</p><?php } ?><form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><input type="hidden" name="action" value="brendy_reading_save"><?php wp_nonce_field( 'brendy_reading_save' ); ?><input type="hidden" name="revision" value="<?php echo esc_attr( brendy_reading_revision( $state ) ); ?>"><label class="b-field">Prikaz<select name="mode"><option value="posts" <?php selected( $state['show_on_front'], 'posts' ); ?>>Najnovije objave</option><option value="page" <?php selected( $state['show_on_front'], 'page' ); ?>>Statična stranica</option></select></label><?php foreach ( array( 'front' => array( 'Naslovnica', 'page_on_front' ), 'posts' => array( 'Stranica objava (neobvezno)', 'page_for_posts' ) ) as $field => $data ) { ?><label class="b-field"><?php echo esc_html( $data[0] ); ?><select name="<?php echo esc_attr( $field ); ?>"><?php foreach ( $choices as $id => $label ) { ?><option value="<?php echo esc_attr( $id ); ?>" <?php selected( $state[$data[1]], $id ); ?>><?php echo esc_html( $label ); ?></option><?php } ?></select></label><?php } ?><p class="b-subtle">Prikazuje se do 100 objavljenih stranica i trenutačni odabiri. Odabiri stranica vrijede samo za statičnu naslovnicu. Ostale osnovne postavke prikaza nalaze se ispod.</p><div class="b-actions"><button class="b-button" type="submit">Spremi postavke</button><a class="b-button b-secondary" href="<?php echo esc_url( admin_url( 'options-reading.php?brendy_advanced=1' ) ); ?>">Napredne postavke</a></div></form></section><?php
}
add_action( 'admin_post_brendy_reading_save', static function () {
    if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! current_user_can( 'manage_options' ) || is_multisite() ) { wp_die( 'Pristup nije dopušten.', 'Brendy:CMS', array( 'response' => 403 ) ); }
    check_admin_referer( 'brendy_reading_save' );
    if ( ! brendy_write_lock( 'site-settings' ) ) { wp_die( 'Postavke su zauzete.', 'Brendy:CMS', array( 'response' => 409 ) ); }
    foreach ( array_keys( brendy_reading_snapshot() ) as $key ) { brendy_fresh_option( $key ); }
    $old = brendy_reading_snapshot();
    if ( ! is_string( $_POST['revision'] ?? null ) || ! hash_equals( brendy_reading_revision( $old ), $_POST['revision'] ) ) { wp_die( 'Postavke su u međuvremenu izmijenjene.', 'Brendy:CMS', array( 'response' => 409 ) ); }
    $next = brendy_reading_validate( $_POST, $old );
    if ( null === $next ) { wp_die( 'Odaberite različite, javno objavljene stranice.', 'Brendy:CMS', array( 'response' => 400 ) ); }
    // Set page references before enabling static mode; leave unrelated options unchanged.
    foreach ( array( 'page_on_front', 'page_for_posts', 'show_on_front' ) as $key ) {
        if ( $old[$key] !== $next[$key] ) { update_option( $key, $next[$key] ); }
        brendy_fresh_option( $key );
        if ( brendy_reading_snapshot()[$key] !== $next[$key] ) { wp_die( 'Spremanje nije potvrđeno. Provjerite trenutačne postavke prije ponovnog pokušaja.', 'Brendy:CMS', array( 'response' => 500 ) ); }
    }
    if ( brendy_reading_snapshot() !== $next ) { wp_die( 'Postavke se razlikuju od očekivanih.', 'Brendy:CMS', array( 'response' => 409 ) ); }
    wp_safe_redirect( brendy_workspace_url( 'reading', array( 'saved' => '1' ) ) ); exit;
} );

/** Native display settings; do not mutate unrelated site or URL configuration. */
function brendy_display_snapshot() {
    $state = array();
    foreach ( array( 'posts_per_page', 'posts_per_rss', 'rss_use_excerpt', 'blog_public' ) as $key ) { $state[$key] = (int) get_option( $key ); }
    return $state;
}
function brendy_display_validate( array $input ) {
    $state = array();
    foreach ( array( 'posts_per_page', 'posts_per_rss', 'rss_use_excerpt', 'blog_public' ) as $key ) {
        $value = $input[$key] ?? null;
        if ( ! is_string( $value ) || ! preg_match( '/^(?:0|[1-9][0-9]{0,2})$/D', $value ) ) { return null; }
        $n = (int) $value;
        if ( in_array( $key, array( 'posts_per_page', 'posts_per_rss' ), true ) ? ( $n < 1 || $n > 100 ) : ( $n > 1 ) ) { return null; }
        $state[$key] = $n;
    }
    return $state;
}
function brendy_display_render() {
    if ( ! current_user_can( 'manage_options' ) || is_multisite() ) { return; }
    $state = brendy_display_snapshot();
    ?><section class="b-panel"><h2>Prikaz sadržaja i indeksiranje</h2><?php if ( '1' === ( $_GET['display_saved'] ?? null ) ) { ?><p class="b-notice" role="status">Postavke prikaza su spremljene.</p><?php } ?><form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><input type="hidden" name="action" value="brendy_display_save"><?php wp_nonce_field( 'brendy_display_save' ); ?><input type="hidden" name="revision" value="<?php echo esc_attr( brendy_reading_revision( $state ) ); ?>"><?php foreach ( array( 'posts_per_page' => 'Broj objava po stranici', 'posts_per_rss' => 'Broj objava u RSS sažetku' ) as $key => $label ) { ?><label class="b-field"><?php echo esc_html( $label ); ?><input type="number" min="1" max="100" required name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $state[$key] ); ?>"></label><?php } ?><label class="b-field">Sadržaj RSS sažetka<select name="rss_use_excerpt"><option value="0" <?php selected( $state['rss_use_excerpt'], 0 ); ?>>Cijeli tekst</option><option value="1" <?php selected( $state['rss_use_excerpt'], 1 ); ?>>Sažetak</option></select></label><label class="b-field">Indeksiranje u tražilicama<select name="blog_public"><option value="1" <?php selected( $state['blog_public'], 1 ); ?>>Dopusti indeksiranje</option><option value="0" <?php selected( $state['blog_public'], 0 ); ?>>Zatraži da se sadržaj ne indeksira</option></select></label><p class="b-subtle">Zahtjev tražilicama nije zaštita privatnosti niti zabrana pristupa stranici. Ove postavke ne mijenjaju postojeće URL-ove.</p><button class="b-button" type="submit">Spremi prikaz</button></form></section><?php
}
add_action( 'admin_post_brendy_display_save', static function () {
    if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! current_user_can( 'manage_options' ) || is_multisite() ) { wp_die( 'Pristup nije dopušten.', 'Brendy:CMS', array( 'response' => 403 ) ); }
    check_admin_referer( 'brendy_display_save' );
    $next = brendy_display_validate( $_POST );
    if ( null === $next ) { wp_die( 'Neispravne postavke prikaza.', 'Brendy:CMS', array( 'response' => 400 ) ); }
    if ( ! brendy_write_lock( 'site-settings' ) ) { wp_die( 'Postavke su zauzete.', 'Brendy:CMS', array( 'response' => 409 ) ); }
    foreach ( array_keys( $next ) as $key ) { brendy_fresh_option( $key ); }
    $old = brendy_display_snapshot();
    if ( ! is_string( $_POST['revision'] ?? null ) || ! hash_equals( brendy_reading_revision( $old ), $_POST['revision'] ) ) { wp_die( 'Postavke su u međuvremenu izmijenjene.', 'Brendy:CMS', array( 'response' => 409 ) ); }
    foreach ( $next as $key => $value ) {
        if ( $old[$key] !== $value ) { update_option( $key, $value ); }
        brendy_fresh_option( $key );
        if ( (int) get_option( $key ) !== $value ) { wp_die( 'Spremanje nije potvrđeno. Provjerite trenutačno stanje.', 'Brendy:CMS', array( 'response' => 500 ) ); }
    }
    foreach ( array_keys( $next ) as $key ) { brendy_fresh_option( $key ); }
    if ( brendy_display_snapshot() !== $next ) { wp_die( 'Postavke se razlikuju od očekivanih.', 'Brendy:CMS', array( 'response' => 409 ) ); }
    wp_safe_redirect( brendy_workspace_url( 'reading', array( 'display_saved' => '1' ) ) ); exit;
} );

/** Native permalink settings. Existing custom patterns are never normalized or migrated. */
function brendy_permalink_presets() {
    return array( 'plain' => array( '', 'Jednostavna', '?p=123' ), 'name' => array( '/%postname%/', 'Naziv objave', 'primjer-objave/' ), 'month' => array( '/%year%/%monthnum%/%postname%/', 'Godina, mjesec i naziv', '2026/12/primjer-objave/' ), 'day' => array( '/%year%/%monthnum%/%day%/%postname%/', 'Datum i naziv', '2026/12/10/primjer-objave/' ), 'numeric' => array( '/archives/%post_id%', 'Broj objave', 'archives/123' ) );
}
function brendy_permalink_snapshot() {
    return array( 'permalink_structure' => (string) get_option( 'permalink_structure' ), 'category_base' => (string) get_option( 'category_base' ), 'tag_base' => (string) get_option( 'tag_base' ), 'home' => (string) get_option( 'home' ), 'siteurl' => (string) get_option( 'siteurl' ) );
}
function brendy_permalink_choice( array $input, array $old ) {
    $choice = $input['structure'] ?? null;
    if ( ! is_string( $choice ) ) { return null; }
    if ( 'keep' === $choice ) { return $old['permalink_structure']; }
    $presets = brendy_permalink_presets();
    if ( ! isset( $presets[$choice] ) ) { return null; }
    $next = $presets[$choice][0];
    if ( $next !== $old['permalink_structure'] && '1' !== ( $input['confirm'] ?? null ) ) { return null; }
    return $next;
}
function brendy_permalink_render() {
    if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Pristup nije dopušten.', 'Brendy:CMS', array( 'response' => 403 ) ); }
    ?><section class="b-panel"><h2>Trajne poveznice</h2><p class="b-subtle">Promjena strukture može promijeniti postojeće javne adrese, utjecati na indeksiranje i zahtijevati zasebna preusmjeravanja. Prije promjene napravite sigurnosnu kopiju i provjerite testnu instalaciju.</p><?php
    if ( ! brendy_clean_public_theme() ) { ?><p>Za instalacije s dodatnim temama, dodacima ili mrežnim postavkama koristite kompatibilni napredni prikaz.</p><a href="<?php echo esc_url( admin_url( 'options-permalink.php?brendy_advanced=1' ) ); ?>">Napredne postavke</a></section><?php return; }
    $state = brendy_permalink_snapshot();
    if ( '1' === ( $_GET['saved'] ?? null ) ) { ?><p class="b-notice" role="status">Postavka je spremljena. Provjerite javne poveznice na web-stranici.</p><?php }
    ?><p>Trenutačna struktura: <code><?php echo esc_html( $state['permalink_structure'] ?: '(Jednostavna)' ); ?></code></p><form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><input type="hidden" name="action" value="brendy_permalink_save"><?php wp_nonce_field( 'brendy_permalink_save' ); ?><input type="hidden" name="revision" value="<?php echo esc_attr( brendy_reading_revision( $state ) ); ?>"><label class="b-field">Struktura<select name="structure"><option value="keep" selected>Zadrži trenutačnu strukturu</option><?php foreach ( brendy_permalink_presets() as $key => $preset ) { ?><option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $preset[1] . ' — ' . $preset[2] ); ?></option><?php } ?></select></label><p><label><input type="checkbox" name="confirm" value="1"> Razumijem da promjena strukture može promijeniti postojeće URL-ove.</label></p><p class="b-subtle">Ne mijenjamo prefikse kategorija i oznaka ni konfiguracijske datoteke poslužitelja. Ne stvaraju se automatska preusmjeravanja.</p><div class="b-actions"><button class="b-button" type="submit">Spremi strukturu</button><a class="b-button b-secondary" href="<?php echo esc_url( admin_url( 'options-permalink.php?brendy_advanced=1' ) ); ?>">Prilagođena struktura</a></div></form></section><?php
}
add_action( 'admin_post_brendy_permalink_save', static function () {
    if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! current_user_can( 'manage_options' ) || ! brendy_clean_public_theme() ) { wp_die( 'Pristup nije dopušten.', 'Brendy:CMS', array( 'response' => 403 ) ); }
    check_admin_referer( 'brendy_permalink_save' );
    if ( ! brendy_write_lock( 'site-settings' ) ) { wp_die( 'Postavke su zauzete.', 'Brendy:CMS', array( 'response' => 409 ) ); }
    foreach ( array_keys( brendy_permalink_snapshot() ) as $key ) { brendy_fresh_option( $key ); }
    brendy_fresh_option( 'active_plugins' ); brendy_fresh_option( 'stylesheet' );
    if ( ! brendy_clean_public_theme() ) { wp_die( 'Konfiguracija se promijenila. Ponovno otvorite postavke.', 'Brendy:CMS', array( 'response' => 409 ) ); }
    $old = brendy_permalink_snapshot();
    if ( ! is_string( $_POST['revision'] ?? null ) || ! hash_equals( brendy_reading_revision( $old ), $_POST['revision'] ) ) { wp_die( 'Postavke su u međuvremenu izmijenjene.', 'Brendy:CMS', array( 'response' => 409 ) ); }
    $next = brendy_permalink_choice( $_POST, $old );
    if ( null === $next ) { wp_die( 'Odaberite valjanu strukturu i potvrdite promjenu URL-ova.', 'Brendy:CMS', array( 'response' => 400 ) ); }
    if ( $next !== $old['permalink_structure'] ) {
        global $wp_rewrite;
        $wp_rewrite->init();
        $wp_rewrite->set_permalink_structure( $next );
        brendy_fresh_option( 'permalink_structure' );
        if ( $next !== (string) get_option( 'permalink_structure' ) ) { wp_die( 'Spremanje strukture nije potvrđeno.', 'Brendy:CMS', array( 'response' => 500 ) ); }
        // Refresh database rules only, never overwrite host or Brendy access rules.
        flush_rewrite_rules( false );
        foreach ( array_keys( $old ) as $key ) { brendy_fresh_option( $key ); }
        brendy_fresh_option( 'rewrite_rules' );
        $expected = $old; $expected['permalink_structure'] = $next;
        $rules = get_option( 'rewrite_rules' );
        if ( brendy_permalink_snapshot() !== $expected || ( '' !== $next && ( ! is_array( $rules ) || ! $rules ) ) ) { wp_die( 'Postavka ili pravila nisu potvrđeni. Provjerite trenutačno stanje i javne URL-ove prije ponovnog pokušaja.', 'Brendy:CMS', array( 'response' => 500 ) ); }
    }
    wp_safe_redirect( brendy_workspace_url( 'permalinks', array( 'saved' => '1' ) ) ); exit;
} );


/** Native settings: explicit, bounded changes; retain existing custom values. */
function brendy_extra_settings_keys( $group ) {
    if ( 'media' === $group ) { return array( 'thumbnail_size_w', 'thumbnail_size_h', 'medium_size_w', 'medium_size_h', 'large_size_w', 'large_size_h', 'thumbnail_crop', 'uploads_use_yearmonth_folders' ); }
    if ( 'clock' === $group ) { return array( 'timezone_string', 'date_format', 'time_format', 'start_of_week' ); }
    if ( 'rest' === $group ) { return array( 'brendy_public_rest_api' ); }
    if ( 'rpc' === $group ) { return array( 'brendy_xmlrpc_enabled' ); }
    return array();
}
function brendy_extra_settings_snapshot( $group ) {
    $state = array();
    foreach ( brendy_extra_settings_keys( $group ) as $key ) { $state[$key] = (string) get_option( $key, in_array( $group, array( 'rest', 'rpc' ), true ) ? '0' : false ); }
    return $state;
}
function brendy_extra_settings_revision( $group, array $state ) {
    if ( 'clock' === $group && '' === $state['timezone_string'] ) { $state['gmt_offset'] = (string) get_option( 'gmt_offset' ); }
    return brendy_reading_revision( $state );
}
function brendy_extra_settings_validate( $group, array $input, array $old ) {
    $next = array();
    foreach ( brendy_extra_settings_keys( $group ) as $key ) {
        $raw = $input[$key] ?? null;
        if ( ! is_string( $raw ) || ! isset( $old[$key] ) ) { return null; }
        $value = wp_unslash( $raw );
        if ( in_array( $group, array( 'rest', 'rpc' ), true ) && ! in_array( $value, array( '0', '1' ), true ) ) { return null; }
        if ( $value === $old[$key] ) { $next[$key] = $value; continue; }
        if ( in_array( $group, array( 'rest', 'rpc' ), true ) ) { $next[$key] = $value; continue; }
        if ( 'media' === $group ) {
            if ( in_array( $key, array( 'thumbnail_crop', 'uploads_use_yearmonth_folders' ), true ) ) {
                if ( ! in_array( $value, array( '0', '1' ), true ) ) { return null; }
            } elseif ( ! preg_match( '/^(?:0|[1-9][0-9]{0,3})$/D', $value ) || (int) $value > 4096 ) { return null; }
        } elseif ( 'timezone_string' === $key ) {
            // Fixed offsets and legacy aliases remain untouched unless an IANA zone is explicitly chosen.
            if ( ! in_array( $value, timezone_identifiers_list( DateTimeZone::ALL ), true ) ) { return null; }
        } elseif ( 'start_of_week' === $key ) {
            if ( ! preg_match( '/^[0-6]$/D', $value ) ) { return null; }
        } elseif ( '' === $value || strlen( $value ) > 80 || preg_match( '/[\x00-\x1f\x7f<>&]/', $value ) ) { return null; }
        $next[$key] = $value;
    }
    return $next ?: null;
}
function brendy_extra_settings_form_start( $group, array $state ) {
    ?><form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><input type="hidden" name="action" value="brendy_extra_settings_save"><input type="hidden" name="group" value="<?php echo esc_attr( $group ); ?>"><?php wp_nonce_field( 'brendy_extra_settings_' . $group ); ?><input type="hidden" name="revision" value="<?php echo esc_attr( brendy_extra_settings_revision( $group, $state ) ); ?>"><?php
}
function brendy_extra_settings_select( $key, $label, $current, array $choices ) {
    if ( ! array_key_exists( $current, $choices ) ) { $choices = array( $current => 'Zadrži trenutačnu vrijednost (' . $current . ')' ) + $choices; }
    ?><label class="b-field"><?php echo esc_html( $label ); ?><select name="<?php echo esc_attr( $key ); ?>"><?php foreach ( $choices as $value => $text ) { ?><option value="<?php echo esc_attr( $value ); ?>" <?php selected( (string) $value, $current ); ?>><?php echo esc_html( $text ); ?></option><?php } ?></select></label><?php
}
function brendy_media_settings_render() {
    if ( ! current_user_can( 'manage_options' ) ) { return; }
    ?><section class="b-panel"><h2>Postavke medija</h2><?php
    if ( ! brendy_clean_public_theme() ) { ?><p>Postavke kompatibilnih tema i dodataka dostupne su u <a href="<?php echo esc_url( admin_url( 'options-media.php?brendy_advanced=1' ) ); ?>">naprednom prikazu</a>.</p></section><?php return; }
    $state = brendy_extra_settings_snapshot( 'media' );
    if ( 'media' === ( $_GET['extra_saved'] ?? null ) ) { ?><p class="b-notice" role="status">Postavke medija su spremljene.</p><?php }
    brendy_extra_settings_form_start( 'media', $state );
    foreach ( array( 'thumbnail' => 'Minijatura', 'medium' => 'Srednja slika', 'large' => 'Velika slika' ) as $size => $label ) {
        ?><fieldset><legend><?php echo esc_html( $label ); ?></legend><?php foreach ( array( 'w' => 'Širina (px)', 'h' => 'Visina (px)' ) as $axis => $axis_label ) { $key = $size . '_size_' . $axis; ?><label class="b-field"><?php echo esc_html( $axis_label ); ?><input type="number" min="0" max="<?php echo esc_attr( max( 4096, (int) $state[$key] ) ); ?>" step="1" required name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $state[$key] ); ?>"></label><?php } ?></fieldset><?php
    }
    brendy_extra_settings_select( 'thumbnail_crop', 'Obrezivanje minijature', $state['thumbnail_crop'], array( '0' => 'Zadrži omjer slike', '1' => 'Obreži na zadane dimenzije' ) );
    brendy_extra_settings_select( 'uploads_use_yearmonth_folders', 'Organizacija novih datoteka', $state['uploads_use_yearmonth_folders'], array( '0' => 'Bez mapa po godini i mjesecu', '1' => 'Mape po godini i mjesecu' ) );
    ?><p class="b-subtle">Nove dimenzije mogu biti 0–4096 px. Nula isključuje ograničenje pojedine dimenzije; obje nule isključuju tu veličinu. Postojeće datoteke i njihove putanje neće se mijenjati.</p><button class="b-button" type="submit">Spremi postavke medija</button></form></section><?php
}
function brendy_clock_settings_render() {
    if ( ! current_user_can( 'manage_options' ) ) { return; }
    ?><section class="b-panel"><h2>Datum, vrijeme i kalendar</h2><?php
    if ( ! brendy_clean_public_theme() ) { ?><p>Koristite <a href="<?php echo esc_url( admin_url( 'options-general.php?brendy_advanced=1' ) ); ?>">napredne opće postavke</a> za kompatibilne integracije.</p></section><?php return; }
    $state = brendy_extra_settings_snapshot( 'clock' );
    if ( 'clock' === ( $_GET['extra_saved'] ?? null ) ) { ?><p class="b-notice" role="status">Postavke datuma i vremena su spremljene.</p><?php }
    brendy_extra_settings_form_start( 'clock', $state );
    $zones = timezone_identifiers_list( DateTimeZone::ALL ); $choices = array_combine( $zones, $zones );
    if ( '' === $state['timezone_string'] ) { $choices = array( '' => 'Zadrži postojeći fiksni UTC pomak (' . (string) get_option( 'gmt_offset' ) . ')' ) + $choices; }
    brendy_extra_settings_select( 'timezone_string', 'Vremenska zona', $state['timezone_string'], $choices );
    foreach ( array( 'date_format' => 'Format datuma', 'time_format' => 'Format vremena' ) as $key => $label ) { ?><label class="b-field"><?php echo esc_html( $label ); ?><input name="<?php echo esc_attr( $key ); ?>" maxlength="<?php echo esc_attr( max( 80, strlen( $state[$key] ) ) ); ?>" required value="<?php echo esc_attr( $state[$key] ); ?>"></label><?php }
    brendy_extra_settings_select( 'start_of_week', 'Prvi dan tjedna', $state['start_of_week'], array( '0' => 'Nedjelja', '1' => 'Ponedjeljak', '2' => 'Utorak', '3' => 'Srijeda', '4' => 'Četvrtak', '5' => 'Petak', '6' => 'Subota' ) );
    ?><p class="b-subtle">Primjeri: d.m.Y. za datum, H:i za vrijeme. Promjena zone utječe na prikaz i buduće zakazane radnje. Za novi fiksni UTC pomak koristite napredne postavke.</p><button class="b-button" type="submit">Spremi datum i vrijeme</button></form></section><?php
}
function brendy_rest_settings_render() {
    if ( ! current_user_can( 'manage_options' ) ) { return; }
    ?><section class="b-panel"><h2>REST API i integracije</h2><?php
    if ( ! brendy_clean_public_theme() ) { ?><p>Aktivna tema ili dodatak koristi standardni način kompatibilnosti. Izvorne API provjere ovlasti ostaju aktivne.</p></section><?php return; }
    $state = brendy_extra_settings_snapshot( 'rest' );
    if ( 'rest' === ( $_GET['extra_saved'] ?? null ) ) { ?><p class="b-notice" role="status">Postavka API-ja je spremljena.</p><?php }
    brendy_extra_settings_form_start( 'rest', $state );
    brendy_extra_settings_select( 'brendy_public_rest_api', 'Javni REST pristup', $state['brendy_public_rest_api'], array( '0' => 'Ograničen javni pristup', '1' => 'Standardna API kompatibilnost' ) );
    ?><p class="b-subtle">Standardni način omogućuje javno dostupne API podatke prema pravilima jezgre, uključujući javne objave, komentare i autore. Privatni sadržaj i izmjene i dalje zahtijevaju odgovarajuće ovlasti. Prijavljeni korisnici zadržavaju API pristup prema svojim ovlastima u oba načina.</p><button class="b-button" type="submit">Spremi postavku API-ja</button></form></section><?php
}
function brendy_rpc_settings_render() {
    if ( ! current_user_can( 'manage_options' ) ) { return; }
    ?><section class="b-panel"><h2>Udaljeno objavljivanje (XML-RPC)</h2><?php
    if ( ! brendy_clean_public_theme() ) { ?><p>Postavkom upravljajte u čistom Brendy:CMS radnom prostoru. Trenutačna vrijednost ostaje nepromijenjena.</p></section><?php return; }
    $state = brendy_extra_settings_snapshot( 'rpc' );
    if ( 'rpc' === ( $_GET['extra_saved'] ?? null ) ) { ?><p class="b-notice" role="status">Postavka udaljenog pristupa je spremljena.</p><?php }
    brendy_extra_settings_form_start( 'rpc', $state );
    brendy_extra_settings_select( 'brendy_xmlrpc_enabled', 'Udaljeni pristup', $state['brendy_xmlrpc_enabled'], array( '0' => 'Isključen', '1' => 'Omogućen' ) );
    ?><p class="b-subtle">Uključite samo ako ga zahtijeva vaš klijent. Koristite HTTPS i namjenske aplikacijske lozinke. Pingback ostaje isključen; provjere autentifikacije i ovlasti provodi jezgra.</p><button class="b-button" type="submit">Spremi udaljeni pristup</button></form></section><?php
}
add_action( 'admin_post_brendy_extra_settings_save', static function () {
    if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! current_user_can( 'manage_options' ) || ! brendy_clean_public_theme() ) { wp_die( 'Pristup nije dopušten.', 'Brendy:CMS', array( 'response' => 403 ) ); }
    $group = $_POST['group'] ?? null;
    if ( ! is_string( $group ) || ! in_array( $group, array( 'clock', 'media', 'rest', 'rpc' ), true ) ) { wp_die( 'Neispravna skupina postavki.', 'Brendy:CMS', array( 'response' => 400 ) ); }
    check_admin_referer( 'brendy_extra_settings_' . $group );
    if ( ! brendy_write_lock( 'site-settings' ) ) { wp_die( 'Postavke su zauzete.', 'Brendy:CMS', array( 'response' => 409 ) ); }
    $keys = brendy_extra_settings_keys( $group );
    foreach ( $keys as $key ) { brendy_fresh_option( $key ); }
    if ( 'clock' === $group ) { brendy_fresh_option( 'gmt_offset' ); }
    $old = brendy_extra_settings_snapshot( $group );
    if ( ! is_string( $_POST['revision'] ?? null ) || ! hash_equals( brendy_extra_settings_revision( $group, $old ), $_POST['revision'] ) ) { wp_die( 'Postavke su u međuvremenu izmijenjene.', 'Brendy:CMS', array( 'response' => 409 ) ); }
    $next = brendy_extra_settings_validate( $group, $_POST, $old );
    if ( null === $next ) { wp_die( 'Neispravne vrijednosti postavki.', 'Brendy:CMS', array( 'response' => 400 ) ); }
    foreach ( $next as $key => $value ) {
        if ( $old[$key] !== $value ) { update_option( $key, $value ); }
        brendy_fresh_option( $key );
        if ( (string) get_option( $key, in_array( $group, array( 'rest', 'rpc' ), true ) ? '0' : false ) !== $value ) { wp_die( 'Spremanje nije potvrđeno. Provjerite trenutačno stanje.', 'Brendy:CMS', array( 'response' => 500 ) ); }
    }
    foreach ( $keys as $key ) { brendy_fresh_option( $key ); }
    if ( brendy_extra_settings_snapshot( $group ) !== $next ) { wp_die( 'Postavke se razlikuju od očekivanih.', 'Brendy:CMS', array( 'response' => 409 ) ); }
    wp_safe_redirect( brendy_workspace_url( 'settings', array( 'extra_saved' => $group ) ) ); exit;
} );


/** Native taxonomy workspaces; preserve relationships, descriptions and public slugs unless explicitly edited. */
function brendy_taxonomy_name( $page ) { return array( 'categories' => 'category', 'tags' => 'post_tag' )[$page] ?? ''; }
function brendy_management_error( $message, $status = 400 ) { wp_die( $message, 'Brendy:CMS', array( 'response' => $status ) ); }
function brendy_management_input( array $input, $key, $max ) {
    $raw = $input[$key] ?? null;
    if ( ! is_string( $raw ) || strlen( $raw ) > $max ) { brendy_management_error( 'Neispravni podaci obrasca.' ); }
    return wp_unslash( $raw );
}
function brendy_management_id( $raw ) {
    if ( ! is_string( $raw ) || ! preg_match( '/^(?:0|[1-9][0-9]{0,17})$/D', $raw ) || (string) (int) $raw !== $raw ) { brendy_management_error( 'Neispravan identifikator.' ); }
    return (int) $raw;
}
function brendy_taxonomy_allowed( $taxonomy ) {
    $object = $taxonomy ? get_taxonomy( $taxonomy ) : false;
    return $object && current_user_can( 'manage_options' ) && current_user_can( $object->cap->manage_terms ) && current_user_can( $object->cap->edit_terms );
}
function brendy_taxonomy_state( $term ) {
    return array( (int) $term->term_id, $term->taxonomy, $term->name, $term->slug, $term->description, (int) $term->parent );
}
function brendy_taxonomy_revision( $taxonomy, $term = null ) { return hash( 'sha256', serialize( array( $taxonomy, $term ? brendy_taxonomy_state( $term ) : null ) ) ); }
function brendy_taxonomy_render( $page ) {
    $taxonomy = brendy_taxonomy_name( $page );
    if ( ! brendy_taxonomy_allowed( $taxonomy ) ) { brendy_management_error( 'Pristup nije dopušten.', 403 ); }
    $id = brendy_management_id( $_GET['id'] ?? '0' );
    $term = $id ? get_term( $id, $taxonomy ) : null;
    if ( $id && ( ! $term || is_wp_error( $term ) || ! current_user_can( 'edit_term', $id ) ) ) { brendy_management_error( 'Zapis nije dostupan.', 404 ); }
    $search = sanitize_text_field( brendy_management_input( $_GET + array( 's' => '' ), 's', 400 ) );
    $number = max( 1, min( 100000, brendy_management_id( $_GET['pagenum'] ?? '1' ) ) );
    $args = array( 'taxonomy' => $taxonomy, 'hide_empty' => false, 'search' => $search );
    $terms = get_terms( $args + array( 'number' => 25, 'offset' => ( $number - 1 ) * 25, 'orderby' => 'name' ) );
    $count = wp_count_terms( $args );
    if ( is_wp_error( $terms ) || is_wp_error( $count ) ) { brendy_management_error( 'Dohvat zapisa nije uspio.', 500 ); }
    ?><section class="b-panel"><h2><?php echo $term ? 'Uredi zapis' : 'Novi zapis'; ?></h2><?php if ( '1' === ( $_GET['saved'] ?? '' ) ) { ?><p role="status" class="b-notice">Zapis je spremljen.</p><?php } ?><form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><input type="hidden" name="action" value="brendy_taxonomy_save"><input type="hidden" name="page_key" value="<?php echo esc_attr( $page ); ?>"><input type="hidden" name="id" value="<?php echo esc_attr( $id ); ?>"><input type="hidden" name="revision" value="<?php echo esc_attr( brendy_taxonomy_revision( $taxonomy, $term ) ); ?>"><?php wp_nonce_field( 'brendy_taxonomy_save_' . $taxonomy . '_' . $id ); ?><label class="b-field">Naziv<input name="name" required maxlength="200" value="<?php echo esc_attr( $term->name ?? '' ); ?>"></label><label class="b-field">Opis<textarea name="description" rows="4"><?php echo esc_textarea( $term->description ?? '' ); ?></textarea></label><?php if ( 'category' === $taxonomy ) { ?><label class="b-field">ID nadređene kategorije (0 = bez nadređene)<input name="parent" type="number" min="0" required value="<?php echo esc_attr( $term->parent ?? 0 ); ?>"></label><?php if ( $term ) { ?><label><input type="checkbox" name="confirm_parent" value="1"> Potvrđujem moguću promjenu javnih adresa ako mijenjam nadređenu kategoriju.</label><?php } ?><?php } ?><?php if ( $term ) { ?><label class="b-field">Oznaka poveznice<input name="slug" maxlength="200" value="<?php echo esc_attr( $term->slug ); ?>"></label><label><input type="checkbox" name="confirm_slug" value="1"> Potvrđujem promjenu javne poveznice ako mijenjam oznaku.</label><?php } ?><p>Bez potvrđene izmjene oznaka ostaje nepromijenjena. Promjena oznake ili nadređene kategorije može promijeniti javne adrese. Automatsko preusmjeravanje starih adresa nije uključeno.</p><div class="b-actions"><button class="b-button" type="submit">Spremi</button><a href="<?php echo esc_url( brendy_workspace_url( $page ) ); ?>">Novi zapis</a></div></form></section><section class="b-panel"><form method="get" class="b-actions" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>"><input type="hidden" name="page" value="<?php echo esc_attr( 'brendy-' . $page ); ?>"><label class="b-field">Pretraži<input name="s" value="<?php echo esc_attr( $search ); ?>"></label><button class="b-button b-secondary">Traži</button></form><div class="b-tablewrap"><table class="b-table"><thead><tr><th>ID</th><th>Naziv</th><th>Oznaka poveznice</th><th>Objave</th><th>Radnja</th></tr></thead><tbody><?php foreach ( $terms as $item ) { ?><tr><td><?php echo esc_html( $item->term_id ); ?></td><td><?php echo esc_html( $item->name ); ?></td><td><?php echo esc_html( $item->slug ); ?></td><td><?php echo esc_html( $item->count ); ?></td><td><?php if ( current_user_can( 'edit_term', $item->term_id ) ) { ?><a href="<?php echo esc_url( brendy_workspace_url( $page, array( 'id' => $item->term_id ) ) ); ?>">Uredi</a><?php } ?></td></tr><?php } if ( ! $terms ) { ?><tr><td colspan="5">Nema rezultata.</td></tr><?php } ?></tbody></table></div><div class="b-actions"><?php if ( $number > 1 ) { ?><a href="<?php echo esc_url( brendy_workspace_url( $page, array( 'pagenum' => $number - 1, 's' => $search ) ) ); ?>">Prethodno</a><?php } ?><?php if ( $number * 25 < (int) $count ) { ?><a href="<?php echo esc_url( brendy_workspace_url( $page, array( 'pagenum' => $number + 1, 's' => $search ) ) ); ?>">Sljedeće</a><?php } ?></div></section><p><a href="<?php echo esc_url( admin_url( 'edit-tags.php?taxonomy=' . $taxonomy . '&brendy_advanced=1' ) ); ?>">Napredne radnje</a></p><?php
}
add_action( 'admin_post_brendy_taxonomy_save', static function () {
    $page = brendy_management_input( $_POST, 'page_key', 30 ); $taxonomy = brendy_taxonomy_name( $page );
    if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! brendy_taxonomy_allowed( $taxonomy ) ) { brendy_management_error( 'Pristup nije dopušten.', 403 ); }
    $id = brendy_management_id( $_POST['id'] ?? null ); check_admin_referer( 'brendy_taxonomy_save_' . $taxonomy . '_' . $id );
    if ( ! brendy_write_lock( 'taxonomy-' . $taxonomy ) ) { brendy_management_error( 'Zapisi su zauzeti.', 409 ); }
    if ( $id ) { clean_term_cache( $id, $taxonomy ); }
    $term = $id ? get_term( $id, $taxonomy ) : null;
    if ( $id && ( ! $term || is_wp_error( $term ) || ! current_user_can( 'edit_term', $id ) ) ) { brendy_management_error( 'Zapis nije dostupan.', 404 ); }
    if ( ! hash_equals( brendy_taxonomy_revision( $taxonomy, $term ), brendy_management_input( $_POST, 'revision', 64 ) ) ) { brendy_management_error( 'Zapis je u međuvremenu izmijenjen.', 409 ); }
    $name = sanitize_text_field( brendy_management_input( $_POST, 'name', 800 ) );
    if ( '' === $name || strlen( $name ) > 800 || preg_match_all( '/./us', $name ) > 200 ) { brendy_management_error( 'Unesite valjan naziv.' ); }
    $raw = brendy_management_input( $_POST, 'description', 65536 );
    // Preserve unchanged legacy HTML; sanitize only intentional edits.
    $desc = $term && str_replace( array( "\r\n", "\r" ), "\n", $term->description ) === str_replace( array( "\r\n", "\r" ), "\n", $raw ) ? $term->description : wp_kses_post( $raw );
    $parent = 'category' === $taxonomy ? brendy_management_id( $_POST['parent'] ?? null ) : 0;
    if ( $term && (int) $term->parent !== $parent && '1' !== ( $_POST['confirm_parent'] ?? null ) ) { brendy_management_error( 'Potvrdite promjenu nadređene kategorije.' ); }
    if ( $parent ) {
        clean_term_cache( $parent, $taxonomy ); $ancestor = get_term( $parent, $taxonomy );
        if ( ! $ancestor || is_wp_error( $ancestor ) || $parent === $id || ( $id && in_array( $id, array_map( 'intval', get_ancestors( $parent, $taxonomy, 'taxonomy' ) ), true ) ) ) { brendy_management_error( 'Nadređena kategorija nije valjana.' ); }
    }
    $args = array( 'name' => $name, 'parent' => $parent );
    if ( ! $term || $desc !== $term->description ) { $args['description'] = $desc; }
    if ( $term ) {
        $slug = array_key_exists( 'slug', $_POST ) ? brendy_management_input( $_POST, 'slug', 200 ) : $term->slug;
        if ( $slug !== $term->slug ) {
            if ( '1' !== ( $_POST['confirm_slug'] ?? null ) || ! preg_match( '/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $slug ) ) { brendy_management_error( 'Potvrdite promjenu i unesite valjanu oznaku poveznice.' ); }
            // Avoid silent suffixing or changing a different term. Core still validates the write.
            if ( wp_unique_term_slug( $slug, $term ) !== $slug ) { brendy_management_error( 'Oznaka poveznice već postoji.', 409 ); }
        }
        $args['slug'] = $slug;
    }
    $result = $id ? wp_update_term( $id, $taxonomy, wp_slash( $args ) ) : wp_insert_term( wp_slash( $name ), $taxonomy, wp_slash( $args ) );
    if ( is_wp_error( $result ) || empty( $result['term_id'] ) ) { brendy_management_error( 'Spremanje zapisa nije uspjelo. Provjerite naziv i postojeće zapise.', 409 ); }
    $saved_id = (int) $result['term_id']; clean_term_cache( $saved_id, $taxonomy ); $saved = get_term( $saved_id, $taxonomy );
    if ( ! $saved || is_wp_error( $saved ) || $saved->name !== $name || $saved->description !== $desc || (int) $saved->parent !== $parent || ( $term && $saved->slug !== $args['slug'] ) ) { brendy_management_error( 'Spremanje nije potpuno potvrđeno. Provjerite trenutačno stanje.', 500 ); }
    wp_safe_redirect( brendy_workspace_url( $page, array( 'id' => $saved_id, 'saved' => '1' ) ) ); exit;
} );

/** Account administration: no user deletion, no custom-role overwrites, no self-demotion. */
function brendy_accounts_allowed() { return ! is_multisite() && current_user_can( 'manage_options' ) && current_user_can( 'list_users' ); }
function brendy_account_creation_allowed() {
    if ( ! brendy_accounts_allowed() || ! current_user_can( 'create_users' ) || ! current_user_can( 'promote_users' ) ) { return false; }
    $roles = get_editable_roles();
    return ! empty( $roles['administrator']['capabilities']['manage_options'] );
}
function brendy_account_revision( $user ) { return hash( 'sha256', serialize( array( (int) $user->ID, $user->user_login, $user->user_email, $user->roles, $user->caps ) ) ); }
function brendy_account_role_target( $user ) {
    if ( ! brendy_accounts_allowed() || ! current_user_can( 'promote_users' ) || ! current_user_can( 'edit_user', $user->ID ) || ! current_user_can( 'promote_user', $user->ID ) || (int) $user->ID === get_current_user_id() ) { return ''; }
    $roles = get_editable_roles();
    foreach ( array( 'administrator' => 'subscriber', 'subscriber' => 'administrator' ) as $from => $to ) {
        if ( array_values( $user->roles ) === array( $from ) && $user->caps === array( $from => true ) && isset( $roles[$from], $roles[$to] ) && ( 'administrator' !== $to || ! empty( $roles[$to]['capabilities']['manage_options'] ) ) && ( 'subscriber' !== $to || empty( $roles[$to]['capabilities']['manage_options'] ) ) ) { return $to; }
    }
    return '';
}
function brendy_accounts_render() {
    if ( ! brendy_accounts_allowed() ) { ?><p>Ovaj radni prostor podržava samo pojedinačne instalacije i ovlaštene administratore.</p><p><a href="<?php echo esc_url( admin_url( 'users.php?brendy_advanced=1' ) ); ?>">Kompatibilno upravljanje računima</a></p><?php return; }
    $number = max( 1, min( 100000, brendy_management_id( $_GET['pagenum'] ?? '1' ) ) );
    $search = sanitize_text_field( brendy_management_input( $_GET + array( 's' => '' ), 's', 400 ) );
    if ( brendy_account_creation_allowed() ) { brendy_account_create_render(); }
    $query = new WP_User_Query( array( 'number' => 25, 'paged' => $number, 'search' => $search === '' ? '' : '*' . $search . '*', 'orderby' => 'login', 'count_total' => true ) );
    ?><section class="b-panel"><h2>Korisnički računi i pristup</h2><?php if ( '1' === ( $_GET['sessions_revoked'] ?? '' ) ) { ?><p role="status" class="b-notice">Zatečene prijavne sesije su opozvane. Račun, sadržaj i aplikacijske lozinke nisu izmijenjeni.</p><?php } ?><p>Administratorske ovlasti mogu se dodijeliti ili ukinuti. Ostale uloge zadržavaju standardnu prijavu i dopuštene radnje. Promjena uloge ne briše račun ni njegov sadržaj. <a href="<?php echo esc_url( admin_url( 'users.php?brendy_advanced=1' ) ); ?>">Sve uloge i računi</a></p><?php if ( '1' === ( $_GET['saved'] ?? '' ) ) { ?><p role="status" class="b-notice">Pristup je promijenjen.</p><?php } ?><form method="get" class="b-actions" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>"><input type="hidden" name="page" value="brendy-accounts"><label class="b-field">Pretraži<input name="s" value="<?php echo esc_attr( $search ); ?>"></label><button class="b-button b-secondary">Traži</button></form><div class="b-tablewrap"><table class="b-table"><thead><tr><th>Račun</th><th>Pristup</th><th>Radnja</th></tr></thead><tbody><?php foreach ( $query->get_results() as $user ) { $target = brendy_account_role_target( $user ); ?><tr><td><?php echo esc_html( $user->user_login ); ?></td><td><?php echo brendy_account_allowed( $user->ID ) ? 'Administratorski' : 'Bez administratorskog pristupa'; ?></td><td><?php if ( $target ) { ?><form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><input type="hidden" name="action" value="brendy_account_role"><input type="hidden" name="id" value="<?php echo esc_attr( $user->ID ); ?>"><input type="hidden" name="target" value="<?php echo esc_attr( $target ); ?>"><input type="hidden" name="revision" value="<?php echo esc_attr( brendy_account_revision( $user ) ); ?>"><?php wp_nonce_field( 'brendy_account_role_' . $user->ID ); ?><label><input type="checkbox" name="confirm" value="1" required> Potvrđujem promjenu</label><button class="b-button b-secondary" type="submit"><?php echo 'administrator' === $target ? 'Dodijeli administratorski pristup' : 'Ukini administratorski pristup'; ?></button></form><?php } else { ?>Zaštićen ili prilagođen račun<?php } ?><?php if ( brendy_account_sessions_allowed( $user ) ) { brendy_account_sessions_render( $user ); } ?></td></tr><?php } if ( ! $query->get_results() ) { ?><tr><td colspan="3">Nema rezultata.</td></tr><?php } ?></tbody></table></div><div class="b-actions"><?php if ( $number > 1 ) { ?><a href="<?php echo esc_url( brendy_workspace_url( 'accounts', array( 'pagenum' => $number - 1, 's' => $search ) ) ); ?>">Prethodno</a><?php } if ( $number * 25 < $query->get_total() ) { ?><a href="<?php echo esc_url( brendy_workspace_url( 'accounts', array( 'pagenum' => $number + 1, 's' => $search ) ) ); ?>">Sljedeće</a><?php } ?></div></section><p><a href="<?php echo esc_url( admin_url( 'users.php?brendy_advanced=1' ) ); ?>">Napredno upravljanje postojećim računima</a><?php if ( current_user_can( 'create_users' ) ) { ?> · <a href="<?php echo esc_url( admin_url( 'user-new.php?brendy_advanced=1' ) ); ?>">Napredna izrada računa</a><?php } ?></p><?php
}
add_action( 'admin_post_brendy_account_role', static function () {
    if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! brendy_accounts_allowed() || ! current_user_can( 'promote_users' ) ) { brendy_management_error( 'Pristup nije dopušten.', 403 ); }
    $id = brendy_management_id( $_POST['id'] ?? null ); check_admin_referer( 'brendy_account_role_' . $id );
    if ( '1' !== ( $_POST['confirm'] ?? null ) ) { brendy_management_error( 'Potvrdite promjenu pristupa.' ); }
    if ( ! brendy_write_lock( 'account-roles' ) ) { brendy_management_error( 'Računi su zauzeti.', 409 ); }
    if ( ! $id ) { brendy_management_error( 'Račun nije dostupan.', 404 ); }
    clean_user_cache( $id ); $user = get_userdata( $id );
    if ( ! $user ) { brendy_management_error( 'Račun nije dostupan.', 404 ); }
    if ( ! hash_equals( brendy_account_revision( $user ), brendy_management_input( $_POST, 'revision', 64 ) ) ) { brendy_management_error( 'Račun je u međuvremenu izmijenjen.', 409 ); }
    $target = brendy_account_role_target( $user );
    if ( ! $target || $target !== ( $_POST['target'] ?? null ) ) { brendy_management_error( 'Promjena pristupa nije dopuštena.', 403 ); }
    // Existing credentials must not become newly privileged by promotion.
    if ( 'administrator' === $target && WP_Application_Passwords::get_user_application_passwords( $id ) ) { brendy_management_error( 'Prije dodjele pristupa opozovite postojeće aplikacijske lozinke u naprednim postavkama računa.', 409 ); }
    WP_Session_Tokens::get_instance( $id )->destroy_all();
    $user->set_role( $target ); clean_user_cache( $id ); $saved = get_userdata( $id );
    if ( ! $saved || array_values( $saved->roles ) !== array( $target ) || brendy_account_allowed( $id ) !== ( 'administrator' === $target ) ) { brendy_management_error( 'Promjena pristupa nije potvrđena. Provjerite račun.', 500 ); }
    WP_Session_Tokens::get_instance( $id )->destroy_all();
    wp_safe_redirect( brendy_workspace_url( 'accounts', array( 'saved' => '1' ) ) ); exit;
} );


function brendy_account_create_render() {
    ?><section class="b-panel"><h2>Novi administratorski račun</h2><?php if ( '1' === ( $_GET['created'] ?? '' ) ) { ?><p class="b-notice" role="status">Račun je izrađen. Vlasnik računa mora zatražiti postavljanje lozinke putem obnove lozinke na zaslonu prijave.</p><?php } ?><p>Račun dobiva nasumičnu lozinku koja se ne prikazuje niti šalje. Vlasnik mora imati pristup unesenoj e-adresi kako bi postavio vlastitu lozinku.</p><form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><input type="hidden" name="action" value="brendy_account_create"><?php wp_nonce_field( 'brendy_account_create' ); ?><label class="b-field">Korisničko ime<input name="login" required maxlength="60" autocomplete="off" pattern="[A-Za-z0-9._\-]+"></label><label class="b-field">E-adresa<input name="email" type="email" required maxlength="100" autocomplete="off"></label><label><input type="checkbox" name="confirm" value="1" required> Potvrđujem izradu računa s administratorskim ovlastima.</label><div class="b-actions"><button class="b-button" type="submit">Izradi račun</button></div></form></section><?php
}
add_action( 'admin_post_brendy_account_create', static function () {
    if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! brendy_account_creation_allowed() ) { brendy_management_error( 'Pristup nije dopušten.', 403 ); }
    check_admin_referer( 'brendy_account_create' );
    if ( '1' !== ( $_POST['confirm'] ?? null ) ) { brendy_management_error( 'Potvrdite dodjelu administratorskih ovlasti.' ); }
    $login = brendy_management_input( $_POST, 'login', 60 ); $email = brendy_management_input( $_POST, 'email', 100 );
    if ( ! preg_match( '/^[A-Za-z0-9._-]{1,60}$/D', $login ) || ! validate_username( $login ) || ! is_email( $email ) || sanitize_email( $email ) !== $email ) { brendy_management_error( 'Unesite valjano korisničko ime i e-adresu.' ); }
    if ( ! brendy_write_lock( 'account-roles' ) ) { brendy_management_error( 'Računi su zauzeti.', 409 ); }
    if ( username_exists( $login ) || email_exists( $email ) ) { brendy_management_error( 'Korisničko ime ili e-adresa već postoje.', 409 ); }
    $id = wp_insert_user( array( 'user_login' => $login, 'user_email' => $email, 'user_pass' => wp_generate_password( 64, true, true ), 'role' => 'administrator' ) );
    if ( is_wp_error( $id ) || ! $id ) { brendy_management_error( 'Izrada računa nije uspjela.', 409 ); }
    clean_user_cache( $id ); $saved = get_userdata( $id );
    if ( ! $saved || $saved->user_login !== $login || $saved->user_email !== $email || array_values( $saved->roles ) !== array( 'administrator' ) || ! brendy_account_allowed( $id ) ) { brendy_management_error( 'Izrada nije potpuno potvrđena. Provjerite postojeće račune prije ponavljanja.', 500 ); }
    wp_safe_redirect( brendy_workspace_url( 'accounts', array( 'created' => '1' ) ) ); exit;
} );

/** End existing interactive sessions without changing roles, passwords or content. */
function brendy_account_sessions_allowed( $user ) {
    return $user && brendy_accounts_allowed() && (int) $user->ID !== get_current_user_id() && current_user_can( 'edit_user', $user->ID ) && current_user_can( 'promote_users' ) && current_user_can( 'promote_user', $user->ID );
}
function brendy_account_sessions_render( $user ) {
    ?><form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><input type="hidden" name="action" value="brendy_account_sessions"><input type="hidden" name="id" value="<?php echo esc_attr( $user->ID ); ?>"><input type="hidden" name="revision" value="<?php echo esc_attr( brendy_account_revision( $user ) ); ?>"><?php wp_nonce_field( 'brendy_account_sessions_' . $user->ID ); ?><label><input type="checkbox" name="confirm" value="1" required> Potvrđujem odjavu postojećih sesija</label><button class="b-button b-secondary" type="submit">Odjavi sesije</button></form><?php
}
add_action( 'admin_post_brendy_account_sessions', static function () {
    if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! brendy_accounts_allowed() ) { brendy_management_error( 'Pristup nije dopušten.', 403 ); }
    $id = brendy_management_id( $_POST['id'] ?? null ); check_admin_referer( 'brendy_account_sessions_' . $id );
    if ( '1' !== ( $_POST['confirm'] ?? null ) ) { brendy_management_error( 'Potvrdite odjavu sesija.' ); }
    if ( ! brendy_write_lock( 'account-roles' ) ) { brendy_management_error( 'Računi su zauzeti.', 409 ); }
    if ( ! $id ) { brendy_management_error( 'Račun nije dostupan.', 404 ); }
    clean_user_cache( $id ); $user = get_userdata( $id );
    if ( ! brendy_account_sessions_allowed( $user ) ) { brendy_management_error( 'Pristup računu nije dopušten.', 403 ); }
    if ( ! hash_equals( brendy_account_revision( $user ), brendy_management_input( $_POST, 'revision', 64 ) ) ) { brendy_management_error( 'Račun je u međuvremenu izmijenjen.', 409 ); }
    $manager = WP_Session_Tokens::get_instance( $id ); $manager->destroy_all();
    clean_user_cache( $id );
    if ( WP_Session_Tokens::get_instance( $id )->get_all() ) { brendy_management_error( 'Odjava svih sesija nije potvrđena. Provjerite stanje računa.', 409 ); }
    wp_safe_redirect( brendy_workspace_url( 'accounts', array( 'sessions_revoked' => '1' ) ) ); exit;
} );
