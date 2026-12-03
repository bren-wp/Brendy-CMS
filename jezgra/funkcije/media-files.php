<?php defined('BRENDY') or die('Brendy CMS.');
/*
| Stage regular files into the protected Brendy temporary directory before a
| destructive metadata/database change. Callers can either roll the files back
| or purge the staging directory after their commit succeeds.
*/
function stageFilesForDeletion($paths, $label = 'files')
{
  if (!is_array($paths) || count($paths) > 100) return false;
  if (!is_string($label) || preg_match('/^[a-z0-9-]{1,32}$/D', $label) !== 1) $label = 'files';

  $targets = array();
  foreach ($paths as $path) {
    if (!is_string($path) || $path === '' || strpos($path, "\0") !== false) return false;
    if (!file_exists($path) && !is_link($path)) continue;
    if (!is_file($path) || is_link($path)) return false;
    $targets[] = $path;
  }
  $targets = array_values(array_unique($targets));
  if (empty($targets)) return array('directory' => null, 'files' => array());

  if (!Filesystem::directoryExists(PATH_TMP) && !Filesystem::mkdir(PATH_TMP, true)) return false;
  $stageDirectory = PATH_TMP . 'staged-delete-' . $label . '-' . bin2hex(random_bytes(8)) . DS;
  if (!Filesystem::mkdir($stageDirectory, true)) return false;

  $staged = array();
  foreach ($targets as $index => $target) {
    $stageFile = $stageDirectory . str_pad((string)$index, 3, '0', STR_PAD_LEFT) . '-' . basename($target);
    if (!Filesystem::mv($target, $stageFile)) {
      $state = array('directory' => $stageDirectory, 'files' => $staged);
      rollbackStagedDeletion($state);
      return false;
    }
    $staged[] = array('target' => $target, 'stage' => $stageFile);
  }
  return array('directory' => $stageDirectory, 'files' => $staged);
}

function rollbackStagedDeletion($state)
{
  if (!is_array($state) || !isset($state['files']) || !is_array($state['files'])) return false;
  $ok = true;
  foreach (array_reverse($state['files']) as $item) {
    if (!is_array($item) || !isset($item['target'], $item['stage']) ||
      !is_string($item['target']) || !is_string($item['stage'])) {
      $ok = false;
      continue;
    }
    if (is_file($item['stage']) && !is_link($item['stage'])) {
      if (file_exists($item['target']) || is_link($item['target']) || !Filesystem::mv($item['stage'], $item['target'])) {
        $ok = false;
      }
    }
  }
  $directory = isset($state['directory']) && is_string($state['directory']) ? $state['directory'] : null;
  if ($ok && $directory !== null && Filesystem::directoryExists($directory) && !Filesystem::deleteRecursive($directory)) {
    $ok = false;
  }
  return $ok;
}

function purgeStagedDeletion($state)
{
  if (!is_array($state) || !array_key_exists('directory', $state)) return false;
  if ($state['directory'] === null) return true;
  if (!is_string($state['directory']) || !Filesystem::directoryExists($state['directory'])) return false;
  return Filesystem::deleteRecursive($state['directory']);
}

