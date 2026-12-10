<?php
/** Brendigo — portable, bounded document model. GPL-2.0-or-later. */
if ( ! defined( 'ABSPATH' ) ) { exit; }
function brendy_model_id() { return bin2hex( random_bytes( 16 ) ); }
function brendy_model_list( $value ) { return is_array( $value ) && ( ! $value || array_keys( $value ) === range( 0, count( $value ) - 1 ) ); }
function brendy_model_validate( $model ) {
    if ( ! is_array( $model ) || array_keys( $model ) !== array( 'sections' ) || ! is_array( $model['sections'] ) || ! brendy_model_list( $model['sections'] ) || count( $model['sections'] ) < 1 || count( $model['sections'] ) > 30 ) { throw new InvalidArgumentException( 'Neispravan raspored.' ); }
    $seen = array(); $total = 0;
    $id = static function ( $value ) use ( &$seen ) {
        if ( ! is_string( $value ) || ! preg_match( '/^[a-f0-9]{32}$/D', $value ) || isset( $seen[$value] ) ) { throw new InvalidArgumentException( 'Neispravan ili ponovljen identitet elementa.' ); }
        $seen[$value] = true; return $value;
    };
    $out = array( 'sections' => array() );
    foreach ( $model['sections'] as $section ) {
        if ( ! is_array( $section ) || ! is_array( $section['items'] ?? null ) || ! brendy_model_list( $section['items'] ) || ! in_array( $section['style'] ?? null, array( 'plain', 'accent', 'soft' ), true ) ) { throw new InvalidArgumentException( 'Neispravan odjeljak.' ); }
        $clean = array( 'id' => $id( $section['id'] ?? null ), 'style' => $section['style'], 'items' => array() );
        if ( array_key_exists( 'columns', $section ) ) {
            if ( ! in_array( $section['columns'], array( 1, 2, 3 ), true ) ) { throw new InvalidArgumentException( 'Neispravan broj stupaca.' ); }
            $clean['columns'] = $section['columns'];
        }
        foreach ( array( 'tablet', 'mobile' ) as $device ) {
            if ( array_key_exists( $device, $section ) ) {
                if ( ! in_array( $section[$device], array( 1, 2, 3 ), true ) || ( 'mobile' === $device && $section[$device] > 2 ) ) { throw new InvalidArgumentException( 'Neispravan responzivni raspored.' ); }
                $clean[$device] = $section[$device];
            }
        }
        if ( array_key_exists( 'gap', $section ) ) {
            if ( ! in_array( $section['gap'], array( 'compact', 'normal', 'airy' ), true ) ) { throw new InvalidArgumentException( 'Neispravan razmak.' ); }
            $clean['gap'] = $section['gap'];
        }
        foreach ( $section['items'] as $item ) {
            if ( ++$total > 200 || ! is_array( $item ) || ! in_array( $item['type'] ?? null, array( 'heading', 'paragraph', 'quote', 'code', 'list', 'image', 'video', 'audio', 'extension' ), true ) || ! is_string( $item['text'] ?? null ) || strlen( $item['text'] ) > 16000 || ! preg_match( '//u', $item['text'] ) || preg_match( '/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $item['text'] ) ) { throw new InvalidArgumentException( 'Neispravan sadržaj elementa.' ); }
            $node = array( 'id' => $id( $item['id'] ?? null ), 'type' => $item['type'], 'text' => str_replace( array( "\r\n", "\r" ), "\n", $item['text'] ) );
            if ( 'extension' === $item['type'] && ( ! function_exists( 'brendy_extension_parse' ) || null === brendy_extension_parse( $node['text'] ) ) ) { throw new InvalidArgumentException( 'Neispravne postavke Brendy dodatka.' ); }
            if ( 'image' === $item['type'] ) {
                if ( ! is_int( $item['media'] ?? null ) || $item['media'] < 1 || $item['media'] > 2147483647 || ! is_string( $item['alt'] ?? null ) || strlen( $item['alt'] ) > 1000 || ! preg_match( '//u', $item['alt'] ) || preg_match( '/[\x00-\x1F]/', $item['alt'] ) ) { throw new InvalidArgumentException( 'Neispravna slika.' ); }
                $node['media'] = $item['media']; $node['alt'] = $item['alt'];
            }
            if ( in_array( $item['type'], array( 'video', 'audio' ), true ) ) {
                if ( ! is_int( $item['media'] ?? null ) || $item['media'] < 1 || $item['media'] > 2147483647 ) { throw new InvalidArgumentException( 'Neispravan medij.' ); }
                $node['media'] = $item['media'];
            }
            $clean['items'][] = $node;
        }
        $out['sections'][] = $clean;
    }
    return $out;
}
function brendy_model_html( $model, $live = false ) {
    $html = '';
    foreach ( $model['sections'] as $section ) {
        $classes = 'layout-section layout-' . $section['style'];
        if ( isset( $section['columns'] ) ) { $classes .= ' layout-cols-' . $section['columns']; }
        foreach ( array( 'tablet', 'mobile' ) as $device ) { if ( isset( $section[$device] ) ) { $classes .= ' layout-' . $device . '-' . $section[$device]; } }
        if ( isset( $section['gap'] ) ) { $classes .= ' layout-gap-' . $section['gap']; }
        $html .= '<section class="' . $classes . '" data-element="' . $section['id'] . '">';
        foreach ( $section['items'] as $item ) {
            if ( 'extension' === $item['type'] ) {
                // Stored fallback is inert; only the live native renderer runs the known module.
                $output = $live && function_exists( 'brendy_extension_output' ) ? brendy_extension_output( $item['text'] ) : '';
                $html .= '<div class="layout-extension" data-element="' . $item['id'] . '">' . $output . '</div>'; continue;
            }
            if ( 'image' === $item['type'] ) {
                $caption = brendy_model_text( $item['text'] );
                $html .= '<figure class="layout-image" data-element="' . $item['id'] . '" data-media="' . $item['media'] . '">';
                if ( $live && function_exists( 'brendy_media_public_image' ) ) {
                    $url = brendy_media_public_image( $item['media'] );
                    if ( $url ) { $html .= '<img src="' . esc_url( $url ) . '" alt="' . brendy_model_text( $item['alt'] ) . '" loading="lazy" decoding="async">'; }
                    else { $html .= '<span class="media-unavailable">Slika nije dostupna.</span>'; }
                }
                if ( '' !== $caption ) { $html .= '<figcaption>' . str_replace( "\n", '<br>', $caption ) . '</figcaption>'; }
                $html .= '</figure>'; continue;
            }
            if ( in_array( $item['type'], array( 'video', 'audio' ), true ) ) {
                $tag = $item['type'];
                $html .= '<figure class="layout-av" data-element="' . $item['id'] . '" data-media="' . $item['media'] . '">';
                if ( $live && function_exists( 'brendy_media_public' ) ) {
                    $url = brendy_media_public( $item['media'], $tag );
                    $html .= $url ? '<' . $tag . ' controls preload="none" src="' . esc_url( $url ) . '"></' . $tag . '>' : '<span class="media-unavailable">Medij nije dostupan.</span>';
                }
                if ( '' !== $item['text'] ) { $html .= '<figcaption>' . str_replace( "\n", '<br>', brendy_model_text( $item['text'] ) ) . '</figcaption>'; }
                $html .= '</figure>'; continue;
            }
            $tag = array( 'heading' => 'h2', 'paragraph' => 'p', 'quote' => 'blockquote', 'code' => 'pre', 'list' => 'ul' )[$item['type']];
            // Escape shortcode brackets as well as HTML; the model contains text, never executable markup.
            $text = brendy_model_text( $item['text'] );
            $body = 'list' === $item['type'] ? '<li>' . implode( '</li><li>', explode( "\n", $text ) ) . '</li>' : ( 'code' === $item['type'] ? $text : str_replace( "\n", '<br>', $text ) );
            $html .= '<' . $tag . ' data-element="' . $item['id'] . '">' . $body . '</' . $tag . '>';
        }
        $html .= '</section>';
    }
    return $html;
}
function brendy_model_text( $text ) { return str_replace( array( '[', ']' ), array( '&#91;', '&#93;' ), htmlspecialchars( $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' ) ); }
function brendy_model_encode( $model ) {
    $model = brendy_model_validate( $model );
    $json = json_encode( $model, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR );
    if ( strlen( $json ) > 524288 ) { throw new InvalidArgumentException( 'Dokument je prevelik.' ); }
    return '<!--brendy-layout-v1:' . base64_encode( $json ) . '-->' . brendy_model_html( $model );
}
function brendy_model_decode( $content ) {
    if ( ! is_string( $content ) || strlen( $content ) > 4000000 || ! preg_match( '/^<!--brendy-layout-v1:([A-Za-z0-9+\/=]+)-->/', $content, $m ) ) { return null; }
    try {
        $json = base64_decode( $m[1], true );
        if ( false === $json || strlen( $json ) > 524288 ) { return null; }
        $model = brendy_model_validate( json_decode( $json, true, 12, JSON_THROW_ON_ERROR ) );
        return hash_equals( brendy_model_encode( $model ), $content ) ? $model : null;
    } catch ( Throwable $e ) { return null; }
}
function brendy_model_empty() { return array( 'sections' => array( array( 'id' => brendy_model_id(), 'style' => 'plain', 'items' => array() ) ) ); }
