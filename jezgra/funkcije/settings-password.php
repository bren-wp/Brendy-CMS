<?php defined('BRENDY') or die('Brendy CMS.');
function editSettings($args, $actorUsername = null)
{
  global $site;
  $outermost = contentMutationLockDepth() === 0;
  if (!acquireContentMutationLock()) return false;
  try {
    if ($outermost) {
      refreshContentMutationState();
      $site = new Site();
    }
    return editSettingsUnlocked($args, $actorUsername);
  } finally {
    releaseContentMutationLock();
  }
}

function editSettingsUnlocked($args, $actorUsername = null)
{
  global $site;
  global $syslog;
  global $L;
  global $pages;
	global $users;
	if (!is_array($args)) {
		return false;
	}
	$resolvedUsername = $actorUsername !== null ? $actorUsername : Session::get('username');
	$actor = is_string($resolvedUsername) ? $users->getUserDB($resolvedUsername) : false;
	if (!is_array($actor) || !isset($actor['role']) || $actor['role'] !== 'admin') return false;
	$siteDatabaseBefore = $site->db;
	$pagesDatabaseBefore = $pages->db;
	$pagesChanged = false;
	if ($actorUsername !== null && (!is_string($actorUsername) || $actorUsername === '')) return false;
	foreach (array('language', 'timezone', 'url', 'emailFrom', 'contactEmail', 'homepage', 'pageNotFound',
		'uriPage', 'uriTag', 'uriCategory', 'uriBlog', 'customFields', 'accentColor',
		'colorScheme', 'contentWidth', 'typographyScale', 'cardStyle', 'animationLevel', 'seoSocialImage',
		'seoFacebookAppId', 'seoTwitterSite', 'seoTwitterCard', 'alternativaDateFormat', 'fokusDateFormat',
		'readingProgressPosition', 'readingProgressColor', 'robotsTxt', 'maintenanceMessage') as $stringField) {
		if (array_key_exists($stringField, $args) && !is_string($args[$stringField])) {
			return false;
		}
	}

  if (isset($args['language'])) {
    $language = (string)$args['language'];
    if (preg_match('/^[A-Za-z]{2,3}(?:_[A-Za-z0-9]{2,8})?$/D', $language) !== 1 ||
		!is_file(PATH_LANGUAGES . $language . '.json') || is_link(PATH_LANGUAGES . $language . '.json') ||
		!Sanitize::pathFile(PATH_LANGUAGES, $language . '.json')) {
      return false;
    }
  }

  if (isset($args['timezone']) && !in_array($args['timezone'], DateTimeZone::listIdentifiers(), true)) {
    return false;
  }

  if (isset($args['url']) && $args['url'] !== '') {
    $urlParts = parse_url($args['url']);
    if (strlen($args['url']) > 4096 || preg_match('/[\x00-\x1F\x7F]/', $args['url']) ||
		!filter_var($args['url'], FILTER_VALIDATE_URL) || !is_array($urlParts) ||
		!isset($urlParts['scheme'], $urlParts['host']) || !in_array(strtolower($urlParts['scheme']), array('http', 'https'), true) ||
		isset($urlParts['user']) || isset($urlParts['pass']) || isset($urlParts['query']) || isset($urlParts['fragment'])) {
      return false;
    }
  }

  if (isset($args['emailFrom']) && $args['emailFrom'] !== '' &&
      !filter_var($args['emailFrom'], FILTER_VALIDATE_EMAIL)) {
    return false;
  }

  if (isset($args['language'])) {
    if ($args['language'] !== $site->language()) {
      $tmp = new BrendyJsonDatabase(PATH_LANGUAGES . $args['language'] . '.json', false, 2097152);
      if (isset($tmp->db['language-data']['locale']) && is_string($tmp->db['language-data']['locale'])) {
        $args['locale'] = $tmp->db['language-data']['locale'];
      } else {
        $args['locale'] = $args['language'];
      }
    }
  }

  if (array_key_exists('homepage', $args)) {
	if ($args['homepage'] !== '' && !$pages->isPubliclyAccessible($args['homepage'])) return false;
	if ($args['homepage'] === '') {
		$args['homepage'] = '';
		if (!array_key_exists('uriBlog', $args)) $args['uriBlog'] = '';
	}
  }

  if (array_key_exists('pageNotFound', $args)) {
	if ($args['pageNotFound'] !== '' && !$pages->isPubliclyAccessible($args['pageNotFound'])) return false;
	if ($args['pageNotFound'] === '') $args['pageNotFound'] = '';
  }

  if (isset($args['uriPage'])) {
    $args['uriPage'] = Text::addSlashes($args['uriPage']);
  }

  if (isset($args['uriTag'])) {
    $args['uriTag'] = Text::addSlashes($args['uriTag']);
  }

  if (isset($args['uriCategory'])) {
    $args['uriCategory'] = Text::addSlashes($args['uriCategory']);
  }

  if (array_key_exists('uriBlog', $args)) {
	if ($args['uriBlog'] !== '') {
		$args['uriBlog'] = Text::addSlashes($args['uriBlog']);
	} elseif (isset($args['homepage']) && $args['homepage'] !== '') {
		$args['uriBlog'] = '/blog/';
	} else {
		$args['uriBlog'] = '';
	}
  }

  if (array_key_exists('extremeFriendly', $args)) {
    $extremeFriendly = brendyBooleanValue($args['extremeFriendly'], null);
    if ($extremeFriendly === null) return false;
    $args['extremeFriendly'] = $extremeFriendly;
  }

  if (isset($args['customFields'])) {
	if (strlen($args['customFields']) > 100000) {
		return false;
	}
	$customDefinitions = json_decode($args['customFields'], true, 64);
	if (json_last_error() !== JSON_ERROR_NONE || !is_array($customDefinitions) || count($customDefinitions) > 100) {
		return false;
	}
	$normalizedDefinitions = array();
	foreach ($customDefinitions as $field => $options) {
		if (!is_string($field) || preg_match('/^[A-Za-z][A-Za-z0-9_-]{0,63}$/D', $field) !== 1 ||
			!is_array($options) || !isset($options['type']) ||
			!in_array($options['type'], array('string', 'bool'), true)) {
			return false;
		}
		$normalized = array('type' => $options['type']);
		foreach (array('label', 'tip', 'placeholder') as $optionName) {
			if (isset($options[$optionName])) {
				if (!is_string($options[$optionName])) return false;
				$normalized[$optionName] = mb_substr(Sanitize::removeTags($options[$optionName]), 0, 1000);
			}
		}
		if (array_key_exists('default', $options)) {
			if ($options['type'] === 'bool') {
				$default = brendyBooleanValue($options['default'], null);
				if ($default === null) return false;
				$normalized['default'] = $default;
			} else {
				if (!is_scalar($options['default'])) return false;
				$normalized['default'] = mb_substr(Sanitize::removeTags((string)$options['default']), 0, 1000);
			}
		}
		if (isset($options['position']) && in_array($options['position'], array('top', 'bottom'), true)) {
			$normalized['position'] = $options['position'];
		}
		if (array_key_exists('checked', $options)) {
			$checked = brendyBooleanValue($options['checked'], null);
			if ($checked === null || $options['type'] !== 'bool') return false;
			$normalized['checked'] = $checked;
		}
		$normalizedDefinitions[$field] = $normalized;
	}
	$args['customFields'] = json_encode($normalizedDefinitions, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
	if (!is_string($args['customFields']) || !$pages->setCustomFields($args['customFields'])) {
		$pages->db = $pagesDatabaseBefore;
		return false;
	}
	$pagesChanged = true;
  }

  if ($site->set($args)) {
    // Check current order-by if changed it reorder the content
    if ($site->orderBy() !== ORDER_BY) {
      if ($site->orderBy() === 'date') {
        $pages->sortByDate();
      } else {
        $pages->sortByPosition();
      }
	  if (!$pages->save()) {
		$site->db = $siteDatabaseBefore;
		$pages->db = $pagesDatabaseBefore;
		$site->save();
		$pages->save();
		return false;
	  }
	  $pagesChanged = true;
    }

    // Add syslog
    $syslog->add(array(
      'dictionaryKey' => 'settings-changes',
      'notes' => '',
      'username' => $actorUsername
    ));

    // Notify installed plugins only after the settings transaction has fully
    // committed. Generated artifacts can invalidate themselves here and rebuild
    // on the next request, when URL/locale bootstrap constants reflect new values.
    Theme::plugins('afterSettingsModify', array($args));

    // Create alert
    Alert::set($L->g('The changes have been saved'));
    return true;
  }

	if ($pagesChanged) {
		$pages->db = $pagesDatabaseBefore;
		$pages->save();
	}
	return false;
}

function changeUserPassword($args)
{
  global $users;
  global $login;
  global $security;
  global $L;
  global $syslog;

	if (!is_array($args) || !isset($args['username'], $args['newPassword'], $args['confirmPassword']) ||
		!is_string($args['username']) || !is_string($args['newPassword']) || !is_string($args['confirmPassword']) ||
		!$users->exists($args['username'])) {
		return false;
	}

  // Arguments
  $username = $args['username'];

  // Authorization: only admins or the user themselves can change a password
  if ($login->role() !== 'admin' && $login->username() !== $username) {
    Alert::set($L->g('You do not have permissions to access this page'), ALERT_STATUS_FAIL);
    return false;
  }
  $newPassword = $args['newPassword'];
  $confirmPassword = $args['confirmPassword'];
	$isSelfChange = $login->username() === $username;
	if ($isSelfChange) {
		if (!isset($security) || !is_object($security) || !$security->loginProtectionAvailable()) {
			http_response_code(503);
			Alert::set($L->g('Login protection storage is unavailable. Try again after the server storage is repaired.'), ALERT_STATUS_FAIL);
			return false;
		}
		if ($security->isLoginBlocked($username)) {
			$retryAfter = $security->retryAfterSeconds($username);
			http_response_code(429);
			if ($retryAfter > 0 && !headers_sent()) header('Retry-After: ' . $retryAfter);
			Alert::set($L->g('Too many login attempts. Try again later.'), ALERT_STATUS_FAIL);
			return false;
		}
		$currentPassword = isset($args['currentPassword']) && is_string($args['currentPassword'])
			? $args['currentPassword'] : '';
		if ($currentPassword === '' || strlen($currentPassword) > 4096 ||
			!$users->verifyPassword($username, $currentPassword)) {
			$security->addLoginFailure($username);
			Alert::set($L->g('Current password is incorrect'), ALERT_STATUS_FAIL);
			return false;
		}
	}

  // Password length
  if (Text::length($newPassword) < PASSWORD_LENGTH) {
	Alert::set(sprintf($L->g('Password must be at least %d characters long'), PASSWORD_LENGTH), ALERT_STATUS_FAIL);
    return false;
  }

  if (strlen($newPassword) > PASSWORD_MAX_LENGTH) {
	Alert::set(sprintf($L->g('Password must be at most %d bytes long'), PASSWORD_MAX_LENGTH), ALERT_STATUS_FAIL);
    return false;
  }

  $passwordUser = $users->getUserDB($username);
  $passwordEmail = is_array($passwordUser) && isset($passwordUser['email']) && is_string($passwordUser['email'])
    ? Sanitize::htmlDecode($passwordUser['email']) : '';
  $passwordPolicyStatus = $users->passwordPolicyStatus($newPassword, $username, $passwordEmail);
  if ($passwordPolicyStatus !== 'ok') {
    Alert::set(
      $passwordPolicyStatus === 'history'
        ? sprintf($L->g('You cannot reuse any of your last %d passwords'), PASSWORD_HISTORY_LIMIT + 1)
        : $L->g('Password is too weak or too easy to guess'),
      ALERT_STATUS_FAIL
    );
    return false;
  }

  if ($newPassword !== $confirmPassword) {
    Alert::set($L->g('The password and confirmation password do not match'), ALERT_STATUS_FAIL);
    return false;
  }

  if ($users->setPassword(array('username' => $username, 'password' => $newPassword))) {
	if ($isSelfChange) {
		$updatedUser = $users->getUserDB($username);
		if (!is_array($updatedUser) || !isset($updatedUser['tokenAuth']) || !is_string($updatedUser['tokenAuth']) ||
			!brendyRotateAuthenticatedSession($updatedUser['tokenAuth'], $username)) {
			Log::set(__METHOD__ . LOG_SEP . 'Password changed but the current session could not be securely rotated.', LOG_TYPE_ERROR);
			Session::destroy();
			return false;
		}
		$login->invalidateRememberMe(false);
	}
    // Add to syslog
    $syslog->add(array(
      'dictionaryKey' => 'user-password-changed',
      'notes' => $username
    ));

    Alert::set($L->g('The changes have been saved'), ALERT_STATUS_OK);
    return true;
  }

  return false;
}

