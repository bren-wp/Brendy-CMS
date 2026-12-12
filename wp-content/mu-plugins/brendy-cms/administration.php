<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
/** Minimal branded navigation; never block direct access to upstream legal information. */
function brendy_hidden_admin_pages() {
    return array( 'about.php', 'credits.php', 'freedoms.php', 'privacy.php', 'contribute.php' );
}
function brendy_prune_admin_menu() {
    foreach ( brendy_hidden_admin_pages() as $page ) {
        remove_menu_page( $page );
        foreach ( array( 'tools.php', 'options-general.php', 'index.php', 'link-manager.php', 'settings.php' ) as $parent ) { remove_submenu_page( $parent, $page ); }
    }
    // Native ZIP upload remains available under the installed themes and plugins sections.
    global $submenu;
    foreach ( array( 'plugins.php' => 'plugin-install.php', 'themes.php' => 'theme-install.php' ) as $parent => $target ) {
        if ( empty( $submenu[ $parent ] ) ) { continue; }
        foreach ( $submenu[ $parent ] as &$entry ) {
            if ( isset( $entry[2] ) && $target === $entry[2] ) { $entry[0] = 'plugin-install.php' === $target ? 'Učitaj dodatak (ZIP)' : 'Učitaj temu (ZIP)'; }
        }
        unset( $entry );
    }
}
add_action( 'admin_menu', 'brendy_prune_admin_menu', 9999 );
add_action( 'network_admin_menu', 'brendy_prune_admin_menu', 9999 );
add_action( 'admin_init', static function () {
    global $pagenow;
    // Hidden promotional menu entries are presentation only. Direct requests to
    // upstream attribution, privacy and release information retain core authorization.
    $action = isset( $_REQUEST['action'] ) && is_string( $_REQUEST['action'] ) ? $_REQUEST['action'] : '';
    if ( 'update.php' === $pagenow && in_array( $action, array( 'install-plugin', 'install-theme' ), true ) ) { wp_die( 'Koristite vlastiti ZIP paket.', 'Brendy:CMS', array( 'response' => 403 ) ); }
    // Privacy export/erasure must reach core handlers and their capability/nonce checks.
    if ( wp_doing_ajax() && in_array( $action, array( 'query-themes', 'install-theme', 'install-plugin', 'search-install-plugins', 'get-community-events', 'fetch-list' ), true ) ) {
        // fetch-list is shared by installed item lists; do not block those requests.
        if ( 'fetch-list' === $action ) { return; }
        wp_send_json_error( array( 'message' => 'Ova mogućnost nije dostupna.' ), 403 );
    }
}, 1 );
// Scope the local ZIP presentation policy to the native Import screen.
// A nonempty, translated empty catalogue short-circuits the stock remote
// fetch, while registered importers and their callbacks remain core-owned.
add_action( 'load-import.php', static function () {
    $key = 'popular_importers_' . md5( get_user_locale() . wp_get_wp_version() );
    add_filter( 'pre_site_transient_' . $key, static function () {
        return array( 'translated' => true, 'importers' => array() );
    }, 99 );
    add_filter( 'gettext', static function ( $translated, $original, $domain ) {
        if ( 'default' !== $domain ) { return $translated; }
        static $labels = array(
            'Overview' => 'Uvoz sadržaja',
            'This screen lists links to plugins to import data from blogging/content management platforms. Choose the platform you want to import from, and click Install Now when you are prompted in the popup window. If your platform is not listed, click the link to search the plugin directory for other importer plugins to see if there is one for your platform.' => 'Odaberite instalirani alat za uvoz. Ako potreban alat nije dostupan, učitajte njegov kompatibilni ZIP paket u upravitelju dodataka i aktivirajte ga.',
            'In previous versions of WordPress, all importers were built-in. They have been turned into plugins since most people only use them once or infrequently.' => 'Prije uvoza izradite sigurnosnu kopiju.',
            'If you have posts or comments in another system, WordPress can import those into this site. To get started, choose a system to import from below:' => 'Odaberite instalirani alat za prijenos sadržaja u Brendy:CMS.',
            'No importers are available.' => 'Nema aktivnih alata za uvoz sadržaja.',
            'If the importer you need is not listed, <a href="%s">search the plugin directory</a> to see if an importer is available.' => 'Ako potreban alat nije naveden, učitajte kompatibilni ZIP dodatak.',
        );
        return $labels[$original] ?? $translated;
    }, 1000, 3 );
    add_action( 'import_filters', static function () {
        if ( ! current_user_can( 'install_plugins' ) ) { return; }
        echo '<p><a class="button" href="' . esc_url( network_admin_url( 'plugin-install.php?tab=upload' ) ) . '">Učitaj kompatibilni ZIP dodatak</a></p>';
    } );
} );
/** Catalogue UI policy must not intercept developer APIs in unrelated requests.
 * Preserve an earlier provider's result and all package detail/update operations. */
