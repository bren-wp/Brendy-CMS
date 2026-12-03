<?php defined('BRENDY') or die('Brendy CMS.');

trait BrendyPagesQueries
{
	// Returns a database with all pages
	// $onlyKeys = true; Returns only the pages keys
	// $onlyKeys = false; Returns part of the database, I do not recommend use this
	public function getDB($onlyKeys = true)
	{
		$tmp = $this->db;
		if ($onlyKeys) {
			return array_keys($tmp);
		}
		return $tmp;
	}

	// Returns a database with published pages
	// $onlyKeys = true; Returns only the pages keys
	// $onlyKeys = false; Returns part of the database, I do not recommend use this
	public function getPublishedDB($onlyKeys = true)
	{
		$tmp = $this->db;
		foreach ($tmp as $key => $fields) {
			if (!$this->hasType($fields, 'published')) {
				unset($tmp[$key]);
			}
		}
		if ($onlyKeys) {
			return array_keys($tmp);
		}
		return $tmp;
	}

	// Returns an array with a list of keys/database of static pages
	// By default the static pages are sort by position
	public function getStaticDB($onlyKeys = true)
	{
		$tmp = $this->db;
		foreach ($tmp as $key => $fields) {
			if (!$this->hasType($fields, 'static')) {
				unset($tmp[$key]);
			}
		}
		uasort($tmp, array($this, 'sortByPositionLowToHigh'));
		if ($onlyKeys) {
			return array_keys($tmp);
		}
		return $tmp;
	}

	// Returns an array with a list of keys/database of draft pages
	public function getDraftDB($onlyKeys = true)
	{
		$tmp = $this->db;
		foreach ($tmp as $key => $fields) {
			if (!$this->hasType($fields, 'draft')) {
				unset($tmp[$key]);
			}
		}
		if ($onlyKeys) {
			return array_keys($tmp);
		}
		return $tmp;
	}

	// Returns an array with a list of keys/database of autosave pages
	public function getAutosaveDB($onlyKeys = true)
	{
		$tmp = $this->db;
		foreach ($tmp as $key => $fields) {
			if (!$this->hasType($fields, 'autosave')) {
				unset($tmp[$key]);
			}
		}
		if ($onlyKeys) {
			return array_keys($tmp);
		}
		return $tmp;
	}

	// Returns an array with a list of keys/database of scheduled pages
	public function getScheduledDB($onlyKeys = true)
	{
		$tmp = $this->db;
		foreach ($tmp as $key => $fields) {
			if (!$this->hasType($fields, 'scheduled')) {
				unset($tmp[$key]);
			}
		}
		if ($onlyKeys) {
			return array_keys($tmp);
		}
		return $tmp;
	}

	// Returns an array with a list of keys of sticky pages
	public function getStickyDB($onlyKeys = true)
	{
		$tmp = $this->db;
		foreach ($tmp as $key => $fields) {
			if (!$this->hasType($fields, 'sticky')) {
				unset($tmp[$key]);
			}
		}
		if ($onlyKeys) {
			return array_keys($tmp);
		}
		return $tmp;
	}

	// Returns the next number of the bigger position
	public function nextPositionNumber()
	{
		$tmp = 0;
		foreach ($this->db as $key => $fields) {
			if (is_array($fields) && isset($fields['position']) && is_int($fields['position']) && $fields['position'] > $tmp) {
				$tmp = $fields['position'];
			}
		}
		return min(1000000000, $tmp + 1);
	}

	// Returns the next page key of the current page key
	public function nextPageKey($currentKey)
	{
		if (!$this->exists($currentKey) || !$this->hasType($this->db[$currentKey], 'published') || !$this->isPubliclyAccessible($currentKey)) return false;
		$keys = array_keys($this->db);
		$currentPosition = array_search($currentKey, $keys, true);
		if ($currentPosition === false) return false;
		// Draft/static/scheduled rows may sit between two published posts in the
		// globally sorted database. Skip them instead of incorrectly reporting that
		// there is no next public post.
		for ($position = $currentPosition - 1; $position >= 0; $position--) {
			$nextKey = $keys[$position];
			if (isset($this->db[$nextKey]) && $this->hasType($this->db[$nextKey], 'published') && $this->isPubliclyAccessible($nextKey)) return $nextKey;
		}
		return false;
	}

