<?php defined('BRENDY') or die('Brendy CMS.');

trait BrendyFilesystemSnapshots
{
	// Validate a content/restore snapshot as untrusted filesystem input. This
	// deliberately rejects symlinks, special files, nested web-server control
	// files and executable-looking payloads outside the JSON database tree.
	// PHP files inside databases are accepted only when they parse as Brendy JSON
	// database files with the mandatory direct-access guard.
	public static function validateContentSnapshot($source, $maxBytes = 1073741824, $maxFiles = 100000)
	{
		if (!is_string($source) || $source === '' || strpos($source, "\0") !== false ||
			!is_dir($source) || is_link($source) || !is_scalar($maxBytes) || !is_scalar($maxFiles)) return false;
		$root = realpath($source);
		if ($root === false || !is_dir($root)) return false;
		$maxBytes = max(1, min(1073741824, (int)$maxBytes));
		$maxFiles = max(1, min(100000, (int)$maxFiles));
		$allowedProtectionFiles = array(
			'databases/.htaccess', 'pages/.htaccess', 'uploads/.htaccess',
			'workspaces/.htaccess', 'revisions/.htaccess'
		);
		$fileCount = 0;
		$totalBytes = 0;
		try {
			$iterator = new RecursiveIteratorIterator(
				new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
				RecursiveIteratorIterator::SELF_FIRST
			);
			foreach ($iterator as $entry) {
				if ($entry->isLink()) return false;
				$path = $entry->getPathname();
				$real = $entry->getRealPath();
				if ($real === false || ($real !== $root && strpos($real, $root . DS) !== 0)) return false;
				$relative = str_replace('\\', '/', substr($path, strlen($root) + 1));
				if ($relative === '' || strlen($relative) > 4096 || strpos($relative, "\0") !== false ||
					preg_match('/[\x00-\x1F\x7F]/', $relative) === 1) return false;
				if ($entry->isDir()) continue;
				if (!$entry->isFile()) return false;
				$fileCount++;
				if ($fileCount > $maxFiles) return false;
				$size = $entry->getSize();
				if (!is_int($size) || $size < 0 || $size > $maxBytes || $totalBytes > ($maxBytes - $size)) return false;
				$totalBytes += $size;

				$basename = basename($path);
				if (function_exists('brendyIsServerControlFilename') && brendyIsServerControlFilename($basename) &&
					!in_array($relative, $allowedProtectionFiles, true)) return false;
				if (function_exists('brendyHasDangerousExecutableFilename') && brendyHasDangerousExecutableFilename($basename)) {
					if (strpos($relative, 'databases/') !== 0 || !class_exists('BrendyJsonDatabase', false)) return false;
					$check = BrendyJsonDatabase::inspectFile($path, true, min($maxBytes, 134217728));
					if (!is_array($check) || empty($check['ok'])) return false;
				}
			}
		} catch (Throwable $e) {
			return false;
		}
		return true;
	}

	// Compute a deterministic digest for a directory tree without following
	// symlinks. The digest covers each relative path, file size and SHA-256 file
	// digest in byte-sorted path order, so backup verification can detect both
	// content changes and file replacement/renaming while remaining independent
	// of filesystem iteration order and timestamps.
	public static function treeDigest($source, $maxBytes = 1073741824, $maxFiles = 100000)
	{
		if (!is_string($source) || $source === '' || strpos($source, "\0") !== false ||
			!is_dir($source) || is_link($source) || !is_scalar($maxBytes) || !is_scalar($maxFiles)) return false;
		$root = realpath($source);
		if ($root === false || !is_dir($root)) return false;
		$maxBytes = max(1, min(PHP_INT_MAX, (int)$maxBytes));
		$maxFiles = max(1, min(1000000, (int)$maxFiles));
		$files = array();
		$totalBytes = 0;
		$visited = 0;
		try {
			$iterator = new RecursiveIteratorIterator(
				new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
				RecursiveIteratorIterator::SELF_FIRST
			);
			foreach ($iterator as $entry) {
				if (++$visited > 1000000 || $iterator->getDepth() > 128 || $entry->isLink()) return false;
				$path = $entry->getPathname();
				$real = $entry->getRealPath();
				if ($real === false || ($real !== $root && strpos($real, $root . DS) !== 0)) return false;
				$relative = str_replace('\\', '/', substr($path, strlen($root) + 1));
				if ($relative === '' || strlen($relative) > 4096 || strpos($relative, "\0") !== false ||
					preg_match('/[\x00-\x1F\x7F]/', $relative) === 1) return false;
				if ($entry->isDir()) continue;
				if (!$entry->isFile() || count($files) >= $maxFiles) return false;
				$size = $entry->getSize();
				if (!is_int($size) || $size < 0 || $size > $maxBytes || $totalBytes > ($maxBytes - $size)) return false;
				$totalBytes += $size;
				$files[$relative] = array('path' => $real, 'size' => $size);
			}
		} catch (Throwable $e) {
			return false;
		}
		uksort($files, 'strcmp');
		$context = hash_init('sha256');
		foreach ($files as $relative => $entry) {
			$fileHash = self::hashFileBounded($entry['path'], 'sha256', $maxBytes, 0, $entry['size']);
			if (!is_string($fileHash) || preg_match('/^[a-f0-9]{64}$/D', $fileHash) !== 1) return false;
			hash_update($context, strlen($relative) . ':' . $relative . ':' . $entry['size'] . ':' . $fileHash . "\n");
		}
		return array(
			'algorithm' => 'sha256-tree-v1',
			'hash' => hash_final($context),
			'files' => count($files),
			'bytes' => $totalBytes
		);
	}

}
