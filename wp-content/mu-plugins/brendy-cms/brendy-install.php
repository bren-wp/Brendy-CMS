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
function brendy_install_header( $title, $status = 200 ) {
    // Commit the response status before emitting the potentially unbuffered HTML.
    http_response_code( $status );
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
:root{color-scheme:dark;--ink:#e7f0f8;--accent:#00cfc3;--muted:#a9bfce;--line:#355368}
body{background:#0b1724}a{color:#68e0d5}.b-install-main{background:#102333}
th,td{border-color:var(--line)}
input:not([type=checkbox]):not([type=radio]):not([type=submit]),textarea,select{background:#0d1d2b;color:var(--ink);border-color:var(--line);min-height:44px}
.button,input[type=submit],button{color:#082129;min-height:44px}
.message{background:#42282e;color:#ffd2d2;border-color:#995b64}
a:focus-visible,button:focus-visible,input:focus-visible,textarea:focus-visible,select:focus-visible{outline-color:#68e0d5}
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
function brendy_install_finish( $html ) {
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
/** Fixed, local retry page; do not reflect submitted credentials or rely on browser history. */
function brendy_install_site_error( $message, $status ) {
    $language = $_REQUEST['language'] ?? '';
    $language = is_string( $language ) && preg_match( '/^[a-zA-Z0-9_@-]{1,32}$/D', $language ) ? $language : 'hr';
    brendy_install_header( 'Provjerite podatke za instalaciju', $status );
    brendy_install_finish( '<h1>Provjerite podatke za instalaciju</h1><p class="message" role="alert">' . esc_html( $message ) . '</p><p>Ponovno otvorite obrazac i unesite podatke. Radi sigurnosti prethodno unesena lozinka nije prenesena.</p><p class="step"><a class="button" href="' . esc_attr( 'install.php?step=1&language=' . rawurlencode( $language ) ) . '">Povratak na instalaciju</a></p>' );
}
function brendy_install_site_request_guard() {
    if ( ! wp_installing() || ! brendy_install_site_script( $_SERVER['SCRIPT_FILENAME'] ?? '', ABSPATH ) ) { return; }
    nocache_headers();
    header( 'Referrer-Policy: no-referrer' );
    $status = brendy_install_site_request_status( $_SERVER['REQUEST_METHOD'] ?? '', $_GET, $_REQUEST, $_POST );
    if ( 200 === $status ) {
        // Reject semantic errors before the native error form can reflect its
        // submitted password into data-pw. Never bypass core's own validation.
        if ( '2' === ( $_GET['step'] ?? '0' ) ) {
            $error = brendy_install_site_input_error( $_POST );
            if ( '' !== $error ) {
                header( 'X-Brendy-Install-Validation: rejected' );
                brendy_install_site_error( $error, 400 );
            }
        }
        brendy_install_native_prepare();
        return;
    }
    if ( 405 === $status ) { header( 'Allow: POST' ); }
    // A fixed response header identifies this early guard in staging; no user input.
    header( 'X-Brendy-Install-Validation: rejected' );
    brendy_install_site_error( 'Neispravan zahtjev za instalaciju. Vratite se na obrazac i pokušajte ponovno.', $status );
}


/** Keep the pre-existing minimum password policy and protect submitted secrets. */
function brendy_install_site_input_error( array $post ) {
    $username = trim( wp_unslash( $post['user_name'] ?? '' ) );
    $email = trim( wp_unslash( $post['admin_email'] ?? '' ) );
    $password = wp_unslash( $post['admin_password'] ?? '' );
    $confirmation = wp_unslash( $post['admin_password2'] ?? '' );
    if ( '' === $username || sanitize_user( $username, true ) !== $username ) { return 'Unesite valjano korisničko ime.'; }
    if ( $password !== $confirmation ) { return 'Lozinke se ne podudaraju. Unesite ih ponovno.'; }
    if ( ! brendy_install_password_valid( $password ) ) { return 'Lozinka mora sadržavati najmanje 12 znakova.'; }
    // wp_install() trims its password argument; reject boundary whitespace rather
    // than silently saving a different password from the one the user selected.
    if ( trim( $password ) !== $password ) { return 'Lozinka ne smije započinjati ili završavati prazninom.'; }
    if ( '' === $email || ! is_email( $email ) ) { return 'Unesite valjanu e-adresu administratora.'; }
    return '';
}
function brendy_install_native_label( $translated, $original, $domain ) {
    if ( 'default' !== $domain ) { return $translated; }
    $labels = array(
        'WordPress' => 'Brendy:CMS',
        'WordPress &rsaquo; Installation' => 'Brendy:CMS · Instalacija web-stranice',
        'Welcome to the famous five-minute WordPress installation process! Just fill in the information below and you&#8217;ll be on your way to using the most extendable and powerful personal publishing platform in the world.' => 'Dobro došli u Brendy:CMS. Unesite podatke za postavljanje web-stranice.',
        'Information needed' => 'Podaci za instalaciju',
        'Please provide the following information. Do not worry, you can always change these settings later.' => 'Unesite podatke web-stranice. Postavke možete naknadno promijeniti.',
        'Site Title' => 'Naziv web-stranice',
        'Username' => 'Korisničko ime',
        'Password' => 'Lozinka administratora',
        'Repeat Password' => 'Ponovite lozinku',
        'Your Email' => 'E-adresa administratora (obvezno)',
        'Double-check your email address before continuing.' => 'Unesite aktivnu e-adresu za oporavak lozinke i važne obavijesti. Provjerite adresu prije nastavka.',
        'Search engine visibility' => 'Vidljivost u tražilicama',
        'Install WordPress' => 'Instaliraj Brendy:CMS',
        'Already Installed' => 'Instalacija već postoji',
        'You appear to have already installed WordPress. To reinstall please clear your old database tables first.' => 'Brendy:CMS je već instaliran. Nemojte brisati postojeće podatke. Prije promjena izradite sigurnosnu kopiju i provjerite konfiguraciju s administratorom hostinga.',
        'Success!' => 'Instalacija je dovršena',
        'WordPress has been installed. Thank you, and enjoy!' => 'Brendy:CMS je uspješno instaliran.',
    );
    return $labels[$original] ?? $translated;
}
/** Add the existing mark and Brendy appearance, retaining all native styles. */
function brendy_install_native_head() {
    $mark = brendy_install_mark_uri();
    $icon = $mark ? '<link rel="icon" type="image/svg+xml" href="' . esc_attr( $mark ) . '">' : '';
    $logo = $mark ? 'background-image:url("' . $mark . '")!important;' : 'background-image:none!important;';
    return $icon . '<style id="brendy-site-install-style">html{background:#f3f6f9;margin:0}body{box-sizing:border-box;width:min(780px,calc(100% - 32px));max-width:none;margin:32px auto;padding:clamp(16px,4vw,36px);border:1px solid #cbd8e2;border-radius:16px;box-shadow:none;background:white;color:#12243a;font:16px/1.6 system-ui,sans-serif;overflow-wrap:anywhere;--wp-admin-theme-color:#087c80}#logo{display:flex;align-items:center;width:auto;height:auto;min-height:48px;margin:0 0 24px;padding:0 0 0 60px;' . $logo . 'background-repeat:no-repeat;background-size:48px 48px;background-position:left center;text-indent:0;text-align:left;overflow:visible;font-size:25px;font-weight:750;color:#12243a}h1,h2{color:#12243a;font-weight:650}p,li,th,td{font-size:15px}a{color:#05686c;text-underline-offset:3px}h1{font-size:clamp(23px,4vw,31px);line-height:1.2}h2{font-size:20px;line-height:1.3}.form-table{width:100%;table-layout:fixed;border-collapse:collapse}.form-table th{width:33%;text-align:start;vertical-align:top;padding:12px 18px 12px 0}.form-table td{min-width:0;vertical-align:top;padding:12px 0}.form-table p{font-size:13px;color:#526477;margin:7px 0 0}.form-table input{box-sizing:border-box;max-width:100%;border-radius:7px}.form-table input[type=text],.form-table input[type=email],.form-table input[type=password],.form-table select{width:100%;min-height:44px;padding:10px 12px;border:1px solid #aebdca;background:#fff;color:#12243a;font:inherit;margin:0}.form-table input[type=checkbox],.form-table input[type=radio]{accent-color:#087c80;margin-inline-end:6px;vertical-align:middle}.form-table fieldset{border:0;padding:0;margin:0;min-width:0}.screen-reader-text{position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%);white-space:nowrap;margin:-1px;padding:0;border:0}.form-table .wp-pwd{display:flex;align-items:flex-start;gap:6px;flex-wrap:wrap}.form-table .password-input-wrapper{flex:1 1 200px;min-width:0;width:100%}#pass-strength-result{box-sizing:border-box;width:100%;max-width:100%;margin-top:4px;padding:4px 8px;text-align:center;border-radius:4px;font-size:13px}#pass-strength-result:empty{padding:0;margin:0}#pass-strength-result.strong{background:#e5f5ee;color:#17633e}#pass-strength-result.good{background:#edf5e6;color:#415c24}#pass-strength-result.bad,#pass-strength-result.short{background:#fff0eb;color:#992b20}.caps-warning{display:none;font-size:13px;color:#526477;line-height:1.4;margin-top:6px}.caps-warning .caps-icon{display:inline-flex;vertical-align:middle;align-items:center;width:18px;height:20px;margin-inline-end:6px}.caps-warning .caps-icon svg{display:block;width:18px;height:20px;max-width:100%;max-height:100%}.caps-warning-text{vertical-align:middle}.hide-if-no-js,.button.wp-hide-pw.user-new-password-toggle.hide-if-no-js{display:none}.button,input[type=submit],button{box-sizing:border-box;border:1px solid #087c80;border-radius:7px;background:#087c80;color:#fff;padding:10px 17px;min-height:44px;font:600 15px/1.4 system-ui,sans-serif;cursor:pointer;text-decoration:none;max-width:100%;white-space:normal}.button.wp-hide-pw{background:#fff;color:#05686c;border-color:#aebdca;padding:8px 12px;position:static}.button:disabled,input[type=submit]:disabled,button:disabled{opacity:.55;cursor:not-allowed}a:focus-visible,button:focus-visible,input:focus-visible,select:focus-visible{outline:3px solid #7665a9;outline-offset:3px}.message{border-inline-start:4px solid #b45309;background:#fff7ed;padding:12px}.step{margin:22px 0 0;text-align:start}.brendy-install-credit{margin-top:24px;padding-top:16px;border-top:1px solid #cbd8e2;color:#526477;font-size:13px}@media(max-width:782px){body{width:calc(100% - 24px);margin:16px auto}.form-table,.form-table tbody,.form-table tr,.form-table th,.form-table td{display:block;width:100%!important;box-sizing:border-box}.form-table th{padding:12px 0 4px}.form-table td{padding:0 0 12px}.form-table .password-input-wrapper{flex-basis:100%}.form-table .wp-pwd #pass1{padding:10px 12px}.form-table .hide-if-js{display:none}.no-js .form-table .hide-if-js{display:block}}@media(forced-colors:active){a:focus-visible,button:focus-visible,input:focus-visible,select:focus-visible{outline-color:Highlight}}html{background:#0b1724;color-scheme:dark}body{background:#102333;color:#e7f0f8;border-color:#355368}#logo,h1,h2{color:#e7f0f8}a{color:#68e0d5}.form-table p,.caps-warning,.brendy-install-credit{color:#a9bfce}.form-table input[type=text],.form-table input[type=email],.form-table input[type=password],.form-table select{background:#0d1d2b;color:#e7f0f8;border-color:#355368}.button,input[type=submit],button{background:#00cfc3;color:#082129;border-color:#00cfc3}.button.wp-hide-pw{background:#142c3d;color:#68e0d5;border-color:#355368}.message{background:#42282e;color:#ffd2d2;border-color:#995b64}.brendy-install-credit{border-color:#355368}a:focus-visible,button:focus-visible,input:focus-visible,select:focus-visible{outline-color:#68e0d5}@media(forced-colors:active){a:focus-visible,button:focus-visible,input:focus-visible,select:focus-visible{outline-color:Highlight}}</style>';
}
function brendy_install_native_style_tag( $tag, $handle ) {
    return 'install' === $handle ? $tag . brendy_install_native_head() : $tag;
}
function brendy_install_native_credit() {
    echo '<footer class="brendy-install-credit"><a href="https://brendigo.com/">Powered by Brendigo</a> · Brendy:CMS</footer>';
}
/** Exact site installer only; native controller continues normally. */
function brendy_install_native_prepare() {
    global $wpdb;
    if ( isset( $_SERVER['REQUEST_URI'] ) ) {
        $original = $_SERVER['REQUEST_URI'];
        $_SERVER['REQUEST_URI'] = brendy_install_core_request( $original, $_SERVER['SCRIPT_FILENAME'] ?? '' );
        register_shutdown_function( static function () use ( $original ) { $_SERVER['REQUEST_URI'] = $original; } );
    }
    $language = $_REQUEST['language'] ?? '';
    if ( '' === $language ) {
        $language = brendy_install_local_language( $language, get_available_languages() );
        if ( '' !== $language ) { $_REQUEST['language'] = $language; }
    }
    add_filter( 'gettext', 'brendy_install_native_label', PHP_INT_MAX, 3 );
    add_filter( 'style_loader_tag', 'brendy_install_native_style_tag', PHP_INT_MAX, 2 );
    // Retain the native fallback if the install style is not registered.
    add_filter( 'wp_admin_css', 'brendy_install_native_style_tag', PHP_INT_MAX, 2 );
    add_action( 'wp_print_scripts', 'brendy_install_native_credit', 10 );
    if ( '2' === ( $_GET['step'] ?? '0' ) && ! is_multisite() && ! is_blog_installed()
        && empty( $wpdb->error ) && brendy_install_new_posts_table( $wpdb ) ) {
        add_action( 'wp_install', 'brendy_install_starter_defaults', 10, 1 );
    }
}


/** Configuration bootstrap: independent of the upstream controller's writer. */
function brendy_install_database_script( $script, $root ) {
    if ( ! is_string( $script ) || ! is_string( $root ) || '' === $script || '' === $root ) { return false; }
    $actual = realpath( $script );
    $expected = realpath( rtrim( $root, '/\\' ) . '/wp-admin/setup-config.php' );
    return false !== $actual && false !== $expected && $actual === $expected;
}
function brendy_install_database_request_status( $method, array $get, array $request, array $post ) {
    if ( array_key_exists( 'step', $get ) && ( ! is_string( $get['step'] ) || ! in_array( $get['step'], array( '-1', '0', '1', '2' ), true ) ) ) { return 400; }
    if ( array_key_exists( 'language', $request ) && ! is_string( $request['language'] ) ) { return 400; }
    if ( '2' !== ( $get['step'] ?? '-1' ) ) { return 200; }
    if ( 'POST' !== $method ) { return 405; }
    if ( ! brendy_install_fields_valid( $method, $post, array( 'dbname', 'uname', 'pwd', 'dbhost', 'prefix' ), array( 'language', 'noapi' ) ) ) { return 400; }
    return 200;
}
/** The official configuration sample is retained; replace its required values once. */
function brendy_install_config_lines( array $lines, array $credentials, $prefix, array $secrets, $charset ) {
    $names = array( 'AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY', 'AUTH_SALT', 'SECURE_AUTH_SALT', 'LOGGED_IN_SALT', 'NONCE_SALT' );
    if ( ! is_string( $prefix ) || ! preg_match( '/^[a-z0-9_]+$/iD', $prefix ) || count( $secrets ) !== 8 || count( array_unique( $secrets ) ) !== 8 ) { return false; }
    $values = array();
    foreach ( array( 'DB_NAME', 'DB_USER', 'DB_PASSWORD', 'DB_HOST' ) as $name ) {
        if ( ! isset( $credentials[$name] ) || ! is_string( $credentials[$name] ) || str_contains( $credentials[$name], chr( 0 ) ) ) { return false; }
        $values[$name] = $credentials[$name];
    }
    foreach ( $names as $index => $name ) {
        if ( ! isset( $secrets[$index] ) || ! is_string( $secrets[$index] ) || ! preg_match( '/^[a-f0-9]{64}$/D', $secrets[$index] ) ) { return false; }
        $values[$name] = $secrets[$index];
    }
    if ( 'utf8mb4' === $charset || ! $charset ) { $values['DB_CHARSET'] = 'utf8mb4'; }
    $seen = array();
    foreach ( $lines as &$line ) {
        if ( str_starts_with( $line, '$table_prefix =' ) ) {
            if ( isset( $seen['prefix'] ) ) { return false; }
            $seen['prefix'] = true;
            $line = '$table_prefix = ' . var_export( $prefix, true ) . ";\r\n";
        } elseif ( preg_match( "/^define\\(\\s*'([A-Z_]+)',([ ]+)/", $line, $match ) && array_key_exists( $match[1], $values ) ) {
            $name = $match[1];
            if ( isset( $seen[$name] ) ) { return false; }
            $seen[$name] = true;
            $line = "define( '" . $name . "'," . $match[2] . var_export( $values[$name], true ) . " );\r\n";
        }
    }
    unset( $line );
    return count( $seen ) === count( $values ) + 1 ? $lines : false;
}
/** Match wp-load.php's root/parent lookup, including existing symlinks. */
function brendy_install_config_exists( $root ) {
    $root = rtrim( $root, '/\\' );
    $parent = dirname( $root );
    clearstatcache( true );
    return file_exists( $root . '/wp-config.php' ) || is_link( $root . '/wp-config.php' )
        || ( ! file_exists( $parent . '/wp-settings.php' ) && ( file_exists( $parent . '/wp-config.php' ) || is_link( $parent . '/wp-config.php' ) ) );
}
/** Provision only an unconfigured installation; no database mutations. */
function brendy_install_configure_database( $language ) {
    nocache_headers();
    header( 'Referrer-Policy: no-referrer' );
    $status = brendy_install_database_request_status( $_SERVER['REQUEST_METHOD'] ?? '', $_GET, $_REQUEST, $_POST );
    if ( 200 !== $status || '2' !== ( $_GET['step'] ?? '' ) ) { wp_die( 'Neispravan zahtjev za postavljanje baze.', 'Brendy:CMS', array( 'response' => 200 === $status ? 400 : $status ) ); }
    if ( brendy_install_config_exists( ABSPATH ) ) { wp_die( 'Konfiguracija baze već postoji. Postojeće datoteke i podatke nemojte brisati.', 'Brendy:CMS', array( 'response' => 409 ) ); }
    $language = brendy_install_local_language( preg_replace( '/[^a-zA-Z0-9_]/', '', $language ), get_available_languages() );
    if ( '' !== $language ) { load_default_textdomain( $language ); $GLOBALS['wp_locale'] = new WP_Locale(); }
    $credentials = array(
        'DB_NAME' => trim( wp_unslash( $_POST['dbname'] ) ),
        'DB_USER' => trim( wp_unslash( $_POST['uname'] ) ),
        'DB_PASSWORD' => brendy_install_database_password( $_POST['pwd'] ),
        'DB_HOST' => trim( wp_unslash( $_POST['dbhost'] ) ),
    );
    $prefix = trim( wp_unslash( $_POST['prefix'] ) );
    if ( ! preg_match( '/^[a-z0-9_]+$/iD', $prefix ) || '' === $credentials['DB_NAME'] || '' === $credentials['DB_USER'] || '' === $credentials['DB_HOST'] ) {
        wp_die( 'Provjerite podatke i prefiks tablica.', 'Brendy:CMS', array( 'response' => 400, 'back_link' => true ) );
    }
    foreach ( $credentials as $value ) { if ( str_contains( $value, chr( 0 ) ) ) { wp_die( 'Neispravan podatak baze.', 'Brendy:CMS', array( 'response' => 400 ) ); } }
    // Use the official wpdb connection and host parsing, without replacing the
    // bootstrap's global database object or changing any existing database rows.
    $probe = new wpdb( $credentials['DB_USER'], $credentials['DB_PASSWORD'], $credentials['DB_NAME'], $credentials['DB_HOST'] );
    $probe->suppress_errors( true );
    $probe->hide_errors();
    if ( ! $probe->db_connect( false ) || $probe->get_var( 'SELECT DATABASE()' ) !== $credentials['DB_NAME'] ) {
        wp_die( 'Veza s bazom nije uspostavljena. Provjerite podatke i dozvole korisnika baze.', 'Brendy:CMS', array( 'response' => 503, 'back_link' => true ) );
    }
    // Keep the native prefix check after restricting it to alphanumeric identifiers.
    $probe->query( "SELECT $prefix" );
    if ( ! $probe->last_error ) { wp_die( 'Prefiks tablica nije valjan.', 'Brendy:CMS', array( 'response' => 400, 'back_link' => true ) ); }
    $charset = $probe->charset;
    $probe->close();
    $directory = file_exists( ABSPATH . 'wp-config-sample.php' ) ? rtrim( ABSPATH, '/\\' ) : dirname( rtrim( ABSPATH, '/\\' ) );
    $sample = @file( $directory . '/wp-config-sample.php' );
    try { $keys = brendy_install_secrets(); } catch ( Throwable $error ) { wp_die( 'Sigurnosni ključevi nisu generirani.', 'Brendy:CMS', array( 'response' => 500 ) ); }
    $config = is_array( $sample ) ? brendy_install_config_lines( $sample, $credentials, $prefix, $keys, $charset ) : false;
    if ( false === $config ) { wp_die( 'Konfiguracijski predložak nije valjan. Provjerite izvornu distribuciju.', 'Brendy:CMS', array( 'response' => 500 ) ); }
    if ( brendy_install_config_exists( ABSPATH ) ) { wp_die( 'Konfiguracija je već stvorena. Postojeći podaci nisu izmijenjeni.', 'Brendy:CMS', array( 'response' => 409 ) ); }
    $install = 'install.php?language=' . rawurlencode( '' === $language ? 'en_US' : $language );
    if ( ! is_writable( $directory ) ) {
        brendy_install_header( 'Postavljanje baze podataka' );
        brendy_install_finish( '<h1>Ručno spremanje konfiguracije</h1><p>Spremite sljedeći sadržaj u konfiguracijsku datoteku na poslužitelju. Nemojte ga dijeliti.</p><label for="configuration-text">Konfiguracija baze</label><textarea autocomplete="off" spellcheck="false" id="configuration-text" readonly rows="15">' . esc_html( implode( '', $config ) ) . '</textarea><p class="step"><a class="button" href="' . esc_attr( $install ) . '">Pokreni instalaciju</a></p>' );
    }
    $written = brendy_install_write_config( $directory . '/wp-config.php', $config );
    brendy_install_header( 'Postavljanje baze podataka', $written ? 200 : 409 );
    if ( ! $written ) { brendy_install_finish( '<h1>Konfiguracija nije spremljena</h1><p>Provjerite dozvole mape i postoji li već konfiguracija. Postojeća datoteka nije prepisana.</p>' ); }
    brendy_install_finish( '<h1>Veza s bazom uspostavljena</h1><p>Konfiguracija je sigurno spremljena.</p><p class="step"><a class="button" href="' . esc_attr( $install ) . '">Pokreni instalaciju</a></p>' );
}
/** Brendy database setup presentation, separate from the byte-identical upstream controller. */
function brendy_install_database_form( $language, $autofocus = false ) {
    brendy_install_header( 'Postavljanje baze podataka' );
    echo '<h1>Postavljanje veze s bazom</h1>';
    ?>
<form method="post" action="setup-config.php?step=2">
	<p><?php echo 'Unesite podatke baze podataka koje ste dobili od pružatelja hostinga.'; ?></p>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><label for="dbname"><?php echo 'Naziv baze podataka'; ?></label></th>
			<td><input name="dbname" id="dbname" type="text" aria-describedby="dbname-desc" size="25" placeholder="brendy_cms"<?php echo $autofocus ? ' autofocus' : ''; ?> />
			<p id="dbname-desc"><?php _e( 'Naziv baze podataka za Brendy:CMS.' ); ?></p></td>
		</tr>
		<tr>
			<th scope="row"><label for="uname"><?php echo 'Korisničko ime baze'; ?></label></th>
			<td><input name="uname" id="uname" type="text" aria-describedby="uname-desc" size="25" placeholder="korisnik_baze" />
			<p id="uname-desc"><?php echo 'Korisnik baze podataka.'; ?></p></td>
		</tr>
		<tr>
			<th scope="row"><label for="pwd"><?php echo 'Lozinka baze'; ?></label></th>
			<td>
                <input name="pwd" id="pwd" type="password" aria-describedby="pwd-desc" autocomplete="off" spellcheck="false" />
				<p id="pwd-desc"><?php echo 'Unesite točnu lozinku baze podataka.'; ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="dbhost"><?php echo 'Poslužitelj baze'; ?></label></th>
			<td><input name="dbhost" id="dbhost" type="text" aria-describedby="dbhost-desc" size="25" value="localhost" />
			<p id="dbhost-desc">
			<?php
				/* translators: %s: localhost */
				echo 'Ako <code>localhost</code> ne radi, zatražite točnu adresu od pružatelja hostinga.';
			?>
			</p></td>
		</tr>
		<tr>
			<th scope="row"><label for="prefix"><?php echo 'Prefiks tablica'; ?></label></th>
			<td><input name="prefix" id="prefix" type="text" aria-describedby="prefix-desc" value="brendy_" size="25" />
			<p id="prefix-desc"><?php _e( 'Za više instalacija u istoj bazi odaberite različite prefikse tablica.' ); ?></p></td>
		</tr>
	</table>
		<?php
		if ( isset( $_GET['noapi'] ) ) {
			?>
<input name="noapi" type="hidden" value="1" /><?php } ?>
	<input type="hidden" name="language" value="<?php echo esc_attr( $language ); ?>" />
	<p class="step"><input name="submit" type="submit" value="<?php echo htmlspecialchars( 'Poveži bazu', ENT_QUOTES ); ?>" class="button button-large" /></p>
</form>
    <?php
    brendy_install_footer();
}

/** Respond only to the initial database setup steps; credentials use the dedicated service. */
function brendy_install_database_view( $step, $language ) {
    $language = brendy_install_local_language( preg_replace( '/[^a-zA-Z0-9_]/', '', $language ), get_available_languages() );
    if ( '' !== $language ) {
        load_default_textdomain( $language );
        $GLOBALS['wp_locale'] = new WP_Locale();
    }
    if ( '1' === $step ) {
        brendy_install_database_form( $language, ! wp_is_mobile() );
        exit;
    }
    $step_1 = 'setup-config.php?step=1';
    if ( isset( $_REQUEST['noapi'] ) ) { $step_1 .= '&noapi'; }
    if ( '' !== $language ) { $step_1 .= '&language=' . rawurlencode( $language ); }
    brendy_install_header( 'Postavljanje baze podataka' );
    ?>
<h1>Postavljanje baze podataka</h1>
<p>Dobro došli u Brendy:CMS. Prije početka pripremite podatke za povezivanje:</p>
<ol><li>Naziv baze podataka</li><li>Korisničko ime baze</li><li>Lozinku baze</li><li>Adresu poslužitelja baze</li><li>Prefiks tablica</li></ol>
<p>Sustav će pokušati sigurno stvoriti lokalnu konfiguraciju bez prepisivanja postojeće datoteke. Ako nemate podatke, obratite se pružatelju hostinga.</p>
<p class="step"><a href="<?php echo esc_attr( $step_1 ); ?>" class="button button-large"><?php echo 'Nastavi'; ?></a></p>
    <?php
    brendy_install_footer();
    exit;
}

/** Intercept the exact database installer before the official controller handles its request. */
function brendy_install_database_request_guard() {
    if ( ! brendy_install_database_script( $_SERVER['SCRIPT_FILENAME'] ?? '', ABSPATH ) ) { return; }
    nocache_headers();
    header( 'Referrer-Policy: no-referrer' );
    if ( brendy_install_config_exists( ABSPATH ) ) {
        wp_die( 'Konfiguracija baze već postoji. Postojeće datoteke i podatke nemojte brisati. Prije izmjena izradite sigurnosnu kopiju. <a href="install.php">Provjerite stanje instalacije</a>.', 'Brendy:CMS', array( 'response' => 409 ) );
    }
    if ( ! defined( 'WP_SETUP_CONFIG' ) || ! WP_SETUP_CONFIG ) { return; }
    $status = brendy_install_database_request_status( $_SERVER['REQUEST_METHOD'] ?? '', $_GET, $_REQUEST, $_POST );
    if ( 200 !== $status ) {
        if ( 405 === $status ) { header( 'Allow: POST' ); }
        header( 'X-Brendy-Database-Validation: rejected' );
        wp_die( 'Neispravan zahtjev za postavljanje baze.', 'Brendy:CMS', array( 'response' => $status, 'back_link' => true ) );
    }
    if ( '2' === ( $_GET['step'] ?? '' ) ) {
        header( 'X-Brendy-Database-Validation: service' );
        brendy_install_configure_database( $_REQUEST['language'] ?? '' );
    }
    brendy_install_database_view( $_GET['step'] ?? '-1', $_REQUEST['language'] ?? ( $GLOBALS['wp_local_package'] ?? '' ) );
}
