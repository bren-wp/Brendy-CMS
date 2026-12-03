<?php defined('BRENDY') or die('Brendy CMS.');
function brendyIsSafeExtensionDirectoryName($name)
{
  if (!is_string($name) || preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,99}$/D', $name) !== 1 ||
      rtrim($name, '. ') !== $name) return false;

  // Portable extension names avoid ambiguous/reserved paths on common hosting
  // filesystems and make install/delete operations deterministic.
  $stem = strtolower((string)strtok($name, '.'));
  if (preg_match('/^(?:con|prn|aux|nul|com[1-9]|lpt[1-9])$/D', $stem) === 1) return false;
  return true;
}

function brendyReadThemeLanguageFile($filename)
{
  if (!is_string($filename) || $filename === '' || is_link($filename) || !is_file($filename) || !is_readable($filename)) return false;
  $raw = Filesystem::readFileBounded($filename, 2097152, 2);
  if (!is_string($raw)) return false;
  try {
    $data = json_decode($raw, true, 64, JSON_THROW_ON_ERROR);
  } catch (JsonException $e) {
    return false;
  }
  if (!is_array($data) || !isset($data['theme-data']) || !is_array($data['theme-data'])) return false;
  foreach (array('name' => 500, 'description' => 10000) as $field => $limit) {
    if (!array_key_exists($field, $data['theme-data'])) continue;
    $value = $data['theme-data'][$field];
    if (!is_scalar($value) || strlen((string)$value) > $limit) return false;
  }
  return $data;
}

function brendyExtensionMetadataCompatible($metadata)
{
  if (!is_array($metadata) || !isset($metadata['compatible']) || !is_string($metadata['compatible']) ||
      strlen($metadata['compatible']) > 1000) return false;
  $core = explode('.', BRENDY_CORE_COMPATIBILITY);
  if (count($core) < 2 || preg_match('/^[0-9]+$/D', (string)$core[0]) !== 1 ||
      preg_match('/^[0-9]+$/D', (string)$core[1]) !== 1) return false;
  $declaredVersions = array_slice(explode(',', $metadata['compatible']), 0, 20);
  if (empty($declaredVersions)) return false;
  foreach ($declaredVersions as $declaredVersion) {
    $declaredVersion = trim($declaredVersion);
    if (preg_match('/^[0-9]+\.[0-9]+$/D', $declaredVersion) !== 1) continue;
    $extension = explode('.', $declaredVersion);
    if ((int)$core[0] === (int)$extension[0] && (int)$core[1] === (int)$extension[1]) return true;
  }
  return false;
}

function brendyValidateExtensionMetadata($metadata, $type = null, $requireCompatibility = true)
{
  if (!is_array($metadata) || count($metadata) > 100 || !is_bool($requireCompatibility) ||
      ($type !== null && !in_array($type, array('plugin', 'theme'), true))) return false;

  foreach (array('author', 'version', 'releaseDate', 'brendyRelease', 'compatible', 'icon', 'category') as $required) {
    if (!isset($metadata[$required]) || !is_string($metadata[$required])) return false;
  }
  if ($metadata['author'] === '' || mb_strlen($metadata['author'], CHARSET) > 200 ||
      preg_match('/[\x00-\x1F\x7F]/', $metadata['author'])) return false;
  if (preg_match('/^[A-Za-z0-9][A-Za-z0-9._+-]{0,49}$/D', $metadata['version']) !== 1 ||
      preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $metadata['releaseDate']) !== 1) return false;
  $releaseDate = DateTimeImmutable::createFromFormat('!Y-m-d', $metadata['releaseDate']);
  if (!$releaseDate || $releaseDate->format('Y-m-d') !== $metadata['releaseDate']) return false;
  if (preg_match('/^[0-9]+\.[0-9]+(?:\.[0-9]+)?(?:[-+][A-Za-z0-9.-]+)?$/D', $metadata['brendyRelease']) !== 1 ||
      preg_match('/^[A-Za-z0-9][A-Za-z0-9-]{0,63}$/D', $metadata['icon']) !== 1 ||
      preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]{0,63}$/D', $metadata['category']) !== 1) return false;
  if ($type === 'theme' && $metadata['category'] !== 'theme') return false;

  if (isset($metadata['website']) && $metadata['website'] !== '' &&
      !brendyIsSafeHttpUrl($metadata['website'], 2048)) return false;
  if (isset($metadata['email']) && $metadata['email'] !== '' &&
      (!is_string($metadata['email']) || strlen($metadata['email']) > 254 ||
       !filter_var($metadata['email'], FILTER_VALIDATE_EMAIL))) return false;

  $declaredVersions = array_slice(explode(',', $metadata['compatible']), 0, 20);
  if (empty($declaredVersions)) return false;
  foreach ($declaredVersions as $declaredVersion) {
    if (preg_match('/^[0-9]+\.[0-9]+$/D', trim($declaredVersion)) !== 1) return false;
  }
  if ($requireCompatibility && !brendyExtensionMetadataCompatible($metadata)) return false;

  foreach ($metadata as $key => $value) {
    if (!is_string($key) || strlen($key) > 64 || (!is_scalar($value) && $value !== null)) return false;
    if (is_string($value) && (strlen($value) > 20000 || strpos($value, "\0") !== false)) return false;
  }
  return true;
}

