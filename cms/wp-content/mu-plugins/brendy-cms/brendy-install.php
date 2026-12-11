<?php
/** Brendigo — local installation identity and cryptographic bootstrap. GPL-2.0-or-later. */
if ( ! defined( 'ABSPATH' ) ) { exit; }
/** No remote fallback. Each secret contains 256 bits of CSPRNG entropy. */
function brendy_install_secrets() {
    $keys = array();
    for ( $i = 0; $i < 8; ++$i ) { $keys[] = bin2hex( random_bytes( 32 ) ); }
    return $keys;
}
/** Never put a password (including an automatically generated one) in installation email. */
function brendy_install_notification( $blog_url, $username, $login_url ) {
    return array(
        'subject' => 'Brendy:CMS — instalacija je dovršena',
        'message' => sprintf( "Vaša web-stranica je spremna:\n%s\n\nKorisničko ime administratora: %s\nPrijava: %s\n\nUpotrijebite lozinku odabranu ili prikazanu tijekom instalacije. Ako je nemate, pokrenite oporavak lozinke na zaslonu prijave.\n\nPowered by Brendigo\nhttps://brendigo.com/\n", $blog_url, $username, $login_url ),
    );
}
/** Check the real starter post, not the disabled pingback header or a generic HTTP 200 page. */
function brendy_install_permalink_verified( $status, $body, $escaped_title ) {
    return 200 === (int) $status && is_string( $body ) && '' !== $escaped_title && str_contains( $body, '<h1 id="entry-title">' . $escaped_title . '</h1>' );
}
/** Exclusive creation: never truncate a configuration created by another request. */
function brendy_install_write_config( $path, $lines ) {
    $previous_umask = umask( 0077 );
    try { $handle = @fopen( $path, 'xb' ); } finally { umask( $previous_umask ); }
    if ( false === $handle ) { return false; }
    $success = false;
    try {
        $data = implode( '', $lines );
        $length = strlen( $data );
        if ( 0 === $length ) { return false; }
        $offset = 0;
        while ( $offset < $length ) {
            $written = @fwrite( $handle, substr( $data, $offset ) );
            if ( false === $written || 0 === $written ) { return false; }
            $offset += $written;
        }
        if ( ! fflush( $handle ) || ( function_exists( 'fsync' ) && ! fsync( $handle ) ) ) { return false; }
        $success = true;
        return true;
    } finally {
        fclose( $handle );
        if ( ! $success ) { @unlink( $path ); }
    }
}

/** Validate request shape before any string normalization or database operations. */
function brendy_install_fields_valid( $method, array $data, array $required, array $optional = array() ) {
    if ( 'POST' !== $method ) { return false; }
    foreach ( $required as $key ) { if ( ! isset( $data[$key] ) || ! is_string( $data[$key] ) ) { return false; } }
    foreach ( $optional as $key ) { if ( array_key_exists( $key, $data ) && ! is_string( $data[$key] ) ) { return false; } }
    return true;
}
/** An exact password may include spaces. Only undo the transport-level slashing. */
function brendy_install_database_password( $value ) { return wp_unslash( $value ); }

