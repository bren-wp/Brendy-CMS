<?php
/** Native media library and safe attachment references. Brendigo, GPL-2.0-or-later. */
if ( ! defined( 'ABSPATH' ) ) { exit; }
function brendy_media_public_image( $id ) { return brendy_media_public( $id, 'image' ); }
function brendy_media_types( $kind ) { return array( 'image' => array( 'image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/avif' ), 'video' => array( 'video/mp4', 'video/webm' ), 'audio' => array( 'audio/mpeg', 'audio/ogg', 'audio/wav', 'audio/x-wav', 'audio/mp4' ) )[$kind] ?? array(); }
function brendy_media_public( $id, $kind ) {
    $post = get_post( $id );
    if ( ! $post || 'attachment' !== $post->post_type || 'inherit' !== $post->post_status || ! in_array( $post->post_mime_type, brendy_media_types( $kind ), true ) || '' !== $post->post_password ) { return ''; }
    if ( $post->post_parent ) {
        $parent = get_post( $post->post_parent );
        if ( ! $parent || 'publish' !== $parent->post_status || '' !== $parent->post_password || ! is_post_type_viewable( $parent->post_type ) ) { return ''; }
    }
    $url = wp_get_attachment_url( $id );
    if ( ! is_string( $url ) || ! preg_match( '#^https?://#i', $url ) ) { return ''; }
    $parts = wp_parse_url( $url ); $home = wp_parse_url( home_url( '/' ) );
    if ( ! is_array( $parts ) || empty( $parts['host'] ) || strcasecmp( $parts['host'], $home['host'] ?? '' ) || ( $parts['port'] ?? null ) !== ( $home['port'] ?? null ) || isset( $parts['user'] ) || isset( $parts['pass'] ) || ( $parts['scheme'] ?? '' ) !== ( $home['scheme'] ?? '' ) ) { return ''; }
    return brendy_route_url( $url );
}
function brendy_media_entry( $post, $kind = 'image' ) {
    $url = brendy_media_public( $post->ID, $kind );
    return $url ? array( 'id' => (int) $post->ID, 'label' => $post->post_title ?: 'Medij ' . $post->ID, 'kind' => $kind, 'url' => $url, 'alt' => wp_html_excerpt( sanitize_text_field( (string) get_post_meta( $post->ID, '_wp_attachment_image_alt', true ) ), 250, '' ) ) : null;
}
function brendy_media_search( $search, $page, $kind = 'image' ) {
    if ( ! brendy_media_types( $kind ) ) { return array( 'items' => array(), 'page' => 1, 'pages' => 1 ); }
    $query = new WP_Query( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_mime_type' => brendy_media_types( $kind ), 'posts_per_page' => 24, 'paged' => $page, 's' => $search, 'orderby' => 'ID', 'order' => 'DESC' ) );
    $items = array(); foreach ( $query->posts as $post ) { if ( ! current_user_can( 'edit_post', $post->ID ) ) { continue; } $entry = brendy_media_entry( $post, $kind ); if ( $entry ) { $items[] = $entry; } }
    return array( 'items' => $items, 'page' => $page, 'pages' => max( 1, (int) $query->max_num_pages ) );
}
function brendy_media_catalog( $model ) {
    $items = array(); foreach ( $model['sections'] ?? array() as $section ) { foreach ( $section['items'] as $item ) { if ( ! in_array( $item['type'], array( 'image', 'video', 'audio' ), true ) || isset( $items[$item['media']] ) ) { continue; } $post = get_post( $item['media'] ); if ( $post && current_user_can( 'edit_post', $post->ID ) ) { $entry = brendy_media_entry( $post, $item['type'] ); if ( $entry ) { $items[$item['media']] = $entry; } } } }
    return array_values( $items );
}
function brendy_media_render() {
    if ( ! current_user_can( 'upload_files' ) ) { echo '<p>Nemate dopuštenje za medije.</p>'; return; }
    $page = is_string( $_GET['pagenum'] ?? null ) ? max( 1, min( 10000, absint( $_GET['pagenum'] ) ) ) : 1;
    $search = is_string( $_GET['s'] ?? null ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
    $args = array( 'post_type' => 'attachment', 'post_status' => array( 'inherit', 'private' ), 'posts_per_page' => 24, 'paged' => $page, 's' => $search, 'orderby' => 'ID', 'order' => 'DESC' );
    $focused = isset( $_GET['id'] );
    if ( $focused ) {
        $id = brendy_native_edit_id( array( 'post' => $_GET['id'], 'action' => 'edit' ) );
        $selected = $id ? get_post( $id ) : null;
        if ( ! $selected || 'attachment' !== $selected->post_type || ! in_array( $selected->post_status, array( 'inherit', 'private' ), true ) || ! current_user_can( 'edit_post', $id ) ) { echo '<p role="alert">Medij nije dostupan.</p>'; return; }
        $args['p'] = $id; $args['paged'] = $page = 1; $args['s'] = $search = '';
        echo '<p><a href="' . esc_url( brendy_workspace_url( 'media' ) ) . '">Povratak na sve medije</a> · <a href="' . esc_url( brendy_advanced_edit_url( $id ) ) . '">Napredno uređivanje</a></p>';
    }
    $q = new WP_Query( $args );
    $states = array( 'uploaded' => 'Medij je učitan.', 'saved' => 'Podaci su spremljeni.', 'error' => 'Radnja nije uspjela. Provjerite datoteku, dopuštenja i ograničenja hostinga.' );
    $state = is_string( $_GET['state'] ?? null ) ? $_GET['state'] : '';
    if ( isset( $states[$state] ) ) { echo '<p class="b-notice" role="status">' . esc_html( $states[$state] ) . '</p>'; }
    ?><section class="b-panel"><h2>Učitaj medij</h2><form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><input type="hidden" name="action" value="brendy_media_upload"><?php wp_nonce_field( 'brendy_media_upload' ); ?><label class="b-field">Slika, MP4, WebM, MP3, OGG, WAV ili M4A (najviše 20 MiB)<input type="file" name="image" accept="image/jpeg,image/png,image/gif,image/webp,image/avif,video/mp4,video/webm,audio/mpeg,audio/ogg,audio/wav,audio/mp4,.m4a" required data-media-file></label><div data-image-tools hidden><img data-image-preview alt="Pregled slike" style="max-width:100%;max-height:300px"><div class="b-actions"><button type="button" class="b-button b-secondary" data-image-rotate>Zakreni 90°</button><button type="button" class="b-button b-secondary" data-image-flip>Zrcali</button><button type="button" class="b-button b-secondary" data-image-crop>Kvadratni izrez</button><button type="button" class="b-button b-secondary" data-image-flip-vertical>Zrcali okomito</button><button type="button" class="b-button b-secondary" data-image-half>Smanji na 50 %</button><button type="button" class="b-button b-secondary" data-image-undo disabled>Poništi korak</button><button type="button" class="b-button b-secondary" data-image-redo disabled>Ponovi korak</button><button type="button" class="b-button b-secondary" data-image-reset>Vrati izvorni odabir</button></div><p data-image-status role="status"></p></div><button class="b-button" type="submit">Učitaj medij</button></form></section><section class="b-panel b-media-library" aria-labelledby="brendy-media-library-title"><h2 id="brendy-media-library-title" class="b-media-heading"><?php echo brendy_icon( 'media' ); ?> Medijska zbirka</h2><form class="b-actions" method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>"><input type="hidden" name="page" value="brendy-media"><label class="b-field">Pretraži<input name="s" value="<?php echo esc_attr( $search ); ?>"></label><button class="b-button b-secondary">Traži</button></form><div class="b-media-grid"><?php foreach ( $q->posts as $post ) { if ( ! current_user_can( 'edit_post', $post->ID ) ) { continue; } $url = brendy_media_public_image( $post->ID ); ?><article class="b-media-card"><?php if ( $url ) { ?><img src="<?php echo esc_url( $url ); ?>" alt="" loading="lazy"><?php if ( in_array( $post->post_mime_type, array( 'image/jpeg', 'image/png', 'image/webp' ), true ) ) { ?><button type="button" class="b-button b-secondary" data-image-source="<?php echo esc_url( $url ); ?>">Uredi kao novu kopiju</button><?php } ?><?php } else { ?><p><?php echo esc_html( $post->post_mime_type ); ?> · Pregled nije dostupan</p><?php } ?><form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><input type="hidden" name="action" value="brendy_media_save"><input type="hidden" name="id" value="<?php echo esc_attr( $post->ID ); ?>"><input type="hidden" name="revision" value="<?php echo esc_attr( brendy_media_revision( $post ) ); ?>"><?php wp_nonce_field( 'brendy_media_save_' . $post->ID ); ?><label class="b-field">Naziv<input name="title" maxlength="180" value="<?php echo esc_attr( $post->post_title ); ?>"></label><label class="b-field">Opis slike (alternativni tekst)<input name="alt" maxlength="500" value="<?php echo esc_attr( get_post_meta( $post->ID, '_wp_attachment_image_alt', true ) ); ?>"></label><label class="b-field">Natpis<textarea name="caption" maxlength="2000" rows="2"><?php echo esc_textarea( $post->post_excerpt ); ?></textarea></label><label class="b-field">Opis medija<textarea name="description" maxlength="10000" rows="3"><?php echo esc_textarea( $post->post_content ); ?></textarea></label><button class="b-button b-secondary" type="submit">Spremi</button></form></article><?php } ?></div><?php if ( ! $q->posts ) { echo '<p>Nema rezultata.</p>'; } ?><div class="b-actions"><?php if ( $page > 1 ) { ?><a href="<?php echo esc_url( brendy_workspace_url( 'media', array( 'pagenum' => $page - 1, 's' => $search ) ) ); ?>">Prethodno</a><?php } ?><span><?php echo esc_html( $page . ' / ' . max( 1, $q->max_num_pages ) ); ?></span><?php if ( $page < $q->max_num_pages ) { ?><a href="<?php echo esc_url( brendy_workspace_url( 'media', array( 'pagenum' => $page + 1, 's' => $search ) ) ); ?>">Sljedeće</a><?php } ?></div><p>Postojeće datoteke nisu automatski brisane. <a href="<?php echo esc_url( admin_url( 'upload.php?brendy_advanced=1' ) ); ?>">Napredno upravljanje medijima</a></p></section><?php
}
function brendy_media_revision( $post ) { return hash( 'sha256', serialize( array( brendy_page_revision( $post ), get_post_meta( $post->ID, '_wp_attachment_image_alt', true ), $post->post_excerpt ) ) ); }
function brendy_media_redirect( $state ) { wp_safe_redirect( brendy_workspace_url( 'media', array( 'state' => $state ) ) ); exit; }
add_action( 'admin_post_brendy_media_upload', static function () {
    if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! current_user_can( 'manage_options' ) || ! current_user_can( 'upload_files' ) ) { wp_die( 'Pristup nije dopušten.', 'Brendy:CMS', array( 'response' => 403 ) ); }
    check_admin_referer( 'brendy_media_upload' );
    $file = $_FILES['image'] ?? null;
    if ( ! is_array( $file ) || ! is_string( $file['tmp_name'] ?? null ) || ! is_string( $file['name'] ?? null ) || UPLOAD_ERR_OK !== ( $file['error'] ?? null ) || ! is_uploaded_file( $file['tmp_name'] ) || filesize( $file['tmp_name'] ) > min( 20 * 1024 * 1024, wp_max_upload_size() ) ) { brendy_media_redirect( 'error' ); }
    require_once ABSPATH . 'wp-admin/includes/file.php'; require_once ABSPATH . 'wp-admin/includes/media.php'; require_once ABSPATH . 'wp-admin/includes/image.php';
    $mimes = array( 'jpg|jpeg|jpe' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp', 'avif' => 'image/avif' );
    $mimes += array( 'mp4' => 'video/mp4', 'webm' => 'video/webm', 'mp3' => 'audio/mpeg', 'ogg|oga' => 'audio/ogg', 'wav' => 'audio/wav', 'm4a' => 'audio/mp4' );
    $type = wp_check_filetype_and_ext( $file['tmp_name'], $file['name'], $mimes );
    if ( empty( $type['ext'] ) || empty( $type['type'] ) ) { brendy_media_redirect( 'error' ); }
    if ( in_array( $type['type'], brendy_media_types( 'image' ), true ) ) {
        $actual = wp_get_image_mime( $file['tmp_name'] ); $size = @getimagesize( $file['tmp_name'] );
        if ( $type['type'] !== $actual || ! $size || $size[0] * $size[1] > 40000000 ) { brendy_media_redirect( 'error' ); }
    } else {
        if ( ! function_exists( 'finfo_open' ) ) { brendy_media_redirect( 'error' ); }
        $info = finfo_open( FILEINFO_MIME_TYPE ); if ( ! $info ) { brendy_media_redirect( 'error' ); }
        $actual = finfo_file( $info, $file['tmp_name'] ); finfo_close( $info );
        $aliases = array( 'audio/wav' => array( 'audio/wav', 'audio/x-wav', 'audio/vnd.wave' ), 'audio/ogg' => array( 'audio/ogg', 'application/ogg' ), 'audio/mp4' => array( 'audio/mp4', 'audio/x-m4a' ) );
        if ( ! in_array( $actual, $aliases[$type['type']] ?? array( $type['type'] ), true ) ) { brendy_media_redirect( 'error' ); }
    }
    $id = media_handle_upload( 'image', 0, array(), array( 'test_form' => false, 'mimes' => $mimes ) );
    brendy_media_redirect( is_wp_error( $id ) || ! $id ? 'error' : 'uploaded' );
} );
add_action( 'admin_post_brendy_media_save', static function () {
    $id = brendy_native_edit_id( array( 'post' => $_POST['id'] ?? null, 'action' => 'edit' ) );
    if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! current_user_can( 'manage_options' ) || ! current_user_can( 'upload_files' ) || ! $id || ! current_user_can( 'edit_post', $id ) ) { wp_die( 'Pristup nije dopušten.', 'Brendy:CMS', array( 'response' => 403 ) ); }
    check_admin_referer( 'brendy_media_save_' . $id ); if ( ! brendy_write_lock( 'media:' . $id ) ) { brendy_media_redirect( 'error' ); } $post = brendy_fresh_post( $id );
    if ( ! $post || 'attachment' !== $post->post_type || ! in_array( $post->post_status, array( 'inherit', 'private' ), true ) || ! is_string( $_POST['revision'] ?? null ) || ! hash_equals( brendy_media_revision( $post ), $_POST['revision'] ) || ! is_string( $_POST['title'] ?? null ) || ! is_string( $_POST['alt'] ?? null ) || strlen( $_POST['title'] ) > 720 || strlen( $_POST['alt'] ) > 2000 ) { brendy_media_redirect( 'error' ); }
    $title = sanitize_text_field( wp_unslash( $_POST['title'] ) ); $alt = sanitize_text_field( wp_unslash( $_POST['alt'] ) );
    $fields = brendy_media_metadata_fields( $_POST, $post );
    if ( null === $fields ) { brendy_media_redirect( 'error' ); }
    $result = wp_update_post( wp_slash( array_merge( array( 'ID' => $id, 'post_title' => $title ), array_filter( $fields, static function ( $value, $key ) use ( $post ) { return $value !== $post->{$key}; }, ARRAY_FILTER_USE_BOTH ) ) ), true );
    if ( is_wp_error( $result ) || ! $result ) { brendy_media_redirect( 'error' ); }
    update_post_meta( $id, '_wp_attachment_image_alt', wp_slash( $alt ) );
    $saved = brendy_fresh_post( $id );
    brendy_media_redirect( $saved && get_post_meta( $id, '_wp_attachment_image_alt', true ) === $alt && $saved->post_title === $title && $saved->post_excerpt === $fields['post_excerpt'] && $saved->post_content === $fields['post_content'] ? 'saved' : 'error' );
} );

/** Keep existing rich metadata unchanged unless explicitly edited; sanitize changed HTML. */
function brendy_media_metadata_fields( array $input, $post ) {
    $fields = array();
    foreach ( array( 'caption' => array( 'post_excerpt', 8000 ), 'description' => array( 'post_content', 40000 ) ) as $key => $rule ) {
        $previous = (string) $post->{$rule[0]};
        if ( ! array_key_exists( $key, $input ) ) { $fields[$rule[0]] = $previous; continue; }
        if ( ! is_string( $input[$key] ) ) { return null; }
        $value = wp_unslash( $input[$key] );
        if ( str_replace( array( "\r\n", "\r" ), "\n", $value ) === str_replace( array( "\r\n", "\r" ), "\n", $previous ) ) { $fields[$rule[0]] = $previous; continue; }
        if ( strlen( $value ) > $rule[1] ) { return null; }
        $fields[$rule[0]] = wp_kses_post( $value );
    }
    return $fields;
}
