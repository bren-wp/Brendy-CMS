<?php defined('BRENDY') or die('Brendy CMS.');
// Returns true if the user is allowed to proceed
function brendyRequireHttpMethod($allowedMethods)
{
  $allowedMethods = is_array($allowedMethods) ? $allowedMethods : array($allowedMethods);
  $normalized = array();
  foreach (array_slice($allowedMethods, 0, 8) as $method) {
    if (!is_string($method)) continue;
    $method = strtoupper(trim($method));
    if (preg_match('/^[A-Z]{3,10}$/D', $method) === 1) $normalized[$method] = true;
  }
  if (empty($normalized)) $normalized = array('GET' => true);
  $requestMethod = isset($_SERVER['REQUEST_METHOD']) && is_string($_SERVER['REQUEST_METHOD'])
    ? strtoupper($_SERVER['REQUEST_METHOD']) : '';
  if (isset($normalized[$requestMethod])) return true;
  if (!headers_sent()) header('Allow: ' . implode(', ', array_keys($normalized)));
  http_response_code(405);
  exit('Method Not Allowed');
}

function brendyForceLogout()
{
  global $login;
  if (isset($login) && is_object($login) && method_exists($login, 'logout')) {
    $login->logout();
  } else {
    Session::destroy();
  }
  Redirect::admin();
}

function checkRole($allowRoles, $redirect = true)
{
  global $login;
  global $L;
  global $syslog;

  $userRole = $login->role();
  if (in_array($userRole, $allowRoles, true)) {
    return true;
  }

  if ($redirect) {
    // Add to syslog
    $syslog->add(array(
      'dictionaryKey' => 'access-denied',
      'notes' => $login->username()
    ));

    Alert::set($L->g('You do not have sufficient permissions'));
    Redirect::page('dashboard');
  }
  return false;
}

// Sensitive administrator operations require proof that the primary
// credential was presented recently. A long-lived Remember-me session cannot
// satisfy this boundary. The return target is constrained to an internal admin
// route so re-authentication cannot become an open redirect.
function brendySafeAdminReturnRoute($route)
{
  if (!is_string($route)) return false;
  $route = trim($route);
  if ($route === '' || strlen($route) > 512 || preg_match('/[\x00-\x20\x7F\\?&=]/', $route)) return false;
  if (strpos($route, '%') !== false && preg_match('/%(?![A-Fa-f0-9]{2})/', $route)) return false;
  if (preg_match('/^[A-Za-z0-9%][A-Za-z0-9_%.\/-]{0,399}(?:#[A-Za-z0-9%][A-Za-z0-9%_.:-]{0,99})?$/D', $route) !== 1) return false;

  $parts = explode('#', $route, 2);
  $encodedPath = $parts[0];
  $decodedPath = rawurldecode($encodedPath);
  if ($decodedPath === '' || strlen($decodedPath) > 400 ||
      preg_match('/[\x00-\x20\x7F\\?#&=]/', $decodedPath)) return false;
  foreach (explode('/', $decodedPath) as $segment) {
    if ($segment === '' || $segment === '.' || $segment === '..') return false;
  }
  // Fragments are never sent to the server, but keep them constrained as UI
  // anchors only. Encoded fragment data is decoded once to reject hidden
  // separators/control characters before the Location header is constructed.
  if (isset($parts[1])) {
    $fragment = rawurldecode($parts[1]);
    if ($fragment === '' || $fragment === '.' || $fragment === '..' || strlen($fragment) > 100 || preg_match('/[^A-Za-z0-9_.:-]/D', $fragment)) return false;
  }
  return $route;
}

function brendyRequireRecentAuthentication($returnRoute)
{
  global $login, $L, $syslog;
  if (!isset($login) || !is_object($login)) Redirect::page('login');
  if (!$login->isLogged()) Redirect::page('login');

  // Sensitive mutations must remain auditable. If the HMAC chain or either
  // retained boundary cannot be verified, fail closed before a destructive
  // controller or high-risk plugin can execute. System Health itself is not
  // gated, so the administrator can still inspect the incident safely.
  if (!isset($syslog) || !is_object($syslog) || !method_exists($syslog, 'verifyChain')) {
    http_response_code(503);
    Alert::set($L->g('Sensitive action blocked because the activity log integrity could not be verified'), ALERT_STATUS_FAIL);
    Redirect::page('system-health');
  }
  $auditState = $syslog->verifyChain();
  if (!is_array($auditState) || empty($auditState['ok'])) {
    http_response_code(503);
    Alert::set($L->g('Sensitive action blocked because the activity log integrity could not be verified'), ALERT_STATUS_FAIL);
    Redirect::page('system-health');
  }

  // recentAuthenticationValid() revalidates the session fingerprint and
  // refuses Remember-me sessions, so this is the only freshness check needed.
  if ($login->recentAuthenticationValid()) return true;

  $safeReturn = brendySafeAdminReturnRoute($returnRoute);
  if ($safeReturn === false) $safeReturn = 'dashboard';
  Session::set('stepUpReturnTo', $safeReturn);
  Session::set('stepUpReturnExpires', time() + STEP_UP_RETURN_TTL);
  if (isset($syslog) && is_object($syslog)) {
    $syslog->add(array(
      'dictionaryKey' => 'recent-authentication-required',
      'notes' => $safeReturn,
      'username' => $login->username()
    ));
  }
  Alert::set($L->g('Confirm your identity to continue with this sensitive action'), ALERT_STATUS_FAIL);
  Redirect::page('reauth');
}

function brendyConsumeRecentAuthenticationReturnRoute()
{
  $route = Session::get('stepUpReturnTo');
  $expires = (int)Session::get('stepUpReturnExpires');
  Session::remove('stepUpReturnTo');
  Session::remove('stepUpReturnExpires');
  if ($expires <= time() || $expires > time() + STEP_UP_RETURN_TTL + 60) return 'dashboard';
  $route = brendySafeAdminReturnRoute($route);
  return $route === false ? 'dashboard' : $route;
}

