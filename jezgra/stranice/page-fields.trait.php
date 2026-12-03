<?php defined('BRENDY') or die('Brendy CMS.');

trait BrendyPagesFields
{
	private function normalizeRowField($field, $input, $default, $sanitize, &$valid)
	{
		$valid = false;
		if (is_string($default)) {
			if (!is_string($input)) return false;
			$limits = array(
				'title' => 500, 'description' => 5000, 'username' => 200,
				'date' => 32, 'dateModified' => 32, 'coverImage' => 2048,
				'category' => 200, 'md5file' => 64, 'contentHash' => 64, 'uuid' => 41, 'template' => 200,
				'type' => 20
			);
			$limit = isset($limits[$field]) ? $limits[$field] : 10000;
			if (strlen($input) > $limit) return false;
			if ($field === 'coverImage' && $input !== '') {
				$rawImage = Sanitize::htmlDecode($input);
				$urlParts = parse_url($rawImage);
				$isExternal = filter_var($rawImage, FILTER_VALIDATE_URL) && is_array($urlParts) &&
					isset($urlParts['scheme'], $urlParts['host']) &&
					in_array(strtolower($urlParts['scheme']), array('http', 'https'), true) &&
					!isset($urlParts['user']) && !isset($urlParts['pass']) && !preg_match('/[\x00-\x20\x7F]/', $rawImage);
				$extension = Text::lowercase(Filesystem::extension($rawImage));
				$isLocal = basename($rawImage) === $rawImage && strpos($rawImage, "\0") === false &&
					in_array($extension, $GLOBALS['ALLOWED_IMG_EXTENSION'], true);
				if (!$isExternal && !$isLocal) return false;
			}
			$valid = true;
			return $sanitize ? Sanitize::html($input) : $input;
		}
		if (is_int($default)) {
			$integer = is_scalar($input) ? filter_var($input, FILTER_VALIDATE_INT) : false;
			if ($integer === false || $integer < 0 || $integer > 1000000000) return false;
			$valid = true;
			return (int)$integer;
		}
		if (is_bool($default)) {
			if (is_bool($input)) {
				$valid = true;
				return $input;
			}
			if (is_string($input)) {
				$normalized = strtolower(trim($input));
				if (in_array($normalized, array('true', '1', 'on'), true)) {
					$valid = true;
					return true;
				}
				if (in_array($normalized, array('false', '0', 'off'), true)) {
					$valid = true;
					return false;
				}
			}
			return false;
		}
		if (is_array($default) && is_array($input) && !$sanitize && $field === 'tags' && count($input) <= 1000) {
			foreach ($input as $key => $value) {
				if (!is_string($key) || !is_string($value) || strlen($key) > 200 || strlen($value) > 500) {
					return false;
				}
			}
			$valid = true;
			return $input;
		}
		return false;
	}

	private function normalizeCustomValues($input, $existing = array())
	{
		global $site;
		$result = is_array($existing) ? $existing : array();
		$definitions = $site->customFields();
		if (!is_array($input) || !is_array($definitions)) {
			return $result;
		}

		foreach ($definitions as $field => $options) {
			if (!is_string($field) || preg_match('/^[A-Za-z][A-Za-z0-9_-]{0,63}$/D', $field) !== 1 ||
				!is_array($options) || !isset($options['type']) ||
				!in_array($options['type'], array('string', 'bool'), true)) {
				continue;
			}
			if (array_key_exists($field, $input)) {
				$value = $input[$field];
			} elseif (!isset($result[$field]) && array_key_exists('default', $options)) {
				$value = $options['default'];
			} else {
				continue;
			}
			if ($options['type'] === 'bool') {
				$value = brendyBooleanValue($value, null);
				if ($value === null) return false;
			} else {
				if (!is_scalar($value)) return false;
				$value = (string)$value;
				if (strlen($value) > 10000) return false;
				$value = Sanitize::html($value);
			}
			$result[$field] = array('value' => $value);
		}
		return $result;
	}

	private function writeContentFile($path, $content)
	{
		if (!is_string($path) || !is_string($content) || !is_dir(dirname($path)) ||
			is_link(dirname($path)) || is_link($path) || (file_exists($path) && !is_file($path))) {
			return false;
		}
		$permissions = file_exists($path) ? (fileperms($path) & 0777) : 0644;
		return Filesystem::atomicWrite($path, $content, $permissions);
	}

	private function rollbackPageEdit($oldKey, $newKey, $moved, $oldContent)
	{
		$currentContent = PATH_PAGES . $newKey . DS . FILENAME;
		if ($oldContent !== null && !$this->writeContentFile($currentContent, $oldContent)) {
			Log::set(__METHOD__ . LOG_SEP . 'Unable to restore page content during rollback.', LOG_TYPE_ERROR);
		}
		if ($moved && !Filesystem::mv(PATH_PAGES . $newKey, PATH_PAGES . $oldKey)) {
			Log::set(__METHOD__ . LOG_SEP . 'Unable to restore page directory during rollback.', LOG_TYPE_ERROR);
		}
	}

	function generateUUID()
	{
		return bin2hex(random_bytes(16));
	}

	// Returns the UUID of a page, by the page key
	function getUUID($key)
	{
		if ($this->exists($key) && isset($this->db[$key]['uuid']) && is_string($this->db[$key]['uuid']) &&
			preg_match('/^(?:autosave-)?[a-f0-9]{32}$/iD', $this->db[$key]['uuid']) === 1) {
			return $this->db[$key]['uuid'];
		}
		return false;
	}

	// Returns the page key by the uuid
	// if the UUID doesn't exist, returns FALSE
	function getByUUID($uuid)
	{
		if (!is_string($uuid) || preg_match('/^(?:autosave-)?[a-f0-9]{32}$/iD', $uuid) !== 1) return false;
		foreach ($this->db as $key => $value) {
			if (is_string($key) && is_array($value) && isset($value['uuid']) &&
				is_string($value['uuid']) && hash_equals($value['uuid'], $uuid)) {
				return $key;
			}
		}
		return false;
	}


	// Returns string without HTML tags and truncated
	private function generateSlug($text, $truncateLength = 60)
	{
		$tmpslug = Text::removeHTMLTags($text);
		$tmpslug = Text::removeLineBreaks($tmpslug);
		$tmpslug = Text::truncate($tmpslug, $truncateLength, '');
		return $tmpslug;
	}

}
