<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
/** Keep the existing public endpoint policy outside the official core files. */
function brendy_blocked_legacy_script( $script, $root ) {
    if ( ! is_string( $script ) || '' === $script || ! is_string( $root ) || '' === $root ) { return false; }
    $normalize = static function ( $path ) {
        $resolved = realpath( $path );
        $path = str_replace( chr( 92 ), '/', false === $resolved ? $path : $resolved );
        return 'Windows' === PHP_OS_FAMILY ? strtolower( $path ) : $path;
    };
    $script = $normalize( $script );
    $root = rtrim( $normalize( $root ), '/' );
    foreach ( array( 'wp-mail.php', 'wp-trackback.php', 'wp-links-opml.php' ) as $entry ) {
        if ( $script === $root . '/' . $entry ) { return true; }
    }
    return false;
}
if ( brendy_blocked_legacy_script( $_SERVER['SCRIPT_FILENAME'] ?? '', ABSPATH ) ) {
    http_response_code( 404 );
    header( 'Cache-Control: no-store' );
    exit;
}
/** Preserve the upstream fatal-error lifecycle and its technical support
 * links. Branding is additive; early bootstrap failures retain core fallback. */
add_filter( 'wp_php_error_message', static function ( $message ) {
    return $message . '<p><a href="https://brendigo.com" rel="noopener noreferrer">Brendy:CMS by Brendigo</a></p>';
}, 1 );

/** Return a transport status before the native XML-RPC dispatcher executes. */
function brendy_xmlrpc_request_status( $enabled, $method, $rsd ) {
    if ( '1' !== (string) $enabled ) { return 404; }
    if ( $rsd ) { return 'GET' === $method ? 200 : 405; }
    return 'POST' === $method ? 200 : 405;
}
add_action( 'wp_loaded', static function () {
    if ( ! defined( 'XMLRPC_REQUEST' ) || ! XMLRPC_REQUEST ) { return; }
    $rsd = isset( $_GET['rsd'] );
    $status = brendy_xmlrpc_request_status( get_option( 'brendy_xmlrpc_enabled', '0' ), $_SERVER['REQUEST_METHOD'] ?? '', $rsd );
    nocache_headers();
    // Never enable the deprecated raw request/response logging in core.
    $GLOBALS['xmlrpc_logging'] = false;
    if ( 200 === $status ) { return; }
    if ( 405 === $status ) { header( 'Allow: ' . ( $rsd ? 'GET' : 'POST' ) ); }
    status_header( $status );
    exit;
}, PHP_INT_MAX );

