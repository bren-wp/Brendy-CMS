<?php
/** Brendigo — read-only comparison with the shipped release manifest. */
if ( ! defined( 'ABSPATH' ) ) { exit; }
function brendy_integrity_path( $root, $relative ) {
    if ( ! is_string( $relative ) || ! preg_match( '#^(?:wp-admin/|wp-includes/|wp-content/mu-plugins/|wp-content/themes/brendy-starter/|wp-content/plugins/brendy-(?:faq|contact|hours|notice|reading|sitemap)/|wp-content/languages/|(?:index|wp-[a-z-]+|xmlrpc|brendy-update)\.php$|\.htaccess$|license\.txt$)#D', $relative ) || preg_match( '#(?:^|/)\.{1,2}(?:/|$)|[\x00-\x1f\x7f:]#', $relative ) || false !== strpos( $relative, chr(92) ) || 'wp-config.php' === $relative ) { return null; }
    $path = rtrim( $root, DIRECTORY_SEPARATOR );
    foreach ( explode( '/', $relative ) as $part ) {
        if ( '' === $part ) { return null; }
        $path .= DIRECTORY_SEPARATOR . $part;
        if ( is_link( $path ) ) { return null; }
    }
    return $path;
}
function brendy_integrity_scan( $root, $manifest, $max_seconds = 12 ) {
    $root = realpath( $root );
    if ( ! $root || ! is_array( $manifest ) || ! is_array( $manifest['files'] ?? null ) || count( $manifest['files'] ) > 6000 ) { throw new RuntimeException( 'Manifest nije valjan.' ); }
    $result = array( 'total' => count( $manifest['files'] ), 'ok' => 0, 'issues' => array(), 'checked' => 0 ); $start = microtime( true );
    foreach ( $manifest['files'] as $relative => $entry ) {
        if ( microtime( true ) - $start >= $max_seconds ) { break; }
        $path = brendy_integrity_path( $root, $relative );
        if ( ! is_array( $entry ) || ! is_int( $entry['size'] ?? null ) || $entry['size'] < 0 || ! is_string( $entry['sha256'] ?? null ) || ! preg_match( '/^[a-f0-9]{64}$/D', $entry['sha256'] ) ) { throw new RuntimeException( 'Neispravan zapis manifesta.' ); }
        ++$result['checked'];
        if ( ! $path ) { $status = 'unsafe'; }
        elseif ( ! is_file( $path ) ) { $status = 'missing'; }
        elseif ( ! is_readable( $path ) ) { $status = 'unreadable'; }
        else {
            clearstatcache( true, $path );
            // Avoid hashing arbitrary oversized replacements. Never execute inspected files.
            if ( filesize( $path ) !== $entry['size'] ) { $status = 'modified'; }
            else { $hash = hash_file( 'sha256', $path ); $status = is_string( $hash ) && hash_equals( $entry['sha256'], $hash ) ? 'ok' : 'modified'; }
        }
        if ( 'ok' === $status ) { ++$result['ok']; } else { $result['issues'][$relative] = $status; }
    }
    return $result;
}
function brendy_integrity_render() {
    $report = null; $error = false;
    if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) && isset( $_POST['brendy_integrity_check'] ) ) {
        if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Pristup nije dopušten.', 'Brendy:CMS', array( 'response' => 403 ) ); }
        check_admin_referer( 'brendy_integrity_check' );
        try {
            $manifest = require __DIR__ . '/integrity-manifest.php';
            if ( ( $manifest['version'] ?? null ) !== BRENDY_DISTRIBUTION_VERSION ) { throw new RuntimeException(); }
            $report = brendy_integrity_scan( ABSPATH, $manifest );
        } catch ( Throwable $e ) { $error = true; }
    }
    ?><section class="b-panel"><h2>Integritet distribucije</h2><p>Usporedite isporučene datoteke s lokalnim SHA-256 manifestom verzije. Provjera je samo za čitanje i obuhvaća isporučene Brendy dodatke, ali ne korisničke dodatke, medije, konfiguraciju ni bazu. Generirana pravila poslužitelja i sam manifest nisu uključeni. Legitimne nadogradnje jezgre također mogu proizvesti razlike. Lokalni manifest nije neovisni sigurnosni dokaz.</p><form method="post"><?php wp_nonce_field( 'brendy_integrity_check' ); ?><button class="b-button" name="brendy_integrity_check" value="1" type="submit">Provjeri integritet sada</button></form><?php if ( $error ) { ?><p role="alert">Provjera nije dovršena. Provjerite verziju i manifest.</p><?php } elseif ( $report ) { ?><p role="status">Podudarno: <?php echo esc_html( $report['ok'] ); ?>; provjereno: <?php echo esc_html( $report['checked'] ); ?> / <?php echo esc_html( $report['total'] ); ?>. <?php echo $report['checked'] === $report['total'] ? 'Provjera je dovršena.' : 'Vremensko ograničenje — provjera nije potpuna.'; ?></p><?php if ( $report['issues'] ) { ?><div class="b-tablewrap"><table class="b-table"><thead><tr><th>Datoteka</th><th>Stanje</th></tr></thead><tbody><?php foreach ( array_slice( $report['issues'], 0, 100, true ) as $file => $status ) { ?><tr><td><?php echo esc_html( $file ); ?></td><td><?php echo esc_html( array( 'missing' => 'Nedostaje', 'modified' => 'Razlikuje se', 'unsafe' => 'Nedopuštena putanja', 'unreadable' => 'Nečitljivo' )[$status] ); ?></td></tr><?php } ?></tbody></table></div><p>Ukupno razlika: <?php echo esc_html( count( $report['issues'] ) ); ?>. Prikazuje se najviše 100. Ne brišite datoteke samo na temelju ove provjere.</p><?php } } ?></section><?php
}
