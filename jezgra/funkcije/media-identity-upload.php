<?php defined('BRENDY') or die('Brendy CMS.');
function isValidPageUuid($uuid)
{
  return is_string($uuid) && preg_match('/^[a-f0-9]{32}$/iD', $uuid) === 1;
}

function isValidPageKey($key)
{
  return is_string($key) && $key !== '' && strlen($key) <= 200 &&
    strpos($key, "\0") === false && strpos($key, '\\') === false &&
    preg_match('#^(?!.*(?:^|/)\.{1,2}(?:/|$))[\pL\pN._~-]+(?:/[\pL\pN._~-]+)*$#uD', $key) === 1;
}

// Encode a validated page key for use as a URL path while preserving hierarchy
// separators. Encoding the whole key with rawurlencode() would turn '/' into
// '%2F', which Brendy intentionally rejects at the router boundary.
function brendyPageKeyUrlPath($key)
{
  if (!isValidPageKey($key)) return false;
  return implode('/', array_map('rawurlencode', explode('/', $key)));
}

// Resolve the physical filesystem location of a legacy page-key upload alias.
// Nested aliases cannot be created by traversing a parent alias symlink because
// Filesystem::symlink() intentionally rejects symlinked destination parents.
// Instead, each child alias lives directly inside its parent's canonical UUID
// upload directory. This preserves old /uploads/pages/<page-key>/ URLs without
// weakening the generic filesystem symlink policy.
function brendyPageUploadAliasPath($pageKey, $database)
{
  if (!defined('PATH_UPLOADS_PAGES') || !isValidPageKey($pageKey) || !is_array($database) ||
      !isset($database[$pageKey]) || !is_array($database[$pageKey])) return false;

  $segments = explode('/', $pageKey);
  $aliasName = array_pop($segments);
  if (!is_string($aliasName) || $aliasName === '' || $aliasName !== basename($aliasName)) return false;

  if (empty($segments)) {
    $parentDirectory = PATH_UPLOADS_PAGES;
  } else {
    $parentKey = implode('/', $segments);
    if (!isset($database[$parentKey]) || !is_array($database[$parentKey]) ||
        !isset($database[$parentKey]['uuid']) || !is_string($database[$parentKey]['uuid']) ||
        preg_match('/^(?:autosave-)?[a-f0-9]{32}$/iD', $database[$parentKey]['uuid']) !== 1) return false;
    $parentDirectory = PATH_UPLOADS_PAGES . $database[$parentKey]['uuid'] . DS;
  }

  if (!is_dir($parentDirectory) || is_link($parentDirectory)) return false;
  $root = realpath(PATH_UPLOADS_PAGES);
  $parent = realpath($parentDirectory);
  if (!is_string($root) || !is_string($parent) ||
      ($parent !== $root && strpos($parent . DS, rtrim($root, DS) . DS) !== 0)) return false;

  return rtrim($parent, DS) . DS . $aliasName;
}

function brendyEnsurePageUploadAlias($pageKey, $database, &$created = null)
{
  $created = false;
  if (!is_array($database) || !isset($database[$pageKey]) || !is_array($database[$pageKey]) ||
      !isset($database[$pageKey]['uuid']) || !is_string($database[$pageKey]['uuid']) ||
      preg_match('/^(?:autosave-)?[a-f0-9]{32}$/iD', $database[$pageKey]['uuid']) !== 1) return false;

  $alias = brendyPageUploadAliasPath($pageKey, $database);
  if (!is_string($alias)) return false;
  $source = PATH_UPLOADS_PAGES . $database[$pageKey]['uuid'];
  if (!is_dir($source) || is_link($source)) return false;
  $sourceReal = realpath($source);
  $rootReal = realpath(PATH_UPLOADS_PAGES);
  if (!is_string($sourceReal) || !is_string($rootReal) ||
      strpos($sourceReal . DS, rtrim($rootReal, DS) . DS) !== 0) return false;

  // A top-level page key may theoretically equal its canonical UUID. In that
  // case the compatibility URL already resolves to the canonical directory and
  // no symlink is required. Never replace or unlink that real directory.
  if (!is_link($alias) && is_dir($alias)) {
    $existingReal = realpath($alias);
    if (is_string($existingReal) && hash_equals($sourceReal, $existingReal) &&
        hash_equals(rtrim($sourceReal, DS), rtrim($alias, DS))) return true;
    return false;
  }
  if (is_link($alias)) {
    $target = realpath($alias);
    return is_string($target) && hash_equals($sourceReal, $target);
  }
  if (file_exists($alias)) return false;
  if (!Filesystem::symlink($sourceReal, $alias)) return false;
  $created = true;
  $target = realpath($alias);
  if (!is_link($alias) || !is_string($target) || !hash_equals($sourceReal, $target)) {
    if (is_link($alias)) @unlink($alias);
    $created = false;
    return false;
  }
  return true;
}

