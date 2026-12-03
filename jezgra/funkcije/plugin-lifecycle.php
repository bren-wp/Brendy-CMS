<?php defined('BRENDY') or die('Brendy CMS.');
/**
 * Canonical Brendy plugin class names and identifiers kept for upgrades from
 * older installations. The aliases are resolved at the boundary instead of
 * registering duplicate plugin objects and hooks.
 *
 * @return array<string, string>
 */
function brendyRetiredBundledPluginMap()
{
  // Bundled extensions retired across Brendy releases. Mapping the historical
  // class name lets upgrade cleanup distinguish our own old source from unrelated
  // administrator files before removing anything.
  return array(
    'about' => 'BrendyPluginAbout',
    'disqus' => 'BrendyPluginDisqus',
    'custom-fields-parser' => 'BrendyPluginCustomFieldsParser',
    'domain-migrator' => 'BrendyPluginDomainMigrator',
    'html-code' => 'BrendyPluginHTMLCode',
    'links' => 'BrendyPluginLinks',
    'remote-content' => 'BrendyPluginRemoteContent',
    'rss' => 'BrendyPluginRSS',
    'static-pages' => 'BrendyPluginStaticPages',
    'timemachine-x' => 'BrendyPluginTimeMachine',
    'visits-stats' => 'BrendyPluginVisitsStats'
  );
}

function brendyRetiredBundledPluginDirectories()
{
  return array_keys(brendyRetiredBundledPluginMap());
}

function brendyIsRetiredBundledPluginDirectory($directory)
{
  return is_string($directory) && in_array(strtolower($directory), brendyRetiredBundledPluginDirectories(), true);
}

function brendyCleanupRetiredBundledPluginResidue()
{
  $ok = true;
  $stateCleanupAllowed = array();
  $pluginsRoot = realpath(PATH_PLUGINS);
  if ($pluginsRoot !== false && !is_link(PATH_PLUGINS)) {
    foreach (brendyRetiredBundledPluginMap() as $directory => $className) {
      $path = PATH_PLUGINS . $directory;
      // When source is already absent (normal clean 2.20 package), its known
      // generated/settings state can be retired safely. If source exists, state
      // cleanup is allowed only after the source is positively identified as our
      // historical bundled extension and removed successfully.
      if (!file_exists($path) && !is_link($path)) {
        $stateCleanupAllowed[$directory] = true;
        continue;
      }
      $stateCleanupAllowed[$directory] = false;
      if (is_link($path) || !is_dir($path)) { $ok = false; continue; }
      $real = realpath($path);
      $pluginFile = $path . DS . 'plugin.php';
      if ($real === false || strpos($real, rtrim($pluginsRoot, DS) . DS) !== 0 ||
          !is_file($pluginFile) || is_link($pluginFile) ||
          brendyPluginClassNameFromSource($pluginFile) !== $className) {
        // Never delete database/workspace state for an unverified directory. A
        // third-party extension may happen to reuse a retired bundled basename.
        $ok = false;
        continue;
      }
      if (!Filesystem::deleteRecursive($path)) { $ok = false; continue; }
      $stateCleanupAllowed[$directory] = true;
    }
  } else {
    // If the plugin root itself cannot be verified, no extension state should be
    // destructively cleaned in this request.
    foreach (brendyRetiredBundledPluginDirectories() as $directory) {
      $stateCleanupAllowed[$directory] = false;
    }
    $ok = false;
  }

  // State belonging to fully removed bundled extensions is obsolete as well,
  // but only after the corresponding source directory is known to be absent or
  // was positively identified and deleted above.
  foreach (brendyRetiredBundledPluginStateDirectories() as $directory) {
    if (empty($stateCleanupAllowed[$directory])) continue;
    foreach (array(PATH_PLUGINS_DATABASES . $directory, PATH_WORKSPACES . $directory) as $path) {
      if (!file_exists($path) && !is_link($path)) continue;
      if (is_link($path) || !Filesystem::deleteRecursive($path)) $ok = false;
    }
  }
  return $ok;
}

function brendyRetiredBundledPluginStateDirectories()
{
  return array('custom-fields-parser', 'domain-migrator', 'html-code', 'rss', 'static-pages', 'visits-stats');
}

/**
 * Preserve the useful Static Pages sidebar behaviour before its retired plugin
 * state is removed. Navigation becomes the single owner of page-tree sidebar
 * rendering in Brendy 2.20.
 */
