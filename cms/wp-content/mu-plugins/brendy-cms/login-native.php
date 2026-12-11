<?php
/** Brendigo — presentation only; credential handling remains in the core login controller. */
if ( ! defined( 'ABSPATH' ) ) { exit; }
function brendy_native_login_enabled( $action, $interim, $customize ) {
    return in_array( $action, array( 'login', 'lostpassword', 'retrievepassword', 'resetpass', 'rp', 'checkemail', 'register' ), true ) && ! $interim && ! $customize && brendy_clean_public_theme()
        && ! wp_is_recovery_mode() && apply_filters( 'brendy_use_native_login', true );
}
function brendy_native_login_render( $errors, $user_login, $redirect_to, $remember ) {
    $base = brendy_route_url( WPMU_PLUGIN_URL . '/brendy-cms/' );
    $code = $errors->get_error_code();
    $notice = ''; $success = false;
    if ( 'loggedout' === $code ) { $notice = 'Uspješno ste se odjavili.'; $success = true; }
    elseif ( 'test_cookie' === $code ) { $notice = 'Omogućite kolačiće u pregledniku i pokušajte ponovno.'; }
    elseif ( 'updated' === $code ) { $notice = 'Nadogradnja je završena. Ponovno se prijavite.'; $success = true; }
    elseif ( 'authorize_application' === $code ) { $notice = 'Prijavite se kako biste nastavili s autorizacijom.'; $success = true; }
    elseif ( $errors->has_errors() ) { $notice = 'Prijava nije uspjela. Provjerite podatke ili zatražite obnovu lozinke.'; }
    nocache_headers();
    ?><!doctype html>
<html lang="hr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex, nofollow"><title>Prijava u Brendy:CMS · Brendy:CMS</title><link rel="icon" type="image/svg+xml" href="<?php echo esc_url( $base . 'mark.svg' ); ?>"><link rel="stylesheet" href="<?php echo esc_url( $base . 'login-native.css' ); ?>"></head>
<body><?php if ( 'loggedout' === $code ) { ?><script>try{for(const key of Object.keys(sessionStorage)){if(key.includes('wp-autosave-'))sessionStorage.removeItem(key)}}catch(e){}</script><?php } ?><main class="access-shell"><div class="access-brand"><a href="<?php echo esc_url( home_url( '/' ) ); ?>"><img src="<?php echo esc_url( $base . 'brand.svg' ); ?>" alt="Brendy:CMS by Brendigo" width="270" height="84"></a></div><section class="access-panel" aria-labelledby="access-title"><p class="access-kicker">SIGURAN RADNI PROSTOR</p><h1 id="access-title">Prijava u Brendy:CMS</h1><p class="access-intro">Prijavite se svojim računom. Dostupne mogućnosti ovise o dodijeljenim ovlastima.</p>
<?php if ( '' !== $notice ) { ?><p id="access-notice" class="access-notice<?php echo $success ? ' is-success' : ''; ?>" role="<?php echo $success ? 'status' : 'alert'; ?>"><?php echo esc_html( $notice ); ?></p><?php } ?>
<form id="loginform" method="post" action="<?php echo esc_url( site_url( 'login', 'login_post' ) ); ?>"><label for="user_login">Korisničko ime ili e-adresa</label><input id="user_login" name="log" type="text" autocomplete="username" autocapitalize="off" required value="<?php echo esc_attr( is_string( $user_login ) ? $user_login : '' ); ?>"><label for="user_pass">Lozinka</label><input id="user_pass" name="pwd" type="password" autocomplete="current-password" required><label class="access-remember"><input type="checkbox" name="rememberme" value="forever" <?php checked( $remember ); ?>> Zapamti me na ovom uređaju</label><?php do_action( 'login_form' ); ?><input type="hidden" name="redirect_to" value="<?php echo esc_attr( brendy_route_url( $redirect_to ) ); ?>"><input type="hidden" name="testcookie" value="1"><button type="submit" id="brendy-submit">Prijavi se</button></form><a class="access-reset" href="<?php echo esc_url( wp_lostpassword_url() ); ?>">Zaboravili ste lozinku?</a><?php if ( get_option( 'users_can_register' ) ) { ?><a class="access-reset" href="<?php echo esc_url( wp_registration_url() ); ?>">Izradi račun</a><?php } ?></section><footer><a href="<?php echo esc_url( home_url( '/' ) ); ?>">Povratak na web-stranicu</a><a href="https://brendigo.com" rel="noopener">Powered by Brendigo</a></footer></main></body></html><?php
}