function brendyRemovePageUploadAlias($pageKey, $database)
{
  $alias = brendyPageUploadAliasPath($pageKey, $database);
  if (!is_string($alias)) return false;
  if (!file_exists($alias) && !is_link($alias)) return true;
  if (!is_link($alias)) return false;
  return @unlink($alias);
}

// Rebuild all compatibility page-key media aliases using the same hardened
// resolver used by normal page mutations. Callers receive compact statistics so
// upgrades/restores can warn without treating aliases as canonical content.
function brendyRebuildPageUploadAliases($database, &$stats = null)
{
  $stats = array('checked' => 0, 'created' => 0, 'failed' => 0, 'skipped' => 0);
  if (!is_array($database) || !defined('PATH_UPLOADS_PAGES') || !is_dir(PATH_UPLOADS_PAGES) || is_link(PATH_UPLOADS_PAGES)) {
    $stats['failed']++;
    return false;
  }
  $keys = array_keys($database);
  usort($keys, static function ($a, $b) {
    $depth = substr_count((string)$a, '/') <=> substr_count((string)$b, '/');
    return $depth !== 0 ? $depth : strcmp((string)$a, (string)$b);
  });
  foreach ($keys as $key) {
    $row = isset($database[$key]) ? $database[$key] : null;
    if (!is_string($key) || !is_array($row) || !isset($row['uuid']) || !is_string($row['uuid']) ||
        preg_match('/^(?:autosave-)?[a-f0-9]{32}$/iD', $row['uuid']) !== 1) {
      $stats['skipped']++;
      continue;
    }
    $stats['checked']++;
    $source = PATH_UPLOADS_PAGES . $row['uuid'];
    if (!is_dir($source) || is_link($source)) {
      $stats['failed']++;
      continue;
    }
    $created = false;
    if (!brendyEnsurePageUploadAlias($key, $database, $created)) {
      $stats['failed']++;
      continue;
    }
    if ($created) $stats['created']++;
  }
  return $stats['failed'] === 0;
}

// Define the editor/media URLs in one place so new-content and edit-content
// cannot drift apart when upload configuration changes.
function definePageMediaConstants($uuid)
{
  if (!isValidPageUuid($uuid)) return false;
  $required = array(
    'PAGE_IMAGES_KEY', 'PAGE_IMAGES_DIRECTORY', 'PAGE_IMAGES_URL',
    'PAGE_THUMBNAILS_DIRECTORY', 'PAGE_THUMBNAILS_HTML', 'PAGE_THUMBNAILS_URL'
  );
  foreach ($required as $constant) {
    if (defined($constant)) return false;
  }

  define('PAGE_IMAGES_KEY', $uuid);
  if (IMAGE_RESTRICT) {
    define('PAGE_IMAGES_DIRECTORY', IMAGE_RELATIVE_TO_ABSOLUTE ? '' : HTML_PATH_UPLOADS_PAGES . PAGE_IMAGES_KEY . '/');
    define('PAGE_IMAGES_URL', IMAGE_RELATIVE_TO_ABSOLUTE ? '' : DOMAIN_UPLOADS_PAGES . PAGE_IMAGES_KEY . '/');
    define('PAGE_THUMBNAILS_DIRECTORY', PATH_UPLOADS_PAGES . PAGE_IMAGES_KEY . DS . 'thumbnails' . DS);
    define('PAGE_THUMBNAILS_HTML', HTML_PATH_UPLOADS_PAGES . PAGE_IMAGES_KEY . '/thumbnails/');
    define('PAGE_THUMBNAILS_URL', DOMAIN_UPLOADS_PAGES . PAGE_IMAGES_KEY . '/thumbnails/');
  } else {
    define('PAGE_IMAGES_DIRECTORY', IMAGE_RELATIVE_TO_ABSOLUTE ? '' : HTML_PATH_UPLOADS);
    define('PAGE_IMAGES_URL', IMAGE_RELATIVE_TO_ABSOLUTE ? '' : DOMAIN_UPLOADS);
    define('PAGE_THUMBNAILS_DIRECTORY', PATH_UPLOADS_THUMBNAILS);
    define('PAGE_THUMBNAILS_HTML', HTML_PATH_UPLOADS_THUMBNAILS);
    define('PAGE_THUMBNAILS_URL', DOMAIN_UPLOADS_THUMBNAILS);
  }
  return true;
}

