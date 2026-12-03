<?php defined('BRENDY') or die('Brendy CMS.');

trait BrendyFilesystemArchives
{
	// Shared plain/AES archive writer. Source entries and directory identities
	// are checked both before scheduling libzip reads and after close().
	public static function zip($source, $destination, $password = null)
	{
		if (!extension_loaded('zip') || !is_string($source) || !is_string($destination) ||
			$source === '' || $destination === '' || strpos($source . $destination, "\0") !== false ||
			($password !== null && (!is_string($password) || $password === '' ||
			!method_exists('ZipArchive', 'setEncryptionName') || !defined('ZipArchive::EM_AES_256')))) return false;
		$sourceInput = self::directoryOperationPath($source);
		if ($sourceInput === false || is_link($sourceInput)) return false;
		$source = realpath($sourceInput); $parent = realpath(dirname($destination));
		if ($source === false || $parent === false || dirname($source) === $source || is_link(dirname($destination))) return false;
		$destination = $parent . DS . basename($destination);
		$parentIdentity = self::directoryIdentity($parent);
		if ($parentIdentity === false || $destination === $source || strpos($destination, $source . DS) === 0 ||
			is_link($destination) || (file_exists($destination) && !is_file($destination))) return false;
		if (is_dir($source)) {
			$snapshot = self::snapshotTree($source, true);
			$base = $source;
		} else {
			$base = dirname($source); $dirs = array();
			clearstatcache(true, $source); $stat = @lstat($source);
			$snapshot = self::rememberDirectory($base, $dirs) && is_array($stat) && ($stat['mode'] & 0170000) === 0100000
				? array('directories' => $dirs, 'entries' => array($source => $stat)) : false;
		}
		if ($snapshot === false) return false;
		$total = 0; $names = array();
		foreach ($snapshot['entries'] as $path => $stat) {
			$name = str_replace(DS, '/', substr($path, strlen($base) + 1));
			if ($name === '' || strlen($name) > 4096 || preg_match('//u', $name) !== 1 ||
				preg_match('/[\x00-\x1F\x7F]/', $name) || strpos($name, '\\') !== false) return false;
			$parts = explode('/', $name);
			if (count($parts) > 64 || isset($names[strtolower($name)])) return false;
			$names[strtolower($name)] = true;
			foreach ($parts as $part) {
				$stem = strtolower((string)strtok($part, '.'));
				if ($part === '' || strlen($part) > 255 || strpos($part, ':') !== false || rtrim($part, ' .') !== $part ||
					preg_match('/^(?:con|prn|aux|nul|com[1-9]|lpt[1-9])$/D', $stem)) return false;
			}
			if (($stat['mode'] & 0170000) === 0100000) {
				$size = $stat['size'];
				if ($size < 0 || $size > 1073741824 - $total) return false;
				$total += $size;
			}
		}
		// libzip may replace its output inode on close. Isolate its output in
		// a private directory so cleanup never needs to trust a public temp name.
		$private = $parent . DS . '.brendy-zip-' . bin2hex(random_bytes(16));
		if (self::directoryIdentity($parent) !== $parentIdentity || !@mkdir($private, 0700)) return false;
		$privateIdentity = self::directoryIdentity($private);
		$archive = $private . DS . 'archive.zip'; $stage = false; $stageIdentity = null;
		try {
			if ($privateIdentity === false || ((@fileperms($private) ?: 0) & 0777) !== 0700) return false;
			$zip = new ZipArchive();
			if ($zip->open($archive, ZipArchive::CREATE | ZipArchive::EXCL) !== true) return false;
			$ok = $password === null || $zip->setPassword($password);
			try {
				foreach ($snapshot['entries'] as $path => $stat) {
					if (!$ok || !self::directoryChainMatches(dirname($path), $snapshot['directories']) || !self::entryMatches($path, $stat)) { $ok = false; break; }
					$name = str_replace(DS, '/', substr($path, strlen($base) + 1));
					if ($name === '' || strpos($name, '\\') !== false || preg_match('/[\x00-\x1F\x7F]/', $name)) { $ok = false; break; }
					if (($stat['mode'] & 0170000) === 0040000) { $ok = $zip->addEmptyDir($name); }
					else {
						$flags = ZipArchive::FL_OVERWRITE | (defined('ZipArchive::FL_OPEN_FILE_NOW') ? ZipArchive::FL_OPEN_FILE_NOW : 0);
						$ok = self::unchangedReadSnapshot($stat, @lstat($path)) && $zip->addFile($path, $name, 0, 0, $flags);
						if ($ok && $stat['size'] > 1048576) $ok = $zip->setCompressionName($name, ZipArchive::CM_DEFLATE, 1);
						if ($ok && $password !== null) $ok = $zip->setEncryptionName($name, ZipArchive::EM_AES_256);
					}
					if (!$ok) break;
				}
			} catch (Throwable $e) { $ok = false; }
			$closed = $zip->close();
			if (!$ok || !$closed || self::directoryIdentity($private) !== $privateIdentity || self::directoryIdentity($parent) !== $parentIdentity) return false;
			// Re-enumerate to detect new/removed/replaced entries, and compare file metadata.
			if (is_dir($source)) {
				$after = self::snapshotTree($source, true);
				if ($after === false || $after['directories'] != $snapshot['directories'] || array_diff_key($after['entries'], $snapshot['entries']) || array_diff_key($snapshot['entries'], $after['entries'])) return false;
			}
			foreach ($snapshot['entries'] as $path => $stat) {
				if (!self::directoryChainMatches(dirname($path), $snapshot['directories']) || !self::entryMatches($path, $stat) ||
					(($stat['mode'] & 0170000) === 0100000 && !self::unchangedReadSnapshot($stat, @lstat($path)))) return false;
			}
			// Exclusive copy to the final directory, then durable atomic publication.
			$stage = $parent . DS . '.brendy-zip-publish-' . bin2hex(random_bytes(16));
			if (!self::copyFileWithIdentity($archive, $stage, 0600, $stageIdentity)) return false;
			return self::directoryIdentity($parent) === $parentIdentity && self::publishStagedFile($stage, $destination, $password === null ? 0640 : 0600, $stageIdentity);
		} catch (Throwable $e) { return false; }
		finally {
			if (self::directoryIdentity($parent) === $parentIdentity) {
				if ($stage !== false && $stageIdentity !== null) self::removeOwnedRegularFile($stage, $stageIdentity);
				if ($privateIdentity !== false && self::directoryIdentity($private) === $privateIdentity) self::deleteRecursive($private);
			}
		}
	}

