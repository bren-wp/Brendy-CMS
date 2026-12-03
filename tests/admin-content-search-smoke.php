<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__).'/jezgra/functions.php';
require_once dirname(__DIR__).'/jezgra/pomocnici/admin-content-search.class.php';
require_once dirname(__DIR__).'/jezgra/pomocnici/admin-content-bulk.class.php';
require_once dirname(__DIR__).'/jezgra/pomocnici/admin-content-order.class.php';
require_once dirname(__DIR__).'/jezgra/pomocnici/admin-content-move.class.php';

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
    'Bulk status rejects stale or unauthorized items before any write' => static function () {
        $db = array('parent'=>array('type'=>'draft','username'=>'ana'),
            'parent/child'=>array('type'=>'draft','username'=>'other'));
        $a = 'parent:'.pageVersionFingerprint('parent', $db['parent']);
        $b = 'parent/child:'.pageVersionFingerprint('parent/child', $db['parent/child']);
        brendyTestAssert(BrendyAdminContentBulk::plan($db,array($a,$b),'published','author','ana') === false, 'Foreign child accepted');
        brendyTestAssert(BrendyAdminContentBulk::plan($db,array($a),'published','admin','ana') === false, 'Unselected child accepted');
        brendyTestAssert(BrendyAdminContentBulk::plan($db,array($a,$a),'published','admin','ana') === false, 'Duplicate accepted');
        $db['parent']['type'] = 'static';
        brendyTestAssert(BrendyAdminContentBulk::plan($db,array($a,$b),'published','admin','ana') === false, 'Stale content accepted');
    },
    'Bulk status saves selected subtree once and restores memory on failure' => static function () {
        $pages = new class {
            public $db = array('parent'=>array('type'=>'draft','username'=>'ana'),
                'parent/child'=>array('type'=>'draft','username'=>'ana'),
                'other'=>array('type'=>'draft','username'=>'ana'));
            public $writes = 0;
            public $allow = false;
            public function save() { $this->writes++; return $this->allow; }
        };
        $before = $pages->db;
        $selection = array();
        foreach (array('parent','parent/child') as $key) $selection[] = $key.':'.pageVersionFingerprint($key,$before[$key]);
        brendyTestAssert(BrendyAdminContentBulk::apply($pages,$selection,'published','author','ana') === false &&
            $pages->db === $before && $pages->writes === 1, 'Failed save changed state');
        $pages->allow = true;
        brendyTestAssert(BrendyAdminContentBulk::apply($pages,$selection,'published','author','ana') === array('parent','parent/child') &&
            $pages->writes === 2 && $pages->db['parent']['type'] === 'published' &&
            $pages->db['parent/child']['type'] === 'published' && $pages->db['other'] === $before['other'], 'Incorrect bulk commit');
        $fresh = array();
        foreach (array('parent','parent/child') as $key) $fresh[] = $key.':'.pageVersionFingerprint($key,$pages->db[$key]);
        brendyTestAssert(BrendyAdminContentBulk::apply($pages,$fresh,'published','author','ana') === array() &&
            $pages->writes === 2, 'No-op unexpectedly wrote');
    },
    'Bulk status rejects unsupported types and excessive selections' => static function () {
        $db = array('one'=>array('type'=>'scheduled','username'=>'ana'));
        $a = 'one:'.pageVersionFingerprint('one',$db['one']);
        brendyTestAssert(BrendyAdminContentBulk::plan($db,array($a),'published','admin','ana') === false, 'Scheduled page accepted');
        $db['one']['type']='draft';
        $a = 'one:'.pageVersionFingerprint('one',$db['one']);
        brendyTestAssert(BrendyAdminContentBulk::plan($db,array($a),'autosave','admin','ana') === false, 'Unsupported target accepted');
        brendyTestAssert(BrendyAdminContentBulk::plan($db,array_fill(0,31,$a),'published','admin','ana') === false, 'Unbounded selection accepted');
    },
    'Static ordering rejects stale incomplete foreign group and author requests' => static function () {
        $db = array('parent'=>array('type'=>'static','position'=>1),
            'parent/a'=>array('type'=>'static','position'=>10),
            'parent/b'=>array('type'=>'static','position'=>20),
            'outside'=>array('type'=>'static','position'=>30));
        $rows = BrendyAdminContentOrder::group($db,'parent','admin');
        $tokens = array_column($rows,'token');
        brendyTestAssert(count($rows) === 2 && $rows[0]['key'] === 'parent/a','Wrong group');
        brendyTestAssert(BrendyAdminContentOrder::plan($db,'parent',$tokens,'author') === false,'Author accepted');
        brendyTestAssert(BrendyAdminContentOrder::plan($db,'parent',array($tokens[0]),'admin') === false,'Partial group accepted');
        brendyTestAssert(BrendyAdminContentOrder::plan($db,'',array_reverse($tokens),'admin') === false,'Foreign group accepted');
        brendyTestAssert(BrendyAdminContentOrder::plan($db,'parent',array($tokens[0],$tokens[0]),'admin') === false,'Duplicate accepted');
        $db['parent/a']['position'] = 11;
        brendyTestAssert(BrendyAdminContentOrder::plan($db,'parent',$tokens,'admin') === false,'Stale position accepted');
    },
    'Static sibling order commits once and rolls back failed save' => static function () {
        $pages = new class {
            public $db = array('a'=>array('type'=>'static','position'=>10),
                'b'=>array('type'=>'static','position'=>20),
                'a/child'=>array('type'=>'static','position'=>30),
                'draft'=>array('type'=>'draft','position'=>40));
            public $writes = 0;
            public $allow = false;
            public function save() { $this->writes++; return $this->allow; }
        };
        $before = $pages->db;
        $tokens = array_reverse(array_column(BrendyAdminContentOrder::group($before,'','editor'),'token'));
        brendyTestAssert(BrendyAdminContentOrder::apply($pages,'',$tokens,'editor') === false && $pages->db === $before,'Failed order save mutated rows');
        $pages->allow = true;
        brendyTestAssert(BrendyAdminContentOrder::apply($pages,'',$tokens,'editor') === array('b'=>10,'a'=>20) &&
            $pages->writes === 2 && $pages->db['a/child'] === $before['a/child'] && $pages->db['draft'] === $before['draft'],'Incorrect order or scope');
        $fresh = array_column(BrendyAdminContentOrder::group($pages->db,'','editor'),'token');
        brendyTestAssert(BrendyAdminContentOrder::apply($pages,'',$fresh,'editor') === array() && $pages->writes === 2,'No-op wrote');
    },
    'Static order normalizes tied legacy positions within the selected group' => static function () {
        $db = array('b'=>array('type'=>'static','position'=>0),'a'=>array('type'=>'static','position'=>0));
        $tokens = array_reverse(array_column(BrendyAdminContentOrder::group($db,'','admin'),'token'));
        brendyTestAssert(BrendyAdminContentOrder::plan($db,'',$tokens,'admin') === array('b'=>1,'a'=>2),'Tied positions not normalized');
    },
    'Author cannot edit a parent containing another owner before touching storage' => static function () {
        $oldPages = $GLOBALS['pages'] ?? null;
        $oldUsers = $GLOBALS['users'] ?? null;
        try {
            $GLOBALS['users'] = new class { public function getUserDB($user) { return array('role'=>'author'); } };
            $GLOBALS['pages'] = new class {
                public function exists($key) { return true; }
                public function getPageDB($key) { return array('type'=>'draft','username'=>$key === 'parent' ? 'ana' : 'other'); }
                public function generateKey($slug,$parent,$returnSlug,$oldKey) { return 'renamed'; }
                public function getDescendants($key) { return array('parent/child'); }
                public function edit($args) { throw new RuntimeException('Unexpected write'); }
            };
            brendyTestAssert(editPageUnlocked(array('key'=>'parent','slug'=>'renamed'), 'ana') === false, 'Foreign descendant rename accepted');
            brendyTestAssert(editPageUnlocked(array('key'=>'parent','type'=>'published'), 'ana') === false, 'Foreign descendant publication accepted');
        } finally {
            $GLOBALS['pages'] = $oldPages;
            $GLOBALS['users'] = $oldUsers;
        }
    },
    'Single status change does not implicitly publish scheduled descendants' => static function () {
        $oldPages = $GLOBALS['pages'] ?? null;
        $oldUsers = $GLOBALS['users'] ?? null;
        try {
            $GLOBALS['users'] = new class { public function getUserDB($user) { return array('role'=>'admin'); } };
            $GLOBALS['pages'] = new class {
                public function exists($key) { return true; }
                public function getPageDB($key) { return array('type'=>$key === 'parent' ? 'draft' : 'scheduled','username'=>'ana'); }
                public function getDescendants($key) { return array('parent/child'); }
                public function setTypeForSubtree($key,$type) { throw new RuntimeException('Unexpected write'); }
            };
            brendyTestAssert(changePageTypeUnlocked('parent','published','ana') === false, 'Scheduled child implicitly published');
        } finally {
            $GLOBALS['pages'] = $oldPages;
            $GLOBALS['users'] = $oldUsers;
        }
    },
    'Pages facade exposes the extracted query field and scheduler methods' => static function () {
        require_once dirname(__DIR__).'/jezgra/pages.class.php';
        $ref = new ReflectionClass('Pages');
        foreach (array('getList','isPubliclyAccessible','getDescendants','sortByPosition','generateUUID','getByUUID','scheduler','hasPublishableScheduledPages') as $method) {
            brendyTestAssert($ref->hasMethod($method) && $ref->getMethod($method)->isPublic(), 'Pages public contract missing: '.$method);
        }
        foreach (array('normalizeRowField','writeContentFile','scheduledPageIsPublishable') as $method) {
            brendyTestAssert($ref->hasMethod($method) && $ref->getMethod($method)->isPrivate(), 'Pages private boundary changed: '.$method);
        }
        $pages = $ref->newInstanceWithoutConstructor();
        $pages->db = array('parent'=>array('type'=>'static','position'=>1),
            'parent/child'=>array('type'=>'static','position'=>2),
            'outside'=>array('type'=>'draft','position'=>3));
        brendyTestAssert($pages->getDescendants('parent') === array('parent/child'), 'Extracted hierarchy query failed');
        brendyTestAssert($pages->getStaticDB() === array('parent','parent/child'), 'Extracted static query failed');
    },
    'Static subtree move rejects cycles collisions stale snapshots and unauthorized roles' => static function () {
        $db=array();
        foreach (array('a','a/child','b') as $i=>$key) $db[$key]=array('type'=>'static','uuid'=>str_repeat((string)($i+1),32));
        $source=BrendyAdminContentMove::sourceToken($db,'a');
        $target=BrendyAdminContentMove::targetToken($db,'b');
        $plan=BrendyAdminContentMove::plan($db,$source,$target,'editor');
        brendyTestAssert(is_array($plan) && $plan['newKey']==='b/a' && $plan['slug']==='a','Valid subtree move rejected');
        brendyTestAssert(BrendyAdminContentMove::plan($db,$source,$target,'author')===false,'Author move accepted');
        brendyTestAssert(BrendyAdminContentMove::plan($db,$source,BrendyAdminContentMove::targetToken($db,'a/child'),'admin')===false,'Cycle accepted');
        $db['b/a/child']=array('type'=>'static','uuid'=>str_repeat('4',32));
        brendyTestAssert(BrendyAdminContentMove::plan($db,$source,$target,'admin')===false,'Descendant collision accepted');
        unset($db['b/a/child']);
        $db['a/child']['title']='changed';
        brendyTestAssert(BrendyAdminContentMove::plan($db,$source,$target,'admin')===false,'Stale descendant accepted');
        $db['a/child']['type']='scheduled';
        brendyTestAssert(BrendyAdminContentMove::sourceToken($db,'a')===false,'Scheduled descendant accepted');
    },
    'Static subtree move preserves the nested slug and rejects a private target chain' => static function () {
        $db=array();
        foreach (array('a','a/nested','b','b/target') as $i=>$key) $db[$key]=array('type'=>'static','uuid'=>str_repeat((string)($i+1),32));
        $source=BrendyAdminContentMove::sourceToken($db,'a/nested');
        $target=BrendyAdminContentMove::targetToken($db,'b/target');
        $plan=BrendyAdminContentMove::plan($db,$source,$target,'admin');
        brendyTestAssert(is_array($plan) && $plan['newKey']==='b/target/nested','Nested slug changed');
        $db['b']['type']='draft';
        brendyTestAssert(BrendyAdminContentMove::targetToken($db,'b/target')===false,'Private destination chain accepted');
    },
    'Static subtree move rejects orphaned descendants and stale destination ancestors' => static function () {
        $db=array();
        foreach (array('a','a/missing/child','b','b/target') as $i=>$key) $db[$key]=array('type'=>'static','uuid'=>str_repeat((string)($i+1),32));
        brendyTestAssert(BrendyAdminContentMove::sourceToken($db,'a')===false,'Orphaned descendant accepted');
        unset($db['a/missing/child']);
        $source=BrendyAdminContentMove::sourceToken($db,'a');
        $target=BrendyAdminContentMove::targetToken($db,'b/target');
        $db['b']['title']='changed';
        brendyTestAssert(BrendyAdminContentMove::plan($db,$source,$target,'admin')===false,'Stale destination ancestor accepted');
    },
    'Dynamic blocks use only public canonical records and trusted search forms' => static function () {
        require_once dirname(__DIR__).'/jezgra/pages.class.php';
        require_once dirname(__DIR__).'/jezgra/pomocnici/dynamic-content-blocks.class.php';
        $pages=(new ReflectionClass('Pages'))->newInstanceWithoutConstructor();
        $pages->db=array(
            'public'=>array('type'=>'published','title'=>'Public &amp; safe','category'=>'news'),
            'private'=>array('type'=>'draft','title'=>'PRIVATE SECRET','category'=>'hidden'),
            'private/child'=>array('type'=>'published','title'=>'HIDDEN CHILD','category'=>'hidden'),
            'root'=>array('type'=>'static','title'=>'Root','category'=>'news'),
            'root/current'=>array('type'=>'static','title'=>'Current','category'=>'news')
        );
        $html='';
        foreach(BrendyDynamicContentBlocks::TYPES as $type)$html.='<section class="brendy-dynamic-block brendy-dynamic-'.$type.'"><h3>Title</h3></section>';
        $ctx=array('pagesBase'=>'/','categoriesBase'=>'/category/','home'=>'/','categories'=>array('news'=>array('name'=>'News'),'hidden'=>array('name'=>'HIDDEN CATEGORY')),
            'related'=>static fn()=>array('private','private/child','public'),'search'=>array('active'=>true,'action'=>'/search/','minChars'=>3));
        $out=BrendyDynamicContentBlocks::expand($html,'root/current',$pages,$ctx);
        brendyTestAssert(!str_contains($out,'PRIVATE SECRET')&&!str_contains($out,'HIDDEN CHILD')&&!str_contains($out,'HIDDEN CATEGORY'),'Private data leaked');
        brendyTestAssert(str_contains($out,'Public &amp; safe')&&str_contains($out,'/category/news')&&str_contains($out,'aria-current="page"')&&str_contains($out,'action="/search/"')&&str_contains($out,'name="q"'),'Dynamic rendering missing');
        $ctx['search']['active']=false;
        $out=BrendyDynamicContentBlocks::expand($html,'root/current',$pages,$ctx);
        brendyTestAssert(!str_contains($out,'<form'),'Inactive search rendered form');
        brendyTestAssert(BrendyDynamicContentBlocks::expand($html,'private',$pages,$ctx)===$html,'Private page expanded');
    },
    'Contact form validates signed request, rejects replay and bounds transport reservations' => static function () {
        require_once dirname(__DIR__).'/jezgra/pomocnici/contact-form.class.php';
        $secret=str_repeat('a',64);$now=time();$ip='192.0.2.1';
        $token=BrendyContactForm::issue('contact',$ip,$secret,$now-3);
        brendyTestAssert(BrendyContactForm::verify($token,'contact',$ip,$secret,$now),'Valid token rejected');
        brendyTestAssert(!BrendyContactForm::verify($token,'other',$ip,$secret,$now)&&!BrendyContactForm::verify($token,'contact','192.0.2.2',$secret,$now),'Token not scoped');
        brendyTestAssert(!BrendyContactForm::verify($token,'contact',$ip,$secret,$now+1801),'Expired token accepted');
        $input=array('contact_name'=>'Name','contact_email'=>'visitor@example.org','contact_message'=>'Message text','contact_website'=>'');
        brendyTestAssert(is_array(BrendyContactForm::validate($input)),'Valid fields rejected');
        $input['contact_email']="visitor@example.org\r\nBcc: other@example.org";
        brendyTestAssert(BrendyContactForm::validate($input)===false,'Header injection accepted');
        $dir=brendyTestTempDir('contact-rate');
        try {
            brendyTestAssert(BrendyContactForm::reserve($dir,$token,$ip,$secret,$now),'Reservation failed');
            brendyTestAssert(!BrendyContactForm::reserve($dir,$token,$ip,$secret,$now),'Replay accepted');
            for($i=0;$i<2;$i++)brendyTestAssert(BrendyContactForm::reserve($dir,BrendyContactForm::issue('contact',$ip,$secret,$now-3),$ip,$secret,$now),'Valid reservation failed');
            brendyTestAssert(!BrendyContactForm::reserve($dir,BrendyContactForm::issue('contact',$ip,$secret,$now-3),$ip,$secret,$now),'Rate limit bypass');
            brendyTestAssert(!str_contains(file_get_contents($dir.'/contact-rate.json'),$ip),'Raw IP stored');
        } finally {brendyTestRemoveTree($dir);}
    },
    'Admin content result view escapes hostile metadata and retains filters' => static function () {
        require_once dirname(__DIR__).'/jezgra/administracija/teme/brendy-admin/init.php';
        if (!defined('HTML_PATH_ADMIN_ROOT')) define('HTML_PATH_ADMIN_ROOT', '/demo/admin/');
        $L = new class { public function g($s) { return $s; } };
        $security = new class { public function getTokenCSRF() { return str_repeat('a',64); } };
        $contentFilterActive = true;
        $contentFilter = array('query'=>'"><script>alert(1)</script> &amp;', 'type'=>'draft',
            'page'=>2, 'pages'=>3, 'total'=>75, 'rows'=>array(
            array('key'=>'parent/članak', 'title'=>'<img src=x onerror=alert(1)>', 'type'=>'draft','version'=>str_repeat('b',64))));
        ob_start();
        try { include dirname(__DIR__).'/jezgra/administracija/pogledi/content.php'; $html = ob_get_contents(); }
        finally { ob_end_clean(); }
        brendyTestAssert(str_contains($html, '&lt;img') && !str_contains($html, '<img src=x') &&
            !str_contains($html, '<script>alert(1)</script>') && str_contains($html, '&amp;amp;'), 'Unsafe metadata or altered raw search term');
        brendyTestAssert(str_contains($html, 'edit-content/parent/%C4%8Dlanak') &&
            str_contains($html, 'content_type=draft') && str_contains($html, 'page=3'), 'Lost filter or invalid hierarchical URL');
        brendyTestAssert(str_contains($html, 'for="brendy-content-query"') &&
            str_contains($html, 'id="brendy-content-query"'), 'Missing input label');
        brendyTestAssert(str_contains($html, 'name="tokenCSRF"') && str_contains($html, 'name="bulk_selection[]"') && str_contains($html, 'name="bulk_confirm"'), 'Bulk authorization controls missing');
    },
);