/*
| Validate non-image user uploads using extension, decoded MIME type and a
| small magic-byte check for container formats. This prevents active content
| (HTML/SVG/PHP/shell/executables) from being smuggled behind an allowed file
| suffix. Images are delegated to validateUploadedImage().
*/
function validateUploadedAttachment($file, $originalName = null)
{
  if (!is_string($file) || !is_file($file) || is_link($file)) return false;

  $name = ($originalName === null) ? basename($file) : (string)$originalName;
  if (strlen($name) < 1 || strlen($name) > 255 || basename($name) !== $name ||
      strpos($name, "\0") !== false || brendyHasDangerousExecutableFilename($name)) return false;
  $extension = Text::lowercase(Filesystem::extension($name));
  if (!in_array($extension, $GLOBALS['ALLOWED_FILE_EXTENSIONS'], true)) return false;
  if (in_array($extension, $GLOBALS['ALLOWED_IMG_EXTENSION'], true)) {
    return validateUploadedImage($file, $name);
  }

  // Bind file size and magic bytes to one opened descriptor. JSON is capped at
  // 8 MiB and can be parsed from the same full snapshot; other attachments only
  // need a small prefix so a 100 MiB upload never becomes a 100 MiB PHP string.
  if ($extension === 'json') {
    $snapshot = Filesystem::readFileSnapshotBounded($file, 8388608, 1);
  } else {
    $snapshot = Filesystem::readFilePrefixSnapshotBounded($file, 512, BRENDY_MAX_FILE_UPLOAD_BYTES, 1);
  }
  if (!is_array($snapshot) || !isset($snapshot['data'], $snapshot['size']) ||
      !is_string($snapshot['data']) || !is_int($snapshot['size'])) return false;
  $fileSize = $snapshot['size'];
  $head = $extension === 'json' ? substr($snapshot['data'], 0, 512) : $snapshot['data'];
  if ($head === '') return false;

  $mime = Filesystem::mimeType($file);
  if (!is_string($mime) || $mime === '') return false;
  $mime = strtolower(trim(explode(';', $mime, 2)[0]));
  $blockedMime = array(
    'text/html', 'application/xhtml+xml', 'image/svg+xml', 'text/xml', 'application/xml',
    'application/x-httpd-php', 'application/x-php', 'text/x-php', 'application/x-sh',
    'application/x-shellscript', 'text/x-shellscript', 'application/x-executable',
    'application/x-sharedlib', 'application/x-msdownload', 'application/x-dosexec'
  );
  if (in_array($mime, $blockedMime, true)) return false;

  $startsWith = static function ($signature) use ($head) {
    return strncmp($head, $signature, strlen($signature)) === 0;
  };

  switch ($extension) {
    case 'pdf':
      return $mime === 'application/pdf' && $startsWith('%PDF-');
    case 'zip':
      return in_array($mime, array('application/zip', 'application/x-zip-compressed', 'application/octet-stream'), true) &&
        ($startsWith("PK\x03\x04") || $startsWith("PK\x05\x06") || $startsWith("PK\x07\x08"));
    case 'gz':
      return in_array($mime, array('application/gzip', 'application/x-gzip', 'application/octet-stream'), true) && $startsWith("\x1F\x8B");
    case 'tar':
      return in_array($mime, array('application/x-tar', 'application/octet-stream'), true) &&
        (strlen($head) >= 262 ? substr($head, 257, 5) === 'ustar' : false);
    case 'docx':
      return in_array($mime, array('application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream'), true) && $startsWith("PK\x03\x04");
    case 'xlsx':
      return in_array($mime, array('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip', 'application/octet-stream'), true) && $startsWith("PK\x03\x04");
    case 'pptx':
      return in_array($mime, array('application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip', 'application/octet-stream'), true) && $startsWith("PK\x03\x04");
    case 'doc':
    case 'xls':
    case 'ppt':
      $ole = $startsWith("\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1");
      return $ole && (strpos($mime, 'application/vnd.ms-') === 0 || in_array($mime, array('application/msword', 'application/x-ole-storage', 'application/cdfv2', 'application/octet-stream'), true));
    case 'txt':
      return in_array($mime, array('text/plain', 'application/octet-stream'), true) && strpos($head, "\0") === false;
    case 'md':
      return in_array($mime, array('text/plain', 'text/markdown', 'text/x-markdown', 'application/octet-stream'), true) && strpos($head, "\0") === false;
    case 'json':
      if (!in_array($mime, array('application/json', 'text/json', 'text/plain', 'application/octet-stream'), true) || strpos($head, "\0") !== false) return false;
      json_decode($snapshot['data'], true);
      return json_last_error() === JSON_ERROR_NONE;
    case 'mp3':
      $mp3Signature = $startsWith('ID3') || (strlen($head) >= 2 && ord($head[0]) === 0xFF && (ord($head[1]) & 0xE0) === 0xE0);
      return $mp3Signature && in_array($mime, array('audio/mpeg', 'audio/mp3', 'application/octet-stream'), true);
    case 'mp4':
      return in_array($mime, array('video/mp4', 'audio/mp4', 'application/mp4', 'application/octet-stream'), true) &&
        (strlen($head) >= 12 && substr($head, 4, 4) === 'ftyp');
    case 'wav':
      return in_array($mime, array('audio/wav', 'audio/x-wav', 'audio/wave', 'application/octet-stream'), true) &&
        strlen($head) >= 12 && substr($head, 0, 4) === 'RIFF' && substr($head, 8, 4) === 'WAVE';
    case 'ogg':
      return in_array($mime, array('audio/ogg', 'video/ogg', 'application/ogg', 'application/octet-stream'), true) && $startsWith('OggS');
  }
  return false;
}

