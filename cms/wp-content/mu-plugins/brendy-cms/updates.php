<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
require_once __DIR__ . '/update-engine.php';
require_once __DIR__ . '/backup-engine.php';
function brendy_updates_key() {
    if ( ! defined( 'BRENDY_RELEASE_PUBLIC_KEY_FILE' ) || ! is_string( BRENDY_RELEASE_PUBLIC_KEY_FILE ) ) { return false; }
    $path = realpath( BRENDY_RELEASE_PUBLIC_KEY_FILE ); $root = realpath( ABSPATH );
    if ( ! $path || ! $root || strpos( $path, $root . DIRECTORY_SEPARATOR ) === 0 || ! is_file( $path ) || ! is_readable( $path ) || filesize( $path ) > 65536 ) { return false; }
    return file_get_contents( $path );
}
function brendy_updates_web_state() {
    if ( ! defined( 'BRENDY_RELEASE_ALLOW_WEB_INSTALL' ) || true !== BRENDY_RELEASE_ALLOW_WEB_INSTALL || ! defined( 'BRENDY_RELEASE_STATE_DIR' ) || ! is_string( BRENDY_RELEASE_STATE_DIR ) || ! is_ssl() || is_multisite() ) { return false; }
    try { $state = brendy_update_state( realpath( ABSPATH ), BRENDY_RELEASE_STATE_DIR );  $webroot = realpath( $_SERVER['DOCUMENT_ROOT'] ?? '' ); return $webroot && $state !== $webroot && 0 !== strpos( $state, $webroot . DIRECTORY_SEPARATOR ) && is_writable( $state ) ? $state : false; } catch ( Throwable $e ) { return false; }
}
function brendy_updates_render() {
    $key = brendy_updates_key(); $state = brendy_updates_web_state(); $result = null; $error = null; $installed = null;
    if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) && isset( $_POST['brendy_verify_release'] ) ) {
        if ( ! current_user_can( 'update_core' ) ) { wp_die( 'Pristup nije dopušten.', 'Brendy:CMS', array( 'response' => 403 ) ); }
        check_admin_referer( 'brendy_verify_release' );
        try {
            $file = $_FILES['release'] ?? array();
            if ( ! $key || ! isset( $file['tmp_name'], $file['error'] ) || UPLOAD_ERR_OK !== $file['error'] || ! is_string( $file['tmp_name'] ) || ! is_uploaded_file( $file['tmp_name'] ) ) { throw new RuntimeException( 'Paket nije učitan ili pouzdani javni ključ nije postavljen.' ); }
            $result = brendy_release_read( $file['tmp_name'], $key, BRENDY_DISTRIBUTION_VERSION );
            if ( isset( $_POST['install_release'] ) ) {
                if ( ! $state || '1' !== ( $_POST['maintenance_confirmed'] ?? null ) ) { throw new RuntimeException( 'Instalacija nije omogućena ili održavanje nije potvrđeno.' ); }
                $installed = brendy_update_apply( realpath( ABSPATH ), $state, $file['tmp_name'], $key );
                $result = null;
            }
        } catch ( Throwable $e ) { $result = null; $error = 'Nadogradnja nije potvrđena. Provjerite paket, dozvole i privatni dnevnik na hostingu.'; }
    }
    ?><p class="b-lead">Provjera potpisanih nadogradnji Brendy:CMS, neovisna o javnom katalogu dodataka i tema.</p><section class="b-panel" aria-labelledby="brendy-system-notices"><h2 id="brendy-system-notices">Sistemske obavijesti</h2><?php if ( brendy_core_maintenance_pending() ) { ?><p class="b-notice b-notice-error" role="alert"><?php echo esc_html( brendy_core_maintenance_message() ); ?> Obratite se administratoru hostinga ako stanje nije moguće sigurno razriješiti.</p><?php } ?><?php $upstream = function_exists( 'get_preferred_from_update_core' ) ? get_preferred_from_update_core() : null; if ( isset( $upstream->response ) && 'upgrade' === $upstream->response ) { ?><p class="b-notice" role="status">Dostupna je novija verzija osnovne platforme. To nije potvrda dostupnosti potpisane nadogradnje Brendy:CMS.</p><?php } else { ?><p>Trenutačno nema potvrđene obavijesti o novijoj osnovnoj platformi. Dostupnost izdanja Brendy:CMS provjerava se zasebno.</p><?php } ?></section><div class="b-metrics"><div class="b-panel b-metric"><span>Instalirana verzija</span><strong><?php echo esc_html( BRENDY_DISTRIBUTION_VERSION ); ?></strong></div><div class="b-panel b-metric"><span>Izvor distribucije</span><a href="https://brendigo.com">brendigo.com</a></div><div class="b-panel b-metric"><span>Pouzdani javni ključ</span><b><?php echo $key ? 'Postavljen' : 'Nije postavljen'; ?></b></div></div><section class="b-panel"><h2>Provjera paketa</h2><p>Provjeravaju se digitalni potpis, verzija, SHA-256 integritet i dopuštene putanje. Provjera sama ne instalira paket. Instalacija je dostupna samo uz posebno dopuštenje hostinga.</p><?php if ( ! $key ) { ?><div class="b-notice">Administrator hostinga mora postaviti pouzdani javni ključ izvan javnog korijena i konfigurirati BRENDY_RELEASE_PUBLIC_KEY_FILE.</div><?php } ?><?php if ( $error ) { ?><div class="b-notice b-notice-error" role="alert"><?php echo esc_html( $error ); ?></div><?php } ?><?php if ( $installed ) { ?><div class="b-notice" role="status">Datoteke verzije <?php echo esc_html( $installed ); ?> su zapisane. Provjerite rad sustava prije završetka održavanja. <a href="<?php echo esc_url( brendy_workspace_url( 'updates' ) ); ?>">Osvježi prikaz</a>.</div><?php } ?><?php if ( $result ) { ?><div class="b-notice" role="status">Potpis i integritet valjani. Verzija <?php echo esc_html( $result['version'] ); ?>, <?php echo esc_html( count( $result['files'] ) ); ?> datoteka. Ništa nije instalirano.</div><?php } ?><form method="post" enctype="multipart/form-data"><?php wp_nonce_field( 'brendy_verify_release' ); ?><input type="hidden" name="brendy_verify_release" value="1"><label class="b-field">Potpisani paket (.json)<input type="file" name="release" accept=".json,application/json" required></label><button class="b-button" type="submit" <?php disabled( ! $key || ! current_user_can( 'update_core' ) ); ?>>Provjeri paket</button><?php if ( $state && $key && current_user_can( 'update_core' ) ) { ?><p><label><input type="checkbox" name="maintenance_confirmed" value="1"> Potvrđujem da su sigurnosne kopije izrađene i da je promet zaustavljen na hostingu.</label></p><button class="b-button b-secondary" name="install_release" value="1" type="submit">Provjeri i instaliraj</button><?php } ?></form></section><section class="b-panel"><h2>Instalacija i sigurnosna kopija</h2><p>Potpisani paket može se primijeniti iz naredbenog retka ili iz ovog centra uz izričito dopuštenje hostinga, uz zajednički privatni dnevnik povrata. Podaci korisnika, baza i učitani mediji nisu dio paketa.</p><button class="b-button b-secondary" type="button" data-dialog-open="b-update-help">Upute za nadogradnju</button><dialog class="b-dialog" id="b-update-help"><h2>Prije nadogradnje</h2><p>Izradite potpunu sigurnosnu kopiju baze i datoteka, uključite održavanje na hostingu i provjerite paket na testnoj instalaciji.</p><pre class="b-code">php brendy-update.php verify PAKET KLJUC
