<?php
/** Isolated settings validation, routing and handler tests; no DB. */
error_reporting(E_ALL);
define('ABSPATH',rtrim(getenv('BRENDY_ROOT'),'/').'/');
$hooks=[];$n=0;$opts=[];$posts=[];$calls=[];$allowed=true;$multi=false;$busy=false;$nonce=true;$fail='';$clean=true;$edit=true;$inline=false;$supported=true;
class WP_Post {function __construct(public $ID, public $post_type='page', public $post_status='publish', public $post_password='', public $post_title='Naslov') {}}
class Stop extends Exception{}
function add_action($name,$callback,...$a){$GLOBALS['hooks'][$name][]=$callback;}
function current_user_can($cap,...$a){return $cap==='edit_post' ? $GLOBALS['edit'] : $GLOBALS['allowed'];}
function is_multisite(){return $GLOBALS['multi'];} function is_network_admin(){return false;} function is_user_admin(){return false;} function wp_doing_ajax(){return false;}
function brendy_clean_public_theme(){return $GLOBALS['clean'];} function brendy_inline_allowed($p){return $GLOBALS['inline'];} function brendy_studio_supported($p){return $GLOBALS['supported'];}
function brendy_inline_url($p){return '/inline/'.$p->ID;} function get_edit_post_link($id,$ctx){return '/admin/post.php?post='.$id.'&action=edit';} function add_query_arg($k,$v,$u){return $u.'&'.$k.'='.$v;}
function get_option($k){return $GLOBALS['opts'][$k]??false;} function get_post($id){return $GLOBALS['posts'][$id]??null;}
function update_option($k,$v){$GLOBALS['calls'][]=$k;if($GLOBALS['fail']!==$k)$GLOBALS['opts'][$k]=$v;}
function brendy_fresh_option($key){} function brendy_write_lock($resource){return !$GLOBALS['busy'];}
function check_admin_referer($key){if(!$GLOBALS['nonce'])throw new Stop('nonce');}
function wp_die($message,$title,$args=[]){throw new Stop((string)($args['response']??500));}
function wp_safe_redirect($url){throw new Stop($url);} function brendy_workspace_url($page,$args=[]){return '/admin/'.$page.'?'.http_build_query($args);}
function check($condition,$name){if(!$condition)throw new RuntimeException('FAIL '.$name);++$GLOBALS['n'];echo "PASS $name\n";}
require ABSPATH.'wp-content/mu-plugins/brendy-cms/native-admin.php';
$posts=[1=>new WP_Post(1),2=>new WP_Post(2),3=>new WP_Post(3,'page','draft'),4=>new WP_Post(4,'page','publish','secret'),5=>new WP_Post(5,'post'),6=>new WP_Post(6,'attachment','inherit')];
$base=['show_on_front'=>'posts','page_on_front'=>1,'page_for_posts'=>2];$opts=$base+['blogname'=>'Keep'];
foreach([[['mode'=>'posts'], $base],[['mode'=>'page','front'=>'2','posts'=>'1'],['show_on_front'=>'page','page_on_front'=>2,'page_for_posts'=>1]],[['mode'=>'page','front'=>'1','posts'=>'0'],['show_on_front'=>'page','page_on_front'=>1,'page_for_posts'=>0]],[['mode'=>'page','front'=>'1','posts'=>'1'],null],[['mode'=>'page','front'=>'3','posts'=>'0'],null],[['mode'=>'page','front'=>'4','posts'=>'0'],null],[['mode'=>'page','front'=>'5','posts'=>'0'],null],[['mode'=>'page','front'=>'0','posts'=>'0'],null],[['mode'=>'page','front'=>['1'],'posts'=>'0'],null],[['mode'=>'page','front'=>'01','posts'=>'0'],null],[['mode'=>'page','front'=>'1','posts'=>'99'],null],[['mode'=>['page']],null],[['mode'=>'bad'],null]] as $i=>[$input,$expected])check(brendy_reading_validate($input,$base)===$expected,'reading validation '.($i+1));
foreach([[['post'=>'1','action'=>'edit'],1],[['action'=>'edit','post'=>'1'],1],[['post'=>['1'],'action'=>'edit'],0],[['post'=>'01','action'=>'edit'],0],[['post'=>'1','action'=>'trash'],0],[['post'=>'1','action'=>'edit','brendy_advanced'=>'1'],0],[['post'=>'-1','action'=>'edit'],0],[['post'=>'99999999999999999999','action'=>'edit'],0]] as $i=>[$input,$expected])check(brendy_native_edit_id($input)===$expected,'edit route validation '.($i+1));
check(brendy_native_entry_target('options-reading.php',[],true)===['reading',[]],'native reading entry');check(brendy_native_entry_target('options-reading.php',['brendy_advanced'=>'1'],true)===null,'advanced reading bypass');check(brendy_native_entry_target('options-reading.php',[],false)===null,'other integrations unchanged');
function route($query){global $hooks,$pagenow;$_GET=$query;$_SERVER['REQUEST_METHOD']='GET';$pagenow='post.php';try{$hooks['admin_init'][0]();return null;}catch(Stop $e){return $e->getMessage();}}
check(route(['post'=>'1','action'=>'edit'])==='/admin/studio?id=1','supported post redirected');$inline=true;check(route(['post'=>'1','action'=>'edit'])==='/inline/1','inline page redirected');$inline=false;
check(route(['post'=>'6','action'=>'edit'])==='/admin/media?id=6','attachment redirected');$supported=false;check(route(['post'=>'1','action'=>'edit'])===null,'complex content preserved');$supported=true;$edit=false;check(route(['post'=>'1','action'=>'edit'])===null,'unauthorized edit not redirected');$edit=true;$clean=false;check(route(['post'=>'1','action'=>'edit'])===null,'plugin compatibility preserved');$clean=true;check(route(['post'=>'1','action'=>'edit','brendy_advanced'=>'1'])===null,'advanced edit does not loop');
function save($form,$method='POST'){global $hooks;$_POST=$form;$_SERVER['REQUEST_METHOD']=$method;try{$hooks['admin_post_brendy_reading_save'][0]();return 'no redirect';}catch(Stop $e){return $e->getMessage();}}
$form=['mode'=>'page','front'=>'2','posts'=>'1','revision'=>brendy_reading_revision($base)];
check(save($form,'GET')==='403'&&!$calls,'GET cannot mutate');$allowed=false;check(save($form)==='403'&&!$calls,'capability enforced');$allowed=true;$nonce=false;check(save($form)==='nonce'&&!$calls,'nonce enforced');$nonce=true;$busy=true;check(save($form)==='409'&&!$calls,'write lock enforced');$busy=false;$multi=true;check(save($form)==='403'&&!$calls,'multisite not changed');$multi=false;
check(save(array_replace($form,['revision'=>'wrong']))==='409'&&!$calls,'stale revision refused');check(save(array_replace($form,['front'=>'3']))==='400'&&!$calls,'draft not accepted');
$fail='page_on_front';check(save($form)==='500'&&$calls===['page_on_front']&&$opts['show_on_front']==='posts','unconfirmed write stops further writes');$fail='';$calls=[];
check(save($form)==='/admin/reading?saved=1'&&$calls===['page_on_front','page_for_posts','show_on_front']&&$opts['blogname']==='Keep','confirmed write preserves unrelated options');
$calls=[];$state=brendy_reading_snapshot();check(save(['mode'=>'posts','revision'=>brendy_reading_revision($state)])==='/admin/reading?saved=1'&&$calls===['show_on_front']&&$opts['page_on_front']===2&&$opts['page_for_posts']===1,'posts mode preserves page selections');
function get_posts($args){return array_values($GLOBALS['posts']);} function esc_html($s){return htmlspecialchars((string)$s,ENT_QUOTES);} function esc_attr($s){return esc_html($s);} function esc_url($s){return esc_html($s);} function admin_url($s){return '/admin/'.$s;} function selected($a,$b){if((string)$a===(string)$b)echo 'selected="selected"';} function wp_nonce_field($key){echo '<input type="hidden" name="_nonce" value="test">';}
$posts[1]->post_title='<script>alert(1)</script>';$_GET=[];ob_start();brendy_reading_render();$html=ob_get_clean();check(str_contains($html,'brendy_reading_save')&&str_contains($html,'name="revision"'),'native settings form has revision');check(str_contains($html,'&lt;script&gt;')&&!str_contains($html,'<script>'),'page title escaped');check(!str_contains($html,'value="3"')&&!str_contains($html,'value="4"')&&!str_contains($html,'value="5"'),'draft protected and non-page choices omitted');check(str_contains($html,'brendy_advanced=1'),'explicit compatibility link');
echo "TOTAL $n\n";
