<?php
/** Brendy:Shop — optional adapter for a separately installed commerce engine. */
if ( ! defined( 'ABSPATH' ) ) { exit; }
const BRENDY_SHOP_PACKAGE = 'woocommerce/woocommerce.php';
/** Replace only the stock commerce menu label. Retain badges and the registered
 * capability, slug, callback, position and every extension-owned menu entry. */
function brendy_shop_menu_label( $label ) {
    if ( ! is_string( $label ) ) { return $label; }
    return preg_replace( '/^WooCommerce(?=\\s*<span\\b|$)/D', 'Brendy:Shop', $label, 1 ) ?? $label;
}
function brendy_shop_brand_menu( array $menu, array $submenu, $loaded ) {
    if ( ! $loaded ) { return array( $menu, $submenu ); }
    foreach ( $menu as &$item ) {
        if ( ! is_array( $item ) || 'woocommerce' !== ( $item[2] ?? null ) ) { continue; }
        $original_label = $item[0] ?? null;
        foreach ( array( 0, 3 ) as $field ) {
            if ( isset( $item[$field] ) ) { $item[$field] = brendy_shop_menu_label( $item[$field] ); }
        }
        // Do not replace an icon from an already customized or already branded menu.
        if ( isset( $item[0], $item[6] ) && $original_label !== $item[0] ) {
            $item[6] = 'dashicons-cart';
        }
    }
    unset( $item );
    if ( isset( $submenu['woocommerce'] ) && is_array( $submenu['woocommerce'] ) ) {
        foreach ( $submenu['woocommerce'] as &$item ) {
            if ( ! is_array( $item ) || 'woocommerce' !== ( $item[2] ?? null ) ) { continue; }
            foreach ( array( 0, 3 ) as $field ) {
                if ( isset( $item[$field] ) ) { $item[$field] = brendy_shop_menu_label( $item[$field] ); }
            }
        }
        unset( $item );
    }
    return array( $menu, $submenu );
}
add_action( 'admin_menu', static function () {
    global $menu, $submenu;
    if ( ! class_exists( 'WooCommerce', false ) || ! is_array( $menu ) || ! is_array( $submenu ) ) { return; }
    list( $menu, $submenu ) = brendy_shop_brand_menu( $menu, $submenu, true );
}, 9998 );
/** Exact native commerce screens only. Never infer ownership from a URL substring. */
function brendy_shop_native_screen( $screen_id, $loaded ) {
    return $loaded && in_array( $screen_id, array( 'toplevel_page_woocommerce', 'woocommerce_page_wc-settings', 'woocommerce_page_wc-orders', 'woocommerce_page_wc-status' ), true );
}
/** Replace the screen label only, never the site name, extension title or product content. */
function brendy_shop_admin_title( $title, $original, $screen_id, $loaded ) {
    if ( ! brendy_shop_native_screen( $screen_id, $loaded ) || 'WooCommerce' !== $original || ! is_string( $title ) ) { return $title; }
    return preg_replace( '/^WooCommerce(?=\\s|$)/D', 'Brendy:Shop', $title, 1 ) ?? $title;
}
add_filter( 'admin_title', static function ( $title, $original ) {
    $screen = get_current_screen();
    return brendy_shop_admin_title( $title, $original, $screen->id ?? '', class_exists( 'WooCommerce', false ) );
}, 100, 2 );
/** Do not infer a working checkout merely from an active plugin. */
function brendy_shop_state( array $plugins, $active, $loaded ) {
    if ( ! isset( $plugins[ BRENDY_SHOP_PACKAGE ] ) ) { return 'missing'; }
    if ( ! $active ) { return 'inactive'; }
    return $loaded ? 'active' : 'unavailable';
}
function brendy_shop_guest_ready( array $options ) {
    return 'yes' === ( $options['woocommerce_enable_guest_checkout'] ?? '' )
        && 'no' === ( $options['woocommerce_enable_signup_and_login_from_checkout'] ?? '' )
        && 'no' === ( $options['woocommerce_enable_myaccount_registration'] ?? '' )
        && 'no' === ( $options['woocommerce_enable_checkout_login_reminder'] ?? '' )
        && 'no' === ( $options['woocommerce_enable_delayed_account_creation'] ?? '' )
        && 'no' === ( $options['woocommerce_enable_signup_from_checkout_for_subscriptions'] ?? '' );
}
function brendy_shop_return_allowed( $destination, $page, $operation, $key ) {
    return 'shop' === $destination && 'plugins' === $page && in_array( $operation, array( 'activate', 'deactivate' ), true ) && BRENDY_SHOP_PACKAGE === $key;
}
/** The commerce engine owns registration, authentication, customer roles and its
 * validation hooks. Do not override registration errors or change stored options.
 * Report only the explicit settings; actual checkout remains an integration test. */
