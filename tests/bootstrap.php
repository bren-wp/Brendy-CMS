<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

define('BRENDY', true);
define('DS', DIRECTORY_SEPARATOR);
define('CHARSET', 'UTF-8');
define('DIR_PERMISSIONS', 0755);
define('DEBUG_MODE', false);
define('DEBUG_TYPE', 'INFO');
define('LOG_SEP', ' | ');
define('LOG_TYPE_INFO', 'INFO');
define('LOG_TYPE_WARN', 'WARN');
define('LOG_TYPE_ERROR', 'ERROR');
// The production installer requires mbstring. The CI/sandbox smoke runner may
// execute without it, so provide ASCII-only shims for tests that exercise
// filename allocation; Unicode behavior remains covered by production runtime.
if (!function_exists('mb_strtolower')) {
    function mb_strtolower($string, $encoding = null) { return strtolower((string)$string); }
}
if (!function_exists('mb_substr')) {
    function mb_substr($string, $start, $length = null, $encoding = null) {
        return $length === null ? substr((string)$string, $start) : substr((string)$string, $start, $length);
    }
}
require_once dirname(__DIR__) . DS . 'jezgra' . DS . 'release.php';
require_once dirname(__DIR__) . DS . 'jezgra' . DS . 'pomocnici' . DS . 'log.class.php';
require_once dirname(__DIR__) . DS . 'jezgra' . DS . 'pomocnici' . DS . 'filesystem.class.php';
require_once dirname(__DIR__) . DS . 'jezgra' . DS . 'pomocnici' . DS . 'restore-journal.class.php';
require_once dirname(__DIR__) . DS . 'jezgra' . DS . 'pomocnici' . DS . 'text.class.php';
require_once dirname(__DIR__) . DS . 'jezgra' . DS . 'pomocnici' . DS . 'paginator.class.php';
require_once dirname(__DIR__) . DS . 'jezgra' . DS . 'apstraktno' . DS . 'brendy-json-database.class.php';
require_once dirname(__DIR__) . DS . 'jezgra' . DS . 'pomocnici' . DS . 'theme.class.php';

function brendyTestAssert($condition, $message)
{
    if ($condition !== true) throw new RuntimeException($message);
}

function brendyTestTempDir($prefix)
{
    $base = rtrim(sys_get_temp_dir(), DS);
    $path = $base . DS . $prefix . '-' . bin2hex(random_bytes(8));
    if (!@mkdir($path, 0700, true) && !is_dir($path)) throw new RuntimeException('Unable to create test directory.');
    return $path;
}

function brendyTestRemoveTree($path)
{
    if (!is_string($path) || $path === '' || (!file_exists($path) && !is_link($path))) return;
    if (is_link($path) || is_file($path)) { @unlink($path); return; }
    $items = @scandir($path);
    if (is_array($items)) foreach ($items as $item) {
        if ($item === '.' || $item === '..') continue;
        brendyTestRemoveTree($path . DS . $item);
    }
    @rmdir($path);
}

/** Čita postojeći redoslijed modula za statičke regresije bez izvođenja koda. */
function brendyTestCoreSource()
{
    $root = dirname(__DIR__).'/jezgra/';
    $header = "<?php defined('BRENDY') or die('Brendy CMS.');".PHP_EOL;
    $loader = file_get_contents($root.'functions.php');
    brendyTestAssert(is_string($loader) && str_starts_with($loader, $header), 'Core loader guard missing');
    $count = preg_match_all("~^require_once __DIR__ \\. '/(funkcije/[a-z-]+\\.php)';$~m", $loader, $matches);
    brendyTestAssert($count === 16 && count(array_unique($matches[1])) === $count, 'Core loader inventory differs');
    $source = $header;
    foreach ($matches[1] as $path) {
        $file = $root.$path;
        brendyTestAssert(is_file($file) && !is_link($file), 'Missing or unsafe core module: '.$path);
        $module = file_get_contents($file);
        brendyTestAssert(is_string($module) && str_starts_with($module, $header), 'Core module guard missing: '.$path);
        $source .= substr($module, strlen($header));
    }
    return $source;
}