php brendy-update.php apply PAKET KLJUC PRIVATNA_MAPA
php brendy-update.php rollback PRIVATNA_MAPA</pre><button class="b-button" type="button" data-dialog-close>Zatvori</button></dialog><p class="b-subtle">Instalacija iz centra: <?php echo $state ? 'omogućena' : 'nije omogućena'; ?>. Nedovršena nadogradnja vraća se iz naredbenog retka, čak i ako administracija nije dostupna.</p><p class="b-subtle">Sigurnosne provjere jezgre ostaju dostupne. Potpisani paketi mogu obnoviti samo četiri izričito dopuštene brendirane jezgrene datoteke uz potvrdu polaznog SHA-256. Potpuna nadogradnja jezgre zahtijeva zasebno testiranu distribuciju.</p></section><?php
    brendy_recovery_render( $state );
    brendy_backup_render();
}

add_action( 'admin_post_brendy_recover_update', static function () {
    if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! current_user_can( 'manage_options' ) || ! current_user_can( 'update_core' ) ) { wp_die( 'Pristup nije dopušten.', 'Brendy:CMS', array( 'response' => 403 ) ); }
    check_admin_referer( 'brendy_recover_update' );
    $state = brendy_updates_web_state();
    if ( ! $state || '1' !== ( $_POST['maintenance_confirmed'] ?? null ) ) { wp_die( 'Održavanje ili privatna mapa nije potvrđena.', 'Brendy:CMS', array( 'response' => 409 ) ); }
    try { brendy_update_rollback( realpath( ABSPATH ), $state ); } catch ( Throwable $e ) { wp_die( 'Povrat nije potvrđen. Provjerite privatni dnevnik na hostingu.', 'Brendy:CMS', array( 'response' => 500 ) ); }
    wp_safe_redirect( brendy_workspace_url( 'updates', array( 'recovered' => '1' ) ) ); exit;
} );
function brendy_recovery_render( $state ) {
    $preview = null;
    if ( $state && current_user_can( 'update_core' ) && ( file_exists( $state . '/pending.json' ) || is_link( $state . '/pending.json' ) ) ) {
        try { $preview = brendy_update_recovery_preview( realpath( ABSPATH ), $state ); } catch ( Throwable $e ) { /* Keep private paths and journal content out of HTML. */ }
    }
    ?><section class="b-panel"><h2>Centar oporavka</h2><?php if ( isset( $_GET['recovered'] ) && '1' === $_GET['recovered'] ) { ?><p class="b-notice" role="status">Povrat datoteka je izvršen. Provjerite instalaciju prije ponovnog otvaranja prometa.</p><?php } ?><?php if ( ! $state ) { ?><p>Privatna mapa ili web-oporavak nije omogućen na hostingu. Koristite naredbeni redak.</p><?php } elseif ( file_exists( $state . '/pending.json' ) || is_link( $state . '/pending.json' ) ) { ?><p class="b-notice b-notice-error" role="alert">Pronađen je dnevnik nedovršene nadogradnje. Nova nadogradnja nije dopuštena dok se stanje ne razriješi.</p><?php if ( $preview !== null ) { ?><p>Provjereni zapisi: <?php echo esc_html( $preview['total'] ); ?>. Datoteke koje treba vratiti: <?php echo esc_html( $preview['pending'] ); ?>. Provjera ne mijenja datoteke i ponavlja se prije povrata.</p><form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><input type="hidden" name="action" value="brendy_recover_update"><?php wp_nonce_field( 'brendy_recover_update' ); ?><label><input type="checkbox" name="maintenance_confirmed" value="1" required> Potvrđujem da je promet zaustavljen i da postoji potpuna sigurnosna kopija.</label><p><button class="b-button" type="submit">Vrati nedovršenu nadogradnju</button></p></form><?php } elseif ( current_user_can( 'update_core' ) ) { ?><p role="alert">Automatski povrat trenutačno nije potvrđen. Provjerite privatni dnevnik, moguće sukobe i zaključavanje na hostingu. Dnevnik nije uklonjen.</p><?php } ?><?php } else { ?><p>Nema evidentirane nedovršene nadogradnje.</p><?php } ?><p>Oporavak vraća samo datoteke iz privatnog dnevnika nadogradnje, ne bazu ili medije. Ako administracija ne radi, koristite CLI.</p></section><?php
}

