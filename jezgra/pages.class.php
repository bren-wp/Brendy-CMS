<?php defined('BRENDY') or die('Brendy CMS.');

require_once __DIR__ . '/stranice/page-queries.trait.php';
require_once __DIR__ . '/stranice/page-fields.trait.php';
require_once __DIR__ . '/stranice/page-scheduler.trait.php';

class Pages extends BrendyJsonDatabase
{
	use BrendyPagesQueries, BrendyPagesFields, BrendyPagesScheduler;

	protected $parentKeyList = array();
	public $dbFields = array(
		'title' => '',
		'description' => '',
		'username' => '',
		'tags' => array(),
		'type' => 'published', // published, static, draft, sticky, scheduled, autosave
		'date' => '',
		'dateModified' => '',
		'position' => 0,
		'coverImage' => '',
		'category' => '',
		'md5file' => '',
		'contentHash' => '',
		'uuid' => '',
		'allowComments' => true,
		'template' => '',
		'noindex' => false,
		'nofollow' => false,
		'noarchive' => false,
		'custom' => array()
	);

	function __construct()
	{
		parent::__construct(DB_PAGES);
	}

	public function getDefaultFields()
	{
		return $this->dbFields;
	}

	// Return an array with the database for a page, FALSE otherwise
	public function getPageDB($key)
	{
		if ($this->exists($key)) {
			return $this->db[$key];
		}

		return false;
	}

	// Return TRUE if the page exists, FALSE otherwise
	public function exists($key)
	{
		return $this->hasArrayRow($key);
	}

