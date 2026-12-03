<?php defined('BRENDY') or die('Brendy CMS.');

// Atomska promjena statusa odabranih stranica. Ne uključuje brisanje,
// raspoređivanje, automatske nacrte niti implicitnu promjenu podstranica.
final class BrendyAdminContentBulk
{
    const TYPES = array('published', 'sticky', 'static', 'draft');
    const LIMIT = 30;

    public static function plan(array $db, $selection, $type, $role, $actor)
    {
        if (!is_array($selection) || !array_is_list($selection) || count($selection) < 1 ||
            count($selection) > self::LIMIT || !in_array($type, self::TYPES, true) ||
            !in_array($role, array('admin','editor','author'), true) || !is_string($actor) || $actor === '') return false;
        $selected = array();
        foreach ($selection as $item) {
            if (!is_string($item) || strlen($item) > 265 || substr_count($item, ':') !== 1) return false;
            list($key, $fingerprint) = explode(':', $item, 2);
            if (!isValidPageKey($key) || isset($selected[$key]) ||
                preg_match('/^[a-f0-9]{64}$/D', $fingerprint) !== 1 ||
                !isset($db[$key]) || !is_array($db[$key])) return false;
            $row = $db[$key];
            if (!in_array($row['type'] ?? null, self::TYPES, true) ||
                !isset($row['username']) || !is_string($row['username']) ||
                ($role === 'author' && $row['username'] !== $actor) ||
                !hash_equals(pageVersionFingerprint($key, $row), $fingerprint)) return false;
            $selected[$key] = $row['type'];
        }
        $changes = array();
        foreach ($selected as $key=>$current) {
            if ($current !== $type) $changes[] = (string)$key;
        }

        // Promjena roditelja utječe na javnu vidljivost cijelog podstabla.
        // Svaka postojeća podstranica mora biti izričito odabrana i autorizirana.
        // Nema automatskog objavljivanja neodabranih ili zakazanih stranica.
        foreach ($db as $key=>$row) {
            if (!is_string($key)) continue;
            $parent = $key;
            while (($slash = strrpos($parent, '/')) !== false) {
                $parent = substr($parent, 0, $slash);
                if (isset($selected[$parent]) && $selected[$parent] !== $type && !isset($selected[$key])) return false;
            }
        }
        return $changes;
    }

    // Poziva se pod zajedničkim content mutation lockom. Sve provjere prethode
    // jedinom atomskom spremanju DB_PAGES; pri neuspjehu vraća se memorijsko stanje.
    public static function apply($pages, $selection, $type, $role, $actor)
    {
        if (!is_object($pages) || !isset($pages->db) || !is_array($pages->db)) return false;
        $changes = self::plan($pages->db, $selection, $type, $role, $actor);
        if ($changes === false || $changes === array()) return $changes;
        $before = $pages->db;
        $saved = false;
        try {
            foreach ($changes as $key) $pages->db[$key]['type'] = $type;
            $saved = $pages->save() === true;
            return $saved ? $changes : false;
        } finally {
            if (!$saved) $pages->db = $before;
        }
    }

    public static function execute($selection, $type, $actor)
    {
        global $pages, $users, $syslog;
        if (!is_string($actor) || $actor === '' || contentMutationLockDepth() !== 0 ||
            !acquireContentMutationLock()) return false;
        try {
            if (!refreshContentMutationState()) return false;
            $account = $users->getUserDB($actor);
            $role = is_array($account) ? ($account['role'] ?? null) : null;
            $changes = self::apply($pages, $selection, $type, $role, $actor);
            if ($changes === false) return false;
            $derived = true;
            if ($changes !== array()) {
                // DB_PAGES je već spremljen; pomoćne indekse i postavke obnavljamo
                // nakon commita. Grešku obnove ne prikazujemo kao rollback sadržaja.
                try {
                    $refs = brendyReconcileSitePageReferences();
                    $cats = reindexCategories();
                    $tags = reindexTags();
                    $derived = $refs && $cats && $tags;
                    foreach ($changes as $key) {
                        if (isset($GLOBALS['plugins']['afterPageModify']) &&
                            Theme::plugins('afterPageModify', array($key)) === false) $derived = false;
                    }
                    if (isset($syslog) && is_object($syslog)) {
                        $syslog->add(array('dictionaryKey'=>'content-edited',
                            'notes'=>'Bulk: '.$type.' ('.count($changes).')', 'username'=>$actor));
                    }
                } catch (Throwable $e) { $derived = false; }
                if (!$derived) Log::set(__METHOD__.LOG_SEP.'Bulk content saved; derived state requires repair.', LOG_TYPE_ERROR);
            }
            return array('changed'=>count($changes), 'derived'=>$derived);
        } finally { releaseContentMutationLock(); }
    }
}
