<?php defined('BRENDY') or die('Brendy CMS.');

// Per-request CSP nonce used by trusted administrator and public inline code. Keeping the
// nonce in process memory only means it is never persisted to JSON, cookies or
// logs. Hex is a valid CSP nonce-source value and is safe inside HTML attrs.
function brendyCspNonce()
{
  if (isset($GLOBALS['_brendyCspNonce']) && is_string($GLOBALS['_brendyCspNonce']) &&
      preg_match('/^[a-f0-9]{48}$/D', $GLOBALS['_brendyCspNonce']) === 1) {
    return $GLOBALS['_brendyCspNonce'];
  }
  $GLOBALS['_brendyCspNonce'] = bin2hex(random_bytes(24));
  return $GLOBALS['_brendyCspNonce'];
}

function brendyCspNonceAttribute()
{
  return ' nonce="' . htmlspecialchars(brendyCspNonce(), ENT_QUOTES | ENT_SUBSTITUTE, CHARSET) . '"';
}


/**
 * Strict boolean normalization shared by core models, settings and APIs.
 * Returns only true/false or the caller-provided default; arrays/objects and
 * ambiguous strings are never coerced using PHP truthiness.
 */
function brendyBooleanValue($value, $default = null)
{
  if (is_bool($value)) return $value;
  if (is_int($value) && ($value === 0 || $value === 1)) return (bool)$value;
  if (!is_string($value) || strlen($value) > 16 || preg_match('/[\x00-\x1F\x7F]/', $value)) return $default;
  $normalized = strtolower(trim($value));
  if (in_array($normalized, array('true', '1', 'yes', 'on'), true)) return true;
  if (in_array($normalized, array('false', '0', 'no', 'off'), true)) return false;
  return $default;
}

/**
 * Read one boolean field from a request/config array without PHP truthiness.
 * Missing keys use the explicit boolean default; malformed present values
 * return null so the caller can reject the request instead of broadening it.
 */
function brendyBooleanParameter($source, $key, $default = false)
{
  if (!is_array($source) || !is_string($key) || $key === '' || !is_bool($default)) return null;
  if (!array_key_exists($key, $source)) return $default;
  return brendyBooleanValue($source[$key], null);
}

/**
 * Strict integer normalization shared by request and settings code. Unlike a
 * direct PHP (int) cast, malformed strings such as "12x" or "banana" are
 * rejected instead of silently becoming 12/0. Bounds are part of the contract.
 */
function brendyIntegerValue($value, $default = null, $minimum = null, $maximum = null)
{
  if (($minimum !== null && !is_int($minimum)) || ($maximum !== null && !is_int($maximum)) ||
      ($minimum !== null && $maximum !== null && $minimum > $maximum)) return $default;
  if (is_bool($value) || is_array($value) || is_object($value) || is_resource($value)) return $default;
  if (is_string($value)) {
    if ($value === '' || strlen($value) > 32 || preg_match('/[\x00-\x20\x7F]/', $value)) return $default;
  }
  $integer = filter_var($value, FILTER_VALIDATE_INT);
  if ($integer === false) return $default;
  $integer = (int)$integer;
  if ($minimum !== null && $integer < $minimum) return $default;
  if ($maximum !== null && $integer > $maximum) return $default;
  return $integer;
}

/**
 * Read one bounded integer from an input array. Missing values use the caller's
 * default; malformed present values return null so mutation endpoints can reject
 * them rather than relying on PHP's permissive numeric casts.
 */
function brendyIntegerParameter($source, $key, $default = null, $minimum = null, $maximum = null)
{
  if (!is_array($source) || !is_string($key) || $key === '' ||
      ($default !== null && !is_int($default))) return null;
  if (!array_key_exists($key, $source)) return $default;
  return brendyIntegerValue($source[$key], null, $minimum, $maximum);
}

