<?php
error_reporting(E_ALL);
define('ABSPATH', rtrim(getenv('BRENDY_ROOT'), '/').'/');
require ABSPATH.'wp-includes/load.php';
function add_action(...$args) {}
function add_filter(...$args) {}
require ABSPATH.'wp-content/mu-plugins/brendy-cms/access.php';

$cases = [
    ['wp-admin/plugins.php', '/admin/cms/wp-admin/plugins.php', '/admin/cms/wp-admin/plugins.php', ''],
    ['wp-admin/plugins.php', '/admin/cms/admin/plugins.php', '/admin/cms/wp-admin/plugins.php', ''],
    ['wp-admin/plugins.php', '/admin/plugins.php', '/wp-admin/plugins.php', ''],
    ['wp-admin/plugins.php', '/site/wp-admin/plugins.php', '/site/wp-admin/plugins.php', ''],
    ['wp-admin/network/plugins.php', '/admin/cms/admin/network/plugins.php', '/admin/cms/wp-admin/network/plugins.php', ''],
    ['wp-admin/user/profile.php', '/admin/cms/admin/user/profile.php', '/admin/cms/wp-admin/user/profile.php', ''],
    ['wp-admin/index.php', '/admin/cms/admin/', '/admin/cms/wp-admin/', ''],
    ['wp-admin/network/index.php', '/admin/cms/admin/network/', '/admin/cms/wp-admin/network/', ''],
    ['wp-admin/plugins.php', '/admin/cms/admin/plugins.php/extra', '/admin/cms/wp-admin/plugins.php/extra', '/extra'],
    ['wp-login.php', '/admin/cms/login', '/admin/cms/wp-login.php', ''],
    ['index.php', '/admin/cms/index.php', '/admin/cms/index.php', ''],
];
foreach ($cases as [$script, $self, $expected, $pathinfo]) {
    $_SERVER = ['SCRIPT_FILENAME'=>ABSPATH.$script, 'PHP_SELF'=>$self, 'REQUEST_URI'=>$self.'?x=1', 'SERVER_SOFTWARE'=>'Apache'];
    if ($pathinfo !== '') { $_SERVER['PATH_INFO'] = $pathinfo; }
    wp_fix_server_vars();
    brendy_normalize_script_alias();
    brendy_normalize_script_alias(); // idempotent on subsequent invocation
    if ($_SERVER['PHP_SELF'] !== $expected || $GLOBALS['PHP_SELF'] !== $expected || $_SERVER['REQUEST_URI'] !== $self.'?x=1') {
        throw new RuntimeException('FAIL '.$self.' => '.$_SERVER['PHP_SELF'].'; expected '.$expected);
    }
    echo "PASS $self\n";
}
echo 'TOTAL '.count($cases)."\n";