function brendy_catalog_ui_result( $result, $action, $kind, $screen ) {
    if ( false !== $result ) { return $result; }
    $actions = array( 'plugins' => array( 'query_plugins', 'hot_tags', 'hot_categories' ), 'themes' => array( 'query_themes', 'hot_tags', 'feature_list' ) );
    $screens = array( 'plugins' => 'plugin-install.php', 'themes' => 'theme-install.php' );
    if ( ! isset( $screens[$kind] ) || $screens[$kind] !== $screen || ! in_array( $action, $actions[$kind], true ) ) { return $result; }
    return new WP_Error( 'brendy_catalog_disabled', 'Javni katalog paketa nije dostupan.' );
}
add_filter( 'plugins_api', static function ( $result, $action ) {
    global $pagenow;
    return brendy_catalog_ui_result( $result, $action, 'plugins', $pagenow );
}, 99, 2 );
add_filter( 'themes_api', static function ( $result, $action ) {
    global $pagenow;
    return brendy_catalog_ui_result( $result, $action, 'themes', $pagenow );
}, 99, 2 );
/** Keep core ZIP upload forms and their nonce/capability checks. Remove only
 * known stock catalogue tabs, not third-party registered tabs or details APIs. */
function brendy_local_plugin_tabs( $tabs ) {
    if ( ! isset( $tabs['upload'] ) ) { return $tabs; }
    $upload = $tabs['upload'];
    foreach ( array( 'search', 'beta', 'featured', 'popular', 'recommended', 'favorites', 'new', 'upload' ) as $key ) { unset( $tabs[$key] ); }
    return array( 'upload' => $upload ) + $tabs;
}
add_filter( 'install_plugins_tabs', 'brendy_local_plugin_tabs', 99 );
add_action( 'admin_head-plugin-install.php', static function () {
    // The upload tab already renders its own native form; the stock Browse
    // Plugins toggle would switch back to the intentionally unavailable catalogue.
    echo '<style id="brendy-plugin-upload-ui">.plugin-install-tab-upload > .upload-view-toggle{display:none!important}</style>';
} );
add_action( 'admin_head-theme-install.php', static function () {
    // Keep the native form accessible even without catalogue JavaScript. The
    // server-side catalogue restrictions and upload handlers are unchanged.
    $upload = current_user_can( 'upload_themes' ) ? 'block' : 'none';
    echo '<style id="brendy-theme-upload-ui">.wrap > .upload-theme{display:' . $upload . '!important}.wrap > .wp-filter,.wrap > .theme-browser,.wrap > .theme-install-overlay,.wrap > .no-themes,.wrap > .spinner,.wrap > .upload-view-toggle{display:none!important}</style>';
} );

// Keep native help tabs and contextual documentation, including extension help.
add_action( 'wp_dashboard_setup', static function () { remove_meta_box( 'dashboard_secondary', 'dashboard', 'side' ); }, 10000 );
add_action( 'wp_network_dashboard_setup', static function () { remove_meta_box( 'dashboard_primary', 'dashboard-network', 'side' ); remove_meta_box( 'dashboard_secondary', 'dashboard-network', 'side' ); }, 10000 );
add_action( 'wp_user_dashboard_setup', static function () { remove_meta_box( 'dashboard_primary', 'dashboard-user', 'side' ); remove_meta_box( 'dashboard_secondary', 'dashboard-user', 'side' ); }, 10000 );
add_action( 'in_admin_header', static function () {
    if ( ! current_user_can( 'manage_options' ) ) { return; }
    $screen = get_current_screen();
    $shop = function_exists( 'brendy_shop_native_screen' ) && brendy_shop_native_screen( $screen->id ?? '', class_exists( 'WooCommerce', false ) );
    $mark = brendy_route_url( WPMU_PLUGIN_URL . '/brendy-cms/mark.svg' );
    echo '<div class="brendy-native-top"><a class="brendy-native-brand" href="' . esc_url( brendy_workspace_url() ) . '"><img src="' . esc_url( $mark ) . '" width="28" height="28" alt=""><span><strong>Brendy:CMS</strong> · Radni prostor</span></a>';
    if ( $shop ) { echo '<a href="' . esc_url( brendy_workspace_url( 'shop' ) ) . '">Brendy:Shop</a>'; }
    elseif ( in_array( $screen->id ?? '', array( 'upload', 'media', 'attachment' ), true ) && current_user_can( 'upload_files' ) ) { echo '<a href="' . esc_url( brendy_workspace_url( 'media' ) ) . '">Medijska zbirka</a>'; }
    elseif ( in_array( $screen->id ?? '', array( 'themes', 'theme-install' ), true ) && current_user_can( 'switch_themes' ) ) { echo '<a href="' . esc_url( brendy_workspace_url( 'themes' ) ) . '">Teme</a>'; }
    elseif ( in_array( $screen->id ?? '', array( 'plugins', 'plugin-install' ), true ) && current_user_can( 'activate_plugins' ) ) { echo '<a href="' . esc_url( brendy_workspace_url( 'plugins' ) ) . '">Dodaci</a>'; }
    else { echo '<a href="' . esc_url( brendy_workspace_url( 'studio' ) ) . '">Vizualni studio</a>'; }
    echo '</div>';
}, 10 );

