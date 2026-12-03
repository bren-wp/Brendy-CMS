<?php defined('BRENDY') or die('Brendy CMS.');
function contentMutationLockDepth()
{
  return isset($GLOBALS['_brendyContentMutationDepth']) ? (int)$GLOBALS['_brendyContentMutationDepth'] : 0;
}

// Serialize operations that change both page files and JSON indexes. The lock
// is request-reentrant because successful create/edit operations may remove an
// autosave through the same public helper.
function acquireContentMutationLock()
{
  $depth = contentMutationLockDepth();
  if ($depth > 0 && isset($GLOBALS['_brendyContentMutationHandle']) &&
      is_resource($GLOBALS['_brendyContentMutationHandle'])) {
    $GLOBALS['_brendyContentMutationDepth'] = $depth + 1;
    return true;
  }
  if ((!Filesystem::directoryExists(PATH_TMP) && !Filesystem::mkdir(PATH_TMP, true)) || is_link(PATH_TMP)) return false;
  $path = PATH_TMP . 'sadrzaj-mutation.lock';
  $handle = Filesystem::acquireLock($path, LOCK_EX, 0600);
  if ($handle === false) return false;
  $GLOBALS['_brendyContentMutationHandle'] = $handle;
  $GLOBALS['_brendyContentMutationDepth'] = 1;
  return true;
}

function releaseContentMutationLock()
{
  $depth = contentMutationLockDepth();
  if ($depth > 1) {
    $GLOBALS['_brendyContentMutationDepth'] = $depth - 1;
    return true;
  }
  $handle = isset($GLOBALS['_brendyContentMutationHandle']) ? $GLOBALS['_brendyContentMutationHandle'] : null;
  if (is_resource($handle)) Filesystem::releaseLock($handle);
  unset($GLOBALS['_brendyContentMutationHandle'], $GLOBALS['_brendyContentMutationDepth']);
  return true;
}

// A request may have waited for another writer after loading its databases.
// Refresh the shared objects while holding the outermost mutation lock so the
// operation starts from the latest committed state.
function refreshContentMutationState()
{
  global $pages, $categories, $tags, $users;
  if (contentMutationLockDepth() !== 1) return true;
  $pages = new Pages();
  $categories = new Categories();
  $tags = new Tags();
  $users = new Users();
  return true;
}


// Stable fingerprint for optimistic editing. The value is not an authorization
// token; it only detects that an editor form was opened before a newer save.
function pageVersionFingerprint($key, $row)
{
  if (!is_string($key) || !is_array($row)) return '';
  $parts = array(
    $key,
    isset($row['uuid']) && is_string($row['uuid']) ? $row['uuid'] : '',
    isset($row['dateModified']) && is_string($row['dateModified']) ? $row['dateModified'] : '',
    isset($row['contentHash']) && is_string($row['contentHash']) && preg_match('/^[a-f0-9]{64}$/iD', $row['contentHash']) === 1
      ? strtolower($row['contentHash'])
      : (isset($row['md5file']) && is_string($row['md5file']) ? $row['md5file'] : ''),
    isset($row['type']) && is_string($row['type']) ? $row['type'] : '',
    isset($row['position']) && is_int($row['position']) ? (string)$row['position'] : ''
  );
  return hash('sha256', implode("\n", $parts));
}



// Upgrade legacy page checksums to SHA-256. The legacy md5file field remains
// for backwards compatibility with older extensions, while contentHash is the
// canonical integrity value used by new Brendy releases.
function migratePageContentHashes()
{
  global $pages;
  $outermost = contentMutationLockDepth() === 0;
  if (!acquireContentMutationLock()) return false;
  try {
    if ($outermost) refreshContentMutationState();
    if (!isset($pages) || !$pages instanceof Pages || !is_array($pages->db)) return false;
    $changed = false;
    $checked = 0;
    foreach ($pages->db as $key => $row) {
      if (++$checked > 50000 || !is_string($key) || !is_array($row)) return false;
      $existing = isset($row['contentHash']) && is_string($row['contentHash']) ? strtolower($row['contentHash']) : '';
      if (preg_match('/^[a-f0-9]{64}$/D', $existing) === 1) continue;
      if (!isValidPageKey($key)) return false;
      $path = PATH_PAGES . $key . DS . FILENAME;
      if (!is_file($path) || is_link($path) || !is_readable($path)) return false;
      $size = @filesize($path);
      if (!is_int($size) || $size < 0 || $size > BRENDY_MAX_CONTENT_BYTES) return false;
      $hash = Filesystem::hashFileBounded($path, 'sha256', BRENDY_MAX_CONTENT_BYTES, 0, $size);
      if (!is_string($hash) || preg_match('/^[a-f0-9]{64}$/D', $hash) !== 1) return false;
      $pages->db[$key]['contentHash'] = $hash;
      $changed = true;
    }
    if (!$changed) return true;
    return $pages->save();
  } finally {
    releaseContentMutationLock();
  }
}

