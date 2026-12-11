<?php
error_reporting(E_ALL);
define('ABSPATH',rtrim(getenv('BRENDY_ROOT'),'/').'/');
require ABSPATH.'wp-content/mu-plugins/brendy-cms/brendy-install.php';
$n=0;function check($b,$s){global $n;if(!$b)throw new RuntimeException('FAIL '.$s);echo "PASS $s\n";++$n;}
$a=brendy_install_secrets();$b=brendy_install_secrets();
check(count($a)===8 && count(array_unique($a))===8,'eight independent installation keys');
check(count(array_filter($a,fn($key)=>preg_match('/^[a-f0-9]{64}$/D',$key)))===8,'all keys use safe 256-bit hex encoding');
check(count(array_intersect($a,$b))===0,'new installation secrets differ');
$note=brendy_install_notification('https://example.test/','administrator','https://example.test/login');
check(str_contains($note['message'],'Powered by Brendigo')&&str_contains($note['message'],'https://brendigo.com/')&&str_contains($note['subject'],'Brendy:CMS'),'installation notification branded');
check(!preg_match('/wordpress/i',implode(' ',$note))&&str_contains($note['message'],'https://example.test/login'),'notification uses neutral login route');
check(brendy_install_permalink_verified(200,'<h1 id="entry-title">Dobro došli</h1>','Dobro došli'),'real starter post marker accepted');
check(!brendy_install_permalink_verified(500,'<h1 id="entry-title">Dobro došli</h1>','Dobro došli'),'HTTP 500 rejected');
check(!brendy_install_permalink_verified(200,'<h1 id="entry-title">Početna</h1>','Dobro došli'),'unrelated homepage rejected');
check(!brendy_install_permalink_verified(302,'<h1 id="entry-title">Dobro došli</h1>','Dobro došli'),'redirect rejected');
$dir=sys_get_temp_dir().'/brendy-install-'.bin2hex(random_bytes(8));mkdir($dir,0700);$path=$dir.'/config.php';
try {
 check(brendy_install_write_config($path,['<?php ',"/* QA */\n"]),'new configuration written');
 check(file_get_contents($path)==="<?php /* QA */\n",'configuration exact bytes');
 check((fileperms($path)&0777)===0600,'configuration private at creation');
 check(!brendy_install_write_config($path,['replacement'])&&file_get_contents($path)==="<?php /* QA */\n",'existing configuration cannot be overwritten');
 check(!brendy_install_write_config($dir.'/empty.php',[])&&!file_exists($dir.'/empty.php'),'empty failed configuration cleaned up');
 symlink($path,$dir.'/link.php');
 check(!brendy_install_write_config($dir.'/link.php',['replacement'])&&file_get_contents($path)==="<?php /* QA */\n",'symlink target preserved');
} finally {foreach(glob($dir.'/*') as $f)unlink($f);rmdir($dir);}
$setup=file_get_contents(ABSPATH.'wp-admin/setup-config.php');$upgrade=file_get_contents(ABSPATH.'wp-admin/includes/upgrade.php');
check(str_contains($setup,'brendy_install_secrets()')&&!str_contains($setup,'https://api.wordpress.org/secret-key/'),'setup uses local-only secrets');
check(str_contains($setup,'brendy_install_write_config( $path_to_wp_config, $config_file )')&&!str_contains($setup,"fopen( \$path_to_wp_config, 'w' )"),'setup exclusive writer integrated');
$install_helper=file_get_contents(ABSPATH.'wp-content/mu-plugins/brendy-cms/brendy-install.php');
$loader=file_get_contents(ABSPATH.'wp-content/mu-plugins/brendy-cms.php');
check(str_contains($install_helper,"'post_title' => 'Dobro došli'")&&str_contains($install_helper,'brendy_install_permalink_verified(')&&str_contains($install_helper,"add_action( 'wp_install', 'brendy_install_starter_defaults'"),'starter content and URL probe integrated through installation hook');
check(str_contains($loader,"add_filter( 'wp_installed_email', 'brendy_installed_email', PHP_INT_MAX, 4 )")&&str_contains($upgrade,"apply_filters( 'wp_installed_email'"),'standard installation notification filter integrated without password argument');
function wp_login_url(){return 'https://example.test/login';}
$filtered=brendy_installed_email(['to'=>'qa@example.invalid','subject'=>'old','message'=>'generated-secret','headers'=>['X-QA: 1']],(object)['user_login'=>'administrator'],'Site','https://example.test/');
check(!str_contains($filtered['message'],'generated-secret')&&str_contains($filtered['message'],'https://example.test/login')&&$filtered['to']==='qa@example.invalid'&&$filtered['headers']===['X-QA: 1'],'installation mail replaces password-bearing body and preserves transport fields');
$seed=(object)['ID'=>1,'post_type'=>'post','post_author'=>7,'guid'=>'https://example.test/?p=1','post_title'=>'Hello world!','post_name'=>'hello-world'];
check(brendy_install_seed_matches($seed,1,'post',7,'https://example.test/?p=1','Hello world!','hello-world'),'exact seed identity accepted');
check(!brendy_install_seed_matches($seed,1,'post',8,'https://example.test/?p=1','Hello world!','hello-world'),'different author rejected');
$seed->post_title='User content';check(!brendy_install_seed_matches($seed,1,'post',7,'https://example.test/?p=1','Hello world!','hello-world'),'changed title rejected');
$probe=new class {public $posts='qa_posts',$last_error='',$table=null;function prepare($s,$v){return $s;}function esc_like($s){return $s;}function get_var($s){return $this->table;}};
check(brendy_install_new_posts_table($probe),'missing posts table eligible');
$probe->table='qa_posts';check(!brendy_install_new_posts_table($probe),'existing posts table protected');
$probe->table=null;$probe->last_error='probe failed';check(!brendy_install_new_posts_table($probe),'failed table probe is not eligible');
function wp_unslash($s){return stripslashes($s);}
$fields=['dbname'=>'test','uname'=>'user','pwd'=>'  exact password  ','dbhost'=>'localhost','prefix'=>'brendy_'];
$required=array_keys($fields);
check(brendy_install_fields_valid('POST',$fields,$required,['language']),'valid database form accepted');
check(!brendy_install_fields_valid('GET',$fields,$required),'GET cannot submit database credentials');
$bad=$fields;$bad['pwd']=['not a string'];check(!brendy_install_fields_valid('POST',$bad,$required),'array password rejected');
$bad=$fields;unset($bad['dbhost']);check(!brendy_install_fields_valid('POST',$bad,$required),'missing required field rejected');
$bad=$fields;$bad['language']=['hr'];check(!brendy_install_fields_valid('POST',$bad,$required,['language']),'invalid optional language rejected');
$bad=$fields;$bad['pwd']='';check(brendy_install_fields_valid('POST',$bad,$required),'empty database password retained as valid input shape');
check(brendy_install_database_password(addslashes("  a'b\\c  "))==="  a'b\\c  ",'database password exact spaces and escaped characters preserved');
$installer=file_get_contents(ABSPATH.'wp-admin/install.php');
check(str_contains($installer,'brendy_install_fields_valid(')&&str_contains($setup,'brendy_install_fields_valid('),'validation integrated in both controllers');
check(str_contains($setup,"brendy_install_database_password( \$_POST['pwd'] )")&&!str_contains($setup,"trim( wp_unslash( \$_POST['pwd'] ) )"),'setup no longer trims DB password');
check(!str_contains($installer,'data-pw=')&&str_contains($installer,'name="admin_password" id="pass1"')&&!str_contains($installer,"stripslashes( \$_POST['admin_password'] )"),'failed form does not reflect submitted password');
check(str_contains($setup,'Postojeće datoteke i podatke nemojte brisati.')&&!str_contains($setup,'please delete it first'),'configuration warning preserves existing data');
check(str_contains($installer,'Referrer-Policy: no-referrer')&&str_contains($setup,'Referrer-Policy: no-referrer'),'installer referrer protection');
check(brendy_install_core_request('/admin/install.php?step=2',ABSPATH.'wp-admin/install.php')==='/wp-admin/install.php?step=2','root installer alias canonicalized');
check(brendy_install_core_request('/admin/site/admin/install.php?step=2',ABSPATH.'wp-admin/install.php')==='/admin/site/wp-admin/install.php?step=2','nested installation path preserved');
check(brendy_install_core_request('/admin/install.php',ABSPATH.'index.php')==='/admin/install.php','unrelated script untouched');
check(brendy_install_core_request('/wp-admin/install.php',ABSPATH.'wp-admin/install.php')==='/wp-admin/install.php','canonical path untouched');
$_SERVER['REQUEST_URI']='/site/admin/install.php?step=2';$_SERVER['SCRIPT_FILENAME']=ABSPATH.'wp-admin/install.php';
check(brendy_with_install_core_request(fn()=>$_SERVER['REQUEST_URI'])==='/site/wp-admin/install.php?step=2'&&$_SERVER['REQUEST_URI']==='/site/admin/install.php?step=2','request context restored after install');
try { brendy_with_install_core_request(fn()=>throw new RuntimeException('fixture')); } catch (RuntimeException $e) { check($e->getMessage()==='fixture'&&$_SERVER['REQUEST_URI']==='/site/admin/install.php?step=2','request context restored on failure'); }
check(str_contains($installer,'brendy_with_install_core_request(')&&str_contains($installer,'brendy_install_with_defaults('),'installer uses scoped canonical request and fresh-site defaults');
echo "TOTAL $n\n";
