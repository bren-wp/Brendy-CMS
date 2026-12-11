<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
add_action( 'after_setup_theme', static function () {
    add_theme_support( 'title-tag' );
    add_theme_support( 'post-thumbnails' );
    add_theme_support( 'responsive-embeds' );
    add_theme_support( 'align-wide' );
    add_theme_support( 'custom-logo' );
    add_theme_support( 'woocommerce' );
    register_nav_menus( array( 'main' => 'Glavna navigacija' ) );
} );
/** Keep the parent layout available when a child theme supplies its own stylesheet. */
function brendy_starter_enqueue_styles() {
    wp_enqueue_style( 'brendy-starter', get_template_directory_uri() . '/style.css', array(), '2.0.2' );
    if ( is_child_theme() ) {
        $version = wp_get_theme()->get( 'Version' );
        wp_enqueue_style( 'brendy-starter-child', get_stylesheet_uri(), array( 'brendy-starter' ), $version ?: null );
    }
}
add_action( 'wp_enqueue_scripts', 'brendy_starter_enqueue_styles' );
add_action( 'wp_enqueue_scripts', static function () {
    if ( is_singular() && comments_open() && ! post_password_required() && get_option( 'thread_comments' ) ) { wp_enqueue_script( 'comment-reply' ); }
} );
/** The theme also runs independently of the Brendy administration plugin. */
function brendy_starter_layout() {
    return function_exists( 'brendy_layout' ) ? brendy_layout() : array( 'header_title' => '', 'footer_text' => '', 'header_color' => '#14263a', 'accent_color' => '#087c80', 'show_navigation' => 1 );
}
/** The original presentation is safe only when no external runtime depends on core hooks. */
function brendy_starter_compatibility() {
    return ! function_exists( 'brendy_clean_public_theme' ) || ! brendy_clean_public_theme();
}
function brendy_starter_body_attributes() {
    if ( brendy_starter_compatibility() ) { body_class( 'brendy-site' ); }
    else { echo 'class="brendy-site"'; }
}
/** Use the complete content filter chain for integrations; native rendering on clean installs. */
function brendy_starter_entry_content() {
    if ( ! brendy_starter_compatibility() && function_exists( 'brendy_model_decode' ) && ! post_password_required() ) {
        $managed = brendy_model_decode( get_post_field( 'post_content', get_the_ID(), 'raw' ) );
        if ( null !== $managed ) {
            $rendered = brendy_model_html( $managed, true );
            echo function_exists( 'brendy_public_asset_markup' ) ? brendy_public_asset_markup( $rendered ) : $rendered;
            return;
        }
    }
    the_content();
}
function brendy_starter_contrast( $color ) {
    $hex = ltrim( $color, '#' ); if ( 3 === strlen( $hex ) ) { $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2]; }
    $rgb = array_map( static function ( $v ) { $x = hexdec( $v ) / 255; return $x <= 0.04045 ? $x / 12.92 : pow( ( $x + 0.055 ) / 1.055, 2.4 ); }, str_split( $hex, 2 ) );
    $lum = 0.2126*$rgb[0] + 0.7152*$rgb[1] + 0.0722*$rgb[2];
    return $lum > 0.179 ? '#000000' : '#ffffff';
}
function brendy_starter_navigation() {
    echo '<ul class="site-links">';
    echo '<li><a href="' . esc_url( home_url( '/' ) ) . '">Početna</a></li>';
    $custom = get_option( 'brendy_navigation', null );
    if ( is_array( $custom ) && function_exists( 'brendy_navigation_tree' ) ) {
        $tree = brendy_navigation_tree( $custom, static function ( $id ) {
            $page = get_post( $id );
            return $page && 'page' === $page->post_type && 'publish' === $page->post_status && '' === $page->post_password && (int) get_option( 'page_on_front' ) !== (int) $id ? $page : null;
        } );
        brendy_starter_navigation_branch( $tree );
    } else {
        foreach ( get_pages( array( 'parent' => 0, 'sort_column' => 'menu_order,post_title', 'post_status' => 'publish' ) ) as $page ) {
            if ( '' !== $page->post_password || (int) get_option( 'page_on_front' ) === (int) $page->ID ) { continue; }
            echo '<li><a href="' . esc_url( get_permalink( $page ) ) . '">' . esc_html( $page->post_title ) . '</a></li>';
        }
    }
    echo '</ul>';
}
function brendy_starter_navigation_branch( $tree ) {
    foreach ( $tree as $node ) {
        $page = $node['page']; $title = esc_html( $page->post_title );
        $link = '<a href="' . esc_url( get_permalink( $page ) ) . '"' . ( is_page( $page->ID ) ? ' aria-current="page"' : '' ) . '>' . $title . '</a>';
        echo '<li class="site-link-item">';
        if ( $node['children'] ) { echo '<details class="site-branch"><summary>' . $title . '</summary><ul class="site-branch-links"><li>' . $link . '</li>'; brendy_starter_navigation_branch( $node['children'] ); echo '</ul></details>'; }
        else { echo $link; }
        echo '</li>';
    }
}
add_action( 'wp_head', static function () {
    if ( ! has_site_icon() ) { echo '<link rel="icon" type="image/svg+xml" href="' . esc_url( get_template_directory_uri() . '/mark.svg' ) . '">' . "\n"; }
}, 10 );

