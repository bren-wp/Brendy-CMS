<?php defined('BRENDY') or die('Brendy CMS.');

trait BrendyThemeSeo
{
	public static function metaTags($tag)
	{
		if ($tag === 'title') {
			return self::metaTagTitle();
		} elseif ($tag === 'description') {
			return self::metaTagDescription();
		}
		return '';
	}

	public static function metaTagTitle()
	{
		global $url;
		global $site;
		global $L;
		global $WHERE_AM_I;
		global $page;

		if (is_object($url) && $url->notFound()) {
			$label = is_object($L) ? $L->g('Page not found') : 'Page not found';
			return '<title>' . self::escapeStoredText($label . ' | ' . $site->title()) . '</title>' . PHP_EOL;
		}
		$format = $site->titleFormatHomepage();
		if ($WHERE_AM_I === 'page') {
			$format = $site->titleFormatPages();
			$format = Text::replace('{{page-title}}', $page->title(), $format);
			$format = Text::replace('{{page-description}}', $page->description(), $format);
		} elseif ($WHERE_AM_I === 'tag') {
			try {
				$tagKey = $url->slug();
				$tag = new Tag($tagKey);
				$format = $site->titleFormatTag();
				$format = Text::replace('{{tag-name}}', $tag->name(), $format);
			} catch (Throwable $e) {
				// Tag doesn't exist
			}
		} elseif ($WHERE_AM_I === 'category') {
			try {
				$categoryKey = $url->slug();
				$category = new Category($categoryKey);
				$format = $site->titleFormatCategory();
				$format = Text::replace('{{category-name}}', $category->name(), $format);
			} catch (Throwable $e) {
				// Category doesn't exist
			}
		} elseif ($WHERE_AM_I === 'search') {
			$term = self::searchTermText();
			$format = $term === '' ? $site->title() : $L->g('Search') . ': ' . $term . ' | ' . $site->title();
		} else {
			$format = $site->titleFormatHomepage();
		}

		$format = Text::replace('{{site-title}}', $site->title(), $format);
		$format = Text::replace('{{site-slogan}}', $site->slogan(), $format);
		$format = Text::replace('{{site-description}}', $site->description(), $format);
		$pageNumber = max(1, (int)$url->pageNumber());
		if ($pageNumber > 1 && in_array($WHERE_AM_I, array('home', 'blog', 'category', 'tag', 'search'), true)) {
			$format .= ' — ' . $L->g('Page') . ' ' . $pageNumber;
		}

		return '<title>' . self::escapeStoredText($format) . '</title>' . PHP_EOL;
	}

	public static function metaTagDescription()
	{
		return self::renderMetaDescription(self::seoDescriptionText());
	}

	private static function renderMetaDescription($description)
	{
		return '<meta name="description" content="' . self::escapeStoredText($description) . '">' . PHP_EOL;
	}