	// Create a new page
	// This function returns the key of the new page
	public function add($args)
	{
		if (!is_array($args)) {
			return false;
		}
		if ((array_key_exists('slug', $args) && !is_string($args['slug'])) ||
			(array_key_exists('parent', $args) && !is_string($args['parent'])) ||
			(isset($args['slug']) && strlen($args['slug']) > 1000) ||
			(isset($args['parent']) && strlen($args['parent']) > 200)) {
			return false;
		}
		$row = array();

		// Predefined values
		foreach ($this->dbFields as $field => $value) {
			if ($field === 'tags') {
				$tags = '';
				if (isset($args['tags'])) {
					if (!is_string($args['tags'])) return false;
					$tags = $args['tags'];
				}
				$finalValue = $this->generateTags($tags);
				if ($finalValue === false) return false;
			} elseif ($field === 'custom') {
				$row['custom'] = $this->normalizeCustomValues(isset($args['custom']) ? $args['custom'] : array());
				if ($row['custom'] === false) return false;
				continue;
			} elseif (isset($args[$field])) {
				$valid = false;
				$finalValue = $this->normalizeRowField($field, $args[$field], $value, true, $valid);
				if (!$valid) return false;
			} else {
				// Default value for the field if not defined
				$finalValue = $value;
			}
			$row[$field] = $finalValue;
		}

		// Content
		// This variable is not belong to the database so is not defined in $row
		if (isset($args['content']) && (!is_string($args['content']) || strlen($args['content']) > BRENDY_MAX_CONTENT_BYTES)) {
			return false;
		}
		$contentRaw = isset($args['content']) ? $args['content'] : '';

		// Parent
		// This variable is not belong to the database so is not defined in $row
		$parent = '';
		if (array_key_exists('parent', $args) && $args['parent'] !== '') {
			$parent = $args['parent'];
			if (!$this->exists($parent)) {
				return false;
			}
			$row['type'] = $this->db[$parent]['type']; // get the parent type
		}

		// Slug from the title or the content
		// This variable is not belong to the database so is not defined in $row
		if (!array_key_exists('slug', $args) || $args['slug'] === '') {
			if (isset($row['title']) && is_string($row['title']) && $row['title'] !== '') {
				$slug = $this->generateSlug($row['title']);
			} else {
				$slug = $this->generateSlug($contentRaw);
			}
		} else {
			$slug = $args['slug'];
		}

		// Generate key
		// This variable is not belong to the database so is not defined in $row
		$key = $this->generateKey($slug, $parent);
		if (!is_string($key) || $key === '') return false;

		// Generate UUID
		if (!in_array($row['type'], array('published', 'static', 'draft', 'sticky', 'scheduled', 'autosave'), true)) {
			return false;
		}
		if (empty($row['uuid'])) {
			$row['uuid'] = $this->generateUUID();
		} elseif (!is_string($row['uuid']) ||
			preg_match($row['type'] === 'autosave' ? '/^autosave-[a-f0-9]{32}$/iD' : '/^[a-f0-9]{32}$/iD', $row['uuid']) !== 1) {
			return false;
		}
		if ($this->getByUUID($row['uuid']) !== false) {
			return false;
		}

		// Validate date
		if (!Valid::date($row['date'], DB_DATE_FORMAT)) {
			$row['date'] = Date::current(DB_DATE_FORMAT);
		}

		// Schedule page
		if (($row['date'] > Date::current(DB_DATE_FORMAT)) && ($row['type'] === 'published')) {
			$row['type'] = 'scheduled';
		}

		// Create the directory
		if (Filesystem::mkdir(PATH_PAGES . $key, true) === false) {
			Log::set(__METHOD__ . LOG_SEP . 'Error occurred when trying to create the directory [' . PATH_PAGES . $key . ']', LOG_TYPE_ERROR);
			return false;
		}

		// Create the index.txt and save the file
		if (!$this->writeContentFile(PATH_PAGES . $key . DS . FILENAME, $contentRaw)) {
			Log::set(__METHOD__ . LOG_SEP . 'Error occurred when trying to create the content in the file [' . FILENAME . ']', LOG_TYPE_ERROR);
			Filesystem::deleteRecursive(PATH_PAGES . $key);
			return false;
		}

		// Keep the legacy MD5 field and canonical SHA-256 in one bounded descriptor
		// pass so a path replacement cannot make the two digests describe different bytes.
		$contentDigests = Filesystem::hashFileDigestsBounded(
			PATH_PAGES . $key . DS . FILENAME, array('md5', 'sha256'), BRENDY_MAX_CONTENT_BYTES
		);
		$row['md5file'] = is_array($contentDigests) && isset($contentDigests['md5']) ? $contentDigests['md5'] : false;
		$row['contentHash'] = is_array($contentDigests) && isset($contentDigests['sha256']) ? $contentDigests['sha256'] : false;
		if ($row['md5file'] === false || $row['contentHash'] === false) {
			Filesystem::deleteRecursive(PATH_PAGES . $key);
			return false;
		}

		$uploadPath = PATH_UPLOADS_PAGES . $row['uuid'];
		$createdUploadPath = false;
		if (is_link($uploadPath) || (file_exists($uploadPath) && !is_dir($uploadPath))) {
			Filesystem::deleteRecursive(PATH_PAGES . $key);
			return false;
		}
		if (!is_dir($uploadPath)) {
			if (!Filesystem::mkdir($uploadPath, true)) {
				Filesystem::deleteRecursive(PATH_PAGES . $key);
				return false;
			}
			$createdUploadPath = true;
		}

		// Insert in database
		$this->db[$key] = $row;

		// Sort database
		$this->sortBy();

		// Maintain the legacy page-key media alias through the canonical UUID
		// directory. Nested aliases must not traverse a parent symlink; the shared
		// helper resolves their physical parent UUID directory instead. Alias
		// availability is compatibility-only, so inability to create it must not
		// discard otherwise valid content stored under the canonical UUID path.
		$aliasCreated = false;
		if (!brendyEnsurePageUploadAlias($key, $this->db, $aliasCreated)) {
			Log::set(__METHOD__ . LOG_SEP . 'Unable to create page upload alias: ' . $key, LOG_TYPE_WARN);
		}

		// Save database
		if (!$this->save()) {
			if ($aliasCreated) brendyRemovePageUploadAlias($key, $this->db);
			unset($this->db[$key]);
			Filesystem::deleteRecursive(PATH_PAGES . $key);
			if ($createdUploadPath) {
				Filesystem::deleteRecursive($uploadPath);
			}
			return false;
		}

		return $key;
	}