// Atomically maintain the application-owned web-server protection files. The
// function refuses symlinks and non-regular destinations so an attacker cannot
// redirect a privileged dashboard request into an arbitrary file.
function writeBrendyProtectionFile($path, $contents)
{
  if (!is_string($path) || !is_string($contents) || $path === '' || strpos($path, "\0") !== false ||
      is_link($path) || (file_exists($path) && !is_file($path))) return false;
  $directory = dirname($path);
  if (!is_dir($directory) || is_link($directory)) return false;

  if (is_file($path)) {
    $existing = Filesystem::readFileBounded($path, 1048576, 0);
    if (is_string($existing) && hash_equals($existing, $contents)) return true;
  }
  return Filesystem::atomicWrite($path, $contents, 0644);
}

// Defense in depth for upgraded installations. The root rewrite rules already
// block these locations on Apache; nested files keep the data protected when a
// site is moved, the root file is temporarily absent, or content is replaced.
function brendyServeCoreRobotsTxt()
{
  global $site;
  if (!isset($_SERVER['REQUEST_URI']) || !is_string($_SERVER['REQUEST_URI']) || strlen($_SERVER['REQUEST_URI']) > 8192) return false;
  $path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
  if (!is_string($path)) return false;
  $root = defined('HTML_PATH_ROOT') && is_string(HTML_PATH_ROOT) ? '/' . trim(HTML_PATH_ROOT, '/') : '';
  if ($root === '/') $root = '';
  if ($path !== $root . '/robots.txt') return false;
  $method = isset($_SERVER['REQUEST_METHOD']) && is_string($_SERVER['REQUEST_METHOD']) ? strtoupper(trim($_SERVER['REQUEST_METHOD'])) : 'GET';
  if (!in_array($method, array('GET', 'HEAD'), true)) {
    if (!headers_sent()) { header('Allow: GET, HEAD'); header('Cache-Control: no-store'); header('X-Content-Type-Options: nosniff'); }
    http_response_code(405); exit(0);
  }
  if (!headers_sent()) {
    header('Content-Type: text/plain; charset=' . CHARSET);
    header('Cache-Control: public, max-age=300');
    header('X-Content-Type-Options: nosniff');
    header('X-Robots-Tag: noindex');
  }
  if ($method === 'HEAD') exit(0);
  if (function_exists('pluginActivated') && pluginActivated('BrendyPluginSitemap')) echo 'Sitemap: ' . DOMAIN_BASE . 'sitemap.xml' . PHP_EOL;
  $robots = is_object($site) && method_exists($site, 'robotsTxt') ? $site->robotsTxt() : "User-agent: *\nAllow: /";
  echo is_string($robots) ? $robots : '';
  exit(0);
}

function brendyServeMaintenanceMode()
{
  global $site, $L;
  if (!is_object($site) || !method_exists($site, 'maintenanceMode') || !$site->maintenanceMode()) return false;
  $method = isset($_SERVER['REQUEST_METHOD']) && is_string($_SERVER['REQUEST_METHOD'])
    ? strtoupper(trim($_SERVER['REQUEST_METHOD'])) : 'GET';
  if (!headers_sent()) {
    http_response_code(503);
    header('Content-Type: text/html; charset=' . CHARSET);
    header('Cache-Control: no-store, max-age=0');
    header('Pragma: no-cache');
    header('Retry-After: 3600');
    header('X-Robots-Tag: noindex, nofollow, noarchive, nosnippet');
    header('X-Content-Type-Options: nosniff');
  }
  if ($method === 'HEAD') exit(0);
  $message = method_exists($site, 'maintenanceMessage') ? $site->maintenanceMessage() : 'Web-stranica je privremeno nedostupna zbog održavanja.';
  if (!is_string($message)) $message = 'Web-stranica je privremeno nedostupna zbog održavanja.';
  $title = is_object($L) && method_exists($L, 'g') ? $L->g('Maintenance mode') : 'Maintenance mode';
  $lang = method_exists($site, 'languageShortVersion') ? $site->languageShortVersion() : 'hr';
  if (!is_string($lang) || preg_match('/^[A-Za-z]{2,3}$/D', $lang) !== 1) $lang = 'hr';
  $escape = static function ($value) { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, CHARSET); };
  echo '<!doctype html><html lang="' . $escape(strtolower($lang)) . '"><head><meta charset="' . $escape(CHARSET) . '"><meta name="viewport" content="width=device-width,initial-scale=1">' .
    '<meta name="robots" content="noindex,nofollow,noarchive,nosnippet"><title>' . $escape($title) . '</title></head><body><main><h1>' .
    $escape($title) . '</h1><p>' . $escape($message) . '</p></main></body></html>';
  exit(0);
}

