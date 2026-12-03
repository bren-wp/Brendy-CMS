<?php defined('BRENDY') or die('Brendy CMS.');
/*
	Create a new page

	The array $args support all the keys from variable $dbFields of the class pages.class.php
	If you don't pass all the keys, the default values are used, the default values are from $dbFields in the class pages.class.php
*/
function createPage($args, $actorUsername = null)
{
  $outermost = contentMutationLockDepth() === 0;
  if (!acquireContentMutationLock()) return false;
  try {
    if ($outermost) refreshContentMutationState();
    return createPageUnlocked($args, $actorUsername);
  } finally {
    releaseContentMutationLock();
  }
}

function createPageUnlocked($args, $actorUsername = null)
{
  global $pages;
	global $users;
  global $syslog;
  global $L;
	if (!is_array($args)) {
		return false;
	}
	if ($actorUsername !== null && (!is_string($actorUsername) || $actorUsername === '')) return false;
	$resolvedUsername = $actorUsername !== null ? $actorUsername : Session::get('username');
	if (!is_string($resolvedUsername) || $resolvedUsername === '') {
		Log::set('Function createPage()' . LOG_SEP . 'Empty username.', LOG_TYPE_ERROR);
		return false;
	}
	$actor = $users->getUserDB($resolvedUsername);
	$actorRole = is_array($actor) && isset($actor['role']) && is_string($actor['role']) ? $actor['role'] : '';
	if (!in_array($actorRole, array('admin', 'editor', 'author'), true)) return false;
	if ($actorRole === 'author' && isset($args['parent']) && is_string($args['parent']) && $args['parent'] !== '') {
		$parentRow = $pages->getPageDB($args['parent']);
		if (!is_array($parentRow) || !isset($parentRow['username']) ||
			!is_string($parentRow['username']) || $parentRow['username'] !== $resolvedUsername) return false;
	}
	$autosaveKeyToDelete = false;
	$isAutosaveMutation = isset($args['type']) && $args['type'] === 'autosave';

	// Check whether an owned autosave exists. Keep it until the permanent page
	// has been saved successfully so a storage failure cannot destroy recovery
	// content.
  if (isset($args['uuid'])) {
		if (!is_string($args['uuid'])) {
			return false;
		}
		if ($isAutosaveMutation) {
			if (preg_match('/^autosave-([a-f0-9]{32})$/iD', $args['uuid'], $matches) !== 1) {
				return false;
			}
			if ($actorUsername === null && !isIssuedNewPageUuid($matches[1])) {
				$originalKey = $pages->getByUUID($matches[1]);
				$originalRow = $originalKey !== false ? $pages->getPageDB($originalKey) : false;
				$sessionRole = Session::get('role');
				if (!is_array($originalRow) ||
					(!in_array($sessionRole, array('admin', 'editor'), true) &&
					 (!isset($originalRow['username']) || $originalRow['username'] !== $resolvedUsername))) {
					return false;
				}
			}
		} else {
			if (!isValidPageUuid($args['uuid']) || ($actorUsername === null && !isIssuedNewPageUuid($args['uuid']))) {
				return false;
			}
			$autosaveKey = $pages->getByUUID('autosave-' . $args['uuid']);
			if ($autosaveKey !== false) {
				$autosaveRow = $pages->getPageDB($autosaveKey);
				if (!is_array($autosaveRow) || !isset($autosaveRow['username']) ||
					$autosaveRow['username'] !== $resolvedUsername) {
					return false;
				}
				$autosaveKeyToDelete = $autosaveKey;
			}
		}
  }

  // The user is always the one logged
	$args['username'] = $resolvedUsername;

  $key = $pages->add($args);
  if ($key !== false && $key !== '') {
	if ($autosaveKeyToDelete !== false) {
		if (deletePage($autosaveKeyToDelete, $resolvedUsername)) {
			Log::set('Function createPage()' . LOG_SEP . 'Owned autosave deleted after page creation.', LOG_TYPE_INFO);
		} else {
			Log::set('Function createPage()' . LOG_SEP . 'Page created, but the old autosave could not be removed.', LOG_TYPE_ERROR);
		}
	}
    if (!$isAutosaveMutation) {
      refreshContentDerivedState('afterPageCreate', $key);

      // Autosave is private recovery state, not a public content event.
      $syslog->add(array(
        'dictionaryKey' => 'new-content-created',
        'notes' => (isset($args['title']) && is_string($args['title']) && $args['title'] !== '' ? $args['title'] : $key),
        'username' => $actorUsername
      ));
    }

    return $key;
  }

  Log::set('Function createNewPage()' . LOG_SEP . 'Error occurred when trying to create the page', LOG_TYPE_ERROR);
  return false;
}

