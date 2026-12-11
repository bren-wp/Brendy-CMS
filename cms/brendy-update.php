<?php
/** CLI-only signed overlay installer. Brendigo, GPL-2.0-or-later. */
if ( PHP_SAPI !== 'cli' ) { http_response_code( 404 ); exit; }
require_once __DIR__ . '/wp-content/mu-plugins/brendy-cms/update-engine.php';
try {
    $root = realpath( __DIR__ ); $command = $argv[1] ?? '';
    if ( 'backup-restore-db' === $command ) {
        if ( 8 !== $argc || '--maintenance' !== $argv[7] || ! preg_match( '/^[A-Za-z0-9_]{1,64}$/D', $argv[5] ) || ! preg_match( '/^[A-Za-z0-9_]+$/D', $argv[6] ) ) { throw new RuntimeException( 'Uporaba: backup-restore-db PRIVATNA_MAPA JAVNI_KORIJEN ID ODREDISNA_BAZA PREFIKS --maintenance' ); }
        require_once __DIR__ . '/wp-content/mu-plugins/brendy-cms/backup-engine.php';
        $state = brendy_backup_private( $root, $argv[3], $argv[2] );
        if ( ! brendy_backup_id( $argv[4] ) ) { throw new RuntimeException( 'Neispravna oznaka kopije.' ); }
        if ( ! defined( 'DISABLE_WP_CRON' ) ) { define( 'DISABLE_WP_CRON', true ); }
        require __DIR__ . '/wp-load.php';
        if ( ! function_exists( 'is_blog_installed' ) || ! is_blog_installed() || is_multisite() || ! defined( 'DB_NAME' ) || 0 === strcasecmp( DB_NAME, $argv[5] ) ) { throw new RuntimeException( 'Potrebna je postojeća pojedinačna instalacija i zasebna odredišna baza.' ); }
        global $wpdb;
        // Reuse configuration, not the live connection. No credentials in command arguments.
        $address = $wpdb->parse_db_host( DB_HOST );
        if ( ! $address || 0 === strpos( DB_HOST, 'p:' ) || ! ( $wpdb->dbh instanceof mysqli ) ) { throw new RuntimeException( 'Konfiguracija baze nije podržana.' ); }
        list( $host, $port, $socket, $ipv6 ) = $address;
        if ( $ipv6 && extension_loaded( 'mysqlnd' ) ) { $host = '[' . $host . ']'; }
        mysqli_report( MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT );
        $db = mysqli_init();
        try {
            if ( ! $db || ! $db->options( MYSQLI_OPT_CONNECT_TIMEOUT, 10 ) || ! $db->real_connect( $host, DB_USER, DB_PASSWORD, $argv[5], $port, $socket, defined( 'MYSQL_CLIENT_FLAGS' ) ? MYSQL_CLIENT_FLAGS : 0 ) || ! $db->set_charset( $wpdb->dbh->character_set_name() ) ) { throw new RuntimeException( 'Odredišna veza nije potvrđena.' ); }
            // Keep server restrictions and require strict conversion and explicit zero IDs.
            $mode = $db->query( 'SELECT @@SESSION.sql_mode' )->fetch_row()[0];
            $modes = array_filter( explode( ',', $mode ) );
            $modes = array_unique( array_merge( $modes, array( 'STRICT_ALL_TABLES', 'NO_AUTO_VALUE_ON_ZERO' ) ) );
            $mode = implode( ',', $modes );
            if ( ! preg_match( '/^[A-Z0-9_,]+$/D', $mode ) || ! $db->query( "SET SESSION sql_mode = '" . $mode . "'" ) ) { throw new RuntimeException( 'SQL način nije potvrđen.' ); }
            $stats = brendy_backup_restore_empty_database( $state, $argv[4], $db, $argv[5], $argv[6] );
            echo 'Povrat u zasebnu bazu: ' . $stats['tables'] . ' tablica; ' . $stats['rows'] . " redaka.\n";
        } catch ( Throwable $error ) {
            // Database exceptions may include private row values or credentials.
            throw new RuntimeException( 'Povrat baze nije potvrđen. Provjerite kopiju, prazno odredište, shemu, dozvole i SQL konfiguraciju.' );
        } finally { if ( $db instanceof mysqli ) { try { $db->close(); } catch ( Throwable $ignored ) {} } }
        exit( 0 );
    }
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