/** Read-only native backup verification. Creation and extraction remain CLI-only. */
function brendy_backup_render() {
    if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'update_core' ) ) { return; }
    $state = false; $result = null; $error = false;
    if ( defined( 'BRENDY_BACKUP_DIR' ) && is_string( BRENDY_BACKUP_DIR ) && is_ssl() && ! is_multisite() ) {
        try { $state = brendy_backup_private( ABSPATH, $_SERVER['DOCUMENT_ROOT'] ?? '', BRENDY_BACKUP_DIR ); } catch ( Throwable $e ) { /* Keep paths private. */ }
    }
    if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) && isset( $_POST['brendy_backup_verify'] ) ) {
        check_admin_referer( 'brendy_backup_verify' );
        try { if ( ! $state ) { throw new RuntimeException(); } $result = brendy_backup_verify( $state, $_POST['backup_id'] ?? null ); } catch ( Throwable $e ) { $error = true; }
    }
    ?><section class="b-panel"><h2>Sigurnosne kopije baze i medija</h2><p>Privatna snimka sadrži kopije medijskih datoteka i zapis podržanih tablica baze. Prije izrade zaustavite promet, raspoređene zadatke i sve druge procese koji mijenjaju podatke.</p><p>Izrada i izdvajanje medija izvode se iz naredbenog retka, izvan javne mape. Povrat u aktivnu bazu ili medijsku zbirku nije automatski.</p><pre class="b-code">php brendy-update.php backup-create PRIVATNA_MAPA JAVNI_KORIJEN --maintenance