function brendy_shop_customer_settings( array $options ) {
    $labels = array(
        'woocommerce_enable_guest_checkout' => 'Kupnja bez računa',
        'woocommerce_enable_signup_and_login_from_checkout' => 'Izrada računa tijekom naplate',
        'woocommerce_enable_myaccount_registration' => 'Registracija na stranici Moj račun',
        'woocommerce_enable_checkout_login_reminder' => 'Prijava tijekom naplate',
    );
    $rows = array();
    foreach ( $labels as $key => $label ) {
        $value = $options[$key] ?? null;
        $rows[$key] = array( 'label' => $label, 'state' => 'yes' === $value ? 'enabled' : ( 'no' === $value ? 'disabled' : 'unknown' ) );
    }
    return $rows;
}
/** Check only configured page records. Never claim payment or checkout acceptance. */
function brendy_shop_pages( $lookup, $record, $permalink ) {
    $pages = array();
    foreach ( array( 'shop' => 'Katalog proizvoda', 'cart' => 'Košarica', 'checkout' => 'Naplata', 'myaccount' => 'Moj račun' ) as $key => $label ) {
        $id = (int) $lookup( $key );
        $post = $id > 0 ? $record( $id ) : null;
        $published = is_object( $post ) && 'page' === ( $post->post_type ?? '' ) && 'publish' === ( $post->post_status ?? '' ) && '' === ( $post->post_password ?? null );
        $url = $published ? $permalink( $id ) : '';
        $pages[$key] = array( 'label' => $label, 'id' => $id, 'ready' => $published && is_string( $url ) && '' !== $url, 'url' => is_string( $url ) ? $url : '' );
    }
    // A duplicated cart/checkout/shop page assignment is ambiguous, not ready.
    foreach ( $pages as $key => &$page ) {
        foreach ( $pages as $other => $candidate ) {
            if ( $key !== $other && $page['id'] > 0 && $page['id'] === $candidate['id'] ) { $page['ready'] = false; $page['url'] = ''; }
        }
    } unset( $page );
    return $pages;
}
/** Bounded, read-only catalogue; the commerce engine remains the authority for stock. */
function brendy_shop_catalogue( $query, $page ) {
    $page = max( 1, min( 10000, (int) $page ) );
    try {
        $result = $query( array( 'limit' => 20, 'page' => $page, 'paginate' => true, 'orderby' => 'ID', 'order' => 'DESC', 'status' => array( 'publish', 'private', 'draft', 'pending' ) ) );
        if ( ! is_object( $result ) || ! is_array( $result->products ?? null ) || count( $result->products ) > 20 || ! isset( $result->total, $result->max_num_pages ) || ! is_numeric( $result->total ) || ! is_numeric( $result->max_num_pages ) ) { return null; }
        $rows = array();
        foreach ( $result->products as $product ) {
            if ( ! is_object( $product ) || ! is_a( $product, 'WC_Product' ) ) { return null; }
            $id = (int) $product->get_id();
            if ( $id < 1 ) { return null; }
            $rows[] = array( 'id' => $id, 'name' => (string) $product->get_name(), 'sku' => (string) $product->get_sku(), 'status' => (string) $product->get_status(), 'stock' => (string) $product->get_stock_status(), 'quantity' => $product->managing_stock() ? $product->get_stock_quantity() : null );
        }
        return array( 'rows' => $rows, 'total' => max( 0, (int) $result->total ), 'pages' => max( 0, (int) $result->max_num_pages ), 'page' => $page );
    } catch ( Throwable $error ) { return null; }
}
function brendy_shop_catalogue_render() {
    if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_products' ) || ! current_user_can( 'edit_private_products' ) || ! function_exists( 'wc_get_products' ) ) { return; }
    $page = is_string( $_GET['shop_page'] ?? null ) && ctype_digit( $_GET['shop_page'] ) ? min( 10000, max( 1, (int) $_GET['shop_page'] ) ) : 1;
    $catalogue = brendy_shop_catalogue( 'wc_get_products', $page );
    echo '<section class="b-panel"><h2>Pregled proizvoda i zaliha</h2><p>Podaci iz aktivnog mehanizma trgovine. Ovaj pregled ne mijenja proizvode ni zalihe.</p>';
    if ( null === $catalogue ) { echo '<p role="alert">Pregled proizvoda nije dostupan. Provjerite mehanizam trgovine.</p></section>'; return; }
    echo '<p>Ukupno proizvoda: ' . esc_html( (string) $catalogue['total'] ) . '</p>';
    if ( ! $catalogue['rows'] ) { echo '<p>Nema proizvoda na ovoj stranici.</p>'; }
    else {
        $statuses = array( 'publish' => 'Objavljeno', 'private' => 'Privatno', 'draft' => 'Skica', 'pending' => 'Na čekanju' );
        $stock = array( 'instock' => 'Na zalihi', 'outofstock' => 'Nema na zalihi', 'onbackorder' => 'Po narudžbi' );
        echo '<div class="b-tablewrap"><table class="b-table"><thead><tr><th>Proizvod</th><th>Šifra</th><th>Stanje</th><th>Zaliha</th><th>Količina</th></tr></thead><tbody>';
        foreach ( $catalogue['rows'] as $row ) {
            // Per-product permission protects custom capability mappings.
            if ( ! current_user_can( 'edit_post', $row['id'] ) ) { continue; }
            echo '<tr><td><a href="' . esc_url( admin_url( 'post.php?post=' . $row['id'] . '&action=edit' ) ) . '">' . esc_html( $row['name'] ) . '</a></td><td>' . esc_html( $row['sku'] ) . '</td><td>' . esc_html( $statuses[$row['status']] ?? 'Drugo stanje' ) . '</td><td>' . esc_html( $stock[$row['stock']] ?? 'Nepoznato' ) . '</td><td>' . esc_html( is_numeric( $row['quantity'] ) ? (string) $row['quantity'] : '—' ) . '</td></tr>';
        }
        echo '</tbody></table></div>';
    }
    echo '<div class="b-actions">';
    if ( $page > 1 ) { echo '<a class="b-button b-secondary" href="' . esc_url( add_query_arg( 'shop_page', $page - 1, brendy_workspace_url( 'shop' ) ) ) . '">Prethodno</a>'; }
    if ( $page < min( 10000, $catalogue['pages'] ) ) { echo '<a class="b-button b-secondary" href="' . esc_url( add_query_arg( 'shop_page', $page + 1, brendy_workspace_url( 'shop' ) ) ) . '">Sljedeće</a>'; }
    echo '</div></section>';
}
function brendy_shop_render() {
    if ( ! current_user_can( 'manage_options' ) ) { return; }
    require_once ABSPATH . 'wp-admin/includes/plugin.php';
    $plugins = get_plugins();
    $active = is_plugin_active( BRENDY_SHOP_PACKAGE );
    $state = brendy_shop_state( $plugins, $active, class_exists( 'WooCommerce' ) );
    $messages = array( 'missing' => 'Trgovina nije instalirana.', 'inactive' => 'Trgovina je isključena.', 'active' => 'Mehanizam trgovine je aktivan.', 'unavailable' => 'Paket je aktiviran, ali mehanizam trgovine nije učitan.' );
    $results = array( 'activated' => 'Paket je aktiviran. Provjerite postavke trgovine.', 'deactivated' => 'Paket je deaktiviran, ne i deinstaliran.', 'failed' => 'Radnja nije potvrđena.', 'busy' => 'Druga radnja s paketima je u tijeku.', 'stale' => 'Obrazac je zastario. Provjerite stanje i pokušajte ponovno.', 'dependent' => 'Paket je potreban drugom aktivnom dodatku.' );
    $status = is_string( $_GET['package_status'] ?? null ) ? $_GET['package_status'] : '';
    echo '<p class="b-lead">Opcionalna internetska trgovina · Brendy:Shop</p><section class="b-panel"><h2>Stanje trgovine</h2><p class="b-shop-state b-shop-state-' . esc_attr( $state ) . '">' . esc_html( $messages[$state] ) . '</p>';
    if ( isset( $results[$status] ) ) { echo '<p class="b-notice" role="status">' . esc_html( $results[$status] ) . '</p>'; }
    if ( 'missing' === $state ) {
        echo '<p>Učitajte službeni kompatibilni WooCommerce ZIP paket u radnom prostoru Dodaci. Paket nije pronađen u ovoj instalaciji i neće se automatski preuzimati.</p><a class="b-button" href="' . esc_url( brendy_workspace_url( 'plugins' ) ) . '">Učitaj paket trgovine</a>';
    } elseif ( ! is_multisite() && current_user_can( 'activate_plugins' ) ) {
        $operation = $active ? 'deactivate' : 'activate';
        echo '<p>Deaktivacija ne izvršava deinstalaciju. Prije isključivanja aktivne trgovine dovršite narudžbe, provjerite platne integracije i izradite sigurnosnu kopiju.</p><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="brendy_package"><input type="hidden" name="kind" value="plugins"><input type="hidden" name="return_to" value="shop"><input type="hidden" name="operation" value="' . esc_attr( $operation ) . '"><input type="hidden" name="package_id" value="' . esc_attr( BRENDY_SHOP_PACKAGE ) . '"><input type="hidden" name="revision" value="' . esc_attr( brendy_package_revision( 'plugins', BRENDY_SHOP_PACKAGE, $plugins[BRENDY_SHOP_PACKAGE]['Version'], $active ) ) . '">';
        wp_nonce_field( 'brendy_package' );
        echo '<label class="b-field"><span><input type="checkbox" name="shop_confirm" value="1" required> Potvrđujem promjenu stanja trgovine.</span></label><button class="b-button" type="submit">' . ( $active ? 'Isključi trgovinu' : 'Uključi trgovinu' ) . '</button></form>';
    }
    echo '</section>';
    if ( 'active' !== $state ) { return; }
    echo '<section class="b-panel"><h2>Upravljanje trgovinom</h2><p>Postavke, proizvodi i narudžbe koriste kompatibilne radne prostore instaliranog mehanizma. Plaćanje nije automatski konfigurirano.</p><div class="b-actions">';
    $links = array( 'edit.php?post_type=product' => 'Proizvodi', 'edit-tags.php?taxonomy=product_cat&post_type=product' => 'Kategorije proizvoda', 'admin.php?page=wc-settings' => 'Postavke trgovine', 'admin.php?page=wc-settings&tab=checkout' => 'Plaćanje', 'admin.php?page=wc-settings&tab=shipping' => 'Dostava', 'admin.php?page=wc-settings&tab=account' => 'Kupci i privatnost' );
    $hpos = class_exists( '\\Automattic\\WooCommerce\\Utilities\\OrderUtil' ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
    $links[ $hpos ? 'admin.php?page=wc-orders' : 'edit.php?post_type=shop_order' ] = 'Narudžbe';
    foreach ( $links as $url => $label ) { echo '<a class="b-button b-secondary" href="' . esc_url( admin_url( $url ) ) . '">' . esc_html( $label ) . '</a>'; }
    echo '</div></section>';
    brendy_shop_catalogue_render();
    if ( function_exists( 'wc_get_page_id' ) ) {
        echo '<section class="b-panel"><h2>Provjera stranica trgovine</h2><p>Provjera konfiguriranih javnih stranica. Ne potvrđuje sadržaj košarice, plaćanje ili dostavu.</p><div class="b-tablewrap"><table class="b-table"><thead><tr><th>Stranica</th><th>Stanje</th><th>Radnja</th></tr></thead><tbody>';
        foreach ( brendy_shop_pages( 'wc_get_page_id', 'get_post', 'get_permalink' ) as $page ) {
            echo '<tr><td>' . esc_html( $page['label'] ) . '</td><td>' . ( $page['ready'] ? 'Objavljena' : 'Nije potvrđena' ) . '</td><td>';
            if ( $page['ready'] ) { echo '<a href="' . esc_url( $page['url'] ) . '" target="_blank" rel="noopener">Otvori stranicu</a>'; }
            else { echo '<a href="' . esc_url( admin_url( 'admin.php?page=wc-settings&tab=advanced' ) ) . '">Provjeri konfiguraciju</a>'; }
            echo '</td></tr>';
        }
        echo '</tbody></table></div></section>';
    }
    echo '<section class="b-panel"><h2>Pristup kupaca</h2><p>Registracija, prijava, oporavak lozinke i ovlasti kupaca koriste postojeći mehanizam trgovine. Postavke nisu automatski promijenjene.</p>';
    $options = array();
    foreach ( array( 'woocommerce_enable_guest_checkout', 'woocommerce_enable_signup_and_login_from_checkout', 'woocommerce_enable_myaccount_registration', 'woocommerce_enable_checkout_login_reminder', 'woocommerce_enable_delayed_account_creation', 'woocommerce_enable_signup_from_checkout_for_subscriptions' ) as $key ) { $options[$key] = get_option( $key, null ); }
    $states = array( 'enabled' => 'Uključeno', 'disabled' => 'Isključeno', 'unknown' => 'Nije potvrđeno' );
    echo '<div class="b-tablewrap"><table class="b-table"><thead><tr><th>Mogućnost</th><th>Postavka</th></tr></thead><tbody>';
    foreach ( brendy_shop_customer_settings( $options ) as $row ) {
        echo '<tr><td>' . esc_html( $row['label'] ) . '</td><td>' . esc_html( $states[$row['state']] ) . '</td></tr>';
    }
    echo '</tbody></table></div>';
    if ( brendy_shop_guest_ready( $options ) ) { echo '<p>Osnovne postavke odgovaraju kupnji bez računa.</p>'; }
    echo '<p>Ovaj pregled ne potvrđuje registraciju, plaćanje, dostavu ni dovršetak narudžbe.</p>';
    if ( current_user_can( 'manage_woocommerce' ) ) { echo '<a class="b-button b-secondary" href="' . esc_url( admin_url( 'admin.php?page=wc-settings&tab=account' ) ) . '">Uredi postavke kupaca i privatnosti</a>'; }
    echo '</section>';
}