	// Edit a page
	// This function do not edit the current row from the table -
	// - instead of that the function creates a new row and is completed by the current -
	// - values of the page and then the old row is deleted and the new row is inserted.
	public function edit($args)
	{
		if (!is_array($args) || !isset($args['key']) || !is_string($args['key']) || !$this->exists($args['key'])) {
			return false;
		}
		if ((array_key_exists('slug', $args) && !is_string($args['slug'])) ||
			(array_key_exists('parent', $args) && !is_string($args['parent'])) ||
			(isset($args['slug']) && strlen($args['slug']) > 1000) ||
			(isset($args['parent']) && strlen($args['parent']) > 200)) {
			return false;
		}
		// This is the new row for the table and is going to replace the old row
		$row = array();

		// Current key
		// This variable is not belong to the database so is not defined in $row
		$key = $args['key'];

		// Check values from the arguments ($args)
		// If some field is missing the current value is taken
		foreach ($this->dbFields as $field => $value) {
			if (($field === 'tags') && isset($args['tags'])) {
				if (!is_string($args['tags'])) return false;
				$finalValue = $this->generateTags($args['tags']);
				if ($finalValue === false) return false;
			} elseif ($field === 'custom') {
				$existingCustom = isset($this->db[$key]['custom']) && is_array($this->db[$key]['custom'])
					? $this->db[$key]['custom']
					: array();
				$row['custom'] = $this->normalizeCustomValues(
					isset($args['custom']) ? $args['custom'] : array(),
					$existingCustom
				);
				if ($row['custom'] === false) return false;
				continue;
			} elseif (isset($args[$field])) {
				$valid = false;
				$finalValue = $this->normalizeRowField($field, $args[$field], $value, true, $valid);
				if (!$valid) return false;
			} else {
				// Default value from the current row
				$stored = array_key_exists($field, $this->db[$key]) ? $this->db[$key][$field] : $value;
				$valid = false;
				$finalValue = $this->normalizeRowField($field, $stored, $value, false, $valid);
				if (!$valid) return false;
			}
			$row[$field] = $finalValue;
		}

		// Parent
		// Parent is not stored as a separate field; it is encoded in the page key.
		// When callers omit the parent (for example revision restore or a partial API
		// update), preserve the current immediate parent. An explicitly supplied empty
		// string still means "move this page to the root".
		$separator = strrpos($key, '/');
		$parent = ($separator === false) ? '' : substr($key, 0, $separator);
		if (array_key_exists('parent', $args)) {
			if (!is_string($args['parent'])) return false;
			$parent = $args['parent'];
		}
		if ($parent !== '') {
			if (!$this->exists($parent) || $parent === $key || Text::startsWith($parent, $key . '/')) {
				return false;
			}
			$row['type'] = $this->db[$parent]['type']; // children inherit the parent type
		}

		// Slug
		// If the user change the slug the page key changes
		// If the user send an empty slug the page key doesn't change
		// This variable is not belong to the database so is not defined in $row
		if (!array_key_exists('slug', $args) || $args['slug'] === '') {
			$explode = explode('/', $key);
			$slug = end($explode);
		} else {
			$slug = $args['slug'];
		}

		// New key
		// The key of the page can change if the user change the slug or the parent, -
		// - if the user doesn't change the slug or the parent the key is going to be the same -
		// - as the current key.
		// This variable is not belong to the database so is not defined in $row
		$newKey = $this->generateKey($slug, $parent, false, $key);
		if (!is_string($newKey) || $newKey === '') return false;
		if (!in_array($row['type'], array('published', 'static', 'draft', 'sticky', 'scheduled', 'autosave'), true) ||
			!isset($row['uuid']) || !is_string($row['uuid']) ||
			$row['uuid'] !== $this->db[$key]['uuid']) {
			return false;
		}
		if (isset($args['content']) && (!is_string($args['content']) || strlen($args['content']) > BRENDY_MAX_CONTENT_BYTES)) {
			return false;
		}

		// if the date in the arguments is not valid, take the value from the old row
		if (!Valid::date($row['date'], DB_DATE_FORMAT)) {
			$row['date'] = $this->db[$key]['date'];
		}

		// Modified date
		$row['dateModified'] = Date::current(DB_DATE_FORMAT);

		// Schedule page
		if (($row['date'] > Date::current(DB_DATE_FORMAT)) && ($row['type'] === 'published')) {
			$row['type'] = 'scheduled';
		}

		// Provjeri ciljne ključeve potomaka prije premještanja fizičkih datoteka.
		if ($newKey !== $key) {
			foreach ($this->getDescendants($key) as $descendantKey) {
				$targetKey = $newKey . substr($descendantKey, strlen($key));
				if (!isValidPageKey($targetKey) || array_key_exists($targetKey, $this->db)) return false;
			}
		}

		$oldDatabase = $this->db;
		$oldContentPath = PATH_PAGES . $key . DS . FILENAME;
		if (!is_file($oldContentPath) || is_link($oldContentPath)) {
			return false;
		}
		$oldContent = isset($args['content']) ? Filesystem::readFileBounded($oldContentPath, BRENDY_MAX_CONTENT_BYTES, 0) : null;
		if (isset($args['content']) && !is_string($oldContent)) {
			return false;
		}

		// Move the directory from old key to new key only if the keys are different.
		$moved = false;
		if ($newKey !== $key) {
			if (Filesystem::mv(PATH_PAGES . $key, PATH_PAGES . $newKey) === false) {
				Log::set(__METHOD__ . LOG_SEP . 'Error occurred when trying to move the directory to ' . PATH_PAGES . $newKey);
				return false;
			}
			$moved = true;
		}

		// Replace content atomically, including when it is intentionally empty.
		$contentPath = PATH_PAGES . $newKey . DS . FILENAME;
		if (isset($args['content']) && !$this->writeContentFile($contentPath, $args['content'])) {
			if ($moved) {
				Filesystem::mv(PATH_PAGES . $newKey, PATH_PAGES . $key);
			}
			Log::set(__METHOD__ . LOG_SEP . 'Error occurred when trying to put the content in the file ' . FILENAME);
			return false;
		}

		// Remove the old row
		unset($this->db[$key]);

		// Reindex descendants before committing the new parent key. Abort on any
		// collision instead of silently overwriting an unrelated database row.
		if ($newKey !== $key && !$this->reindexChildren($key, $newKey)) {
			$this->db = $oldDatabase;
			$this->rollbackPageEdit($key, $newKey, $moved, $oldContent);
			return false;
		}

		$contentDigests = Filesystem::hashFileDigestsBounded(
			$contentPath, array('md5', 'sha256'), BRENDY_MAX_CONTENT_BYTES
		);
		$row['md5file'] = is_array($contentDigests) && isset($contentDigests['md5']) ? $contentDigests['md5'] : false;
		$row['contentHash'] = is_array($contentDigests) && isset($contentDigests['sha256']) ? $contentDigests['sha256'] : false;
		if ($row['md5file'] === false || $row['contentHash'] === false) {
			$this->db = $oldDatabase;
			$this->rollbackPageEdit($key, $newKey, $moved, $oldContent);
			return false;
		}

		// A page tree has one visibility/type boundary. Moving a parent below a
		// different parent or changing its type through the regular editor must not
		// leave published descendants below a draft/static root (or vice versa).
		$oldType = isset($oldDatabase[$key]['type']) && is_string($oldDatabase[$key]['type'])
			? $oldDatabase[$key]['type'] : '';
		if ($row['type'] !== $oldType) {
			foreach ($this->getDescendants($newKey) as $descendantKey) {
				if (!isset($this->db[$descendantKey]) || !is_array($this->db[$descendantKey])) {
					$this->db = $oldDatabase;
					$this->rollbackPageEdit($key, $newKey, $moved, $oldContent);
					return false;
				}
				$this->db[$descendantKey]['type'] = $row['type'];
			}
		}

		// Insert in database the new row
		$this->db[$newKey] = $row;

		// Sort database
		$this->sortBy();

		// Save database. If this fails, restore both the in-memory database and
		// page content/directory so metadata and files cannot diverge.
		if (!$this->save()) {
			$this->db = $oldDatabase;
			$this->rollbackPageEdit($key, $newKey, $moved, $oldContent);
			return false;
		}

		if ($moved) {
			// Create the new compatibility alias first so a failure never destroys a
			// still-working old URL. The canonical UUID media path remains authoritative.
			$newAliasCreated = false;
			if (!brendyEnsurePageUploadAlias($newKey, $this->db, $newAliasCreated)) {
				Log::set(__METHOD__ . LOG_SEP . 'Unable to create renamed page upload alias: ' . $newKey, LOG_TYPE_WARN);
			} elseif (!brendyRemovePageUploadAlias($key, $oldDatabase)) {
				Log::set(__METHOD__ . LOG_SEP . 'Unable to remove stale page upload alias: ' . $key, LOG_TYPE_WARN);
			}
		}

		return $newKey;
	}

