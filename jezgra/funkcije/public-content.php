<?php defined('BRENDY') or die('Brendy CMS.');
// Generate the page 404 Not found
function buildErrorPage()
{
  global $site;
  global $L;
  global $pages;

  try {
    $pageNotFoundKey = $site->pageNotFound();
    if (!is_string($pageNotFoundKey) || !$pages->isPubliclyAccessible($pageNotFoundKey)) {
      throw new RuntimeException('Configured 404 page is not publicly accessible.');
    }
    $pageNotFound = new Page($pageNotFoundKey);
  } catch (Throwable $e) {
    $pageNotFound = new Page(false);
    $pageNotFound->setField('title',   $L->get('page-not-found'));
    $pageNotFound->setField('content',   $L->get('page-not-found-content'));
    $pageNotFound->setField('username',   'admin');
  }

  return $pageNotFound;
}

// This function is only used from the rule 69.pages.php, DO NOT use this function!
// This function generate a particular page from the current slug of the url
// If the slug has not a page associated returns FALSE and set not-found as true
function buildThePage()
{
  global $url;
  global $security;
  global $pages;

  try {
    $pageKey = $url->slug();
    $page = new Page($pageKey);
  } catch (Throwable $e) {
    $url->setNotFound();
    return false;
  }

  // Visibility is inherited through the URL hierarchy. A child marked
  // "published" must still stay private while any ancestor is non-public.
  // Authenticated preview remains available through the child's signed token.
  if (!$pages->isPubliclyAccessible($pageKey)) {
    $preview = $url->parameter('preview');
    if (!$security->validatePreviewToken($page->uuid(), $preview)) {
      $url->setNotFound();
      return false;
    }
    // Mark only successfully authenticated non-public page previews. SEO and
    // cache layers use this flag to ensure preview responses can never look
    // like indexable public documents.
    $GLOBALS['BRENDY_PREVIEW_MODE'] = true;
  }

  return $page;
}

// This function is only used from the rule 69.pages.php, DO NOT use this function!
function buildPagesForHome()
{
  return buildPagesFor('home');
}

// This function is only used from the rule 69.pages.php, DO NOT use this function!
function buildPagesByCategory()
{
  global $url;

  $categoryKey = $url->slug();
  return buildPagesFor('category', $categoryKey, false);
}

// This function is only used from the rule 69.pages.php, DO NOT use this function!
function buildPagesByTag()
{
  global $url;

  $tagKey = $url->slug();
  return buildPagesFor('tag', false, $tagKey);
}

// This function is only used from the rule 69.pages.php, DO NOT use this function!
// Generate the global variables $content / $content, defined on 69.pages.php
// This function is use for buildPagesForHome(), buildPagesByCategory(), buildPagesByTag()
function buildPagesFor($for, $categoryKey = false, $tagKey = false)
{
  global $pages;
  global $categories;
  global $tags;
  global $site;
  global $url;

  // Get the page number from URL
  if (!is_string($for) || !in_array($for, array('home', 'category', 'tag'), true)) return false;
  $pageNumber = $url->pageNumber();
  $list = false;

  if ($for === 'home') {
    $onlyPublished = true;
    $numberOfItems = $site->itemsPerPage();
    $list = $pages->getPublicList($pageNumber, $numberOfItems, $onlyPublished);

    // Include sticky pages only in the first page
    if ($pageNumber === 1) {
      $sticky = $pages->getPublicList(1, -1, false, false, true);
      $list = array_merge(is_array($sticky) ? $sticky : array(), is_array($list) ? $list : array());
    }
  } elseif ($for === 'category') {
    $numberOfItems = $site->itemsPerPage();
    $list = $categories->getList($categoryKey, $pageNumber, $numberOfItems);
  } elseif ($for === 'tag') {
    $numberOfItems = $site->itemsPerPage();
    $list = $tags->getList($tagKey, $pageNumber, $numberOfItems);
  }

  // There are no items, invalid tag, invalid category, out of range, etc...
  if ($list === false) {
    $url->setNotFound();
    return false;
  }

  $content = array();
  $invalidPageFound = false;
  foreach ($list as $pageKey) {
    if (!is_string($pageKey) || !$pages->isPubliclyAccessible($pageKey)) continue;
    try {
      $page = new Page($pageKey);
      if (in_array($page->type(), array('published', 'sticky', 'static'), true)) {
        $content[] = $page;
      }
    } catch (Throwable $e) {
      $invalidPageFound = true;
      // continue
    }
  }

  if (($for === 'category' || $for === 'tag') && (!empty($list)) && (empty($content) || $invalidPageFound)) {
    if ($for === 'category') {
      reindexCategories();
      $list = $categories->getList($categoryKey, $pageNumber, $numberOfItems);
    } else {
      reindexTags();
      $list = $tags->getList($tagKey, $pageNumber, $numberOfItems);
    }

    if (is_array($list)) {
      $content = array();
      foreach ($list as $pageKey) {
        if (!is_string($pageKey) || !$pages->isPubliclyAccessible($pageKey)) continue;
        try {
          $page = new Page($pageKey);
          if (in_array($page->type(), array('published', 'sticky', 'static'), true)) {
            $content[] = $page;
          }
        } catch (Throwable $e) {
          // continue
        }
      }
    }
  }

  return $content;
}

// Returns an array with all the static pages as Page-Object
// The static pages are order by position all the time
function buildStaticPages()
{
  global $pages;

  $list = array();
  $pagesKey = $pages->getStaticDB();
  foreach ($pagesKey as $pageKey) {
    if (!is_string($pageKey) || !$pages->isPubliclyAccessible($pageKey)) continue;
    try {
      $page = new Page($pageKey);
      array_push($list, $page);
    } catch (Throwable $e) {
      // continue
    }
  }

  return $list;
}

// Returns the Page-Object if exists, FALSE otherwise
function buildPage($pageKey)
{
  try {
    $page = new Page($pageKey);
    return $page;
  } catch (Throwable $e) {
    return false;
  }
}

// Returns an array with all the parent pages as Page-Object
// The pages are order by the settings on the system
function buildParentPages()
{
  global $pages;

  $list = array();
  $pagesKey = $pages->getPublishedDB();
  foreach ($pagesKey as $pageKey) {
    if (!is_string($pageKey) || !$pages->isPubliclyAccessible($pageKey)) continue;
    try {
      $page = new Page($pageKey);
      if ($page->isParent()) {
        array_push($list, $page);
      }
    } catch (Throwable $e) {
      // continue
    }
  }

  return $list;
}