function brendyMigrateRetiredStaticPagesToNavigation()
{
  $legacyFile = PATH_PLUGINS_DATABASES . 'static-pages' . DS . 'db.php';
  if (!is_file($legacyFile) || is_link($legacyFile)) return true;

  // If a source directory still exists, migrate only when it is positively
  // identified as Brendy's historical Static Pages extension. An unrelated
  // third-party directory reusing the old basename must not influence current
  // Navigation settings merely because its database has similarly named keys.
  $legacySource = PATH_PLUGINS . 'static-pages';
  if (file_exists($legacySource) || is_link($legacySource)) {
    $pluginFile = $legacySource . DS . 'plugin.php';
    if (is_link($legacySource) || !is_dir($legacySource) || !is_file($pluginFile) || is_link($pluginFile) ||
        brendyPluginClassNameFromSource($pluginFile) !== 'BrendyPluginStaticPages') {
      return true;
    }
  }

  global $plugins;
  if (!isset($plugins['all']['BrendyPluginNavigation']) ||
      !($plugins['all']['BrendyPluginNavigation'] instanceof BrendyPlugin)) return false;
  $navigation = $plugins['all']['BrendyPluginNavigation'];

  $legacyStore = new BrendyJsonDatabase($legacyFile);
  if (!$legacyStore->loadedSuccessfully() || !is_array($legacyStore->db)) return false;
  $legacy = $legacyStore->db;

  if ($navigation->installed()) {
    return $navigation->setFields(array('showStaticPages' => true));
  }

  $position = isset($legacy['position']) ? brendyIntegerValue($legacy['position'], 1, 0, 10000) : 1;
  if ($position === null) $position = 1;
  if (!$navigation->install($position)) return false;

  $label = isset($legacy['label']) && is_string($legacy['label'])
    ? trim(Sanitize::htmlDecode($legacy['label'])) : '';
  if ($label === '' || Text::length($label) > 200) $label = 'Static Pages';
  $homeLink = array_key_exists('homeLink', $legacy) ? brendyBooleanValue($legacy['homeLink'], true) : true;
  if ($homeLink === null) $homeLink = true;

  if (!$navigation->setFields(array(
    'label' => $label,
    'homeLink' => $homeLink,
    'showPublishedPages' => false,
    'showStaticPages' => true
  ))) {
    $navigation->uninstall();
    return false;
  }
  return true;
}

function brendyPluginClassAliases()
{
  static $aliases = array(
    'pluginAPI' => 'BrendyPluginAPI',
    'pluginBackupManager' => 'BrendyPluginBackupManager',
    'pluginCategories' => 'BrendyPluginCategories',
    'pluginComments' => 'BrendyPluginComments',
    'pluginGallery' => 'BrendyPluginGallery',
    'pluginNavigation' => 'BrendyPluginNavigation',
    'pluginSearch' => 'BrendyPluginSearch',
    'pluginSitemap' => 'BrendyPluginSitemap',
    'pluginTags' => 'BrendyPluginTags',
  );

  return $aliases;
}

function normalizeBrendyPluginClassName($pluginClassName)
{
  if (!is_string($pluginClassName)) return '';

  $pluginClassName = trim($pluginClassName);
  if ($pluginClassName === '' || strlen($pluginClassName) > 200) return '';

  static $lookup = null;
  if ($lookup === null) {
    $lookup = array();
    foreach (brendyPluginClassAliases() as $alias => $canonical) {
      $lookup[strtolower($alias)] = $canonical;
      $lookup[strtolower($canonical)] = $canonical;
    }
  }

  $key = strtolower($pluginClassName);
  return isset($lookup[$key]) ? $lookup[$key] : $pluginClassName;
}

/**
 * Resolve a plugin class from its source directory instead of assuming that a
 * directory name is itself a PHP class name. This is required by legacy/theme
 * companion plugins: runtime plugin registries are keyed by BrendyPlugin* class,
 * while themes naturally refer to their companion by a shared directory slug.
 *
 * Source lookup is opt-in and is used only on explicit extension-management
 * surfaces before an inactive companion has been loaded. Normal runtime calls
 * reuse the already-audited catalog/loaded plugin objects.
 */