	// Returns the previous page key of the current page key
	public function previousPageKey($currentKey)
	{
		if (!$this->exists($currentKey) || !$this->hasType($this->db[$currentKey], 'published') || !$this->isPubliclyAccessible($currentKey)) return false;
		$keys = array_keys($this->db);
		$currentPosition = array_search($currentKey, $keys, true);
		if ($currentPosition === false) return false;
		$count = count($keys);
		for ($position = $currentPosition + 1; $position < $count; $position++) {
			$previousKey = $keys[$position];
			if (isset($this->db[$previousKey]) && $this->hasType($this->db[$previousKey], 'published') && $this->isPubliclyAccessible($previousKey)) return $previousKey;
		}
		return false;
	}

	// Returns an array with a list of page keys, FALSE if out of range.
	// Filtering is completed before pagination so counts and page slices always
	// describe the same result set (including the optional untagged filter).
	public function getList($pageNumber, $numberOfItems, $published = true, $static = false, $sticky = false, $draft = false, $scheduled = false, $untagged = false, $username = null)
	{
		$pageNumber = filter_var($pageNumber, FILTER_VALIDATE_INT);
		$numberOfItems = filter_var($numberOfItems, FILTER_VALIDATE_INT);
		if ($pageNumber === false || $pageNumber < 1 || $pageNumber > 1000000000 || $numberOfItems === false ||
			($numberOfItems !== -1 && ($numberOfItems < 1 || $numberOfItems > 1000000))) return false;
		$filters = $this->normalizeListFilters($published, $static, $sticky, $draft, $scheduled, $untagged);
		if ($filters === false) return false;

		$list = $this->keysMatchingFilters($filters);
		$list = $this->filterKeysByUsername($list, $username);
		if ($list === false) return false;
		if ($numberOfItems === -1) return $list;

		$init = $numberOfItems * ($pageNumber - 1);
		if ($init >= count($list)) return $pageNumber === 1 ? array() : false;
		return array_slice($list, $init, $numberOfItems, true);
	}

	// Public list/count variants filter hierarchy visibility before pagination.
	// This keeps page sizes and paginator totals consistent when a legacy or
	// scheduled child is non-public because one of its ancestors is hidden.
	public function getPublicList($pageNumber, $numberOfItems, $published = true, $static = false, $sticky = false, $untagged = false)
	{
		$pageNumber = filter_var($pageNumber, FILTER_VALIDATE_INT);
		$numberOfItems = filter_var($numberOfItems, FILTER_VALIDATE_INT);
		if ($pageNumber === false || $pageNumber < 1 || $pageNumber > 1000000000 || $numberOfItems === false ||
			($numberOfItems !== -1 && ($numberOfItems < 1 || $numberOfItems > 1000000))) return false;
		$filters = $this->normalizeListFilters($published, $static, $sticky, false, false, $untagged);
		if ($filters === false) return false;
		$list = array();
		foreach ($this->keysMatchingFilters($filters) as $key) {
			if ($this->isPubliclyAccessible($key)) $list[] = $key;
		}
		if ($numberOfItems === -1) return $list;
		$init = $numberOfItems * ($pageNumber - 1);
		if ($init >= count($list)) return $pageNumber === 1 ? array() : false;
		return array_slice($list, $init, $numberOfItems, true);
	}

	public function countPublic($published = true, $static = false, $sticky = false, $untagged = false)
	{
		$list = $this->getPublicList(1, -1, $published, $static, $sticky, $untagged);
		return is_array($list) ? count($list) : 0;
	}

	// Returns the amount of pages.
	public function count($onlyPublished = true)
	{
		if ($onlyPublished) {
			$db = $this->getPublishedDB(false);
			return count($db);
		}
		return count($this->db);
	}