function protectContentDirectories()
{
  $denyAll = '<IfModule mod_authz_core.c>' . PHP_EOL .
    'Require all denied' . PHP_EOL . '</IfModule>' . PHP_EOL .
    '<IfModule !mod_authz_core.c>' . PHP_EOL . 'Order allow,deny' . PHP_EOL .
    'Deny from all' . PHP_EOL . '</IfModule>' . PHP_EOL;

  foreach (array(PATH_DATABASES, PATH_PAGES, PATH_TMP, PATH_WORKSPACES, PATH_REVISIONS) as $directory) {
    if ((!is_dir($directory) && !Filesystem::mkdir($directory, true)) || is_link($directory) ||
        !writeBrendyProtectionFile($directory . '.htaccess', $denyAll)) return false;
  }

  $uploads = '<IfModule mod_mime.c>' . PHP_EOL .
    'RemoveHandler .php .php3 .php4 .php5 .php7 .php8 .pht .phtml .phar .phps .inc .module .install .cgi .fcgi .pl .py .sh .shtml .html .htm .svg .svgz' . PHP_EOL .
    'RemoveType .php .php3 .php4 .php5 .php7 .php8 .pht .phtml .phar .phps .inc .module .install .cgi .fcgi .pl .py .sh .shtml .html .htm .svg .svgz' . PHP_EOL .
    '</IfModule>' . PHP_EOL .
    '<FilesMatch "(?i)\\.(?:php[0-9]*|pht|phtml|phar|phps|inc|module|install|cgi|fcgi|pl|py|sh|shtml|svgz?|html?)(?:\\.|$)">' . PHP_EOL .
    '<IfModule mod_authz_core.c>' . PHP_EOL . 'Require all denied' . PHP_EOL . '</IfModule>' . PHP_EOL .
    '<IfModule !mod_authz_core.c>' . PHP_EOL . 'Order allow,deny' . PHP_EOL .
    'Deny from all' . PHP_EOL . '</IfModule>' . PHP_EOL . '</FilesMatch>' . PHP_EOL .
    '<IfModule mod_headers.c>' . PHP_EOL .
    'Header always set X-Content-Type-Options "nosniff"' . PHP_EOL .
    'Header always set Cache-Control "public, max-age=300, must-revalidate"' . PHP_EOL .
    'Header always set Cross-Origin-Resource-Policy "same-site"' . PHP_EOL .
    '</IfModule>' . PHP_EOL;

  return ((!is_dir(PATH_UPLOADS) && !Filesystem::mkdir(PATH_UPLOADS, true)) || is_link(PATH_UPLOADS))
    ? false : writeBrendyProtectionFile(PATH_UPLOADS . '.htaccess', $uploads);
}

// Build or refresh the HMAC-authenticated baseline of Brendy's own runtime
// code. This is called only on a trusted install/update boundary; ordinary
// requests never silently bless changed core files.
function writeBrendyCoreIntegrityBaseline()
{
  global $security;
  if (!defined('DB_CORE_INTEGRITY') || !isset($security) || !is_object($security) ||
      !method_exists($security, 'coreIntegrityHmacKey')) return false;
  $key = $security->coreIntegrityHmacKey();
  if (!is_string($key)) return false;
  $payload = CoreIntegrity::createPayload(PATH_ROOT, PATH_KERNEL, (int)BRENDY_BUILD, $key);
  if (!is_array($payload)) return false;
  if (is_link(DB_CORE_INTEGRITY) || (file_exists(DB_CORE_INTEGRITY) && !is_file(DB_CORE_INTEGRITY))) return false;
  $store = new BrendyJsonDatabase(DB_CORE_INTEGRITY);
  $store->db = $payload;
  return $store->save();
}

