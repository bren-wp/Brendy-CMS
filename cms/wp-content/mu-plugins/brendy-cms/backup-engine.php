<?php
/** Brendigo — private, bounded snapshot and non-destructive media recovery. GPL-2.0-or-later. */
if ( PHP_SAPI !== 'cli' && ! defined( 'ABSPATH' ) ) { exit; }
require_once __DIR__ . '/update-engine.php';
const BRENDY_BACKUP_MAX_FILES = 10000;
const BRENDY_BACKUP_MAX_BYTES = 2147483648;
function brendy_backup_private( $root, $webroot, $path ) {
    $root = realpath( $root ); $webroot = realpath( $webroot );
    if ( ! $root || ! $webroot || ! is_dir( $webroot ) || $webroot === DIRECTORY_SEPARATOR || ( $root !== $webroot && 0 !== strpos( $root, $webroot . DIRECTORY_SEPARATOR ) ) ) { throw new RuntimeException( 'Nije potvrđen javni korijen instalacije.' ); }
    $state = brendy_update_state( $root, $path );
    if ( $state === $webroot || 0 === strpos( $state, $webroot . DIRECTORY_SEPARATOR ) || 0 === strpos( $webroot, $state . DIRECTORY_SEPARATOR ) || ! is_writable( $state ) ) { throw new RuntimeException( 'Mapa kopija mora biti privatna i izvan javnog korijena.' ); }
    return $state;
}
function brendy_backup_relative( $path ) {
    return is_string( $path ) && strlen( $path ) <= 1024 && ! preg_match( '#(?:^|/)\.{1,2}(?:/|$)|[\x00-\x1f\x7f:\\\\]|^/|/$|//#', $path ) && '' !== $path && preg_match( '//u', $path );
}
function brendy_backup_media_files( $root ) {
    if ( ! is_dir( $root ) || realpath( $root ) !== $root ) { throw new RuntimeException( 'Medijska mapa nije dostupna ili je simbolička poveznica.' ); }
    $files = array(); $total = 0; $nodes = 0;
    $it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::SELF_FIRST );
    foreach ( $it as $file ) {
        if ( ++$nodes > 2 * BRENDY_BACKUP_MAX_FILES ) { throw new RuntimeException( 'Dosegnuto je ograničenje broja putanja.' ); }
        $path = $file->getPathname(); $relative = substr( $path, strlen( $root ) + 1 );
        if ( $file->isLink() || ! brendy_backup_relative( $relative ) || ( ! $file->isDir() && ! $file->isFile() ) || realpath( $path ) !== $path ) { throw new RuntimeException( 'Nedopuštena medijska putanja.' ); }
        if ( $file->isDir() ) { continue; }
        $size = $file->getSize();
        if ( count( $files ) >= BRENDY_BACKUP_MAX_FILES || ( $total += $size ) > BRENDY_BACKUP_MAX_BYTES ) { throw new RuntimeException( 'Dosegnuto je ograničenje kopije.' ); }
        $files[$relative] = $size;
    }
    ksort( $files, SORT_STRING ); return $files;
}
function brendy_backup_copy( $source, $target, $size, $expected = null ) {
    clearstatcache( true, $source );
    if ( ! is_file( $source ) || realpath( $source ) !== $source || filesize( $source ) !== $size ) { throw new RuntimeException( 'Izvor kopije nije valjan.' ); }
    $in = fopen( $source, 'rb' ); if ( ! $in ) { throw new RuntimeException( 'Čitanje nije moguće.' ); }
    $out = null;
    try {
        $dir = dirname( $target ); if ( ! is_dir( $dir ) && ! mkdir( $dir, 0700, true ) ) { throw new RuntimeException( 'Mapa kopije nije stvorena.' ); }
        if ( realpath( $dir ) !== $dir || is_link( $target ) ) { throw new RuntimeException( 'Nesigurno odredište.' ); }
        $out = fopen( $target, 'xb' ); if ( ! $out || ! chmod( $target, 0600 ) ) { throw new RuntimeException( 'Datoteka kopije nije stvorena.' ); }
        $ctx = hash_init( 'sha256' ); $remaining = $size;
        while ( $remaining > 0 ) {
            $bytes = fread( $in, min( 1048576, $remaining ) );
            if ( false === $bytes || '' === $bytes || fwrite( $out, $bytes ) !== strlen( $bytes ) ) { throw new RuntimeException( 'Kopiranje nije dovršeno.' ); }
            hash_update( $ctx, $bytes ); $remaining -= strlen( $bytes );
        }
        if ( fread( $in, 1 ) !== '' || ! fflush( $out ) || ( function_exists( 'fsync' ) && ! fsync( $out ) ) ) { throw new RuntimeException( 'Izvor se promijenio ili zapis nije dovršen.' ); }
        $hash = hash_final( $ctx );
        if ( ( null !== $expected && ! hash_equals( $expected, $hash ) ) || hash_file( 'sha256', $target ) !== $hash || realpath( $source ) !== $source || hash_file( 'sha256', $source ) !== $hash ) { throw new RuntimeException( 'Integritet kopije nije potvrđen.' ); }
        return $hash;
    } finally { fclose( $in ); if ( is_resource( $out ) ) { fclose( $out ); } }
}
function brendy_backup_jsonline( $out, $record, &$size ) {
    $line = json_encode( $record, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES ) . "\n";
    if ( strlen( $line ) > 16777216 || ( $size += strlen( $line ) ) > BRENDY_BACKUP_MAX_BYTES ) { throw new RuntimeException( 'Ograničenje zapisa baze.' ); }
    if ( is_callable( $out ) ) { $out( $line ); }
    elseif ( fwrite( $out, $line ) !== strlen( $line ) ) { throw new RuntimeException( 'Pogreška zapisa baze.' ); }
}
/** Export on the existing native connection, with no wpdb reconnect/retry inside the snapshot. No SQL import. */
function brendy_backup_database( $db, $prefix, $target ) {
    if ( ! ( $db instanceof mysqli ) || ! is_string( $prefix ) || ! preg_match( '/^[A-Za-z0-9_]+$/D', $prefix ) ) { throw new RuntimeException( 'Potrebna je izravna mysqli veza i valjan prefiks.' ); }
    $streaming = is_callable( $target );
    $out = $streaming ? $target : fopen( $target, 'xb' ); if ( ! $out ) { throw new RuntimeException( 'Zapis baze nije stvoren.' ); }
    $size = 0; $tables = 0; $rows = 0; $transaction = false;
    try {
        if ( ( ! $streaming && ! chmod( $target, 0600 ) ) || ! $db->query( 'SET TRANSACTION ISOLATION LEVEL REPEATABLE READ' ) || ! $db->query( 'START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY' ) ) { throw new RuntimeException( 'Snimka baze nije pokrenuta.' ); }
        $transaction = true;
        $status = $db->query( 'SHOW TABLE STATUS' ); if ( ! $status ) { throw new RuntimeException( 'Popis tablica nije dostupan.' ); }
        $names = array();
        while ( $table = $status->fetch_assoc() ) {
            $name = $table['Name']; if ( 0 !== strpos( $name, $prefix ) ) { continue; }
            if ( ! preg_match( '/^[A-Za-z0-9_]+$/D', $name ) || 'innodb' !== strtolower( $table['Engine'] ?? '' ) || count( $names ) >= 1000 ) { throw new RuntimeException( 'Nepodržana tablica ili mehanizam pohrane.' ); }
            $names[] = $name;
        }
        $status->free(); if ( ! $names ) { throw new RuntimeException( 'Nema tablica s konfiguriranim prefiksom.' ); }
        sort( $names, SORT_STRING );
        brendy_backup_jsonline( $out, array( 'format' => 1, 'encoding' => 'base64-or-null', 'prefix' => $prefix, 'connection_charset' => $db->character_set_name() ), $size );
        foreach ( $names as $name ) {
            $schema = $db->query( 'SHOW CREATE TABLE `' . $name . '`' ); if ( ! $schema ) { throw new RuntimeException( 'Shema nije dostupna.' ); }
            $create = $schema->fetch_row(); $schema->free();
            if ( ! is_string( $create[1] ?? null ) ) { throw new RuntimeException( 'Shema nije potvrđena.' ); }
            // Explicit field list includes invisible columns on servers supporting them.
            $metadata = $db->query( 'SHOW FULL COLUMNS FROM `' . $name . '`' ); if ( ! $metadata ) { throw new RuntimeException( 'Stupci nisu dostupni.' ); }
            $fields = array();
            while ( $field = $metadata->fetch_assoc() ) {
                $column = $field['Field'] ?? null;
                if ( ! is_string( $column ) || '' === $column || strlen( $column ) > 256 || count( $fields ) >= 4096 || in_array( $column, $fields, true ) ) { throw new RuntimeException( 'Nepodržani stupac.' ); }
                $fields[] = $column;
            }
            $metadata->free(); if ( ! $fields ) { throw new RuntimeException( 'Tablica nema dostupnih stupaca.' ); }
            $select = implode( ', ', array_map( static fn( $field ) => '`' . str_replace( '`', '``', $field ) . '`', $fields ) );
            $data = $db->query( 'SELECT ' . $select . ' FROM `' . $name . '`', MYSQLI_USE_RESULT ); if ( ! $data ) { throw new RuntimeException( 'Redci nisu dostupni.' ); }
            try {
                $columns = array_map( static fn( $f ) => $f->name, $data->fetch_fields() );
                if ( $columns !== $fields ) { throw new RuntimeException( 'Stupci zapisa ne odgovaraju tablici.' ); }
                brendy_backup_jsonline( $out, array( 'table' => $name, 'schema' => base64_encode( $create[1] ), 'columns' => $columns ), $size );
                $count = 0;
                while ( true ) {
                    $row = $data->fetch_row(); if ( null === $row ) { break; } if ( false === $row ) { throw new RuntimeException( 'Čitanje retka nije uspjelo.' ); }
                    brendy_backup_jsonline( $out, array( 'row' => array_map( static fn( $v ) => null === $v ? null : base64_encode( (string) $v ), $row ) ), $size ); ++$count;
                }
                if ( $db->errno ) { throw new RuntimeException( 'Čitanje tablice nije dovršeno.' ); }
                brendy_backup_jsonline( $out, array( 'end' => $name, 'rows' => $count ), $size ); $rows += $count; ++$tables;
            } finally { $data->free(); }
        }
        if ( ! $db->commit() ) { throw new RuntimeException( 'Snimka baze nije zaključena.' ); } $transaction = false;
        if ( ! $streaming && ( ! fflush( $out ) || ( function_exists( 'fsync' ) && ! fsync( $out ) ) ) ) { throw new RuntimeException( 'Zapis baze nije dovršen.' ); }
        return array( 'tables' => $tables, 'rows' => $rows );
    } finally { try { if ( $transaction ) { $db->rollback(); } } finally { if ( ! $streaming ) { fclose( $out ); } } }
}
/** Validate the logical export without executing any schema or data. */
function brendy_backup_database_verify( $path, $expected ) {
    $in = fopen( $path, 'rb' ); if ( ! $in ) { throw new RuntimeException( 'Zapis baze nije čitljiv.' ); }
    try {
        $lines = ( static function () use ( $in ) {
            while ( false !== ( $line = fgets( $in, 16777217 ) ) ) { yield $line; }
            if ( ! feof( $in ) ) { throw new RuntimeException( 'Čitanje zapisa nije dovršeno.' ); }
        } )();
        brendy_backup_database_verify_lines( $lines, $expected );
    } finally { fclose( $in ); }
}
function brendy_backup_database_verify_lines( iterable $lines, $expected, $accept = null ) {
    $prefix = null; $table = null; $columns = 0; $tables = array(); $rows = 0; $count = 0;
    foreach ( $lines as $line ) {
            if ( ! is_string( $line ) || strlen( $line ) > 16777216 || "\n" !== substr( $line, -1 ) ) { throw new RuntimeException( 'Nepotpun redak zapisa baze.' ); }
            $record = json_decode( $line, true, 16, JSON_THROW_ON_ERROR );
            if ( ! is_array( $record ) ) { throw new RuntimeException( 'Nevaljan zapis baze.' ); }
            if ( null === $prefix ) {
                if ( 1 !== ( $record['format'] ?? null ) || 'base64-or-null' !== ( $record['encoding'] ?? null ) || ! is_string( $record['prefix'] ?? null ) || ! preg_match( '/^[A-Za-z0-9_]+$/D', $record['prefix'] ) || ! is_string( $record['connection_charset'] ?? null ) || ! preg_match( '/^[A-Za-z0-9_]+$/D', $record['connection_charset'] ) ) { throw new RuntimeException( 'Nepodržano zaglavlje baze.' ); }
                $prefix = $record['prefix']; if ( $accept ) { $accept( 'header', $record ); } continue;
            }
            if ( null === $table ) {
                $name = $record['table'] ?? null; $schema = $record['schema'] ?? null; $fields = $record['columns'] ?? null;
                if ( ! is_string( $name ) || 0 !== strpos( $name, $prefix ) || ! preg_match( '/^[A-Za-z0-9_]+$/D', $name ) || isset( $tables[$name] ) || count( $tables ) >= 1000 || ! is_string( $schema ) || '' === $schema || false === base64_decode( $schema, true ) || ! is_array( $fields ) || array_values( $fields ) !== $fields || ! $fields || count( $fields ) > 4096 ) { throw new RuntimeException( 'Nepodržana struktura tablice.' ); }
                foreach ( $fields as $field ) { if ( ! is_string( $field ) || '' === $field || strlen( $field ) > 256 ) { throw new RuntimeException( 'Neispravan stupac.' ); } }
                if ( count( array_unique( $fields ) ) !== count( $fields ) ) { throw new RuntimeException( 'Duplicirani stupac.' ); }
                $table = $name; $columns = count( $fields ); $count = 0; if ( $accept ) { $accept( 'table', $record ); } continue;
            }
            if ( array_key_exists( 'end', $record ) ) {
                if ( $table !== $record['end'] || $count !== ( $record['rows'] ?? null ) ) { throw new RuntimeException( 'Broj redaka nije potvrđen.' ); }
                $tables[$table] = true; $rows += $count; $table = null; if ( $accept ) { $accept( 'end', $record ); } continue;
            }
            $row = $record['row'] ?? null;
            if ( ! is_array( $row ) || array_values( $row ) !== $row || count( $row ) !== $columns ) { throw new RuntimeException( 'Neispravan redak baze.' ); }
            foreach ( $row as $value ) { if ( null !== $value && ( ! is_string( $value ) || false === base64_decode( $value, true ) ) ) { throw new RuntimeException( 'Neispravno kodirani podaci.' ); } }
            ++$count; if ( $accept ) { $accept( 'row', $record ); }
        }
    if ( null === $prefix || null !== $table || count( $tables ) !== $expected['tables'] || $rows !== $expected['rows'] ) { throw new RuntimeException( 'Zapis baze nije potpun.' ); }
}
function brendy_backup_id( $id ) { return is_string( $id ) && preg_match( '/^snapshot-[0-9]{8}T[0-9]{6}Z-[a-f0-9]{16}$/D', $id ); }
function brendy_backup_create( $state, $media, $database_export = null ) {
    $lock = brendy_update_lock( $state ); $id = 'snapshot-' . gmdate( 'Ymd\THis\Z' ) . '-' . bin2hex( random_bytes( 8 ) );
    $pending = $state . '/.pending-' . $id; $final = $state . '/' . $id;
    try {
        if ( 0 === strpos( $state . '/', $media . '/' ) || 0 === strpos( $media . '/', $state . '/' ) || ! mkdir( $pending, 0700 ) || ! mkdir( $pending . '/media', 0700 ) ) { throw new RuntimeException( 'Nesigurna ili nedostupna mapa kopije.' ); }
        $files = brendy_backup_media_files( $media ); $entries = array();
        foreach ( $files as $rel => $size ) { $entries[$rel] = array( 'bytes' => $size, 'sha256' => brendy_backup_copy( $media . '/' . $rel, $pending . '/media/' . $rel, $size ) ); }
        $database = null;
        if ( null !== $database_export ) {
            $path = $pending . '/database.jsonl'; $stats = $database_export( $path ); clearstatcache( true, $path );
            if ( ! is_file( $path ) || is_link( $path ) || filesize( $path ) > BRENDY_BACKUP_MAX_BYTES || ! is_int( $stats['tables'] ?? null ) || $stats['tables'] < 1 || ! is_int( $stats['rows'] ?? null ) || $stats['rows'] < 0 ) { throw new RuntimeException( 'Snimka baze nije valjana.' ); }
            $database = array( 'bytes' => filesize( $path ), 'sha256' => hash_file( 'sha256', $path ), 'tables' => $stats['tables'], 'rows' => $stats['rows'] );
        }
        if ( $files !== brendy_backup_media_files( $media ) ) { throw new RuntimeException( 'Mediji su izmijenjeni tijekom kopiranja.' ); }
        foreach ( $entries as $rel => $entry ) { if ( hash_file( 'sha256', $media . '/' . $rel ) !== $entry['sha256'] ) { throw new RuntimeException( 'Mediji su izmijenjeni tijekom kopiranja.' ); } }
        brendy_update_write( $pending . '/manifest.json', json_encode( array( 'format' => 1, 'id' => $id, 'media' => (object) $entries, 'database' => $database ), JSON_THROW_ON_ERROR ), 0600 );
        brendy_backup_verify_dir( $pending, $id );
        if ( file_exists( $final ) || is_link( $final ) || ! rename( $pending, $final ) ) { throw new RuntimeException( 'Objava kopije nije uspjela.' ); }
        return $id;
    } finally { flock( $lock, LOCK_UN ); fclose( $lock ); } // Incomplete private directories are retained for diagnosis, never reported as complete.
}
function brendy_backup_verify_dir( $dir, $id ) {
    $path = $dir . '/manifest.json';
    if ( ! brendy_backup_id( $id ) || realpath( $dir ) !== $dir || ! is_dir( $dir ) || ( fileperms( $dir ) & 0077 ) || ! is_file( $path ) || is_link( $path ) || ( fileperms( $path ) & 0077 ) || filesize( $path ) > 16777216 ) { throw new RuntimeException( 'Kopija nije dostupna ili nije privatna.' ); }
    $m = json_decode( file_get_contents( $path ), true, 32, JSON_THROW_ON_ERROR );
    if ( 1 !== ( $m['format'] ?? null ) || $id !== ( $m['id'] ?? null ) || ! is_array( $m['media'] ?? null ) || ! array_key_exists( 'database', $m ) ) { throw new RuntimeException( 'Manifest nije valjan.' ); }
    $files = brendy_backup_media_files( $dir . '/media' );
    if ( count( $files ) !== count( $m['media'] ) ) { throw new RuntimeException( 'Skup medija nije potpun.' ); }
    foreach ( $m['media'] as $rel => $entry ) {
        $rel = (string) $rel;
        if ( ! brendy_backup_relative( $rel ) || ! array_key_exists( $rel, $files ) || ( fileperms( $dir . '/media/' . $rel ) & 0077 ) || $files[$rel] !== ( $entry['bytes'] ?? null ) || ! is_string( $entry['sha256'] ?? null ) || hash_file( 'sha256', $dir . '/media/' . $rel ) !== $entry['sha256'] ) { throw new RuntimeException( 'Integritet medija nije potvrđen.' ); }
    }
    $db = $m['database']; $dbpath = $dir . '/database.jsonl';
    if ( null !== $db ) {
        if ( ! is_array( $db ) || ! is_file( $dbpath ) || is_link( $dbpath ) || ( fileperms( $dbpath ) & 0077 ) || filesize( $dbpath ) > BRENDY_BACKUP_MAX_BYTES || filesize( $dbpath ) !== ( $db['bytes'] ?? null ) || ! is_string( $db['sha256'] ?? null ) || hash_file( 'sha256', $dbpath ) !== $db['sha256'] || ! is_int( $db['tables'] ?? null ) || $db['tables'] < 1 || ! is_int( $db['rows'] ?? null ) || $db['rows'] < 0 ) { throw new RuntimeException( 'Integritet zapisa baze nije potvrđen.' ); }
        brendy_backup_database_verify( $dbpath, $db );
    } elseif ( file_exists( $dbpath ) || is_link( $dbpath ) ) { throw new RuntimeException( 'Neočekivan zapis baze.' ); }
    $actual = scandir( $dir ); $expected = array( '.', '..', 'manifest.json', 'media' ); if ( null !== $db ) { $expected[] = 'database.jsonl'; } sort( $expected ); sort( $actual ); if ( $actual !== $expected ) { throw new RuntimeException( 'Neočekivane datoteke kopije.' ); }
    return $m;
}
function brendy_backup_verify( $state, $id ) {
    if ( ! brendy_backup_id( $id ) ) { throw new RuntimeException( 'Neispravna oznaka kopije.' ); }
    $lock = brendy_update_lock( $state ); try { return brendy_backup_verify_dir( $state . '/' . $id, $id ); } finally { flock( $lock, LOCK_UN ); fclose( $lock ); }
}
function brendy_backup_stage_media( $state, $id ) {
    if ( ! brendy_backup_id( $id ) ) { throw new RuntimeException( 'Neispravna oznaka kopije.' ); }
    $lock = brendy_update_lock( $state );
    try {
        $m = brendy_backup_verify_dir( $state . '/' . $id, $id );
        $name = 'restore-' . $id . '-' . bin2hex( random_bytes( 8 ) ); $pending = $state . '/.pending-' . $name; $final = $state . '/' . $name;
        if ( ! mkdir( $pending, 0700 ) ) { throw new RuntimeException( 'Mapa povrata nije stvorena.' ); }
        foreach ( $m['media'] as $rel => $entry ) { brendy_backup_copy( $state . '/' . $id . '/media/' . $rel, $pending . '/' . $rel, $entry['bytes'], $entry['sha256'] ); }
        if ( file_exists( $final ) || is_link( $final ) || ! rename( $pending, $final ) ) { throw new RuntimeException( 'Izdvajanje nije zaključeno.' ); }
        return $name;
    } finally { flock( $lock, LOCK_UN ); fclose( $lock ); }
}

