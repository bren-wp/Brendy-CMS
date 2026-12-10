<?php
/** Brendigo — original content revision screen, backed by durable native revisions. */
if ( ! defined( 'ABSPATH' ) ) { exit; }
function brendy_revision_supported( $revision, $post ) {
    return $revision instanceof WP_Post && 'revision' === $revision->post_type && (int) $revision->post_parent === (int) $post->ID && ! wp_is_post_autosave( $revision ) && ( null !== brendy_model_decode( $revision->post_content ) || '' === trim( $revision->post_content ) || '<p>Dobro došli na našu web-stranicu.</p>' === $revision->post_content );
}
/** Confirm the exact previous content exists as a recoverable, non-autosave revision. */
function brendy_revision_checkpoint( $post ) {
    if ( ! wp_revisions_enabled( $post ) ) { return false; }
    $backup = wp_save_post_revision( $post->ID );
    if ( is_wp_error( $backup ) ) { return false; }
    $candidates = $backup ? array( get_post( $backup ) ) : wp_get_post_revisions( $post->ID, array( 'posts_per_page' => 5 ) );
    foreach ( $candidates as $previous ) {
        if ( brendy_revision_supported( $previous, $post ) && $previous->post_content === $post->post_content && $previous->post_title === $post->post_title ) { return true; }
    }
    return false;
}
function brendy_revisions_render() {
    $id = is_string( $_GET['id'] ?? null ) ? absint( $_GET['id'] ) : 0;
    $post = get_post( $id );
    if ( ! brendy_inline_allowed( $post ) ) { echo '<p class="b-notice">Odaberite podržanu stranicu iz popisa stranica.</p><a href="' . esc_url( brendy_workspace_url( 'pages' ) ) . '">Stranice</a>'; return; }
    $items = wp_get_post_revisions( $id, array( 'posts_per_page' => 50, 'check_enabled' => false ) );
    ?><p class="b-lead"><?php echo esc_html( $post->post_title ); ?> · Povijest prethodnih spremljenih verzija.</p><p><a class="b-button b-secondary" href="<?php echo esc_url( brendy_inline_url( $post ) ); ?>">Natrag na uređivanje</a></p><?php if ( ! wp_revisions_enabled( $post ) ) { ?><p class="b-notice">Pohrana revizija nije omogućena na ovoj instalaciji. Povrat nije dostupan.</p><?php } ?><?php if ( isset( $_GET['restored'] ) && '1' === $_GET['restored'] ) { ?><p class="b-notice" role="status">Odabrana verzija je spremljena kao aktualni sadržaj.</p><?php } ?><section class="b-panel"><h2>Posljednjih 50 revizija</h2><div class="b-tablewrap"><table class="b-table"><thead><tr><th>Datum</th><th>Naslov</th><th>Autor</th><th>Radnja</th></tr></thead><tbody><?php foreach ( $items as $revision ) { if ( ! brendy_revision_supported( $revision, $post ) ) { continue; } $author = get_userdata( $revision->post_author ); ?><tr><td><?php echo esc_html( get_post_time( 'd.m.Y. H:i:s', false, $revision, true ) ); ?></td><td><?php echo esc_html( $revision->post_title ); ?></td><td><?php echo esc_html( $author ? $author->display_name : 'Nepoznat' ); ?></td><td><form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><input type="hidden" name="action" value="brendy_restore_revision"><input type="hidden" name="id" value="<?php echo esc_attr( $id ); ?>"><input type="hidden" name="revision_id" value="<?php echo esc_attr( $revision->ID ); ?>"><input type="hidden" name="current" value="<?php echo esc_attr( brendy_page_revision( $post ) ); ?>"><?php wp_nonce_field( 'brendy_restore_revision_' . $id ); ?><label><input type="checkbox" name="confirmed" value="1" required> Potvrđujem povrat</label> <button class="b-button b-secondary" type="submit" <?php disabled( ! wp_revisions_enabled( $post ) ); ?>>Vrati verziju</button></form></td></tr><?php } ?></tbody></table></div><p>Prikazuju se samo revizije kompatibilne s vizualnim uređivačem, bez automatskih spremanja. Povrat čuva status stranice i ostale metapodatke.</p></section><?php
}
add_action( 'admin_post_brendy_restore_revision', static function () {
    $id = is_string( $_POST['id'] ?? null ) ? absint( $_POST['id'] ) : 0;
    if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! current_user_can( 'manage_options' ) ) { wp_die( 'Pristup nije dopušten.', 'Brendy:CMS', array( 'response' => 403 ) ); }
    check_admin_referer( 'brendy_restore_revision_' . $id );
    if ( ! brendy_write_lock( 'page:' . $id ) ) { wp_die( 'Spremanje je zauzeto.', 'Brendy:CMS', array( 'response' => 409 ) ); }
    $post = brendy_fresh_post( $id ); $rid = is_string( $_POST['revision_id'] ?? null ) ? absint( $_POST['revision_id'] ) : 0;
    $revision = $rid ? get_post( $rid ) : null;
    if ( ! brendy_inline_allowed( $post ) || ! wp_revisions_enabled( $post ) || ! brendy_revision_supported( $revision, $post ) || '1' !== ( $_POST['confirmed'] ?? null ) || ! is_string( $_POST['current'] ?? null ) || ! hash_equals( brendy_page_revision( $post ), $_POST['current'] ) ) { wp_die( 'Povrat nije dopušten ili je sadržaj u međuvremenu izmijenjen.', 'Brendy:CMS', array( 'response' => 409 ) ); }
    require_once ABSPATH . 'wp-admin/includes/post.php';
    if ( wp_check_post_lock( $id ) ) { wp_die( 'Stranicu uređuje drugi administrator.', 'Brendy:CMS', array( 'response' => 409 ) ); }
    // Ensure the current content can be recovered before restoring an earlier version.
    if ( ! brendy_revision_checkpoint( $post ) ) { wp_die( 'Sigurnosna revizija nije potvrđena.', 'Brendy:CMS', array( 'response' => 500 ) ); }
    if ( ! brendy_recovery_begin( $post, $revision->post_title, $revision->post_content ) ) { wp_die( 'Otvorite Oporavak uz stranicu.', 'Brendy:CMS', array( 'response' => 409 ) ); }
    $result = wp_update_post( wp_slash( array( 'ID' => $id, 'post_title' => $revision->post_title, 'post_content' => $revision->post_content ) ), true );
    $saved = brendy_fresh_post( $id );
    if ( is_wp_error( $result ) || ! $result || ! $saved || $saved->post_content !== $revision->post_content || $saved->post_title !== $revision->post_title ) { wp_die( 'Povrat nije potvrđen. Provjerite povijest sadržaja.', 'Brendy:CMS', array( 'response' => 500 ) ); }
    if ( ! brendy_recovery_finish( $saved ) ) { wp_die( 'Dnevnik nije zatvoren. Otvorite Oporavak.', 'Brendy:CMS', array( 'response' => 500 ) ); }
    wp_safe_redirect( brendy_workspace_url( 'revisions', array( 'id' => $id, 'restored' => '1' ) ) ); exit;
} );