/** Use the existing bundled identity without HTTP requests or an installed database. */
function brendy_install_mark_uri() {
    $path = ABSPATH . 'wp-content/mu-plugins/brendy-cms/mark.svg';
    if ( ! is_readable( $path ) ) { return ''; }
    $svg = file_get_contents( $path );
    return is_string( $svg ) && '' !== $svg ? 'data:image/svg+xml;base64,' . base64_encode( $svg ) : '';
}
/** Shared installation shell. No scripts, remote assets, or dependency on an installed database. */
function brendy_install_header( $title ) {
    header( 'Content-Type: text/html; charset=utf-8' );
    header( 'Referrer-Policy: no-referrer' );
    $mark = brendy_install_mark_uri();
    ?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>Brendy:CMS · <?php echo esc_html( $title ); ?></title>
<?php if ( $mark ) { ?><link rel="icon" type="image/svg+xml" href="<?php echo esc_attr( $mark ); ?>"><?php } ?>
<style>
:root{color-scheme:light;--ink:#12243a;--accent:#087c80;--muted:#526477;--line:#cbd8e2}
*{box-sizing:border-box}body{margin:0;background:#f3f6f9;color:var(--ink);font:16px/1.6 system-ui,sans-serif;overflow-wrap:anywhere}a{color:#05686c;text-underline-offset:3px}a:focus-visible,button:focus-visible,input:focus-visible,textarea:focus-visible,select:focus-visible{outline:3px solid #7665a9;outline-offset:3px}
.b-install{width:min(100% - 32px,780px);margin:32px auto}.b-install-brand{display:flex;align-items:center;gap:12px;margin-bottom:24px}.b-install-mark{display:grid;place-items:center;width:48px;height:48px;flex:none;border-radius:12px;background:var(--ink);color:white;font-size:30px;font-weight:800}.b-install-mark img{display:block;width:48px;height:48px}.b-install-word{font-size:25px;font-weight:750;line-height:1.15;letter-spacing:-.8px}.b-install-sub{display:block;color:var(--muted);font-size:12px;letter-spacing:1px}.b-install-main{background:white;border:1px solid var(--line);border-radius:16px;padding:clamp(16px,4vw,36px)}h1{font-size:clamp(23px,4vw,31px);line-height:1.2;margin:0 0 16px}h2{font-size:20px;line-height:1.3}p{margin:0 0 16px}ol{padding-inline-start:24px}table{width:100%;border-collapse:collapse;table-layout:fixed}th,td{text-align:start;vertical-align:top;padding:12px 0;border-bottom:1px solid #edf1f4}th{width:33%;padding-inline-end:18px}td p,.description{font-size:13px;color:var(--muted);margin:7px 0 0}label{cursor:pointer}input:not([type=checkbox]):not([type=radio]):not([type=submit]),textarea,select{width:100%;max-width:100%;border:1px solid #aebdca;border-radius:7px;background:white;color:var(--ink);font:inherit;padding:10px 12px}input[type=checkbox],input[type=radio]{accent-color:var(--accent);margin-inline-end:6px}fieldset{border:0;padding:0;margin:0;min-width:0}textarea{font:13px/1.5 monospace;resize:vertical}code{overflow-wrap:anywhere}.step{margin:22px 0 0}.button,input[type=submit],button{display:inline-block;background:var(--accent);color:white;border:0;border-radius:7px;text-decoration:none;padding:10px 17px;font:600 15px/1.5 system-ui,sans-serif;cursor:pointer}.message{border-inline-start:4px solid #b45309;background:#fff7ed;padding:12px}.b-install-footer{padding:18px 0;color:var(--muted);font-size:13px}.screen-reader-text{position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%);white-space:nowrap}.b-install-hint{font-size:13px;color:var(--muted)}@media(max-width:600px){.b-install{margin:16px auto;width:calc(100% - 24px)}table,tbody,tr,th,td{display:block;width:100%}th{border:0;padding-bottom:4px}td{padding-top:0;padding-bottom:16px}.b-install-word{font-size:23px}}
</style>
</head>
<body><div class="b-install"><header class="b-install-brand"><span class="b-install-mark" aria-hidden="true"><?php if ( $mark ) { ?><img src="<?php echo esc_attr( $mark ); ?>" alt="" width="48" height="48"><?php } else { echo 'B'; } ?></span><div><div class="b-install-word">Brendy:CMS</div><span class="b-install-sub">BY BRENDIGO</span></div></header><main class="b-install-main">
    <?php
}
function brendy_install_footer() {
    echo '</main><footer class="b-install-footer"><a href="https://brendigo.com/">Powered by Brendigo</a> · Brendy:CMS</footer></div></body></html>';
}
/** Local Croatian is the default for this distribution; other installed locales remain supported. */
function brendy_install_local_language( $language, array $installed ) {
    return '' === $language && in_array( 'hr', $installed, true ) ? 'hr' : $language;
}

/** Finish an early installer response without loading compatibility assets. */
function brendy_install_finish( $html, $status = 200 ) {
    http_response_code( $status );
    echo $html;
    brendy_install_footer();
    exit;
}

/** Empty password uses the existing secure generator. Explicit passwords need 12 Unicode characters. */
function brendy_install_password_valid( $password ) {
    return is_string( $password ) && ( '' === $password || preg_match_all( '/./us', $password ) >= 12 );
}

// Upstream URL discovery recognizes wp-admin, not our public alias. Canonicalize
// only the exact installer request during wp_install, then restore server state.
function brendy_install_core_request( $uri, $script ) {
    if ( ! is_string( $uri ) || ! is_string( $script ) || str_replace( chr( 92 ), '/', $script ) !== str_replace( chr( 92 ), '/', ABSPATH ) . 'wp-admin/install.php' ) { return $uri; }
    $parts = explode( '?', $uri, 2 );
    if ( ! str_starts_with( $parts[0], '/' ) || str_starts_with( $parts[0], '//' ) || ! str_ends_with( $parts[0], '/admin/install.php' ) ) { return $uri; }
    $parts[0] = substr( $parts[0], 0, -strlen( '/admin/install.php' ) ) . '/wp-admin/install.php';
    return implode( '?', $parts );
}
function brendy_with_install_core_request( callable $install ) {
    if ( ! isset( $_SERVER['REQUEST_URI'] ) ) { return $install(); }
    $original = $_SERVER['REQUEST_URI'];
    $_SERVER['REQUEST_URI'] = brendy_install_core_request( $original, $_SERVER['SCRIPT_FILENAME'] ?? '' );
    try { return $install(); }
    finally { $_SERVER['REQUEST_URI'] = $original; }
}

// The standard installation email filter must never transmit a generated password.
// Preserve recipient and headers, and do not accept the password argument.
function brendy_installed_email( $email, $user, $blog_title, $blog_url ) {
    $notification = brendy_install_notification( $blog_url, $user->user_login, wp_login_url() );
    $email['subject'] = $notification['subject'];
    $email['message'] = $notification['message'];
    return $email;
}

// Scope starter-content initialization to an actually new, single-site database.
// If a posts table already exists (or the probe fails), leave existing data alone.
function brendy_install_new_posts_table( $wpdb ) {
    $table = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->posts ) ) );
    return null === $table && '' === $wpdb->last_error;
}
function brendy_install_seed_matches( $post, $id, $type, $author, $guid, $title, $slug ) {
    return is_object( $post ) && (int) $post->ID === $id && $post->post_type === $type
        && (int) $post->post_author === (int) $author && $post->guid === $guid
        && $post->post_title === $title && $post->post_name === $slug;
}
function brendy_install_starter_defaults( $user ) {
    if ( is_multisite() ) { return; }
    $home = get_option( 'home' );
    $post = get_post( 1 );
    $page = get_post( 2 );
    // Never rewrite posts that differ from the freshly inserted core seed identities.
    $post_matches = brendy_install_seed_matches( $post, 1, 'post', $user->ID, $home . '/?p=1', __( 'Hello world!' ), sanitize_title( _x( 'hello-world', 'Default post slug' ) ) );
    $page_matches = brendy_install_seed_matches( $page, 2, 'page', $user->ID, $home . '/?page_id=2', __( 'Sample Page' ), __( 'sample-page' ) );
    if ( $post_matches ) {
        $updated = wp_update_post( array( 'ID' => 1, 'post_title' => 'Dobro došli', 'post_name' => 'dobro-dosli', 'post_content' => '<p>Dobro došli! Ovdje možete objaviti svoj prvi sadržaj.</p>', 'comment_status' => 'closed', 'ping_status' => 'closed' ), true );
        if ( ! is_wp_error( $updated ) && 1 === (int) $updated ) {
            // Remove only the core sample comment created in this new database.
            foreach ( get_comments( array( 'post_id' => 1, 'author_email' => 'wapuu@wordpress.example', 'number' => 2 ) ) as $comment ) {
                if ( 1 === (int) $comment->comment_ID && 0 === (int) $comment->user_id && $comment->comment_date === $post->post_date && $comment->comment_author === __( 'A WordPress Commenter' ) ) {
                    wp_delete_comment( $comment->comment_ID, true );
                }
            }
        }
    }
    if ( $page_matches ) {
        $updated = wp_update_post( array( 'ID' => 2, 'post_title' => 'Početna', 'post_name' => 'pocetna', 'post_content' => '<p>Dobro došli na našu web-stranicu.</p>', 'comment_status' => 'closed', 'ping_status' => 'closed' ), true );
        if ( ! is_wp_error( $updated ) && 2 === (int) $updated ) {
            update_option( 'show_on_front', 'page' );
            update_option( 'page_on_front', 2 );
        }
    }
    // Upstream's X-Pingback-based probe may fall back on this distribution.
    // Retry only when no permalink structure was selected, using real content.
    if ( $post_matches && ! get_option( 'permalink_structure' ) ) {
        global $wp_rewrite;
        foreach ( array( '/%year%/%monthnum%/%day%/%postname%/', '/index.php/%year%/%monthnum%/%day%/%postname%/' ) as $structure ) {
            $wp_rewrite->set_permalink_structure( $structure );
            $wp_rewrite->flush_rules( true );
            $url = get_permalink( 1 );
            if ( ! $url ) { continue; }
            $response = wp_remote_get( $url, array( 'timeout' => 5, 'redirection' => 0, 'limit_response_size' => 1048576 ) );
            if ( brendy_install_permalink_verified( wp_remote_retrieve_response_code( $response ), wp_remote_retrieve_body( $response ), esc_html( get_the_title( 1 ) ) ) ) { return; }
        }
        $wp_rewrite->set_permalink_structure( '' );
        $wp_rewrite->flush_rules( true );
    }
}
function brendy_install_with_defaults( callable $install ) {
    global $wpdb;
    if ( is_multisite() || ! brendy_install_new_posts_table( $wpdb ) ) { return $install(); }
    add_action( 'wp_install', 'brendy_install_starter_defaults', 10, 1 );
    try { return $install(); }
    finally { remove_action( 'wp_install', 'brendy_install_starter_defaults', 10 ); }
}