/** Native recovery views. The controller alone validates the reset key and changes passwords. */
function brendy_native_recovery_render( $mode, $errors, $value = '', $redirect = '', $key = '', $user = null, $email = '' ) {
    $views = array(
        'register' => array( 'Izrada računa', 'Unesite korisničko ime i e-adresu za svoj novi račun.' ),
        'registered' => array( 'Registracija završena', 'Provjerite e-poštu za upute za postavljanje lozinke i prijavu.' ),
        'request' => array( 'Obnova lozinke', 'Unesite korisničko ime ili e-adresu svojeg računa.' ),
        'reset' => array( 'Nova lozinka', 'Unesite novu, jedinstvenu lozinku i ponovite je.' ),
        'sent' => array( 'Provjerite e-poštu', 'Ako je zahtjev obrađen, primit ćete upute za obnovu lozinke. Provjerite i neželjenu poštu.' ),
        'done' => array( 'Lozinka je promijenjena', 'Sada se možete prijaviti novom lozinkom.' ),
    );
    if ( ! isset( $views[ $mode ] ) ) { return; }
    list( $title, $intro ) = $views[ $mode ];
    $base = brendy_route_url( WPMU_PLUGIN_URL . '/brendy-cms/' );
    $notice = '';
    if ( $errors->has_errors() ) {
        $code = $errors->get_error_code();
        if ( 'register' === $mode ) {
            $notice = 'Registracija nije uspjela. Provjerite korisničko ime i e-adresu ili zatražite obnovu lozinke.';
        } elseif ( 'request' === $mode ) {
            $notice = in_array( $code, array( 'invalidkey', 'expiredkey' ), true ) ? 'Poveznica nije valjana ili je istekla. Zatražite novu.' : 'Zahtjev nije obrađen. Provjerite unos ili se obratite administratoru.';
        } elseif ( 'reset' === $mode ) {
            $notice = 'password_reset_mismatch' === $code ? 'Lozinke se ne podudaraju.' : 'Lozinka nije prihvaćena. Provjerite unos i pokušajte ponovno.';
        }
    }
    nocache_headers();
    if ( ! headers_sent() ) { header( 'Referrer-Policy: no-referrer' ); }
    ?><!doctype html>
<html lang="hr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex, nofollow"><meta name="referrer" content="no-referrer"><title><?php echo esc_html( $title ); ?> · Brendy:CMS</title><link rel="icon" type="image/svg+xml" href="<?php echo esc_url( $base . 'mark.svg' ); ?>"><link rel="stylesheet" href="<?php echo esc_url( $base . 'login-native.css' ); ?>"></head><body><main class="access-shell"><div class="access-brand"><a href="<?php echo esc_url( home_url( '/' ) ); ?>"><img src="<?php echo esc_url( $base . 'brand.svg' ); ?>" alt="Brendy:CMS by Brendigo" width="270" height="84"></a></div><section class="access-panel" aria-labelledby="access-title"><p class="access-kicker">SIGURAN RADNI PROSTOR</p><h1 id="access-title"><?php echo esc_html( $title ); ?></h1><p class="access-intro"><?php echo esc_html( $intro ); ?></p>
<?php if ( '' !== $notice ) { ?><p class="access-notice" role="alert"><?php echo esc_html( $notice ); ?></p><?php } ?>
<?php if ( 'register' === $mode ) { ?><form id="registerform" name="registerform" method="post" action="<?php echo esc_url( site_url( 'login?action=register', 'login_post' ) ); ?>"><label for="user_login">Korisničko ime</label><input id="user_login" name="user_login" type="text" autocomplete="username" autocapitalize="off" required value="<?php echo esc_attr( is_string( $value ) ? $value : '' ); ?>"><label for="user_email">E-adresa</label><input id="user_email" name="user_email" type="email" autocomplete="email" required value="<?php echo esc_attr( is_string( $email ) ? $email : '' ); ?>"><?php do_action( 'register_form' ); ?><p id="reg_passmail">Upute za dovršetak registracije poslat ćemo na vašu e-adresu.</p><input type="hidden" name="redirect_to" value="<?php echo esc_attr( is_string( $redirect ) ? brendy_route_url( $redirect ) : '' ); ?>"><button id="wp-submit" name="wp-submit" type="submit">Izradi račun</button></form><a class="access-reset" href="<?php echo esc_url( wp_lostpassword_url() ); ?>">Zaboravili ste lozinku?</a>
<?php } elseif ( 'request' === $mode ) { ?><form id="lostpasswordform" method="post" action="<?php echo esc_url( site_url( 'login?action=lostpassword', 'login_post' ) ); ?>"><label for="user_login">Korisničko ime ili e-adresa</label><input id="user_login" name="user_login" type="text" autocomplete="username" autocapitalize="off" required value="<?php echo esc_attr( is_string( $value ) ? $value : '' ); ?>"><?php do_action( 'lostpassword_form' ); ?><input type="hidden" name="redirect_to" value="<?php echo esc_attr( is_string( $redirect ) ? brendy_route_url( $redirect ) : '' ); ?>"><button type="submit">Zatraži obnovu lozinke</button></form>
<?php } elseif ( 'reset' === $mode ) { ?><form id="resetpassform" method="post" action="<?php echo esc_url( site_url( 'login?action=resetpass', 'login_post' ) ); ?>"><label for="pass1">Nova lozinka</label><input id="pass1" name="pass1" type="password" autocomplete="new-password" required><label for="pass2">Ponovite novu lozinku</label><input id="pass2" name="pass2" type="password" autocomplete="new-password" required><?php do_action( 'resetpass_form', $user ); ?><input type="hidden" name="rp_key" value="<?php echo esc_attr( $key ); ?>"><button type="submit">Spremi novu lozinku</button></form><?php } ?>
<a class="access-reset" href="<?php echo esc_url( site_url( 'login', 'login' ) ); ?>">Povratak na prijavu</a></section><footer><a href="<?php echo esc_url( home_url( '/' ) ); ?>">Povratak na web-stranicu</a><a href="https://brendigo.com" rel="noopener noreferrer">Powered by Brendigo</a></footer></main></body></html><?php
}