/*
| Strictly validate an uploaded raster image. An extension alone is not a
| security boundary: the decoded MIME type and image metadata must agree.
*/
function validateUploadedImage($file, $originalName = null)
{
	if (!is_string($file) || !is_file($file) || is_link($file)) {
		return false;
	}
	$fileSize = @filesize($file);
	if (!is_int($fileSize) || $fileSize < 1 || $fileSize > BRENDY_MAX_IMAGE_UPLOAD_BYTES) {
    return false;
  }

	$name = ($originalName === null) ? basename($file) : (string)$originalName;
	if (strlen($name) < 1 || strlen($name) > 255 || basename($name) !== $name ||
			strpos($name, "\0") !== false || strpos($name, '/') !== false || strpos($name, '\\') !== false ||
			preg_match('/[\x00-\x1F\x7F]/', $name) === 1) return false;
  $extension = Text::lowercase(Filesystem::extension($name));
  $allowed = array(
    'gif' => array('image/gif'),
    'png' => array('image/png'),
    'jpg' => array('image/jpeg'),
    'jpeg' => array('image/jpeg'),
    'webp' => array('image/webp')
  );
  if (!isset($allowed[$extension])) {
    return false;
  }

  $mime = Filesystem::mimeType($file);
  if (!is_string($mime) || !in_array(strtolower($mime), $allowed[$extension], true)) {
    return false;
  }

	$imageInfo = @getimagesize($file);
	if (!is_array($imageInfo) || !isset($imageInfo[0], $imageInfo[1], $imageInfo['mime']) ||
		!in_array(strtolower($imageInfo['mime']), $allowed[$extension], true)) {
		return false;
	}
	$width = (int) $imageInfo[0];
	$height = (int) $imageInfo[1];
	return $width > 0 && $height > 0 && $width <= BRENDY_MAX_IMAGE_DIMENSION && $height <= BRENDY_MAX_IMAGE_DIMENSION &&
		($width * $height) <= BRENDY_MAX_IMAGE_PIXELS;
}

/*
| This function checks the image extension,
| generate a new filename to not overwrite the exists,
| generate the thumbnail,
| and move the image to a proper place
|
| @file		string	Path and filename of the image
| @imageDir	string	Path where the image is going to be stored
| @thumbnailDir	string	Path where the thumbnail is going to be stored, if you don't set the variable is not going to create the thumbnail
|
| @return	string/boolean	Path and filename of the new image or FALSE if there were some error
*/
function transformImage($file, $imageDir, $thumbnailDir = false)
{
  global $site;

  if (!is_string($file) || !is_string($imageDir) || $imageDir === '' ||
      strpos($file . $imageDir, "\0") !== false ||
      (!empty($thumbnailDir) && (!is_string($thumbnailDir) || strpos($thumbnailDir, "\0") !== false))) {
    return false;
  }

  // Block dotfiles
  if (strpos(basename($file), '.') === 0) {
    if (file_exists($file)) {
      @unlink($file);
    }
    return false;
  }

  // Check the extension, decoded MIME type and image metadata.
  $fileExtension = Filesystem::extension($file);
  $fileExtension = Text::lowercase($fileExtension);
  if (!in_array($fileExtension, $GLOBALS['ALLOWED_IMG_EXTENSION'], true) ||
      !validateUploadedImage($file)) {
    if (is_file($file)) {
      @unlink($file);
    }
    return false;
  }

  if (!Filesystem::directoryExists($imageDir) && !Filesystem::mkdir($imageDir, true)) {
	if (is_file($file)) @unlink($file);
    return false;
  }
  if (!Filesystem::directoryExists($imageDir)) {
	if (is_file($file)) @unlink($file);
	return false;
  }
  if (!empty($thumbnailDir) && !Filesystem::directoryExists($thumbnailDir) &&
      !Filesystem::mkdir($thumbnailDir, true)) {
	if (is_file($file)) @unlink($file);
    return false;
  }
  if (!empty($thumbnailDir) && !Filesystem::directoryExists($thumbnailDir)) {
	if (is_file($file)) @unlink($file);
	return false;
  }

  // Generate a filename to not overwrite current image if exists
  $filename = Filesystem::filename($file);

  // Additional sanitization for filenames to prevent issues with special characters
  $filenameWithoutExt = pathinfo($filename, PATHINFO_FILENAME);
  $filenameWithoutExt = Text::removeSpecialCharacters($filenameWithoutExt, '-');
  $filenameWithoutExt = Text::removeQuotes($filenameWithoutExt);
  $filenameWithoutExt = Text::removeSpaces($filenameWithoutExt, '-');
	$filenameWithoutExt = mb_substr($filenameWithoutExt, 0, 150, CHARSET);
	if ($filenameWithoutExt === '') {
		$filenameWithoutExt = 'image';
	}
	$filename = $filenameWithoutExt . '.' . $fileExtension;

	// Publish under the next available name with a bounded collision retry.
	// nextFilename() alone is advisory: another request may claim its candidate
	// before the no-clobber mv() commits.
	$image = Filesystem::moveToUniqueFilename($file, $filename, $imageDir, 16);
	if (!is_string($image) || !is_file($image) || is_link($image)) {
		if (is_file($file) && !is_link($file)) @unlink($file);
		return false;
	}
	$nextFilename = Filesystem::filename($image);
	@chmod($image, 0644);

  // Generate Thumbnail
  if (!empty($thumbnailDir) && $site->thumbnailEnable()) {
    $Image = new Image();
    // setImage() returns false when GD cannot decode the source (missing
    // format support or corrupted file). Skip saveImage() in that case and
    // log so the operator can diagnose — the original image remains stored
    // so the Media Manager can still display it via the fallback path.
    if ($Image->setImage($image, $site->thumbnailWidth(), $site->thumbnailHeight(), 'crop') === false) {
      Log::set('Thumbnail generation skipped (GD cannot decode): ' . $image, LOG_TYPE_ERROR);
    } else {
		if (!$Image->saveImage($thumbnailDir . $nextFilename, $site->thumbnailQuality())) {
			Log::set('Thumbnail generation failed while saving: ' . $thumbnailDir . $nextFilename, LOG_TYPE_ERROR);
		}
    }
  }

  return $image;
}

