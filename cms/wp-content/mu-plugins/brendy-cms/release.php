<?php
/** Signed Brendy overlay protocol. No network or execution of uploaded archives. */
if ( PHP_SAPI !== 'cli' && ! defined( 'ABSPATH' ) ) { exit; }
const BRENDY_RELEASE_MAX_BYTES = 16777216;
function brendy_release_core_path( $path ) {
    return in_array( $path, array( 'wp-load.php', 'wp-login.php', 'wp-includes/load.php', 'wp-includes/functions.php', 'wp-includes/default-constants.php', 'wp-includes/pluggable.php', 'wp-includes/user.php', 'wp-includes/media.php', 'wp-includes/class-wp-recovery-mode-email-service.php', 'wp-includes/class-wp-fatal-error-handler.php', 'wp-includes/rest-api/class-wp-rest-server.php', 'wp-includes/sitemaps/class-wp-sitemaps-renderer.php', 'wp-admin/setup-config.php', 'wp-admin/install.php', 'wp-admin/import.php', 'wp-admin/includes/upgrade.php' ), true );
}
function brendy_release_path_allowed( $path ) {
    if ( brendy_release_core_path( $path ) || 'wp-admin/includes/brendy-install.php' === $path ) { return true; }
    return is_string( $path ) && preg_match( '#^wp-content/(?:mu-plugins/brendy-cms(?:\.php|/[a-zA-Z0-9][a-zA-Z0-9_-]*\.(?:php|css|js|svg))|themes/brendy-starter/[a-zA-Z0-9][a-zA-Z0-9_-]*\.(?:php|css|js|svg)|plugins/(brendy-(?:faq|contact|hours|notice|reading|sitemap))/\1\.php)$#D', $path );
}
function brendy_release_current( $root ) {
    $file = $root . '/wp-content/mu-plugins/brendy-cms/workspace.php';
    if ( ! is_file( $file ) || is_link( $file ) || ! preg_match( "/const BRENDY_DISTRIBUTION_VERSION = '([0-9]+\.[0-9]+\.[0-9]+)';/", file_get_contents( $file ), $match ) ) { throw new RuntimeException( 'Nije moguće utvrditi verziju distribucije.' ); }
    return $match[1];
}
function brendy_release_read( $file, $public_key, $current ) {
    if ( ! is_file( $file ) || filesize( $file ) > BRENDY_RELEASE_MAX_BYTES || ! function_exists( 'openssl_verify' ) ) { throw new RuntimeException( 'Paket je nedostupan, prevelik ili nedostaje OpenSSL.' ); }
    $envelope = json_decode( file_get_contents( $file ), true, 16, JSON_THROW_ON_ERROR );
    if ( ! is_array( $envelope ) || ! is_string( $envelope['payload'] ?? null ) || ! is_string( $envelope['signature'] ?? null ) ) { throw new RuntimeException( 'Neispravan format paketa.' ); }
    $payload = base64_decode( $envelope['payload'], true ); $signature = base64_decode( $envelope['signature'], true );
    $key = openssl_pkey_get_public( $public_key );
    $details = $key ? openssl_pkey_get_details( $key ) : false;
    if ( ! $details || OPENSSL_KEYTYPE_RSA !== $details['type'] || $details['bits'] < 2048 ) { throw new RuntimeException( 'Pouzdani ključ mora biti RSA od najmanje 2048 bita.' ); }
    if ( false === $payload || false === $signature || ! $key || 1 !== openssl_verify( $payload, $signature, $key, OPENSSL_ALGO_SHA256 ) ) { throw new RuntimeException( 'Digitalni potpis nije valjan.' ); }
    $data = json_decode( $payload, true, 16, JSON_THROW_ON_ERROR );
    if ( ! is_array( $data ) || 'Brendy:CMS' !== ( $data['product'] ?? null ) || $current !== ( $data['from'] ?? null ) || ! is_string( $data['version'] ?? null ) || ! preg_match( '/^\d+\.\d+\.\d+$/D', $data['version'] ) || ! version_compare( $data['version'], $current, '>' ) || ! is_array( $data['files'] ?? null ) || count( $data['files'] ) < 1 || count( $data['files'] ) > 100 ) { throw new RuntimeException( 'Paket nije namijenjen ovoj instaliranoj verziji.' ); }
    $format = $data['format'] ?? 1;
    if ( ! in_array( $format, array( 1, 2 ), true ) ) { throw new RuntimeException( 'Nepodržan format potpisanog paketa.' ); }
    $seen = array(); $files = array(); $base_hashes = array(); $size = 0;
    foreach ( $data['files'] as $entry ) {
        if ( ! is_array( $entry ) || ! brendy_release_path_allowed( $entry['path'] ?? null ) || isset( $seen[$entry['path']] ) || ! is_string( $entry['content'] ?? null ) || ! is_string( $entry['sha256'] ?? null ) ) { throw new RuntimeException( 'Nedopuštena ili ponovljena putanja datoteke.' ); }
        $bytes = base64_decode( $entry['content'], true );
        if ( false === $bytes || ! hash_equals( hash( 'sha256', $bytes ), $entry['sha256'] ) ) { throw new RuntimeException( 'Integritet datoteke nije valjan.' ); }
        $size += strlen( $bytes ); if ( $size > 8 * 1024 * 1024 ) { throw new RuntimeException( 'Sadržaj paketa je prevelik.' ); }
        $core = brendy_release_core_path( $entry['path'] );
        if ( $core || 'wp-admin/includes/brendy-install.php' === $entry['path'] || 2 === $format || array_key_exists( 'base_sha256', $entry ) ) {
            $base = $entry['base_sha256'] ?? null;
            if ( ! array_key_exists( 'base_sha256', $entry ) || ( null === $base ? $core : ( ! is_string( $base ) || ! preg_match( '/^[a-f0-9]{64}$/D', $base ) ) ) ) {
                throw new RuntimeException( 'Nedostaje valjano očekivano polazno stanje datoteke.' );
            }
            $base_hashes[$entry['path']] = $base;
        }
        $seen[$entry['path']] = true; $files[$entry['path']] = $bytes;
    }
    $workspace = $files['wp-content/mu-plugins/brendy-cms/workspace.php'] ?? '';
    if ( ! preg_match( "/const BRENDY_DISTRIBUTION_VERSION = '([0-9]+\.[0-9]+\.[0-9]+)';/", $workspace, $match ) || $match[1] !== $data['version'] ) { throw new RuntimeException( 'Paket nema odgovarajuću oznaku verzije.' ); }
    return array( 'from' => $current, 'version' => $data['version'], 'files' => $files, 'base_hashes' => $base_hashes );
}