function brendyReconcileSitePageReferences()
{
  global $site, $pages;
  if (!isset($site, $pages) || !is_object($site) || !is_object($pages)) return false;
  $changes = array();
  $homepage = $site->homepage();
  if ($homepage !== false && !$pages->isPubliclyAccessible($homepage)) $changes['homepage'] = '';
  $notFound = $site->pageNotFound();
  if (is_string($notFound) && $notFound !== '' && !$pages->isPubliclyAccessible($notFound)) $changes['pageNotFound'] = '';
  return empty($changes) ? true : $site->set($changes);
}

function brendyRemapPageReference($reference, $oldRoot, $newRoot)
{
  if (!is_string($reference) || !is_string($oldRoot) || !is_string($newRoot) ||
      $reference === '' || $oldRoot === '' || $newRoot === '') return $reference;
  if ($reference === $oldRoot) return $newRoot;
  $prefix = $oldRoot . '/';
  if (Text::startsWith($reference, $prefix)) return $newRoot . substr($reference, strlen($oldRoot));
  return $reference;
}

function editPage($args, $actorUsername = null)
{
  $outermost = contentMutationLockDepth() === 0;
  if (!acquireContentMutationLock()) return false;
  try {
    if ($outermost) refreshContentMutationState();
    return editPageUnlocked($args, $actorUsername);
  } finally {
    releaseContentMutationLock();
  }
}

