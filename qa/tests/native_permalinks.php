<?php
/** Isolated native permalink contract; no real database. */
error_reporting(E_ALL);
define('ABSPATH',rtrim(getenv('BRENDY_ROOT'),'/').'/');
$hooks=[];$n=0;$allowed=true;$clean=true;$busy=false;$nonce=true;$fail=false;$empty_rules=false;$writes=[];$flushes=[];$opts=['permalink_structure'=>'/%category%/%postname%/','category_base'=>'teme','tag_base'=>'oznake','home'=>'https://example.test','siteurl'=>'https://example.test','rewrite_rules'=>['old'=>'index.php']];
class Stop extends Exception{}
function add_action($name,$callback,...$a){$GLOBALS['hooks'][$name][]=$callback;}
function current_user_can($cap,...$args){return $GLOBALS['allowed'];}
function brendy_clean_public_theme(){return $GLOBALS['clean'];}
function brendy_write_lock($resource){return !$GLOBALS['busy'];}
function brendy_fresh_option($key){}
function get_option($key){return $GLOBALS['opts'][$key]??false;}
function check_admin_referer($key){if(!$GLOBALS['nonce'])throw new Stop('nonce');}
function wp_die($message,$title,$args=[]){throw new Stop((string)($args['response']??500));}
function wp_safe_redirect($url){throw new Stop($url);}
function brendy_workspace_url($page,$args=[]){return '/admin/'.$page.'?'.http_build_query($args);}
function flush_rewrite_rules($hard=true){$GLOBALS['flushes'][]=$hard;$GLOBALS['opts']['rewrite_rules']=$GLOBALS['empty_rules']?[]:['new'=>'index.php'];}
class FakeRewrite {function init(){} function set_permalink_structure($next){$GLOBALS['writes'][]=$next;if(!$GLOBALS['fail'])$GLOBALS['opts']['permalink_structure']=$next;}}
$wp_rewrite=new FakeRewrite;
function esc_html($s){return htmlspecialchars((string)$s,ENT_QUOTES);} function esc_attr($s){return esc_html($s);} function esc_url($s){return esc_html($s);} function admin_url($s){return '/admin/'.$s;} function wp_nonce_field($key){echo '<input name="_nonce" value="test">';}
function check($condition,$name){if(!$condition)throw new RuntimeException('FAIL '.$name);++$GLOBALS['n'];echo "PASS $name\n";}
require ABSPATH.'wp-content/mu-plugins/brendy-cms/native-admin.php';
function save($form,$method='POST'){global $hooks;$_POST=$form;$_SERVER['REQUEST_METHOD']=$method;try{$hooks['admin_post_brendy_permalink_save'][0]();return 'no redirect';}catch(Stop $e){return $e->getMessage();}}
$base=brendy_permalink_snapshot();
foreach(brendy_permalink_presets() as $key=>$preset)check(brendy_permalink_choice(['structure'=>$key,'confirm'=>'1'],$base)===$preset[0],'preset '.$key);
check(brendy_permalink_choice(['structure'=>'keep'],$base)===$base['permalink_structure'],'preserve arbitrary existing structure');
foreach([[],['structure'=>[]],['structure'=>'unknown'],['structure'=>'/%author%/'],['structure'=>'name'],['structure'=>'name','confirm'=>['1']],['structure'=>'name','confirm'=>'0']] as $i=>$input)check(brendy_permalink_choice($input,$base)===null,'reject invalid or unconfirmed choice '.($i+1));
check(brendy_native_entry_target('options-permalink.php',[],true)===['permalinks',[]],'native route');check(brendy_native_entry_target('options-permalink.php',['brendy_advanced'=>'1'],true)===null,'advanced bypass');check(brendy_native_entry_target('options-permalink.php',[],false)===null,'compatibility route');
$form=['structure'=>'name','confirm'=>'1','revision'=>brendy_reading_revision($base)];
check(save($form,'GET')==='403'&&!$writes,'GET cannot mutate');$allowed=false;check(save($form)==='403'&&!$writes,'capability');$allowed=true;$clean=false;check(save($form)==='403'&&!$writes,'integration guard');$clean=true;$nonce=false;check(save($form)==='nonce'&&!$writes,'nonce');$nonce=true;$busy=true;check(save($form)==='409'&&!$writes,'lock');$busy=false;
check(save(array_replace($form,['revision'=>'old']))==='409'&&!$writes,'stale form');$opts['category_base']='changed';check(save($form)==='409'&&!$writes,'changed category base');$opts['category_base']='teme';
check(save(array_replace($form,['structure'=>'keep']))==='/admin/permalinks?saved=1'&&!$writes&&!$flushes,'no-op preserves custom pattern and rules');
check(save(array_replace($form,['confirm'=>'0']))==='400'&&!$writes,'explicit confirmation');
$fail=true;check(save($form)==='500'&&$writes===['/%postname%/']&&!$flushes,'failed write does not flush');$fail=false;$writes=[];
check(save($form)==='/admin/permalinks?saved=1'&&$writes===['/%postname%/']&&$flushes===[false],'confirmed write soft flush only');
check($opts['category_base']==='teme'&&$opts['tag_base']==='oznake'&&$opts['home']===$base['home']&&$opts['siteurl']===$base['siteurl'],'unrelated URL options preserved');
$empty_rules=true;$form=['structure'=>'month','confirm'=>'1','revision'=>brendy_reading_revision(brendy_permalink_snapshot())];check(save($form)==='500','missing pretty rules not accepted');
$empty_rules=false;$form=['structure'=>'plain','confirm'=>'1','revision'=>brendy_reading_revision(brendy_permalink_snapshot())];check(save($form)==='/admin/permalinks?saved=1'&&$opts['permalink_structure']==='','plain mode saved');
$_GET=[];$opts['permalink_structure']='<script>bad</script>';ob_start();brendy_permalink_render();$html=ob_get_clean();check(str_contains($html,'&lt;script&gt;')&&!str_contains($html,'<script>'),'escape existing custom structure');check(str_contains($html,'name="revision"')&&str_contains($html,'name="confirm"')&&str_contains($html,'value="keep" selected'),'native form contract');$clean=false;ob_start();brendy_permalink_render();$html=ob_get_clean();check(!str_contains($html,'<form')&&str_contains($html,'brendy_advanced=1'),'compatible installations read only');
echo "TOTAL $n\n";
