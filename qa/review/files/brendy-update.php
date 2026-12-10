<?php
/** CLI-only signed overlay installer. Brendigo, GPL-2.0-or-later. */
if ( PHP_SAPI !== 'cli' ) { http_response_code( 404 ); exit; }
require_once __DIR__ . '/wp-content/mu-plugins/brendy-cms/update-engine.php';
try {
    $root = realpath( __DIR__ ); $command = $argv[1] ?? '';
    if ( 'backup-key-create' === $command ) {
        if ( 5 !== $argc ) { throw new RuntimeException( 'Uporaba: backup-key-create PRIVATNA_MAPA JAVNI_KORIJEN NOVA_DATOTEKA_KLJUCA' ); }
        require_once __DIR__ . '/wp-content/mu-plugins/brendy-cms/backup-encryption.php';
        $state = brendy_backup_private( $root, $argv[3], $argv[2] );
        brendy_backup_key_create( $argv[4], $argv[3], $state ); echo "Novi privatni ključ je stvoren. Sačuvajte prethodne ključeve.\n"; exit( 0 );
    }
    if ( in_array( $command, array( 'backup-seal', 'backup-verify-sealed', 'backup-unseal' ), true ) ) {
        if ( 6 !== $argc ) { throw new RuntimeException( 'Uporaba: backup-seal | backup-verify-sealed | backup-unseal PRIVATNA_MAPA JAVNI_KORIJEN ID DATOTEKA_KLJUCA' ); }
        require_once __DIR__ . '/wp-content/mu-plugins/brendy-cms/backup-encryption.php';
        $state = brendy_backup_private( $root, $argv[3], $argv[2] );
        $key = brendy_seal_key( $argv[5], $argv[3], $state );
        try {
            if ( 'backup-seal' === $command ) { echo 'Šifrirana kopija: ' . brendy_backup_seal( $state, $argv[4], $key ) . "\n"; }
            elseif ( 'backup-unseal' === $command ) { echo 'Privatno izdvojena snimka: ' . brendy_backup_sealed_action( $state, $argv[4], $key, true ) . "\n"; }
            else { brendy_backup_sealed_action( $state, $argv[4], $key ); echo "Autentikacija i SHA-256 šifrirane kopije potvrđeni.\n"; }
        } finally { sodium_memzero( $key ); }
        exit( 0 );
    }
    if ( in_array( $command, array( 'backup-create', 'backup-create-sealed', 'backup-verify', 'backup-stage-media' ), true ) ) {
        if ( ( 'backup-create-sealed' === $command ? 6 : 5 ) !== $argc || ( in_array( $command, array( 'backup-create', 'backup-create-sealed' ), true ) && '--maintenance' !== $argv[4] ) ) { throw new RuntimeException( 'Uporaba: backup-create PRIVATNA_MAPA JAVNI_KORIJEN --maintenance | backup-create-sealed PRIVATNA_MAPA JAVNI_KORIJEN --maintenance DATOTEKA_KLJUCA | backup-verify PRIVATNA_MAPA JAVNI_KORIJEN ID | backup-stage-media PRIVATNA_MAPA JAVNI_KORIJEN ID' ); }
        require_once __DIR__ . '/wp-content/mu-plugins/brendy-cms/backup-engine.php';
        $state = brendy_backup_private( $root, $argv[3], $argv[2] );
        if ( 'backup-verify' === $command ) { $m = brendy_backup_verify( $state, $argv[4] ); echo 'Integritet kopije: ' . count( $m['media'] ) . " medija; zapis baze: " . ( null === $m['database'] ? 'ne' : 'da' ) . ".\n"; exit( 0 ); }
        if ( 'backup-stage-media' === $command ) { echo 'Privatno izdvojeni mediji: ' . brendy_backup_stage_media( $state, $argv[4] ) . "\n"; exit( 0 ); }
        if ( ! defined( 'DISABLE_WP_CRON' ) ) { define( 'DISABLE_WP_CRON', true ); }
        require __DIR__ . '/wp-load.php';
        if ( ! function_exists( 'is_blog_installed' ) || ! is_blog_installed() || is_multisite() ) { throw new RuntimeException( 'Podržana je samo postojeća pojedinačna instalacija.' ); }
        $uploads = wp_upload_dir( null, false, true ); $media = rtrim( $uploads['basedir'] ?? '', '/' );
        if ( ! empty( $uploads['error'] ) || ! $media || realpath( $media ) !== $media ) { throw new RuntimeException( 'Medijska mapa nije potvrđena.' ); }
        global $wpdb;
        if ( 'backup-create-sealed' === $command ) {
            require_once __DIR__ . '/wp-content/mu-plugins/brendy-cms/backup-encryption.php';
            $key = brendy_seal_key( $argv[5], $argv[3], $state );
            try { $id = brendy_backup_create_sealed( $state, $media, $key, static fn( $sink ) => brendy_backup_database( $wpdb->dbh, $wpdb->prefix, $sink ) ); } finally { sodium_memzero( $key ); }
            echo 'Šifrirana snimka: ' . $id . "\n"; exit( 0 );
        }
        $id = brendy_backup_create( $state, $media, static fn( $path ) => brendy_backup_database( $wpdb->dbh, $wpdb->prefix, $path ) );
        echo 'Privatna snimka: ' . $id . "\n"; exit( 0 );
    }
    if ( ! in_array( $command, array( 'verify', 'apply', 'rollback' ), true ) || ( 'verify' === $command && 4 !== $argc ) || ( 'apply' === $command && 5 !== $argc ) || ( 'rollback' === $command && 3 !== $argc ) ) { throw new RuntimeException( 'Uporaba: verify PAKET KLJUC | apply PAKET KLJUC PRIVATNA_MAPA | rollback PRIVATNA_MAPA' ); }
    if ( 'rollback' === $command ) { brendy_update_rollback( $root, $argv[2] ); echo "Povrat dovršen.\n"; exit( 0 ); }
    $keypath = realpath( $argv[3] );
    if ( ! $keypath || strpos( $keypath, $root . '/' ) === 0 || ! is_file( $keypath ) || filesize( $keypath ) > 65536 ) { throw new RuntimeException( 'Pouzdani ključ mora biti izvan korijena instalacije.' ); }
    $key = file_get_contents( $keypath );
    if ( 'verify' === $command ) { $package = brendy_release_read( $argv[2], $key, brendy_release_current( $root ) ); echo 'Provjeren paket ' . $package['version'] . ' (' . count( $package['files'] ) . " datoteka).\n"; exit( 0 ); }
    $version = brendy_update_apply( $root, $argv[4], $argv[2], $key );
    echo 'Nadogradnja datoteka završena: ' . $version . ". Provjerite rad instalacije prije izlaska iz održavanja.\n";
} catch ( Throwable $error ) { fwrite( STDERR, 'Brendy:CMS: ' . $error->getMessage() . "\n" ); exit( 1 ); }