	// Reindex every descendant when a page key changes. Only the leading
	// hierarchy prefix is replaced; repeated parent text deeper in the key must
	// remain untouched (a/a/c -> b/a/c, not b/b/c).
	public function reindexChildren($oldParentKey, $newParentKey)
	{
		if (!is_string($oldParentKey) || !is_string($newParentKey) ||
			$oldParentKey === '' || $newParentKey === '' || $oldParentKey === $newParentKey) {
			return false;
		}

		$oldPrefix = $oldParentKey . '/';
		$newPrefix = $newParentKey . '/';
		$mappings = array();
		$sourceKeys = array();

		foreach ($this->db as $key => $fields) {
			if (!is_string($key) || !Text::startsWith($key, $oldPrefix)) continue;
			$suffix = substr($key, strlen($oldPrefix));
			if ($suffix === '') return false;
			$targetKey = $newPrefix . $suffix;
			if (!isValidPageKey($targetKey) || isset($mappings[$targetKey])) return false;
			$mappings[$targetKey] = array('source' => $key, 'fields' => $fields);
			$sourceKeys[$key] = true;
		}

		// Detect target collisions before mutating anything. A corrupted/orphaned
		// row at the destination must never be overwritten by a subtree rename.
		foreach ($mappings as $targetKey => $item) {
			if (array_key_exists($targetKey, $this->db) && !isset($sourceKeys[$targetKey])) return false;
		}

		foreach ($mappings as $targetKey => $item) unset($this->db[$item['source']]);
		foreach ($mappings as $targetKey => $item) $this->db[$targetKey] = $item['fields'];
		return true;
	}