	// Returns the count matching the same filters used by getList().
	public function countByType($published = true, $static = false, $sticky = false, $draft = false, $scheduled = false, $untagged = false, $username = null)
	{
		$filters = $this->normalizeListFilters($published, $static, $sticky, $draft, $scheduled, $untagged);
		if ($filters === false) return 0;
		$list = $this->filterKeysByUsername($this->keysMatchingFilters($filters), $username);
		return is_array($list) ? count($list) : 0;
	}

	private function filterKeysByUsername($list, $username)
	{
		if (!is_array($list)) return false;
		if ($username === null) return $list;
		if (!is_string($username) || $username === '' || strlen($username) > 255) return false;

		$result = array();
		foreach ($list as $key) {
			if (!is_string($key) || !isset($this->db[$key]) || !is_array($this->db[$key])) continue;
			if (isset($this->db[$key]['username']) && is_string($this->db[$key]['username']) && $this->db[$key]['username'] === $username) {
				$result[] = $key;
			}
		}
		return $result;
	}

	private function normalizeListFilters($published, $static, $sticky, $draft, $scheduled, $untagged)
	{
		$input = array(
			'published' => $published, 'static' => $static, 'sticky' => $sticky,
			'draft' => $draft, 'scheduled' => $scheduled, 'untagged' => $untagged
		);
		$result = array();
		foreach ($input as $key => $value) {
			$normalized = brendyBooleanValue($value, null);
			if ($normalized === null) return false;
			$result[$key] = $normalized;
		}
		return $result;
	}

	private function keysMatchingFilters($filters)
	{
		$untagged = $filters['untagged'];
		$list = array();
		$allowedTypes = array('published', 'static', 'sticky', 'draft', 'scheduled');
		foreach ($this->db as $key => $fields) {
			if (!is_string($key) || !is_array($fields) || !isset($fields['type']) || !is_string($fields['type'])) continue;
			if (!in_array($fields['type'], $allowedTypes, true) || !$filters[$fields['type']]) continue;
			if ($untagged) {
				$tags = isset($fields['tags']) && is_array($fields['tags']) ? $fields['tags'] : array();
				if (!empty($tags)) continue;
			}
			$list[] = $key;
		}
		return $list;
	}

	// Returns an array with all parents pages key. A parent page is not a child
	public function getParents()
	{
		$db = $this->getPublishedDB();
		foreach ($db as $key => $pageKey) {
			// if the key has slash then is a child
			if (Text::stringContains($pageKey, '/')) {
				unset($db[$key]);
			}
		}
		return $db;
	}

	// A public row is not enough by itself: every ancestor in its hierarchy must
	// also be public. This prevents a published child from leaking through a
	// draft/scheduled/autosave (or missing/corrupt) parent after legacy imports,
	// scheduler transitions or partial external edits.
	public function isPubliclyAccessible($key)
	{
		if (!is_string($key) || $key === '') return false;
		$publicTypes = array('published', 'sticky', 'static');
		$current = $key;
		for ($depth = 0; $depth < 200; $depth++) {
			if (!$this->exists($current)) return false;
			$row = $this->db[$current];
			if (!isset($row['type']) || !is_string($row['type']) || !in_array($row['type'], $publicTypes, true)) return false;
			$separator = strrpos($current, '/');
			if ($separator === false) return true;
			$current = substr($current, 0, $separator);
			if ($current === '') return false;
		}
		return false;
	}

	// Preserve the historical public API: getChildren() returns every descendant
	// below a page, not only the next hierarchy level. Core code that needs a
	// structural tree uses getDirectChildren() explicitly.
	public function getChildren($parentKey)
	{
		return $this->getDescendants($parentKey);
	}

	// Return only the immediate next hierarchy level.
	public function getDirectChildren($parentKey)
	{
		if (!is_string($parentKey) || $parentKey === '') return array();
		$prefix = $parentKey . '/';
		$list = array();
		foreach ($this->db as $key => $fields) {
			if (!is_string($key) || !Text::startsWith($key, $prefix)) continue;
			$relative = substr($key, strlen($prefix));
			if ($relative !== '' && strpos($relative, '/') === false) $list[] = $key;
		}
		return $list;
	}

