<?php
/** Brendigo — authenticated, bounded snapshot sealing. GPL-2.0-or-later. */
if ( PHP_SAPI !== 'cli' ) { exit; }
require_once __DIR__ . '/backup-engine.php';
const BRENDY_SEAL_MAGIC = "BCMS-SEAL1\n";
const BRENDY_SEAL_CHUNK = 1048576;
const BRENDY_SEAL_MANIFEST = 16777216;
function brendy_seal_key( $path, $webroot, $state ) {
    if ( ! function_exists( 'sodium_crypto_secretstream_xchacha20poly1305_init_push' ) ) { throw new RuntimeException( 'Potrebna je PHP ekstenzija Sodium.' ); }
    $webroot = realpath( $webroot );
    if ( ! $webroot || realpath( $path ) !== $path || ! is_file( $path ) || is_link( $path ) || 0 === strpos( $path, $webroot . '/' ) || 0 === strpos( $path, $state . '/' ) ) { throw new RuntimeException( 'Ključ mora biti zasebna privatna datoteka izvan javne mape i mape kopija.' ); }
    $in = fopen( $path, 'rb' ); if ( ! $in ) { throw new RuntimeException( 'Ključ nije dostupan.' ); }
    try {
        $st = fstat( $in ); $at = lstat( $path );
        if ( ! $st || ! $at || $st['ino'] !== $at['ino'] || $st['dev'] !== $at['dev'] || ( $st['mode'] & 0077 ) || $st['nlink'] !== 1 || $st['size'] !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES ) { throw new RuntimeException( 'Ključ mora imati 32 binarna bajta i privatne dozvole.' ); }
        return brendy_seal_read( $in, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES );
    } finally { fclose( $in ); }
}
function brendy_seal_read( $in, $length ) {
    $data = '';
    while ( strlen( $data ) < $length ) {
        $part = fread( $in, $length - strlen( $data ) );
        if ( false === $part || '' === $part ) { throw new RuntimeException( 'Nepotpun šifrirani zapis.' ); }
        $data .= $part;
    }
    return $data;
}
function brendy_seal_write( $out, $bytes ) {
    if ( fwrite( $out, $bytes ) !== strlen( $bytes ) ) { throw new RuntimeException( 'Zapis nije dovršen.' ); }
}
function brendy_seal_push( $out, &$stream, $data, $id, $tag ) {
    $cipher = sodium_crypto_secretstream_xchacha20poly1305_push( $stream, $data, $id, $tag );
    brendy_seal_write( $out, pack( 'N', strlen( $cipher ) ) ); brendy_seal_write( $out, $cipher );
}
function brendy_seal_pull( $in, &$stream, $id, $limit, $tag ) {
    $len = unpack( 'N', brendy_seal_read( $in, 4 ) )[1]; $overhead = SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES;
    if ( $len < $overhead || $len > $limit + $overhead ) { throw new RuntimeException( 'Nedopuštena duljina šifriranog zapisa.' ); }
    $result = sodium_crypto_secretstream_xchacha20poly1305_pull( $stream, brendy_seal_read( $in, $len ), $id );
    if ( false === $result || $tag !== $result[1] ) { throw new RuntimeException( 'Autentikacija šifriranog zapisa nije uspjela.' ); }
    return $result[0];
}
/** Only manifest-declared relative paths are accepted; no archive paths or SQL are executed. */
function brendy_seal_entries( $m, $id ) {
    if ( ! is_array( $m ) || 1 !== ( $m['format'] ?? null ) || $id !== ( $m['id'] ?? null ) || ! is_array( $m['media'] ?? null ) || count( $m['media'] ) > BRENDY_BACKUP_MAX_FILES || ! array_key_exists( 'database', $m ) ) { throw new RuntimeException( 'Nevaljan manifest šifrirane kopije.' ); }
    $entries = array(); $total = 0;
    $check = static function ( $entry ) {
        if ( ! is_array( $entry ) || ! is_int( $entry['bytes'] ?? null ) || $entry['bytes'] < 0 || $entry['bytes'] > BRENDY_BACKUP_MAX_BYTES || ! is_string( $entry['sha256'] ?? null ) || ! preg_match( '/^[a-f0-9]{64}$/D', $entry['sha256'] ) ) { throw new RuntimeException( 'Nevaljan zapis integriteta.' ); }
    };
    foreach ( $m['media'] as $path => $entry ) {
        if ( ! brendy_backup_relative( (string) $path ) ) { throw new RuntimeException( 'Nedopuštena putanja kopije.' ); }
        $check( $entry ); if ( ( $total += $entry['bytes'] ) > BRENDY_BACKUP_MAX_BYTES ) { throw new RuntimeException( 'Prevelika medijska kopija.' ); }
        $entries['media/' . $path] = $entry;
    }
    if ( null !== $m['database'] ) {
        $check( $m['database'] );
        if ( ! is_int( $m['database']['tables'] ?? null ) || $m['database']['tables'] < 1 || $m['database']['tables'] > 1000 || ! is_int( $m['database']['rows'] ?? null ) || $m['database']['rows'] < 0 ) { throw new RuntimeException( 'Statistika zapisa baze nije valjana.' ); }
        $entries['database.jsonl'] = $m['database'];
    }
    return $entries;
}
function brendy_seal_open_output( $path ) {
    $old = umask( 0077 );
    try { $out = fopen( $path, 'xb' ); } finally { umask( $old ); }
    if ( ! $out ) { throw new RuntimeException( 'Odredište već postoji ili nije dostupno.' ); }
    return $out;
}
function brendy_seal_flush( $out ) {
    if ( ! fflush( $out ) || ( function_exists( 'fsync' ) && ! fsync( $out ) ) ) { throw new RuntimeException( 'Zapis nije potvrđen na disku.' ); }
}
function brendy_backup_seal( $state, $id, $key ) {
    if ( ! brendy_backup_id( $id ) ) { throw new RuntimeException( 'Neispravna oznaka kopije.' ); }
    $lock = brendy_update_lock( $state ); $out = null; $owned = false; $stream = null;
    $final = $state . '/sealed-' . $id . '.bcs'; $pending = $state . '/.pending-seal-' . bin2hex( random_bytes( 16 ) );
    try {
        if ( file_exists( $final ) || is_link( $final ) ) { throw new RuntimeException( 'Šifrirana kopija već postoji.' ); }
        $dir = $state . '/' . $id; $m = brendy_backup_verify_dir( $dir, $id ); $entries = brendy_seal_entries( $m, $id );
        $manifest = json_encode( $m, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES );
        if ( strlen( $manifest ) > BRENDY_SEAL_MANIFEST ) { throw new RuntimeException( 'Manifest je prevelik.' ); }
        list( $stream, $header ) = sodium_crypto_secretstream_xchacha20poly1305_init_push( $key );
        $out = brendy_seal_open_output( $pending ); $owned = true;
        brendy_seal_write( $out, BRENDY_SEAL_MAGIC . $header );
        $message = SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE;
        brendy_seal_push( $out, $stream, $manifest, $id, $message );
        foreach ( $entries as $path => $entry ) {
            $source = $dir . '/' . $path;
            if ( realpath( $source ) !== $source || ! is_file( $source ) ) { throw new RuntimeException( 'Neispravan izvor kopije.' ); }
            $in = fopen( $source, 'rb' ); if ( ! $in ) { throw new RuntimeException( 'Izvor nije čitljiv.' ); }
            try {
                $left = $entry['bytes']; $hash = hash_init( 'sha256' );
                while ( $left > 0 ) { $bytes = brendy_seal_read( $in, min( BRENDY_SEAL_CHUNK, $left ) ); $left -= strlen( $bytes ); hash_update( $hash, $bytes ); brendy_seal_push( $out, $stream, $bytes, $id, $message ); }
                if ( fread( $in, 1 ) !== '' || ! hash_equals( $entry['sha256'], hash_final( $hash ) ) ) { throw new RuntimeException( 'Izvor kopije je izmijenjen.' ); }
            } finally { fclose( $in ); }
        }
        brendy_seal_push( $out, $stream, '', $id, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL ); brendy_seal_flush( $out ); fclose( $out ); $out = null;
        // Read back and authenticate every frame before publishing, without writing plaintext.
        brendy_seal_decode( $pending, $id, $key, null );
        if ( file_exists( $final ) || is_link( $final ) || ! rename( $pending, $final ) ) { throw new RuntimeException( 'Objava šifrirane kopije nije uspjela.' ); }
        $owned = false; return basename( $final );
    } finally { if ( is_resource( $out ) ) { fclose( $out ); } if ( $owned ) { unlink( $pending ); } if ( is_string( $stream ) ) { sodium_memzero( $stream ); } flock( $lock, LOCK_UN ); fclose( $lock ); }
}
/** Authenticate payload chunks, and optionally copy them into the private staging file. */
function brendy_seal_verified_chunks( $in, &$stream, $id, $entry, $out ) {
    $left = $entry['bytes']; $hash = hash_init( 'sha256' );
    while ( $left > 0 ) {
        $size = min( BRENDY_SEAL_CHUNK, $left );
        $bytes = brendy_seal_pull( $in, $stream, $id, $size, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE );
        if ( strlen( $bytes ) !== $size ) { throw new RuntimeException( 'Duljina izvornog zapisa nije potvrđena.' ); }
        $left -= $size; hash_update( $hash, $bytes ); if ( $out ) { brendy_seal_write( $out, $bytes ); }
        yield $bytes;
    }
    if ( ! hash_equals( $entry['sha256'], hash_final( $hash ) ) ) { throw new RuntimeException( 'Integritet izvornog zapisa nije potvrđen.' ); }
}
/** Restore logical JSONL boundaries without persisting plaintext or buffering an unbounded line. */
function brendy_seal_database_lines( iterable $chunks ) {
    $buffer = '';
    foreach ( $chunks as $chunk ) {
        $offset = 0;
        while ( false !== ( $end = strpos( $chunk, "\n", $offset ) ) ) {
            $length = $end - $offset + 1;
            if ( strlen( $buffer ) + $length > 16777216 ) { throw new RuntimeException( 'Redak baze je prevelik.' ); }
            $buffer .= substr( $chunk, $offset, $length ); yield $buffer; $buffer = ''; $offset = $end + 1;
        }
        if ( strlen( $buffer ) + strlen( $chunk ) - $offset > 16777216 ) { throw new RuntimeException( 'Redak baze je prevelik.' ); }
        $buffer .= substr( $chunk, $offset );
    }
    if ( '' !== $buffer ) { throw new RuntimeException( 'Nepotpun redak baze.' ); }
}
/** Authenticate stream and hashes; optionally write into a newly owned private staging directory. */
function brendy_seal_decode( $source, $id, $key, $dest ) {
    if ( realpath( $source ) !== $source || ! is_file( $source ) || ( fileperms( $source ) & 0077 ) ) { throw new RuntimeException( 'Šifrirana kopija nije privatna ili nije dostupna.' ); }
    $in = fopen( $source, 'rb' ); if ( ! $in ) { throw new RuntimeException( 'Kopija nije čitljiva.' ); } $stream = null;
    try {
        if ( brendy_seal_read( $in, strlen( BRENDY_SEAL_MAGIC ) ) !== BRENDY_SEAL_MAGIC ) { throw new RuntimeException( 'Nepodržan format šifrirane kopije.' ); }
        $stream = sodium_crypto_secretstream_xchacha20poly1305_init_pull( brendy_seal_read( $in, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES ), $key );
        $message = SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE;
        $manifest = brendy_seal_pull( $in, $stream, $id, BRENDY_SEAL_MANIFEST, $message );
        $m = json_decode( $manifest, true, 32, JSON_THROW_ON_ERROR ); $entries = brendy_seal_entries( $m, $id );
        foreach ( $entries as $path => $entry ) {
            $out = null;
            try {
                if ( null !== $dest ) {
                    $target = $dest . '/' . $path; $parent = dirname( $target );
                    if ( ! is_dir( $parent ) && ! mkdir( $parent, 0700, true ) ) { throw new RuntimeException( 'Mapa oporavka nije stvorena.' ); }
                    if ( realpath( $parent ) !== $parent ) { throw new RuntimeException( 'Nesigurna mapa oporavka.' ); }
                    $out = brendy_seal_open_output( $target );
                }
                $chunks = brendy_seal_verified_chunks( $in, $stream, $id, $entry, $out );
                if ( 'database.jsonl' === $path ) {
                    brendy_backup_database_verify_lines( brendy_seal_database_lines( $chunks ), $entry );
                } else { foreach ( $chunks as $unused ) { /* Consume and authenticate every frame. */ } }
                if ( $out ) { brendy_seal_flush( $out ); }
            } finally { if ( is_resource( $out ) ) { fclose( $out ); } }
        }
        if ( '' !== brendy_seal_pull( $in, $stream, $id, 0, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL ) || '' !== fread( $in, 1 ) ) { throw new RuntimeException( 'Završetak šifrirane kopije nije potvrđen.' ); }
        if ( null !== $dest ) { brendy_update_write( $dest . '/manifest.json', $manifest, 0600 ); brendy_backup_verify_dir( $dest, $id ); }
        return $m;
    } finally { fclose( $in ); if ( is_string( $stream ) ) { sodium_memzero( $stream ); } }
}
function brendy_backup_sealed_action( $state, $id, $key, $stage = false ) {
    if ( ! brendy_backup_id( $id ) ) { throw new RuntimeException( 'Neispravna oznaka kopije.' ); }
    $lock = brendy_update_lock( $state ); $owned = false; $pending = null;
    try {
        $source = $state . '/sealed-' . $id . '.bcs';
        if ( ! $stage ) { return brendy_seal_decode( $source, $id, $key, null ); }
        $name = 'unsealed-' . $id . '-' . bin2hex( random_bytes( 8 ) ); $pending = $state . '/.pending-' . $name; $final = $state . '/' . $name;
        if ( ! mkdir( $pending, 0700 ) ) { throw new RuntimeException( 'Mapa oporavka nije stvorena.' ); } $owned = true;
        if ( ! mkdir( $pending . '/media', 0700 ) ) { throw new RuntimeException( 'Mapa medija nije stvorena.' ); }
        brendy_seal_decode( $source, $id, $key, $pending );
        if ( file_exists( $final ) || is_link( $final ) || ! rename( $pending, $final ) ) { throw new RuntimeException( 'Objava izdvojene kopije nije uspjela.' ); }
        $owned = false; return $name;
    } finally {
        try {
            if ( $owned ) {
                $it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $pending, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
                foreach ( $it as $file ) { if ( $file->isLink() || ! $file->isDir() ) { unlink( $file->getPathname() ); } else { rmdir( $file->getPathname() ); } }
                rmdir( $pending );
            }
        } finally { flock( $lock, LOCK_UN ); fclose( $lock ); }
    }
}
/** Create a new independent key; never replace a key needed by existing backups. */
function brendy_backup_key_create( $path, $webroot, $state ) {
    $parent = dirname( $path ); $webroot = realpath( $webroot );
    if ( ! $webroot || realpath( $parent ) !== $parent || ! is_dir( $parent ) || ( fileperms( $parent ) & 0077 ) || ! preg_match( '/^[A-Za-z0-9][A-Za-z0-9._-]{0,127}$/D', basename( $path ) ) || $parent === $webroot || strpos( $parent . '/', $webroot . '/' ) === 0 || strpos( $parent . '/', $state . '/' ) === 0 || file_exists( $path ) || is_link( $path ) ) { throw new RuntimeException( 'Odaberite novu datoteku u zasebnoj privatnoj mapi ključeva.' ); }
    $pending = $parent . '/.pending-key-' . bin2hex( random_bytes( 16 ) );
    $out = brendy_seal_open_output( $pending ); $key = null;
    try {
        $key = sodium_crypto_secretstream_xchacha20poly1305_keygen();
        brendy_seal_write( $out, $key ); brendy_seal_flush( $out ); fclose( $out ); $out = null;
        if ( ! link( $pending, $path ) ) { throw new RuntimeException( 'Ključ nije objavljen; postojeća datoteka nije zamijenjena.' ); }
        if ( ! unlink( $pending ) ) { throw new RuntimeException( 'Provjerite privatne putanje ključa; objava nije potvrđena.' ); }
        $read = brendy_seal_key( $path, $webroot, $state );
        try { if ( ! hash_equals( $key, $read ) ) { throw new RuntimeException( 'Integritet novog ključa nije potvrđen.' ); } } finally { sodium_memzero( $read ); }
    } finally { if ( is_resource( $out ) ) { fclose( $out ); } if ( is_file( $pending ) ) { unlink( $pending ); } if ( is_string( $key ) ) { sodium_memzero( $key ); } }
}
/** Replay a bounded, authenticated spool of JSONL records without a plaintext file. */
function brendy_backup_spool_lines( $path, $key, $id, $count ) {
    $in = fopen( $path, 'rb' ); if ( ! $in ) { throw new RuntimeException( 'Privremeni šifrirani zapis nije dostupan.' ); } $stream = null;
    try {
        $stream = sodium_crypto_secretstream_xchacha20poly1305_init_pull( brendy_seal_read( $in, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES ), $key );
        for ( $i = 0; $i < $count; ++$i ) { yield brendy_seal_pull( $in, $stream, $id, 16777216, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE ); }
        if ( '' !== brendy_seal_pull( $in, $stream, $id, 0, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL ) || '' !== fread( $in, 1 ) ) { throw new RuntimeException( 'Privremeni zapis nije potpun.' ); }
    } finally { fclose( $in ); if ( is_string( $stream ) ) { sodium_memzero( $stream ); } }
}
/** Direct creation of a legacy-compatible sealed snapshot; database exporter writes to a callback. */
function brendy_backup_create_sealed( $state, $media, $key, $database_export = null ) {
    $lock = brendy_update_lock( $state ); $id = 'snapshot-' . gmdate( 'Ymd\THis\Z' ) . '-' . bin2hex( random_bytes( 8 ) );
    $spool = $state . '/.pending-db-' . $id; $pending = $state . '/.pending-seal-' . $id; $final = $state . '/sealed-' . $id . '.bcs';
    $out = null; $dbout = null; $stream = null; $dbstream = null; $spoolkey = null; $own_spool = false; $own_pending = false;
    try {
        if ( strpos( $state . '/', $media . '/' ) === 0 || strpos( $media . '/', $state . '/' ) === 0 ) { throw new RuntimeException( 'Mediji i privatna pohrana moraju biti odvojeni.' ); }
        $files = brendy_backup_media_files( $media ); $entries = array();
        foreach ( $files as $rel => $size ) {
            $source = $media . '/' . $rel; $hash = hash_file( 'sha256', $source );
            if ( false === $hash || realpath( $source ) !== $source ) { throw new RuntimeException( 'Medij nije dostupan.' ); }
            $entries[$rel] = array( 'bytes' => $size, 'sha256' => $hash );
        }
        $database = null; $count = 0;
        if ( null !== $database_export ) {
            $spoolkey = sodium_crypto_secretstream_xchacha20poly1305_keygen();
            list( $dbstream, $header ) = sodium_crypto_secretstream_xchacha20poly1305_init_push( $spoolkey );
            $dbout = brendy_seal_open_output( $spool ); $own_spool = true; brendy_seal_write( $dbout, $header );
            $bytes = 0; $hash = hash_init( 'sha256' );
            $stats = $database_export( static function ( $line ) use ( $dbout, &$dbstream, $id, &$bytes, &$count, $hash ) {
                if ( ! is_string( $line ) || strlen( $line ) > 16777216 || '' === $line || "\n" !== substr( $line, -1 ) || ( $bytes += strlen( $line ) ) > BRENDY_BACKUP_MAX_BYTES ) { throw new RuntimeException( 'Nevaljan privremeni zapis baze.' ); }
                hash_update( $hash, $line ); ++$count;
                brendy_seal_push( $dbout, $dbstream, $line, $id, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE );
            } );
            if ( ! is_int( $stats['tables'] ?? null ) || $stats['tables'] < 1 || ! is_int( $stats['rows'] ?? null ) || $stats['rows'] < 0 ) { throw new RuntimeException( 'Statistika baze nije potvrđena.' ); }
            brendy_seal_push( $dbout, $dbstream, '', $id, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL ); brendy_seal_flush( $dbout ); fclose( $dbout ); $dbout = null;
            $database = array( 'bytes' => $bytes, 'sha256' => hash_final( $hash ), 'tables' => $stats['tables'], 'rows' => $stats['rows'] );
            brendy_backup_database_verify_lines( brendy_backup_spool_lines( $spool, $spoolkey, $id, $count ), $database );
        }
        $m = array( 'format' => 1, 'id' => $id, 'media' => (object) $entries, 'database' => $database );
        $manifest = json_encode( $m, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES );
        if ( strlen( $manifest ) > BRENDY_SEAL_MANIFEST ) { throw new RuntimeException( 'Manifest je prevelik.' ); }
        list( $stream, $header ) = sodium_crypto_secretstream_xchacha20poly1305_init_push( $key );
        $out = brendy_seal_open_output( $pending ); $own_pending = true; brendy_seal_write( $out, BRENDY_SEAL_MAGIC . $header );
        $message = SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE; brendy_seal_push( $out, $stream, $manifest, $id, $message );
        foreach ( $entries as $rel => $entry ) {
            $source = $media . '/' . $rel; clearstatcache( true, $source );
            if ( realpath( $source ) !== $source || ! is_file( $source ) ) { throw new RuntimeException( 'Medij nije dostupan.' ); }
            $in = fopen( $source, 'rb' ); if ( ! $in ) { throw new RuntimeException( 'Medij nije čitljiv.' ); }
            try {
                $left = $entry['bytes']; $hash = hash_init( 'sha256' );
                while ( $left > 0 ) { $chunk = brendy_seal_read( $in, min( BRENDY_SEAL_CHUNK, $left ) ); $left -= strlen( $chunk ); hash_update( $hash, $chunk ); brendy_seal_push( $out, $stream, $chunk, $id, $message ); }
                if ( '' !== fread( $in, 1 ) || ! hash_equals( $entry['sha256'], hash_final( $hash ) ) ) { throw new RuntimeException( 'Medij je izmijenjen tijekom kopiranja.' ); }
            } finally { fclose( $in ); }
        }
        if ( null !== $database ) {
            $buffer = ''; $hash = hash_init( 'sha256' ); $bytes = 0;
            foreach ( brendy_backup_spool_lines( $spool, $spoolkey, $id, $count ) as $line ) {
                $bytes += strlen( $line ); hash_update( $hash, $line ); $buffer .= $line;
                while ( strlen( $buffer ) >= BRENDY_SEAL_CHUNK ) { brendy_seal_push( $out, $stream, substr( $buffer, 0, BRENDY_SEAL_CHUNK ), $id, $message ); $buffer = substr( $buffer, BRENDY_SEAL_CHUNK ); }
            }
            if ( '' !== $buffer ) { brendy_seal_push( $out, $stream, $buffer, $id, $message ); }
            if ( $bytes !== $database['bytes'] || ! hash_equals( $database['sha256'], hash_final( $hash ) ) ) { throw new RuntimeException( 'Integritet zapisa baze nije potvrđen.' ); }
        }
        if ( $files !== brendy_backup_media_files( $media ) ) { throw new RuntimeException( 'Skup medija je izmijenjen.' ); }
        foreach ( $entries as $rel => $entry ) { if ( realpath( $media . '/' . $rel ) !== $media . '/' . $rel || hash_file( 'sha256', $media . '/' . $rel ) !== $entry['sha256'] ) { throw new RuntimeException( 'Mediji su izmijenjeni tijekom kopiranja.' ); } }
        brendy_seal_push( $out, $stream, '', $id, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL ); brendy_seal_flush( $out ); fclose( $out ); $out = null;
        brendy_seal_decode( $pending, $id, $key, null );
        if ( ! link( $pending, $final ) ) { throw new RuntimeException( 'Šifrirana kopija nije objavljena.' ); }
        return $id;
    } finally {
        if ( is_resource( $out ) ) { fclose( $out ); } if ( is_resource( $dbout ) ) { fclose( $dbout ); }
        if ( $own_pending ) { unlink( $pending ); } if ( $own_spool ) { unlink( $spool ); }
        if ( is_string( $stream ) ) { sodium_memzero( $stream ); } if ( is_string( $dbstream ) ) { sodium_memzero( $dbstream ); } if ( is_string( $spoolkey ) ) { sodium_memzero( $spoolkey ); }
        flock( $lock, LOCK_UN ); fclose( $lock );
    }
}
