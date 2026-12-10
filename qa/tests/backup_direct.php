<?php
/** Real Sodium and filesystem tests; synthetic JSONL database export only. */
require getenv('BRENDY_ROOT').'/wp-content/mu-plugins/brendy-cms/backup-encryption.php';
$n=0; function ok($c,$label){global $n;if(!$c)throw new RuntimeException('FAIL '.$label);++$n;echo "PASS $label\n";}
function reject($f,$label){try{$f();}catch(Throwable $e){ok(true,$label);return;}ok(false,$label);}
$t=sys_get_temp_dir().'/brendy-direct-'.bin2hex(random_bytes(8));mkdir($t,0700);foreach(['web','private','media','keys'] as $d)mkdir($t.'/'.$d,0700);$state=$t.'/private';$media=$t.'/media';$key=random_bytes(32);
try {
 $kp=$t.'/keys/key1';brendy_backup_key_create($kp,$t.'/web',$state);$old=brendy_seal_key($kp,$t.'/web',$state);ok(strlen($old)===32&&(fileperms($kp)&0777)===0600,'new key private');
 reject(fn()=>brendy_backup_key_create($kp,$t.'/web',$state),'no key overwrite');ok(file_get_contents($kp)===$old,'old key unchanged');
 $kp2=$t.'/keys/key2';brendy_backup_key_create($kp2,$t.'/web',$state);$new=brendy_seal_key($kp2,$t.'/web',$state);ok($new!==$old,'independent new key');
 reject(fn()=>brendy_backup_key_create($t.'/web/key',$t.'/web',$state),'public key destination rejected');reject(fn()=>brendy_backup_key_create($state.'/key',$t.'/web',$state),'co-located key rejected');
 symlink($t.'/keys',$t.'/alias');reject(fn()=>brendy_backup_key_create($t.'/alias/key',$t.'/web',$state),'symlink parent rejected');
 chmod($t.'/keys',0755);clearstatcache();reject(fn()=>brendy_backup_key_create($t.'/keys/key3',$t.'/web',$state),'public key directory rejected');chmod($t.'/keys',0700);clearstatcache();
 mkdir($media.'/nested');$data=random_bytes(2*1048576+123);file_put_contents($media.'/nested/č.bin',$data);file_put_contents($media.'/marker','private-media-marker-87');touch($media.'/empty');
 $records=[['format'=>1,'encoding'=>'base64-or-null','prefix'=>'cms_','connection_charset'=>'utf8mb4'],['table'=>'cms_test','schema'=>base64_encode('CREATE TABLE cms_test (v BLOB) ENGINE=InnoDB'),'columns'=>['v']],['row'=>[base64_encode($data)]],['row'=>[null]],['end'=>'cms_test','rows'=>2]];
 $expected=implode('',array_map(fn($r)=>json_encode($r,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES)."\n",$records));
 $export=function($sink)use($records,$state){$size=0;foreach($records as $r)brendy_backup_jsonline($sink,$r,$size);$sp=glob($state.'/.pending-db-*');ok(count($sp)===1&&!str_contains(file_get_contents($sp[0]),'base64-or-null'),'database spool encrypted during export');return ['tables'=>1,'rows'=>2];};
 $id=brendy_backup_create_sealed($state,$media,$old,$export);$path=$state.'/sealed-'.$id.'.bcs';ok(is_file($path)&&(fileperms($path)&0777)===0600,'direct sealed snapshot private');ok(!file_exists($state.'/'.$id)&&glob($state.'/.pending-*')===[],'no plaintext snapshot or pending files');ok(!str_contains(file_get_contents($path),'private-media-marker-87'),'media encrypted');
 $m=brendy_backup_sealed_action($state,$id,$old);ok($m['database']['rows']===2&&$m['database']['sha256']===hash('sha256',$expected),'database manifest correct');reject(fn()=>brendy_backup_sealed_action($state,$id,$new),'new key cannot read old backup');
 $stage=brendy_backup_sealed_action($state,$id,$old,true);ok(file_get_contents($state.'/'.$stage.'/database.jsonl')===$expected,'database round trip byte exact');ok(file_get_contents($state.'/'.$stage.'/media/nested/č.bin')===$data,'media round trip byte exact');ok(filesize($state.'/'.$stage.'/media/empty')===0,'empty media preserved');
 $id2=brendy_backup_create_sealed($state,$media,$new);ok(brendy_backup_sealed_action($state,$id2,$new)['database']===null,'media-only direct backup');ok(brendy_backup_sealed_action($state,$id,$old)['database']['rows']===2,'old backup still readable');
 $before=glob($state.'/sealed-*');reject(fn()=>brendy_backup_create_sealed($state,$media,$old,function($sink){$sink("bad\n");throw new RuntimeException('interrupted');}),'interrupted export rejected');ok(glob($state.'/sealed-*')===$before&&glob($state.'/.pending-*')===[],'interrupted export not published');
 reject(fn()=>brendy_backup_create_sealed($state,$media,$old,function($sink){$sink("{}\n");return ['tables'=>1,'rows'=>0];}),'malformed database records rejected');
 reject(fn()=>brendy_backup_create_sealed($state,$media,$old,function($sink)use($export,$media){$stats=$export($sink);file_put_contents($media.'/marker','changed');return $stats;}),'concurrent media modification rejected');ok(file_get_contents($media.'/marker')==='changed'&&glob($state.'/sealed-*')===$before&&glob($state.'/.pending-*')===[],'live media unchanged by failed backup');
 symlink($media.'/marker',$media.'/link');reject(fn()=>brendy_backup_create_sealed($state,$media,$old),'symlink media rejected');unlink($media.'/link');
 $lock=brendy_update_lock($state);try{reject(fn()=>brendy_backup_create_sealed($state,$media,$old),'concurrent operation rejected');}finally{flock($lock,LOCK_UN);fclose($lock);}
 // A correctly authenticated but semantically invalid database must fail even in read-only verification.
 $badid='snapshot-20261210T120000Z-'.bin2hex(random_bytes(8));$badpath=$state.'/sealed-'.$badid.'.bcs';$bad="{}\n";
 $m=['format'=>1,'id'=>$badid,'media'=>(object)[],'database'=>['bytes'=>strlen($bad),'sha256'=>hash('sha256',$bad),'tables'=>1,'rows'=>0]];
 $f=brendy_seal_open_output($badpath);[$stream,$header]=sodium_crypto_secretstream_xchacha20poly1305_init_push($old);brendy_seal_write($f,BRENDY_SEAL_MAGIC.$header);brendy_seal_push($f,$stream,json_encode($m),$badid,SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE);brendy_seal_push($f,$stream,$bad,$badid,SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE);brendy_seal_push($f,$stream,'',$badid,SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL);fclose($f);sodium_memzero($stream);
 reject(fn()=>brendy_backup_sealed_action($state,$badid,$old),'authenticated but malformed logical database rejected without staging');
 reject(fn()=>brendy_backup_sealed_action($state,$badid,$old,true),'authenticated malformed database cannot be staged');ok(glob($state.'/.pending-*')===[],'malformed authenticated stage cleaned');
 ok(iterator_to_array(brendy_seal_database_lines(["a\nb","c\n","d\n"]))===["a\n","bc\n","d\n"],'record boundaries preserved across chunks');
 reject(fn()=>iterator_to_array(brendy_seal_database_lines(['truncated'])),'incomplete database line rejected');
 $app=realpath(getenv('BRENDY_ROOT'));$cli=static function($args)use($app,$state){$out=[];exec(implode(' ',array_map('escapeshellarg',array_merge([PHP_BINARY,$app.'/brendy-update.php'],[$args[0],$state,$app],array_slice($args,1)))).' 2>&1',$out,$code);return [$code,implode("\n",$out)];};
 $cliKey=$t.'/keys/cli';ok($cli(['backup-key-create',$cliKey])[0]===0&&strlen(file_get_contents($cliKey))===32,'real CLI key creation');ok($cli(['backup-key-create',$cliKey])[0]===1,'real CLI key overwrite rejected');
 ok($cli(['backup-create-sealed','no-maintenance',$cliKey])[0]===1,'real CLI direct backup requires maintenance');
 ok($cli(['backup-verify-sealed',$id,$kp])[0]===0,'real CLI verifies direct backup');
 echo "$n direct backup checks passed\n";
}finally{$it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($t,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);foreach($it as $f){if($f->isLink()||!$f->isDir())unlink($f->getPathname());else rmdir($f->getPathname());}rmdir($t);}