/**
 * Read the declared plugin class name without executing plugin.php. This keeps
 * inactive/incompatible extensions visible in the admin catalog while their PHP
 * remains completely unloaded. The runtime still performs the normal source scan
 * before any actual include.
 */
function brendyPluginClassNameFromSource($pluginFile)
{
  $parsed = brendyParsePhpSourceFile($pluginFile, 16777216);
  if (!is_array($parsed) || !isset($parsed['tokens']) || !is_array($parsed['tokens'])) return '';
  $tokens = $parsed['tokens'];

  // A plugin directory owns exactly one named BrendyPlugin* runtime class.
  // Skip Foo::class and anonymous "new class" tokens, and require the class name
  // to be the immediate significant token after T_CLASS. This avoids heuristic
  // look-ahead accidentally treating a method/function name as a class.
  $found = array();
  $count = count($tokens);
  for ($i = 0; $i < $count; $i++) {
    if (!is_array($tokens[$i]) || $tokens[$i][0] !== T_CLASS) continue;

    $previous = null;
    for ($k = $i - 1; $k >= 0; $k--) {
      if (is_array($tokens[$k]) && in_array($tokens[$k][0], array(T_WHITESPACE, T_COMMENT, T_DOC_COMMENT), true)) continue;
      $previous = $tokens[$k];
      break;
    }
    if ((is_array($previous) && in_array($previous[0], array(T_DOUBLE_COLON, T_NEW), true)) || $previous === '::') continue;

    $class = '';
    for ($j = $i + 1; $j < $count; $j++) {
      if (is_array($tokens[$j]) && in_array($tokens[$j][0], array(T_WHITESPACE, T_COMMENT, T_DOC_COMMENT), true)) continue;
      if (is_array($tokens[$j]) && $tokens[$j][0] === T_STRING) $class = $tokens[$j][1];
      break;
    }
    if (is_string($class) && preg_match('/^BrendyPlugin[A-Za-z0-9_]{1,120}$/D', $class) === 1) {
      $found[] = $class;
      if (count($found) > 1) return '';
    }
  }
  return count($found) === 1 ? $found[0] : '';
}

function brendyPluginClassNameAvailable($className, $excludeDirectory = '')
{
  if (!is_string($className) || preg_match('/^BrendyPlugin[A-Za-z0-9_]{1,120}$/D', $className) !== 1 ||
      !is_string($excludeDirectory)) return false;
  $root = realpath(PATH_PLUGINS);
  if ($root === false) return false;
  foreach (array_slice(Filesystem::listDirectories(PATH_PLUGINS), 0, 1000) as $pluginPath) {
    $real = realpath($pluginPath);
    if ($real === false || is_link($pluginPath) || strpos($real, $root . DS) !== 0) continue;
    $directory = basename($real);
    if ($excludeDirectory !== '' && hash_equals($excludeDirectory, $directory)) continue;
    $declared = brendyPluginClassNameFromSource($real . DS . 'plugin.php');
    if ($declared !== '' && strcasecmp($declared, $className) === 0) return false;
  }
  return !class_exists($className, false);
}

