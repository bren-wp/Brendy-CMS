<?php
/** Shared signed overlay engine, Brendigo. */
if ( PHP_SAPI !== 'cli' && ! defined( 'ABSPATH' ) ) { exit; }
require_once __DIR__ . '/release.php';
function brendy_update_target( $root, $path ) {
    if ( ! brendy_release_path_allowed( $path ) ) { throw new RuntimeException( 'Nedopuštena putanja.' ); }
    $target = $root . '/' . $path; $dir = dirname( $target );
    if ( realpath( $dir ) !== $dir || is_link( $target ) || ( file_exists( $target ) && ! is_file( $target ) ) ) { throw new RuntimeException( 'Nesigurna putanja: ' . $path ); }
    return $target;
}
function brendy_update_write( $path, $content, $mode = 0644 ) {
    $tmp = tempnam( dirname( $path ), '.brendy-' );
    if ( false === $tmp || dirname( $tmp ) !== dirname( $path ) ) { if ( is_string( $tmp ) && is_file( $tmp ) ) { unlink( $tmp ); } throw new RuntimeException( 'Nije moguće izraditi privremenu datoteku.' ); }
    try {
        $fp = fopen( $tmp, 'wb' ); if ( ! $fp ) { throw new RuntimeException( 'Pisanje nije moguće.' ); }
        try { if ( fwrite( $fp, $content ) !== strlen( $content ) || ! fflush( $fp ) || ( function_exists( 'fsync' ) && ! fsync( $fp ) ) ) { throw new RuntimeException( 'Pisanje nije dovršeno.' ); } } finally { fclose( $fp ); }
        if ( ! chmod( $tmp, $mode ) || ! rename( $tmp, $path ) ) { throw new RuntimeException( 'Zamjena datoteke nije uspjela.' ); }
    } finally { if ( is_file( $tmp ) ) { unlink( $tmp ); } }
}
function brendy_update_file_hash( $target ) {
    clearstatcache( true, $target );
    if ( is_link( $target ) || ( file_exists( $target ) && ! is_file( $target ) ) ) { throw new RuntimeException( 'Nesigurna datoteka nadogradnje.' ); }
    if ( ! file_exists( $target ) ) { return null; }
    $hash = hash_file( 'sha256', $target );
    if ( false === $hash ) { throw new RuntimeException( 'Datoteka nije čitljiva.' ); }
    return $hash;
}
function brendy_update_restore_plan( $root, $journal ) {
    if ( ! is_array( $journal ) || $root !== ( $journal['root'] ?? null ) || ! is_array( $journal['files'] ?? null ) || ! $journal['files'] || count( $journal['files'] ) > 100 ) { throw new RuntimeException( 'Dnevnik ne pripada instalaciji.' ); }
    // Validate every backup and target before modifying a single file.
    $restore = array();
    foreach ( array_reverse( $journal['files'], true ) as $path => $entry ) {
        $target = brendy_update_target( $root, $path );
        if ( ! is_array( $entry ) || ! array_key_exists( 'original', $entry ) || ! array_key_exists( 'sha256', $entry ) || ! is_int( $entry['mode'] ?? null ) || $entry['mode'] < 0 || $entry['mode'] > 0777 ) { throw new RuntimeException( 'Dnevnik nije valjan.' ); }
        // An absent original is valid only when both the bytes and their hash are absent.
        // Never interpret inconsistent backup metadata as permission to delete a file.
        if ( null === $entry['original'] && null !== $entry['sha256'] ) { throw new RuntimeException( 'Polazno stanje datoteke nije dosljedno.' ); }
        $original = null;
        if ( null !== $entry['original'] ) {
            if ( ! is_string( $entry['original'] ) || ! is_string( $entry['sha256'] ?? null ) ) { throw new RuntimeException( 'Neispravna kopija.' ); }
            $original = base64_decode( $entry['original'], true );
            if ( false === $original || ! hash_equals( hash( 'sha256', $original ), $entry['sha256'] ) ) { throw new RuntimeException( 'Sigurnosna kopija nije valjana.' ); }
        }
        // A pending journal from an older engine has no expected new hash. Do not
        // guess ownership: keep the backup for manual recovery instead.
        $next = $entry['next_sha256'] ?? null;
        if ( ! is_string( $next ) || ! preg_match( '/^[a-f0-9]{64}$/D', $next ) ) { throw new RuntimeException( 'Stari dnevnik zahtijeva ručni oporavak.' ); }
        $before = null === $original ? null : hash( 'sha256', $original );
        $actual = brendy_update_file_hash( $target );
        if ( $actual !== $before && $actual !== $next ) { throw new RuntimeException( 'Sukob datoteke tijekom oporavka: ' . $path ); }
        if ( $actual !== $before ) { $restore[] = array( $target, $original, $entry['mode'] & 0777, $next ); }
    }
    return $restore;
}
function brendy_update_restore( $root, $journal ) {
    $restore = brendy_update_restore_plan( $root, $journal );
    foreach ( $restore as list( $target, $original, $mode, $next ) ) {
        if ( brendy_update_file_hash( $target ) !== $next ) { throw new RuntimeException( 'Datoteka je promijenjena tijekom oporavka.' ); }
        if ( null === $original ) { if ( is_file( $target ) && ! unlink( $target ) ) { throw new RuntimeException( 'Povrat nije uspio.' ); } }
        else { brendy_update_write( $target, $original, $mode ); }
        if ( function_exists( 'opcache_invalidate' ) && is_file( $target ) ) { @opcache_invalidate( $target, true ); }
    }
}
function brendy_update_state( $root, $path ) {
    $state = realpath( $path );
    if ( ! $state || ! is_dir( $state ) || $state === $root || strpos( $state, $root . '/' ) === 0 || strpos( $root, $state . '/' ) === 0 || ( fileperms( $state ) & 0077 ) !== 0 ) { throw new RuntimeException( 'Privatna mapa mora postojati izvan korijena instalacije i imati dozvole 0700.' ); }
    return $state;
}
function brendy_update_lock( $state ) {
    $path = $state . '/lock';
    if ( is_link( $path ) || ( file_exists( $path ) && ! is_file( $path ) ) || is_link( $state . '/pending.json' ) ) { throw new RuntimeException( 'Nesiguran dnevnik.' ); }
    $lock = fopen( $path, 'c' );
    if ( ! $lock ) { throw new RuntimeException( 'Zaključavanje nije moguće.' ); }
    if ( ! flock( $lock, LOCK_EX | LOCK_NB ) ) { fclose( $lock ); throw new RuntimeException( 'Nadogradnja je već pokrenuta.' ); }
    return $lock;
}
function brendy_update_apply( $root, $state, $file, $key ) {
    $state = brendy_update_state( $root, $state );
    $lock = brendy_update_lock( $state ); $journalpath = $state . '/pending.json';
    try {
        if ( file_exists( $journalpath ) ) { throw new RuntimeException( 'Prvo izvršite povrat nedovršene nadogradnje.' ); }
        $package = brendy_release_read( $file, $key, brendy_release_current( $root ) );
        $versionpath = 'wp-content/mu-plugins/brendy-cms/workspace.php';
        $files = $package['files']; $versionbytes = $files[$versionpath]; unset( $files[$versionpath] ); $files[$versionpath] = $versionbytes;
        $journal = array( 'root' => $root, 'from' => $package['from'], 'version' => $package['version'], 'files' => array() );
        $total = 0;
        foreach ( $files as $path => $bytes ) {
            $target = brendy_update_target( $root, $path );
            if ( ! is_writable( dirname( $target ) ) || ( is_file( $target ) && ( ! is_readable( $target ) || filesize( $target ) > 8388608 ) ) ) { throw new RuntimeException( 'Datoteka nije dostupna za sigurnu zamjenu.' ); }
            $old = is_file( $target ) ? file_get_contents( $target ) : null;
            if ( false === $old || ( $total += strlen( $old ?? '' ) ) > 16777216 ) { throw new RuntimeException( 'Čitanje sigurnosne kopije nije uspjelo.' ); }
            $oldhash = null === $old ? null : hash( 'sha256', $old );
            if ( array_key_exists( $path, $package['base_hashes'] ) && $oldhash !== $package['base_hashes'][$path] ) { throw new RuntimeException( 'Datoteka ne odgovara potpisanom polaznom stanju: ' . $path ); }
            $journal['files'][$path] = array( 'next_sha256' => hash( 'sha256', $bytes ), 'original'  => null === $old ? null : base64_encode( $old ), 'sha256' => null === $old ? null : hash( 'sha256', $old ), 'mode' => null === $old ? 0644 : fileperms( $target ) & 0777 );
        }
        brendy_update_write( $journalpath, json_encode( $journal, JSON_THROW_ON_ERROR ), 0600 );
        try {
            foreach ( $files as $path => $bytes ) {
                $target = brendy_update_target( $root, $path );
                if ( brendy_update_file_hash( $target ) !== $journal['files'][$path]['sha256'] ) { throw new RuntimeException( 'Datoteka je promijenjena prije nadogradnje: ' . $path ); }
                brendy_update_write( $target, $bytes, $journal['files'][$path]['mode'] );
                clearstatcache( true, $target );
                if ( ! hash_equals( hash( 'sha256', $bytes ), hash_file( 'sha256', $target ) ) ) { throw new RuntimeException( 'Provjera zapisane datoteke nije uspjela.' ); }
                if ( function_exists( 'opcache_invalidate' ) ) { @opcache_invalidate( $target, true ); }
            }
            // Recheck the complete set before committing the journal, not only after each write.
            foreach ( $files as $path => $bytes ) {
                if ( brendy_update_file_hash( brendy_update_target( $root, $path ) ) !== hash( 'sha256', $bytes ) ) {
                    throw new RuntimeException( 'Datoteka je promijenjena prije potvrde nadogradnje: ' . $path );
                }
            }
            if ( brendy_release_current( $root ) !== $package['version'] ) { throw new RuntimeException( 'Provjera nove verzije nije uspjela.' ); }
            $history = $state . '/backup-' . $package['version'] . '-' . bin2hex( random_bytes( 6 ) ) . '.json';
            if ( ! rename( $journalpath, $history ) ) { throw new RuntimeException( 'Dnevnik nije potvrđen.' ); }
            return $package['version'];
        } catch ( Throwable $e ) {
            brendy_update_restore( $root, $journal );
            if ( ! unlink( $journalpath ) ) { throw new RuntimeException( 'Povrat izvršen, dnevnik ostaje za provjeru.' ); }
            throw $e;
        }
    } finally { flock( $lock, LOCK_UN ); fclose( $lock ); }
}
function brendy_update_rollback( $root, $state ) {
    $state = brendy_update_state( $root, $state ); $lock = brendy_update_lock( $state ); $journalpath = $state . '/pending.json';
    try {
        $journal = brendy_update_read_journal( $journalpath );
        brendy_update_restore( $root, $journal );
        if ( ! unlink( $journalpath ) ) { throw new RuntimeException( 'Povrat je izvršen, ali dnevnik nije uklonjen.' ); }
    } finally { flock( $lock, LOCK_UN ); fclose( $lock ); }
}

/** Read a bounded regular private journal, never a link or special file. */
function brendy_update_read_journal( $path ) {
    clearstatcache( true, $path );
    if ( is_link( $path ) || ! is_file( $path ) || ! is_readable( $path ) || filesize( $path ) > 25165824 ) { throw new RuntimeException( 'Nema valjanog dnevnika nedovršene nadogradnje.' ); }
    $bytes = file_get_contents( $path, false, null, 0, 25165825 );
    if ( ! is_string( $bytes ) || strlen( $bytes ) > 25165824 ) { throw new RuntimeException( 'Dnevnik nije čitljiv ili je prevelik.' ); }
    return json_decode( $bytes, true, 32, JSON_THROW_ON_ERROR );
}
/** Read-only preflight under the same lock as rollback; repeat validation at execution. */
function brendy_update_recovery_preview( $root, $state ) {
    $state = brendy_update_state( $root, $state ); $lock = brendy_update_lock( $state );
    try {
        $journal = brendy_update_read_journal( $state . '/pending.json' );
        $plan = brendy_update_restore_plan( $root, $journal );
        return array( 'total' => count( $journal['files'] ), 'pending' => count( $plan ) );
    } finally { flock( $lock, LOCK_UN ); fclose( $lock ); }
}
