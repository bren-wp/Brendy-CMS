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
check(str_contains($upgrade,"\$first_post = '<p>Dobro došli!")&&str_contains($upgrade,'brendy_install_permalink_verified('),'new single site content and URL probe integrated');
check(str_contains($upgrade,"brendy_install_notification( \$blog_url, \$name, site_url( 'login', 'login' ) )"),'installer notification excludes password argument');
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
check(str_contains($installer,'brendy_with_install_core_request('),'installer uses scoped canonical request');
echo "TOTAL $n\n";