function ensureRevisionStorage()
{
  if ((!is_dir(PATH_REVISIONS) && !Filesystem::mkdir(PATH_REVISIONS, true)) || is_link(PATH_REVISIONS)) return false;
  $denyAll = '<IfModule mod_authz_core.c>' . PHP_EOL . 'Require all denied' . PHP_EOL . '</IfModule>' . PHP_EOL .
    '<IfModule !mod_authz_core.c>' . PHP_EOL . 'Order allow,deny' . PHP_EOL . 'Deny from all' . PHP_EOL . '</IfModule>' . PHP_EOL;
  return writeBrendyProtectionFile(PATH_REVISIONS . '.htaccess', $denyAll);
}

function createPageRevision($key, $actorUsername = null, $reason = 'edit')
{
  global $pages;
  if (!is_string($key) || $key === '' || !is_string($reason) || strlen($reason) > 40 ||
      ($actorUsername !== null && !is_string($actorUsername))) return false;
  $row = $pages->getPageDB($key);
  if (!is_array($row) || !isset($row['uuid'], $row['type']) || !is_string($row['uuid']) ||
      !is_string($row['type']) || $row['type'] === 'autosave' ||
      preg_match('/^[a-f0-9]{32}$/iD', $row['uuid']) !== 1) return false;
  if (!ensureRevisionStorage()) return false;

  $contentPath = PATH_PAGES . $key . DS . FILENAME;
  $content = Filesystem::readFileBounded($contentPath, BRENDY_MAX_CONTENT_BYTES, 0);
  if (!is_string($content)) return false;

  $uuidDirectory = PATH_REVISIONS . strtolower($row['uuid']) . DS;
  if ((!is_dir($uuidDirectory) && !Filesystem::mkdir($uuidDirectory, true)) || is_link($uuidDirectory)) return false;
  $id = Date::current('YmdHis') . '-' . bin2hex(random_bytes(6));
  $stage = $uuidDirectory . '.stage-' . bin2hex(random_bytes(8));
  $final = $uuidDirectory . $id;
  if (file_exists($final) || is_link($final) || !Filesystem::mkdir($stage, true)) return false;

  $safeFields = array('title','description','tags','type','date','position','coverImage','category','allowComments',
    'template','noindex','nofollow','noarchive','custom');
  $fields = array();
  foreach ($safeFields as $field) {
    if (array_key_exists($field, $row)) $fields[$field] = $row[$field];
  }
  $metadata = array(
    'id' => $id,
    'pageKey' => $key,
    'uuid' => strtolower($row['uuid']),
    'title' => isset($row['title']) && is_string($row['title']) ? $row['title'] : $key,
    'createdAt' => Date::current(DB_DATE_FORMAT),
    'actor' => is_string($actorUsername) && $actorUsername !== '' ? $actorUsername : (string)Session::get('username'),
    'reason' => preg_replace('/[^a-z0-9_-]/i', '', $reason),
    'contentBytes' => strlen($content),
    'contentSha256' => hash('sha256', $content),
    'fields' => $fields
  );
  try {
    $metadataJson = json_encode($metadata, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
  } catch (JsonException $e) {
    Filesystem::deleteRecursive($stage);
    return false;
  }
  if (!Filesystem::atomicWrite($stage . DS . 'content.txt', $content, 0600) ||
      !Filesystem::atomicWrite($stage . DS . 'metadata.json', $metadataJson, 0600) ||
      !Filesystem::mv($stage, $final)) {
    if (is_dir($stage)) Filesystem::deleteRecursive($stage);
    return false;
  }
  @chmod($final, 0700);

  // Keep only the newest revisions for this page.
  $entries = glob($uuidDirectory . '*', GLOB_ONLYDIR);
  if (is_array($entries)) {
    $entries = array_values(array_filter($entries, static function ($path) use ($uuidDirectory) {
      return is_string($path) && !is_link($path) && strpos(basename($path), '.stage-') !== 0 &&
        preg_match('/^[0-9]{14}-[a-f0-9]{12}$/D', basename($path)) === 1;
    }));
    rsort($entries, SORT_STRING);
    foreach (array_slice($entries, max(1, (int)CONTENT_REVISION_RETENTION)) as $old) {
      Filesystem::deleteRecursive($old);
    }
  }
  return $id;
}

function listPageRevisions($uuid, $limit = 20)
{
  if (!is_string($uuid) || preg_match('/^[a-f0-9]{32}$/iD', $uuid) !== 1) return array();
  $limit = max(1, min((int)CONTENT_REVISION_RETENTION, (int)$limit));
  $directory = PATH_REVISIONS . strtolower($uuid) . DS;
  if (!is_dir($directory) || is_link($directory)) return array();
  $entries = glob($directory . '*', GLOB_ONLYDIR);
  if (!is_array($entries)) return array();
  rsort($entries, SORT_STRING);
  $result = array();
  foreach ($entries as $path) {
    $id = basename($path);
    if (count($result) >= $limit || is_link($path) || preg_match('/^[0-9]{14}-[a-f0-9]{12}$/D', $id) !== 1) continue;
    $metaPath = $path . DS . 'metadata.json';
    $raw = Filesystem::readFileBounded($metaPath, 262144, 2);
    if (!is_string($raw)) continue;
    try { $meta = json_decode($raw, true, 64, JSON_THROW_ON_ERROR); } catch (JsonException $e) { continue; }
    if (!is_array($meta) || !isset($meta['id'], $meta['uuid']) || !is_string($meta['id']) ||
        !is_string($meta['uuid']) || !hash_equals(strtolower($uuid), strtolower($meta['uuid'])) ||
        !hash_equals($id, $meta['id'])) continue;
    $result[] = $meta;
  }
  return $result;
}

function loadPageRevision($uuid, $revisionId)
{
  if (!is_string($uuid) || preg_match('/^[a-f0-9]{32}$/iD', $uuid) !== 1 || !is_string($revisionId) ||
      preg_match('/^[0-9]{14}-[a-f0-9]{12}$/D', $revisionId) !== 1) return false;
  $directory = PATH_REVISIONS . strtolower($uuid) . DS . $revisionId;
  if (!is_dir($directory) || is_link($directory)) return false;
  $metaPath = $directory . DS . 'metadata.json';
  $contentPath = $directory . DS . 'content.txt';
  $raw = Filesystem::readFileBounded($metaPath, 262144, 2);
  $content = Filesystem::readFileBounded($contentPath, BRENDY_MAX_CONTENT_BYTES, 0);
  if (!is_string($raw) || !is_string($content)) return false;
  try { $meta = json_decode($raw, true, 64, JSON_THROW_ON_ERROR); } catch (JsonException $e) { return false; }
  if (!is_array($meta) || !isset($meta['id'], $meta['uuid'], $meta['contentSha256'], $meta['fields']) ||
      !is_string($meta['id']) || !hash_equals($revisionId, $meta['id']) || !is_string($meta['uuid']) ||
      !hash_equals(strtolower($uuid), strtolower($meta['uuid'])) || !is_string($meta['contentSha256']) ||
      !hash_equals($meta['contentSha256'], hash('sha256', $content)) || !is_array($meta['fields'])) return false;
  return array('metadata' => $meta, 'content' => $content);
}

function restorePageRevision($key, $revisionId, $actorUsername = null)
{
  global $pages, $syslog;
  if (!is_string($key) || $key === '' || !is_string($revisionId)) return false;
  $outermost = contentMutationLockDepth() === 0;
  if (!acquireContentMutationLock()) return false;
  try {
    if ($outermost) refreshContentMutationState();
    $row = $pages->getPageDB($key);
    if (!is_array($row) || !isset($row['uuid']) || !is_string($row['uuid'])) return false;
    $revision = loadPageRevision($row['uuid'], $revisionId);
    if (!is_array($revision)) return false;
    $fields = $revision['metadata']['fields'];
    $args = array('key' => $key, 'uuid' => $row['uuid'], 'content' => $revision['content']);
    foreach (array('title','description','tags','type','date','position','coverImage','category','allowComments',
      'template','noindex','nofollow','noarchive','custom') as $field) {
      if (!array_key_exists($field, $fields)) continue;
      if ($field === 'tags' && is_array($fields[$field])) {
        $args[$field] = implode(',', array_values(array_filter($fields[$field], 'is_string')));
      } else {
        $args[$field] = $fields[$field];
      }
    }
    // Save the current state before replacing it, then avoid a duplicate snapshot
    // inside editPageUnlocked().
    if (createPageRevision($key, $actorUsername, 'before-restore') === false) {
      Log::set('Function restorePageRevision()' . LOG_SEP . 'Unable to preserve current version before restore.', LOG_TYPE_ERROR);
      return false;
    }
    $GLOBALS['_brendySkipRevisionCapture'] = true;
    try {
      $result = editPageUnlocked($args, $actorUsername);
    } finally {
      unset($GLOBALS['_brendySkipRevisionCapture']);
    }
    if ($result !== false) {
      $syslog->add(array('dictionaryKey' => 'revision-restored', 'notes' => $revisionId, 'username' => $actorUsername));
    }
    return $result;
  } finally {
    releaseContentMutationLock();
  }
}

