<?php defined('BRENDY') or die('Brendy CMS.');
// Re-index database of categories
// If you create/edit/remove a page is necessary regenerate the database of categories
function reindexCategories()
{
  global $categories;
  return $categories->reindex();
}

// Re-index database of tags
// If you create/edit/remove a page is necessary regenerate the database of tags
function reindexTags()
{
  global $tags;
  return $tags->reindex();
}

// Keep generated plugin artifacts and taxonomy indexes synchronized after one
// committed page mutation. Lifecycle hooks are isolated by Theme::plugins(), so
// a misbehaving extension cannot inject output into redirects/AJAX responses.
function refreshContentDerivedState($pluginHook, $pageKey = null)
{
  if (!is_string($pluginHook) || !in_array($pluginHook, array('afterPageCreate', 'afterPageModify', 'afterPageDelete'), true) ||
      ($pageKey !== null && (!is_string($pageKey) || $pageKey === ''))) return false;

  // Taxonomy indexes are dependencies of generated public artifacts (notably
  // Sitemap). Rebuild them first so lifecycle plugins never regenerate from the
  // previous category/tag membership after the page row is already committed.
  $categoriesOk = reindexCategories();
  $tagsOk = reindexTags();
  if (!$categoriesOk || !$tagsOk) {
    Log::set(__METHOD__ . LOG_SEP . 'Content committed, but taxonomy indexes need rebuilding.', LOG_TYPE_ERROR);
  }
  $hookOk = Theme::plugins($pluginHook, $pageKey === null ? array() : array($pageKey));
  return $hookOk !== false && $categoriesOk && $tagsOk;
}

// Publish due scheduled pages under the same transaction boundary as ordinary
// create/edit/delete operations. Without this lock a scheduler request could
// regenerate Search/Sitemap from a stale Pages object after a newer edit had
// already committed. The read-only preflight avoids locking normal requests.
function publishScheduledContent()
{
  global $pages, $syslog;
  if (!is_object($pages) || !method_exists($pages, 'hasPublishableScheduledPages') ||
      !$pages->hasPublishableScheduledPages()) return false;

  $outermost = contentMutationLockDepth() === 0;
  if (!acquireContentMutationLock()) return false;
  try {
    if ($outermost) refreshContentMutationState();
    if (!$pages->hasPublishableScheduledPages() || !$pages->scheduler()) return false;

    refreshContentDerivedState('afterPageCreate');
    if (isset($syslog) && is_object($syslog)) {
      $syslog->add(array(
        'dictionaryKey' => 'content-published-from-scheduler',
        'notes' => ''
      ));
    }
    return true;
  } finally {
    releaseContentMutationLock();
  }
}

// Change the public/content type of a complete page subtree under the same
// mutation lock used by create/edit/delete operations. This closes the gap where
// the AJAX type switch updated DB_PAGES but left Search/Sitemap/taxonomies stale.
function changePageType($key, $newType, $actorUsername = null)
{
  $outermost = contentMutationLockDepth() === 0;
  if (!acquireContentMutationLock()) return false;
  try {
    if ($outermost) refreshContentMutationState();
    return changePageTypeUnlocked($key, $newType, $actorUsername);
  } finally {
    releaseContentMutationLock();
  }
}

function changePageTypeUnlocked($key, $newType, $actorUsername = null)
{
  global $pages, $users, $syslog;
  $allowed = array('published', 'sticky', 'static', 'draft');
  if (!is_string($key) || !is_string($newType) || !isValidPageKey($key) || !in_array($newType, $allowed, true) ||
      ($actorUsername !== null && (!is_string($actorUsername) || $actorUsername === ''))) return false;

  $resolvedUsername = $actorUsername !== null ? $actorUsername : Session::get('username');
  if (!is_string($resolvedUsername) || $resolvedUsername === '') return false;
  $actor = $users->getUserDB($resolvedUsername);
  $role = is_array($actor) && isset($actor['role']) && is_string($actor['role']) ? $actor['role'] : '';
  if (!in_array($role, array('admin', 'editor', 'author'), true) || !$pages->exists($key)) return false;

  $row = $pages->getPageDB($key);
  $currentType = is_array($row) && isset($row['type']) && is_string($row['type']) ? $row['type'] : '';
  if (!in_array($currentType, $allowed, true)) return false;
  $subtree = array_merge(array($key), $pages->getDescendants($key));
  if ($role === 'author') {
    foreach ($subtree as $affectedKey) {
      $affectedRow = $pages->getPageDB($affectedKey);
      if (!is_array($affectedRow) || !isset($affectedRow['username']) || !is_string($affectedRow['username']) ||
          $affectedRow['username'] !== $resolvedUsername) return false;
    }
  }

  // Čak i nepromijenjen status zahtijeva autorizaciju cijelog podstabla.
  if ($currentType === $newType) return 0;

  // Nemoj implicitno objaviti automatski nacrt ili zakazanu podstranicu.
  foreach ($subtree as $affectedKey) {
    $affectedRow = $pages->getPageDB($affectedKey);
    if (!is_array($affectedRow) || !in_array($affectedRow['type'] ?? null, $allowed, true)) return false;
  }
  $affected = $pages->setTypeForSubtree($key, $newType);
  if ($affected === false) return false;

  refreshContentDerivedState('afterPageModify', $key);
  if (!brendyReconcileSitePageReferences()) {
    Log::set(__METHOD__ . LOG_SEP . 'Page type changed but Homepage/404 references could not be reconciled.', LOG_TYPE_ERROR);
  }
  if (isset($syslog) && is_object($syslog)) {
    $syslog->add(array(
      'dictionaryKey' => 'content-edited',
      'notes' => $key . ' [' . $newType . ']',
      'username' => $actorUsername
    ));
  }
  return (int)$affected;
}

