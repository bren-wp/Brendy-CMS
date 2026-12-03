<?php defined('BRENDY') or die('Brendy CMS.');
// Add a new category to the system
// Returns TRUE is successfully added, FALSE otherwise
function createCategory($args)
{
  $outermost = contentMutationLockDepth() === 0;
  if (!acquireContentMutationLock()) return false;
  try {
    if ($outermost) refreshContentMutationState();
    return createCategoryUnlocked($args);
  } finally {
    releaseContentMutationLock();
  }
}

function createCategoryUnlocked($args)
{
  global $categories;
  global $L;
  global $syslog;

  if (!checkRole(array('admin'), false)) return false;

  if (!is_array($args) || !isset($args['name']) || !is_string($args['name']) ||
      (isset($args['description']) && !is_string($args['description'])) ||
      mb_strlen($args['name'], CHARSET) > 200 ||
      (isset($args['description']) && mb_strlen($args['description'], CHARSET) > 5000) ||
      Text::isEmpty($args['name'])) {
    Alert::set($L->g('Category name is empty'), ALERT_STATUS_FAIL);
    return false;
  }

  $description = isset($args['description']) ? $args['description'] : '';
  $categoryKey = $categories->add(array('name' => $args['name'], 'description' => $description));
  if ($categoryKey !== false) {
    Theme::plugins('afterCategoryCreate', array($categoryKey));
    // Add to syslog
    $syslog->add(array(
      'dictionaryKey' => 'new-category-created',
      'notes' => $args['name']
    ));

    Alert::set($L->g('Category added'), ALERT_STATUS_OK);
    return true;
  }

  Alert::set($L->g('The category already exists'), ALERT_STATUS_FAIL);
  return false;
}

function editCategory($args)
{
  $outermost = contentMutationLockDepth() === 0;
  if (!acquireContentMutationLock()) return false;
  try {
    if ($outermost) refreshContentMutationState();
    return editCategoryUnlocked($args);
  } finally {
    releaseContentMutationLock();
  }
}

function editCategoryUnlocked($args)
{
  global $L;
  global $pages;
  global $categories;
  global $syslog;

  if (!checkRole(array('admin'), false)) return false;

  foreach (array('name', 'newKey', 'oldKey') as $field) {
    if (!is_array($args) || !isset($args[$field]) || !is_string($args[$field])) return false;
  }
  foreach (array('description', 'template') as $field) {
    if (isset($args[$field]) && !is_string($args[$field])) return false;
  }
  if (!$categories->exists($args['oldKey']) || mb_strlen($args['name'], CHARSET) > 200 ||
      strlen($args['newKey']) > 200 ||
      (isset($args['description']) && mb_strlen($args['description'], CHARSET) > 5000) ||
      (isset($args['template']) && strlen($args['template']) > 200) ||
      Text::isEmpty($args['name']) || Text::isEmpty($args['newKey'])) {
    Alert::set($L->g('Empty fields'));
    return false;
  }

  $categoriesBefore = $categories->db;
  $pagesBefore = $pages->db;
  $newCategoryKey = $categories->edit($args);

  if ($newCategoryKey === false) {
    Alert::set($L->g('The category already exists'));
    return false;
  }

  // Change the category key in the pages database. The category row was
  // already committed, so a page-DB failure requires an explicit category
  // rollback. A failed/stale page save is recovered from disk instead of
  // leaving this request with an in-memory snapshot that was never persisted.
  if (!$pages->changeCategory($args['oldKey'], $newCategoryKey)) {
    $categories->db = $categoriesBefore;
    if (!$categories->save()) {
      Log::set(__METHOD__ . LOG_SEP . 'Unable to roll back category metadata after page remap failure.', LOG_TYPE_ERROR);
      $categories->recoverPersistedState();
    }
    $pages->db = $pagesBefore;
    if (!$pages->recoverPersistedState()) {
      Log::set(__METHOD__ . LOG_SEP . 'Unable to reload page state after category remap failure.', LOG_TYPE_ERROR);
    }
    return false;
  }

  Theme::plugins('afterCategoryModify', array($args['oldKey'], $newCategoryKey));

  // Add to syslog
  $syslog->add(array(
    'dictionaryKey' => 'category-edited',
    'notes' => $newCategoryKey
  ));

  Alert::set($L->g('The changes have been saved'));
  return true;
}

function deleteCategory($args)
{
  $outermost = contentMutationLockDepth() === 0;
  if (!acquireContentMutationLock()) return false;
  try {
    if ($outermost) refreshContentMutationState();
    return deleteCategoryUnlocked($args);
  } finally {
    releaseContentMutationLock();
  }
}

function deleteCategoryUnlocked($args)
{
  global $L;
  global $categories;
  global $pages;
  global $syslog;

  if (!checkRole(array('admin'), false)) return false;

  if (!is_array($args) || !isset($args['oldKey']) || !is_string($args['oldKey']) ||
      !$categories->exists($args['oldKey'])) return false;

  // Do not leave pages pointing at a category that no longer exists. Clear
  // those references first and roll them back if deleting the category fails.
  $pagesBefore = $pages->db;
  if (!$pages->changeCategory($args['oldKey'], '')) return false;
  if (!$categories->remove($args['oldKey'])) {
    // remove() restores its own in-memory snapshot, but an optimistic conflict
    // may mean a newer category file exists on disk. Refresh it before this
    // request continues. The page references *were* committed, so attempt to
    // restore those and recover the newest persisted state if rollback loses a
    // race or storage becomes unavailable.
    $categories->recoverPersistedState();
    $pages->db = $pagesBefore;
    if (!$pages->save()) {
      Log::set(__METHOD__ . LOG_SEP . 'Unable to roll back page category references.', LOG_TYPE_ERROR);
      $pages->recoverPersistedState();
    }
    return false;
  }

  Theme::plugins('afterCategoryDelete', array($args['oldKey']));

  // Add to syslog
  $syslog->add(array(
    'dictionaryKey' => 'category-deleted',
    'notes' => $args['oldKey']
  ));

  Alert::set($L->g('The changes have been saved'));
  return true;
}

// Returns an array with all the categories
// By default, the database of categories is alphanumeric sorted
function getCategories()
{
  global $categories;

  $list = array();
  foreach ($categories->keys() as $key) {
    try {
      $list[] = new Category($key);
    } catch (Throwable $e) {
      // Corrupted legacy rows must not take down taxonomy listings.
    }
  }
  return $list;
}

// Returns the object category if the category exists, FALSE otherwise
function getCategory($key)
{
  try {
    return new Category($key);
  } catch (Throwable $e) {
    return false;
  }
}

// Returns an array with all the tags
// By default, the database of tags is alphanumeric sorted
function getTags()
{
  global $tags;

  $list = array();
  foreach ($tags->db as $key => $fields) {
    try {
      $list[] = new Tag($key);
    } catch (Throwable $e) {
      // Corrupted legacy rows must not take down taxonomy listings.
    }
  }
  return $list;
}

// Returns the object tag if the tag exists, FALSE otherwise
function getTag($key)
{
  try {
    return new Tag($key);
  } catch (Throwable $e) {
    return false;
  }
}


