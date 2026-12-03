<?php defined('BRENDY') or die('Brendy CMS.');

// Redoslijed statičnih stranica unutar jednog roditelja, bez promjene URL-a.
// Cijela skupina je obavezna; zastarjeli ili nepotpuni zahtjev ne zapisuje ništa.
final class BrendyAdminContentOrder
{
    const LIMIT = 100;

    public static function parentOf($key)
    {
        $slash = strrpos($key, '/');
        return $slash === false ? '' : substr($key, 0, $slash);
    }

    public static function group(array $db, $parent, $role)
    {
        if (!in_array($role, array('admin','editor'), true) || !is_string($parent) ||
            ($parent !== '' && (!isValidPageKey($parent) || !isset($db[$parent]) ||
            !is_array($db[$parent]) || ($db[$parent]['type'] ?? '') === 'autosave'))) return false;
        $rows = array();
        foreach ($db as $key=>$row) {
            if (!is_string($key) || !is_array($row) || ($row['type'] ?? null) !== 'static' ||
                self::parentOf($key) !== $parent) continue;
            if (!isValidPageKey($key) || !isset($row['position']) || !is_int($row['position']) ||
                $row['position'] < 0 || $row['position'] > 1000000000 || count($rows) >= self::LIMIT) return false;
            $rows[] = array('key'=>$key, 'title'=>is_string($row['title'] ?? null) ? $row['title'] : '',
                'position'=>$row['position'], 'token'=>$key.':'.pageVersionFingerprint($key,$row));
        }
        usort($rows, static function ($a,$b) { return ($a['position'] <=> $b['position']) ?: strcmp($a['key'],$b['key']); });
        return $rows;
    }

    public static function plan(array $db, $parent, $tokens, $role)
    {
        $rows = self::group($db,$parent,$role);
        if ($rows === false || count($rows) < 2 || !is_array($tokens) || !array_is_list($tokens) ||
            count($tokens) !== count($rows)) return false;
        $current = array_column($rows,'token');
        $keys = array_column($rows,'key','token');
        $seen = array();
        foreach ($tokens as $token) {
            if (!is_string($token) || strlen($token) > 265 || !isset($keys[$token]) || isset($seen[$token])) return false;
            $seen[$token] = true;
        }
        if ($tokens === $current) return array();
        $positions = array_column($rows,'position');
        // Sačuvaj postojeće pozicije gdje su jednoznačne; stare dvostruke
        // pozicije normaliziraj samo unutar ove skupine.
        if (count(array_unique($positions)) !== count($positions)) $positions = range(1,count($rows));
        $changes = array();
        foreach ($tokens as $i=>$token) {
            $key = $keys[$token];
            if ($db[$key]['position'] !== $positions[$i]) $changes[$key] = $positions[$i];
        }
        return $changes;
    }

    public static function apply($pages, $parent, $tokens, $role)
    {
        if (!is_object($pages) || !isset($pages->db) || !is_array($pages->db)) return false;
        $changes = self::plan($pages->db,$parent,$tokens,$role);
        if ($changes === false || $changes === array()) return $changes;
        $before = $pages->db;
        $saved = false;
        try {
            foreach ($changes as $key=>$position) $pages->db[$key]['position'] = $position;
            $saved = $pages->save() === true;
            return $saved ? $changes : false;
        } finally { if (!$saved) $pages->db = $before; }
    }

    public static function execute($parent, $tokens, $actor)
    {
        global $pages, $users, $syslog;
        if (!is_string($actor) || $actor === '' || contentMutationLockDepth() !== 0 ||
            !acquireContentMutationLock()) return false;
        try {
            if (!refreshContentMutationState()) return false;
            $account = $users->getUserDB($actor);
            $changes = self::apply($pages,$parent,$tokens,is_array($account) ? ($account['role'] ?? null) : null);
            if ($changes === false) return false;
            $derived = true;
            if ($changes !== array()) {
                try {
                    foreach ($changes as $key=>$position) {
                        if (isset($GLOBALS['plugins']['afterPageModify']) &&
                            Theme::plugins('afterPageModify',array($key)) === false) $derived = false;
                    }
                    if (isset($syslog) && is_object($syslog)) $syslog->add(array('dictionaryKey'=>'content-edited',
                        'notes'=>'Static order ('.count($changes).')','username'=>$actor));
                } catch (Throwable $e) { $derived = false; }
                if (!$derived) Log::set(__METHOD__.LOG_SEP.'Content order saved; derived state requires repair.',LOG_TYPE_ERROR);
            }
            return array('changed'=>count($changes),'derived'=>$derived);
        } finally { releaseContentMutationLock(); }
    }
}