function brendyPluginClassNameForDirectory($directoryName, $allowSourceLookup = false)
{
  global $plugins, $pluginsCatalog;

  if (!is_string($directoryName) || !brendyIsSafeExtensionDirectoryName($directoryName)) return '';

  if (isset($plugins['all']) && is_array($plugins['all'])) {
    foreach ($plugins['all'] as $className => $plugin) {
      if (!is_string($className) || !is_object($plugin) || !method_exists($plugin, 'directoryName')) continue;
      $pluginDirectory = $plugin->directoryName();
      if (is_string($pluginDirectory) && hash_equals($directoryName, $pluginDirectory)) {
        return normalizeBrendyPluginClassName($className);
      }
    }
  }

  if (isset($pluginsCatalog) && is_array($pluginsCatalog)) {
    foreach ($pluginsCatalog as $catalogEntry) {
      if (!is_array($catalogEntry) || !isset($catalogEntry['directory'], $catalogEntry['className']) ||
          !is_string($catalogEntry['directory']) || !is_string($catalogEntry['className']) ||
          !hash_equals($directoryName, $catalogEntry['directory'])) continue;
      $className = normalizeBrendyPluginClassName($catalogEntry['className']);
      if (preg_match('/^BrendyPlugin[A-Za-z0-9_]{1,120}$/D', $className) === 1) return $className;
    }
  }

  if ($allowSourceLookup !== true || !defined('PATH_PLUGINS')) return '';
  $pluginsRoot = realpath(PATH_PLUGINS);
  $pluginDirectory = realpath(PATH_PLUGINS . $directoryName);
  if ($pluginsRoot === false || $pluginDirectory === false || is_link(PATH_PLUGINS . $directoryName) ||
      strpos($pluginDirectory, $pluginsRoot . DS) !== 0) return '';
  $pluginFile = $pluginDirectory . DS . 'plugin.php';
  if (!is_file($pluginFile) || is_link($pluginFile) || !is_readable($pluginFile)) return '';
  $className = brendyPluginClassNameFromSource($pluginFile);
  return preg_match('/^BrendyPlugin[A-Za-z0-9_]{1,120}$/D', $className) === 1 ? $className : '';
}

function getPluginByDirectory($directoryName)
{
  $className = brendyPluginClassNameForDirectory($directoryName, false);
  return $className !== '' ? getPlugin($className) : false;
}

// Returns the Plugin-Object if is enabled and installed, FALSE otherwise
function getPlugin($pluginClassName)
{
  global $plugins;

  $pluginClassName = normalizeBrendyPluginClassName($pluginClassName);

  if (pluginActivated($pluginClassName)) {
    return $plugins['all'][$pluginClassName];
  }
  return false;
}

// Returns TRUE if the plugin is activaed / installed, FALSE otherwise
function pluginActivated($pluginClassName)
{
  global $plugins;

  $pluginClassName = normalizeBrendyPluginClassName($pluginClassName);

  if (isset($plugins['all'][$pluginClassName])) {
    $plugin = $plugins['all'][$pluginClassName];
    return method_exists($plugin, 'runtimeReady') ? $plugin->runtimeReady() : $plugin->installed();
  }
  return false;
}

/**
 * Serialize extension lifecycle mutations (install/activate/deactivate/delete)
 * across concurrent administrator requests. The lock is request-reentrant so a
 * theme activation can safely activate/deactivate its companion plugin without
 * deadlocking on the same process-local lifecycle boundary.
 */
function brendyAcquireExtensionMutationLock()
{
  if (isset($GLOBALS['_brendyExtensionMutationLockHandle'], $GLOBALS['_brendyExtensionMutationLockDepth']) &&
      is_resource($GLOBALS['_brendyExtensionMutationLockHandle']) &&
      is_int($GLOBALS['_brendyExtensionMutationLockDepth']) && $GLOBALS['_brendyExtensionMutationLockDepth'] > 0) {
    $GLOBALS['_brendyExtensionMutationLockDepth']++;
    return true;
  }
  if (!defined('PATH_TMP') || !is_string(PATH_TMP) || PATH_TMP === '' || is_link(PATH_TMP)) return false;
  if (!is_dir(PATH_TMP) && !Filesystem::mkdir(PATH_TMP, true)) return false;
  if (!is_dir(PATH_TMP) || is_link(PATH_TMP)) return false;

  $handle = Filesystem::acquireLock(PATH_TMP . 'extension-mutation.lock', LOCK_EX | LOCK_NB, 0600);
  if ($handle === false) return false;
  $GLOBALS['_brendyExtensionMutationLockHandle'] = $handle;
  $GLOBALS['_brendyExtensionMutationLockDepth'] = 1;
  return true;
}