/*
| Builds the file list for the Media Manager. Scans originals (not thumbnails)
| and pairs each original with its matching thumbnail. Used by list-images.php
| and the Media Manager preload in media.php.
|
| The thumbnail filename usually matches the original, but can differ:
|  - Legacy uploads: before commit 82f30f8b thumbnails were forced to .jpg, so
|    pre-existing pairs may have different extensions (e.g., original test.png
|    with thumbnail test.jpg).
|  - Thumbnail generation disabled or failed: no thumbnail file exists at all.
|    In that case 'thumbnail' is returned as an empty string so the client can
|    fall back to the original image URL instead of building a broken
|    PAGE_THUMBNAILS_URL + filename that would 404.
|
| @imagePath     string  Filesystem path to the originals directory (trailing DS)
| @thumbnailPath string  Filesystem path to the thumbnails directory (trailing DS)
| @chunk         int     Chunk size for pagination
|
| @return array[]  Array of chunks; each chunk is an array of items with keys
|                  'filename' (original) and 'thumbnail' (resolved preview).
*/
function mediaManagerCollectImages($imagePath, $query = '')
{
  global $site;
  if (!is_string($imagePath) || !is_dir($imagePath) || is_link($imagePath) || !is_string($query) ||
      mb_strlen($query, CHARSET) > 100 || strpos($query, "\0") !== false) return array();
  $query = trim($query);
  $queryLower = $query === '' ? '' : Text::lowercase($query);
  $logoFilename = ($site && method_exists($site, 'logo')) ? $site->logo(false) : '';
  $files = array();
  try {
    $iterator = new DirectoryIterator($imagePath);
    foreach ($iterator as $entry) {
      if ($entry->isDot() || $entry->isLink() || !$entry->isFile()) continue;
      $filename = $entry->getFilename();
      if (strlen($filename) > 255 || preg_match('/[\x00-\x1F\x7F]/', $filename) ||
          strpos($filename, '/') !== false || strpos($filename, '\\') !== false ||
          ($logoFilename && $filename === $logoFilename)) continue;
      $extension = Text::lowercase(pathinfo($filename, PATHINFO_EXTENSION));
      if (!in_array($extension, $GLOBALS['ALLOWED_IMG_EXTENSION'], true)) continue;
      if ($queryLower !== '' && mb_strpos(Text::lowercase($filename), $queryLower, 0, CHARSET) === false) continue;
      $files[] = array('filename' => $filename, 'modified' => $entry->getMTime());
      if (count($files) >= 10000) break;
    }
  } catch (UnexpectedValueException $e) {
    return array();
  }
  usort($files, static function ($a, $b) {
    if (MEDIA_MANAGER_SORT_BY_DATE && $a['modified'] !== $b['modified']) return $b['modified'] <=> $a['modified'];
    return strnatcasecmp($a['filename'], $b['filename']);
  });
  return $files;
}