// Bind UUIDs prepared by the new-content screen to the authenticated session.
// Without this, an author could use arbitrary, unassigned UUIDs to create
// orphan media directories and consume disk space.
function registerNewPageUuid($uuid)
{
  if (!isValidPageUuid($uuid) || !Session::started()) return false;
  $now = time();
  $issued = Session::get('newPageUuids');
  $issued = is_array($issued) ? $issued : array();
  foreach ($issued as $key => $createdAt) {
    if (!isValidPageUuid($key) || !is_int($createdAt) || ($now - $createdAt) > 7200) {
      unset($issued[$key]);
    }
  }
  while (count($issued) >= 20) {
    array_shift($issued);
  }
  $issued[$uuid] = $now;
  return Session::set('newPageUuids', $issued);
}

function consumeNewPageUuid($uuid)
{
  if (!isValidPageUuid($uuid) || !Session::started()) return false;
  $issued = Session::get('newPageUuids');
  if (!is_array($issued) || !array_key_exists($uuid, $issued)) return false;
  unset($issued[$uuid]);
  return Session::set('newPageUuids', $issued);
}

function isIssuedNewPageUuid($uuid)
{
  if (!isValidPageUuid($uuid) || !Session::started()) return false;
  $issued = Session::get('newPageUuids');
  if (!is_array($issued) || !isset($issued[$uuid]) || !is_int($issued[$uuid])) return false;
  return (time() - $issued[$uuid]) <= 7200;
}

// Editors and administrators can manage all page media. Authors can manage
// their own page or an as-yet unassigned UUID generated for a new page.
function canManagePageMedia($uuid)
{
  global $login;
  global $pages;


  if (!isValidPageUuid($uuid)) {
    return false;
  }
  $pageKey = $pages->getByUUID($uuid);
  if ($pageKey === false) {
    return isIssuedNewPageUuid($uuid);
  }
  if (checkRole(array('admin', 'editor'), false)) {
    return true;
  }
  if (!checkRole(array('author'), false)) {
    return false;
  }
  return isset($pages->db[$pageKey]['username']) &&
    $pages->db[$pageKey]['username'] === $login->username();
}

function brendyIsServerControlFilename($filename)
{
  if (!is_string($filename) || $filename === '' || basename($filename) !== $filename) return true;
  return in_array(strtolower($filename), array('.htaccess', '.user.ini', 'php.ini', 'web.config'), true);
}

function brendyHasDangerousExecutableFilename($filename)
{
  if (!is_string($filename) || $filename === '' || strlen($filename) > 255 ||
      basename($filename) !== $filename || strpos($filename, "\0") !== false ||
      preg_match('/[\x00-\x1F\x7F]/', $filename)) return true;
  // Apache mod_mime can associate handlers/types with any extension segment,
  // not only the final suffix. Reject executable/renderable segments anywhere.
  return preg_match('/(?:^|\.)(?:php[0-9]*|pht|phtml|phar|phps|inc|module|install|cgi|fcgi|pl|py|sh|shtml|html?|svgz?)(?:\.|$)/iD', $filename) === 1;
}

function brendySanitizeUploadedFilename($filename, $fallbackStem = 'file', $maxStemLength = 150)
{
  if (!is_string($filename) || strlen($filename) < 1 || strlen($filename) > 255 ||
      basename($filename) !== $filename || strpos($filename, '/') !== false ||
      strpos($filename, '\\') !== false || preg_match('/[\x00-\x1F\x7F]/', $filename) ||
      brendyHasDangerousExecutableFilename($filename)) {
    return false;
  }

  $extension = Text::lowercase(Filesystem::extension($filename));
  if ($extension === '' || strlen($extension) > 20 || preg_match('/^[a-z0-9]+$/D', $extension) !== 1) return false;

  $fallbackStem = is_string($fallbackStem) ? strtolower(trim($fallbackStem)) : 'file';
  if ($fallbackStem === '' || strlen($fallbackStem) > 32 || preg_match('/^[a-z0-9_-]+$/D', $fallbackStem) !== 1) {
    $fallbackStem = 'file';
  }
  $maxStemLength = max(1, min(180, (int)$maxStemLength));

  $stem = Text::removeSpecialCharacters(pathinfo($filename, PATHINFO_FILENAME), '-');
  $stem = Text::removeSpaces(Text::removeQuotes($stem), '-');
  $stem = trim($stem, " .-_\t\n\r\0\x0B");
  $stem = mb_substr($stem, 0, $maxStemLength, CHARSET);
  $stem = rtrim($stem, " .-_\t\n\r\0\x0B");
  if ($stem === '') $stem = $fallbackStem;

  $safe = $stem . '.' . $extension;
  if (strlen($safe) > 220 || $safe[0] === '.' || basename($safe) !== $safe ||
      strpos($safe, '/') !== false || strpos($safe, '\\') !== false ||
      brendyHasDangerousExecutableFilename($safe)) {
    return false;
  }
  return $safe;
}

