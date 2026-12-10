<?php
/** Brendigo — local package management; no public catalogue. */
if ( ! defined( 'ABSPATH' ) ) { exit; }
function brendy_zip_entry_safe( $name ) {
    if ( ! is_string( $name ) || '' === $name || strlen( $name ) > 512 || preg_match( '/[\x00-\x1f\x7f:]/', $name ) || false !== strpos( $name, chr(92) ) || '/' === $name[0] || str_contains( $name, '//' ) ) { return false; }
    foreach ( explode( '/', rtrim( $name, '/' ) ) as $part ) { if ( '' === $part || '.' === $part || '..' === $part || rtrim( $part, " ." ) !== $part || preg_match( '/^(?:CON|PRN|AUX|NUL|COM[1-9]|LPT[1-9])(?:\.|$)/iD', $part ) ) { return false; } }
    return true;
}
function brendy_zip_hierarchy_safe( $seen ) {
    foreach ( $seen as $name => $type ) {
        $parent = dirname( (string) $name );
        while ( '.' !== $parent && '' !== $parent && '/' !== $parent ) {
            if ( 'file' === ( $seen[$parent] ?? null ) ) { return false; }
            $parent = dirname( $parent );
        }
    }
    return true;
}
function brendy_zip_check( $path ) {
    if ( ! class_exists( 'ZipArchive' ) || ! is_file( $path ) || filesize( $path ) > 20 * 1024 * 1024 ) { throw new RuntimeException( 'ZIP nije dostupan, veći je od 20 MiB ili nedostaje PHP ZIP.' ); }
    $zip = new ZipArchive();
    if ( true !== $zip->open( $path, ZipArchive::CHECKCONS ) ) { throw new RuntimeException( 'Neispravna ZIP arhiva.' ); }
    try {
        if ( $zip->numFiles < 1 || $zip->numFiles > 10000 ) { throw new RuntimeException( 'Nedopušten broj datoteka.' ); }
        $total = 0; $seen = array();
        for ( $i = 0; $i < $zip->numFiles; ++$i ) {
            $stat = $zip->statIndex( $i ); $name = $stat['name'] ?? '';
            $canonical = strtolower( rtrim( $name, '/' ) );
            if ( ! brendy_zip_entry_safe( $name ) || isset( $seen[$canonical] ) || ! isset( $stat['size'] ) || $stat['size'] < 0 || $stat['size'] > 64 * 1024 * 1024 || ( $total += $stat['size'] ) > 128 * 1024 * 1024 || ! empty( $stat['encryption_method'] ) ) { throw new RuntimeException( 'Nedopušten sadržaj ili veličina ZIP paketa.' ); }
            $seen[$canonical] = '/' === substr( $name, -1 ) ? 'directory' : 'file';
            if ( $zip->getExternalAttributesIndex( $i, $opsys, $attributes ) && 3 === $opsys ) {
                $kind = ( $attributes >> 16 ) & 0170000;
                if ( ! in_array( $kind, array( 0, 0100000, 0040000 ), true ) ) { throw new RuntimeException( 'ZIP sadrži simboličku poveznicu ili posebnu datoteku.' ); }
            }
        }
        if ( ! brendy_zip_hierarchy_safe( $seen ) ) { throw new RuntimeException( 'ZIP sadrži konflikt datoteke i mape.' ); }
    } finally { $zip->close(); }
}
/** Reject stale state-changing forms. This is a state check, not a package integrity signature. */
function brendy_package_revision( $page, $key, $version, $active ) {
    return hash( 'sha256', serialize( array( $page, $key, (string) $version, (bool) $active ) ) );
}
function brendy_package_action_allowed( $page, $operation, $key, $version, $active, $revision ) {
    return is_string( $revision ) && hash_equals( brendy_package_revision( $page, $key, $version, $active ), $revision ) && ( ( 'activate' === $operation && ! $active ) || ( 'plugins' === $page && 'deactivate' === $operation && $active ) );
}
function brendy_package_redirect( $page, $status ) {
    if ( function_exists( 'brendy_shop_return_allowed' ) && brendy_shop_return_allowed( $_POST['return_to'] ?? null, $page, $_POST['operation'] ?? null, is_string( $_POST['package_id'] ?? null ) ? wp_unslash( $_POST['package_id'] ) : '' ) ) { $page = 'shop'; }
    wp_safe_redirect( brendy_workspace_url( $page, array( 'package_status' => $status ) ) ); exit; }