/** Upstream update availability is not a Brendy release announcement.
 * Preserve the security signal without advertising the upstream product or
 * suggesting that an unmodified core package is a signed Brendy distribution. */
function brendy_core_update_notice() {
    global $pagenow;
    if ( 'update-core.php' === $pagenow || ( is_multisite() && ! current_user_can( 'update_core' ) ) || ! function_exists( 'get_preferred_from_update_core' ) ) { return; }
    $update = get_preferred_from_update_core();
    if ( ! isset( $update->response ) || 'upgrade' !== $update->response ) { return; }
    $message = 'Brendy:CMS — dostupna je novija verzija osnovne platforme. Potrebna je provjera kompatibilne nadogradnje.';
    if ( current_user_can( 'update_core' ) && current_user_can( 'manage_options' ) && ! is_multisite() ) {
        $message .= ' <a href="' . esc_url( brendy_workspace_url( 'updates' ) ) . '">Otvori centar nadogradnji</a>.';
    } else {
        $message .= ' Obavijestite administratora sustava.';
    }
    wp_admin_notice( $message, array( 'type' => 'warning', 'additional_classes' => array( 'update-nag', 'inline', 'brendy-core-update-notice' ), 'paragraph_wrap' => false ) );
}
/** Preserve the upstream maintenance detection, including critical partial writes. */
function brendy_core_maintenance_pending() {
    global $upgrading;
    if ( isset( $upgrading ) ) { return true; }
    $failed = get_site_option( 'auto_core_update_failed' );
    if ( ! is_array( $failed ) || ! isset( $failed['attempted'] ) || ! is_string( $failed['attempted'] ) || '' === $failed['attempted'] ) { return false; }
    $comparison = ! empty( $failed['critical'] ) ? '>=' : '>';
    return version_compare( $failed['attempted'], wp_get_wp_version(), $comparison );
}
function brendy_core_maintenance_message() {
    return 'Brendy:CMS — prethodna nadogradnja osnovne platforme nije dovršena. Provjerite integritet instalacije i sigurnosne kopije prije nastavka.';
}
function brendy_core_maintenance_notice() {
    if ( ! brendy_core_maintenance_pending() ) { return; }
    $message = brendy_core_maintenance_message();
    if ( current_user_can( 'update_core' ) && current_user_can( 'manage_options' ) && ! is_multisite() ) {
        $message .= ' <a href="' . esc_url( brendy_workspace_url( 'updates' ) ) . '">Otvori centar nadogradnji i oporavka</a>.';
    } else {
        $message .= ' Obavijestite administratora sustava.';
    }
    wp_admin_notice( $message, array( 'type' => 'warning', 'additional_classes' => array( 'update-nag', 'inline', 'brendy-core-maintenance-notice' ), 'paragraph_wrap' => false ) );
}
function brendy_register_core_update_notice() {
    // Replace only these two known core notices, without discarding other notices.
    remove_action( 'admin_notices', 'update_nag', 3 );
    remove_action( 'admin_notices', 'maintenance_nag', 10 );
    add_action( 'admin_notices', 'brendy_core_update_notice', 3 );
    add_action( 'admin_notices', 'brendy_core_maintenance_notice', 10 );
}
add_action( 'admin_init', 'brendy_register_core_update_notice', 99 );