function brendyAllowedUploadDirectory($directory)
{
  if (!is_string($directory) || $directory === '' || strpos($directory, "\0") !== false ||
      !is_dir($directory) || is_link($directory)) return false;
  $parent = realpath($directory);
  if ($parent === false || !is_dir($parent)) return false;
  foreach (array(PATH_TMP, PATH_UPLOADS) as $root) {
    $realRoot = realpath($root);
    if ($realRoot !== false && ($parent === $realRoot || strpos($parent, $realRoot . DS) === 0)) {
      return $parent;
    }
  }
  return false;
}

function moveUploadedFileSafely($temporaryFile, $destination)
{
  if (!is_string($temporaryFile) || !is_string($destination) || $destination === '' ||
      strpos($destination, "\0") !== false || !is_uploaded_file($temporaryFile) ||
      file_exists($destination) || is_link($destination)) {
    return false;
  }
  if (brendyHasDangerousExecutableFilename(basename($destination))) return false;
  $parent = brendyAllowedUploadDirectory(dirname($destination));
  if ($parent === false) return false;

  // nextFilename() is advisory only: another request can create the same target
  // between its existence check and this commit. move_uploaded_file() overwrites
  // an existing destination, so publishing directly could silently replace a
  // concurrent upload. First move the PHP upload into an unpredictable file in
  // the final directory, then promote it through Filesystem::mv(), whose regular
  // file path is explicitly no-clobber (hard-link or exclusive-copy fallback).
  $staging = Filesystem::temporaryFile($parent, '.brendy-upload-', 0600);
  if ($staging === false) return false;
  if (!@move_uploaded_file($temporaryFile, $staging)) {
    Filesystem::rmfile($staging);
    return false;
  }
  if (!is_file($staging) || is_link($staging) || !Filesystem::mv($staging, $destination)) {
    if (is_file($staging) && !is_link($staging)) Filesystem::rmfile($staging);
    return false;
  }
  return is_file($destination) && !is_link($destination);
}

/**
 * Store a PHP upload under the next available safe name. The uploaded bytes are
 * moved into one unpredictable same-directory staging file once, then a bounded
 * no-clobber retry chooses the final filename without reopening PHP's temp file.
 *
 * @return string|false Final basename, or false on failure.
 */
function moveUploadedFileUniquely($temporaryFile, $preferredFilename, $directory, $maxAttempts = 16)
{
  if (!is_string($temporaryFile) || !is_string($preferredFilename) || !is_int($maxAttempts) ||
      $maxAttempts < 1 || $maxAttempts > 128 || basename($preferredFilename) !== $preferredFilename ||
      strlen($preferredFilename) < 1 || strlen($preferredFilename) > 255 ||
      strpos($preferredFilename, "\0") !== false || !is_uploaded_file($temporaryFile) ||
      brendyHasDangerousExecutableFilename($preferredFilename)) return false;

  $parent = brendyAllowedUploadDirectory($directory);
  if ($parent === false) return false;
  $staging = Filesystem::temporaryFile($parent, '.brendy-upload-', 0600);
  if ($staging === false) return false;
  if (!@move_uploaded_file($temporaryFile, $staging)) {
    Filesystem::rmfile($staging);
    return false;
  }

  $committed = Filesystem::moveToUniqueFilename($staging, $preferredFilename, $parent, $maxAttempts);
  if (!is_string($committed)) {
    if (is_file($staging) && !is_link($staging)) Filesystem::rmfile($staging);
    return false;
  }
  return basename($committed);
}