function editPageUnlocked($args, $actorUsername = null)
{
  global $pages;
  global $users;
  global $site;
  global $syslog;
	if (!is_array($args) || !isset($args['key']) || !is_string($args['key'])) {
		return false;
	}
	if ($actorUsername !== null && (!is_string($actorUsername) || $actorUsername === '')) return false;
	$resolvedUsername = $actorUsername !== null ? $actorUsername : Session::get('username');
	if (!is_string($resolvedUsername) || $resolvedUsername === '') return false;
	$actor = $users->getUserDB($resolvedUsername);
	$actorRole = is_array($actor) && isset($actor['role']) && is_string($actor['role']) ? $actor['role'] : '';
	if (!in_array($actorRole, array('admin', 'editor', 'author'), true)) return false;
	$autosaveKeyToDelete = false;

  // Check if the key is not empty
  if ($args['key'] === '') {
    Log::set('Function editPage()' . LOG_SEP . 'Empty key.', LOG_TYPE_ERROR);
    return false;
  }

  // Check if the page key exist
  if (!$pages->exists($args['key'])) {
    Log::set('Function editPage()' . LOG_SEP . 'Page key does not exist, ' . $args['key'], LOG_TYPE_ERROR);
    return false;
  }
	$currentRow = $pages->getPageDB($args['key']);
	if (!is_array($currentRow) || !isset($currentRow['username']) || !is_string($currentRow['username']) ||
		($actorRole === 'author' && $currentRow['username'] !== $resolvedUsername)) return false;
	$currentType = isset($currentRow['type']) && is_string($currentRow['type']) ? $currentRow['type'] : '';
	$isAutosaveMutation = $currentType === 'autosave';
	if (isset($args['contentVersion']) && !$isAutosaveMutation) {
		if (!is_string($args['contentVersion']) || preg_match('/^[a-f0-9]{64}$/iD', $args['contentVersion']) !== 1 ||
			!hash_equals(pageVersionFingerprint($args['key'], $currentRow), strtolower($args['contentVersion']))) {
			global $L;
			Alert::set($L->g('This content was changed in another session. Reload the page before saving again.'), ALERT_STATUS_FAIL);
			return false;
		}
	}
	if ($actorRole === 'author' && isset($args['parent']) && is_string($args['parent']) && $args['parent'] !== '') {
		$parentRow = $pages->getPageDB($args['parent']);
		if (!is_array($parentRow) || !isset($parentRow['username']) ||
			!is_string($parentRow['username']) || $parentRow['username'] !== $resolvedUsername) return false;
	}
	// Page ownership is immutable through the general edit endpoint. Dedicated
	// user-transfer operations are the only supported way to reassign content.
	$args['username'] = $currentRow['username'];

  // Validate the submitted UUID against the target before deleting an
  // autosave. Previously a crafted edit could delete another page's preview
  // even though the subsequent page edit itself failed.
  if (isset($args['uuid'])) {
	if (!is_string($args['uuid'])) return false;
	if (!is_array($currentRow) || !isset($currentRow['uuid']) ||
		!is_string($currentRow['uuid']) || !hash_equals($currentRow['uuid'], $args['uuid'])) {
		return false;
	}
	if (strpos($args['uuid'], 'autosave-') !== 0) {
		$autosaveKey = $pages->getByUUID('autosave-' . $args['uuid']);
		if ($autosaveKey !== false) {
			$autosaveRow = $pages->getPageDB($autosaveKey);
			if (!is_array($autosaveRow) || !isset($autosaveRow['username']) ||
				$autosaveRow['username'] !== $resolvedUsername) {
				return false;
			}
			$autosaveKeyToDelete = $autosaveKey;
		}
	}
  }

  // Predict a possible root/subtree key change before committing the page edit.
  // Homepage and custom-404 references are stored by page key, so a rename or
  // move must update those references in the same mutation workflow.
  $oldKey = $args['key'];
  $slash = strrpos($oldKey, '/');
  $currentParent = $slash === false ? '' : substr($oldKey, 0, $slash);
  $currentSlug = $slash === false ? $oldKey : substr($oldKey, $slash + 1);
  $requestedParent = array_key_exists('parent', $args) ? $args['parent'] : $currentParent;
  $requestedSlug = (!array_key_exists('slug', $args) || $args['slug'] === '') ? $currentSlug : $args['slug'];
  if (!is_string($requestedParent) || !is_string($requestedSlug)) return false;
  $predictedKey = $pages->generateKey($requestedSlug, $requestedParent, false, $oldKey);
  if (!is_string($predictedKey) || $predictedKey === '') return false;

  // Uređivanje roditelja može promijeniti tip i URL svakog potomka,
  // uključujući naslijeđeni tip i automatsko zakazivanje. Autor ne smije
  // mijenjati podstablo u kojem postoje zapisi drugog vlasnika.
  if ($actorRole === 'author') {
    foreach ($pages->getDescendants($oldKey) as $descendantKey) {
      $descendant = $pages->getPageDB($descendantKey);
      if (!is_array($descendant) || ($descendant['username'] ?? null) !== $resolvedUsername) return false;
    }
  }

  $siteBeforeEdit = $site->db;
  $siteChangesForRename = array();
  if ($predictedKey !== $oldKey) {
    $homepage = $site->homepage();
    if ($homepage !== false) {
      $mapped = brendyRemapPageReference($homepage, $oldKey, $predictedKey);
      if ($mapped !== $homepage) $siteChangesForRename['homepage'] = $mapped;
    }
    $notFound = $site->pageNotFound();
    if (is_string($notFound) && $notFound !== '') {
      $mapped = brendyRemapPageReference($notFound, $oldKey, $predictedKey);
      if ($mapped !== $notFound) $siteChangesForRename['pageNotFound'] = $mapped;
    }
    if (!empty($siteChangesForRename) && !$site->set($siteChangesForRename)) return false;
  }

  if ($currentType !== 'autosave' && empty($GLOBALS['_brendySkipRevisionCapture'])) {
	if (createPageRevision($args['key'], $resolvedUsername, 'edit') === false) {
		Log::set('Function editPage()' . LOG_SEP . 'Unable to create a pre-edit revision for ' . $args['key'], LOG_TYPE_WARN);
	}
  }

  $key = $pages->edit($args);
  if ($key !== false && $key !== '') {
    if ($key !== $predictedKey) {
      // Defensive recovery: generateKey() should be deterministic under the
      // content lock. If this invariant is ever broken, repair references to
      // the actually committed key rather than leaving stale configuration.
      $actualChanges = array();
      $homepage = isset($siteChangesForRename['homepage']) ? $siteChangesForRename['homepage'] : $site->homepage();
      if (is_string($homepage) && $homepage !== '') {
        $mapped = brendyRemapPageReference($homepage, $predictedKey, $key);
        if ($mapped !== $homepage) $actualChanges['homepage'] = $mapped;
      }
      $notFound = isset($siteChangesForRename['pageNotFound']) ? $siteChangesForRename['pageNotFound'] : $site->pageNotFound();
      if (is_string($notFound) && $notFound !== '') {
        $mapped = brendyRemapPageReference($notFound, $predictedKey, $key);
        if ($mapped !== $notFound) $actualChanges['pageNotFound'] = $mapped;
      }
      if (!empty($actualChanges) && !$site->set($actualChanges)) {
        Log::set(__METHOD__ . LOG_SEP . 'Page key changed unexpectedly and site references could not be repaired.', LOG_TYPE_ERROR);
      }
    }
	if ($autosaveKeyToDelete !== false) {
		if (deletePage($autosaveKeyToDelete, $resolvedUsername)) {
			Log::set('Function editPage()' . LOG_SEP . 'Owned autosave deleted after editing ' . $key, LOG_TYPE_INFO);
		} else {
			Log::set('Function editPage()' . LOG_SEP . 'Page edited, but the old autosave could not be removed.', LOG_TYPE_ERROR);
		}
	}
    if (!$isAutosaveMutation) {
      refreshContentDerivedState('afterPageModify', $key);
      if (!brendyReconcileSitePageReferences()) {
        Log::set(__METHOD__ . LOG_SEP . 'Page edited but Homepage/404 references could not be reconciled.', LOG_TYPE_ERROR);
      }

      $syslog->add(array(
        'dictionaryKey' => 'content-edited',
        'notes' => isset($args['title']) && is_string($args['title']) && $args['title'] !== '' ? $args['title'] : $key,
        'username' => $actorUsername
      ));
    }

    return $key;
  }

  if (!empty($siteChangesForRename) && !$site->set($siteBeforeEdit)) {
    Log::set(__METHOD__ . LOG_SEP . 'Unable to restore site page references after page edit failed.', LOG_TYPE_ERROR);
  }
  Log::set('Function editPage()' . LOG_SEP . 'Something happen when try to edit the page.', LOG_TYPE_ERROR);
  return false;
}

