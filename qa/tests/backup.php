<?php
/** Real temporary filesystem tests; DB fixture tests validate format only, not mysqli. */
require getenv('BRENDY_ROOT').'/wp-content/mu-plugins/brendy-cms/backup-engine.php';
$n=0; function ok($c,$label){global $n;if(!$c){throw new RuntimeException('FAIL '.$label);}++$n;echo "PASS $label\n";}
function reject($f,$label){try{$f();}catch(Throwable $e){ok(true,$label);return;}ok(false,$label);}
$t=sys_get_temp_dir().'/brendy-backup-'.bin2hex(random_bytes(8));mkdir($t,0700);mkdir($t.'/web',0700);mkdir($t.'/web/site',0700);mkdir($t.'/web/site/uploads',0700);mkdir($t.'/private',0700);mkdir($t.'/web/private',0700);$root=$t.'/web/site';$web=$t.'/web';$media=$root.'/uploads';$state=$t.'/private';
function fixture($path){$fp=fopen($path,'xb');chmod($path,0600);$size=0;foreach([['format'=>1,'encoding'=>'base64-or-null','prefix'=>'cms_','connection_charset'=>'utf8mb4'],['table'=>'cms_test','schema'=>base64_encode('CREATE TABLE `cms_test` (`value` blob,`other` text) ENGINE=InnoDB'),'columns'=>['value','other']],['row'=>[base64_encode("\x00\xff\n"),null]],['end'=>'cms_test','rows'=>1]] as $row)brendy_backup_jsonline($fp,$row,$size);fclose($fp);return ['tables'=>1,'rows'=>1];}
// Isolated native panel rendering/authorization stubs; no real authentication.
function add_action(...$a){} function current_user_can($cap){return $GLOBALS['allow'];} function is_ssl(){return true;} function is_multisite(){return false;} function wp_nonce_field($a){echo '<input type="hidden" name="_wpnonce" value="test">';} function esc_html($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');} function check_admin_referer($a){if(($_POST['_wpnonce']??'')!=='test')throw new RuntimeException('nonce');}
function panel(){ob_start();try{brendy_backup_render();return ob_get_contents();}finally{ob_end_clean();}}
define('ABSPATH',$root.'/');define('BRENDY_BACKUP_DIR',$state);$_SERVER['DOCUMENT_ROOT']=$web;$_SERVER['REQUEST_METHOD']='GET';$allow=true;require getenv('BRENDY_ROOT').'/wp-content/mu-plugins/brendy-cms/updates.php';
try{
 ok(brendy_backup_private($root,$web,$state)===$state,'private root accepted');
 reject(fn()=>brendy_backup_private($root,$web,$web.'/private'),'public private path refused');
 reject(fn()=>brendy_backup_private($root,$t.'/private',$state),'unrelated document root refused');
 chmod($state,0755);reject(fn()=>brendy_backup_private($root,$web,$state),'nonprivate mode refused');chmod($state,0700);clearstatcache();
 mkdir($media.'/2026',0700);file_put_contents($media.'/2026/čć.bin',random_bytes(1100000));file_put_contents($media.'/empty','');file_put_contents($media.'/123','numeric name');
 ok(!brendy_backup_relative('../bad')&&!brendy_backup_relative('a\\b')&&!brendy_backup_relative('a//b'),'traversal and ambiguous paths refused');
 $id=brendy_backup_create($state,$media,'fixture');$dir=$state.'/'.$id;
 ok(brendy_backup_id($id)&&is_dir($dir),'snapshot published');
 $m=brendy_backup_verify($state,$id);ok(count($m['media'])===3&&$m['database']['rows']===1,'manifest media and logical DB fixture verified');
 ok(hash_file('sha256',$media.'/2026/čć.bin')===hash_file('sha256',$dir.'/media/2026/čć.bin'),'streamed binary hash identical');
 $html=panel();if(getenv('BRENDY_QA_OUTPUT'))file_put_contents(getenv('BRENDY_QA_OUTPUT').'/native-backup.html',$html);ok(str_contains($html,'Provjeri integritet kopije')&&!str_contains($html,$state),'native Croatian panel without private path');
 $allow=false;ok(panel()==='','unauthorized panel not rendered');$allow=true;
 $_SERVER['REQUEST_METHOD']='POST';$_POST=['brendy_backup_verify'=>'1','backup_id'=>$id];reject(fn()=>panel(),'panel rejects missing nonce');$_POST['_wpnonce']='test';$html=panel();ok(str_contains($html,'Integritet medija potvrđen: 3')&&!str_contains($html,$state),'panel verifies actual snapshot without revealing private path');$_POST['backup_id']='../bad';ok(str_contains(panel(),'Integritet kopije nije potvrđen'),'panel rejects invalid id');$_POST=[];$_SERVER['REQUEST_METHOD']='GET';
 ok((fileperms($dir.'/database.jsonl')&0777)===0600&&(fileperms($dir)&0777)===0700,'private permissions');
 $stage=brendy_backup_stage_media($state,$id);ok(is_dir($state.'/'.$stage)&&hash_file('sha256',$state.'/'.$stage.'/2026/čć.bin')===hash_file('sha256',$media.'/2026/čć.bin'),'verified private media stage');
 ok(is_file($state.'/'.$stage.'/empty')&&filesize($state.'/'.$stage.'/empty')===0&&file_get_contents($state.'/'.$stage.'/123')==='numeric name','empty and numeric-name files staged');
 file_put_contents($media.'/123','live edit');$stage2=brendy_backup_stage_media($state,$id);ok($stage2!==$stage&&file_get_contents($media.'/123')==='live edit'&&file_get_contents($state.'/'.$stage2.'/123')==='numeric name','no overwrite of live media or existing stage');
 reject(fn()=>brendy_backup_verify($state,'../private'),'invalid snapshot id rejected');
 $bytes=file_get_contents($dir.'/media/123');file_put_contents($dir.'/media/123','wrong');clearstatcache();reject(fn()=>brendy_backup_verify($state,$id),'tampered media refused');reject(fn()=>brendy_backup_stage_media($state,$id),'tampered snapshot cannot be staged');file_put_contents($dir.'/media/123',$bytes);clearstatcache();
 file_put_contents($dir.'/media/extra','x');reject(fn()=>brendy_backup_verify($state,$id),'unexpected media refused');unlink($dir.'/media/extra');
 symlink($media.'/123',$dir.'/media/link');reject(fn()=>brendy_backup_verify($state,$id),'snapshot symlink refused');unlink($dir.'/media/link');
 $db=file_get_contents($dir.'/database.jsonl');$manifest=file_get_contents($dir.'/manifest.json');file_put_contents($dir.'/database.jsonl','bad');clearstatcache();reject(fn()=>brendy_backup_verify($state,$id),'tampered DB refused');
 $truncated=substr($db,0,strrpos(rtrim($db,"\n"),"\n")+1);file_put_contents($dir.'/database.jsonl',$truncated);$bad=$m;$bad['database']['bytes']=strlen($truncated);$bad['database']['sha256']=hash('sha256',$truncated);file_put_contents($dir.'/manifest.json',json_encode($bad));clearstatcache();reject(fn()=>brendy_backup_verify($state,$id),'truncated logical export refused even with matching hash');
 file_put_contents($dir.'/database.jsonl',$db);file_put_contents($dir.'/manifest.json',$manifest);clearstatcache();ok(brendy_backup_verify($state,$id)['database']['rows']===1,'valid snapshot remains recoverable');
 symlink($media.'/123',$media.'/link');$before=glob($state.'/snapshot-*');reject(fn()=>brendy_backup_create($state,$media,'fixture'),'source symlink refused');ok(glob($state.'/snapshot-*')===$before,'failed capture not published');unlink($media.'/link');
 reject(fn()=>brendy_backup_create($state,$media,function($p)use($media){fixture($p);file_put_contents($media.'/123','modified during capture');return ['tables'=>1,'rows'=>1];}),'changing source refused');ok(glob($state.'/snapshot-*')===$before,'changing capture not published');
 $lock=brendy_update_lock($state);reject(fn()=>brendy_backup_verify($state,$id),'concurrent operation refused');flock($lock,LOCK_UN);fclose($lock);
 $only=brendy_backup_create($state,$media);ok(brendy_backup_verify($state,$only)['database']===null,'media-only fixture explicit, no DB success claimed');
 reject(fn()=>brendy_backup_database(null,'cms_',$state.'/fake'),'invalid database connection refused');
 ok(count(glob($state.'/.pending-*'))===2,'incomplete private captures retained for diagnosis');
 $cmd=escapeshellarg(PHP_BINARY).' '.escapeshellarg(getenv('BRENDY_ROOT').'/brendy-update.php'); // CLI path cannot use fixture root; check syntax/argument gate only.
 exec($cmd.' backup-create '.escapeshellarg($state).' '.escapeshellarg($web).' 2>/dev/null',$out,$exit);ok($exit===1,'CLI requires explicit maintenance argument');
}finally{$it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($t,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);foreach($it as $p){if($p->isLink()||!$p->isDir())unlink($p);else rmdir($p);}rmdir($t);}
echo "TOTAL $n\n";
