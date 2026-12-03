<?php defined('BRENDY') or die('Brendy CMS.');
function editUser($args)
{
  global $users;
  global $login;
  global $syslog;

  if (!is_array($args) || !isset($args['username']) || !is_string($args['username']) ||
      !$users->exists($args['username'])) {
    return false;
  }
  $username = $args['username'];
  if ($login->role() !== 'admin' && $login->username() !== $username) {
    return false;
  }
  if (isset($args['role'])) {
    if ($login->role() !== 'admin' || !is_string($args['role']) ||
        !in_array($args['role'], array('admin', 'editor', 'author'), true) ||
        ($username === 'admin' && $args['role'] !== 'admin')) {
      return false;
    }
  }
  if (isset($args['email']) && $args['email'] !== '' &&
      (!is_string($args['email']) || !filter_var($args['email'], FILTER_VALIDATE_EMAIL))) {
    return false;
  }

  if ($users->set($args)) {
    // Add to syslog
    $syslog->add(array(
      'dictionaryKey' => 'user-edited',
      'notes' => $args['username']
    ));

    return true;
  }

  return false;
}

// Rotate an authenticated session after a credential or privilege boundary.
// The session identifier and CSRF token move together so a copied pre-change
// session cannot inherit newly-authorized state. Failure-bucket cleanup is
// best-effort and never weakens an otherwise successful session rotation.
function brendyRotateAuthenticatedSession($newToken = null, $username = null)
{
  global $security;

  if ($newToken !== null) {
    if (!is_string($newToken) || $newToken === '' || !Session::set('tokenAuth', $newToken)) return false;
  }
  if (!Session::regenerate(true)) return false;
  if (!Session::set('sessionRotated', time())) return false;

  if (!isset($security) || !is_object($security) || !method_exists($security, 'generateTokenCSRF')) return false;
  $csrf = $security->generateTokenCSRF();
  if (!is_string($csrf) || preg_match('/^[a-f0-9]{64}$/D', $csrf) !== 1) return false;
  if (is_string($username) && $username !== '' && method_exists($security, 'clearLoginFailures') &&
      !$security->clearLoginFailures(null, $username)) {
    Log::set(__METHOD__ . LOG_SEP . 'Session rotated but the authentication failure bucket could not be cleared.', LOG_TYPE_WARN);
  }
  return true;
}

function regenerateUserAuthToken($args)
{
  global $users;
  global $login;
  global $syslog;

  if (!is_array($args) || !isset($args['username']) || !is_string($args['username']) ||
      !$users->exists($args['username'])) {
    return false;
  }
  $username = $args['username'];
  if ($login->role() !== 'admin' && $login->username() !== $username) {
    return false;
  }

  $token = $users->rotateAuthToken($username);
  if (!is_string($token)) {
    return false;
  }

  if ($login->username() === $username) {
    // Token-bound sessions would otherwise revoke the user who requested the
    // rotation. Rotate both the PHP session ID and CSRF token at the boundary.
    if (!brendyRotateAuthenticatedSession($token, $username)) {
      Session::destroy();
      return false;
    }
    $login->invalidateRememberMe(false);
  }

  $syslog->add(array(
    'dictionaryKey' => 'authentication-token-regenerated',
    'notes' => $username
  ));
  return true;
}

function disableUser($args)
{
  global $users;
  global $login;
  global $syslog;

	if (!is_array($args) || !isset($args['username']) || !is_string($args['username'])) {
		return false;
	}

  // Arguments
  $username = $args['username'];

  // Only administrators can disable users
  if ($login->role() !== 'admin') {
    return false;
  }

  // Never allow the primary administrator or the current account to disable
  // itself. This prevents accidental and CSRF-assisted administrative lockout.
  if ($username === 'admin' || $username === $login->username()) {
    return false;
  }

  // Check if the username exists
  if (!$users->exists($username)) {
    return false;
  }

  // Disable the user
  if ($users->disableUser($username)) {
    // Add to syslog
    $syslog->add(array(
      'dictionaryKey' => 'user-disabled',
      'notes' => $username
    ));

    return true;
  }

  return false;
}

function enableUser($args)
{
  global $users;
  global $login;
  global $syslog;

  if (!is_array($args) || !isset($args['username']) || !is_string($args['username'])) {
    return false;
  }
  $username = $args['username'];
  if ($login->role() !== 'admin' || $username === 'admin' || !$users->exists($username)) {
    return false;
  }
  if ($users->enableUser($username)) {
    $syslog->add(array(
      'dictionaryKey' => 'user-enabled',
      'notes' => $username
    ));
    return true;
  }
  return false;
}

function deleteUser($args)
{
  $outermost = contentMutationLockDepth() === 0;
  if (!acquireContentMutationLock()) return false;
  try {
    if ($outermost) refreshContentMutationState();
    return deleteUserUnlocked($args);
  } finally {
    releaseContentMutationLock();
  }
}

