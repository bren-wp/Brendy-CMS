<?php defined('BRENDY') or die('Brendy CMS.');

// Pretraživanje metapodataka administracije; bez čitanja tijela stranica i bez mutacija.
final class BrendyAdminContentSearch
{
    const TYPES = array('published', 'sticky', 'static', 'scheduled', 'draft', 'autosave');
    const PAGE_SIZE = 30;

    public static function find(array $database, $query, $type, $page, $authorOnly, $username)
    {
        if (!is_string($query) || strlen($query) > 800 || preg_match('//u', $query) !== 1 ||
            preg_match('/[\\x00-\\x1F\\x7F]/', $query) || !is_string($type) ||
            ($type !== '' && !in_array($type, self::TYPES, true))) return false;
        $query = trim($query);
        if (preg_match_all('/./us', $query) > 200) return false;
        if ($authorOnly !== false && ($authorOnly !== true || !is_string($username) || $username === '')) return false;
        $page = filter_var($page, FILTER_VALIDATE_INT, array('options'=>array('min_range'=>1,'max_range'=>1000000)));
        if ($page === false) return false;

        // Samo doslovno pretraživanje, bez korisničkih regularnih izraza.
        $pattern = $query === '' ? null : '~'.preg_quote($query, '~').'~iu';
        $offset = ($page - 1) * self::PAGE_SIZE;
        $rows = array();
        $total = 0;
        foreach ($database as $key => $fields) {
            if (!isValidPageKey($key) || !is_array($fields) ||
                !isset($fields['type']) || !in_array($fields['type'], self::TYPES, true)) continue;
            if ($authorOnly && (!isset($fields['username']) || $fields['username'] !== $username)) continue;
            if ($type !== '' && $type !== $fields['type']) continue;
            $title = isset($fields['title']) && is_string($fields['title']) ? $fields['title'] : '';
            if ($pattern !== null && preg_match($pattern, $key) !== 1 && preg_match($pattern, html_entity_decode($title, ENT_QUOTES | ENT_HTML5, 'UTF-8')) !== 1) continue;
            if ($total >= $offset && count($rows) < self::PAGE_SIZE) {
                $rows[] = array('key'=>$key, 'title'=>$title, 'type'=>$fields['type'], 'version'=>pageVersionFingerprint($key, $fields));
            }
            $total++;
        }
        // Zadržava se samo jedna stranica rezultata u memoriji.
        $pages = max(1, (int)ceil($total / self::PAGE_SIZE));
        if ($page > $pages) return self::find($database, $query, $type, $pages, $authorOnly, $username);
        return array('query'=>$query, 'type'=>$type, 'page'=>$page, 'pages'=>$pages, 'total'=>$total, 'rows'=>$rows);
    }
}