// Public navigation uses the starter's own semantic classes, not framework-specific menu identifiers.
add_filter( 'nav_menu_css_class', static function ( $classes, $item, $args ) {
    if ( brendy_starter_compatibility() || 'main' !== ( $args->theme_location ?? '' ) ) { return $classes; }
    $mapped = array();
    foreach ( $classes as $class ) {
        if ( ! is_string( $class ) || '' === $class ) { continue; }
        if ( preg_match( '/^(?:menu-item(?:-type-.*|-object-.*|-[0-9]+)?|page_item|page-item-[0-9]+)$/D', $class ) ) { continue; }
        $mapped[] = strtr( $class, array( 'current-menu-item' => 'is-current', 'current-menu-parent' => 'is-parent', 'current-menu-ancestor' => 'is-ancestor', 'menu-item-has-children' => 'has-children', 'current_page_item' => 'is-current', 'current_page_parent' => 'is-parent', 'current_page_ancestor' => 'is-ancestor' ) );
    }
    return array_values( array_unique( array_merge( array( 'site-link-item' ), $mapped ) ) );
}, 20, 3 );
add_filter( 'nav_menu_item_id', static function ( $id, $item, $args ) { return ! brendy_starter_compatibility() && 'main' === ( $args->theme_location ?? '' ) ? '' : $id; }, 20, 3 );

// Keep user-authored CSS intact and use the native style identifier on the clean starter.
function brendy_starter_custom_css() {
    $styles = wp_get_custom_css();
    if ( ! $styles && ! is_customize_preview() ) { return; }
    $processor = new WP_HTML_Tag_Processor( '<style></style>' );
    $processor->next_tag();
    $processor->set_attribute( 'id', 'brendy-custom-css' );
    $processor->set_modifiable_text( "\n{$styles}\n" );
    echo $processor->get_updated_html() . "\n";
}
add_action( 'wp_enqueue_scripts', static function () {
    if ( function_exists( 'brendy_clean_public_theme' ) && brendy_clean_public_theme() && ! is_customize_preview() ) {
        remove_action( 'wp_head', 'wp_custom_css_cb', 101 );
        add_action( 'wp_head', 'brendy_starter_custom_css', 101 );
    }
}, 20 );

add_filter( 'the_password_form', static function ( $form, $post, $invalid ) {
    if ( ! function_exists( 'brendy_clean_public_theme' ) || ! brendy_clean_public_theme() || ! $post instanceof WP_Post ) { return $form; }
    $field = 'protected-content-' . (int) $post->ID;
    $error = $invalid ? '<p role="alert" id="' . esc_attr( $field . '-error' ) . '">Lozinka nije ispravna.</p>' : '';
    $described = $invalid ? ' aria-describedby="' . esc_attr( $field . '-error' ) . '"' : '';
    return '<form class="brendy-protected" method="post" action="' . esc_url( site_url( 'wp-login.php?action=postpass', 'login_post' ) ) . '"><input type="hidden" name="redirect_to" value="' . esc_attr( get_permalink( $post ) ) . '"><p>Ovaj je sadržaj zaštićen lozinkom.</p>' . $error . '<label for="' . esc_attr( $field ) . '">Lozinka</label><input id="' . esc_attr( $field ) . '" name="post_password" type="password" spellcheck="false" required maxlength="255"' . $described . '><button type="submit">Otvori sadržaj</button></form>';
}, 20, 3 );