/*
| Install a Brendy plugin or theme from a ZIP uploaded by an administrator.
| Archives are extracted into a private random staging directory first, then
| validated before a single top-level extension directory is moved into place.
*/
function installBrendyExtensionArchive($uploadedFile, $type)
{
  if (!brendyAcquireExtensionMutationLock()) return false;
  try {
    return brendyInstallExtensionArchiveUnlocked($uploadedFile, $type);
  } finally {
    brendyReleaseExtensionMutationLock();
  }
}

function brendyInstallExtensionArchiveUnlocked($uploadedFile, $type)
{
  if (!checkRole(array('admin'), false) || !in_array($type, array('plugin', 'theme'), true) ||
      !is_array($uploadedFile) || !isset($uploadedFile['name'], $uploadedFile['tmp_name'], $uploadedFile['error'], $uploadedFile['size']) ||
      !is_string($uploadedFile['name']) || !is_string($uploadedFile['tmp_name']) || $uploadedFile['error'] !== UPLOAD_ERR_OK ||
      !is_scalar($uploadedFile['size']) || (int)$uploadedFile['size'] < 1 || (int)$uploadedFile['size'] > 20971520 ||
      !is_uploaded_file($uploadedFile['tmp_name']) || Text::lowercase(Filesystem::extension($uploadedFile['name'])) !== 'zip' ||
      !class_exists('ZipArchive')) return false;

  $staging = PATH_TMP . 'extension-' . bin2hex(random_bytes(16));
  if (!Filesystem::mkdir($staging, true)) return false;
  try {
    if (!Filesystem::unzip($uploadedFile['tmp_name'], $staging, null, 104857600, 5000)) return false;
    $scannedEntries = @scandir($staging);
    if (!is_array($scannedEntries)) return false;
    $entries = array_values(array_filter($scannedEntries, function ($entry) {
      return $entry !== '.' && $entry !== '..' && $entry !== '__MACOSX' && $entry !== '.DS_Store';
    }));
    if (count($entries) !== 1) return false;

    $directoryName = $entries[0];
    if (!brendyIsSafeExtensionDirectoryName($directoryName) ||
        ($type === 'plugin' && brendyIsRetiredBundledPluginDirectory($directoryName))) return false;
    $source = $staging . DS . $directoryName;
    if (!is_dir($source) || is_link($source)) return false;

    $metadataFile = $source . DS . 'metadata.json';
    $requiredCode = $source . DS . ($type === 'plugin' ? 'plugin.php' : 'index.php');
    $metadataRaw = Filesystem::readFileBounded($metadataFile, 1048576, 2);
    $metadata = is_string($metadataRaw) ? json_decode($metadataRaw, true, 64) : null;
    if (!brendyValidateExtensionMetadata($metadata, $type) ||
        !brendyValidateExtensionPhpSecurity($requiredCode, 5242880)) return false;
    if ($type === 'plugin') {
      $pluginClass = brendyPluginClassNameFromSource($requiredCode);
      if ($pluginClass === '' || !brendyPluginClassNameAvailable($pluginClass)) return false;
    }

    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS));
    $fileCount = 0;
    $totalSize = 0;
    foreach ($iterator as $fileInfo) {
      if ($fileInfo->isLink() || ++$fileCount > 5000) return false;
      if ($fileInfo->isFile()) {
        $totalSize += $fileInfo->getSize();
        if ($totalSize > 104857600) return false;
        $name = $fileInfo->getFilename();
        $lowerName = strtolower($name);
        if ($name === '' || $name[0] === '.' || brendyIsServerControlFilename($name) ||
            preg_match('/\.(?:phar|phtml|pht|inc|module|install|cgi|fcgi|pl|py|sh|exe|dll|so|dylib|bin|cmd|bat|ps1|com|scr|jar|class)$/iD', $name) ||
            preg_match('/\.(?:php[0-9]*|pht|phtml|phar|phps|inc|module|install|cgi|fcgi|pl|py|sh)(?:\.|$)/iD', $name)) {
          // Plain .php is the only executable source type accepted; it is
          // parsed and statically screened below. Multi-extension PHP names
          // are intentionally rejected because Apache may execute them.
          if (preg_match('/\.php$/iD', $name) !== 1 || preg_match('/\.php\./i', $name)) return false;
        }
        $relative = str_replace('\\', '/', substr($fileInfo->getPathname(), strlen($source) + 1));
        foreach (explode('/', $relative) as $segment) {
          if ($segment === '' || $segment[0] === '.' || rtrim($segment, ' .') !== $segment) return false;
        }
        if (preg_match('/\.php$/iD', $name) && !brendyValidateExtensionPhpSecurity($fileInfo->getPathname())) return false;
      }
    }

    $base = $type === 'plugin' ? PATH_PLUGINS : PATH_THEMES;
    $destination = $base . $directoryName;
    if (file_exists($destination) || is_link($destination)) return false;
    if (!Filesystem::mv($source, $destination)) return false;
    @chmod($destination, DIR_PERMISSIONS);
    return $directoryName;
  } catch (Throwable $e) {
    // Uploaded extension trees are untrusted filesystem input. Iterator/stat
    // failures must reject the archive instead of bubbling into an admin 500.
    Log::set(__METHOD__ . LOG_SEP . 'Extension archive validation failed safely.', LOG_TYPE_ERROR);
    return false;
  } finally {
    if (Filesystem::directoryExists($staging)) Filesystem::deleteRecursive($staging);
  }
}