function brendyReleaseExtensionMutationLock()
{
  if (!isset($GLOBALS['_brendyExtensionMutationLockHandle'], $GLOBALS['_brendyExtensionMutationLockDepth']) ||
      !is_resource($GLOBALS['_brendyExtensionMutationLockHandle']) ||
      !is_int($GLOBALS['_brendyExtensionMutationLockDepth']) || $GLOBALS['_brendyExtensionMutationLockDepth'] < 1) return false;

  $GLOBALS['_brendyExtensionMutationLockDepth']--;
  if ($GLOBALS['_brendyExtensionMutationLockDepth'] > 0) return true;
  $handle = $GLOBALS['_brendyExtensionMutationLockHandle'];
  unset($GLOBALS['_brendyExtensionMutationLockHandle'], $GLOBALS['_brendyExtensionMutationLockDepth']);
  return Filesystem::releaseLock($handle);
}

function activatePlugin($pluginClassName)
{
  if (!brendyAcquireExtensionMutationLock()) return false;
  try {
    return brendyActivatePluginUnlocked($pluginClassName);
  } finally {
    brendyReleaseExtensionMutationLock();
  }
}

function brendyActivatePluginUnlocked($pluginClassName)
{
  global $plugins;
  global $syslog;
  global $L;

  $pluginClassName = normalizeBrendyPluginClassName($pluginClassName);

  // Check if the plugin exists
  if (isset($plugins['all'][$pluginClassName])) {
    $plugin = $plugins['all'][$pluginClassName];
    if (!method_exists($plugin, 'isCompatible') || !$plugin->isCompatible()) return false;
    if (method_exists($plugin, 'healthStatus')) {
      $health = $plugin->healthStatus();
      if (!is_array($health) || ($health['status'] ?? 'error') === 'error') return false;
    }
    if ($plugin->install()) {
      // Add to syslog
      $syslog->add(array(
        'dictionaryKey' => 'plugin-activated',
        'notes' => $plugin->name()
      ));

      // Create an alert
      Alert::set($L->g('plugin-activated'));
      return true;
    }
  }
  return false;
}

function removeBrendyPluginState($directoryName)
{
  if (!brendyAcquireExtensionMutationLock()) return false;
  try {
    return brendyRemovePluginStateUnlocked($directoryName);
  } finally {
    brendyReleaseExtensionMutationLock();
  }
}

function brendyRemovePluginStateUnlocked($directoryName)
{
  if (!brendyIsSafeExtensionDirectoryName($directoryName)) return false;
  $databaseDirectory = PATH_PLUGINS_DATABASES . $directoryName;
  $workspace = PATH_WORKSPACES . $directoryName . DS;

  // Never follow or silently remove anomalous plugin state nodes. A symlink,
  // regular file or other non-directory object in a state location requires
  // explicit filesystem intervention before the extension can be trusted.
  $databaseNodeExists = file_exists($databaseDirectory) || is_link($databaseDirectory);
  $workspaceNodeExists = file_exists($workspace) || is_link($workspace);
  if (($databaseNodeExists && (is_link($databaseDirectory) || !is_dir($databaseDirectory))) ||
      ($workspaceNodeExists && (is_link($workspace) || !is_dir($workspace)))) {
    Log::set(__FUNCTION__ . LOG_SEP . 'Refusing anomalous plugin state node for ' . $directoryName, LOG_TYPE_ERROR);
    return false;
  }

  $hasDatabase = Filesystem::directoryExists($databaseDirectory);
  $hasWorkspace = Filesystem::directoryExists($workspace);
  if (!$hasDatabase && !$hasWorkspace) return true;

  try {
    $suffix = bin2hex(random_bytes(12));
  } catch (Throwable $e) {
    return false;
  }
  $databaseStage = PATH_PLUGINS_DATABASES . '.uklanjanje-' . $directoryName . '-' . $suffix;
  $workspaceStage = PATH_WORKSPACES . '.uklanjanje-' . $directoryName . '-' . $suffix;
  $databaseStaged = false;
  $workspaceStaged = false;

  if ($hasWorkspace) {
    if (!Filesystem::mv($workspace, $workspaceStage)) return false;
    $workspaceStaged = true;
  }
  if ($hasDatabase) {
    if (!Filesystem::mv($databaseDirectory, $databaseStage)) {
      if ($workspaceStaged && !Filesystem::mv($workspaceStage, $workspace)) {
        Log::set(__FUNCTION__ . LOG_SEP . 'Unable to roll back plugin workspace for ' . $directoryName, LOG_TYPE_ERROR);
      }
      return false;
    }
    $databaseStaged = true;
  }

  if ($databaseStaged && !Filesystem::deleteRecursive($databaseStage)) {
    Log::set(__FUNCTION__ . LOG_SEP . 'Unable to remove staged plugin database for ' . $directoryName, LOG_TYPE_ERROR);
  }
  if ($workspaceStaged && !Filesystem::deleteRecursive($workspaceStage)) {
    Log::set(__FUNCTION__ . LOG_SEP . 'Unable to remove staged plugin workspace for ' . $directoryName, LOG_TYPE_ERROR);
  }
  return true;
}