function verifyBrendyCoreIntegrityBaseline()
{
  global $security;
  $failure = array('ok'=>false, 'authentic'=>false, 'build'=>0, 'fileCount'=>0,
    'modified'=>array(), 'missing'=>array(), 'unexpected'=>array(), 'error'=>'baseline-unavailable');
  if (!defined('DB_CORE_INTEGRITY') || !is_file(DB_CORE_INTEGRITY) || is_link(DB_CORE_INTEGRITY) ||
      !isset($security) || !is_object($security) || !method_exists($security, 'coreIntegrityHmacKey')) return $failure;
  $inspection = BrendyJsonDatabase::inspectFile(DB_CORE_INTEGRITY, true, 2097152);
  if (!is_array($inspection) || empty($inspection['ok'])) {
    $failure['error'] = 'baseline-storage';
    return $failure;
  }
  $key = $security->coreIntegrityHmacKey();
  if (!is_string($key)) {
    $failure['error'] = 'baseline-key';
    return $failure;
  }
  $store = new BrendyJsonDatabase(DB_CORE_INTEGRITY);
  return CoreIntegrity::verifyPayload($store->db, PATH_ROOT, PATH_KERNEL, $key);
}

// Core-integrity state belongs to the deployed application code, not to a
// content snapshot. Backup/restore operations preserve this authenticated
// deployment state instead of importing an obsolete baseline/key from the
// restored content tree.
function captureBrendyDeploymentIntegrityState()
{
  global $security;
  if (!defined('DB_CORE_INTEGRITY') || !is_file(DB_CORE_INTEGRITY) || is_link(DB_CORE_INTEGRITY) ||
      !isset($security) || !is_object($security) || !method_exists($security, 'coreIntegrityHmacKey')) return false;
  $key = $security->coreIntegrityHmacKey();
  if (!is_string($key)) return false;
  $inspection = BrendyJsonDatabase::inspectFile(DB_CORE_INTEGRITY, true, 2097152);
  if (!is_array($inspection) || empty($inspection['ok'])) return false;
  $store = new BrendyJsonDatabase(DB_CORE_INTEGRITY);
  $verification = CoreIntegrity::verifyPayload($store->db, PATH_ROOT, PATH_KERNEL, $key);
  if (!is_array($verification) || empty($verification['authentic'])) return false;
  return array('key' => $key, 'baseline' => $store->db);
}

function restoreBrendyDeploymentIntegrityState($state)
{
  if (!is_array($state) || !isset($state['key'], $state['baseline']) || !is_string($state['key']) ||
      preg_match('/^[a-f0-9]{64}$/D', strtolower($state['key'])) !== 1 || !is_array($state['baseline'])) return false;
  $key = strtolower($state['key']);
  $verification = CoreIntegrity::verifyPayload($state['baseline'], PATH_ROOT, PATH_KERNEL, $key);
  if (!is_array($verification) || empty($verification['authentic'])) return false;
  $securityInspection = BrendyJsonDatabase::inspectFile(DB_SECURITY, true, 2097152);
  if (!is_array($securityInspection) || empty($securityInspection['ok'])) return false;
  $securityStore = new BrendyJsonDatabase(DB_SECURITY);
  if (!is_array($securityStore->db)) return false;
  $securityStore->db['coreIntegrityHmacKey'] = $key;
  if (!$securityStore->save()) return false;

  if (is_link(DB_CORE_INTEGRITY) || (file_exists(DB_CORE_INTEGRITY) && !is_file(DB_CORE_INTEGRITY))) return false;
  try {
    $json = json_encode($state['baseline'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_THROW_ON_ERROR);
  } catch (JsonException $e) {
    return false;
  }
  $guard = "<?php defined('BRENDY') or die('Brendy CMS.'); ?>" . PHP_EOL;
  return Filesystem::atomicWrite(DB_CORE_INTEGRITY, $guard . $json, 0640);
}

