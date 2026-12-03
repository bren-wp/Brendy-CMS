<?php defined('BRENDY') or die('Brendy CMS.');
function requireAjaxMethod($method)
{
  $method = strtoupper(trim((string)$method));
  $allowedMethods = array('GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'HEAD', 'OPTIONS');
  if (!in_array($method, $allowedMethods, true)) {
    http_response_code(500);
    ajaxResponse(1, 'Invalid AJAX endpoint configuration');
  }
  $actual = isset($_SERVER['REQUEST_METHOD']) && is_string($_SERVER['REQUEST_METHOD'])
    ? strtoupper(trim($_SERVER['REQUEST_METHOD'])) : '';
  if ($actual === $method) return true;
  http_response_code(405);
  if (!headers_sent()) header('Allow: ' . $method);
  global $L;
  ajaxResponse(1, isset($L) ? $L->g('Method not allowed') : 'Method not allowed');
}

function requireAjaxRole($roles)
{
  global $L;
  if (!is_array($roles) || empty($roles) || !checkRole($roles, false)) {
    http_response_code(403);
    ajaxResponse(1, $L->g('You do not have sufficient permissions'));
  }
  return true;
}

// Send JSON with the same security and cache policy for every internal AJAX
// response. Some legacy endpoints intentionally return a raw array instead of
// the standard status/message envelope, so keep transport hardening separate.
function generatedFileNeedsRefresh($file, $dependencies = array())
{
  if (!is_string($file) || $file === '') return true;
  clearstatcache(true, $file);
  if (is_link($file) || !is_file($file)) return true;
  $generatedMtime = @filemtime($file);
  if (!is_int($generatedMtime) || $generatedMtime < 1) return true;
  if (!is_array($dependencies)) return true;
  foreach ($dependencies as $dependency) {
    // Configured dependencies are required inputs, not optional hints. Missing,
    // linked or unreadable source state must never make a generated artifact look
    // fresh merely because there is no mtime to compare.
    if (!is_string($dependency) || $dependency === '') return true;
    clearstatcache(true, $dependency);
    if (is_link($dependency) || !is_file($dependency) || !is_readable($dependency)) return true;
    $modified = @filemtime($dependency);
    // PHP exposes file mtimes at one-second granularity on common hosting. If a
    // dependency is rewritten in the same second as the generated artifact, an
    // equality check cannot prove ordering. Treat equality as stale so a cache
    // can never remain permanently older than same-second content. The next
    // rebuild performed in a later second naturally restores the fast path.
    if (!is_int($modified) || $modified < 1 || $modified >= $generatedMtime) return true;
  }
  return false;
}

function serveGeneratedXmlFile($file, $contentType, $maxSize)
{
  $allowedTypes = array('application/xml');
  if (!is_string($file) || $file === '' || !is_string($contentType) ||
      !in_array($contentType, $allowedTypes, true) || !is_int($maxSize) || $maxSize < 1) {
    http_response_code(500);
    exit(0);
  }

  $method = isset($_SERVER['REQUEST_METHOD']) && is_string($_SERVER['REQUEST_METHOD'])
    ? strtoupper($_SERVER['REQUEST_METHOD']) : 'GET';
  if (!in_array($method, array('GET', 'HEAD'), true)) {
    if (!headers_sent()) {
      header('Allow: GET, HEAD');
      header('Cache-Control: no-store');
    }
    http_response_code(405);
    exit(0);
  }

  // Capture bytes and HTTP metadata from the same regular-file descriptor.
  // Generated artifacts are atomically replaced; pathname stat + readfile()
  // could otherwise mix the old Content-Length/ETag with bytes from a newer file.
  $snapshot = Filesystem::readFileSnapshotBounded($file, $maxSize, 1);
  if (!is_array($snapshot) || !isset($snapshot['data'], $snapshot['size'], $snapshot['mtime']) ||
      !is_string($snapshot['data']) || !is_int($snapshot['size']) || $snapshot['size'] < 1 ||
      !is_int($snapshot['mtime']) || $snapshot['mtime'] < 1) {
    if (!headers_sent()) header('Cache-Control: no-store');
    http_response_code(404);
    exit(0);
  }

  $size = $snapshot['size'];
  $mtime = $snapshot['mtime'];
  $etag = '"' . hash('sha256', $snapshot['data']) . '"';
  $lastModified = gmdate('D, d M Y H:i:s', $mtime) . ' GMT';
  if (!headers_sent()) {
    header('Content-Type: ' . $contentType . '; charset=UTF-8');
    header('Cache-Control: public, max-age=300, stale-while-revalidate=60');
    header('ETag: ' . $etag);
    header('Last-Modified: ' . $lastModified);
    header('X-Content-Type-Options: nosniff');
    header('X-Robots-Tag: noindex');
  }

  $notModified = false;
  $ifNoneMatch = isset($_SERVER['HTTP_IF_NONE_MATCH']) && is_string($_SERVER['HTTP_IF_NONE_MATCH'])
    ? trim($_SERVER['HTTP_IF_NONE_MATCH']) : '';
  if ($ifNoneMatch !== '') {
    foreach (explode(',', $ifNoneMatch) as $candidate) {
      $candidate = trim($candidate);
      if ($candidate === '*' || $candidate === $etag || $candidate === 'W/' . $etag) {
        $notModified = true;
        break;
      }
    }
  } elseif (isset($_SERVER['HTTP_IF_MODIFIED_SINCE']) && is_string($_SERVER['HTTP_IF_MODIFIED_SINCE'])) {
    $since = strtotime($_SERVER['HTTP_IF_MODIFIED_SINCE']);
    if ($since !== false && $since >= $mtime) $notModified = true;
  }
  if ($notModified) {
    http_response_code(304);
    exit(0);
  }

  if (!headers_sent()) header('Content-Length: ' . $size);
  if ($method === 'HEAD') exit(0);
  echo $snapshot['data'];
  exit(0);
}

function sendJsonResponse($payload, $httpStatus = null, $fallbackJson = '{}')
{
  if ($httpStatus !== null) {
    $httpStatus = filter_var($httpStatus, FILTER_VALIDATE_INT);
    if ($httpStatus === false || $httpStatus < 100 || $httpStatus > 599) {
      $httpStatus = 500;
    }
    http_response_code($httpStatus);
  }
  if (!headers_sent()) {
    header_remove('X-Powered-By');
    header('Content-Type: application/json; charset=' . CHARSET);
    header('Cache-Control: no-store, max-age=0');
    header('Pragma: no-cache');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: no-referrer');
    header('X-Robots-Tag: noindex, nofollow');
    header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'; sandbox");
  }
  if (!is_string($fallbackJson) || $fallbackJson === '') {
    $fallbackJson = '{}';
  }
  $json = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
  if (!is_string($json)) {
    http_response_code(500);
    $json = $fallbackJson;
  }
  exit($json);
}

function ajaxResponse($status = 0, $message = "", $data = array())
{
  if (!is_array($data)) {
    http_response_code(500);
    $status = 1;
    $message = 'Response payload is invalid.';
    $data = array();
  }
  $output = $data;
  // Reserved envelope fields must always come from the function arguments.
  // A data payload must never be able to turn an error into a success response.
  $output['status'] = $status;
  $output['message'] = is_scalar($message) ? (string)$message : '';
  sendJsonResponse($output, null, '{"status":1,"message":"Response encoding failed."}');
}

