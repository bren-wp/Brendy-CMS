<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
// Izolirani proces: učitavanje cijele produkcijske jezgre ne mijenja
// okruženje postojećih testova koji namjerno koriste djelomične fixture.
require __DIR__.'/bootstrap.php';
$tests = require __DIR__.'/admin-content-search-smoke.php';
$failed = 0;
foreach ($tests as $name=>$test) {
    try { $test(); echo '[PASS] '.$name.PHP_EOL; }
    catch (Throwable $e) { $failed++; fwrite(STDERR, '[FAIL] '.$name.': '.$e->getMessage().PHP_EOL); }
}
echo 'Result: '.(count($tests)-$failed).' passed, '.$failed.' failed.'.PHP_EOL;
exit($failed === 0 ? 0 : 1);