	public function delete($key)
	{
		if (!isValidPageKey($key)) {
			return false;
		}

		// Page doesn't exist in database
		if (!$this->exists($key)) {
			Log::set(__METHOD__ . LOG_SEP . 'The page does not exist. Key: ' . $key);
			return false;
		}

		// A parent cannot be removed while descendants still reference its key.
		if (!empty($this->getDescendants($key))) {
			Log::set(__METHOD__ . LOG_SEP . 'Cannot delete a page with descendants: ' . $key, LOG_TYPE_ERROR);
			return false;
		}

		$pagePath = PATH_PAGES . $key;
		if (!is_dir($pagePath) || is_link($pagePath)) {
			return false;
		}
		$uuid = $this->getUUID($key);
		if (!is_string($uuid) || preg_match('/^(?:autosave-)?[a-f0-9]{32}$/iD', $uuid) !== 1) return false;
		$uploadsPath = PATH_UPLOADS_PAGES . $uuid;
		$staging = PATH_TMP . 'page-delete-' . bin2hex(random_bytes(8)) . DS;
		if (!Filesystem::mkdir($staging, true) || !Filesystem::mv($pagePath, $staging . 'page')) {
			if (Filesystem::directoryExists($staging)) Filesystem::deleteRecursive($staging);
			return false;
		}
		$movedUploads = false;
		$restoreStaging = function () use ($staging, $pagePath, $uploadsPath, &$movedUploads) {
			$success = true;
			if ($movedUploads && Filesystem::directoryExists($staging . 'uploads')) {
				if (!Filesystem::mv($staging . 'uploads', $uploadsPath)) $success = false;
			}
			if (Filesystem::directoryExists($staging . 'page')) {
				if (!Filesystem::mv($staging . 'page', $pagePath)) $success = false;
			}
			// Never purge staged data after a failed restore. Keeping it in PATH_TMP
			// is preferable to turning a recoverable transaction failure into data loss.
			if ($success && Filesystem::directoryExists($staging) && !Filesystem::deleteRecursive($staging)) $success = false;
			if (!$success) Log::set(__METHOD__ . LOG_SEP . 'Incomplete page-delete rollback; staged data preserved at ' . $staging, LOG_TYPE_ERROR);
			return $success;
		};

		if (is_dir($uploadsPath) && !is_link($uploadsPath)) {
			if (!Filesystem::mv($uploadsPath, $staging . 'uploads')) {
				$restoreStaging();
				return false;
			}
			$movedUploads = true;
		} elseif (file_exists($uploadsPath) || is_link($uploadsPath)) {
			$restoreStaging();
			return false;
		}

		$databaseBefore = $this->db;
		unset($this->db[$key]);
		if (!$this->save()) {
			$this->db = $databaseBefore;
			$restoreStaging();
			$this->recoverPersistedState();
			return false;
		}

		if (!brendyRemovePageUploadAlias($key, $databaseBefore)) {
			Log::set(__METHOD__ . LOG_SEP . 'Unable to remove page upload alias: ' . $key, LOG_TYPE_WARN);
		}
		if (defined('PATH_REVISIONS')) {
			$revisionPath = PATH_REVISIONS . strtolower($uuid);
			if (is_dir($revisionPath) && !is_link($revisionPath)) {
				if (!Filesystem::deleteRecursive($revisionPath)) {
					Log::set(__METHOD__ . LOG_SEP . 'Unable to remove page revision history: ' . $key, LOG_TYPE_ERROR);
				}
			} elseif (file_exists($revisionPath) || is_link($revisionPath)) {
				Log::set(__METHOD__ . LOG_SEP . 'Unsafe page revision path was not removed: ' . $key, LOG_TYPE_ERROR);
			}
		}
		if (!Filesystem::deleteRecursive($staging)) {
			Log::set(__METHOD__ . LOG_SEP . 'Unable to remove staged deleted page: ' . $staging, LOG_TYPE_ERROR);
		}
		return true;
	}