/** Read-only notification snapshot. Never request remote metadata during rendering. */
function brendy_notification_items() {
    if ( ! current_user_can( 'manage_options' ) ) { return array(); }
    $items = array();
    if ( brendy_core_maintenance_pending() ) {
        $items[] = array( 'severity' => 'error', 'message' => brendy_core_maintenance_message(), 'target' => ! is_multisite() && current_user_can( 'update_core' ) ? 'updates' : '' );
    }
    if ( function_exists( 'wp_is_recovery_mode' ) && wp_is_recovery_mode() ) {
        $items[] = array( 'severity' => 'error', 'message' => 'Aktivan je način oporavka. Provjerite zaustavljene dodatke i teme u naprednom radnom prostoru.', 'target' => 'compatibility' );
    }
    if ( current_user_can( 'update_core' ) ) {
        $update_state = brendy_core_update_state();
        if ( 'upgrade' === $update_state ) {
            $items[] = array( 'severity' => 'warning', 'message' => 'Dostupna je novija verzija osnovne platforme. To nije potvrda potpisane nadogradnje Brendy:CMS.', 'target' => ! is_multisite() ? 'updates' : '' );
        } elseif ( 'unknown' === $update_state ) {
            $items[] = array( 'severity' => 'info', 'message' => 'Dostupnost nadogradnje osnovne platforme nije potvrđena.', 'target' => ! is_multisite() ? 'updates' : '' );
        }
    }
    foreach ( array( 'plugins' => array( 'update_plugins', 'dodatke' ), 'themes' => array( 'update_themes', 'teme' ) ) as $kind => $config ) {
        if ( ! current_user_can( $config[0] ) ) { continue; }
        $cached = get_site_transient( 'update_' . $kind );
        if ( ! is_object( $cached ) || ! isset( $cached->response ) || ! is_array( $cached->response ) ) {
            $items[] = array( 'severity' => 'info', 'message' => 'Dostupnost nadogradnji za ' . $config[1] . ' nije potvrđena.', 'target' => '' );
        } elseif ( count( $cached->response ) > 0 ) {
            $items[] = array( 'severity' => 'warning', 'message' => 'Evidentirane nadogradnje za ' . $config[1] . ': ' . count( $cached->response ) . '.', 'target' => $kind );
        }
    }
    return $items;
}
function brendy_notifications_render() {
    if ( ! current_user_can( 'manage_options' ) ) { return; }
    echo '<p class="b-lead">Sistemske obavijesti, stanje osnovne platforme i posljednji dostupni podaci o paketima. Prikaz ne instalira nadogradnje i ne pokreće provjeru na udaljenom poslužitelju.</p>';
    $items = brendy_notification_items();
    if ( ! $items ) { echo '<p class="b-notice" role="status">Nema evidentiranih obavijesti u dostupnim podacima. To nije potvrda potpune sigurnosti ili dostupnosti novih izdanja.</p>'; }
    foreach ( $items as $item ) {
        $critical = 'error' === $item['severity'];
        echo '<section class="b-panel"><p class="b-notice' . ( $critical ? ' b-notice-error' : '' ) . '" role="' . ( $critical ? 'alert' : 'status' ) . '">' . esc_html( $item['message'] ) . '</p>';
        if ( $item['target'] ) {
            $url = 'compatibility' === $item['target'] ? admin_url( 'index.php?brendy_advanced=1' ) : brendy_workspace_url( $item['target'] );
            echo '<a class="b-button b-secondary" href="' . esc_url( $url ) . '">Otvori radni prostor</a>';
        }
        echo '</section>';
    }
    echo '<p>Obavijesti vanjskih dodataka ostaju u njihovim izvornim kompatibilnim zaslonima. <a href="' . esc_url( admin_url( 'index.php?brendy_advanced=1' ) ) . '">Otvori napredni radni prostor</a>.</p>';
}

/** Redirect only the plain, read-only update landing. All action, refresh,
 * nonce, network and explicit compatibility requests remain core-owned. */
function brendy_update_landing_target( $method, array $query, $multisite, $can_manage, $can_update ) {
    return 'GET' === $method && array() === $query && ! $multisite && $can_manage && $can_update;
}
function brendy_can_manage_updates() {
    return current_user_can( 'update_core' ) || current_user_can( 'update_plugins' ) || current_user_can( 'update_themes' ) || current_user_can( 'update_languages' );
}
add_action( 'load-update-core.php', static function () {
    if ( ! is_network_admin() && ! is_user_admin() && ! wp_doing_ajax()
        && brendy_update_landing_target( $_SERVER['REQUEST_METHOD'] ?? '', $_GET, is_multisite(), current_user_can( 'manage_options' ), brendy_can_manage_updates() ) ) {
        wp_safe_redirect( brendy_workspace_url( 'updates' ) ); exit;
    }
} );
/** The upstream cache is not proof of an available signed Brendy release. */
function brendy_core_update_state() {
    $update = function_exists( 'get_preferred_from_update_core' ) ? get_preferred_from_update_core() : null;
    $response = $update->response ?? null;
    return in_array( $response, array( 'upgrade', 'latest' ), true ) ? $response : 'unknown';
}