function deletePage($key, $actorUsername = null)
{
  $outermost = contentMutationLockDepth() === 0;
  if (!acquireContentMutationLock()) return false;
  try {
    if ($outermost) refreshContentMutationState();
    return deletePageUnlocked($key, $actorUsername);
  } finally {
    releaseContentMutationLock();
  }
}

function deletePageUnlocked($key, $actorUsername = null)
{
  global $pages;
  global $users;
  global $site;
  global $syslog;

  if (!is_string($key) || $key === '' ||
      ($actorUsername !== null && (!is_string($actorUsername) || $actorUsername === ''))) {
    return false;
  }
  $resolvedUsername = $actorUsername !== null ? $actorUsername : Session::get('username');
  if (!is_string($resolvedUsername) || $resolvedUsername === '') return false;
  $actor = $users->getUserDB($resolvedUsername);
  $actorRole = is_array($actor) && isset($actor['role']) && is_string($actor['role']) ? $actor['role'] : '';
  $row = $pages->getPageDB($key);
  $isAutosaveMutation = is_array($row) && isset($row['type']) && $row['type'] === 'autosave';
  if (!in_array($actorRole, array('admin', 'editor', 'author'), true) || !is_array($row) ||
      !isset($row['username']) || !is_string($row['username']) ||
      ($actorRole === 'author' && $row['username'] !== $resolvedUsername)) return false;

  // Site settings must never keep a dangling reference to a deleted page. Apply
  // the small settings mutation first and roll it back if the page transaction
  // itself fails; both operations run under the content mutation lock.
  $siteBefore = $site->db;
  $siteChanges = array();
  if ($site->homepage() === $key) $siteChanges['homepage'] = '';
  if ($site->pageNotFound() === $key) $siteChanges['pageNotFound'] = '';
  if (!empty($siteChanges) && !$site->set($siteChanges)) return false;

  if ($pages->delete($key)) {
    if (!$isAutosaveMutation) {
      refreshContentDerivedState('afterPageDelete', $key);

      $syslog->add(array(
        'dictionaryKey' => 'content-deleted',
        'notes' => $key,
        'username' => $actorUsername
      ));
    }

    return true;
  }

  if (!empty($siteChanges) && !$site->set($siteBefore)) {
    Log::set(__METHOD__ . LOG_SEP . 'Unable to restore site page references after page deletion failed.', LOG_TYPE_ERROR);
  }
  return false;
}

