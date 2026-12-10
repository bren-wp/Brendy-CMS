<?php
// Test-only sendmail replacement. Never install on shared hosting or production.
$dir = '/var/lib/brendy-qa-mail';
if (!is_dir($dir) || is_link($dir)) { exit(75); }
$message = stream_get_contents(STDIN, 1048577);
if (!is_string($message) || $message === '' || strlen($message) > 1048576) { exit(75); }
$path = tempnam($dir, 'message-');
if ($path === false) { exit(75); }
if (!chmod($path, 0600) || file_put_contents($path, $message, LOCK_EX) !== strlen($message) || !rename($path, $dir . '/latest.eml')) {
    @unlink($path); exit(75);
}
exit(0);