function deactivatePlugin($pluginClassName)
{
  if (!brendyAcquireExtensionMutationLock()) return false;
  try {
    return brendyDeactivatePluginUnlocked($pluginClassName);
  } finally {
    brendyReleaseExtensionMutationLock();
  }
}

function brendyDeactivatePluginUnlocked($pluginClassName)
{
  global $plugins;
  global $syslog;
  global $L;

  $pluginClassName = normalizeBrendyPluginClassName($pluginClassName);

  // Check if the plugin exists
  if (isset($plugins['all'][$pluginClassName])) {
    $plugin = $plugins['all'][$pluginClassName];

    if ($plugin->uninstall()) {
      // Add to syslog
      $syslog->add(array(
        'dictionaryKey' => 'plugin-deactivated',
        'notes' => $plugin->name()
      ));

      // Create an alert
      Alert::set($L->g('plugin-deactivated'));
      return true;
    }
  }
  return false;
}

function deactivateAllPlugin()
{
  if (!brendyAcquireExtensionMutationLock()) return false;
  try {
    return brendyDeactivateAllPluginUnlocked();
  } finally {
    brendyReleaseExtensionMutationLock();
  }
}

function brendyDeactivateAllPluginUnlocked()
{
  global $plugins;
  global $syslog;

  $success = true;
  foreach ($plugins['all'] as $plugin) {
    // Do not report already inactive plugins as newly deactivated.
    if (!$plugin->installed()) continue;

    if ($plugin->uninstall()) {
      $syslog->add(array(
        'dictionaryKey' => 'plugin-deactivated',
        'notes' => $plugin->name()
      ));
    } else {
      $success = false;
      Log::set(__METHOD__ . LOG_SEP . 'Unable to deactivate plugin: ' . $plugin->directoryName(), LOG_TYPE_ERROR);
    }
  }
  return $success;
}

function changePluginsPosition($pluginClassList)
{
  global $plugins;
  global $syslog;
  global $L;

  if (!is_array($pluginClassList) || count($pluginClassList) > 500 ||
      !checkRole(array('admin'), false)) return false;

  $validated = array();
  $canonicalList = array();
  foreach ($pluginClassList as $pluginClassName) {
    $pluginClassName = normalizeBrendyPluginClassName($pluginClassName);
    if ($pluginClassName === '' ||
        !isset($plugins['all'][$pluginClassName]) || isset($validated[$pluginClassName])) {
      Alert::set($L->g('Invalid request'), ALERT_STATUS_FAIL);
      return false;
    }
    $validated[$pluginClassName] = true;
    $canonicalList[] = $pluginClassName;
  }

  // Plugin positions live in independent JSON files, so treat the sequence as
  // a small transaction: remember the original values and roll back every
  // successful write if a later plugin cannot be saved.
  $originalPositions = array();
  $changedPlugins = array();
  foreach ($canonicalList as $pluginClassName) {
    $position = $plugins['all'][$pluginClassName]->getValue('position');
    $originalPositions[$pluginClassName] = is_numeric($position) ? (int)$position : 0;
  }

  foreach ($canonicalList as $position => $pluginClassName) {
    $newPosition = $position + 1;
    if ($originalPositions[$pluginClassName] === $newPosition) continue;

    $plugin = $plugins['all'][$pluginClassName];
    if (!$plugin->setPosition($newPosition)) {
      $rollbackFailed = false;
      foreach (array_reverse($changedPlugins) as $changedClassName) {
        if (!$plugins['all'][$changedClassName]->setPosition($originalPositions[$changedClassName])) {
          $rollbackFailed = true;
          Log::set(__METHOD__ . LOG_SEP . 'Unable to roll back plugin position: ' . $changedClassName, LOG_TYPE_ERROR);
        }
      }
      if ($rollbackFailed) {
        Log::set(__METHOD__ . LOG_SEP . 'Plugin ordering rollback was incomplete.', LOG_TYPE_ERROR);
      }
      Alert::set($L->g('The changes could not be saved'), ALERT_STATUS_FAIL);
      return false;
    }
    $changedPlugins[] = $pluginClassName;
  }

  // Add to syslog
  $syslog->add(array(
    'dictionaryKey' => 'plugins-sorted',
    'notes' => ''
  ));

  Alert::set($L->g('The changes have been saved'));
  return true;
}