add_action( 'admin_post_brendy_package', static function () {
    if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! current_user_can( 'manage_options' ) || is_multisite() ) { wp_die( 'Pristup nije dopušten.', 'Brendy:CMS', array( 'response' => 403 ) ); }
    check_admin_referer( 'brendy_package' );
    $page = $_POST['kind'] ?? ''; $operation = $_POST['operation'] ?? '';
    if ( ! in_array( $page, array( 'themes', 'plugins' ), true ) || ! in_array( $operation, array( 'upload', 'activate', 'deactivate' ), true ) ) { wp_die( 'Neispravan zahtjev.', 'Brendy:CMS', array( 'response' => 400 ) ); }
    $themes = 'themes' === $page;
    if ( ! current_user_can( 'upload' === $operation ? ( $themes ? 'install_themes' : 'install_plugins' ) : ( $themes ? 'switch_themes' : 'activate_plugins' ) ) ) { wp_die( 'Pristup nije dopušten.', 'Brendy:CMS', array( 'response' => 403 ) ); }
    if ( 'shop' === ( $_POST['return_to'] ?? null ) && ( ! function_exists( 'brendy_shop_return_allowed' ) || ! brendy_shop_return_allowed( 'shop', $page, $operation, is_string( $_POST['package_id'] ?? null ) ? wp_unslash( $_POST['package_id'] ) : '' ) || '1' !== ( $_POST['shop_confirm'] ?? null ) ) ) { wp_die( 'Neispravna ili nepotvrđena radnja trgovine.', 'Brendy:CMS', array( 'response' => 400 ) ); }
    if ( ! brendy_write_lock( 'packages' ) ) { brendy_package_redirect( $page, 'busy' ); }
    if ( 'upload' === $operation ) {
        if ( ! wp_is_file_mod_allowed( 'brendy_package_install' ) ) { brendy_package_redirect( $page, 'failed' ); }
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
        $upload = $_FILES['package'] ?? array();
        try {
            if ( ! is_array( $upload ) || ! is_string( $upload['tmp_name'] ?? null ) || UPLOAD_ERR_OK !== ( $upload['error'] ?? null ) || ! is_uploaded_file( $upload['tmp_name'] ) || ! is_string( $upload['name'] ?? null ) || ! preg_match( '/\.zip$/iD', $upload['name'] ) ) { throw new RuntimeException( 'Paket nije učitan.' ); }
            if ( 'direct' !== get_filesystem_method( array(), WP_CONTENT_DIR ) ) { brendy_package_redirect( $page, 'filesystem' ); }
            brendy_zip_check( $upload['tmp_name'] );
            $skin = new WP_Ajax_Upgrader_Skin();
            $upgrader = $themes ? new Theme_Upgrader( $skin ) : new Plugin_Upgrader( $skin );
            $result = $upgrader->install( $upload['tmp_name'], array( 'overwrite_package' => false ) );
            brendy_package_redirect( $page, true === $result && ! $skin->get_errors()->has_errors() ? 'installed' : 'failed' );
        } catch ( Throwable $e ) { brendy_package_redirect( $page, 'failed' ); }
    }
    $key = is_string( $_POST['package_id'] ?? null ) ? wp_unslash( $_POST['package_id'] ) : '';
    if ( $themes ) {
        brendy_fresh_option( 'stylesheet' ); brendy_fresh_option( 'template' );
        wp_clean_themes_cache( false );
        $available = wp_get_themes();
        if ( isset( $available[$key] ) && ! brendy_package_action_allowed( $page, $operation, $key, $available[$key]->get( 'Version' ), get_stylesheet() === $key, $_POST['revision'] ?? null ) ) { brendy_package_redirect( $page, 'stale' ); }
        if ( 'activate' !== $operation || ! isset( $available[$key] ) || $available[$key]->errors() || true !== validate_theme_requirements( $key ) ) { brendy_package_redirect( $page, 'failed' ); }
        switch_theme( $key ); brendy_package_redirect( $page, get_stylesheet() === $key ? 'activated' : 'failed' );
    }
    require_once ABSPATH . 'wp-admin/includes/plugin.php';
    brendy_fresh_option( 'active_plugins' ); wp_clean_plugins_cache( false );
    $available = get_plugins();
    if ( ! isset( $available[$key] ) ) { brendy_package_redirect( $page, 'failed' ); }
    if ( ! brendy_package_action_allowed( $page, $operation, $key, $available[$key]['Version'], is_plugin_active( $key ), $_POST['revision'] ?? null ) ) { brendy_package_redirect( $page, 'stale' ); }
    if ( 'activate' === $operation ) { if ( class_exists( 'WP_Plugin_Dependencies' ) ) { WP_Plugin_Dependencies::initialize(); if ( WP_Plugin_Dependencies::has_unmet_dependencies( $key ) ) { brendy_package_redirect( $page, 'failed' ); } } $result = activate_plugin( $key ); brendy_package_redirect( $page, ! is_wp_error( $result ) && is_plugin_active( $key ) ? 'activated' : 'failed' ); }
    // Use the native deactivation UI for packages with dependency constraints.
    if ( class_exists( 'WP_Plugin_Dependencies' ) ) { WP_Plugin_Dependencies::initialize(); }
    if ( class_exists( 'WP_Plugin_Dependencies' ) && WP_Plugin_Dependencies::has_active_dependents( $key ) ) { brendy_package_redirect( $page, 'dependent' ); }
    deactivate_plugins( $key ); brendy_package_redirect( $page, ! is_plugin_active( $key ) ? 'deactivated' : 'failed' );
} );
function brendy_native_packages( $page ) {
    $themes = 'themes' === $page;
    if ( ! current_user_can( $themes ? 'switch_themes' : 'activate_plugins' ) ) { echo '<p>Pristup nije dopušten.</p>'; return; }
    require_once ABSPATH . 'wp-admin/includes/plugin.php';
    $items = $themes ? wp_get_themes() : get_plugins();
    if ( ! brendy_clean_public_theme() ) { echo '<section class="b-panel"><h2>Kompatibilni radni prostor</h2><p>Uvezene teme i dodaci mogu imati vlastite izbornike, postavke i uređivače. Otvorite ih u kompatibilnom radnom prostoru. Postojeće sigurnosne kontrole i zabrana javne registracije ostaju aktivne.</p><a class="b-button b-secondary" href="' . esc_url( admin_url( 'index.php?brendy_advanced=1' ) ) . '">Otvori kompatibilni radni prostor</a></section>'; }

    if ( ! $themes && function_exists( 'brendy_extensions_render' ) ) { brendy_extensions_render(); }
    $messages = array( 'installed' => 'ZIP paket je instaliran, bez prepisivanja postojećeg paketa.', 'activated' => 'Paket je aktiviran.', 'deactivated' => 'Dodatak je deaktiviran.', 'failed' => 'Radnja nije potvrđena. Provjerite ZIP, zahtjeve paketa, PHP ZIP i dozvole hostinga.', 'filesystem' => 'Izravni pristup datotekama nije dostupan. Koristite napredno učitavanje s ovlaštenjem hostinga.', 'dependent' => 'Dodatak je potreban drugom aktivnom dodatku.', 'busy' => 'Druga Brendy radnja s paketima je u tijeku.', 'stale' => 'Stanje paketa je promijenjeno ili je obrazac zastario. Provjerite trenutno stanje i ponovite radnju.' );
    $status = is_string( $_GET['package_status'] ?? null ) ? $_GET['package_status'] : '';
    if ( isset( $messages[$status] ) ) { echo '<p class="b-notice" role="status">' . esc_html( $messages[$status] ) . '</p>'; }
    if ( ! is_multisite() && current_user_can( $themes ? 'install_themes' : 'install_plugins' ) ) { ?>
    <section class="b-panel b-package-upload" aria-labelledby="brendy-package-upload-title"><h2 class="b-package-heading" id="brendy-package-upload-title"><?php echo brendy_icon( $themes ? 'themes' : 'plugins' ); ?> <?php echo $themes ? 'Učitaj vlastitu temu' : 'Učitaj vlastiti dodatak'; ?></h2><p>Instalirajte samo pouzdane pakete. Dodatak ili tema može izvršavati PHP kod. Postojeće datoteke neće se automatski prepisati.</p><form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><input type="hidden" name="action" value="brendy_package"><input type="hidden" name="operation" value="upload"><input type="hidden" name="kind" value="<?php echo esc_attr( $page ); ?>"><?php wp_nonce_field( 'brendy_package' ); ?><label class="b-field">ZIP paket (do 20 MiB)<input type="file" name="package" accept=".zip,application/zip" required></label><button class="b-button" type="submit">Instaliraj paket</button></form></section><?php } ?>
    <section class="b-panel b-package-library" aria-labelledby="brendy-package-library-title"><h2 class="b-package-heading" id="brendy-package-library-title"><?php echo brendy_icon( $themes ? 'themes' : 'plugins' ); ?> <?php echo $themes ? 'Instalirane teme' : 'Instalirani dodaci'; ?></h2><div class="b-tablewrap"><table class="b-table"><thead><tr><th>Naziv</th><th>Verzija</th><th>Stanje</th><th>Radnja</th></tr></thead><tbody><?php foreach ( $items as $key => $item ) { $active = $themes ? $key === get_stylesheet() : is_plugin_active( $key ); ?><tr><td><?php echo esc_html( $themes ? $item->get( 'Name' ) : $item['Name'] ); ?></td><td><?php echo esc_html( $themes ? $item->get( 'Version' ) : $item['Version'] ); ?></td><td><span class="b-package-state<?php echo $active ? ' is-active' : ''; ?>"><?php echo $active ? 'Aktivno' : 'Neaktivno'; ?></span></td><td><?php if ( ! is_multisite() && ( ! $themes || ! $active ) ) { ?><form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><input type="hidden" name="action" value="brendy_package"><input type="hidden" name="kind" value="<?php echo esc_attr( $page ); ?>"><input type="hidden" name="operation" value="<?php echo $active ? 'deactivate' : 'activate'; ?>"><input type="hidden" name="package_id" value="<?php echo esc_attr( $key ); ?>"><input type="hidden" name="revision" value="<?php echo esc_attr( brendy_package_revision( $page, $key, $themes ? $item->get( 'Version' ) : $item['Version'], $active ) ); ?>"><?php wp_nonce_field( 'brendy_package' ); ?><button class="b-button b-secondary" type="submit"><?php echo $active ? 'Deaktiviraj' : 'Aktiviraj'; ?></button></form><?php } ?></td></tr><?php } if ( ! $items ) { ?><tr><td colspan="4">Nema instaliranih paketa.</td></tr><?php } ?></tbody></table></div></section><p><a href="<?php echo esc_url( admin_url( $themes ? 'themes.php?brendy_advanced=1' : 'plugins.php?brendy_advanced=1' ) ); ?>">Napredno upravljanje i uklanjanje paketa</a> · <a href="<?php echo esc_url( admin_url( $themes ? 'theme-install.php?upload' : 'plugin-install.php?tab=upload' ) ); ?>">Učitavanje uz ovlaštenje hostinga</a></p><?php
}
