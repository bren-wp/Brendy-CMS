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
foreach (['wp-mail.php','wp-trackback.php','wp-links-opml.php'] as $entry) { check(brendy_blocked_legacy_script(ABSPATH.$entry,ABSPATH),'legacy endpoint blocked: '.$entry); }
check(!brendy_blocked_legacy_script(ABSPATH.'wp-admin/index.php',ABSPATH)&&!brendy_blocked_legacy_script(ABSPATH.'wp-content/plugins/example/wp-mail.php',ABSPATH)&&!brendy_blocked_legacy_script('',ABSPATH),'unrelated scripts unaffected');
check(brendy_account_allowed(1)&&!brendy_account_allowed(2)&&!brendy_account_allowed(0),'admin capability required');check(!brendy_account_allowed(3),'single-site delete-users alone insufficient');$multi=true;check(brendy_account_allowed(3),'network super administrator retained');$multi=false;
$ordinary=new WP_User(2);$admin_user=new WP_User(1);$failure=new WP_Error('invalid','invalid');
check(apply_filters('authenticate',$ordinary)===$ordinary,'ordinary account reaches core authentication');check(apply_filters('authenticate',$admin_user)===$admin_user,'administrator allowed');check(apply_filters('authenticate',$failure)===$failure,'authentication failure preserved');
check(apply_filters('determine_current_user',2)===2&&apply_filters('determine_current_user',1)===1&&apply_filters('determine_current_user',0)===0,'core cookie identity preserved');check(apply_filters('allow_password_reset',true,2)&&!apply_filters('allow_password_reset',false,2),'core reset decision preserved');check(apply_filters('wp_is_application_passwords_available_for_user',true,$ordinary)&&!apply_filters('wp_is_application_passwords_available_for_user',false,$ordinary),'core application password decision preserved');
check(brendy_alias_tls_target('/site/admin/?page=example','http://example.test/site')==='https://example.test/site/admin/?page=example','TLS target retains path and query');
check(brendy_alias_tls_target('//evil.example/','https://example.test/site')===null&&brendy_alias_tls_target("/admin/\r\nX-Test: injected",'https://example.test/site')===null,'TLS target rejects malformed URI');
check(brendy_alias_tls_target('/site/admin/','https://example.test:8443/site')==='https://example.test:8443/site/admin/','configured TLS port retained');
$_SERVER['HTTP_HOST']='example.test';
$_SERVER['REQUEST_URI']='/site/admin/?next=wp-admin';check(outcome(fn()=>auth_redirect())==='redirect:https://example.test/site/admin/?next=wp-admin','query cannot bypass configured TLS alias origin');
$_SERVER['REQUEST_URI']='/site/admin/';check(outcome(fn()=>auth_redirect())==='redirect:https://example.test/site/admin/','forced TLS on neutral admin URL');$force=false;$cookie=1;$user_ssl=true;check(outcome(fn()=>auth_redirect())==='redirect:https://example.test/site/admin/','account TLS preference on neutral admin URL');$ssl=true;$cookie=2;check(outcome(fn()=>auth_redirect())==='allowed'&&!$cleared,'valid ordinary cookie reaches core capability checks');$cookie=1;check(outcome(fn()=>auth_redirect())==='allowed','valid administrator cookie allowed');$cookie=0;check(outcome(fn()=>auth_redirect())==='redirect:https://example.test/site/login','missing cookie redirects to login');
define('WP_PLUGIN_URL','https://example.test/site/wp-content/plugins');do_action('muplugins_loaded');wp_cookie_constants();check(WP_DEFAULT_THEME==='brendy-starter','default theme identity retained');check(str_starts_with(AUTH_COOKIE,'brendy_auth_')&&str_starts_with(SECURE_AUTH_COOKIE,'brendy_secure_')&&str_starts_with(LOGGED_IN_COOKIE,'brendy_session_')&&TEST_COOKIE==='brendy_test_cookie','native cookie identity');check(ADMIN_COOKIE_PATH==='/site/admin'&&PLUGINS_COOKIE_PATH==='/site/cms-assets/content/plugins','cookie scope follows canonical aliases');check(str_starts_with(RECOVERY_MODE_COOKIE,'brendy_recovery_'),'recovery cookie branded');
check(apply_filters('x_redirect_by','WordPress')==='Brendy:CMS'&&apply_filters('x_redirect_by','External')==='External'&&apply_filters('x_redirect_by',false)===false,'redirect header branding preserves third parties');
require $m.'packages.php';check(!brendy_zip_entry_safe('package/CON.php')&&!brendy_zip_entry_safe('package/foo. ')&&!brendy_zip_entry_safe('package/aux/x')&&brendy_zip_entry_safe('package/content.php'),'ambiguous ZIP paths rejected');
check(apply_filters('wp_die_handler','_default_wp_die_handler')==='brendy_html_die_handler'&&apply_filters('wp_die_handler','custom_handler')==='custom_handler','HTML error hook preserves custom handlers');
$core_reset='wp-resetpass-qa';$legacy_reset='brendy_reset_qa';
check(brendy_reset_request_shape_valid(['key'=>'key','login'=>'admin'],[],[],$core_reset,$legacy_reset),'valid reset link shape');
check(!brendy_reset_request_shape_valid(['key'=>['key'],'login'=>'admin'],[],[],$core_reset,$legacy_reset),'array reset key rejected');
check(!brendy_reset_request_shape_valid(['key'=>'key'],[],[],$core_reset,$legacy_reset),'incomplete reset link rejected');
check(!brendy_reset_request_shape_valid(['login'=>'admin'],[],[],$core_reset,$legacy_reset),'login without reset key rejected');
check(!brendy_reset_request_shape_valid([],['pass1'=>'new','rp_key'=>'key'],[],$core_reset,$legacy_reset),'missing password confirmation rejected');
check(!brendy_reset_request_shape_valid([],['pass1'=>'new','pass2'=>['new'],'rp_key'=>'key'],[],$core_reset,$legacy_reset),'array confirmation rejected');
check(!brendy_reset_request_shape_valid([],['pass1'=>'new','pass2'=>'new','rp_key'=>['key']],[],$core_reset,$legacy_reset),'array submitted reset key rejected');
check(!brendy_reset_request_shape_valid([],[],[$core_reset=>['token']],$core_reset,$legacy_reset),'array upstream reset cookie rejected');
check(!brendy_reset_request_shape_valid([],[],[$legacy_reset=>['token']],$core_reset,$legacy_reset),'array legacy reset cookie rejected');
check(brendy_reset_request_shape_valid([],['pass1'=>'new','pass2'=>'different','rp_key'=>'key'],[$legacy_reset=>'admin:key'],$core_reset,$legacy_reset),'scalar mismatch left to native key and password validation');
check(brendy_reset_request_shape_valid([],[],[],$core_reset,$legacy_reset),'missing token left to native invalid-key handler');
check(isset($hooks['login_init'])&&count($hooks['login_init'])>0,'reset guard registered on native login initialization');
check(brendy_secure_login_alias('http://example.test/site/admin/?x=1','https://example.test/site',true)==='https://example.test/site/admin/?x=1','successful secure login alias upgraded');
check(brendy_secure_login_alias('http://other.test/site/admin/','https://example.test/site',true)==='http://other.test/site/admin/','external redirect untouched');
check(brendy_secure_login_alias('http://example.test/site/admin/','https://example.test/site',false)==='http://example.test/site/admin/','nonsecure policy unchanged');
check(brendy_secure_login_alias('/site/admin/?x=1','https://example.test/site',true)==='https://example.test/site/admin/?x=1','same-site relative admin upgraded');
check(brendy_secure_login_alias('http://example.test/site/admin-other/','https://example.test/site',true)==='http://example.test/site/admin-other/','unrelated paths untouched');
$admin_url='https://example.test/site/admin/';$workspace_url=$admin_url.'admin.php?page=brendy-overview';
check(brendy_plain_login_destination($admin_url,'',$admin_url,$workspace_url,true)===$workspace_url,'default successful administrator login targets existing workspace');
check(brendy_plain_login_destination($admin_url,$admin_url,$admin_url,$workspace_url,true)===$workspace_url,'explicit plain dashboard login targets workspace');
check(brendy_plain_login_destination($admin_url,$admin_url,$admin_url,$workspace_url,false)===$admin_url,'ineligible account keeps native destination');
check(brendy_plain_login_destination($admin_url.'profile.php',$admin_url.'profile.php',$admin_url,$workspace_url,true)===$admin_url.'profile.php','deep link preserved');
check(brendy_plain_login_destination($admin_url,$admin_url.'?action=example',$admin_url,$workspace_url,true)===$admin_url,'explicit requested query not discarded');
check(brendy_plain_login_destination('https://other.test/admin/','',$admin_url,$workspace_url,true)==='https://other.test/admin/','third-party destination not rewritten');
echo "TOTAL $n\n";