function deleteBrendyExtension($directoryName, $type)
{
  if (!brendyAcquireExtensionMutationLock()) return false;
  try {
    return brendyDeleteExtensionUnlocked($directoryName, $type);
  } finally {
    brendyReleaseExtensionMutationLock();
  }
}

function brendyDeleteExtensionUnlocked($directoryName, $type)
{
  global $site, $plugins;
  if (!checkRole(array('admin'), false) || !brendyIsSafeExtensionDirectoryName($directoryName) ||
      !in_array($type, array('plugin', 'theme'), true)) return false;

  if ($type === 'theme') {
    if (hash_equals((string)$site->theme(), $directoryName)) return false;
    $base = PATH_THEMES;
  } else {
    $base = PATH_PLUGINS;
    // Source deletion is independent of whether plugin.php was loaded. A corrupt
    // or incompatible extension is intentionally absent from $plugins['all'], so
    // inspect persisted state paths directly and require state cleanup first.
    $databaseState = PATH_PLUGINS_DATABASES . $directoryName;
    $workspaceState = PATH_WORKSPACES . $directoryName . DS;
    if (file_exists($databaseState) || is_link($databaseState) ||
        file_exists($workspaceState) || is_link($workspaceState)) return false;
  }

  $path = $base . $directoryName;
  if (!is_dir($path) || is_link($path) || !Sanitize::pathFile($base, $directoryName)) return false;
  return Filesystem::deleteRecursive($path);
}

// Activate a theme
function activateTheme($themeDirectory)
{
  if (!brendyAcquireExtensionMutationLock()) return false;
  try {
    return brendyActivateThemeUnlocked($themeDirectory);
  } finally {
    brendyReleaseExtensionMutationLock();
  }
}