	// Return only immediate children whose content type is explicitly allowed.
	// Public renderers use this so drafts, scheduled pages and autosaves cannot
	// leak through a published navigation tree.
	public function getDirectChildrenByTypes($parentKey, $types)
	{
		if (!is_string($parentKey) || $parentKey === '' || !is_array($types) || empty($types)) return array();
		$allowedTypes = array('published', 'static', 'sticky', 'draft', 'scheduled', 'autosave');
		$types = array_values(array_unique(array_filter($types, function ($type) use ($allowedTypes) {
			return is_string($type) && in_array($type, $allowedTypes, true);
		})));
		if (empty($types)) return array();
		$prefix = $parentKey . '/';
		$list = array();
		foreach ($this->db as $key => $fields) {
			if (!is_string($key) || !is_array($fields) || !isset($fields['type']) || !is_string($fields['type']) ||
				!in_array($fields['type'], $types, true) || !Text::startsWith($key, $prefix)) continue;
			$relative = substr($key, strlen($prefix));
			if ($relative !== '' && strpos($relative, '/') === false) $list[] = $key;
		}
		return $list;
	}

	// Return every descendant at any depth. Destructive operations use this
	// method when they need to know whether a complete subtree exists.
	public function getDescendants($parentKey)
	{
		if (!is_string($parentKey) || $parentKey === '') return array();
		$prefix = $parentKey . '/';
		$list = array();
		foreach ($this->db as $key => $fields) {
			if (is_string($key) && Text::startsWith($key, $prefix)) $list[] = $key;
		}
		return $list;
	}

	public function sortBy()
	{
		if (ORDER_BY === 'date') {
			return $this->sortByDate(true);
		}
		return $this->sortByPosition(false);
	}

	// Sort pages by position
	public function sortByPosition($HighToLow = false)
	{
		if ($HighToLow) {
			uasort($this->db, array($this, 'sortByPositionHighToLow'));
		} else {
			uasort($this->db, array($this, 'sortByPositionLowToHigh'));
		}
		return true;
	}

	private function sortByPositionLowToHigh($a, $b)
	{
		$positionA = is_array($a) && isset($a['position']) && is_int($a['position']) ? $a['position'] : 0;
		$positionB = is_array($b) && isset($b['position']) && is_int($b['position']) ? $b['position'] : 0;
		if ($positionA < $positionB) {
			return -1;
		} elseif ($positionA > $positionB) {
			return 1;
		} else {
			return 0;
		}
	}

	private function sortByPositionHighToLow($a, $b)
	{
		$positionA = is_array($a) && isset($a['position']) && is_int($a['position']) ? $a['position'] : 0;
		$positionB = is_array($b) && isset($b['position']) && is_int($b['position']) ? $b['position'] : 0;
		if ($positionA > $positionB) {
			return -1;
		} elseif ($positionA < $positionB) {
			return 1;
		} else {
			return 0;
		}
	}

	// Sort pages by date
	public function sortByDate($HighToLow = true)
	{
		if ($HighToLow) {
			uasort($this->db, array($this, 'sortByDateHighToLow'));
		} else {
			uasort($this->db, array($this, 'sortByDateLowToHigh'));
		}
		return true;
	}

	private function sortByDateLowToHigh($a, $b)
	{
		$dateA = is_array($a) && isset($a['date']) && is_string($a['date']) ? $a['date'] : '';
		$dateB = is_array($b) && isset($b['date']) && is_string($b['date']) ? $b['date'] : '';
		return $dateA <=> $dateB;
	}
	private function sortByDateHighToLow($a, $b)
	{
		$dateA = is_array($a) && isset($a['date']) && is_string($a['date']) ? $a['date'] : '';
		$dateB = is_array($b) && isset($b['date']) && is_string($b['date']) ? $b['date'] : '';
		return $dateB <=> $dateA;
	}

	private function hasType($fields, $type)
	{
		return is_array($fields) && isset($fields['type']) && is_string($fields['type']) && $fields['type'] === $type;
	}

}
