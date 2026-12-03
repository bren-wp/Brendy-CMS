<?php defined('BRENDY') or die('Brendy CMS.');

trait BrendyPagesScheduler
{
	private function scheduledPageIsPublishable($pageKey, $fields, $currentDate)
	{
		if (!is_string($pageKey) || !is_array($fields) || !is_string($currentDate) ||
			!isset($fields['type'], $fields['date']) || !is_string($fields['type']) || !is_string($fields['date']) ||
			$fields['type'] !== 'scheduled' || !Valid::date($fields['date'], DB_DATE_FORMAT) || $fields['date'] > $currentDate) {
			return false;
		}

		// A scheduled child must never become public before a non-public parent.
		// Scheduled ancestors that are due in this same pass are considered eligible,
		// so a complete due chain can publish atomically regardless of database order.
		$ancestor = $pageKey;
		for ($depth = 0; $depth < 200; $depth++) {
			$separator = strrpos($ancestor, '/');
			if ($separator === false) return true;
			$ancestor = substr($ancestor, 0, $separator);
			if ($ancestor === '' || !$this->exists($ancestor)) return false;
			$ancestorRow = $this->db[$ancestor];
			$ancestorType = isset($ancestorRow['type']) && is_string($ancestorRow['type']) ? $ancestorRow['type'] : '';
			if (in_array($ancestorType, array('published', 'sticky', 'static'), true)) continue;
			if ($ancestorType === 'scheduled' && isset($ancestorRow['date']) && is_string($ancestorRow['date']) &&
				Valid::date($ancestorRow['date'], DB_DATE_FORMAT) && $ancestorRow['date'] <= $currentDate) continue;
			return false;
		}

		// Page keys are bounded well below this depth in normal operation. If a
		// malformed/cyclic structure ever exceeds the guard, fail closed.
		return false;
	}

	// Cheap read-only preflight used by the frontend scheduler. It prevents every
	// request from taking the global content-mutation lock when nothing is due.
	public function hasPublishableScheduledPages()
	{
		$currentDate = Date::current(DB_DATE_FORMAT);
		foreach ($this->db as $pageKey => $fields) {
			if ($this->scheduledPageIsPublishable($pageKey, $fields, $currentDate)) return true;
		}
		return false;
	}

	// Read-only diagnostics helper. A small grace period avoids warning while a
	// scheduled page is merely waiting for the next normal frontend request.
	public function overduePublishableScheduledCount($graceSeconds = 300)
	{
		$grace = filter_var($graceSeconds, FILTER_VALIDATE_INT);
		if ($grace === false) $grace = 300;
		$grace = max(0, min(86400, (int)$grace));
		$currentDate = Date::current(DB_DATE_FORMAT);
		$threshold = date(DB_DATE_FORMAT, time() - $grace);
		$count = 0;
		foreach ($this->db as $pageKey => $fields) {
			if (!is_array($fields) || !isset($fields['date']) || !is_string($fields['date']) ||
				!Valid::date($fields['date'], DB_DATE_FORMAT) || $fields['date'] > $threshold) continue;
			if ($this->scheduledPageIsPublishable($pageKey, $fields, $currentDate)) $count++;
		}
		return $count;
	}

	// Returns TRUE if there are new pages published, FALSE otherwise
	public function scheduler()
	{
		$currentDate = Date::current(DB_DATE_FORMAT);
		$saveDatabase = false;
		$databaseBefore = $this->db;

		// Scan every row. A newer published page can sort before an older scheduled
		// page that has just become due; stopping at the first published row would
		// leave that scheduled page stuck forever.
		foreach ($this->db as $pageKey => $fields) {
			if (!$this->scheduledPageIsPublishable($pageKey, $fields, $currentDate)) continue;
			$this->db[$pageKey]['type'] = 'published';
			$saveDatabase = true;
		}

		if ($saveDatabase) {
			if ($this->save() === false) {
				$this->db = $databaseBefore;
				Log::set(__METHOD__ . LOG_SEP . 'Error occurred when trying to save the database file.');
				return false;
			}

			Log::set(__METHOD__ . LOG_SEP . 'New pages published from the scheduler.');
			return true;
		}

		return false;
	}

}
