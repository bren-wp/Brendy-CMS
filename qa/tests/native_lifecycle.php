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
require ABSPATH.'wp-content/mu-plugins/brendy-cms/packages.php';
require ABSPATH.'wp-content/mu-plugins/brendy-cms/media.php';
function wp_unslash($s){return stripslashes($s);} function wp_kses_post($s){return strip_tags($s,'<b><em>');}
function esc_html($s){return htmlspecialchars((string)$s,ENT_QUOTES);} function esc_attr($s){return esc_html($s);} function esc_url($s){return esc_html($s);} function admin_url($s){return '/admin/'.$s;} function selected($a,$b){if((string)$a===(string)$b)echo 'selected="selected"';} function wp_nonce_field($key){echo '<input type="hidden" name="_nonce" value="test">';}
$opts=['posts_per_page'=>'10','posts_per_rss'=>'10','rss_use_excerpt'=>'0','blog_public'=>'1','blogname'=>'Keep'];
$valid=['posts_per_page'=>'20','posts_per_rss'=>'5','rss_use_excerpt'=>'1','blog_public'=>'0'];
check(brendy_display_validate($valid)===['posts_per_page'=>20,'posts_per_rss'=>5,'rss_use_excerpt'=>1,'blog_public'=>0],'display validation');
foreach ([['posts_per_page'=>'0'],['posts_per_page'=>'101'],['posts_per_rss'=>'-1'],['posts_per_page'=>'01'],['posts_per_page'=>['10']],['rss_use_excerpt'=>'2'],['blog_public'=>'true'],['blog_public'=>false],['posts_per_rss'=>'1e2'],['posts_per_page'=>'10 ']] as $i=>$bad) check(brendy_display_validate(array_replace($valid,$bad))===null,'display invalid '.($i+1));
function save_display($form,$method='POST'){global $hooks;$_POST=$form;$_SERVER['REQUEST_METHOD']=$method;try{$hooks['admin_post_brendy_display_save'][0]();return 'no redirect';}catch(Stop $e){return $e->getMessage();}}
$form=$valid+['revision'=>brendy_reading_revision(brendy_display_snapshot())];
check(save_display($form,'GET')==='403'&&!$calls,'GET refused');$allowed=false;check(save_display($form)==='403'&&!$calls,'capability');$allowed=true;$multi=true;check(save_display($form)==='403'&&!$calls,'multisite');$multi=false;$nonce=false;check(save_display($form)==='nonce'&&!$calls,'nonce');$nonce=true;$busy=true;check(save_display($form)==='409'&&!$calls,'lock');$busy=false;
check(save_display(array_replace($form,['revision'=>'old']))==='409'&&!$calls,'stale form');check(save_display(array_replace($form,['blog_public'=>'2']))==='400'&&!$calls,'invalid form');
$fail='posts_per_page';check(save_display($form)==='500'&&$calls===['posts_per_page'],'failed write stops');$fail='';$calls=[];
check(save_display($form)==='/admin/reading?display_saved=1'&&$opts['blogname']==='Keep'&&brendy_display_snapshot()===brendy_display_validate($valid),'confirmed save');
check(save_display($form)==='409','old form after save rejected');
$_GET=[];ob_start();brendy_display_render();$html=ob_get_clean();check(str_contains($html,'name="posts_per_page"')&&str_contains($html,'name="revision"')&&str_contains($html,'nije zaštita privatnosti'),'native display form');
$r=brendy_package_revision('plugins','p/p.php','1.0',false);
check(brendy_package_action_allowed('plugins','activate','p/p.php','1.0',false,$r),'valid activate');
check(!brendy_package_action_allowed('plugins','activate','p/p.php','1.1',false,$r),'changed version');
check(!brendy_package_action_allowed('plugins','activate','p/p.php','1.0',true,$r),'changed activity');
check(!brendy_package_action_allowed('plugins','activate','p/q.php','1.0',false,$r),'different package');
check(!brendy_package_action_allowed('plugins','deactivate','p/p.php','1.0',false,$r),'inactive deactivate');
check(!brendy_package_action_allowed('plugins','activate','p/p.php','1.0',false,[]),'array revision');
$r=brendy_package_revision('plugins','p/p.php','1.0',true);check(brendy_package_action_allowed('plugins','deactivate','p/p.php','1.0',true,$r),'valid deactivate');
$r=brendy_package_revision('themes','t','1',true);check(!brendy_package_action_allowed('themes','deactivate','t','1',true,$r),'theme deactivate refused');
check(!brendy_zip_entry_safe('package//')&&!brendy_zip_entry_safe('package//file.php'),'double slash rejected');
check(brendy_package_candidate_target('plugins','example/main.php')===['root'=>'example','header'=>'example/main.php'],'exact plugin identity');
check(brendy_package_candidate_target('themes','example')===['root'=>'example','header'=>'example/style.css'],'exact theme identity');
foreach (['brendy-contact/brendy-contact.php','../main.php','single.php','example/../main.php','example/sub/main.php'] as $bad) check(brendy_package_candidate_target('plugins',$bad)===null,'unsupported plugin target '.$bad);
check(brendy_package_candidate_target('themes','brendy-starter')===null,'distribution theme excluded');
function is_php_version_compatible($v){return $v===''||version_compare(PHP_VERSION,$v,'>=');}
function is_wp_version_compatible($v){return $v===''||version_compare('7.1',$v,'>=');}
function candidate_zip($entries){$path=tempnam(sys_get_temp_dir(),'brendy-candidate-');$zip=new ZipArchive();if(true!==$zip->open($path,ZipArchive::OVERWRITE))throw new RuntimeException('fixture ZIP');foreach($entries as $name=>$content)$zip->addFromString($name,$content);$zip->close();return $path;}
// Real ZIP objects: a portable archive must not rely on platform-specific names or entry types.
foreach (['package/a<b.txt','package/a>b.txt','package/a"b.txt','package/a|b.txt','package/a?b.txt','package/a*b.txt'] as $name) {
    check(!brendy_zip_entry_safe($name),'nonportable ZIP path rejected');
    $archive=candidate_zip(['package/main.php'=>'<?php // fixture',$name=>'text']);
    try {$refused=false;try {brendy_zip_check($archive);}catch(RuntimeException $e){$refused=true;}check($refused,'nonportable ZIP archive rejected');}finally{unlink($archive);}
}
foreach ([['package/file.txt',0040755],['package/folder/',0100644],['package/link',0120777]] as [$name,$mode]) {
    $archive=candidate_zip(['package/main.php'=>'<?php // fixture',$name=>'']);
    try {
        $zip=new ZipArchive();check($zip->open($archive)===true,'fixture ZIP opened');
        check($zip->setExternalAttributesName($name,ZipArchive::OPSYS_UNIX,$mode << 16),'fixture type assigned');
        $zip->close();
        $refused=false;try {brendy_zip_check($archive);}catch(RuntimeException $e){$refused=true;}check($refused,'inconsistent or special ZIP entry refused');
    } finally {unlink($archive);}
}
$archive=candidate_zip(['package/main.php'=>'<?php // fixture','package/folder/'=>'unexpected bytes']);
try {$refused=false;try{brendy_zip_check($archive);}catch(RuntimeException $e){$refused=true;}check($refused,'ZIP directory payload refused');}finally{unlink($archive);}
// A valid directory must carry directory metadata, unlike the malformed fixtures above.
$archive=candidate_zip(['package/main.php'=>'<?php // fixture','package/članak.txt'=>'tekst']);
try {
    $zip=new ZipArchive();check($zip->open($archive)===true,'portable fixture ZIP opened');
    check($zip->addEmptyDir('package/folder'),'valid empty directory added');
    check($zip->setExternalAttributesName('package/folder/',ZipArchive::OPSYS_UNIX,0040755 << 16),'valid directory type assigned');
    check($zip->close(),'portable fixture ZIP closed');
    brendy_zip_check($archive);check(true,'portable Unicode filename and empty directory accepted');
}finally{unlink($archive);}
function inspect_candidate($entries,$kind,$key,$version,$template=''){$path=candidate_zip($entries);try{return brendy_package_candidate_inspect($path,$kind,$key,$version,$template);}finally{unlink($path);}}
$header="<?php\n/* Plugin Name: Test\nVersion: 2.0.0\n*/";
$valid=['example/main.php'=>$header,'example/readme.txt'=>'hello'];
$report=inspect_candidate($valid,'plugins','example/main.php','1.0');
check($report['version']==='2.0.0'&&$report['entries']===2&&preg_match('/^[a-f0-9]{64}$/D',$report['sha256']),'read-only candidate inspection');
foreach ([
 [array_replace($valid,['foreign/main.php'=>$header]),'plugins','example/main.php','1.0',''],
 [['example/other.php'=>$header],'plugins','example/main.php','1.0',''],
 [$valid,'plugins','example/main.php','2.0.0',''],
 [$valid,'plugins','example/main.php','3.0.0',''],
 [['example/main.php'=>str_replace('Version:','Requires PHP: 999.0'."\n".'Version:',$header)],'plugins','example/main.php','1.0',''],
 [['example/style.css'=>"/* Theme Name: Test\nVersion: 2.0\n*/"],'themes','example','1.0',''],
 [['example/style.css'=>"/* Theme Name: Test\nVersion: 2.0\nTemplate: other\n*/"],'themes','example','1.0','parent']
] as $i=>$args){$refused=false;try{inspect_candidate(...$args);}catch(RuntimeException $e){$refused=true;}check($refused,'invalid update candidate '.($i+1));}
$report=inspect_candidate(['example/style.css'=>"/* Theme Name: Test\nVersion: 2.0\n*/",'example/templates/index.html'=>'test'],'themes','example','1.0');
check($report['version']==='2.0','block theme candidate accepted');
$sandbox=sys_get_temp_dir().'/brendy-journal-'.bin2hex(random_bytes(8));
mkdir($sandbox,0700);mkdir($sandbox.'/site',0700);mkdir($sandbox.'/state',0700);
$site=$sandbox.'/site';$state=$sandbox.'/state';$archive=candidate_zip($valid);
function journal_rejects($callback,$label){$rejected=false;try{$callback();}catch(Throwable $e){$rejected=true;}check($rejected,$label);}
try {
 check(brendy_package_journal_status($site,$state,$site)===null,'empty private package state');
 journal_rejects(fn()=>brendy_package_journal_state($site,$site,$site),'public state refused');
 check(!file_exists($site.'/example'),'no installed package writes before preparation');
 $record=brendy_package_journal_prepare($site,$state,$site,$archive,'plugins','example/main.php','1.0');
 check($record['phase']==='prepared'&&$record['from']==='1.0'&&$record['to']==='2.0.0','prepared journal identifies version transition');
 check(brendy_package_journal_status($site,$state,$site)===$record,'journal and ZIP read back across independent locks');
 check(hash_file('sha256',$state.'/package-candidate.zip')===hash_file('sha256',$archive),'staged ZIP exact digest');
 check(!file_exists($site.'/example'),'preparation never changes installed files');
 journal_rejects(fn()=>brendy_package_journal_prepare($site,$state,$site,$archive,'plugins','example/main.php','1.0'),'existing preparation not overwritten');
 $lock=brendy_package_journal_lock($state);
 try { journal_rejects(fn()=>brendy_package_journal_status($site,$state,$site),'concurrent package operation refused'); } finally { flock($lock,LOCK_UN);fclose($lock); }
 journal_rejects(fn()=>brendy_package_journal_validate($site,array_replace($record,['phase'=>'committed'])),'unimplemented phase refused');
 journal_rejects(fn()=>brendy_package_journal_validate($site,array_replace($record,['installation'=>str_repeat('0',64)])),'foreign installation refused');
 $journal_bytes=file_get_contents($state.'/package-pending.json');
 file_put_contents($state.'/package-candidate.zip','changed');
 journal_rejects(fn()=>brendy_package_journal_status($site,$state,$site),'corrupted candidate refused');
 check(file_get_contents($state.'/package-pending.json')===$journal_bytes,'corrupt preparation retained for recovery');
 unlink($state.'/package-pending.json');
 journal_rejects(fn()=>brendy_package_journal_prepare($site,$state,$site,$archive,'plugins','example/main.php','1.0'),'orphan ZIP blocks new preparation');
 check(file_get_contents($state.'/package-candidate.zip')==='changed','orphan not overwritten or removed');
} finally { unlink($archive);foreach(glob($state.'/*') as $file)unlink($file);rmdir($state);rmdir($site);rmdir($sandbox); }
$post=(object)['post_excerpt'=>'<custom>existing</custom>','post_content'=>'<b>Keep</b>'];
check(brendy_media_metadata_fields([],$post)===['post_excerpt'=>$post->post_excerpt,'post_content'=>$post->post_content],'legacy metadata retained');
check(brendy_media_metadata_fields(['caption'=>$post->post_excerpt,'description'=>$post->post_content],$post)===['post_excerpt'=>$post->post_excerpt,'post_content'=>$post->post_content],'unchanged rich metadata retained');
check(brendy_media_metadata_fields(['caption'=>'<script></script><b>New</b>','description'=>'New description'],$post)===['post_excerpt'=>'<b>New</b>','post_content'=>'New description'],'changed metadata sanitized');
check(brendy_media_metadata_fields(['caption'=>[]],$post)===null,'invalid metadata type');check(brendy_media_metadata_fields(['description'=>str_repeat('x',40001)],$post)===null,'oversize description rejected');check(brendy_media_metadata_fields(['caption'=>''],$post)['post_excerpt']==='','explicit caption clear');
$post->post_content="line 1\nline 2";check(brendy_media_metadata_fields(['description'=>"line 1\r\nline 2"],$post)['post_content']===$post->post_content,'browser newline normalization preserves original');
echo "TOTAL $n\n";