	// Delete all pages from a user
	public function deletePagesByUser($args)
	{
		if (!is_array($args) || !isset($args['username']) || !is_string($args['username'])) return false;
		$username = $args['username'];
		$keys = array();
		foreach ($this->db as $key => $fields) {
			if (is_string($key) && is_array($fields) && isset($fields['username']) && $fields['username'] === $username) {
				$keys[] = $key;
			}
		}
		if (empty($keys)) return true;

		$deleteSet = array_fill_keys($keys, true);
		// Do not delete a parent while retaining one of its descendants.
		foreach ($keys as $key) {
			$prefix = $key . '/';
			foreach ($this->db as $candidateKey => $candidateFields) {
				if (is_string($candidateKey) && strpos($candidateKey, $prefix) === 0 && !isset($deleteSet[$candidateKey])) {
					Log::set(__METHOD__ . LOG_SEP . 'Cannot delete user pages while a descendant belongs to another user: ' . $candidateKey, LOG_TYPE_ERROR);
					return false;
				}
			}
		}

		usort($keys, function ($a, $b) {
			return substr_count($b, '/') <=> substr_count($a, '/');
		});

		$stagingRoot = PATH_TMP . 'user-pages-delete-' . bin2hex(random_bytes(8)) . DS;
		if (!Filesystem::mkdir($stagingRoot, true)) return false;
		$staged = array();
		$databaseBefore = $this->db;

		$rollback = function () use (&$staged, $stagingRoot) {
			$success = true;
			foreach (array_reverse($staged) as $item) {
				if ($item['uploadsMoved'] && Filesystem::directoryExists($item['stagedUploads'])) {
					if (!Filesystem::mv($item['stagedUploads'], $item['uploadsPath'])) $success = false;
				}
				if (Filesystem::directoryExists($item['stagedPage'])) {
					if (!Filesystem::mv($item['stagedPage'], $item['pagePath'])) $success = false;
				}
			}
			// Do not delete a staging tree that still contains content which could not
			// be restored. Operators can recover that data instead of losing it.
			if ($success && Filesystem::directoryExists($stagingRoot) && !Filesystem::deleteRecursive($stagingRoot)) $success = false;
			if (!$success) Log::set(__METHOD__ . LOG_SEP . 'Incomplete user-page rollback; staged data preserved at ' . $stagingRoot, LOG_TYPE_ERROR);
			return $success;
		};

		foreach ($keys as $index => $key) {
			if (!isValidPageKey($key) || !$this->exists($key)) {
				$rollback();
				return false;
			}
			$uuid = $this->getUUID($key);
			if (!is_string($uuid) || preg_match('/^(?:autosave-)?[a-f0-9]{32}$/iD', $uuid) !== 1) {
				$rollback();
				return false;
			}
			$pagePath = PATH_PAGES . $key;
			$uploadsPath = PATH_UPLOADS_PAGES . $uuid;
			if (!is_dir($pagePath) || is_link($pagePath) || is_link($uploadsPath) ||
				(file_exists($uploadsPath) && !is_dir($uploadsPath))) {
				$rollback();
				return false;
			}

			$itemRoot = $stagingRoot . 'item-' . str_pad((string)$index, 6, '0', STR_PAD_LEFT) . DS;
			if (!Filesystem::mkdir($itemRoot, true)) {
				$rollback();
				return false;
			}
			$stagedPage = $itemRoot . 'page';
			$stagedUploads = $itemRoot . 'uploads';
			if (!Filesystem::mv($pagePath, $stagedPage)) {
				$rollback();
				return false;
			}
			// Register the page in the rollback journal immediately after its move.
			// If staging the uploads then fails, rollback must still know where the
			// already-moved page is; otherwise cleanup could delete the only copy.
			$staged[] = array(
				'key' => $key,
				'uuid' => strtolower($uuid),
				'pagePath' => $pagePath,
				'uploadsPath' => $uploadsPath,
				'stagedPage' => $stagedPage,
				'stagedUploads' => $stagedUploads,
				'uploadsMoved' => false
			);
			$stagedIndex = count($staged) - 1;
			if (is_dir($uploadsPath) && !is_link($uploadsPath)) {
				if (!Filesystem::mv($uploadsPath, $stagedUploads)) {
					$rollback();
					return false;
				}
				$staged[$stagedIndex]['uploadsMoved'] = true;
			}
		}

		foreach ($keys as $key) unset($this->db[$key]);
		if (!$this->save()) {
			$this->db = $databaseBefore;
			$rollback();
			$this->recoverPersistedState();
			return false;
		}

		foreach ($keys as $key) {
			$separator = strrpos($key, '/');
			$parentKey = $separator === false ? '' : substr($key, 0, $separator);
			// If the parent is deleted too, the nested alias already moved inside the
			// parent's staged UUID directory and will disappear with that staging tree.
			if ($parentKey !== '' && isset($deleteSet[$parentKey])) continue;
			if (!brendyRemovePageUploadAlias($key, $databaseBefore)) {
				Log::set(__METHOD__ . LOG_SEP . 'Unable to remove user page upload alias: ' . $key, LOG_TYPE_WARN);
			}
		}
		if (defined('PATH_REVISIONS')) {
			foreach ($staged as $item) {
				if (!isset($item['uuid']) || !is_string($item['uuid'])) continue;
				$revisionPath = PATH_REVISIONS . $item['uuid'];
				if (is_dir($revisionPath) && !is_link($revisionPath)) {
					if (!Filesystem::deleteRecursive($revisionPath)) {
						Log::set(__METHOD__ . LOG_SEP . 'Unable to remove page revision history: ' . $item['key'], LOG_TYPE_ERROR);
					}
				} elseif (file_exists($revisionPath) || is_link($revisionPath)) {
					Log::set(__METHOD__ . LOG_SEP . 'Unsafe page revision path was not removed: ' . $item['key'], LOG_TYPE_ERROR);
				}
			}
		}
		if (Filesystem::directoryExists($stagingRoot) && !Filesystem::deleteRecursive($stagingRoot)) {
			Log::set(__METHOD__ . LOG_SEP . 'Unable to remove committed user-page staging directory: ' . $stagingRoot, LOG_TYPE_ERROR);
		}
		return true;
	}

