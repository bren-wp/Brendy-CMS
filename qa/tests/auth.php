<?php
error_reporting(E_ALL); define('ABSPATH',rtrim(getenv('BRENDY_ROOT'),'/').'/');
$hooks=[];$caps=[1=>true,2=>false,3=>false];$multi=false;$ssl=false;$force=true;$admin=true;$cookie=0;$user_ssl=false;$cleared=false;$n=0;
function add_action($name,$callback,...$a){global $hooks;$hooks[$name][]=$callback;}function add_filter($name,$callback,...$a){add_action($name,$callback);}
function apply_filters($name,$v,...$args){global $hooks;foreach($hooks[$name]??[] as $cb){$v=$cb($v,...$args);}return $v;}
function do_action($name,...$args){global $hooks;foreach($hooks[$name]??[] as $cb){$cb(...$args);}}
function user_can($id,$cap){global $caps;return $caps[$id]??false;}function is_super_admin($id){return $id===3;}function is_multisite(){global $multi;return $multi;}
function is_admin(){global $admin;return $admin;}function is_ssl(){global $ssl;return $ssl;}function force_ssl_admin(){global $force;return $force;}
function get_user_option($k,$id){global $user_ssl;return $user_ssl;}function wp_validate_auth_cookie(...$a){global $cookie;return $cookie;}
function wp_clear_auth_cookie(){global $cleared;$cleared=true;}function wp_die($msg,$title,$opts){throw new RuntimeException('denied:'.$opts['response']);}
function wp_redirect($url,...$args){throw new RuntimeException('redirect:'.$url);}function get_site_option($k){return 'https://example.test/site';}function get_option($k){return 'https://example.test/site';}
function set_url_scheme($url,$scheme=null){return preg_replace('#^http://#','https://',$url);}function nocache_headers(){}function wp_login_url($url,$force){return 'https://example.test/site/login';}
class WP_User{function __construct(public $ID){}}class WP_Error{function __construct(public $code,public $message){}}
function check($b,$s){global $n;if(!$b)throw new RuntimeException('FAIL '.$s);echo 'PASS '.$s."\n";++$n;}
function outcome($f){try{$f();return 'allowed';}catch(RuntimeException $e){return $e->getMessage();}}
$m=ABSPATH.'wp-content/mu-plugins/brendy-cms/';require $m.'access.php';require $m.'administration.php';require $m.'identity.php';require ABSPATH.'wp-includes/default-constants.php';require ABSPATH.'wp-includes/pluggable.php';
check(brendy_account_allowed(1)&&!brendy_account_allowed(2)&&!brendy_account_allowed(0),'admin capability required');check(!brendy_account_allowed(3),'single-site delete-users alone insufficient');$multi=true;check(brendy_account_allowed(3),'network super administrator retained');$multi=false;
check(apply_filters('authenticate',new WP_User(2)) instanceof WP_Error,'ordinary account rejected');check(apply_filters('authenticate',new WP_User(1)) instanceof WP_User,'administrator allowed');
check(apply_filters('determine_current_user',2)===0&&apply_filters('determine_current_user',1)===1,'existing cookie session restricted');check(!apply_filters('allow_password_reset',true,2)&&apply_filters('allow_password_reset',true,1),'reset authorization');check(!apply_filters('wp_is_application_passwords_available_for_user',true,new WP_User(2)),'application password restricted');
$_SERVER['REQUEST_URI']='/site/admin/';$_SERVER['HTTP_HOST']='example.test';check(outcome(fn()=>auth_redirect())==='redirect:https://example.test/site/admin/','forced TLS on neutral admin URL');$force=false;$cookie=1;$user_ssl=true;check(outcome(fn()=>auth_redirect())==='redirect:https://example.test/site/admin/','account TLS preference on neutral admin URL');$ssl=true;$cookie=2;check(outcome(fn()=>auth_redirect())==='denied:403'&&$cleared,'raw admin cookie denied and cleared');$cookie=1;check(outcome(fn()=>auth_redirect())==='allowed','valid administrator cookie allowed');$cookie=0;check(outcome(fn()=>auth_redirect())==='redirect:https://example.test/site/login','missing cookie redirects to login');
define('WP_PLUGIN_URL','https://example.test/site/wp-content/plugins');wp_cookie_constants();check(str_starts_with(AUTH_COOKIE,'brendy_auth_')&&str_starts_with(SECURE_AUTH_COOKIE,'brendy_secure_')&&str_starts_with(LOGGED_IN_COOKIE,'brendy_session_')&&TEST_COOKIE==='brendy_test_cookie','native cookie identity');check(ADMIN_COOKIE_PATH==='/site/admin'&&PLUGINS_COOKIE_PATH==='/site/cms-assets/content/plugins','cookie scope follows canonical aliases');check(str_starts_with(RECOVERY_MODE_COOKIE,'brendy_recovery_'),'recovery cookie branded');
check(apply_filters('x_redirect_by','WordPress')==='Brendy:CMS'&&apply_filters('x_redirect_by','External')==='External'&&apply_filters('x_redirect_by',false)===false,'redirect header branding preserves third parties');
require $m.'packages.php';check(!brendy_zip_entry_safe('package/CON.php')&&!brendy_zip_entry_safe('package/foo. ')&&!brendy_zip_entry_safe('package/aux/x')&&brendy_zip_entry_safe('package/content.php'),'ambiguous ZIP paths rejected');
echo "TOTAL $n\n";