php brendy-update.php backup-verify PRIVATNA_MAPA JAVNI_KORIJEN ID
php brendy-update.php backup-stage-media PRIVATNA_MAPA JAVNI_KORIJEN ID</pre><h3>Povrat zapisa baze u zasebno odredište</h3><p>Iz naredbenog retka možete vratiti zapise obične sigurnosne kopije u zasebnu praznu bazu s unaprijed pripremljenom identičnom InnoDB shemom. Aktivna baza nije odredište. Zaustavite druge pisce i osigurajte potpune dozvole odredišne baze.</p><pre class="b-code">php brendy-update.php backup-restore-db PRIVATNA_MAPA JAVNI_KORIJEN ID ODREDISNA_BAZA PREFIKS --maintenance</pre><p>Ne mijenja konfiguraciju stranice niti automatski vraća medije. Šifrirani paket nije izravno odredište ove naredbe.</p><h3>Šifrirana pohrana i oporavak</h3><p>Šifriranje, provjera i izdvajanje snimke dostupni su iz naredbenog retka uz zaseban privatni ključ. Za nove kopije odaberite izravno šifriranje bez nešifrirane snimke na disku. Stari ključevi i kopije ostaju sačuvani. Aktivni podaci se ne mijenjaju.</p><pre class="b-code">php brendy-update.php backup-key-create PRIVATNA_MAPA JAVNI_KORIJEN NOVA_DATOTEKA_KLJUCA
php brendy-update.php backup-create-sealed PRIVATNA_MAPA JAVNI_KORIJEN --maintenance DATOTEKA_KLJUCA
php brendy-update.php backup-seal PRIVATNA_MAPA JAVNI_KORIJEN ID DATOTEKA_KLJUCA
php brendy-update.php backup-verify-sealed PRIVATNA_MAPA JAVNI_KORIJEN ID DATOTEKA_KLJUCA
php brendy-update.php backup-unseal PRIVATNA_MAPA JAVNI_KORIJEN ID DATOTEKA_KLJUCA</pre><?php if ( ! $state ) { ?><p class="b-notice">Provjera iz centra zahtijeva HTTPS, pojedinačnu instalaciju i privatnu mapu BRENDY_BACKUP_DIR.</p><?php } else { ?><form method="post"><?php wp_nonce_field( 'brendy_backup_verify' ); ?><label class="b-field">Oznaka sigurnosne kopije<input name="backup_id" type="text" required maxlength="43" placeholder="snapshot-…" autocomplete="off"></label><button class="b-button" type="submit" name="brendy_backup_verify" value="1">Provjeri integritet kopije</button></form><?php } if ( $error ) { ?><p class="b-notice b-notice-error" role="alert">Integritet kopije nije potvrđen. Provjerite oznaku i privatni zapis na hostingu.</p><?php } elseif ( $result ) { ?><p class="b-notice" role="status">Integritet medija potvrđen: <?php echo esc_html( count( $result['media'] ) ); ?> datoteka. Zapis baze: <?php echo null === $result['database'] ? 'nije uključen' : 'integritet potvrđen'; ?>. Povrat podataka nije izvršen.</p><?php } ?><p class="b-subtle">Lokalni SHA-256 manifest nije digitalni potpis. Čuvajte neovisnu sigurnosnu kopiju i provjerite oporavak na zasebnoj instalaciji.</p></section><?php
}
