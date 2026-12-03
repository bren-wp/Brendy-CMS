<?php defined('BRENDY') or die('Brendy CMS.');

trait BrendyFilesystemBoundedReads
{
	/**
	 * Read a regular file and its descriptor metadata from one bounded snapshot.
	 * The returned metadata belongs to the exact bytes in `data`, which allows
	 * HTTP responders to build Content-Length/ETag/Last-Modified without a second
	 * pathname stat that could race an atomic replacement.
	 *
	 * @return array|false Array with data, size, mtime, dev and ino.
	 */
	public static function readFileSnapshotBounded($pathname, $maxBytes, $minBytes = 0)
	{
		if (!is_string($pathname) || $pathname === '' || strpos($pathname, "\0") !== false ||
			!is_int($maxBytes) || !is_int($minBytes) || $minBytes < 0 || $maxBytes < $minBytes ||
			$maxBytes > 1073741824 || is_link($pathname) || !is_file($pathname)) return false;

		$handle = @fopen($pathname, 'rb');
		if ($handle === false) return false;
		try {
			$before = @fstat($handle);
			$pathBefore = @lstat($pathname);
			if (is_link($pathname) || !self::regularFileStatsMatch($before, $pathBefore, true)) return false;
			$size = isset($before['size']) && is_int($before['size']) ? $before['size'] : -1;
			if ($size < $minBytes || $size > $maxBytes) return false;

			$data = @stream_get_contents($handle, $maxBytes + 1);
			if (!is_string($data) || strlen($data) !== $size) return false;

			clearstatcache(true, $pathname);
			$after = @fstat($handle);
			$pathAfter = @lstat($pathname);
			if (is_link($pathname) || !self::unchangedReadSnapshot($before, $after) ||
				!self::regularFileStatsMatch($after, $pathAfter, true) ||
				!isset($after['size']) || !is_int($after['size']) || $after['size'] !== $size) return false;

			return array(
				'data' => $data,
				'size' => $size,
				'mtime' => isset($after['mtime']) && is_int($after['mtime']) ? $after['mtime'] : 0,
				'dev' => isset($after['dev']) && is_int($after['dev']) ? $after['dev'] : 0,
				'ino' => isset($after['ino']) && is_int($after['ino']) ? $after['ino'] : 0
			);
		} finally {
			@fclose($handle);
		}
	}


	/**
	 * Read only a bounded prefix while still returning metadata for the complete
	 * regular file from the same descriptor snapshot. Useful for magic-byte and
	 * lightweight type checks on large uploads without loading the whole file.
	 *
	 * @return array|false Array with data (prefix), size, mtime, dev and ino.
	 */
	public static function readFilePrefixSnapshotBounded($pathname, $prefixBytes, $maxBytes, $minBytes = 0)
	{
		if (!is_string($pathname) || $pathname === '' || strpos($pathname, "\0") !== false ||
			!is_int($prefixBytes) || $prefixBytes < 1 || $prefixBytes > 1048576 ||
			!is_int($maxBytes) || !is_int($minBytes) || $minBytes < 0 || $maxBytes < $minBytes ||
			$maxBytes > 1073741824 || is_link($pathname) || !is_file($pathname)) return false;

		$handle = @fopen($pathname, 'rb');
		if ($handle === false) return false;
		try {
			$before = @fstat($handle);
			$pathBefore = @lstat($pathname);
			if (is_link($pathname) || !self::regularFileStatsMatch($before, $pathBefore, true)) return false;
			$size = isset($before['size']) && is_int($before['size']) ? $before['size'] : -1;
			if ($size < $minBytes || $size > $maxBytes) return false;

			$wanted = min($prefixBytes, $size);
			$data = $wanted > 0 ? @fread($handle, $wanted) : '';
			if (!is_string($data) || strlen($data) !== $wanted) return false;

			clearstatcache(true, $pathname);
			$after = @fstat($handle);
			$pathAfter = @lstat($pathname);
			if (is_link($pathname) || !self::unchangedReadSnapshot($before, $after) ||
				!self::regularFileStatsMatch($after, $pathAfter, true) ||
				!isset($after['size']) || !is_int($after['size']) || $after['size'] !== $size) return false;

			return array(
				'data' => $data,
				'size' => $size,
				'mtime' => isset($after['mtime']) && is_int($after['mtime']) ? $after['mtime'] : 0,
				'dev' => isset($after['dev']) && is_int($after['dev']) ? $after['dev'] : 0,
				'ino' => isset($after['ino']) && is_int($after['ino']) ? $after['ino'] : 0
			);
		} finally {
			@fclose($handle);
		}
	}

