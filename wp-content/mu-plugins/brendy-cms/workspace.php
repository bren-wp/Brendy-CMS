<?php
/** Original Brendy workspace; the native management screens remain available as adapters. */
if ( ! defined( 'ABSPATH' ) ) { exit; }
const BRENDY_DISTRIBUTION_VERSION = '2.0.4';
function brendy_workspace_url( $page = 'overview', $args = array() ) {
    // add_query_arg expects new string values to be URL-encoded. Search text is untrusted.
    if ( isset( $args['s'] ) && is_string( $args['s'] ) ) { $args['s'] = rawurlencode( $args['s'] ); }
    return add_query_arg( array_merge( array( 'page' => 'brendy-' . $page ), $args ), admin_url( 'admin.php' ) );
}
add_action( 'admin_menu', static function () {
    foreach ( array( 'overview' => 'Brendy:CMS', 'studio' => 'Vizualni studio', 'updates' => 'Nadogradnje Brendy', 'notifications' => 'Obavijesti Brendy' ) as $id => $label ) {
        $hook = add_menu_page( $label, $label, 'manage_options', 'brendy-' . $id, '__return_null', 'dashicons-admin-generic', 2 + ( 'overview' === $id ? 0 : ( 'studio' === $id ? 1 : ( 'updates' === $id ? 2 : 3 ) ) ) );
        add_action( 'load-' . $hook, static function () use ( $id ) { brendy_workspace_render( $id ); exit; } );
    }
}, 20 );
/** Explicit opt-in to the branded core dashboard, independent of the active theme.
 * Retain the third argument for existing integrations; it no longer controls access.
 */