// Registration follows core site/network settings (disabled by default on new installations).
// Comment visibility, moderation, registration and post-type support follow core settings.
// Remote publishing is opt-in. Pingbacks remain disabled independently.
add_filter( 'pre_option_default_ping_status', static function () { return 'closed'; }, 99 );
add_filter( 'pings_open', '__return_false', 99 );
add_filter( 'xmlrpc_enabled', static function ( $enabled ) {
    return $enabled && '1' === (string) get_option( 'brendy_xmlrpc_enabled', '0' );
}, 99 );
add_filter( 'xmlrpc_methods', static function ( $methods ) {
    if ( '1' !== (string) get_option( 'brendy_xmlrpc_enabled', '0' ) ) { return array(); }
    unset( $methods['pingback.ping'], $methods['pingback.extensions.getPingbacks'] );
    return $methods;
}, PHP_INT_MAX );
/** Remove only our local authentication entries; never discard an unrelated external link. */
function brendy_local_auth_menu_url( $url ) {
    if ( ! is_string( $url ) || '' === $url ) { return false; }
    $parts = wp_parse_url( $url );
    if ( ! is_array( $parts ) || empty( $parts['path'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) || ( isset( $parts['scheme'] ) && ! in_array( strtolower( $parts['scheme'] ), array( 'http', 'https' ), true ) ) ) { return false; }
    foreach ( array( get_option( 'siteurl' ), get_option( 'home' ) ) as $base_url ) {
        $base = wp_parse_url( $base_url );
        if ( ! is_array( $base ) || empty( $base['host'] ) ) { continue; }
        if ( isset( $parts['host'] ) && ( 0 !== strcasecmp( $parts['host'], $base['host'] ) || ( $parts['port'] ?? null ) !== ( $base['port'] ?? null ) ) ) { continue; }
        $root = rtrim( $base['path'] ?? '', '/' );
        $path = $parts['path'];
        if ( 0 !== strpos( $path, $root . '/' ) ) { continue; }
        if ( preg_match( '#^(?:wp-login\.php|wp-signup\.php|wp-activate\.php|login|register)/?$#iD', substr( $path, strlen( $root ) + 1 ) ) ) { return true; }
    }
    return false;
}
add_filter( 'wp_nav_menu_objects', static function ( $items ) {
    if ( get_option( 'users_can_register' ) || is_multisite() ) { return $items; }
    return array_filter( $items, static function ( $item ) { return ! brendy_local_auth_menu_url( $item->url ?? '' ); } );
}, 99 );
/** Administrative privilege only. Authentication, cookie validation and application
 * passwords must use the standard core contracts for all existing roles. */
function brendy_account_allowed( $id ) {
    return $id > 0 && ( user_can( $id, 'manage_options' ) || ( is_multisite() && is_super_admin( $id ) ) );
}

// Keep neutral administration aliases under the same TLS policy as upstream wp-admin.
// These hooks run before credential handling and after the core validates an auth cookie.
function brendy_alias_tls_target( $uri, $site_url ) {
    if ( ! is_string( $uri ) || ! str_starts_with( $uri, '/' ) || str_starts_with( $uri, '//' ) || preg_match( '/[\x00-\x20\x7f]/', $uri ) || str_contains( $uri, chr( 92 ) ) ) { return null; }
    $site = parse_url( $site_url );
    if ( ! is_array( $site ) || empty( $site['host'] ) || ! in_array( $site['scheme'] ?? '', array( 'http', 'https' ), true ) || isset( $site['user'] ) || isset( $site['pass'] ) ) { return null; }
    return 'https://' . $site['host'] . ( isset( $site['port'] ) ? ':' . $site['port'] : '' ) . $uri;
}
function brendy_require_alias_tls() {
    if ( ! is_admin() || is_ssl() ) { return; }
    $uri = $_SERVER['REQUEST_URI'] ?? '';
    // Core continues to own the canonical wp-admin redirect.
    $path = is_string( $uri ) ? parse_url( $uri, PHP_URL_PATH ) : null;
    // Do not mistake a query parameter containing wp-admin for a canonical path.
    $site_path = parse_url( get_option( 'siteurl' ), PHP_URL_PATH );
    $core_admin = rtrim( is_string( $site_path ) ? $site_path : '', '/' ) . '/wp-admin';
    if ( is_string( $path ) && ( $path === $core_admin || str_starts_with( $path, $core_admin . '/' ) ) ) { return; }
    $target = brendy_alias_tls_target( $uri, get_option( 'siteurl' ) );
    if ( null === $target ) { wp_die( 'Neispravna adresa administracije.', 'Brendy:CMS', array( 'response' => 400 ) ); return; }
    wp_redirect( $target );
    exit;
}
add_filter( 'secure_auth_redirect', static function ( $secure ) {
    if ( $secure ) { brendy_require_alias_tls(); }
    return $secure;
}, PHP_INT_MAX );
add_action( 'auth_redirect', static function ( $user_id ) {
    if ( ! is_ssl() && get_user_option( 'use_ssl', $user_id ) ) { brendy_require_alias_tls(); }
}, 1 );

// Apply the Brendy sender only when the caller supplied no From header.
// Preserve caller headers and allow normal wp_mail_from/SMTP filters to override it.
function brendy_default_mail_sender( $args ) {
    if ( ! is_array( $args ) ) { return $args; }
    $headers = $args['headers'] ?? '';
    if ( ! is_string( $headers ) && ! is_array( $headers ) ) { return $args; }
    $lines = is_array( $headers ) ? $headers : explode( "\n", str_replace( "\r\n", "\n", $headers ) );
    foreach ( $lines as $header ) {
        if ( ! is_string( $header ) || preg_match( '/^\s*From\s*:/i', $header ) ) { return $args; }
    }
    $host = wp_parse_url( network_home_url(), PHP_URL_HOST );
    if ( ! is_string( $host ) ) { return $args; }
    if ( str_starts_with( $host, 'www.' ) ) { $host = substr( $host, 4 ); }
    $email = 'brendy@' . $host;
    if ( ! is_email( $email ) ) { return $args; }
    $lines[] = 'From: Brendy:CMS by Brendigo <' . $email . '>';
    $args['headers'] = $lines;
    return $args;
}
add_filter( 'wp_mail', 'brendy_default_mail_sender', 1 );

// Maintain existing cookie identity without altering upstream bootstrap.
function brendy_cookie_identity() {
    if ( ! defined( 'COOKIEHASH' ) ) {
        $siteurl = get_site_option( 'siteurl' );
        define( 'COOKIEHASH', $siteurl ? md5( $siteurl ) : '' );
    }
    foreach ( array(
        'USER_COOKIE' => 'brendy_user_' . COOKIEHASH,
        'PASS_COOKIE' => 'brendy_pass_' . COOKIEHASH,
        'AUTH_COOKIE' => 'brendy_auth_' . COOKIEHASH,
        'SECURE_AUTH_COOKIE' => 'brendy_secure_' . COOKIEHASH,
        'LOGGED_IN_COOKIE' => 'brendy_session_' . COOKIEHASH,
        'TEST_COOKIE' => 'brendy_test_cookie',
        'RECOVERY_MODE_COOKIE' => 'brendy_recovery_' . COOKIEHASH,
    ) as $constant => $value ) {
        if ( ! defined( $constant ) ) { define( $constant, $value ); }
    }
    // Preserve native multisite path and domain rules.
    if ( ! is_multisite() && ! defined( 'ADMIN_COOKIE_PATH' ) ) {
        $path = defined( 'SITECOOKIEPATH' ) ? SITECOOKIEPATH : (string) preg_replace( '|https?://[^/]+|i', '', get_option( 'siteurl' ) . '/' );
        define( 'ADMIN_COOKIE_PATH', $path . 'admin' );
    }
    if ( ! defined( 'PLUGINS_COOKIE_PATH' ) ) {
        $path = (string) preg_replace( '|https?://[^/]+|i', '', WP_PLUGIN_URL );
        define( 'PLUGINS_COOKIE_PATH', preg_replace( '#/wp-content/plugins(?=/|$)#', '/cms-assets/content/plugins', $path ) );
    }
    if ( ! defined( 'WP_DEFAULT_THEME' ) ) { define( 'WP_DEFAULT_THEME', 'brendy-starter' ); }
}
add_action( 'muplugins_loaded', 'brendy_cookie_identity', PHP_INT_MAX );

// Run before upstream vars.php initializes the screen globals.
function brendy_normalize_script_alias() {
	// Resolve branded administration aliases for internal screen detection only.
	// The public request URI remains unchanged.
	if ( ! empty( $_SERVER['SCRIPT_FILENAME'] ) && ! empty( $_SERVER['PHP_SELF'] ) && defined( 'ABSPATH' ) ) {
		$brendy_script = str_replace( '\\', '/', $_SERVER['SCRIPT_FILENAME'] );
		$brendy_root = str_replace( '\\', '/', ABSPATH );
		if ( str_starts_with( $brendy_script, $brendy_root . 'wp-admin/' ) ) {
			// Match the executed script suffix, not an ancestor directory called admin.
			$brendy_relative = substr( $brendy_script, strlen( $brendy_root . 'wp-admin/' ) );
			$brendy_self     = $_SERVER['PHP_SELF'];
			$brendy_suffix   = '/admin/' . $brendy_relative;
			$brendy_pathinfo = $_SERVER['PATH_INFO'] ?? '';
			if ( is_string( $brendy_pathinfo ) && '' !== $brendy_pathinfo && str_ends_with( $brendy_self, $brendy_pathinfo ) ) {
				$brendy_self = substr( $brendy_self, 0, -strlen( $brendy_pathinfo ) );
			} else {
				$brendy_pathinfo = '';
			}
			// Directory aliases can execute index.php without including it in PHP_SELF.
			$brendy_suffixes = array( $brendy_suffix );
			if ( 'index.php' === basename( $brendy_relative ) ) {
				$brendy_suffixes[] = substr( $brendy_suffix, 0, -strlen( 'index.php' ) );
			}
			foreach ( $brendy_suffixes as $brendy_alias ) {
				if ( str_ends_with( $brendy_self, $brendy_alias ) ) {
					$_SERVER['PHP_SELF'] = substr( $brendy_self, 0, -strlen( $brendy_alias ) ) . '/wp-admin/' . substr( $brendy_alias, strlen( '/admin/' ) ) . $brendy_pathinfo;
					break;
				}
			}
		} elseif ( $brendy_script === $brendy_root . 'wp-login.php' ) {
			$_SERVER['PHP_SELF'] = preg_replace( '#/login/?$#', '/wp-login.php', $_SERVER['PHP_SELF'] );
		}
	}
    if ( isset( $_SERVER['PHP_SELF'] ) ) { $GLOBALS['PHP_SELF'] = $_SERVER['PHP_SELF']; }
}
add_action( 'muplugins_loaded', 'brendy_normalize_script_alias', -PHP_INT_MAX );


// Reject invalid reset request shapes before the upstream controller reaches
// wp_unslash, strpos, trim or hash_equals. Never validate the token ourselves:
// check_password_reset_key and reset_password remain the core's responsibility.
function brendy_reset_request_shape_valid( array $get, array $post, array $cookies, $cookie_name, $legacy_cookie_name ) {
    if ( isset( $get['key'] ) || isset( $get['login'] ) ) {
        if ( ! isset( $get['key'], $get['login'] ) || ! is_string( $get['key'] ) || ! is_string( $get['login'] ) ) { return false; }
    }
    foreach ( array( $cookie_name, $legacy_cookie_name ) as $name ) {
        if ( isset( $cookies[$name] ) && ! is_string( $cookies[$name] ) ) { return false; }
    }
    if ( isset( $post['pass1'] ) || isset( $post['pass2'] ) || isset( $post['rp_key'] ) ) {
        foreach ( array( 'pass1', 'pass2', 'rp_key' ) as $field ) {
            if ( ! isset( $post[$field] ) || ! is_string( $post[$field] ) ) { return false; }
        }
    }
    return true;
}
add_action( 'login_init', static function () {
    // Core has already selected the effective action (including key links).
    $action = $GLOBALS['action'] ?? '';
    if ( ! in_array( $action, array( 'resetpass', 'rp' ), true ) ) { return; }
    if ( ! headers_sent() ) { header( 'Referrer-Policy: no-referrer' ); }
    if ( ! brendy_reset_request_shape_valid( $_GET, $_POST, $_COOKIE, 'wp-resetpass-' . COOKIEHASH, 'brendy_reset_' . COOKIEHASH ) ) {
        nocache_headers();
        wp_safe_redirect( site_url( 'wp-login.php?action=lostpassword&error=invalidkey', 'login' ) );
        exit;
    }
}, 1 );


// Keep in-flight reset links usable during the transition to upstream cookie names.
// The upstream controller still validates the migrated value against the database.
add_action( 'login_init', static function () {
    $action = $GLOBALS['action'] ?? '';
    if ( ! in_array( $action, array( 'resetpass', 'rp' ), true ) || headers_sent() ) { return; }
    $legacy = 'brendy_reset_' . COOKIEHASH;
    $native = 'wp-resetpass-' . COOKIEHASH;
    if ( ! isset( $_COOKIE[$legacy] ) || ! is_string( $_COOKIE[$legacy] ) ) { return; }
    $uri = $_SERVER['REQUEST_URI'] ?? '';
    $path = is_string( $uri ) ? explode( '?', $uri, 2 )[0] : '';
    if ( ! str_starts_with( $path, '/' ) || str_starts_with( $path, '//' ) || preg_match( '/[\x00-\x20\x7f;,]/', $path ) || str_contains( $path, chr(92) ) ) { return; }
    if ( ! isset( $_COOKIE[$native] ) && ! isset( $_GET['key'], $_GET['login'] ) ) {
        $_COOKIE[$native] = $_COOKIE[$legacy];
        setcookie( $native, wp_unslash( $_COOKIE[$legacy] ), 0, $path, COOKIE_DOMAIN, is_ssl(), true );
    }
    setcookie( $legacy, '', time() - YEAR_IN_SECONDS, $path, COOKIE_DOMAIN, is_ssl(), true );
    unset( $_COOKIE[$legacy] );
}, 2 );

function brendy_secure_login_alias( $redirect, $site_url, $secure ) {
    if ( ! $secure || ! is_string( $redirect ) ) { return $redirect; }
    $site = parse_url( $site_url );
    $dest = parse_url( $redirect );
    if ( ! is_array( $site ) || ! is_array( $dest ) || empty( $site['host'] ) || isset( $dest['user'] ) || isset( $dest['pass'] ) ) { return $redirect; }
    if ( isset( $dest['scheme'] ) && ! in_array( $dest['scheme'], array( 'http', 'https' ), true ) ) { return $redirect; }
    if ( isset( $dest['host'] ) && ( 0 !== strcasecmp( $dest['host'], $site['host'] ) || ( $dest['port'] ?? null ) !== ( $site['port'] ?? null ) ) ) { return $redirect; }
    $path = $dest['path'] ?? '';
    $admin = rtrim( $site['path'] ?? '', '/' ) . '/admin';
    if ( $path !== $admin && ! str_starts_with( $path, $admin . '/' ) ) { return $redirect; }
    $uri = $path . ( isset( $dest['query'] ) ? '?' . $dest['query'] : '' );
    $target = brendy_alias_tls_target( $uri, $site_url );
    return null === $target ? $redirect : $target . ( isset( $dest['fragment'] ) ? '#' . $dest['fragment'] : '' );
}
add_filter( 'login_redirect', static function ( $redirect, $requested, $user ) {
    return $user instanceof WP_User ? brendy_secure_login_alias( $redirect, get_option( 'siteurl' ), force_ssl_admin() || get_user_option( 'use_ssl', $user->ID ) ) : $redirect;
}, 20, 3 );


// The existing dashboard presentation already directs plain administrator visits
// to the Brendy workspace. Resolve that exact destination on successful login,
// before core's admin-email confirmation and safe redirect. Preserve deep links,
// network/site selection, interim login, reauthentication and other user roles.
function brendy_plain_login_destination( $redirect, $requested, $admin, $workspace, $eligible ) {
    if ( ! $eligible || ! is_string( $redirect ) || ! is_string( $requested ) ) { return $redirect; }
    $defaults = array( '', 'wp-admin/', $admin, rtrim( $admin, '/' ) );
    return in_array( $redirect, $defaults, true ) && in_array( $requested, $defaults, true ) ? $workspace : $redirect;
}
add_filter( 'login_redirect', static function ( $redirect, $requested, $user ) {
    if ( ! $user instanceof WP_User || ! user_can( $user->ID, 'manage_options' ) || is_multisite()
        || isset( $_REQUEST['interim-login'] ) || isset( $_REQUEST['customize-login'] )
        || ! empty( $_REQUEST['reauth'] ) || wp_is_recovery_mode()
        || ! function_exists( 'brendy_workspace_url' ) ) { return $redirect; }
    return brendy_plain_login_destination( $redirect, $requested, admin_url(), brendy_workspace_url(), true );
}, 15, 3 );
