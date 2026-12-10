<?php
/** Brendigo — hierarchical navigation model, compatible with flat installations. */
if ( ! defined( 'ABSPATH' ) ) { exit; }
function brendy_navigation_nodes( $stored ) {
    if ( ! is_array( $stored ) || ! brendy_model_list( $stored ) || count( $stored ) > 100 ) { return array(); }
    $nodes = array();
    foreach ( $stored as $item ) {
        if ( is_int( $item ) ) { $item = array( 'id' => $item, 'parent' => 0 ); }
        if ( ! is_array( $item ) || ! is_int( $item['id'] ?? null ) || ! is_int( $item['parent'] ?? null ) || $item['id'] < 1 || $item['parent'] < 0 || isset( $nodes[$item['id']] ) ) { return array(); }
        $nodes[$item['id']] = array( 'id' => $item['id'], 'parent' => $item['parent'] );
    }
    foreach ( $nodes as $node ) {
        $seen = array( $node['id'] => true ); $parent = $node['parent']; $depth = 1;
        while ( $parent ) {
            if ( ! isset( $nodes[$parent] ) || isset( $seen[$parent] ) || ++$depth > 3 ) { return array(); }
            $seen[$parent] = true; $parent = $nodes[$parent]['parent'];
        }
    }
    return array_values( $nodes );
}
function brendy_navigation_validate_tree( $ids, $parents ) {
    if ( ! is_array( $parents ) ) { throw new InvalidArgumentException( 'Neispravna hijerarhija.' ); }
    $ids = brendy_navigation_validate( $ids ); $nodes = array();
    foreach ( $ids as $id ) {
        if ( (int) get_option( 'page_on_front' ) === $id ) { throw new InvalidArgumentException( 'Početna je već uključena.' ); }
        $parent = $parents[$id] ?? '0';
        if ( ! is_string( $parent ) || ! preg_match( '/^(?:0|[1-9][0-9]{0,9})$/D', $parent ) ) { throw new InvalidArgumentException( 'Neispravan nadređeni element.' ); }
        $nodes[] = array( 'id' => $id, 'parent' => (int) $parent );
    }
    $valid = brendy_navigation_nodes( $nodes );
    if ( count( $valid ) !== count( $nodes ) ) { throw new InvalidArgumentException( 'Izbornik sadrži petlju, nedostajućeg roditelja ili više od tri razine.' ); }
    return $valid;
}
function brendy_navigation_tree( $stored, $resolve ) {
    $nodes = brendy_navigation_nodes( $stored ); $children = array();
    foreach ( $nodes as $node ) { $children[$node['parent']][] = $node['id']; }
    $walk = static function ( $parent ) use ( &$walk, $children, $resolve ) {
        $out = array();
        foreach ( $children[$parent] ?? array() as $id ) {
            $page = $resolve( $id );
            // Do not expose a child subtree if the parent is no longer public.
            if ( ! $page ) { continue; }
            $out[] = array( 'page' => $page, 'children' => $walk( $id ) );
        }
        return $out;
    };
    return $walk( 0 );
}