function brendy_compatibility_dashboard_requested( $method, array $query, $clean ) {
    return 'GET' === $method && array( 'brendy_advanced' => '1' ) === $query;
}
/** Only the plain dashboard landing is replaced. Never discard actions or query data. */
function brendy_workspace_dashboard_redirect( $method, array $query ) {
    return 'GET' === $method && array() === $query;
}
add_action( 'load-index.php', static function () {
    if ( current_user_can( 'manage_options' ) && ! is_network_admin() && ! is_user_admin()
        && brendy_workspace_dashboard_redirect( $_SERVER['REQUEST_METHOD'] ?? '', $_GET ) ) {
        wp_safe_redirect( brendy_workspace_url() ); exit;
    }
} );
function brendy_icon( $name ) {
    $paths = array( 'notifications' => 'M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9 M10 21h4', 'overview' => 'M3 3h7v7H3z M14 3h7v7h-7z M3 14h7v7H3z M14 14h7v7h-7z', 'studio' => 'M3 4h18v16H3z M3 8h18 M9 8v12', 'pages' => 'M6 3h9l5 5v13H6z M14 3v6h6 M9 13h8 M9 17h8', 'media' => 'M3 4h18v16H3z M5 17l5-6 4 4 3-3 4 5 M15 8h.01', 'plugins' => 'M8 3v5 M16 3v5 M5 8h14v4a7 7 0 0 1-14 0z M12 19v3', 'themes' => 'M3 4h18v16H3z M3 8h18 M15 8v12', 'settings' => 'M4 6h16 M4 12h16 M4 18h16 M8 4v4 M16 10v4 M10 16v4', 'updates' => 'M20 11a8 8 0 1 0-3 7 M20 4v7h-7 M12 8v5l3 2', 'external' => 'M13 4h7v7 M20 4l-9 9 M10 4H4v16h16v-6', 'logout' => 'M11 4H4v16h7 M10 12h11 M17 8l4 4-4 4', 'posts' => 'M4 4h16v16H4z M8 8h8 M8 12h8 M8 16h5', 'navigation' => 'M3 5h18 M3 12h18 M3 19h18 M8 3v4 M16 10v4 M8 17v4', 'shop' => 'M3 3h2l2 12h11l3-9H6 M9 19h.01 M17 19h.01', 'seo' => 'M15 15l5 5 M17 10a7 7 0 1 1-14 0 7 7 0 0 1 14 0', 'security' => 'M12 3l8 3v6c0 5-4 8-8 9-4-1-8-4-8-9V6z M8 12l3 3 5-6' );
    return '<svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="' . esc_attr( $paths[$name] ?? $paths['overview'] ) . '"/></svg>';
}
function brendy_workspace_links() {
    $links = array( 'overview' => array( 'Pregled', brendy_workspace_url() ), 'notifications' => array( 'Obavijesti', brendy_workspace_url( 'notifications' ) ), 'studio' => array( 'Vizualni studio', brendy_workspace_url( 'studio' ) ), 'create' => array( 'Novi sadržaj', brendy_workspace_url( 'create', array( 'kind' => 'page' ) ) ), 'pages' => array( 'Stranice', brendy_workspace_url( 'pages' ) ), 'posts' => array( 'Objave', brendy_workspace_url( 'posts' ) ), 'categories' => array( 'Kategorije', brendy_workspace_url( 'categories' ) ), 'tags' => array( 'Oznake', brendy_workspace_url( 'tags' ) ), 'accounts' => array( 'Administratori', brendy_workspace_url( 'accounts' ) ), 'media' => array( 'Medijska zbirka', brendy_workspace_url( 'media' ) ), 'themes' => array( 'Teme', brendy_workspace_url( 'themes' ) ), 'plugins' => array( 'Dodaci', brendy_workspace_url( 'plugins' ) ), 'shop' => array( 'Brendy:Shop', brendy_workspace_url( 'shop' ) ), 'settings' => array( 'Postavke', brendy_workspace_url( 'settings' ) ), 'reading' => array( 'Prikaz naslovnice', brendy_workspace_url( 'reading' ) ), 'permalinks' => array( 'Trajne poveznice', brendy_workspace_url( 'permalinks' ) ), 'navigation' => array( 'Navigacija', brendy_workspace_url( 'navigation' ) ), 'seo' => array( 'SEO centar', brendy_workspace_url( 'seo' ) ), 'security' => array( 'Sigurnosni centar', brendy_workspace_url( 'security' ) ), 'updates' => array( 'Nadogradnje', brendy_workspace_url( 'updates' ) ) );
    // Native core tools retain their own capability and request validation.
    foreach ( array(
        'comments' => array( 'Komentari', 'edit-comments.php', 'edit_posts' ),
        'discussion' => array( 'Rasprava', 'options-discussion.php', 'manage_options' ),
        'writing' => array( 'Pisanje', 'options-writing.php?brendy_advanced=1', 'manage_options' ),
        'connectors' => array( 'Povezivanje usluga', 'options-connectors.php?brendy_advanced=1', 'manage_options' ),
        'import' => array( 'Uvoz sadržaja', 'import.php', 'import' ),
        'export' => array( 'Izvoz sadržaja', 'export.php', 'export' ),
        'privacy-export' => array( 'Izvoz osobnih podataka', 'export-personal-data.php', 'export_others_personal_data' ),
        'privacy-erase' => array( 'Brisanje osobnih podataka', 'erase-personal-data.php', 'erase_others_personal_data' ),
    ) as $id => $tool ) {
        if ( current_user_can( $tool[2] ) && ( 'privacy-erase' !== $id || current_user_can( 'delete_users' ) ) ) {
            $links[$id] = array( $tool[0], admin_url( $tool[1] ) );
        }
    }
    $links['compatibility'] = array( 'Napredni radni prostor', admin_url( 'index.php?brendy_advanced=1' ) );
    return $links;
}
/** Presentation-only grouping: never create, remove or change a destination or capability. */
function brendy_workspace_navigation_groups( array $links ) {
    $groups = array();
    foreach ( array(
        'Radni prostor' => array( 'overview', 'notifications' ),
        'Sadržaj' => array( 'create', 'pages', 'posts', 'categories', 'tags', 'media', 'comments' ),
        'Izgled' => array( 'studio', 'themes', 'navigation' ),
        'Proširenja' => array( 'plugins', 'shop', 'connectors' ),
        'Postavke' => array( 'settings', 'reading', 'writing', 'discussion', 'permalinks', 'accounts', 'seo' ),
        'Održavanje i alati' => array( 'security', 'updates', 'import', 'export', 'privacy-export', 'privacy-erase', 'compatibility' ),
    ) as $label => $keys ) {
        foreach ( $keys as $key ) {
            if ( array_key_exists( $key, $links ) ) { $groups[$label][$key] = $links[$key]; unset( $links[$key] ); }
        }
    }
    if ( $links ) { $groups['Ostalo'] = $links; }
    return $groups;
}
function brendy_workspace_render( $page ) {
    if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Pristup nije dopušten.', 'Brendy:CMS', array( 'response' => 403 ) ); }
    nocache_headers();
    header( 'Content-Type: text/html; charset=' . get_option( 'blog_charset' ) );
    $assets = brendy_route_url( WPMU_PLUGIN_URL . '/brendy-cms/' );
    $titles = array( 'overview' => 'Pregled', 'studio' => 'Vizualni studio', 'updates' => 'Nadogradnje', 'notifications' => 'Centar obavijesti' );
    $titles += brendy_native_titles();
    $title = $titles[$page];
    ?><!doctype html><html lang="hr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title><?php echo esc_html( $title ); ?> · Brendy:CMS</title><link rel="icon" type="image/svg+xml" href="<?php echo esc_url( $assets . 'mark.svg' ); ?>"><link rel="stylesheet" href="<?php echo esc_url( $assets . 'workspace.css?v=' . BRENDY_DISTRIBUTION_VERSION ); ?>"><script defer src="<?php echo esc_url( $assets . 'workspace.js?v=' . BRENDY_DISTRIBUTION_VERSION ); ?>"></script></head><body class="b-app"><a class="b-skip" href="#workspace">Preskoči na sadržaj</a><aside class="b-sidebar" id="b-navigation"><a class="b-brand" href="<?php echo esc_url( brendy_workspace_url() ); ?>"><span class="b-mark" aria-hidden="true"><img src="<?php echo esc_url( $assets . 'mark.svg' ); ?>" alt="" width="40" height="40"></span><span>Brendy:CMS<small>PROSTOR ZA UPRAVLJANJE</small></span></a><nav aria-label="Glavni izbornik"><?php foreach ( brendy_workspace_navigation_groups( brendy_workspace_links() ) as $group_label => $group_links ) { ?><div class="b-nav-group" role="group" aria-label="<?php echo esc_attr( $group_label ); ?>"><div class="b-nav-heading" aria-hidden="true"><?php echo esc_html( $group_label ); ?></div><?php foreach ( $group_links as $key => $link ) { ?><a <?php if ( $key === $page || ( in_array( $page, array( 'revisions', 'content-recovery' ), true ) && 'pages' === $key ) ) { echo 'aria-current="page"'; } ?> href="<?php echo esc_url( $link[1] ); ?>"><?php echo brendy_icon( $key ); ?><span><?php echo esc_html( $link[0] ); ?></span></a><?php } ?></div><?php } ?></nav><div class="b-sidefoot"><a href="<?php echo esc_url( wp_logout_url( home_url( '/' ) ) ); ?>"><?php echo brendy_icon( 'logout' ); ?> Odjava</a><a href="https://brendigo.com">Powered by Brendigo</a></div></aside><div class="b-body"><header class="b-top"><button class="b-menu" type="button" aria-controls="b-navigation" aria-expanded="false">Izbornik</button><span class="b-top-context"><strong>Brendy:CMS</strong><span> / <?php echo esc_html( $title ); ?></span></span><a class="b-button b-secondary" href="<?php echo esc_url( home_url( '/' ) ); ?>" target="_blank" rel="noopener">Otvori stranicu <?php echo brendy_icon( 'external' ); ?></a></header><main id="workspace" class="b-main" tabindex="-1"><div class="b-eyebrow">BRENDY:CMS / <?php echo esc_html( BRENDY_DISTRIBUTION_VERSION ); ?></div><h1><?php echo esc_html( $title ); ?></h1><?php if ( 'studio' === $page ) { brendy_studio_render(); } elseif ( 'updates' === $page ) { brendy_updates_render(); } elseif ( 'notifications' === $page ) { brendy_notifications_render(); } elseif ( 'overview' === $page ) { brendy_overview_render(); } else { brendy_native_render( $page ); } ?></main><footer class="b-footer"><a href="https://brendigo.com">Powered by Brendigo</a><a href="<?php echo esc_url( admin_url( 'freedoms.php' ) ); ?>">Licence i prava</a><a href="<?php echo esc_url( admin_url( 'credits.php' ) ); ?>">Autorske zasluge</a><a href="<?php echo esc_url( admin_url( 'privacy.php' ) ); ?>">Privatnost osnovne platforme</a><span>Brendy:CMS <?php echo esc_html( BRENDY_DISTRIBUTION_VERSION ); ?></span></footer></div></body></html><?php
}
function brendy_overview_render() {
    $pages = wp_count_posts( 'page' ); $posts = wp_count_posts( 'post' ); $media = wp_count_attachments(); unset( $media->trash );
    ?><p class="b-lead">Dobro došli, <?php echo esc_html( wp_get_current_user()->display_name ); ?>. Upravljajte svojim sadržajem iz jednog radnog prostora.</p><div class="b-metrics"><?php foreach ( array( array( 'Stranice', (int) ( $pages->publish ?? 0 ), 'pages' ), array( 'Objave', (int) ( $posts->publish ?? 0 ), 'posts' ), array( 'Medijske datoteke', array_sum( array_map( 'intval', (array) $media ) ), 'media' ) ) as $metric ) { ?><a class="b-panel b-metric" href="<?php echo esc_url( brendy_workspace_links()[$metric[2]][1] ); ?>"><?php echo brendy_icon( $metric[2] ); ?><span><?php echo esc_html( $metric[0] ); ?></span><strong><?php echo esc_html( $metric[1] ); ?></strong></a><?php } ?></div><section class="b-panel"><div class="b-sectionhead"><div><h2>Brze radnje</h2><p>Izradite sadržaj ili uredite izgled web-stranice.</p></div></div><div class="b-actions"><a class="b-button" href="<?php echo esc_url( brendy_workspace_url( 'create', array( 'kind' => 'page' ) ) ); ?>">Nova stranica</a><a class="b-button b-secondary" href="<?php echo esc_url( brendy_workspace_url( 'studio' ) ); ?>">Otvori vizualni studio</a><a class="b-button b-secondary" href="<?php echo esc_url( brendy_workspace_url( 'plugins' ) ); ?>">Učitaj dodatak</a><a class="b-button b-secondary" href="<?php echo esc_url( brendy_workspace_url( 'themes' ) ); ?>">Učitaj temu</a></div></section><section class="b-panel"><h2>Posljednje izmjene stranica</h2><div class="b-tablewrap"><table class="b-table"><thead><tr><th>Naslov</th><th>Stanje</th><th>Izmjena</th><th>Radnja</th></tr></thead><tbody><?php $recent = get_posts( array( 'post_type' => 'page', 'post_status' => array( 'publish', 'draft', 'pending', 'private', 'future' ), 'numberposts' => 8, 'orderby' => 'modified' ) ); foreach ( $recent as $post ) { if ( ! current_user_can( 'edit_post', $post->ID ) ) { continue; } $status = get_post_status_object( $post->post_status ); ?><tr><td><?php echo esc_html( $post->post_title ?: '(Bez naslova)' ); ?></td><td><?php echo esc_html( $status ? $status->label : $post->post_status ); ?></td><td><?php echo esc_html( get_post_modified_time( 'd.m.Y. H:i', false, $post, true ) ); ?></td><td><a href="<?php echo esc_url( brendy_content_edit_url( $post ) ); ?>">Uredi</a></td></tr><?php } if ( ! $recent ) { ?><tr><td colspan="4">Još nema stranica.</td></tr><?php } ?></tbody></table></div></section><?php
}
