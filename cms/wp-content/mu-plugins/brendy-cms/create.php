<?php
/** Brendigo — original content creation workspace. */
if ( ! defined( 'ABSPATH' ) ) { exit; }
function brendy_create_render() {
    $type = 'post' === ( $_GET['kind'] ?? null ) ? 'post' : 'page';
    if ( ! current_user_can( 'page' === $type ? 'edit_pages' : 'edit_posts' ) ) { echo '<p>Nemate dopuštenje za izradu sadržaja.</p>'; return; }
    ?><section class="b-panel"><h2><?php echo 'page' === $type ? 'Nova stranica' : 'Nova objava'; ?></h2><p>Novi sadržaj sprema se kao skica. Ne objavljuje se automatski.</p><form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><input type="hidden" name="action" value="brendy_create_draft"><input type="hidden" name="kind" value="<?php echo esc_attr( $type ); ?>"><?php wp_nonce_field( 'brendy_create_draft_' . $type ); ?><label class="b-field">Naslov<input name="title" maxlength="180" required></label><button class="b-button" type="submit">Izradi skicu</button></form></section><?php
}
add_action( 'admin_post_brendy_create_draft', static function () {
    $type = $_POST['kind'] ?? null;
    if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! in_array( $type, array( 'page', 'post' ), true ) || ! current_user_can( 'manage_options' ) || ! current_user_can( 'page' === $type ? 'edit_pages' : 'edit_posts' ) ) { wp_die( 'Pristup nije dopušten.', 'Brendy:CMS', array( 'response' => 403 ) ); }
    check_admin_referer( 'brendy_create_draft_' . $type );
    if ( ! is_string( $_POST['title'] ?? null ) || strlen( $_POST['title'] ) > 720 ) { wp_die( 'Neispravan naslov.', 'Brendy:CMS', array( 'response' => 400 ) ); }
    $title = wp_html_excerpt( sanitize_text_field( wp_unslash( $_POST['title'] ) ), 180, '' );
    if ( '' === $title ) { wp_die( 'Unesite naslov.', 'Brendy:CMS', array( 'response' => 400 ) ); }
    $id = wp_insert_post( wp_slash( array( 'post_type' => $type, 'post_status' => 'draft', 'post_title' => $title, 'post_content' => '', 'comment_status' => 'closed', 'ping_status' => 'closed' ) ), true );
    if ( is_wp_error( $id ) || ! $id ) { wp_die( 'Skica nije spremljena.', 'Brendy:CMS', array( 'response' => 500 ) ); }
    $saved = brendy_fresh_post( $id );
    if ( ! $saved || $saved->post_type !== $type || 'draft' !== $saved->post_status ) { wp_die( 'Stanje skice nije potvrđeno. Provjerite popis sadržaja.', 'Brendy:CMS', array( 'response' => 500 ) ); }
    wp_safe_redirect( brendy_workspace_url( 'studio', array( 'id' => $id ) ) ); exit;
} );

function brendy_publish_allowed( $post ) {
    return $post instanceof WP_Post && in_array( $post->post_type, array( 'page', 'post' ), true ) && in_array( $post->post_status, array( 'draft', 'pending' ), true ) && brendy_studio_supported( $post ) && '' !== trim( $post->post_title ) && current_user_can( 'edit_post', $post->ID ) && current_user_can( 'page' === $post->post_type ? 'publish_pages' : 'publish_posts' );
}
function brendy_publish_render( $post ) {
    if ( ! brendy_publish_allowed( $post ) ) { return; }
    ?><hr><form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><input type="hidden" name="action" value="brendy_publish_draft"><input type="hidden" name="id" value="<?php echo esc_attr( $post->ID ); ?>"><input type="hidden" name="revision" value="<?php echo esc_attr( brendy_page_revision( $post ) ); ?>"><?php wp_nonce_field( 'brendy_publish_draft_' . $post->ID ); ?><p>Objavljuje se posljednja spremljena verzija. Prvo spremite eventualne izmjene.</p><label><input type="checkbox" name="confirmed" value="1" required> Potvrđujem javnu objavu spremljenog sadržaja.</label><div class="b-actions"><button class="b-button" type="submit">Objavi spremljenu skicu</button></div></form><?php
}
add_action( 'admin_post_brendy_publish_draft', static function () {
    $id = is_string( $_POST['id'] ?? null ) ? absint( $_POST['id'] ) : 0;
    if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! current_user_can( 'manage_options' ) || '1' !== ( $_POST['confirmed'] ?? null ) ) { wp_die( 'Pristup nije dopušten.', 'Brendy:CMS', array( 'response' => 403 ) ); }
    check_admin_referer( 'brendy_publish_draft_' . $id );
    if ( ! brendy_write_lock( 'page:' . $id ) ) { brendy_studio_redirect( 'conflict', $id ); }
    $post = brendy_fresh_post( $id );
    if ( ! brendy_publish_allowed( $post ) || ! is_string( $_POST['revision'] ?? null ) || ! hash_equals( brendy_page_revision( $post ), $_POST['revision'] ) || null !== brendy_recovery_record( $id ) ) { brendy_studio_redirect( 'conflict', $id ); }
    if ( ! function_exists( 'wp_check_post_lock' ) ) { require_once ABSPATH . 'wp-admin/includes/post.php'; }
    if ( wp_check_post_lock( $id ) ) { brendy_studio_redirect( 'conflict', $id ); }
    $result = wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ), true );
    $saved = brendy_fresh_post( $id );
    brendy_studio_redirect( ! is_wp_error( $result ) && $result && $saved && 'publish' === $saved->post_status && $saved->post_title === $post->post_title && $saved->post_content === $post->post_content ? 'saved' : 'invalid', $id );
} );