	// Link all pages to a new user
	public function transferPages($args)
	{
		if (!is_array($args) || !isset($args['oldUsername']) || !is_string($args['oldUsername']) ||
			(isset($args['newUsername']) && !is_string($args['newUsername']))) {
			return false;
		}
		$oldUsername = $args['oldUsername'];
		$newUsername = isset($args['newUsername']) ? $args['newUsername'] : 'admin';

		$before = $this->db;
		foreach ($this->db as $key => $fields) {
			if (is_array($fields) && isset($fields['username']) && $fields['username'] === $oldUsername) {
				$this->db[$key]['username'] = $newUsername;
			}
		}

		if (!$this->save()) {
			$this->db = $before;
			return false;
		}
		return true;
	}

	// Set field = value
	public function setField($key, $field, $value)
	{
		if (!is_string($key) || !is_string($field) || !$this->exists($key) ||
			!array_key_exists($field, $this->dbFields)) return false;
		$default = $this->dbFields[$field];
		$valid = false;
		if ($field === 'custom') {
			$value = $this->normalizeCustomValues($value, array());
			if ($value === false) return false;
		} elseif ($field === 'tags') {
			if (is_string($value)) {
				$value = $this->generateTags($value);
				if ($value === false) return false;
			} else {
				$value = $this->normalizeRowField($field, $value, $default, false, $valid);
				if (!$valid) return false;
			}
		} else {
			$value = $this->normalizeRowField($field, $value, $default, true, $valid);
			if (!$valid) return false;
		}
		if ($field === 'type' && !in_array($value, array('published', 'static', 'draft', 'sticky', 'scheduled', 'autosave'), true)) {
			return false;
		}
		$before = array_key_exists($field, $this->db[$key]) ? $this->db[$key][$field] : null;
		$this->db[$key][$field] = $value;
		if (!$this->save()) {
			$this->db[$key][$field] = $before;
			return false;
		}
		return true;
	}

	// Clear local cover-image references before the underlying media file is removed.
	// When a UUID is supplied, only that page can be changed; shared-media mode
	// clears every page that references the same local filename in one database write.
	public function clearCoverImageReferences($filename, $uuid = null)
	{
		if (!is_string($filename) || $filename === '' || strlen($filename) > 255 ||
			basename($filename) !== $filename || strpos($filename, "\0") !== false) {
			return false;
		}
		if ($uuid !== null && (!is_string($uuid) || preg_match('/^[a-f0-9]{32}$/iD', $uuid) !== 1)) {
			return false;
		}

		$before = $this->db;
		$changed = 0;
		foreach ($this->db as $key => $row) {
			if (!is_string($key) || !is_array($row)) continue;
			if ($uuid !== null && (!isset($row['uuid']) || !is_string($row['uuid']) || !hash_equals($row['uuid'], $uuid))) continue;
			if (!isset($row['coverImage']) || !is_string($row['coverImage']) || $row['coverImage'] !== $filename) continue;
			$this->db[$key]['coverImage'] = '';
			$changed++;
		}
		if ($changed === 0) return 0;
		if (!$this->save()) {
			$this->db = $before;
			return false;
		}
		return $changed;
	}

	// Atomically change the type of a page and every descendant. Page creation
	// already inherits the parent type; keeping that invariant on later type
	// changes prevents mixed public/draft trees and hidden static descendants.
	public function setTypeForSubtree($key, $type)
	{
		$allowed = array('published', 'static', 'draft', 'sticky');
		if (!is_string($key) || !is_string($type) || !$this->exists($key) || !in_array($type, $allowed, true)) return false;
		$targets = array_merge(array($key), $this->getDescendants($key));
		$before = $this->db;
		foreach ($targets as $target) {
			if (!isset($this->db[$target]) || !is_array($this->db[$target])) {
				$this->db = $before;
				return false;
			}
			$this->db[$target]['type'] = $type;
		}
		if (!$this->save()) {
			$this->db = $before;
			return false;
		}
		return count($targets);
	}