function brendyActivateThemeUnlocked($themeDirectory)
{
  global $site;
  global $syslog;
  global $L, $language;
  global $plugins;

	if (!brendyIsSafeExtensionDirectoryName($themeDirectory) ||
		!is_dir(PATH_THEMES . $themeDirectory) || is_link(PATH_THEMES . $themeDirectory) ||
		!Sanitize::pathFile(PATH_THEMES, $themeDirectory)) return false;

	$currentTheme = $site->theme();
	if ($themeDirectory === $currentTheme) return true;

	$metadataFile = PATH_THEMES . $themeDirectory . DS . 'metadata.json';
	if (!Sanitize::pathFile(PATH_THEMES . $themeDirectory . DS, 'metadata.json')) return false;
	$metadataRaw = Filesystem::readFileBounded($metadataFile, 1048576, 2);
	$metadata = is_string($metadataRaw) ? json_decode($metadataRaw, true, 64) : null;
	if (!brendyValidateExtensionMetadata($metadata, 'theme')) return false;

	$themeRoot = PATH_THEMES . $themeDirectory . DS;
	$indexFile = $themeRoot . 'index.php';
	$defaultLanguageFile = $themeRoot . 'jezici' . DS . DEFAULT_LANGUAGE_FILE;
	if (!is_file($indexFile) || is_link($indexFile) || !is_readable($indexFile) ||
		brendyReadThemeLanguageFile($defaultLanguageFile) === false ||
		!brendyValidateExtensionPhpTreeSecurity($themeRoot)) return false;

	// The install hook is an executable boundary. Scan the complete theme first,
	// then keep the individual file containment/size checks as defense in depth.
	$installFile = $themeRoot . 'install.php';
	if (file_exists($installFile)) {
		$installSize = @filesize($installFile);
		if (!is_file($installFile) || is_link($installFile) || !Sanitize::pathFile(PATH_THEMES . $themeDirectory . DS, 'install.php') ||
			!is_int($installSize) || $installSize < 1 || $installSize > 2097152) return false;
		try {
			// An install hook can indicate failure by explicitly returning FALSE,
			// not only by throwing an exception. Never commit the new theme when
			// its install hook reports failure.
			$installResult = include_once($installFile);
			if ($installResult === false) {
				Log::set(__METHOD__ . LOG_SEP . 'Theme installation script returned failure.', LOG_TYPE_ERROR);
				return false;
			}
		} catch (Throwable $e) {
			Log::set(__METHOD__ . LOG_SEP . 'Theme installation script failed.', LOG_TYPE_ERROR);
			return false;
		}
	}

	$currentPluginClass = brendyPluginClassNameForDirectory($currentTheme, false);
	$currentPluginWasActive = $currentPluginClass !== '' && pluginActivated($currentPluginClass);
	$newPluginClass = brendyPluginClassNameForDirectory($themeDirectory, false);
	$newPluginExists = $newPluginClass !== '' && isset($plugins['all'][$newPluginClass]);
	$newPluginWasActive = $newPluginExists && pluginActivated($newPluginClass);
	if ($newPluginExists && !$newPluginWasActive && !activatePlugin($newPluginClass)) return false;

	if (!$site->set(array('theme' => $themeDirectory))) {
		if ($newPluginExists && !$newPluginWasActive && !deactivatePlugin($newPluginClass)) {
			Log::set(__METHOD__ . LOG_SEP . 'Unable to roll back newly activated companion plugin after theme-setting failure.', LOG_TYPE_ERROR);
		}
		return false;
	}

	if ($currentPluginWasActive && !deactivatePlugin($currentPluginClass)) {
		// Roll back the visible theme first. Only deactivate the new companion if
		// the old theme setting was actually restored; otherwise keeping the new
		// companion active is the least-inconsistent state for the theme that remains
		// configured after a failed rollback.
		$themeRolledBack = $site->set(array('theme' => $currentTheme));
		if (!$themeRolledBack) {
			Log::set(__METHOD__ . LOG_SEP . 'Unable to roll back the theme setting; preserving the new companion plugin state.', LOG_TYPE_ERROR);
		} elseif ($newPluginExists && !$newPluginWasActive && !deactivatePlugin($newPluginClass)) {
			Log::set(__METHOD__ . LOG_SEP . 'Theme setting rolled back but the new companion plugin could not be deactivated.', LOG_TYPE_ERROR);
		}
		return false;
	}

	$syslog->add(array(
		'dictionaryKey' => 'new-theme-configured',
		'notes' => $themeDirectory
	));
	Alert::set($L->g('The changes have been saved'));
	return true;
}