// Production presentation uses upstream login forms and hooks. Keep the existing
// renderer functions available to integrations but never replace core execution.
function brendy_core_login_title( $action, $checkemail = '' ) {
    $titles = array( 'login' => 'Prijava u Brendy:CMS', 'lostpassword' => 'Obnova lozinke', 'retrievepassword' => 'Obnova lozinke', 'resetpass' => 'Nova lozinka', 'rp' => 'Nova lozinka', 'register' => 'Izrada računa', 'checkemail' => 'Provjerite e-poštu' );
    return 'checkemail' === $action && 'registered' === $checkemail ? 'Registracija završena' : ( $titles[$action] ?? '' );
}
function brendy_core_login_presentation_enabled( $action ) {
    return brendy_native_login_enabled( $action, isset( $_REQUEST['interim-login'] ), isset( $_REQUEST['customize-login'] ) );
}
function brendy_core_login_classes( $classes, $action ) {
    if ( brendy_core_login_presentation_enabled( $action ) ) { $classes[] = 'brendy-access'; }
    return $classes;
}
function brendy_core_login_message( $message ) {
    $action = $GLOBALS['action'] ?? '';
    if ( ! brendy_core_login_presentation_enabled( $action ) ) { return $message; }
    $title = brendy_core_login_title( $action, $_GET['checkemail'] ?? '' );
    // On the completed reset response the native confirmation notice is authoritative.
    if ( in_array( $action, array( 'resetpass', 'rp' ), true ) && did_action( 'after_password_reset' ) ) { $title = 'Lozinka je promijenjena'; }
    return '<h2 class="brendy-access-title">' . esc_html( $title ) . '</h2>' . $message;
}
// The native delayed focus routine clears user_pass after 200 ms when a
// username is already present. Do not erase a user's retry or autofilled
// password. Leave standard focus handling unchanged on compatibility screens.
function brendy_core_login_autofocus( $enabled ) {
    return 'login' === ( $GLOBALS['action'] ?? '' ) && brendy_core_login_presentation_enabled( 'login' ) ? false : $enabled;
}
// Keep the Croatian registration entry and form labels consistent with the
// Brendy access screens without replacing native links or registration logic.
// Restrict the filter to the actual login controller and its default domain.
function brendy_core_registration_labels( $translated, $original, $domain ) {
    if ( 'default' !== $domain || 'wp-login.php' !== ( $GLOBALS['pagenow'] ?? '' ) ) { return $translated; }
    $action = $GLOBALS['action'] ?? '';
    if ( ! in_array( $action, array( 'login', 'lostpassword', 'retrievepassword', 'resetpass', 'rp', 'register' ), true ) || ! brendy_core_login_presentation_enabled( $action ) ) { return $translated; }
    $labels = array( 'Register' => 'Izradi račun' );
    if ( 'register' === $action ) {
        $labels['Registration Form'] = 'Izrada računa';
        $labels['Register For This Site'] = 'Izradite korisnički račun';
        $labels['Registration confirmation will be emailed to you.'] = 'Potvrdu registracije primit ćete e-poštom.';
    }
    return $labels[$original] ?? $translated;
}
function brendy_register_core_login_presentation() {
    add_filter( 'gettext', 'brendy_core_registration_labels', 100, 3 );
    add_filter( 'enable_login_autofocus', 'brendy_core_login_autofocus', 20 );
    add_filter( 'login_body_class', 'brendy_core_login_classes', 20, 2 );
    add_filter( 'login_message', 'brendy_core_login_message', 20 );
}
