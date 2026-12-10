<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
/** Minimal branded navigation; preserve core content portability and privacy tools. */
function brendy_hidden_admin_pages() {
    return array( 'about.php', 'credits.php', 'freedoms.php', 'privacy.php', 'contribute.php', 'options-discussion.php', 'options-writing.php', 'options-connectors.php', 'link-manager.php', 'link-add.php', 'link.php', 'edit-tags.php?taxonomy=link_category' );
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
    if ( in_array( $pagenow, brendy_hidden_admin_pages(), true ) ) { wp_die( 'Ova mogućnost nije dostupna u administraciji.', 'Brendy:CMS', array( 'response' => 404 ) ); }
    $action = isset( $_REQUEST['action'] ) && is_string( $_REQUEST['action'] ) ? $_REQUEST['action'] : '';
    if ( 'update.php' === $pagenow && in_array( $action, array( 'install-plugin', 'install-theme' ), true ) ) { wp_die( 'Koristite vlastiti ZIP paket.', 'Brendy:CMS', array( 'response' => 403 ) ); }
    // Privacy export/erasure must reach core handlers and their capability/nonce checks.
    if ( wp_doing_ajax() && in_array( $action, array( 'query-themes', 'install-theme', 'install-plugin', 'search-install-plugins', 'get-community-events', 'fetch-list' ), true ) ) {
        // fetch-list is shared by installed item lists; do not block those requests.
        if ( 'fetch-list' === $action ) { return; }
        wp_send_json_error( array( 'message' => 'Ova mogućnost nije dostupna.' ), 403 );
    }
}, 1 );
// Use the existing ZIP-only package policy for importer discovery as well.
add_filter( 'brendy_import_catalog_enabled', '__return_false', 99 );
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
add_action( 'admin_head', static function () {
    $screen = get_current_screen();
    if ( $screen && brendy_clean_public_theme() ) { $screen->remove_help_tabs(); $screen->set_help_sidebar( '' ); }
}, 99 );
add_action( 'wp_dashboard_setup', static function () { remove_meta_box( 'dashboard_secondary', 'dashboard', 'side' ); }, 10000 );
add_action( 'wp_network_dashboard_setup', static function () { remove_meta_box( 'dashboard_primary', 'dashboard-network', 'side' ); remove_meta_box( 'dashboard_secondary', 'dashboard-network', 'side' ); }, 10000 );
// Only administrator accounts may use interactive or existing cookie-based sessions.
add_filter( 'determine_current_user', static function ( $id ) {
    if ( ! $id ) { return $id; }
    return brendy_account_allowed( $id ) ? $id : 0;
}, 10000 );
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