/** CLI-only data recovery into a dedicated, pre-provisioned, empty database.
 * Caller must provide a fresh mysqli connection with full schema visibility and
 * exclude other writers/DDL. Never execute snapshot SQL or delete existing data.
 */
function brendy_backup_restore_empty_database( $state, $id, mysqli $db, $destination, $prefix ) {
    if ( PHP_SAPI !== 'cli' || ! brendy_backup_id( $id ) || ! is_string( $destination ) || ! preg_match( '/^[A-Za-z0-9_]+$/D', $destination ) || ! is_string( $prefix ) || ! preg_match( '/^[A-Za-z0-9_]+$/D', $prefix ) || ! defined( 'DB_NAME' ) || ! is_string( DB_NAME ) || '' === DB_NAME || 0 === strcasecmp( DB_NAME, $destination ) ) {
        throw new RuntimeException( 'Povrat zahtijeva zasebnu praznu bazu i CLI.' );
    }
    $lock = brendy_update_lock( $state ); $transaction = false; $in = null; $statement = null;
    try {
        $manifest = brendy_backup_verify_dir( $state . '/' . $id, $id );
        $expected = $manifest['database'];
        if ( null === $expected ) { throw new RuntimeException( 'Kopija ne sadrži bazu.' ); }
        $in = fopen( $state . '/' . $id . '/database.jsonl', 'rb' );
        if ( ! $in || ! flock( $in, LOCK_SH | LOCK_NB ) ) { throw new RuntimeException( 'Zapis baze nije dostupan.' ); }
        // Both passes validate format and digest of the same opened stream.
        $scan = static function ( $accept ) use ( $in, $expected ) {
            if ( ! rewind( $in ) ) { throw new RuntimeException( 'Zapis baze nije čitljiv.' ); }
            $hash = hash_init( 'sha256' ); $size = 0;
            $lines = ( static function () use ( $in, $hash, &$size, $expected ) {
                while ( false !== ( $line = fgets( $in, 16777217 ) ) ) {
                    if ( ( $size += strlen( $line ) ) > $expected['bytes'] ) { throw new RuntimeException( 'Zapis baze je izmijenjen.' ); }
                    hash_update( $hash, $line ); yield $line;
                }
                if ( ! feof( $in ) ) { throw new RuntimeException( 'Čitanje zapisa nije dovršeno.' ); }
            } )();
            brendy_backup_database_verify_lines( $lines, $expected, $accept );
            if ( $size !== $expected['bytes'] || ! hash_equals( $expected['sha256'], hash_final( $hash ) ) ) { throw new RuntimeException( 'Zapis baze je izmijenjen.' ); }
        };
        $headers = array();
        $scan( static function ( $kind, $record ) use ( &$headers, $prefix, $db ) {
            if ( 'header' === $kind && ( $prefix !== $record['prefix'] || $db->character_set_name() !== $record['connection_charset'] ) ) { throw new RuntimeException( 'Prefiks ili kodiranje odredišta ne odgovara kopiji.' ); }
            if ( 'table' === $kind ) { $headers[$record['table']] = $record; }
        } );
        $selected = $db->query( 'SELECT DATABASE()' )->fetch_row()[0];
        if ( $selected !== $destination ) { throw new RuntimeException( 'Odredišna baza nije potvrđena.' ); }
        $mode = $db->query( 'SELECT @@SESSION.sql_mode' )->fetch_row()[0];
        if ( ! in_array( 'NO_AUTO_VALUE_ON_ZERO', explode( ',', $mode ), true ) || ! ( in_array( 'STRICT_ALL_TABLES', explode( ',', $mode ), true ) || in_array( 'STRICT_TRANS_TABLES', explode( ',', $mode ), true ) ) ) { throw new RuntimeException( 'Odredišna veza zahtijeva strogi SQL način i NO_AUTO_VALUE_ON_ZERO.' ); }
        if ( ! $db->query( 'SET TRANSACTION ISOLATION LEVEL REPEATABLE READ' ) || ! $db->begin_transaction() ) { throw new RuntimeException( 'Transakcija povrata nije pokrenuta.' ); }
        $transaction = true;
        $status = $db->query( 'SHOW TABLE STATUS' ); $actual = array();
        while ( $table = $status->fetch_assoc() ) {
            if ( 'innodb' !== strtolower( $table['Engine'] ?? '' ) ) { throw new RuntimeException( 'Odredište sadrži nepodržanu tablicu.' ); }
            $actual[] = $table['Name'];
        }
        $status->free(); $names = array_keys( $headers ); sort( $names, SORT_STRING ); sort( $actual, SORT_STRING );
        if ( $actual !== $names ) { throw new RuntimeException( 'Skup tablica odredišta ne odgovara kopiji.' ); }
        foreach ( $names as $name ) {
            $result = $db->query( 'SELECT 1 FROM `'. $name . '` LIMIT 1 FOR UPDATE' );
            $empty = 0 === $result->num_rows; $result->free();
            if ( ! $empty ) { throw new RuntimeException( 'Odredišna tablica nije prazna.' ); }
            $schema = $db->query( 'SHOW CREATE TABLE `' . $name . '`' );
            $definition = $schema->fetch_row()[1]; $schema->free();
            if ( $definition !== base64_decode( $headers[$name]['schema'], true ) ) { throw new RuntimeException( 'Shema odredišne tablice ne odgovara kopiji.' ); }
            $metadata = $db->query( 'SHOW FULL COLUMNS FROM `' . $name . '`' ); $fields = array();
            while ( $field = $metadata->fetch_assoc() ) {
                if ( preg_match( '/(?:VIRTUAL|STORED|PERSISTENT)\s+GENERATED/i', $field['Extra'] ?? '' ) ) { throw new RuntimeException( 'Generirani stupci nisu podržani.' ); }
                $fields[] = $field['Field'];
            }
            $metadata->free();
            if ( $fields !== $headers[$name]['columns'] ) { throw new RuntimeException( 'Stupci odredišta ne odgovaraju kopiji.' ); }
        }
        $triggers = $db->query( 'SHOW TRIGGERS' ); $has_triggers = 0 !== $triggers->num_rows; $triggers->free();
        $references = $db->query( 'SELECT 1 FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL LIMIT 1' );
        $has_references = 0 !== $references->num_rows; $references->free();
        if ( $has_triggers || $has_references ) { throw new RuntimeException( 'Okidači i vanjski ključevi zahtijevaju zaseban postupak povrata.' ); }
        $current = null; $count = 0;
        $scan( static function ( $kind, $record ) use ( $db, &$statement, &$current, &$count, $headers ) {
            if ( 'header' === $kind ) { return; }
            if ( 'table' === $kind ) {
                $current = $record['table'];
                if ( ! isset( $headers[$current] ) || $headers[$current] !== $record ) { throw new RuntimeException( 'Zaglavlje tablice je izmijenjeno.' ); }
                $columns = implode( ', ', array_map( static fn( $field ) => '`' . str_replace( '`', '``', $field ) . '`', $record['columns'] ) );
                $statement = $db->prepare( 'INSERT INTO `' . $current . '` (' . $columns . ') VALUES (' . implode( ',', array_fill( 0, count( $record['columns'] ), '?' ) ) . ')' );
                if ( ! $statement ) { throw new RuntimeException( 'Priprema retka nije uspjela.' ); }
                return;
            }
            if ( 'end' === $kind ) {
                $statement->close(); $statement = null;
                $result = $db->query( 'SELECT COUNT(*) FROM `' . $current . '`' );
                $actual = (int) $result->fetch_row()[0]; $result->free();
                if ( $actual !== $record['rows'] ) { throw new RuntimeException( 'Broj vraćenih redaka nije potvrđen.' ); }
                $count += $actual; $current = null; return;
            }
            $values = array_map( static fn( $value ) => null === $value ? null : base64_decode( $value, true ), $record['row'] );
            if ( ! $statement->execute( $values ) || 1 !== $statement->affected_rows || 0 !== $db->warning_count ) { throw new RuntimeException( 'Redak nije sigurno vraćen.' ); }
        } );
        if ( $count !== $expected['rows'] || ! $db->commit() ) { throw new RuntimeException( 'Transakcija povrata nije potvrđena.' ); }
        $transaction = false;
        return array( 'tables' => count( $names ), 'rows' => $count );
    } finally {
        try {
            if ( $statement instanceof mysqli_stmt ) { $statement->close(); }
            if ( $transaction ) { $db->rollback(); }
        } finally {
            if ( is_resource( $in ) ) { fclose( $in ); }
            flock( $lock, LOCK_UN ); fclose( $lock );
        }
    }
}
