<?php
/** Isolated native settings contracts; no production DB. */
error_reporting(E_ALL);
define('ABSPATH',rtrim(getenv('BRENDY_ROOT'),'/').'/');
$hooks=[];$n=0;$allowed=true;$clean=true;$busy=false;$nonce=true;$fail='';$writes=[];
$opts=['thumbnail_size_w'=>'150','thumbnail_size_h'=>'150','medium_size_w'=>'300','medium_size_h'=>'300','large_size_w'=>'1024','large_size_h'=>'1024','thumbnail_crop'=>'1','uploads_use_yearmonth_folders'=>'1','timezone_string'=>'','gmt_offset'=>'5.5','date_format'=>'j. F Y.','time_format'=>'H:i','start_of_week'=>'1','home'=>'https://example.test','upload_path'=>'custom'];
class Stop extends Exception{}
function add_action($name,$callback,...$a){$GLOBALS['hooks'][$name][]=$callback;}
function current_user_can($cap,...$args){return $GLOBALS['allowed'];}
function brendy_clean_public_theme(){return $GLOBALS['clean'];}
function brendy_write_lock($resource){return !$GLOBALS['busy'];}
function brendy_fresh_option($key){}
function get_option($key,$default=false){return $GLOBALS['opts'][$key]??$default;}
function update_option($key,$value){$GLOBALS['writes'][]=$key;if($GLOBALS['fail']!==$key)$GLOBALS['opts'][$key]=$value;}
function check_admin_referer($key){if(!$GLOBALS['nonce'])throw new Stop('nonce');}
function wp_die($message,$title,$args=[]){throw new Stop((string)($args['response']??500));}
function wp_safe_redirect($url){throw new Stop($url);}
function brendy_workspace_url($page,$args=[]){return '/admin/'.$page.'?'.http_build_query($args);}
function wp_unslash($s){return stripslashes($s);}
function esc_html($s){return htmlspecialchars((string)$s,ENT_QUOTES);} function esc_attr($s){return esc_html($s);} function esc_url($s){return esc_html($s);} function admin_url($s){return '/admin/'.$s;} function wp_nonce_field($key){echo '<input name="_nonce" value="test">';} function selected($a,$b){if((string)$a===(string)$b)echo 'selected="selected"';}
function check($condition,$name){if(!$condition)throw new RuntimeException('FAIL '.$name);++$GLOBALS['n'];echo "PASS $name\n";}
require ABSPATH.'wp-content/mu-plugins/brendy-cms/native-admin.php';
function form($group){$state=brendy_extra_settings_snapshot($group);return $state+['group'=>$group,'revision'=>brendy_extra_settings_revision($group,$state)];}
function save($form,$method='POST'){global $hooks;$_POST=$form;$_SERVER['REQUEST_METHOD']=$method;try{$hooks['admin_post_brendy_extra_settings_save'][0]();return 'no redirect';}catch(Stop $e){return $e->getMessage();}}
$media=form('media');$clock=form('clock');
check(brendy_native_entry_target('options-media.php',[],true)===['settings',[]],'native media route');
check(brendy_native_entry_target('options-media.php',['brendy_advanced'=>'1'],true)===null,'explicit advanced route');
check(brendy_native_entry_target('options-media.php',[],false)===null,'compatible route');
foreach(['-1','4097','01','1e2','1.5',' 2',[],null] as $i=>$v)check(brendy_extra_settings_validate('media',array_replace($media,['thumbnail_size_w'=>$v]),brendy_extra_settings_snapshot('media'))===null,'invalid dimension '.$i);
foreach(['2','true',[]] as $i=>$v)check(brendy_extra_settings_validate('media',array_replace($media,['thumbnail_crop'=>$v]),brendy_extra_settings_snapshot('media'))===null,'invalid switch '.$i);
foreach(['<script>','x&y',"a\nb",str_repeat('x',81),[]] as $i=>$v)check(brendy_extra_settings_validate('clock',array_replace($clock,['date_format'=>$v]),brendy_extra_settings_snapshot('clock'))===null,'invalid format '.$i);
check(brendy_extra_settings_validate('clock',array_replace($clock,['timezone_string'=>'Invalid/Zone']),brendy_extra_settings_snapshot('clock'))===null,'invalid zone');
check(brendy_extra_settings_validate('clock',array_replace($clock,['start_of_week'=>'7']),brendy_extra_settings_snapshot('clock'))===null,'invalid weekday');
check(save($media,'GET')==='403'&&!$writes,'GET cannot mutate');$allowed=false;check(save($media)==='403'&&!$writes,'capability');$allowed=true;$clean=false;check(save($media)==='403'&&!$writes,'compatibility guard');$clean=true;$nonce=false;check(save($media)==='nonce'&&!$writes,'nonce');$nonce=true;$busy=true;check(save($media)==='409'&&!$writes,'lock');$busy=false;
check(save(array_replace($media,['group'=>[]]))==='400'&&!$writes,'invalid group');
check(save(array_replace($media,['revision'=>'old']))==='409'&&!$writes,'stale form');
check(save($media)==='/admin/settings?extra_saved=media'&&!$writes,'no-op');
$opts['gmt_offset']='6';check(save($clock)==='409'&&!$writes,'stale fixed offset');$opts['gmt_offset']='5.5';
$fail='thumbnail_size_w';check(save(array_replace($media,['thumbnail_size_w'=>'200','thumbnail_size_h'=>'201']))==='500'&&$writes===['thumbnail_size_w'],'write failure stops');$fail='';$writes=[];
check(save(array_replace($media,['thumbnail_size_w'=>'0','thumbnail_size_h'=>'4096','thumbnail_crop'=>'0']))==='/admin/settings?extra_saved=media'&&$opts['thumbnail_size_w']==='0'&&$opts['thumbnail_size_h']==='4096'&&$opts['thumbnail_crop']==='0','confirmed media save');
check($opts['home']==='https://example.test'&&$opts['upload_path']==='custom','URL and existing upload path untouched');
check(save($media)==='409','old form rejected after save');
check(save($clock)==='/admin/settings?extra_saved=clock'&&$opts['gmt_offset']==='5.5','preserve existing fixed offset');
check(save(array_replace($clock,['timezone_string'=>'Europe/Zagreb','date_format'=>'d.m.Y.','start_of_week'=>'0']))==='/admin/settings?extra_saved=clock'&&$opts['timezone_string']==='Europe/Zagreb'&&$opts['date_format']==='d.m.Y.'&&$opts['gmt_offset']==='5.5','named zone and format confirmed');
$opts['large_size_w']='7000';$custom=form('media');check(save($custom)==='/admin/settings?extra_saved=media'&&$opts['large_size_w']==='7000','legacy custom dimension retained');
$_GET=[];ob_start();brendy_media_settings_render();brendy_clock_settings_render();$html=ob_get_clean();check(str_contains($html,'name="thumbnail_size_w"')&&str_contains($html,'name="timezone_string"')&&str_contains($html,'name="revision"')&&str_contains($html,'Europe/Zagreb'),'native forms');
if ( getenv('BRENDY_QA_OUTPUT') ) { file_put_contents(getenv('BRENDY_QA_OUTPUT').'/native-extra-settings.html', $html); }
$clean=false;ob_start();brendy_media_settings_render();brendy_clock_settings_render();$html=ob_get_clean();check(!str_contains($html,'<form')&&str_contains($html,'brendy_advanced=1'),'compatible read-only forms');
$clean=true;$rest=form('rest');check($rest['brendy_public_rest_api']==='0','REST privacy default');
check(save($rest)==='/admin/settings?extra_saved=rest','REST default no-op');
foreach(['2','true',[],null] as $v)check(brendy_extra_settings_validate('rest',array_replace($rest,['brendy_public_rest_api'=>$v]),brendy_extra_settings_snapshot('rest'))===null,'invalid REST switch rejected');
check(save(array_replace($rest,['brendy_public_rest_api'=>'1']))==='/admin/settings?extra_saved=rest'&&$opts['brendy_public_rest_api']==='1','REST compatibility preference persisted');
check(save($rest)==='409','stale REST preference rejected');$rest=form('rest');check(save(array_replace($rest,['brendy_public_rest_api'=>'0']))==='/admin/settings?extra_saved=rest'&&$opts['brendy_public_rest_api']==='0','REST privacy preference restored');
ob_start();brendy_rest_settings_render();$html=ob_get_clean();check(str_contains($html,'name="brendy_public_rest_api"')&&str_contains($html,'name="revision"'),'native REST settings form');
$rpc=form('rpc');check($rpc['brendy_xmlrpc_enabled']==='0','XML-RPC disabled by default');check(save($rpc)==='/admin/settings?extra_saved=rpc','XML-RPC default no-op');
check(brendy_extra_settings_validate('rpc',array_replace($rpc,['brendy_xmlrpc_enabled'=>'2']),brendy_extra_settings_snapshot('rpc'))===null,'invalid XML-RPC switch rejected');
check(save(array_replace($rpc,['brendy_xmlrpc_enabled'=>'1']))==='/admin/settings?extra_saved=rpc'&&$opts['brendy_xmlrpc_enabled']==='1','XML-RPC preference persisted');check(save($rpc)==='409','stale XML-RPC preference rejected');$rpc=form('rpc');check(save(array_replace($rpc,['brendy_xmlrpc_enabled'=>'0']))==='/admin/settings?extra_saved=rpc','XML-RPC disabled again');
ob_start();brendy_rpc_settings_render();$html=ob_get_clean();check(str_contains($html,'name="brendy_xmlrpc_enabled"'),'native XML-RPC settings form');
echo "TOTAL $n\n";