function deleteUserUnlocked($args)
{
  global $users, $pages, $site;
  global $login;
  global $syslog;

	if (!is_array($args) || !isset($args['username']) || !is_string($args['username'])) {
		return false;
	}

  // Arguments
  $username = $args['username'];
  $deleteContent = isset($args['deleteContent']) ? $args['deleteContent'] : false;
  if (!is_bool($deleteContent)) return false;

  // Only administrators can delete users
  if ($login->role() !== 'admin') {
    return false;
  }

  // The user admin cannot be deleted
  if ($username === 'admin') {
    return false;
  }

  // Check if the username exists
  if (!$users->exists($username)) {
    return false;
  }

  // Commit the user removal first, then mutate page ownership/content. If the
  // page operation fails, restore the user database so the account does not
  // disappear while its content remains in an inconsistent state. When content
  // is deleted, clear Homepage/404 references to pages owned by that account as
  // part of the same mutation workflow.
  $usersBefore = $users->db;
  $siteBefore = $site->db;
  if (!$users->delete($username)) return false;

  $siteChanges = array();
  if ($deleteContent) {
    $homepage = $site->homepage();
    if ($homepage !== false) {
      $row = $pages->getPageDB($homepage);
      if (is_array($row) && isset($row['username']) && $row['username'] === $username) $siteChanges['homepage'] = '';
    }
    $notFound = $site->pageNotFound();
    if (is_string($notFound) && $notFound !== '') {
      $row = $pages->getPageDB($notFound);
      if (is_array($row) && isset($row['username']) && $row['username'] === $username) $siteChanges['pageNotFound'] = '';
    }
    if (!empty($siteChanges) && !$site->set($siteChanges)) {
      $users->db = $usersBefore;
      if (!$users->save()) {
        Log::set(__METHOD__ . LOG_SEP . 'Unable to roll back user deletion after site-reference update failure.', LOG_TYPE_ERROR);
        $users->recoverPersistedState();
      }
      return false;
    }
  }

  $pagesChanged = $deleteContent
    ? $pages->deletePagesByUser(array('username' => $username))
    : $pages->transferPages(array('oldUsername' => $username));
  if (!$pagesChanged) {
    if (!empty($siteChanges) && !$site->set($siteBefore)) {
      Log::set(__METHOD__ . LOG_SEP . 'Unable to roll back site references after user-content deletion failure.', LOG_TYPE_ERROR);
      $site->recoverPersistedState();
    }
    $users->db = $usersBefore;
    if (!$users->save()) {
      Log::set(__METHOD__ . LOG_SEP . 'Unable to roll back user deletion after page mutation failure.', LOG_TYPE_ERROR);
      $users->recoverPersistedState();
    }
    return false;
  }

  $syslog->add(array(
    'dictionaryKey' => 'user-deleted',
    'notes' => $username
  ));
  return true;
}

function createUser($args)
{
  global $users;
  global $L;
  global $syslog;

	if (!checkRole(array('admin'), false)) return false;

	if (!is_array($args) || !isset($args['new_username'], $args['new_password'], $args['confirm_password'], $args['role'], $args['email']) ||
		!is_string($args['new_username']) || !is_string($args['new_password']) ||
		!is_string($args['confirm_password']) || !is_string($args['role']) || !is_string($args['email'])) {
		return false;
	}
	if (!in_array($args['role'], array('admin', 'editor', 'author'), true) ||
		($args['email'] !== '' && !filter_var($args['email'], FILTER_VALIDATE_EMAIL))) {
		return false;
	}

	$args['new_username'] = Text::removeSpecialCharacters($args['new_username']);

  // Check empty username
  if (Text::isEmpty($args['new_username'])) {
    Alert::set($L->g('username-field-is-empty'), ALERT_STATUS_FAIL);
    return false;
  }

  // Check already exist username
  if ($users->exists($args['new_username'])) {
    Alert::set($L->g('username-already-exists'), ALERT_STATUS_FAIL);
    return false;
  }

  // Password length
  if (Text::length($args['new_password']) < PASSWORD_LENGTH) {
	Alert::set(sprintf($L->g('Password must be at least %d characters long'), PASSWORD_LENGTH), ALERT_STATUS_FAIL);
    return false;
  }

  if (strlen($args['new_password']) > PASSWORD_MAX_LENGTH) {
	Alert::set(sprintf($L->g('Password must be at most %d bytes long'), PASSWORD_MAX_LENGTH), ALERT_STATUS_FAIL);
    return false;
  }

  if ($users->passwordPolicyStatus($args['new_password'], $args['new_username'], $args['email']) !== 'ok') {
    Alert::set($L->g('Password is too weak or too easy to guess'), ALERT_STATUS_FAIL);
    return false;
  }

  // Check new password and confirm password are equal
  if ($args['new_password'] !== $args['confirm_password']) {
    Alert::set($L->g('The password and confirmation password do not match'), ALERT_STATUS_FAIL);
    return false;
  }

  // Filter form fields
  $tmp = array();
  $tmp['username'] = $args['new_username'];
  $tmp['password'] = $args['new_password'];
  $tmp['role']   = $args['role'];
  $tmp['email']   = $args['email'];

  // Add the user to the database
  if ($users->add($tmp)) {
    // Add to syslog
    $syslog->add(array(
      'dictionaryKey' => 'new-user-created',
      'notes' => $tmp['username']
    ));

    return true;
  }

  return false;
}

