<?php
// Real MariaDB fixture; never run outside the disposable CI installation.
if (getenv('BRENDY_QA_RESTORE') !== '1') throw new RuntimeException('Disposable restore environment required');
define('DISABLE_WP_CRON', true);
require '/var/www/html/wp-load.php';
require_once '/var/www/html/wp-content/mu-plugins/brendy-cms/backup-engine.php';
if (DB_NAME !== 'brendy_qa' || DB_HOST !== 'db') throw new RuntimeException('Unexpected fixture source');
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$src = new mysqli(DB_HOST, DB_USER, DB_PASSWORD, DB_NAME);
$dst = new mysqli(DB_HOST, DB_USER, DB_PASSWORD, 'brendy_restore_qa');
$cli = new mysqli(DB_HOST, DB_USER, DB_PASSWORD, 'brendy_restore_cli_qa');
foreach ([$src,$dst,$cli] as $db) {
    $db->set_charset('utf8mb4');
    $db->query("SET SESSION sql_mode = 'STRICT_ALL_TABLES,NO_AUTO_VALUE_ON_ZERO'");
    $db->query('CREATE TABLE qa_restore_data (id INT NOT NULL PRIMARY KEY, payload BLOB, label VARCHAR(100)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
}
$src->query("INSERT INTO qa_restore_data VALUES (1, X'00FF0A', 'čć'), (2, NULL, '')");
$state = '/var/lib/brendy-qa-backups';
$id = brendy_backup_create($state, '/var/www/html/wp-content/uploads', static fn($path) => brendy_backup_database($src, 'qa_restore_', $path));
function qa_check($ok,$label){if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";}
function qa_reject($fn,$label){try{$fn();}catch(Throwable $e){qa_check(true,$label);return;}qa_check(false,$label);}
$dst->query("INSERT INTO qa_restore_data VALUES (99, NULL, 'existing')");
qa_reject(fn()=>brendy_backup_restore_empty_database($state,$id,$dst,'brendy_restore_qa','qa_restore_'),'nonempty target rejected');
qa_check($dst->query('SELECT id FROM qa_restore_data')->fetch_row()[0] == 99,'existing target preserved');
$dst->query('DELETE FROM qa_restore_data');
qa_reject(fn()=>brendy_backup_restore_empty_database($state,$id,$src,DB_NAME,'qa_restore_'),'active database refused');
$dst->query('ALTER TABLE qa_restore_data ADD COLUMN unexpected INT NULL');
qa_reject(fn()=>brendy_backup_restore_empty_database($state,$id,$dst,'brendy_restore_qa','qa_restore_'),'schema mismatch refused');
$dst->query('ALTER TABLE qa_restore_data DROP COLUMN unexpected');
$dir=$state.'/'.$id;
$original=file_get_contents($dir.'/database.jsonl');
$original_manifest=file_get_contents($dir.'/manifest.json');
$records=explode("\n",trim($original));
$first=null;
foreach($records as &$line){$rec=json_decode($line,true,16,JSON_THROW_ON_ERROR);if(isset($rec['row'])){if($first===null)$first=$line;else $line=$first;}}
unset($line);
$bad=implode("\n",$records)."\n";$m=json_decode($original_manifest,true,32,JSON_THROW_ON_ERROR);
$m['database']['bytes']=strlen($bad);$m['database']['sha256']=hash('sha256',$bad);
file_put_contents($dir.'/database.jsonl',$bad);file_put_contents($dir.'/manifest.json',json_encode($m));clearstatcache();
try {
    qa_reject(fn()=>brendy_backup_restore_empty_database($state,$id,$dst,'brendy_restore_qa','qa_restore_'),'duplicate primary key aborts import');
    qa_check((int)$dst->query('SELECT COUNT(*) FROM qa_restore_data')->fetch_row()[0]===0,'transaction rolls back inserted first row');
} finally {file_put_contents($dir.'/database.jsonl',$original);file_put_contents($dir.'/manifest.json',$original_manifest);clearstatcache();}
qa_check(brendy_backup_restore_empty_database($state,$id,$dst,'brendy_restore_qa','qa_restore_')===['tables'=>1,'rows'=>2],'real snapshot restored into empty dedicated schema');
qa_check($src->query('SELECT * FROM qa_restore_data ORDER BY id')->fetch_all() === $dst->query('SELECT * FROM qa_restore_data ORDER BY id')->fetch_all(),'binary, UTF-8, NULL and empty values round trip exactly');
echo 'CLI_SNAPSHOT=' . $id . "\n";