	/**
	 * Read only the bytes from a bounded descriptor snapshot.
	 *
	 * @return string|false
	 */
	public static function readFileBounded($pathname, $maxBytes, $minBytes = 0)
	{
		$snapshot = self::readFileSnapshotBounded($pathname, $maxBytes, $minBytes);
		return is_array($snapshot) && isset($snapshot['data']) && is_string($snapshot['data'])
			? $snapshot['data'] : false;
	}

	/**
	 * Hash a regular file through one bounded descriptor snapshot. Multiple
	 * algorithms are updated in the same streaming pass so page integrity can
	 * keep its legacy MD5 field without reading the content twice.
	 *
	 * @return array|false Map of normalized algorithm => lowercase digest.
	 */
	public static function hashFileDigestsBounded($pathname, $algorithms, $maxBytes = 1073741824, $minBytes = 0, $expectedBytes = null)
	{
		if (!is_string($pathname) || $pathname === '' || strpos($pathname, "\0") !== false ||
			!is_array($algorithms) || empty($algorithms) || count($algorithms) > 4 ||
			!is_int($maxBytes) || !is_int($minBytes) || $minBytes < 0 || $maxBytes < $minBytes ||
			$maxBytes > 1073741824 || ($expectedBytes !== null && (!is_int($expectedBytes) || $expectedBytes < $minBytes || $expectedBytes > $maxBytes)) ||
			is_link($pathname) || !is_file($pathname)) return false;

		$allowed = array('sha256' => true, 'md5' => true);
		$contexts = array();
		foreach ($algorithms as $algorithm) {
			if (!is_string($algorithm)) return false;
			$algorithm = strtolower(trim($algorithm));
			if (!isset($allowed[$algorithm]) || isset($contexts[$algorithm])) return false;
			$contexts[$algorithm] = hash_init($algorithm);
		}

		$handle = @fopen($pathname, 'rb');
		if ($handle === false) return false;
		try {
			$before = @fstat($handle);
			$pathBefore = @lstat($pathname);
			if (is_link($pathname) || !self::regularFileStatsMatch($before, $pathBefore, true)) return false;
			$size = isset($before['size']) && is_int($before['size']) ? $before['size'] : -1;
			if ($size < $minBytes || $size > $maxBytes || ($expectedBytes !== null && $size !== $expectedBytes)) return false;

			$read = 0;
			if (count($contexts) === 1) {
				// Native bounded streaming avoids allocating PHP chunks for the common
				// SHA-256-only recovery path; preserve the exact byte-count and stat checks.
				$read = @hash_update_stream(reset($contexts), $handle, $size);
			} else {
				// Multiple digests still share one bounded read of the file.
				while (!feof($handle)) {
					$remaining = $size - $read;
					if ($remaining <= 0) break;
					$chunk = @fread($handle, min(1048576, $remaining));
					if (!is_string($chunk) || $chunk === '') return false;
					$length = strlen($chunk);
					if ($length > $remaining) return false;
					foreach ($contexts as $context) hash_update($context, $chunk);
					$read += $length;
				}
			}
			if ($read !== $size) return false;

			clearstatcache(true, $pathname);
			$after = @fstat($handle);
			$pathAfter = @lstat($pathname);
			if (is_link($pathname) || !self::unchangedReadSnapshot($before, $after) ||
				!self::regularFileStatsMatch($after, $pathAfter, true) ||
				!isset($after['size']) || !is_int($after['size']) || $after['size'] !== $size) return false;

			$result = array();
			foreach ($contexts as $algorithm => $context) $result[$algorithm] = hash_final($context);
			return $result;
		} finally {
			@fclose($handle);
		}
	}

	public static function hashFileBounded($pathname, $algorithm = 'sha256', $maxBytes = 1073741824, $minBytes = 0, $expectedBytes = null)
	{
		$digests = self::hashFileDigestsBounded($pathname, array($algorithm), $maxBytes, $minBytes, $expectedBytes);
		$algorithm = is_string($algorithm) ? strtolower(trim($algorithm)) : '';
		return is_array($digests) && isset($digests[$algorithm]) ? $digests[$algorithm] : false;
	}

}
