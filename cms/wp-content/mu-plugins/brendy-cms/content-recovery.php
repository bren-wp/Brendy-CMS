<?php
/** Brendigo — durable, per-page recovery record. Never restores without administrator confirmation. */
if ( ! defined( 'ABSPATH' ) ) { exit; }
function brendy_recovery_key( $id ) { return 'brendy_pending_page_' . (int) $id; }
function brendy_recovery_hash( $post, $title, $content ) {
    return hash( 'sha256', serialize( array( (int) $post->ID, $post->post_type, $post->post_status, $post->post_password, (int) $post->post_author, $title, $content ) ) );
}
function brendy_recovery_record( $id ) {
    $key = brendy_recovery_key( $id ); brendy_fresh_option( $key ); return get_option( $key, null );
}
function brendy_recovery_begin( $post, $title, $content ) {
    $key = brendy_recovery_key( $post->ID );
    if ( null !== brendy_recovery_record( $post->ID ) ) { return false; }
    if ( $title === $post->post_title && $content === $post->post_content ) { return true; }
    $record = array( 'version' => 1, 'created' => time(), 'title' => $post->post_title, 'content' => $post->post_content, 'before' => brendy_recovery_hash( $post, $post->post_title, $post->post_content ), 'target' => brendy_recovery_hash( $post, $title, $content ) );
    return add_option( $key, $record, '', false ) && brendy_recovery_record( $post->ID ) === $record;
}
function brendy_recovery_state( $post, $record ) {
    if ( ! $post instanceof WP_Post || ! is_array( $record ) || 1 !== ( $record['version'] ?? null ) || ! is_string( $record['title'] ?? null ) || ! is_string( $record['content'] ?? null ) || ! is_string( $record['before'] ?? null ) || ! is_string( $record['target'] ?? null ) ) { return 'invalid'; }
    if ( ! hash_equals( $record['before'], brendy_recovery_hash( $post, $record['title'], $record['content'] ) ) ) { return 'conflict'; }
    $current = brendy_recovery_hash( $post, $post->post_title, $post->post_content );
    if ( hash_equals( $record['before'], $current ) ) { return 'before'; }
    if ( hash_equals( $record['target'], $current ) ) { return 'target'; }
    return 'conflict';
}
function brendy_recovery_finish( $post ) {
    $record = brendy_recovery_record( $post->ID );
    if ( null === $record ) { return true; }
    if ( 'target' !== brendy_recovery_state( $post, $record ) ) { return false; }
    delete_option( brendy_recovery_key( $post->ID ) );
    return null === brendy_recovery_record( $post->ID );
}
function brendy_content_recovery_render() {
    $id = is_string( $_GET['id'] ?? null ) ? absint( $_GET['id'] ) : 0; $post = $id ? get_post( $id ) : null;
    if ( ! $post instanceof WP_Post || ! in_array( $post->post_type, array( 'page', 'post' ), true ) || ! current_user_can( 'edit_post', $id ) ) { echo '<p>Odaberite oporavak uz stranicu ili objavu u popisu sadržaja.</p>'; return; }
    $record = brendy_recovery_record( $id );
    ?><section class="b-panel"><h2><?php echo esc_html( $post->post_title ); ?></h2><?php if ( null === $record ) { ?><p>Nema nedovršenog Brendy spremanja.</p><?php } else { $state = brendy_recovery_state( $post, $record ); ?><p><?php echo esc_html( array( 'before' => 'Prethodni sadržaj je još uvijek aktualan.', 'target' => 'Namjeravani sadržaj je spremljen, ali dnevnik nije zatvoren.', 'conflict' => 'Sadržaj ili ovlasti dokumenta razlikuju se od zabilježenog stanja. Automatski povrat nije dopušten.', 'invalid' => 'Dnevnik nije valjan. Potrebna je stručna provjera.' )[$state] ); ?></p><?php if ( in_array( $state, array( 'before', 'target' ), true ) ) { ?><form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><input type="hidden" name="action" value="brendy_content_recovery"><input type="hidden" name="id" value="<?php echo esc_attr( $id ); ?>"><input type="hidden" name="revision" value="<?php echo esc_attr( brendy_page_revision( $post ) ); ?>"><input type="hidden" name="journal" value="<?php echo esc_attr( hash( 'sha256', serialize( $record ) ) ); ?>"><?php wp_nonce_field( 'brendy_content_recovery_' . $id ); ?><label><input type="checkbox" name="confirmed" value="1" required> Potvrđujem odabranu radnju</label><div class="b-actions"><button class="b-button b-secondary" name="operation" value="keep" type="submit">Zadrži aktualni sadržaj i zatvori dnevnik</button><?php if ( 'target' === $state ) { ?><button class="b-button" name="operation" value="restore" type="submit">Vrati prethodni sadržaj</button><?php } ?></div></form><?php } else { ?><p>Sačuvajte kopiju baze i pregledajte dnevnik s ovlaštenim administratorom. Dnevnik neće biti automatski obrisan.</p><?php } } ?><p><a href="<?php echo esc_url( brendy_workspace_url( 'page' === $post->post_type ? 'pages' : 'posts' ) ); ?>">Natrag na sadržaj</a></p></section><?php
}
add_action( 'admin_post_brendy_content_recovery', static function () {
    $id = is_string( $_POST['id'] ?? null ) ? absint( $_POST['id'] ) : 0;
    if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_post', $id ) || '1' !== ( $_POST['confirmed'] ?? null ) ) { wp_die( 'Pristup nije dopušten.', 'Brendy:CMS', array( 'response' => 403 ) ); }
    check_admin_referer( 'brendy_content_recovery_' . $id );
    if ( ! brendy_write_lock( 'page:' . $id ) ) { wp_die( 'Stranica je zauzeta.', 'Brendy:CMS', array( 'response' => 409 ) ); }
    $post = brendy_fresh_post( $id ); $record = brendy_recovery_record( $id ); $state = brendy_recovery_state( $post, $record ); $operation = $_POST['operation'] ?? null;
    if ( ! $post instanceof WP_Post || ! in_array( $post->post_type, array( 'page', 'post' ), true ) || ! in_array( $state, array( 'before', 'target' ), true ) || ! in_array( $operation, array( 'keep', 'restore' ), true ) || ! is_string( $_POST['revision'] ?? null ) || ! hash_equals( brendy_page_revision( $post ), $_POST['revision'] ) || ! is_string( $_POST['journal'] ?? null ) || ! hash_equals( hash( 'sha256', serialize( $record ) ), $_POST['journal'] ) ) { wp_die( 'Dnevnik ili sadržaj su izmijenjeni.', 'Brendy:CMS', array( 'response' => 409 ) ); }
    if ( 'restore' === $operation ) {
        require_once ABSPATH . 'wp-admin/includes/post.php';
        if ( 'target' !== $state || wp_check_post_lock( $id ) || ! brendy_classic_checkpoint( $post ) ) { wp_die( 'Povrat nije potvrđen.', 'Brendy:CMS', array( 'response' => 409 ) ); }
        $result = wp_update_post( wp_slash( array( 'ID' => $id, 'post_title' => $record['title'], 'post_content' => $record['content'] ) ), true );
        if ( is_wp_error( $result ) || ! $result || 'before' !== brendy_recovery_state( brendy_fresh_post( $id ), $record ) ) { wp_die( 'Povrat nije potvrđen; dnevnik je sačuvan.', 'Brendy:CMS', array( 'response' => 500 ) ); }
    }
    delete_option( brendy_recovery_key( $id ) );
    if ( null !== brendy_recovery_record( $id ) ) { wp_die( 'Dnevnik nije zatvoren.', 'Brendy:CMS', array( 'response' => 500 ) ); }
    wp_safe_redirect( brendy_workspace_url( 'content-recovery', array( 'id' => $id ) ) ); exit;
} );
