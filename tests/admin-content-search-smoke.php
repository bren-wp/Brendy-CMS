<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__).'/jezgra/functions.php';
require_once dirname(__DIR__).'/jezgra/pomocnici/admin-content-search.class.php';

return array(
    'Admin content search matches Unicode title and hierarchical key' => static function () {
        $db = array('usluge/servis'=>array('title'=>'Čišćenje &amp; održavanje','type'=>'published','username'=>'ana'),
            'other'=>array('title'=>'Other','type'=>'draft','username'=>'ana'));
        $r = BrendyAdminContentSearch::find($db, 'ČIŠĆENJE', '', 1, false, null);
        brendyTestAssert($r['total'] === 1 && $r['rows'][0]['key'] === 'usluge/servis', 'Unicode match failed');
        $r = BrendyAdminContentSearch::find($db, '& održavanje', '', 1, false, null);
        brendyTestAssert($r['total'] === 1, 'Visible title entity was not searchable');
        $r = BrendyAdminContentSearch::find($db, 'usluge/servis', '', 1, false, null);
        brendyTestAssert($r['total'] === 1, 'Hierarchy key match failed');
    },
    'Admin content search enforces author ownership before counting' => static function () {
        $db = array('mine'=>array('title'=>'Shared term','type'=>'draft','username'=>'ana'),
            'theirs'=>array('title'=>'Shared term','type'=>'published','username'=>'other'),
            'unknown'=>array('title'=>'Shared term','type'=>'autosave'),
            '../bad'=>array('title'=>'Shared term','type'=>'draft','username'=>'ana'));
        $r = BrendyAdminContentSearch::find($db, 'term', '', 1, true, 'ana');
        brendyTestAssert($r['total'] === 1 && $r['rows'][0]['key'] === 'mine', 'Unauthorized metadata counted');
        brendyTestAssert(BrendyAdminContentSearch::find($db, '', '', 1, true, null) === false, 'Invalid author broadened results');
    },
    'Admin content search supports all six statuses and literal matching' => static function () {
        $db = array();
        foreach (BrendyAdminContentSearch::TYPES as $t) $db[$t] = array('title'=>'Literal .* text','type'=>$t);
        $db['unrelated'] = array('title'=>'Not a match','type'=>'draft');
        $r = BrendyAdminContentSearch::find($db, '.*', '', 1, false, null);
        brendyTestAssert($r['total'] === 6, 'Search interpreted regex');
        foreach (BrendyAdminContentSearch::TYPES as $t) {
            $r = BrendyAdminContentSearch::find($db, '.*', $t, 1, false, null);
            brendyTestAssert($r['total'] === 1 && $r['rows'][0]['type'] === $t, 'Status filter failed');
        }
    },
    'Admin content search paginates across the entire authorized result set' => static function () {
        $db = array();
        for ($i=0; $i<75; $i++) $db['page-'.$i] = array('title'=>'Page '.$i,'type'=>'published','username'=>'ana');
        $r = BrendyAdminContentSearch::find($db, '', '', 2, true, 'ana');
        brendyTestAssert($r['total'] === 75 && $r['pages'] === 3 && count($r['rows']) === 30 && $r['rows'][0]['key'] === 'page-30', 'Wrong pagination');
        $r = BrendyAdminContentSearch::find($db, '', '', 999, true, 'ana');
        brendyTestAssert($r['page'] === 3 && count($r['rows']) === 15, 'Out of range page did not recover');
    },
    'Admin content search rejects malformed request parameters' => static function () {
        foreach (array(array(), str_repeat('a',201), 'a'.chr(0).'b', chr(255)) as $q) {
            brendyTestAssert(BrendyAdminContentSearch::find(array(), $q, '', 1, false, null) === false, 'Invalid query accepted');
        }
        foreach (array('a'.chr(92).'0b', chr(92).'xFF') as $q) {
            $r = BrendyAdminContentSearch::find(array(), $q, '', 1, false, null);
            brendyTestAssert(is_array($r) && $r['query'] === $q, 'Valid literal backslash rejected');
        }
        foreach (array(array(), 'private', null) as $t) {
            brendyTestAssert(BrendyAdminContentSearch::find(array(), '', $t, 1, false, null) === false, 'Invalid type accepted');
        }
        brendyTestAssert(BrendyAdminContentSearch::find(array(), '', '', 0, false, null) === false, 'Invalid page accepted');
    },
    'No-op page status change enforces author ownership before returning success' => static function () {
        $oldPages = $GLOBALS['pages'] ?? null;
        $oldUsers = $GLOBALS['users'] ?? null;
        try {
            $GLOBALS['users'] = new class { public function getUserDB($user) { return array('role'=>'author'); } };
            $GLOBALS['pages'] = new class {
                public $db = array('mine'=>array('type'=>'draft','username'=>'ana'),
                    'mine/child'=>array('type'=>'draft','username'=>'other'),
                    'theirs'=>array('type'=>'draft','username'=>'other'),
                    'owned'=>array('type'=>'draft','username'=>'ana'));
                public function exists($key) { return isset($this->db[$key]); }
                public function getPageDB($key) { return $this->db[$key] ?? false; }
                public function getDescendants($key) { return $key === 'mine' ? array('mine/child') : array(); }
                public function setTypeForSubtree($key, $type) { throw new RuntimeException('Unexpected write on no-op'); }
            };
            brendyTestAssert(changePageTypeUnlocked('theirs', 'draft', 'ana') === false, 'Foreign page no-op leaked status');
            brendyTestAssert(changePageTypeUnlocked('mine', 'draft', 'ana') === false, 'Foreign descendant bypassed ownership');
            brendyTestAssert(changePageTypeUnlocked('owned', 'draft', 'ana') === 0, 'Authorized no-op failed');
        } finally {
            $GLOBALS['pages'] = $oldPages;
            $GLOBALS['users'] = $oldUsers;
        }
    },
    'Admin content result view escapes hostile metadata and retains filters' => static function () {
        require_once dirname(__DIR__).'/jezgra/administracija/teme/brendy-admin/init.php';
        if (!defined('HTML_PATH_ADMIN_ROOT')) define('HTML_PATH_ADMIN_ROOT', '/demo/admin/');
        $L = new class { public function g($s) { return $s; } };
        $contentFilterActive = true;
        $contentFilter = array('query'=>'"><script>alert(1)</script> &amp;', 'type'=>'draft',
            'page'=>2, 'pages'=>3, 'total'=>75, 'rows'=>array(
            array('key'=>'parent/članak', 'title'=>'<img src=x onerror=alert(1)>', 'type'=>'draft')));
        ob_start();
        try { include dirname(__DIR__).'/jezgra/administracija/pogledi/content.php'; $html = ob_get_contents(); }
        finally { ob_end_clean(); }
        brendyTestAssert(str_contains($html, '&lt;img') && !str_contains($html, '<img src=x') &&
            !str_contains($html, '<script>alert(1)</script>') && str_contains($html, '&amp;amp;'), 'Unsafe metadata or altered raw search term');
        brendyTestAssert(str_contains($html, 'edit-content/parent/%C4%8Dlanak') &&
            str_contains($html, 'content_type=draft') && str_contains($html, 'page=3'), 'Lost filter or invalid hierarchical URL');
        brendyTestAssert(str_contains($html, 'for="brendy-content-query"') &&
            str_contains($html, 'id="brendy-content-query"'), 'Missing input label');
    },
);