	private static function seoPlainText($value, $maxLength = 200, $decodeStoredText = true)
	{
		$value = is_scalar($value) ? (string)$value : '';
		if ($decodeStoredText) $value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, CHARSET);
		$value = Text::visibleHtmlText($value);
		$maxLength = max(1, min(1000, (int)$maxLength));
		if (mb_strlen($value, CHARSET) > $maxLength) {
			$value = rtrim(mb_substr($value, 0, $maxLength - 1, CHARSET)) . '…';
		}
		return $value;
	}

	private static function searchTermText()
	{
		$plugin = function_exists('getPluginByDirectory') ? getPluginByDirectory('search') : false;
		if (is_object($plugin) && method_exists($plugin, 'getSearchTerm')) {
			return self::seoPlainText($plugin->getSearchTerm(), 80);
		}
		global $url;
		$slug = is_object($url) && method_exists($url, 'slug') ? trim((string)$url->slug(), '/') : '';
		$term = $slug === 'search' ? '' : (strpos($slug, 'search/') === 0 ? substr($slug, 7) : $slug);
		if ($term === '' && isset($_GET['q']) && is_string($_GET['q'])) $term = $_GET['q'];
		return self::seoPlainText($term, 80);
	}

	private static function safePublicUrl($value)
	{
		if (!is_string($value)) return '';
		// Preserve valid escapes and encode non-ASCII path/query bytes for Unicode slugs.
		$value = preg_replace_callback('/[^\x00-\x7F]+/', static function ($match) { return rawurlencode($match[0]); }, $value);
		return brendyIsSafeHttpUrl($value) ? $value : '';
	}

	// Shared SEO normalization used by the core and social-meta plugins. Keeping
	// these rules in one place prevents Open Graph/Twitter escaping drift.
	public static function seoText($value, $maxLength = 200)
	{
		return self::seoPlainText($value, $maxLength);
	}

	public static function seoUrl($value, $allowRelative = false)
	{
		if (!is_string($value) || $value === '' || strlen($value) > 4096) return '';
		$value = trim(html_entity_decode($value, ENT_QUOTES | ENT_HTML5, CHARSET));
		if ($value === '' || preg_match('/[\x00-\x20\x7F]/', $value)) return '';
		$parts = parse_url($value);
		if ($parts === false || isset($parts['user']) || isset($parts['pass'])) return '';
		if (!empty($parts['scheme'])) return self::safePublicUrl($value);
		if (!$allowRelative || strncmp($value, '//', 2) === 0 || strpos($value, '\\') !== false ||
			!isset($parts['path']) || $parts['path'] === '' || isset($parts['fragment'])) return '';
		// Inspect the path separately from the query. Browsers normalize encoded
		// dot segments too; reject those and encoded separators in local paths.
		$path = $parts['path'];
		if (preg_match('~%(?![0-9a-f]{2})|%(?:2f|5c|00|25)~i', $path) ||
			preg_match('~(?:^|/)\.{1,2}(?:/|$)~', rawurldecode($path)) === 1 ||
			preg_match('/[\x00-\x1F\x7F]/', rawurldecode($path))) return '';
		// Relative URLs are allowed only for local social-image discovery. Dot
		// traversal segments are rejected so resolution stays inside the site URL.
		return preg_match('#^(?:/|[A-Za-z0-9_~%-])#D', $value) === 1 ? $value : '';
	}

	public static function seoPageDescriptionText($pageObject, $maxLength = 200)
	{
		if (!is_object($pageObject)) return self::seoDescriptionText();
		$description = self::seoPlainText(method_exists($pageObject, 'description') ? $pageObject->description() : '', $maxLength);
		if ($description === '' && method_exists($pageObject, 'contentRaw')) {
			return self::seoPlainText($pageObject->contentRaw(), $maxLength, false);
		}
		return $description;
	}

	private static function absoluteSeoImageUrl($value)
	{
		$value = self::seoUrl($value, true);
		if ($value === '') return '';
		if (brendyIsSafeHttpUrl($value)) return $value;
		if (preg_match('~(?:^|/)\.{1,2}(?:/|$)~', $value) === 1) return '';

		$base = defined('DOMAIN_BASE') ? self::safePublicUrl(DOMAIN_BASE) : '';
		if ($base === '') return '';
		if ($value[0] === '/') {
			$parts = parse_url($base);
			if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) return '';
			$origin = strtolower((string)$parts['scheme']) . '://' . $parts['host'];
			if (isset($parts['port']) && is_int($parts['port'])) $origin .= ':' . $parts['port'];
			$candidate = $origin . $value;
		} else {
			$candidate = rtrim($base, '/') . '/' . ltrim($value, '/');
		}
		return brendyIsSafeHttpUrl($candidate) ? $candidate : '';
	}

	public static function socialImageUrl($preferred = '', $html = '', $fallback = '')
	{
		$preferredUrl = self::absoluteSeoImageUrl($preferred);
		if ($preferredUrl !== '') return $preferredUrl;
		$candidates = array();
		if (is_string($html) && $html !== '') {
			$discovered = DOM::getFirstImage($html);
			if (is_string($discovered) && $discovered !== '') $candidates[] = $discovered;
		}
		$candidates[] = $fallback;
		foreach ($candidates as $candidate) {
			$url = self::absoluteSeoImageUrl($candidate);
			if ($url !== '') return $url;
		}
		return '';
	}

	public static function seoTitleText()
	{
		global $site, $url, $WHERE_AM_I, $page;
		if (is_object($page) && ($WHERE_AM_I === 'page' || ($WHERE_AM_I === 'home' && self::isConfiguredHome($page)))) {
			$title = self::seoPlainText($page->title(), 120);
			if ($title !== '') return $title;
		}
		if ($WHERE_AM_I === 'category') {
			try { return self::seoPlainText((new Category($url->slug()))->name(), 120); } catch (Throwable $e) {}
		}
		if ($WHERE_AM_I === 'tag') {
			try { return self::seoPlainText((new Tag($url->slug()))->name(), 120); } catch (Throwable $e) {}
		}
		if ($WHERE_AM_I === 'search') {
			$term = self::searchTermText();
			if ($term !== '') return self::seoPlainText($term . ' — ' . $site->title(), 120);
		}
		return self::seoPlainText($site->title(), 120);
	}

	public static function seoDescriptionText()
	{
		global $site, $url, $WHERE_AM_I, $page;
		$fallback = self::seoPlainText($site->description(), 180);
		if (is_object($page) && ($WHERE_AM_I === 'page' || ($WHERE_AM_I === 'home' && self::isConfiguredHome($page)))) {
			$description = self::seoPageDescriptionText($page, 180);
			return $description !== '' ? $description : $fallback;
		}
		if ($WHERE_AM_I === 'category') {
			try {
				$description = self::seoPlainText((new Category($url->slug()))->description(), 180);
				if ($description !== '') return $description;
			} catch (Throwable $e) {}
		}
		return $fallback;
	}

	private static function isConfiguredHome($pageObject)
	{
		global $site, $pages;
		return is_object($pageObject) && method_exists($pageObject, 'key') &&
			is_object($site) && $site->homepage() === $pageObject->key() &&
			is_object($pages) && $pages->isPubliclyAccessible($pageObject->key());
	}

	public static function canonicalPageUrl($pageObject)
	{
		if (!is_object($pageObject) || !method_exists($pageObject, 'permalink')) return '';
		return self::safePublicUrl(self::isConfiguredHome($pageObject) ? DOMAIN_BASE : $pageObject->permalink(true));
	}

	public static function canonicalUrl()
	{
		global $url, $WHERE_AM_I, $page;
		if (!empty($GLOBALS['BRENDY_PREVIEW_MODE']) || !is_object($url) || $url->notFound() || $WHERE_AM_I === 'search') return '';
		if ($WHERE_AM_I === 'page' && is_object($page)) {
			return self::canonicalPageUrl($page);
		}
		if ($WHERE_AM_I === 'home' && self::isConfiguredHome($page)) return self::safePublicUrl(DOMAIN_BASE);
		if (in_array($WHERE_AM_I, array('home', 'blog', 'category', 'tag'), true)) {
			return self::safePublicUrl(Paginator::numberUrl(max(1, (int)$url->pageNumber())));
		}
		$requestPath = (string)$url->uri();
		if ($requestPath === '' || strlen($requestPath) > 4096 || preg_match('/[\x00-\x20\x7F\\\\]/', $requestPath)) return self::safePublicUrl(DOMAIN_BASE);
		$rootPath = '/' . trim(HTML_PATH_ROOT, '/');
		if ($rootPath !== '/' && ($requestPath === $rootPath || strpos($requestPath, $rootPath . '/') === 0)) {
			$requestPath = substr($requestPath, strlen($rootPath));
		}
		$segments = array();
		foreach (explode('/', trim($requestPath, '/')) as $segment) {
			if ($segment !== '') $segments[] = rawurlencode($segment);
		}
		$urlValue = rtrim(DOMAIN_BASE, '/') . '/' . implode('/', $segments);
		if ($requestPath !== '/' && substr($requestPath, -1) === '/') $urlValue .= '/';
		return self::safePublicUrl($urlValue);
	}

	public static function robotsDirectives()
	{
		global $url, $WHERE_AM_I, $page;
		if (!empty($GLOBALS['BRENDY_PREVIEW_MODE'])) return array('noindex', 'nofollow', 'noarchive');
		if (is_object($url) && $url->notFound()) return array('noindex', 'follow');
		if ($WHERE_AM_I === 'search') return array('noindex', 'follow');
		$directives = array();
		if (is_object($page) && ($WHERE_AM_I === 'page' || ($WHERE_AM_I === 'home' && self::isConfiguredHome($page)))) {
			if ($page->noindex()) $directives[] = 'noindex';
			if ($page->nofollow()) $directives[] = 'nofollow';
			if ($page->noarchive()) $directives[] = 'noarchive';
		}
		return $directives;
	}

	private static function seoImageUrl()
	{
		global $site, $WHERE_AM_I, $page, $content;
		$source = null;
		if (is_object($page) && ($WHERE_AM_I === 'page' || ($WHERE_AM_I === 'home' && self::isConfiguredHome($page)))) {
			$source = $page;
		} elseif (isset($content[0]) && is_object($content[0])) {
			$source = $content[0];
		}
		$html = '';
		if (is_object($source)) {
			$cover = method_exists($source, 'coverImage') ? self::absoluteSeoImageUrl($source->coverImage(true)) : '';
			if ($cover !== '') return $cover;
			if (method_exists($source, 'content')) $html = $source->content();
		}
		$fallback = is_object($site) && method_exists($site, 'seoSocialImage') ? $site->seoSocialImage() : '';
		return self::socialImageUrl('', is_string($html) ? $html : '', $fallback);
	}

	public static function seoLocale()
	{
		global $site;
		$candidates = array();
		if (is_object($site) && method_exists($site, 'language')) $candidates[] = $site->language();
		if (is_object($site) && method_exists($site, 'locale')) {
			$locale = $site->locale();
			if (is_string($locale)) $candidates = array_merge($candidates, preg_split('/\s*,\s*/', $locale, -1, PREG_SPLIT_NO_EMPTY));
		}
		foreach ($candidates as $candidate) {
			if (!is_string($candidate)) continue;
			$candidate = preg_replace('/\.(?:UTF-?8|utf-?8)$/i', '', trim($candidate));
			$candidate = str_replace('-', '_', $candidate);
			if (preg_match('/^([a-z]{2,3})_([A-Za-z]{2})$/D', $candidate, $match) === 1) {
				return strtolower($match[1]) . '_' . strtoupper($match[2]);
			}
		}
		return '';
	}

	private static function jsonLdScript($data)
	{
		$json = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP |
			JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE);
		return is_string($json) ? '<script type="application/ld+json"' . brendyCspNonceAttribute() . '>' . $json . '</script>' . PHP_EOL : '';
	}

	private static function structuredItemList($items, $canonical)
	{
		if (!is_array($items) || !is_string($canonical) || $canonical === '') return false;
		global $pages;
		$list = array();
		$seen = array();
		$position = 1;
		foreach (array_slice($items, 0, 50) as $item) {
			if (!is_object($item) || !method_exists($item, 'permalink') || !method_exists($item, 'title')) continue;
			if (method_exists($item, 'noindex') && $item->noindex()) continue;
			if (is_object($pages) && method_exists($pages, 'isPubliclyAccessible') && method_exists($item, 'key') && !$pages->isPubliclyAccessible($item->key())) continue;
			$url = self::canonicalPageUrl($item);
			$name = self::seoPlainText($item->title(), 180);
			if ($url === '' || $name === '' || isset($seen[$url])) continue;
			$seen[$url] = true;
			$list[] = array('@type' => 'ListItem', 'position' => $position++, 'url' => $url, 'name' => $name);
		}
		if (empty($list)) return false;
		return array('@type' => 'ItemList', '@id' => $canonical . '#items', 'itemListElement' => $list);
	}

	private static function structuredData($title, $description, $canonical, $image, $robots = null)
	{
		global $site, $url, $WHERE_AM_I, $page, $content;
		if (is_object($url) && $url->notFound()) return '';
		if ($canonical === '' || $WHERE_AM_I === 'search' || in_array('noindex', $robots ?? self::robotsDirectives(), true)) return '';
		$siteDescription = self::seoPlainText($site->description(), 180);
		$language = self::lang();
		$siteName = self::seoPlainText($site->title(), 120);
		$baseUrl = self::safePublicUrl(DOMAIN_BASE);
		if ($baseUrl === '') return '';
		$websiteId = rtrim($baseUrl, '/') . '/#website';
		$organizationId = rtrim($baseUrl, '/') . '/#organization';
		$organization = array('@type' => 'Organization', '@id' => $organizationId, 'name' => $siteName, 'url' => $baseUrl);
		$website = array('@type' => 'WebSite', '@id' => $websiteId, 'name' => $siteName, 'url' => $baseUrl,
			'inLanguage' => $language, 'publisher' => array('@id' => $organizationId));
		if ($siteDescription !== '') $website['description'] = $siteDescription;

		$configuredHome = in_array($WHERE_AM_I, array('home', 'page'), true) && self::isConfiguredHome($page);
		if ($WHERE_AM_I === 'page' && is_object($page) && !$configuredHome) {
			$type = $page->isStatic() ? 'WebPage' : 'BlogPosting';
			$pageTitle = self::seoPlainText($page->title(), 180);
			if ($pageTitle === '') $pageTitle = $title;
			$data = array('@type' => $type, '@id' => $canonical . '#primary', 'name' => $pageTitle, 'headline' => $pageTitle,
				'description' => $description, 'url' => $canonical, 'inLanguage' => $language,
				'isPartOf' => array('@id' => $websiteId));
			if (!$page->isStatic()) {
				$data['mainEntityOfPage'] = array('@type' => 'WebPage', '@id' => $canonical);
				$data['datePublished'] = $page->date('c');
				$data['publisher'] = array('@id' => $organizationId);
				$tags = $page->tags(true);
				if (is_array($tags) && !empty($tags)) {
					$keywords = array();
					foreach (array_slice(array_values($tags), 0, 100) as $tag) {
						$tag = self::seoPlainText($tag, 120);
						if ($tag !== '') $keywords[] = $tag;
					}
					if (!empty($keywords)) $data['keywords'] = implode(', ', array_values(array_unique($keywords)));
				}
				$modified = $page->dateModified('c');
				if (is_string($modified) && $modified !== '') $data['dateModified'] = $modified;
				$author = self::seoPlainText($page->user('nickname'), 120);
				if ($author !== '') $data['author'] = array('@type' => 'Person', 'name' => $author);
			}
			if ($image !== '') $data['image'] = $image;

			$items = array(array('@type' => 'ListItem', 'position' => 1, 'name' => $siteName, 'item' => $baseUrl));
			$position = 2;
			if (method_exists($page, 'categoryKey') && $page->categoryKey()) {
				$categoryUrl = self::safePublicUrl($page->categoryPermalink());
				if ($categoryUrl !== '') {
					$items[] = array('@type' => 'ListItem', 'position' => $position++, 'name' => self::seoPlainText($page->category(), 120), 'item' => $categoryUrl);
				}
			}
			$items[] = array('@type' => 'ListItem', 'position' => $position, 'name' => $pageTitle, 'item' => $canonical);
			$breadcrumbs = array('@type' => 'BreadcrumbList', '@id' => $canonical . '#breadcrumb', 'itemListElement' => $items);
			if ($page->isStatic()) {
				$data['breadcrumb'] = array('@id' => $canonical . '#breadcrumb');
				$graph = array($organization, $website, $data, $breadcrumbs);
			} else {
				$webpage = array('@type' => 'WebPage', '@id' => $canonical, 'url' => $canonical, 'name' => $pageTitle, 'inLanguage' => $language, 'isPartOf' => array('@id' => $websiteId), 'breadcrumb' => array('@id' => $canonical . '#breadcrumb'), 'mainEntity' => array('@id' => $canonical . '#primary'));
				$graph = array($organization, $website, $webpage, $data, $breadcrumbs);
			}
			return self::jsonLdScript(array('@context' => 'https://schema.org', '@graph' => $graph));
		}

		$itemList = $configuredHome ? false : self::structuredItemList(is_array($content) ? $content : array(), $canonical);
		if ($configuredHome || $WHERE_AM_I === 'home' || $WHERE_AM_I === 'blog') {
			$landing = array('@type' => ($configuredHome || $WHERE_AM_I === 'home') ? 'WebPage' : 'CollectionPage',
				'@id' => $canonical . '#primary', 'name' => $title, 'description' => $description,
				'url' => $canonical, 'inLanguage' => $language, 'isPartOf' => array('@id' => $websiteId));
			$graph = array($organization, $website, $landing);
			if (is_array($itemList)) {
				$landing['mainEntity'] = array('@id' => $canonical . '#items');
				$graph[2] = $landing;
				$graph[] = $itemList;
			}
			return self::jsonLdScript(array('@context' => 'https://schema.org', '@graph' => $graph));
		}

		$collection = array('@type' => 'CollectionPage', '@id' => $canonical . '#primary', 'name' => $title,
			'description' => $description, 'url' => $canonical, 'inLanguage' => $language, 'isPartOf' => array('@id' => $websiteId));
		$graph = array($organization, $website, $collection);
		if (is_array($itemList)) {
			$collection['mainEntity'] = array('@id' => $canonical . '#items');
			$graph[2] = $collection;
			$graph[] = $itemList;
		}
		return self::jsonLdScript(array('@context' => 'https://schema.org', '@graph' => $graph));
	}

	public static function seoHead()
	{
		return self::renderSeoHead(self::seoDescriptionText());
	}

	private static function renderSeoHead($description)
	{
		global $site, $WHERE_AM_I, $page;
		global $url, $L;
		// Error and preview responses must not expose social metadata for unrelated content.
		if (!empty($GLOBALS['BRENDY_PREVIEW_MODE']) || (is_object($url) && $url->notFound())) {
			return '<meta name="robots" content="' . self::escapeStoredText(implode(',', self::robotsDirectives())) . '">' . PHP_EOL;
		}
		$title = self::seoTitleText();
		if (is_object($url) && method_exists($url, 'pageNumber') && is_object($L) &&
			in_array($WHERE_AM_I, array('home', 'blog', 'category', 'tag', 'search'), true) &&
			(int)$url->pageNumber() > 1) {
			$title .= ' — ' . $L->g('Page') . ' ' . (int)$url->pageNumber();
		}
		$canonical = self::canonicalUrl();
		$image = self::seoImageUrl();
		$output = PHP_EOL . '<!-- Brendy SEO -->' . PHP_EOL;

		if ($canonical !== '') {
			$output .= '<link rel="canonical" href="' . self::escapeStoredText($canonical) . '">' . PHP_EOL;
		}
		$robots = self::robotsDirectives();
		if (!empty($robots)) $output .= '<meta name="robots" content="' . self::escapeStoredText(implode(',', $robots)) . '">' . PHP_EOL;

		$type = ($WHERE_AM_I === 'page' && is_object($page) && !self::isConfiguredHome($page) && !$page->isStatic()) ? 'article' : 'website';
		$output .= '<meta property="og:type" content="' . $type . '">' . PHP_EOL;
		$locale = self::seoLocale();
		if ($locale !== '') $output .= '<meta property="og:locale" content="' . self::escapeStoredText($locale) . '">' . PHP_EOL;
		$output .= '<meta property="og:site_name" content="' . self::escapeStoredText($site->title()) . '">' . PHP_EOL;
		$output .= '<meta property="og:title" content="' . self::escapeStoredText($title) . '">' . PHP_EOL;
		$output .= '<meta property="og:description" content="' . self::escapeStoredText($description) . '">' . PHP_EOL;
		if ($canonical !== '') $output .= '<meta property="og:url" content="' . self::escapeStoredText($canonical) . '">' . PHP_EOL;
		if ($image !== '') {
			$output .= '<meta property="og:image" content="' . self::escapeStoredText($image) . '">' . PHP_EOL;
			$output .= '<meta property="og:image:alt" content="' . self::escapeStoredText($title) . '">' . PHP_EOL;
		}
		$fbAppId = method_exists($site, 'seoFacebookAppId') ? $site->seoFacebookAppId() : '';
		if (is_string($fbAppId) && preg_match('/^[0-9]{1,64}$/D', $fbAppId) === 1) {
			$output .= '<meta property="fb:app_id" content="' . self::escapeStoredText($fbAppId) . '">' . PHP_EOL;
		}
		if ($type === 'article') {
			$published = $page->date('Y-m-d\\TH:i:sP');
			if (is_string($published) && $published !== '') $output .= '<meta property="article:published_time" content="' . self::escapeStoredText($published) . '">' . PHP_EOL;
			$modified = $page->dateModified('Y-m-d\\TH:i:sP');
			if (is_string($modified) && $modified !== '') $output .= '<meta property="article:modified_time" content="' . self::escapeStoredText($modified) . '">' . PHP_EOL;
			$author = method_exists($page, 'user') ? self::seoPlainText($page->user('nickname'), 120) : '';
			if ($author !== '') $output .= '<meta property="article:author" content="' . self::escapeStoredText($author) . '">' . PHP_EOL;
		}

		$card = method_exists($site, 'seoTwitterCard') ? $site->seoTwitterCard() : 'summary_large_image';
		if (!in_array($card, array('summary', 'summary_large_image'), true) || $image === '') $card = 'summary';
		$output .= '<meta name="twitter:card" content="' . $card . '">' . PHP_EOL;
		$twitterSite = method_exists($site, 'seoTwitterSite') ? $site->seoTwitterSite() : '';
		if (is_string($twitterSite) && preg_match('/^@?[A-Za-z0-9_]{1,15}$/D', $twitterSite) === 1) {
			if ($twitterSite[0] !== '@') $twitterSite = '@' . $twitterSite;
			$output .= '<meta name="twitter:site" content="' . self::escapeStoredText($twitterSite) . '">' . PHP_EOL;
		}
		$output .= '<meta name="twitter:title" content="' . self::escapeStoredText($title) . '">' . PHP_EOL;
		$output .= '<meta name="twitter:description" content="' . self::escapeStoredText($description) . '">' . PHP_EOL;
		if ($image !== '') {
			$output .= '<meta name="twitter:image" content="' . self::escapeStoredText($image) . '">' . PHP_EOL;
			$output .= '<meta name="twitter:image:alt" content="' . self::escapeStoredText($title) . '">' . PHP_EOL;
		}
		return $output . self::structuredData($title, $description, $canonical, $image, $robots);
	}

	// DEPRECATED v3.0.0
	// Return the metatag <title> with a predefine structure
	public static function headTitle()
	{
		return self::metaTagTitle();
	}

	// DEPRECATED v3.0.0
	// Return the metatag <decription> with a predefine structure
	public static function headDescription()
	{
		return self::metaTagDescription();
	}

	/**
	 * Shared production-ready public <head> baseline for bundled themes.
	 * Themes provide only their local stylesheet list and whether they need
	 * Bootstrap; SEO, favicons and the Brendy design system stay centralized.
	 */
	public static function publicHead($styles = array(), $includeBootstrap = true)
	{
		$output  = self::charset('UTF-8');
		$output .= self::viewport('width=device-width, initial-scale=1, viewport-fit=cover');
		$output .= '<meta name="generator" content="' . self::escape(BRENDY_NAME) . '">' . PHP_EOL;
		$output .= self::metaTagTitle();
		$description = self::seoDescriptionText();
		$output .= self::renderMetaDescription($description);
		$output .= self::renderSeoHead($description);
		$output .= self::coreFavicon();

		$touchIcon = self::coreImage('favicon.png');
		if ($touchIcon !== '') {
			$output .= '<link rel="apple-touch-icon" href="' . self::escape($touchIcon) . '">' . PHP_EOL;
		}
		if ($includeBootstrap) $output .= self::cssBootstrap();
		if (!empty($styles)) $output .= self::css($styles);
        $output .= '<script defer src="' . self::escape(HTML_PATH_ROOT . 'jezgra/js/content-blocks.js?v=' . rawurlencode(BRENDY_BUILD)) . '"></script>' . PHP_EOL;
		return $output . self::brendyDesignSystem();
	}

}