	// Uncompress a ZIP file with complete pre-validation and extraction rollback.
	// Existing destination content is never overwritten. Files and directories
	// created by a failed extraction are removed before returning FALSE.
	public static function unzip($source, $destination, $password = null, $maxBytes = 536870912, $maxEntries = 10000)
	{
		if (!extension_loaded('zip')) return false;
		$destination = self::directoryOperationPath($destination);
		if (!is_string($source) || $destination === false || !is_file($source) || is_link($source) ||
			strpos($source . $destination, "\0") !== false) return false;
		if (($password !== null && !is_string($password)) || (is_string($password) && strlen($password) > 1024) ||
			!is_scalar($maxBytes) || !is_scalar($maxEntries)) return false;
		$maxBytes = max(1, min(1073741824, (int)$maxBytes));
		$maxEntries = max(1, min(100000, (int)$maxEntries));

		$zip = new ZipArchive();
		if ($zip->open($source) !== true) return false;
		$createdFiles = array();
		$createdDirectories = array();
		$destinationCreated = false;
		$directoryIdentities = array();
		try {
			if ($password !== null && $password !== '') $zip->setPassword($password);
			if ($zip->numFiles > $maxEntries) throw new RuntimeException('ZIP entry limit exceeded.');

			if (is_link($destination)) throw new RuntimeException('Unsafe ZIP destination.');
			if (!is_dir($destination)) {
				if (file_exists($destination) || !mkdir($destination, DIR_PERMISSIONS, true)) {
					throw new RuntimeException('Unable to create ZIP destination.');
				}
				$destinationCreated = true;
			}
			$basePath = realpath($destination);
			if ($basePath === false || is_link($destination) || !self::rememberDirectory($basePath, $directoryIdentities)) throw new RuntimeException('Invalid ZIP destination.');
			if ($destinationCreated) $createdDirectories[$basePath] = true;

			$entries = array();
			$seenEntries = array();
			$totalBytes = 0;
			for ($index = 0; $index < $zip->numFiles; $index++) {
				$stat = $zip->statIndex($index);
				if (!is_array($stat) || !isset($stat['name'], $stat['size'])) {
					throw new RuntimeException('Invalid ZIP entry metadata.');
				}
				$name = str_replace('\\', '/', (string)$stat['name']);
				if ($name === '' || strpos($name, "\0") !== false || $name[0] === '/' || strlen($name) > 4096 ||
					preg_match('/[\x00-\x1F\x7F]/', $name) === 1 || preg_match('/^[a-zA-Z]:/', $name) === 1 ||
					preg_match('//u', $name) !== 1) {
					throw new RuntimeException('Unsafe ZIP entry path.');
				}

				$isDirectory = substr($name, -1) === '/';
				$parts = explode('/', rtrim($name, '/'));
				if (count($parts) > 64) throw new RuntimeException('ZIP path depth limit exceeded.');
				$safeParts = array();
				foreach ($parts as $part) {
					$stem = strtolower((string)strtok($part, '.'));
					if ($part === '' || $part === '..' || strlen($part) > 255 || strpos($part, ':') !== false ||
						rtrim($part, " .") !== $part || preg_match('/^(?:con|prn|aux|nul|com[1-9]|lpt[1-9])$/D', $stem) === 1) {
						throw new RuntimeException('Unsafe ZIP path segment.');
					}
					if ($part !== '.') $safeParts[] = $part;
				}
				if (empty($safeParts)) throw new RuntimeException('Empty ZIP path.');
				$seenKey = strtolower(implode('/', $safeParts));
				if (isset($seenEntries[$seenKey])) throw new RuntimeException('Duplicate ZIP entry.');
				$seenEntries[$seenKey] = true;

				if (method_exists($zip, 'getExternalAttributesIndex')) {
					$operatingSystem = 0;
					$attributes = 0;
					if ($zip->getExternalAttributesIndex($index, $operatingSystem, $attributes)) {
						$unixSystem = defined('ZipArchive::OPSYS_UNIX') ? ZipArchive::OPSYS_UNIX : 3;
						if ($operatingSystem === $unixSystem) {
							$fileType = ($attributes >> 16) & 0170000;
							if ($fileType !== 0 && $fileType !== 0100000 && $fileType !== 0040000) {
								throw new RuntimeException('Special ZIP entries are not allowed.');
							}
							$isDirectory = $isDirectory || $fileType === 0040000;
						}
					}
				}

				$size = (int)$stat['size'];
				if ($size < 0 || $size > $maxBytes || $totalBytes > ($maxBytes - $size)) {
					throw new RuntimeException('ZIP size limit exceeded.');
				}
				$totalBytes += $size;
				if (!$isDirectory && isset($stat['comp_size']) && $size > 1048576) {
					$compressedSize = (int)$stat['comp_size'];
					if ($compressedSize <= 0 || ($size / $compressedSize) > 500) {
						throw new RuntimeException('Suspicious ZIP compression ratio.');
					}
				}
				$entries[] = array(
					'index' => $index,
					'name' => (string)$stat['name'],
					'relative' => implode(DS, $safeParts),
					'directory' => $isDirectory,
					'size' => $size
				);
			}

			foreach ($entries as $entry) {
				$target = $basePath . DS . $entry['relative'];
				if ($entry['directory']) {
					if (!self::ensureExtractDirectory($basePath, $entry['relative'], $createdDirectories, $directoryIdentities)) {
						throw new RuntimeException('Unable to create ZIP directory.');
					}
					continue;
				}

				$relativeParent = dirname($entry['relative']);
				if (!self::ensureExtractDirectory($basePath, $relativeParent === '.' ? '' : $relativeParent, $createdDirectories, $directoryIdentities)) {
					throw new RuntimeException('Unable to create ZIP parent directory.');
				}
				$parent = dirname($target);
				$realParent = realpath($parent);
				if (!self::directoryChainMatches($parent, $directoryIdentities) || $realParent === false || ($realParent !== $basePath && strpos($realParent, $basePath . DS) !== 0) ||
					file_exists($target) || is_link($target)) {
					throw new RuntimeException('Unsafe ZIP extraction target.');
				}

				$input = $zip->getStream($entry['name']);
				$previousMask = umask(0077);
				try { $output = is_resource($input) ? @fopen($target, 'xb') : false; }
				finally { umask($previousMask); }
				if ($input === false || $output === false) {
					if (is_resource($input)) fclose($input);
					if (is_resource($output)) fclose($output);
					throw new RuntimeException('Unable to open ZIP stream.');
				}
				$createdFiles[$target] = @fstat($output);
				if (!self::directoryChainMatches($parent, $directoryIdentities) || !self::openedFileMatchesPath($output, $target) || ($createdFiles[$target]['nlink'] ?? 0) !== 1) {
					fclose($input); fclose($output);
					throw new RuntimeException('ZIP target identity changed.');
				}
				$copied = stream_copy_to_stream($input, $output, $entry['size'] + 1);
				fclose($input);
				$flushed = ($copied === $entry['size']) && @fflush($output);
				$synced = $flushed;
				if ($flushed && function_exists('fsync')) $synced = @fsync($output);
				$identity = @fstat($output);
				$stable = self::directoryChainMatches($parent, $directoryIdentities) && self::openedFileMatchesPath($output, $target) && ($identity['nlink'] ?? 0) === 1;
				fclose($output);
				if ($copied !== $entry['size'] || !$flushed || !$synced || !$stable) {
					throw new RuntimeException('Incomplete ZIP extraction write.');
				}
				clearstatcache(true, $target);
				if (!self::directoryChainMatches($parent, $directoryIdentities) || !self::regularFileStatsMatch($identity, @lstat($target), true) || !@chmod($target, 0644)) throw new RuntimeException('ZIP target permission change failed.');
				clearstatcache(true, $target);
				$final = @lstat($target);
				if (!self::directoryChainMatches($parent, $directoryIdentities) || !self::regularFileStatsMatch($identity, $final, true) || ($final['nlink'] ?? 0) !== 1 || (($final['mode'] ?? 0) & 0777) !== 0644) throw new RuntimeException('ZIP target changed.');
			}
			foreach ($directoryIdentities as $path => $identity) if (self::directoryIdentity($path) !== $identity) throw new RuntimeException('ZIP directory changed.');
		} catch (Throwable $e) {
			$zip->close();
			self::rollbackDirectoryOperation($createdFiles, $createdDirectories, $directoryIdentities);
			return false;
		}

		if (!$zip->close()) {
			self::rollbackDirectoryOperation($createdFiles, $createdDirectories, $directoryIdentities);
			return false;
		}
		return true;
	}

	private static function ensureExtractDirectory($basePath, $relative, &$createdDirectories, &$identities)
	{
		$current = $basePath;
		if (!self::directoryChainMatches($current, $identities)) return false;
		if ($relative === '') return true;
		foreach (explode(DS, $relative) as $part) {
			$current .= DS . $part;
			if (!self::directoryChainMatches(dirname($current), $identities) || is_link($current) || (file_exists($current) && !is_dir($current))) return false;
			$created = !is_dir($current);
			if ($created && !@mkdir($current, DIR_PERMISSIONS)) return false;
			if (!self::rememberDirectory($current, $identities)) return false;
			if ($created) $createdDirectories[$current] = true;
		}
		return true;
	}

}