	// Generate a valid Key/Slug
	public function generateKey($text, $parent = false, $returnSlug = false, $oldKey = '')
	{
		global $L;

		if (!is_string($text) || strlen($text) > 1000 ||
			(!is_string($parent) && $parent !== false) ||
			(is_string($parent) && strlen($parent) > 200) ||
			!is_string($oldKey) || strlen($oldKey) > 200) return false;

		$slug = Text::cleanUrl(Text::isEmpty($text) ? $L->g('empty') : $text);
		if ($slug === '') $slug = Text::cleanUrl($L->g('empty'));
		$parentKey = Text::isEmpty($parent) ? '' : $parent;
		if ($parentKey !== '' && !$this->exists($parentKey)) return false;
		$available = 180 - ($parentKey === '' ? 0 : strlen($parentKey) + 1);
		if ($available < 1) return false;
		$slug = mb_strcut($slug, 0, $available, CHARSET);
		if ($slug === '') return false;
		$newKey = $parentKey === '' ? $slug : $parentKey . '/' . $slug;

		if ($newKey !== $oldKey) {
			// Verify if the key is already been used
			if (isset($this->db[$newKey])) {
				$baseKey = $newKey;
				$found = false;
				for ($i = 0; $i < 100000; $i++) {
					$candidate = $baseKey . '-' . $i;
					if (!isset($this->db[$candidate])) {
						$newKey = $candidate;
						$found = true;
						break;
					}
				}
				if (!$found) return false;
			}
		}
		if (strlen($newKey) > 200) return false;

		if ($returnSlug) {
			$explode = explode('/', $newKey);
			return end($explode);
		}

		return $newKey;
	}

	// Returns an Array, array('tagSlug'=>'tagName')
	// (string) $tags, tag list separated by comma.
	public function generateTags($tags)
	{
		$tmp = array();
		if (!is_string($tags) || strlen($tags) > 100000) return false;
		$tags = trim($tags);
		if ($tags === '') {
			return $tmp;
		}

		$tags = explode(',', $tags, 1001);
		if (count($tags) > 1000) return false;
		foreach ($tags as $tag) {
			$tag = trim(Sanitize::removeTags($tag));
			if ($tag === '') {
				continue;
			}
			if (strlen($tag) > 500) return false;
			$tagKey = Text::cleanUrl($tag);
			if ($tagKey === '') {
				continue;
			}
			$tmp[$tagKey] = htmlspecialchars($tag, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, CHARSET);
		}
		return $tmp;
	}

	// Change all pages with the old category key to the new category key
	public function changeCategory($oldCategoryKey, $newCategoryKey)
	{
		if (!is_string($oldCategoryKey) || !is_string($newCategoryKey) || strlen($oldCategoryKey) > 200 ||
			strlen($newCategoryKey) > 200) return false;
		$before = $this->db;
		foreach ($this->db as $key => $value) {
			if (is_array($value) && isset($value['category']) && $value['category'] === $oldCategoryKey) {
				$this->db[$key]['category'] = $newCategoryKey;
			}
		}
		if (!$this->save()) {
			$this->db = $before;
			return false;
		}
		return true;
	}

	// Insert custom fields to all the pages in the database
	// The structure for the custom fields need to be a valid JSON format
	// The custom fields are incremental, this means the custom fields are never deleted
	// The pages only store the value of the custom field, the structure of the custom fields are in the database site.php
	public function setCustomFields($fields)
	{
		if (!is_string($fields)) {
			return false;
		}
		$customFields = json_decode($fields, true, 64);
		if (json_last_error() !== JSON_ERROR_NONE || !is_array($customFields) || count($customFields) > 100) {
			return false;
		}
		foreach ($customFields as $customField => $customValues) {
			if (!is_string($customField) || preg_match('/^[A-Za-z][A-Za-z0-9_-]{0,63}$/D', $customField) !== 1 ||
				!is_array($customValues) || !isset($customValues['type']) ||
				!in_array($customValues['type'], array('string', 'bool'), true)) return false;
		}
		$before = $this->db;
		foreach ($this->db as $pageKey => $pageFields) {
			if (!is_string($pageKey) || !is_array($pageFields)) {
				$this->db = $before;
				return false;
			}
			if (!isset($pageFields['custom']) || !is_array($pageFields['custom'])) {
				$this->db[$pageKey]['custom'] = array();
				$pageFields['custom'] = array();
			}
			foreach ($customFields as $customField => $customValues) {
				if (!isset($pageFields['custom'][$customField])) {
					$defaultValue = '';
					if (isset($customValues['default'])) {
						$defaultValue = $customValues['default'];
					}
					if ($customValues['type'] === 'bool') {
						$defaultValue = brendyBooleanValue($defaultValue, null);
						if ($defaultValue === null) {
							$this->db = $before;
							return false;
						}
					} else {
						if (!is_scalar($defaultValue) || strlen((string)$defaultValue) > 10000) {
							$this->db = $before;
							return false;
						}
						$defaultValue = Sanitize::html((string)$defaultValue);
					}
					$this->db[$pageKey]['custom'][$customField]['value'] = $defaultValue;
				}
			}
		}

		if (!$this->save()) {
			$this->db = $before;
			return false;
		}
		return true;
	}
}