function mediaManagerResolveImageItems($files, $imagePath, $thumbnailPath)
{
  if (!is_array($files) || !is_string($imagePath) || !is_string($thumbnailPath)) return array();
  $items = array();
  foreach (array_slice($files, 0, 10000) as $file) {
    if (!is_array($file) || !isset($file['filename']) || !is_string($file['filename'])) continue;
    $filename = $file['filename'];
    $thumbnail = '';
    if (is_file($thumbnailPath . $filename) && !is_link($thumbnailPath . $filename)) {
      $thumbnail = $filename;
    } else {
      $base = pathinfo($filename, PATHINFO_FILENAME);
      $candidate = $base . '.jpg';
      if ($candidate !== $filename && is_file($thumbnailPath . $candidate) && !is_link($thumbnailPath . $candidate) &&
          !is_file($imagePath . $candidate)) $thumbnail = $candidate;
    }
    $items[] = array('filename' => $filename, 'thumbnail' => $thumbnail);
  }
  return $items;
}

/** Efficient server-side page for Media Manager. Thumbnail lookups are limited to the requested page. */
function mediaManagerImagePage($imagePath, $thumbnailPath, $pageNumber, $itemsPerPage, $query = '')
{
  if (!is_int($pageNumber) || $pageNumber < 1 || $pageNumber > 100000 || !is_int($itemsPerPage) ||
      $itemsPerPage < 1 || $itemsPerPage > 100 || !is_string($thumbnailPath)) {
    return array('numberOfPages' => 0, 'totalFiles' => 0, 'files' => array());
  }
  $files = mediaManagerCollectImages($imagePath, $query);
  $totalFiles = count($files);
  $numberOfPages = $totalFiles > 0 ? (int)ceil($totalFiles / $itemsPerPage) : 0;
  $offset = ($pageNumber - 1) * $itemsPerPage;
  $pageFiles = $offset < $totalFiles ? array_slice($files, $offset, $itemsPerPage) : array();
  return array(
    'numberOfPages' => $numberOfPages,
    'totalFiles' => $totalFiles,
    'files' => mediaManagerResolveImageItems($pageFiles, $imagePath, $thumbnailPath)
  );
}

/* Backward-compatible full-list wrapper retained for third-party/admin integrations. */
function mediaManagerListImages($imagePath, $thumbnailPath, $chunk, $query = '')
{
  if (!is_int($chunk) || $chunk < 1 || $chunk > 100 || !is_string($thumbnailPath)) return array();
  $files = mediaManagerCollectImages($imagePath, $query);
  $items = mediaManagerResolveImageItems($files, $imagePath, $thumbnailPath);
  return $items ? array_chunk($items, $chunk) : array();
}

function downloadRestrictedFile($file)
{
	if (!is_string($file) || $file === '' || strpos($file, "\0") !== false ||
		!is_file($file) || is_link($file)) return false;

	$handle = @fopen($file, 'rb');
	if ($handle === false) return false;
	$stat = @fstat($handle);
	if (!Filesystem::openedFileMatchesPath($handle, $file, true) || !is_array($stat) ||
		!isset($stat['size']) || !is_int($stat['size']) || $stat['size'] < 0) {
		@fclose($handle);
		return false;
	}
	$size = $stat['size'];
	$name = basename($file);
	$fallbackName = preg_replace('/[^A-Za-z0-9._-]/', '_', $name);
	if (!is_string($fallbackName) || $fallbackName === '') $fallbackName = 'download.bin';
	if (!headers_sent()) {
		header('Content-Description: File Transfer');
		header('Content-Type: application/octet-stream');
		header('X-Content-Type-Options: nosniff');
		header("Content-Disposition: attachment; filename=\"{$fallbackName}\"; filename*=UTF-8''" . rawurlencode($name));
		header('Cache-Control: no-store, max-age=0');
		header('Content-Length: ' . $size);
	}

	$read = 0;
	while ($read < $size) {
		$chunk = @fread($handle, min(1048576, $size - $read));
		if (!is_string($chunk) || $chunk === '') {
			@fclose($handle);
			return false;
		}
		$length = strlen($chunk);
		if ($length > ($size - $read)) {
			@fclose($handle);
			return false;
		}
		echo $chunk;
		$read += $length;
	}
	$closed = @fclose($handle);
	if ($read !== $size || !$closed) return false;
	exit(0);
}

