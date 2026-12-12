<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Rebrand human-readable labels, not API names, URLs or stored content. */
function brendy_identity_text( $text ) {
    return preg_replace( '/(?<![\w\/.@-])WordPress(?![\w\/-]|\.[a-z0-9])/iu', 'Brendy:CMS', $text ) ?? $text;
}
/** Only translate platform-owned labels. Imported package text domains may contain
 * product names, translation keys or protocol values; do not rewrite them. */
function brendy_identity_translation( $translated, $domain ) {
    // Preserve upstream authorship and privacy statements, including the product name.
    global $pagenow;
    if ( in_array( $pagenow ?? '', array( 'about.php', 'credits.php', 'freedoms.php', 'privacy.php', 'contribute.php' ), true ) ) { return $translated; }
    return 'default' === $domain ? brendy_identity_text( $translated ) : $translated;
}
add_filter( 'gettext', static function ( $translated, $original, $domain ) {
    // Recovery mail presentation only; keep the core link, recipient and rate-limit logic intact.
    if ( 'default' === $domain ) {
        static $recovery_labels = array(
            'Error Details' => 'Pojedinosti pogreške',
            'Please contact your host for assistance with investigating this issue further.' => 'Za pomoć pri dijagnostici obratite se pružatelju hostinga.',
            'Howdy!

WordPress has a built-in feature that detects when a plugin or theme causes a fatal error on your site, and notifies you with this automated email.
###CAUSE###
First, visit your website (###SITEURL###) and check for any visible issues. Next, visit the page where the error was caught (###PAGEURL###) and check for any visible issues.

###SUPPORT###

If your site appears broken and you can\'t access your dashboard normally, WordPress now has a special "recovery mode". This lets you safely login to your dashboard and investigate further.

###LINK###

To keep your site safe, this link will expire in ###EXPIRES###. Don\'t worry about that, though: a new link will be emailed to you if the error occurs again after it expires.

When seeking help with this issue, you may be asked for some of the following information:
###DEBUG###

###DETAILS###' => 'Poštovani!

Brendy:CMS otkrio je kritičnu pogrešku dodatka ili teme na vašoj web-stranici. Ovo je automatska sigurnosna obavijest.
###CAUSE###
Provjerite web-stranicu (###SITEURL###) i stranicu na kojoj je zabilježena pogreška (###PAGEURL###).

###SUPPORT###

Ako ne možete pristupiti administraciji, način oporavka omogućuje vam sigurnu prijavu radi dijagnostike.

###LINK###

Poveznica istječe za ###EXPIRES###. Ako se pogreška ponovi nakon isteka, primit ćete novu poveznicu.

Za tehničku podršku mogu biti potrebni sljedeći podaci:
###DEBUG###

###DETAILS###

Powered by Brendigo · https://brendigo.com',
            '[%s] Your Site is Experiencing a Technical Issue' => '[%s] Brendy:CMS — tehnička poteškoća',
            'In this case, WordPress caught an error with one of your plugins, %s.' => 'Brendy:CMS zabilježio je pogrešku dodatka: %s.',
            'In this case, WordPress caught an error with your theme, %s.' => 'Brendy:CMS zabilježio je pogrešku teme: %s.',
            'WordPress version %s' => 'Verzija kompatibilne jezgre: %s',
            'Active theme: %1$s (version %2$s)' => 'Aktivna tema: %1$s (verzija %2$s)',
            'Current plugin: %1$s (version %2$s)' => 'Dodatak: %1$s (verzija %2$s)',
            'PHP version %s' => 'PHP verzija %s',
        );
        if ( isset( $recovery_labels[$original] ) ) { return $recovery_labels[$original]; }
    }
    // Preserve the branded error title without editing the upstream core renderer.
    if ( 'default' === $domain && 'WordPress &rsaquo; Error' === $original ) { return 'Brendy:CMS — pogreška'; }
    if ( 'default' === $domain && '<strong>Error:</strong> The email could not be sent. Your site may not be correctly configured to send emails. <a href="%s">Get support for resetting your password</a>.' === $original ) { return '<strong>Pogreška:</strong> E-poruka nije poslana. Provjerite postavke slanja e-pošte ili se obratite administratoru hostinga.'; }
    return brendy_identity_translation( $translated, $domain );
}, 99, 3 );
add_filter( 'gettext_with_context', static function ( $translated, $original, $context, $domain ) {
    return brendy_identity_translation( $translated, $domain );
}, 99, 4 );
add_filter( 'ngettext', static function ( $translated, $single, $plural, $number, $domain ) {
    return brendy_identity_translation( $translated, $domain );
}, 99, 5 );
add_filter( 'ngettext_with_context', static function ( $translated, $single, $plural, $number, $context, $domain ) {
    return brendy_identity_translation( $translated, $domain );
}, 99, 6 );

/** Only rewrite known local URL prefixes. Never rewrite third-party URLs. */
function brendy_route_url( $url ) {
    if ( ! is_string( $url ) || '' === $url ) { return $url; }
    $base = wp_parse_url( get_option( 'siteurl' ) );
    $parts = wp_parse_url( $url );
    if ( ! is_array( $parts ) || empty( $parts['path'] ) || empty( $base['host'] ) ) { return $url; }
    if ( isset( $parts['scheme'] ) && ! in_array( strtolower( $parts['scheme'] ), array( 'http', 'https' ), true ) ) { return $url; }
    if ( isset( $parts['user'] ) || isset( $parts['pass'] ) ) { return $url; }
    if ( isset( $parts['host'] ) ) {
        if ( 0 !== strcasecmp( $parts['host'], $base['host'] ) ) { return $url; }
        $base_port = $base['port'] ?? null;
        $url_port = $parts['port'] ?? null;
        // An explicitly written default port and its implicit form are equivalent.
        // Preserve the existing HTTP/HTTPS compatibility for URLs with no explicit port.
        if ( $base_port !== $url_port ) {
            $base_scheme = strtolower( $base['scheme'] ?? '' );
            $url_scheme = strtolower( $parts['scheme'] ?? $base_scheme );
            $defaults = array( 'http' => 80, 'https' => 443 );
            $base_port = $base_port ?? ( $defaults[$base_scheme] ?? null );
            $url_port = $url_port ?? ( $defaults[$url_scheme] ?? null );
            if ( null === $base_port || $base_port !== $url_port ) { return $url; }
        }
    }
    $root = rtrim( $base['path'] ?? '', '/' );
    $path = $parts['path'];
    if ( 0 !== strpos( $path, $root . '/' ) ) { return $url; }
    $relative = substr( $path, strlen( $root ) + 1 );
    $map = array( 'wp-admin' => 'admin', 'wp-includes' => 'cms-assets/core', 'wp-content' => 'cms-assets/content', 'wp-login.php' => 'login', 'wp-cron.php' => 'scheduler', 'wp-comments-post.php' => 'comments/submit', 'xmlrpc.php' => 'remote-api' );
    $segments = explode( '/', $relative, 2 );
    if ( ! isset( $map[ $segments[0] ] ) ) { return $url; }
    $new = $root . '/' . $map[ $segments[0] ] . ( isset( $segments[1] ) ? '/' . $segments[1] : '' );
    // Locate the path after the full authority (IPv6 and explicit ports included).
    if ( isset( $parts['host'] ) ) {
        if ( ! preg_match( '#^(?:https?:)?//[^/?\#]+#i', $url, $authority ) ) { return $url; }
        $offset = strlen( $authority[0] );
    } else { $offset = 0; }
    if ( substr( $url, $offset, strlen( $path ) ) !== $path ) { return $url; }
    return substr_replace( $url, $new, $offset, strlen( $path ) );
}
foreach ( array( 'site_url', 'network_site_url', 'admin_url', 'network_admin_url', 'user_admin_url', 'includes_url', 'content_url', 'plugins_url', 'theme_root_uri', 'stylesheet_directory_uri', 'template_directory_uri', 'script_loader_src', 'style_loader_src', 'wp_get_attachment_url', 'wp_redirect', 'login_url', 'logout_url', 'lostpassword_url' ) as $hook ) {
    add_filter( $hook, 'brendy_route_url', 99 );
}
add_filter( 'upload_dir', static function ( $data ) {
    foreach ( array( 'url', 'baseurl' ) as $key ) { if ( isset( $data[ $key ] ) ) { $data[ $key ] = brendy_route_url( $data[ $key ] ); } }
    return $data;
}, 99 );
add_filter( 'wp_calculate_image_srcset', static function ( $sources ) {
    if ( is_array( $sources ) ) { foreach ( $sources as &$source ) { $source['url'] = brendy_route_url( $source['url'] ); } unset( $source ); }
    return $sources;
}, 99 );
add_filter( 'rest_url_prefix', static function () { return 'api'; } );
add_filter( 'the_generator', '__return_empty_string', 99 );
foreach ( array( 'html', 'xhtml', 'atom', 'rss2', 'rdf', 'comment', 'export' ) as $format ) {
    add_filter( 'get_the_generator_' . $format, '__return_empty_string', 99 );
}
/** The clean public starter has its own editing surface. Imported integrations may
 * depend on the core toolbar; respect the existing preference for authenticated users. */
function brendy_frontend_toolbar_preference( $show ) {
    if ( ! $show || ! is_user_logged_in() || brendy_clean_public_theme() ) { return false; }
    // The starter's inline editor already provides an independent editing toolbar.
    if ( 'brendy-starter' === get_stylesheet() && '1' === ( $_GET['brendy_edit'] ?? null ) ) { return false; }
    return $show;
}
add_filter( 'show_admin_bar', 'brendy_frontend_toolbar_preference', 99 );
/** Scope the Brendy colors to the toolbar; never load the administration stylesheet
 * into an imported public theme or change its own form and typography styles. */
function brendy_frontend_toolbar_style() {
    if ( ! is_admin_bar_showing() ) { return; }
    wp_add_inline_style( 'admin-bar', '#wpadminbar{background:#12243a}#wpadminbar #wp-admin-bar-wp-logo>.ab-item{font-weight:750;letter-spacing:-.03em;color:#e3fbfa}#wpadminbar .brendy-toolbar-mark{display:inline-block;width:20px;height:20px;vertical-align:middle;margin-inline-end:6px;object-fit:contain}@media(min-width:783px){#wpadminbar #wp-admin-bar-wp-logo>.ab-item{padding:0 15px}}@media(max-width:782px){#wpadminbar .brendy-toolbar-mark{width:28px;height:28px;margin:0}#wpadminbar .brendy-toolbar-label{position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%)}}' );
}
add_action( 'wp_enqueue_scripts', 'brendy_frontend_toolbar_style', 99 );
add_action( 'init', static function () {
    // Preserve discovery and embed hooks when an installed integration may depend on them.
    if ( ! brendy_clean_public_theme() ) { return; }
    foreach ( array( 'wp_generator', 'rsd_link', 'wlwmanifest_link', 'wp_shortlink_wp_head', 'rest_output_link_wp_head', 'wp_oembed_add_discovery_links', 'wp_oembed_add_host_js', 'feed_links_extra' ) as $callback ) {
        remove_action( 'wp_head', $callback );
        remove_action( 'wp_head', $callback, 2 );
        remove_action( 'wp_head', $callback, 3 );
        remove_action( 'wp_head', $callback, 10 );
    }
    remove_action( 'template_redirect', 'rest_output_link_header', 11 );
    remove_action( 'template_redirect', 'wp_shortlink_header', 11 );
}, 100 );
/** HTTP field names are case-insensitive; preserve unrelated headers and security policies. */
function brendy_public_identity_headers( $headers ) {
    // External themes and extensions may use their own generator or pingback service.
    if ( ! brendy_clean_public_theme() ) { return $headers; }
    foreach ( array_keys( $headers ) as $name ) {
        if ( in_array( strtolower( (string) $name ), array( 'x-pingback', 'x-generator' ), true ) ) { unset( $headers[$name] ); }
    }
    return $headers;
}
add_filter( 'wp_headers', 'brendy_public_identity_headers', 99 );
/** Brand the core toolbar node in place so extension children and selectors survive. */
function brendy_brand_admin_toolbar( $bar ) {
    $brand = $bar->get_node( 'wp-logo' );
    if ( $brand ) {
        $mark = esc_url( brendy_route_url( WPMU_PLUGIN_URL . '/brendy-cms/mark.svg' ) );
        $title = '<img class="brendy-toolbar-mark" src="' . $mark . '" width="20" height="20" alt="" style="vertical-align:middle;margin-inline-end:6px"> <span class="brendy-toolbar-label">Brendy:CMS</span>';
        $bar->add_node( array( 'id' => 'wp-logo', 'title' => $title, 'icon' => false, 'href' => admin_url(), 'meta' => array( 'menu_title' => 'Brendy:CMS', 'title' => 'Brendy:CMS' ) ) );
        // Retain the core grouping node and third-party descendants; suppress only stock menu entries.
        $stock = array( 'about' => 'wp-logo', 'contribute' => 'wp-logo', 'wporg' => 'wp-logo-external', 'documentation' => 'wp-logo-external', 'learn' => 'wp-logo-external', 'support-forums' => 'wp-logo-external', 'feedback' => 'wp-logo-external' );
        $removed = array();
        foreach ( $stock as $id => $parent ) {
            $node = $bar->get_node( $id );
            if ( $node && $parent === $node->parent ) { $removed[$id] = $parent; }
        }
        foreach ( $bar->get_nodes() ?? array() as $node ) {
            if ( isset( $removed[$node->id] ) || ! isset( $removed[$node->parent] ) ) { continue; }
            $bar->add_node( array( 'id' => $node->id, 'parent' => $removed[$node->parent] ) );
        }
        foreach ( $removed as $id => $parent ) { $bar->remove_node( $id ); }
    }
    // Retain the core comment moderation node and its capability checks.
}
add_action( 'admin_bar_menu', 'brendy_brand_admin_toolbar', 999 );
/** Single platform-owned credit across native administration and fallback authentication. */
function brendy_brand_credit() {
    return '<a href="https://brendigo.com" target="_blank" rel="noopener noreferrer"><strong>Powered by Brendigo</strong></a>';
}
/** Replace only the core-owned initial footer. Later extension filters retain
 * their content, notices, legal credits and normal filter semantics. */
function brendy_admin_footer_credit( $text ) {
    if ( ! is_string( $text ) || ! str_starts_with( $text, '<span id="footer-thankyou">' ) ) { return $text; }
    return brendy_brand_credit();
}
add_filter( 'admin_footer_text', 'brendy_admin_footer_credit', 1 );
function brendy_admin_update_footer( $text ) {
    return '' === $text ? 'Brendy:CMS' : $text;
}
add_action( 'admin_init', static function () {
    // Replace the exact core callback, not all callbacks or extension output.
    remove_filter( 'update_footer', 'core_update_footer', 10 );
    add_filter( 'update_footer', 'brendy_admin_update_footer', 10 );
}, 98 );
/** The translated core format already supplies our brand. As a fallback,
 * replace only a stock trailing product suffix, never a site or plugin title. */
function brendy_admin_title( $title ) {
    return is_string( $title ) ? ( preg_replace( '/((?:&#8212;|&mdash;|—)\s*)WordPress$/uD', '$1Brendy:CMS', $title ) ?? $title ) : $title;
}
add_filter( 'admin_title', 'brendy_admin_title', 99 );
add_filter( 'login_headerurl', static function () { return 'https://brendigo.com'; }, 100 );
add_action( 'login_footer', static function () { echo '<p class="brendy-credit">' . brendy_brand_credit() . '</p>'; } );
add_filter( 'login_headertext', static function () { return 'Brendy:CMS by Brendigo'; } );
// Only the two core cookie errors on the authentication screen; preserve other errors.
add_filter( 'wp_login_errors', static function ( $errors ) {
    if ( $errors instanceof WP_Error && $errors->get_error_message( 'test_cookie' ) ) {
        $errors->remove( 'test_cookie' );
        $errors->add( 'test_cookie', 'Prijava nije moguća. Omogućite kolačiće u pregledniku i pokušajte ponovno. Ako se problem nastavi, obratite se administratoru web-stranice.' );
    }
    return $errors;
}, 99 );
add_action( 'wp_dashboard_setup', static function () {
    remove_meta_box( 'dashboard_primary', 'dashboard', 'side' );
    // Keep the native activity widget, including scheduled posts and comment moderation.
    remove_action( 'welcome_panel', 'wp_welcome_panel' );
    wp_add_dashboard_widget( 'brendy_overview', 'Brendy:CMS · Pregled', static function () {
        echo '<div class="brendy-overview"><h2>Dobro došli u Brendy:CMS</h2><p>Upravljajte sadržajem, izgledom i postavkama svoje web-stranice.</p><p><a class="button button-primary" href="' . esc_url( admin_url( 'post-new.php?post_type=page' ) ) . '">Nova stranica</a> <a class="button" href="' . esc_url( home_url( '/' ) ) . '">Otvori web-stranicu</a></p></div>';
    } );
}, 999 );
add_action( 'admin_init', static function () { remove_action( 'welcome_panel', 'wp_welcome_panel' ); } );
add_action( 'admin_enqueue_scripts', static function () { wp_enqueue_style( 'brendy-identity', brendy_route_url( WPMU_PLUGIN_URL . '/brendy-cms/identity.css' ), array(), '2.0.2' ); }, 99 );
add_action( 'login_enqueue_scripts', static function () { wp_enqueue_style( 'brendy-identity', brendy_route_url( WPMU_PLUGIN_URL . '/brendy-cms/identity.css' ), array(), '2.0.2' ); }, 99 );
add_action( 'admin_menu', static function () {
    foreach ( array( 'about.php', 'credits.php', 'freedoms.php', 'privacy.php', 'contribute.php' ) as $page ) { remove_menu_page( $page ); }
}, 999 );

// Avoid exposing platform discovery metadata in the public document.
add_action( 'init', static function () {
    if ( ! brendy_clean_public_theme() ) { return; }
    remove_action( 'wp_head', 'wp_oembed_add_discovery_links', 4 );
    remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
    remove_action( 'wp_print_styles', 'print_emoji_styles' );
    remove_action( 'wp_enqueue_scripts', 'wp_enqueue_emoji_styles' );
    remove_action( 'wp_footer', 'wp_print_speculation_rules' );
}, 101 );
// A plain starter page requires no block framework CSS or scripts. Keep them when content,
// an installed plugin or a different theme might depend on their selectors and handles.
add_action( 'template_redirect', static function () {
    if ( 'brendy-starter' !== get_stylesheet() || ! is_singular() || ! brendy_only_local_extensions() || is_multisite() ) { return; }
    $post = get_queried_object();
    if ( ! $post instanceof WP_Post || has_blocks( $post ) || ! brendy_public_plain_content( $post->post_content ) ) { return; }
    foreach ( array( 'wp_enqueue_global_styles', 'wp_enqueue_stored_styles', 'wp_enqueue_classic_theme_styles' ) as $callback ) {
        remove_action( 'wp_enqueue_scripts', $callback );
        remove_action( 'wp_footer', $callback, 1 );
    }
    remove_action( 'wp_head', 'wp_print_font_faces', 50 );
    add_action( 'wp_enqueue_scripts', static function () {
        foreach ( array( 'wp-block-library', 'wp-block-library-theme', 'global-styles', 'classic-theme-styles', 'wp-emoji-styles' ) as $handle ) { wp_dequeue_style( $handle ); }
        wp_dequeue_script( 'wp-embed' );
    }, PHP_INT_MAX );
}, 20 );
// Normalize only same-site asset URLs in stored markup; leave external references and stored data intact.
function brendy_public_asset_markup( $html ) {
    if ( is_admin() || ! is_string( $html ) || ! class_exists( 'WP_HTML_Tag_Processor' ) || ( false === strpos( $html, 'wp-' ) && false === strpos( $html, '&' ) ) ) { return $html; }
    $processor = new WP_HTML_Tag_Processor( $html );
    while ( $processor->next_tag() ) {
        foreach ( array( 'srcset', 'data-srcset', 'data-lazy-srcset' ) as $srcset_attr ) {
            $srcset = $processor->get_attribute( $srcset_attr );
            if ( is_string( $srcset ) && ! preg_match( '/(?:data:|%2c)/i', $srcset ) ) {
                $candidates = explode( ',', $srcset ); $valid = true; $changed = false;
                foreach ( $candidates as &$candidate ) {
                    if ( ! preg_match( '/^(\s*)(\S+)(\s+(?:[0-9]+w|[0-9]+(?:\.[0-9]+)?x))?(\s*)$/D', $candidate, $match ) ) { $valid = false; break; }
                    $url = brendy_route_url( $match[2] ); $changed = $changed || $url !== $match[2];
                    $candidate = $match[1] . $url . ( $match[3] ?? '' ) . ( $match[4] ?? '' );
                } unset( $candidate );
                if ( $valid && $changed ) { $processor->set_attribute( $srcset_attr, implode( ',', $candidates ) ); }
            }
        }
        foreach ( array( 'src', 'href', 'poster', 'data-src', 'data-lazy-src', 'data-original' ) as $attr ) {
            $url = $processor->get_attribute( $attr );
            if ( ! is_string( $url ) || ! preg_match( '#/(?:wp-includes|wp-content)/#', $url ) ) { continue; }
            $new = brendy_route_url( $url );
            if ( $new !== $url ) { $processor->set_attribute( $attr, $new ); }
        }
    }
    return $processor->get_updated_html();
}
add_filter( 'the_content', 'brendy_public_asset_markup', 999 );
add_filter( 'the_excerpt', 'brendy_public_asset_markup', 999 );
add_filter( 'widget_text_content', 'brendy_public_asset_markup', 999 );
add_filter( 'get_custom_logo', 'brendy_public_asset_markup', 999 );
add_filter( 'wp_get_attachment_image', 'brendy_public_asset_markup', 999 );

// A plain starter uses the native presentation without anonymous discovery headers.
add_action( 'init', static function () {
    if ( ! brendy_clean_public_theme() ) { return; }
    remove_action( 'wp_head', 'wp_resource_hints', 2 );
    remove_action( 'wp_head', 'wp_oembed_add_discovery_links', 10 );
}, 102 );

// Brendy:Starter does not advertise comment feeds or discovery metadata.
// Preserve feed preferences for installed third-party themes and extensions.
add_filter( 'feed_links_show_comments_feed', 'brendy_public_taxonomy_feed_preference', 99 );
add_filter( 'feed_links_extra_show_post_comments_feed', 'brendy_public_taxonomy_feed_preference', 99 );
// Taxonomy discovery is presentation, not the comments access policy.
function brendy_public_taxonomy_feed_preference( $show ) {
    return brendy_clean_public_theme() ? false : $show;
}
add_filter( 'feed_links_extra_show_category_feed', 'brendy_public_taxonomy_feed_preference', 99 );
add_filter( 'feed_links_extra_show_tag_feed', 'brendy_public_taxonomy_feed_preference', 99 );
add_action( 'init', static function () {
    if ( ! brendy_clean_public_theme() ) { return; }
    remove_action( 'wp_head', 'wp_shortlink_wp_head', 10 );
    remove_action( 'wp_head', 'wp_oembed_add_host_js', 10 );
}, 103 );

// Managed images use native responsive CSS; no external image sizing helper is required.
add_action( 'template_redirect', static function () {
    if ( ! brendy_clean_public_theme() || ! is_page() || ! function_exists( 'brendy_model_decode' ) ) { return; }
    $post = get_queried_object();
    if ( ! $post instanceof WP_Post || null === brendy_model_decode( $post->post_content ) ) { return; }
    remove_action( 'wp_head', 'wp_enqueue_img_auto_sizes_contain_css_fix', 0 );
    remove_action( 'wp_head', 'wp_print_auto_sizes_contain_css_fix', 1 );
}, 21 );

// A clean starter has no anonymous core API consumers. Keep authenticated requests,
// custom namespaces, and integrations on custom themes or plugin-enabled sites.
function brendy_public_core_api_restricted( $route ) {
    $route = rtrim( $route, '/' );
    return '' === $route || (bool) preg_match( '#^/(?:wp/v[0-9]+|oembed/[0-9.]+|wp-[a-z0-9-]+/v[0-9]+|batch/v1)(?:/|$)#iD', $route );
}
add_filter( 'rest_pre_dispatch', static function ( $result, $server, $request ) {
    if ( null !== $result || is_user_logged_in() || ! brendy_clean_public_theme() || ! brendy_public_core_api_restricted( $request->get_route() ) ) { return $result; }
    if ( apply_filters( 'brendy_allow_anonymous_core_api', '1' === (string) get_option( 'brendy_public_rest_api', '0' ), $request ) ) { return $result; }
    return new WP_Error( 'brendy_route_unavailable', 'Traženi sadržaj nije dostupan.', array( 'status' => 404 ) );
}, 5, 3 );

// Preserve the official REST discovery header and native style handle as
// compatibility identifiers. JSONP retains its existing independent policy.
add_filter( 'rest_jsonp_enabled', static function ( $enabled ) {
    return brendy_clean_public_theme() ? false : $enabled;
}, 10 );

// A clean starter has no public member directory. Do not override other installed integrations.
add_filter( 'wp_sitemaps_add_provider', static function ( $provider, $name ) {
    if ( 'users' === $name && ! is_multisite() && 'brendy-starter' === get_stylesheet() && brendy_only_local_extensions() ) { return false; }
    return $provider;
}, 10, 2 );

// Core sitemap URLs are neutral on the clean starter; plugin-owned sitemaps are untouched.
// Bundled content-only modules do not depend on the core's public discovery or block styles.
function brendy_public_plain_content( $content ) {
    if ( ! is_string( $content ) ) { return false; }
    if ( false === strpos( $content, '[' ) ) { return true; }
    if ( ! function_exists( 'get_shortcode_regex' ) ) { return false; }
    $tags = array( 'brendy_faq', 'brendy_contact', 'brendy_hours', 'brendy_notice', 'brendy_reading', 'brendy_sitemap' );
    $remaining = preg_replace_callback( '/' . get_shortcode_regex( $tags ) . '/s', static function ( $match ) {
        return empty( $match[1] ) && empty( $match[6] ) && false === strpos( $match[5] ?? '', '[' ) ? '' : $match[0];
    }, $content );
    return is_string( $remaining ) && false === strpos( $remaining, '[' );
}
function brendy_only_local_extensions() {
    $active = get_option( 'active_plugins' );
    if ( ! empty( $active ) && ( ! function_exists( 'brendy_builtin_extensions_only' ) || ! brendy_builtin_extensions_only( $active ) ) ) { return false; }
    // Must-use extensions load outside active_plugins. Treat unknown ones as compatibility consumers.
    if ( function_exists( 'wp_get_mu_plugins' ) && defined( 'WPMU_PLUGIN_DIR' ) ) {
        $own = wp_normalize_path( WPMU_PLUGIN_DIR . '/brendy-cms.php' );
        foreach ( wp_get_mu_plugins() as $file ) {
            if ( $own !== wp_normalize_path( $file ) ) { return false; }
        }
    }
    // Drop-ins may implement caching, database integration or other runtime behavior
    // without appearing in the active plugin list. Never suppress their dependencies.
    if ( defined( 'WP_CONTENT_DIR' ) ) {
        foreach ( array( 'advanced-cache.php', 'object-cache.php', 'db.php', 'sunrise.php', 'maintenance.php' ) as $dropin ) {
            if ( file_exists( WP_CONTENT_DIR . '/' . $dropin ) || is_link( WP_CONTENT_DIR . '/' . $dropin ) ) { return false; }
        }
    }
    return true;
}
function brendy_clean_public_theme() {
    return ! is_multisite() && 'brendy-starter' === get_stylesheet() && brendy_only_local_extensions();
}
function brendy_sitemap_url( $url, $path ) {
    if ( ! is_string( $path ) || ! preg_match( '#^/?wp-sitemap(?:-[a-z]+(?:-[a-z0-9_-]+)?-[1-9][0-9]*)?\.xml$#D', $path ) || ! brendy_clean_public_theme() ) { return $url; }
    return preg_replace( '#/wp-sitemap(?=(?:-[a-z0-9_-]+)?\.xml$)#D', '/sitemap', $url, 1 ) ?? $url;
}
add_filter( 'home_url', 'brendy_sitemap_url', 99, 2 );
// Existing rewrite tables may predate the alias. Resolve only exact reserved sitemap routes.
add_action( 'parse_request', static function ( $request ) {
    if ( ! brendy_clean_public_theme() || ! in_array( $_SERVER['REQUEST_METHOD'] ?? 'GET', array( 'GET', 'HEAD' ), true ) ) { return; }
    $path = $request->request;
    if ( 'sitemap.xml' === $path ) { $request->query_vars = array( 'sitemap' => 'index' ); }
    elseif ( preg_match( '#^sitemap-([a-z]+)(?:-([a-z0-9_-]+))?-([1-9][0-9]*)\.xml$#D', $path, $match ) ) {
        $request->query_vars = array( 'sitemap' => $match[1], 'sitemap-subtype' => $match[2] ?? '', 'paged' => $match[3] );
    }
}, 20 );
// Avoid printing the built-in comment/RSS discovery links on the original theme.
add_action( 'template_redirect', static function () {
    if ( ! brendy_clean_public_theme() ) { return; }
    remove_action( 'wp_head', 'feed_links', 2 );
    remove_action( 'wp_head', 'feed_links_extra', 3 );
    // On archive/search/404 views the starter renders excerpts only. Preserve styles when
    // any queried post uses blocks or shortcodes, and on plugin/custom-theme installations.
    if ( is_singular() ) { return; }
    global $wp_query;
    foreach ( $wp_query->posts ?? array() as $post ) {
        if ( ! $post instanceof WP_Post || has_blocks( $post ) || ! brendy_public_plain_content( $post->post_content ) || ! brendy_public_plain_content( $post->post_excerpt ) ) { return; }
    }
    foreach ( array( 'wp_enqueue_global_styles', 'wp_enqueue_stored_styles', 'wp_enqueue_classic_theme_styles' ) as $callback ) {
        remove_action( 'wp_enqueue_scripts', $callback ); remove_action( 'wp_footer', $callback, 1 );
    }
    remove_action( 'wp_head', 'wp_print_font_faces', 50 );
    add_action( 'wp_enqueue_scripts', static function () {
        foreach ( array( 'wp-block-library', 'wp-block-library-theme', 'global-styles', 'classic-theme-styles', 'wp-emoji-styles' ) as $handle ) { wp_dequeue_style( $handle ); }
        wp_dequeue_script( 'wp-embed' );
    }, PHP_INT_MAX );
}, 22 );

// A user-selected icon always takes precedence. The fallback is our own square mark.
function brendy_fallback_site_icon() {
    if ( ! has_site_icon() ) { echo '<link rel="icon" type="image/svg+xml" href="' . esc_url( brendy_route_url( WPMU_PLUGIN_URL . '/brendy-cms/mark.svg' ) ) . '">' . "\n"; }
}
add_action( 'login_head', 'brendy_fallback_site_icon', 10 );
// Only the first-party administration gets a fallback. External extensions keep their own head.
function brendy_admin_fallback_site_icon() {
    if ( brendy_clean_public_theme() ) { brendy_fallback_site_icon(); }
}
add_action( 'admin_head', 'brendy_admin_fallback_site_icon', 10 );

// Preserve third-party redirect attribution, replace only the original core default.
add_filter( 'x_redirect_by', static function ( $name ) { return 'WordPress' === $name ? 'Brendy:CMS' : $name; }, 99 );

// Use a consistent title even when an existing localization translates the core product name.
add_filter( 'login_title', static function ( $title, $screen_title ) {
    return esc_html( wp_strip_all_tags( $screen_title ) ) . ' &lsaquo; ' . esc_html( get_bloginfo( 'name' ) ) . ' &#8212; Brendy:CMS';
}, 100, 2 );

/** Brand only the verified core editor presentation strings. Keep original message
 * keys, domains, interpolation tokens, plugin translations and content intact. */
function brendy_editor_identity_script() {
    return <<<'JS'
(function (wp) {
    if (!wp || !wp.hooks || typeof wp.hooks.addFilter !== 'function') { return; }
    var labels = [
        '%1$s ‹ %2$s ‹ Editor — WordPress',
        'In the WordPress editor, each paragraph, image, or video is presented as a distinct “block” of content.',
        'Indicates these duotone filters come from WordPress.'
    ];
    wp.hooks.addFilter('i18n.gettext_default', 'brendy/editor-identity', function (translated, original) {
        if (typeof translated !== 'string' || labels.indexOf(original) === -1) { return translated; }
        return translated.replace(/\bWordPress\b/g, 'Brendy:CMS');
    });
})(window.wp);
JS;
}
function brendy_enqueue_editor_identity() {
    wp_add_inline_script( 'wp-i18n', brendy_editor_identity_script(), 'after' );
}
add_action( 'enqueue_block_editor_assets', 'brendy_enqueue_editor_identity', 1 );

// Replace only the upstream favicon fallback, never a site owner's icon.
function brendy_core_favicon_fallback( $url, $size, $blog_id ) {
    if ( 32 === (int) $size && $url === includes_url( 'images/w-logo-gray-white-bg.png' ) && ! has_site_icon( $blog_id ) ) {
        return content_url( 'mu-plugins/brendy-cms/mark.svg' );
    }
    return $url;
}
add_filter( 'get_site_icon_url', 'brendy_core_favicon_fallback', 20, 3 );

// Keep the core HTML error handler's status, headers, error data and exit semantics.
function brendy_html_die_handler( $message, $title = '', $args = array() ) {
    if ( is_string( $message ) && ! did_action( 'admin_head' ) ) {
        $message .= '<p><a href="https://brendigo.com" rel="noopener noreferrer">Powered by Brendigo</a> · Brendy:CMS</p>';
    }
    return _default_wp_die_handler( $message, $title, $args );
}
add_filter( 'wp_die_handler', static function ( $handler ) {
    return '_default_wp_die_handler' === $handler ? 'brendy_html_die_handler' : $handler;
}, 1 );