/** Native site installer request guard: no reliance on a branded core controller. */
function brendy_install_site_script( $script, $root ) {
    if ( ! is_string( $script ) || ! is_string( $root ) || '' === $script || '' === $root ) { return false; }
    $normalize = static function ( $path ) {
        $resolved = realpath( $path );
        $path = str_replace( chr( 92 ), '/', false === $resolved ? $path : $resolved );
        return 'Windows' === PHP_OS_FAMILY ? strtolower( $path ) : $path;
    };
    return $normalize( $script ) === rtrim( $normalize( $root ), '/' ) . '/wp-admin/install.php';
}
/** Return HTTP status without echoing any submitted credentials. */
function brendy_install_site_request_status( $method, array $get, array $request, array $post ) {
    if ( array_key_exists( 'step', $get ) && ( ! is_string( $get['step'] ) || ! in_array( $get['step'], array( '0', '1', '2' ), true ) ) ) { return 400; }
    if ( array_key_exists( 'language', $request ) && ! is_string( $request['language'] ) ) { return 400; }
    if ( '2' !== ( $get['step'] ?? '0' ) ) { return 200; }
    if ( 'POST' !== $method ) { return 405; }
    if ( ! brendy_install_fields_valid( $method, $post, array( 'weblog_title', 'user_name', 'admin_email' ), array( 'admin_password', 'admin_password2', 'blog_public', 'language', 'pw_weak' ) ) ) { return 400; }
    if ( isset( $post['blog_public'] ) && ! in_array( $post['blog_public'], array( '0', '1' ), true ) ) { return 400; }
    return 200;
}
function brendy_install_site_request_guard() {
    if ( ! wp_installing() || ! brendy_install_site_script( $_SERVER['SCRIPT_FILENAME'] ?? '', ABSPATH ) ) { return; }
    nocache_headers();
    header( 'Referrer-Policy: no-referrer' );
    $status = brendy_install_site_request_status( $_SERVER['REQUEST_METHOD'] ?? '', $_GET, $_REQUEST, $_POST );
    if ( 200 === $status ) { return; }
    if ( 405 === $status ) { header( 'Allow: POST' ); }
    // A fixed response header identifies this early guard in staging; no user input.
    header( 'X-Brendy-Install-Validation: rejected' );
    wp_die( 'Neispravan zahtjev za instalaciju. Vratite se na obrazac i pokušajte ponovno.', 'Brendy:CMS', array( 'response' => $status, 'back_link' => true ) );
}
