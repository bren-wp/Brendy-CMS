<?php
/** Isolated routing and fatal-error rendering; no database or live authentication. */
error_reporting(E_ALL);
define('ABSPATH',rtrim(getenv('BRENDY_ROOT'),'/').'/');
$hooks=[];$n=0;$protected=false;$initialized=false;$recovery=false;$multi=false;$captured=null;
function add_action($name,$callback,...$a){$GLOBALS['hooks'][$name][]=$callback;}
function add_filter($name,$callback,...$a){add_action($name,$callback,...$a);}
function wp_parse_url($url){return parse_url($url);}
function get_option($key,$default=false){return ['siteurl'=>'https://example.test:8443/site','home'=>'https://example.test:8443/site'][$key]??$default;}
function __($s){return $s;}
function is_protected_endpoint(){return $GLOBALS['protected'];}
function wp_recovery_mode(){return new class{function is_initialized(){return $GLOBALS['initialized'];}};}
function wp_is_recovery_mode(){return $GLOBALS['recovery'];}
function is_multisite(){return $GLOBALS['multi'];}
function apply_filters($hook,$value,...$args){foreach($GLOBALS['hooks'][$hook]??[] as $cb){$value=$cb($value,...$args);}return $value;}
class WP_Error{function __construct(public $code,public $message,public $data){}}
function wp_die($error,$title,$args){$GLOBALS['captured']=[$error,$title,$args];}
function check($condition,$name){if(!$condition)throw new RuntimeException('FAIL '.$name);++$GLOBALS['n'];echo "PASS $name\n";}
$m=ABSPATH.'wp-content/mu-plugins/brendy-cms/';
require $m.'native-admin.php';require $m.'access.php';require $m.'release.php';
$cases=[
 ['edit.php',['s'=>'test','post_type'=>'page','paged'=>'2'],true,['pages',['s'=>'test','pagenum'=>2]]],
 ['edit.php',['s'=>'test'],true,['posts',['s'=>'test']]],
 ['edit-tags.php',['taxonomy'=>'category','paged'=>'3'],true,['categories',['pagenum'=>3]]],
 ['edit-tags.php',['taxonomy'=>'post_tag','s'=>'test'],true,['tags',['s'=>'test']]],
 ['users.php',['s'=>'test','paged'=>'2'],true,['accounts',['s'=>'test','pagenum'=>2]]],
 ['users.php',['s'=>'test','role'=>'administrator'],true,null],
 ['edit.php',['s'=>'test','action'=>'trash'],true,null],
 ['edit.php',['s'=>['test']],true,null],
 ['edit.php',['paged'=>'0'],true,null],
 ['edit.php',['s'=>'test'],false,null],
 ['edit-tags.php',['taxonomy'=>'custom','s'=>'test'],true,null],

 ['post-new.php',[],true,['create',['kind'=>'post']]],
 ['term.php',['taxonomy'=>'category','tag_ID'=>'42','post_type'=>'post'],true,['categories',['id'=>42]]],
 ['term.php',['tag_ID'=>'9','taxonomy'=>'post_tag'],true,['tags',['id'=>9]]],
 ['term.php',['tag_ID'=>'9','taxonomy'=>'product_cat'],true,null],
 ['term.php',['tag_ID'=>'9','taxonomy'=>'category','brendy_advanced'=>'1'],true,null],
 ['term.php',['tag_ID'=>['9'],'taxonomy'=>'category'],true,null],
 ['term.php',['tag_ID'=>'09','taxonomy'=>'category'],true,null],
 ['term.php',['tag_ID'=>'9','taxonomy'=>'category'],false,null],
 ['post-new.php',['post_type'=>'page'],true,['create',['kind'=>'page']]],
 ['post-new.php',['post_type'=>'post'],true,['create',['kind'=>'post']]],
 ['post-new.php',['post_type'=>'product'],true,null],
 ['post-new.php',['post_type'=>'page','brendy_advanced'=>'1'],true,null],
 ['post-new.php',[],false,null],
 ['post-new.php',['post_type'=>['page']],true,null],
 ['edit.php',['post_type'=>'post'],true,['posts',[]]],
 ['edit.php',['post_type'=>'page'],true,['pages',[]]],
 ['edit.php',['post_type'=>'page','action'=>'trash'],true,null],
 ['plugins.php',['action'=>'activate'],true,null],
 ['plugin-install.php',[],true,['plugins',[]]],
 ['plugin-install.php',['tab'=>'popular'],true,['plugins',[]]],
 ['plugin-install.php',['tab'=>'upload'],true,null],
 ['theme-install.php',[],true,['themes',[]]],
 ['theme-install.php',['upload'=>''],true,null],
 ['theme-install.php',['browse'=>'popular'],true,['themes',[]]],
 ['theme-install.php',[],false,null],
];
foreach ( ['edit.php', 'users.php', 'user-new.php', 'upload.php', 'media-new.php', 'options-general.php'] as $screen ) {
    $cases[] = [$screen, [], false, null];
}
$cases[] = ['edit-tags.php',['taxonomy'=>'category'],false,null];
$cases[] = ['edit.php',['post_type'=>'page'],false,null];
$cases[] = ['plugins.php',[],false,null];
$cases[] = ['themes.php',[],false,null];
$cases[] = ['admin.php',['page'=>'external-plugin'],false,null];
foreach($cases as $i=>[$screen,$query,$clean,$expected])check(brendy_native_entry_target($screen,$query,$clean)===$expected,'route case '.($i+1));
foreach([
 'https://example.test:8443/site/login'=>true,
 '/site/wp-login.php?action=register'=>true,
 '//example.test:8443/site/register/'=>true,
 'https://other.test/site/login'=>false,
 'https://example.test:8444/site/login'=>false,
 '/outside/login'=>false,
 '/site/customer/login'=>false,
 '/site/login/help'=>false,
 'https://user@example.test:8443/site/login'=>false,
 'javascript:/site/login'=>false,
 '/site/contact'=>false,
] as $url=>$expected)check(brendy_local_auth_menu_url($url)===$expected,'menu '.$url);
require ABSPATH.'wp-includes/class-wp-fatal-error-handler.php';
class QA_Fatal extends WP_Fatal_Error_Handler{function render($handled){$this->display_default_error_template(['type'=>E_ERROR,'message'=>'PRIVATE_TEST_ERROR'], $handled);}}
foreach([[false,false,false,false],[false,true,true,false],[false,true,true,true],[true,true,true,false]] as $i=>[$handled,$protected,$initialized,$multi]){
 $recovery=$handled;$captured=null;(new QA_Fatal())->render($handled);
 [$error,$title,$args]=$captured;
 check($args['response']===500&&$args['exit']===false&&$error->code==='internal_server_error','fatal status preserved '.($i+1));
 check(str_contains($error->message,'Brendy:CMS')&&str_contains($error->message,'https://brendigo.com')&&str_contains($error->message,'https://wordpress.org/documentation/article/faq-troubleshooting/')&&!str_contains($error->message,'PRIVATE_TEST_ERROR'),'fatal support retained, branded and no raw error '.($i+1));
}
$message_hooks=$hooks['wp_php_error_message'];unset($hooks['wp_php_error_message']);
$protected=false;$initialized=false;$recovery=false;$multi=false;(new QA_Fatal())->render(false);
check($captured[2]['response']===500&&str_contains($captured[0]->message,'https://wordpress.org/documentation/article/faq-troubleshooting/')&&!str_contains($captured[0]->message,'PRIVATE_TEST_ERROR'),'unbranded early core fatal fallback remains safe');
$hooks['wp_php_error_message']=$message_hooks;
foreach([['0','POST',false,404],['0','GET',true,404],['1','POST',false,200],['1','GET',true,200],['1','GET',false,405],['1','POST',true,405],['1','HEAD',true,405],['1','PUT',false,405]] as [$enabled,$method,$rsd,$expected]){
 check(brendy_xmlrpc_request_status($enabled,$method,$rsd)===$expected,'XML-RPC transport policy '.$enabled.' '.$method.' '.(int)$rsd);
}
check(brendy_release_core_path('wp-includes/class-wp-fatal-error-handler.php'),'fatal handler can be restored by signed core overlay');
check(brendy_release_core_path('wp-admin/import.php'),'branded importer screen can be restored by signed core overlay');
// Mirror the core add_query_arg convention: new values are already encoded.
function admin_url($p){return '/admin/'.$p;}
function add_query_arg($args,$url){return $url.'?'.implode('&',array_map(fn($k,$v)=>$k.'='.$v,array_keys($args),array_values($args)));}
require $m.'workspace.php';
$url=brendy_workspace_url('pages',['s'=>'a&action=trash#id']);parse_str(parse_url($url,PHP_URL_QUERY),$args);
check($args===['page'=>'brendy-pages','s'=>'a&action=trash#id']&&parse_url($url,PHP_URL_FRAGMENT)===null,'search text cannot inject route parameters');
check(brendy_compatibility_dashboard_requested('GET',['brendy_advanced'=>'1'],false),'explicit compatibility dashboard permitted');
check(brendy_compatibility_dashboard_requested('GET',['brendy_advanced'=>'1'],true),'clean starter permits explicit branded core dashboard');
check(!brendy_compatibility_dashboard_requested('POST',['brendy_advanced'=>'1'],false),'no POST bypass');
check(!brendy_compatibility_dashboard_requested('GET',['brendy_advanced'=>['1']],false),'array parameter rejected');
check(!brendy_compatibility_dashboard_requested('GET',['brendy_advanced'=>'1','action'=>'unsafe'],false),'extra parameters rejected');
check(brendy_workspace_dashboard_redirect('GET',[]),'plain landing retains original Brendy workspace');
foreach ([['GET',['brendy_advanced'=>'1']],['GET',['page'=>'external-plugin']],['GET',['action'=>'dismiss','_wpnonce'=>'token']],['POST',[]],['HEAD',[]],['',[]],['GET',['brendy_advanced'=>['1']]]] as [$method,$query]) {
    check(!brendy_workspace_dashboard_redirect($method,$query),'core dashboard request preserved '. $method .' '.json_encode($query));
}
echo "TOTAL $n\n";
