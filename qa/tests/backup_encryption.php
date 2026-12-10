<?php
/** Real filesystem and Sodium integration, no database or external services. */
require getenv('BRENDY_ROOT').'/wp-content/mu-plugins/brendy-cms/backup-encryption.php';
$n=0; function ok($c,$label){global $n;if(!$c){throw new RuntimeException('FAIL '.$label);}++$n;echo "PASS $label\n";}
function reject($f,$label){try{$f();}catch(Throwable $e){ok(true,$label);return;}ok(false,$label);}
$t=sys_get_temp_dir().'/brendy-seal-'.bin2hex(random_bytes(8));mkdir($t,0700);foreach(['web','private','media'] as $d)mkdir($t.'/'.$d,0700);$state=$t.'/private';$media=$t.'/media';$key=random_bytes(32);$wrong=random_bytes(32);
try {
 $kp=$t.'/key';file_put_contents($kp,$key);chmod($kp,0600);ok(brendy_seal_key($kp,$t.'/web',$state)===$key,'private raw key read');
 chmod($kp,0644);clearstatcache();reject(fn()=>brendy_seal_key($kp,$t.'/web',$state),'public key permissions rejected');chmod($kp,0600);clearstatcache();
 symlink($kp,$t.'/link');reject(fn()=>brendy_seal_key($t.'/link',$t.'/web',$state),'symlink key rejected');
 file_put_contents($t.'/web/key',$key);chmod($t.'/web/key',0600);reject(fn()=>brendy_seal_key($t.'/web/key',$t.'/web',$state),'webroot key rejected');
 file_put_contents($state.'/key',$key);chmod($state.'/key',0600);reject(fn()=>brendy_seal_key($state.'/key',$t.'/web',$state),'co-located key rejected');
 file_put_contents($t.'/short','bad');chmod($t.'/short',0600);reject(fn()=>brendy_seal_key($t.'/short',$t.'/web',$state),'wrong key size rejected');
 link($kp,$t.'/hard');reject(fn()=>brendy_seal_key($kp,$t.'/web',$state),'hardlinked key rejected');unlink($t.'/hard');
 mkdir($media.'/2026');$data=random_bytes(2*1048576+123);file_put_contents($media.'/2026/čć.bin',$data);file_put_contents($media.'/123','private-media-marker-87');touch($media.'/empty');
 $id=brendy_backup_create($state,$media,function($p){$f=fopen($p,'xb');chmod($p,0600);$s=0;foreach([['format'=>1,'encoding'=>'base64-or-null','prefix'=>'cms_','connection_charset'=>'utf8mb4'],['table'=>'cms_test','schema'=>base64_encode('CREATE TABLE cms_test (v BLOB) ENGINE=InnoDB'),'columns'=>['v']],['row'=>[base64_encode("\x00\xff")]],['end'=>'cms_test','rows'=>1]] as $r)brendy_backup_jsonline($f,$r,$s);fclose($f);return ['tables'=>1,'rows'=>1];});
 $name=brendy_backup_seal($state,$id,$key);$path=$state.'/'.$name;$cipher=file_get_contents($path);
 ok(is_file($path)&&(fileperms($path)&0777)===0600,'sealed file private');ok(!str_contains($cipher,'private-media-marker-87')&&!str_contains($cipher,'database.jsonl'),'payload and manifest not plaintext');
 ok(is_dir($state.'/'.$id),'original snapshot retained');ok(brendy_backup_sealed_action($state,$id,$key)['database']['rows']===1,'authenticated encrypted verification');
 reject(fn()=>brendy_backup_seal($state,$id,$key),'no overwrite existing sealed backup');reject(fn()=>brendy_backup_sealed_action($state,$id,$wrong),'wrong key rejected');
 $before=glob($state.'/unsealed-*');reject(fn()=>brendy_backup_sealed_action($state,$id,$wrong,true),'wrong key cannot stage');ok(glob($state.'/unsealed-*')===$before&&glob($state.'/.pending-unsealed-*')===[],'failed staging unpublished and cleaned');
 file_put_contents($media.'/123','live edit');$stage=brendy_backup_sealed_action($state,$id,$key,true);$out=$state.'/'.$stage;
 ok(file_get_contents($out.'/media/2026/čć.bin')===$data,'multi-block binary exact round trip');ok(file_get_contents($out.'/media/123')==='private-media-marker-87'&&file_get_contents($media.'/123')==='live edit','active media unchanged');ok(filesize($out.'/media/empty')===0,'empty file restored');ok(brendy_backup_verify_dir($out,$id)['database']['rows']===1,'database fixture staged and validated');
 $stage2=brendy_backup_sealed_action($state,$id,$key,true);ok($stage2!==$stage,'second stage does not overwrite');
 foreach(['tampered'=>substr_replace($cipher,chr(ord($cipher[100])^1),100,1),'truncated'=>substr($cipher,0,-1),'appended'=>$cipher.'x','oversized-frame'=>substr_replace($cipher,pack('N',0xffffffff),strlen(BRENDY_SEAL_MAGIC)+SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES,4)] as $label=>$bad){file_put_contents($path,$bad);clearstatcache();reject(fn()=>brendy_backup_sealed_action($state,$id,$key,true),$label.' rejected');ok(glob($state.'/.pending-unsealed-*')===[],$label.' failed stage cleaned');}
 file_put_contents($path,$cipher);clearstatcache();ok(brendy_backup_sealed_action($state,$id,$key)['id']===$id,'original ciphertext recoverable');
 $other=brendy_backup_create($state,$media);copy($path,$state.'/sealed-'.$other.'.bcs');chmod($state.'/sealed-'.$other.'.bcs',0600);reject(fn()=>brendy_backup_sealed_action($state,$other,$key),'snapshot identity bound to authentication');
 $lock=brendy_update_lock($state);reject(fn()=>brendy_backup_sealed_action($state,$id,$key),'concurrent operation refused');flock($lock,LOCK_UN);fclose($lock);
 $bad=['format'=>1,'id'=>$id,'media'=>['../escape'=>['bytes'=>0,'sha256'=>hash('sha256','')]],'database'=>null];reject(fn()=>brendy_seal_entries($bad,$id),'manifest traversal refused');
 $empty=$t.'/empty';mkdir($empty,0700);$eid=brendy_backup_create($state,$empty);brendy_backup_seal($state,$eid,$key);$e=brendy_backup_sealed_action($state,$eid,$key,true);ok(brendy_backup_verify_dir($state.'/'.$e,$eid)['media']===[],'empty media-only snapshot round trip');
 // Real CLI dispatch using the unpacked application, no database or network.
 $app=realpath(getenv('BRENDY_ROOT'));$cli=static function($command,$id,$keypath)use($app,$state){$args=[PHP_BINARY,$app.'/brendy-update.php',$command,$state,$app,$id,$keypath];$out=[];exec(implode(' ',array_map('escapeshellarg',$args)).' 2>&1',$out,$code);return [$code,implode("\n",$out)];};
 ok($cli('backup-verify-sealed',$id,$kp)[0]===0,'real CLI authenticated verification');
 ok($cli('backup-unseal',$id,$kp)[0]===0,'real CLI private stage');
 $cid=brendy_backup_create($state,$empty);ok($cli('backup-seal',$cid,$kp)[0]===0&&is_file($state.'/sealed-'.$cid.'.bcs'),'real CLI seal');
 ok($cli('backup-verify-sealed',$id,$t.'/short')[0]===1,'real CLI rejects malformed key');

} finally {sodium_memzero($key);sodium_memzero($wrong);$it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($t,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);foreach($it as $p){if($p->isLink()||!$p->isDir())unlink($p);else rmdir($p);}rmdir($t);}
echo "TOTAL $n\n";
