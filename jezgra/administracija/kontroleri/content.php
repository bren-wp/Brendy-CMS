<?php defined('BRENDY') or die('Brendy CMS.');

// ============================================================================
// Check role
// ============================================================================

checkRole(array('admin', 'editor', 'author'));

// ============================================================================
// Functions
// ============================================================================

// Return only content owned by the current author. Malformed/stale keys are
// ignored rather than leaking warnings or metadata from another account.
function filterContentOwner($list) {
	global $login;
	global $pages;
	if (!is_array($list)) return array();
	$tmp = array();
	foreach ($list as $pageKey) {
		if (!is_string($pageKey) || !isset($pages->db[$pageKey]) || !is_array($pages->db[$pageKey])) continue;
		if (isset($pages->db[$pageKey]['username']) && is_string($pages->db[$pageKey]['username']) &&
			$pages->db[$pageKey]['username'] === $login->username()) {
			$tmp[] = $pageKey;
		}
	}
	return $tmp;
}

// ============================================================================
// Main before POST
// ============================================================================

// ============================================================================
// POST Method
// ============================================================================

require_once dirname(__DIR__, 2).'/pomocnici/admin-content-bulk.class.php';
require_once dirname(__DIR__, 2).'/pomocnici/admin-content-order.class.php';
require_once dirname(__DIR__, 2).'/pomocnici/admin-content-move.class.php';
$canOrderContent = checkRole(array('admin','editor'), false);
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && array_key_exists('move_source', $_POST)) {
    $result = $canOrderContent && ($_POST['move_confirm'] ?? null)==='1' ? BrendyAdminContentMove::execute(
        $_POST['move_source'],$_POST['move_target'] ?? null,$login->username()
    ) : false;
    if ($result===false) Alert::set($L->g('Move rejected. Reload the page and check the destination.'), ALERT_STATUS_FAIL);
    else Alert::set($L->g('Content moved'));
    Redirect::page('content');
}
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && array_key_exists('order_parent', $_POST)) {
    $result = $canOrderContent ? BrendyAdminContentOrder::execute(
        $_POST['order_parent'], $_POST['order_tokens'] ?? null, $login->username()
    ) : false;
    if ($result === false) Alert::set($L->g('Content order rejected. Reload the complete group.'), ALERT_STATUS_FAIL);
    elseif (!$result['derived']) Alert::set($L->g('Content saved but derived indexes or settings need repair.'), ALERT_STATUS_FAIL);
    else Alert::set(sprintf($L->g('Changed content items: %d'), $result['changed']));
    Redirect::page('content');
}
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && array_key_exists('bulk_type', $_POST)) {
    $result = ($_POST['bulk_confirm'] ?? null) === '1' ? BrendyAdminContentBulk::execute(
        $_POST['bulk_selection'] ?? null, $_POST['bulk_type'], $login->username()
    ) : false;
    if ($result === false) {
        Alert::set($L->g('Bulk change rejected. Select all descendants and reload stale content.'), ALERT_STATUS_FAIL);
    } elseif (!$result['derived']) {
        Alert::set($L->g('Content saved but derived indexes or settings need repair.'), ALERT_STATUS_FAIL);
    } else {
        Alert::set(sprintf($L->g('Changed content items: %d'), $result['changed']));
    }
    Redirect::page('content');
}

// ============================================================================
// Main after POST
// ============================================================================

$isAuthor = checkRole(array('author'), false);
require_once dirname(__DIR__, 2).'/pomocnici/admin-content-search.class.php';
$contentOrderActive = array_key_exists('order_parent', $_GET);
if ($contentOrderActive) {
    $orderParent = $_GET['order_parent'];
    $orderRows = $canOrderContent ? BrendyAdminContentOrder::group($pages->db,$orderParent,$login->role()) : false;
    $moveChoices = is_array($orderRows) ? BrendyAdminContentMove::choices($pages->db,$orderRows) : false;
    $layout['title'] .= ' - '.$L->g('Reorder static pages');
    return;
}
$contentFilterActive = array_key_exists('content_q', $_GET) || array_key_exists('content_type', $_GET);
$contentFilter = null;
if ($contentFilterActive) {
    $contentFilter = BrendyAdminContentSearch::find(
        $pages->db, array_key_exists('content_q', $_GET) ? $_GET['content_q'] : '',
        array_key_exists('content_type', $_GET) ? $_GET['content_type'] : '',
        $url->pageNumber(), (bool)$isAuthor, $isAuthor ? $login->username() : null
    );
}
if (!$contentFilterActive) {
$published = $pages->getList(
	$url->pageNumber(), ITEMS_PER_PAGE_ADMIN,
	true, false, false, false, false, false,
	$isAuthor ? $login->username() : null
);
$drafts = $pages->getDraftDB(true);
$scheduled = $pages->getScheduledDB(true);
$static = $pages->getStaticDB(true);
$sticky = $pages->getStickyDB(true);
$autosave = $pages->getAutosaveDB(true);

// If the user is an Author filter every non-paginated content bucket as well,
// including autosaves. Published pages were already filtered before pagination.
if ($isAuthor) {
	$drafts = filterContentOwner($drafts);
	$scheduled = filterContentOwner($scheduled);
	$static = filterContentOwner($static);
	$sticky = filterContentOwner($sticky);
	$autosave = filterContentOwner($autosave);
}

// Check if out of range the pageNumber
if (empty($published) && $url->pageNumber()>1) {
	Redirect::page('content');
}

}

// Title of the page
$layout['title'] .= ' - '.$L->g('Manage content');