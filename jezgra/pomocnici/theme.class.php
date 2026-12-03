<?php defined('BRENDY') or die('Brendy CMS.');

require_once __DIR__.'/theme/design.trait.php';
require_once __DIR__.'/theme/seo.trait.php';

class Theme
{
	use BrendyThemeDesign, BrendyThemeSeo;

	private static function escapeStoredText($value)
	{
		$flags = ENT_QUOTES | ENT_SUBSTITUTE;
		if (defined('ENT_HTML5')) $flags |= ENT_HTML5;
		$value = is_scalar($value) ? (string)$value : '';
		return htmlspecialchars(html_entity_decode($value, $flags, CHARSET), $flags, CHARSET);
	}

	public static function escape($value)
	{
		return self::escapeStoredText($value);
	}

	// PHP truthiness treats the valid text value "0" as empty. Use one strict
	// rule across bundled themes whenever optional user text is rendered.
	public static function hasText($value)
	{
		return is_scalar($value) && trim((string)$value) !== '';
	}

	private static function safeRelativeAsset($file, $extension = '')
	{
		if (!is_string($file) || $file === '' || strlen($file) > 255 || preg_match('/[\x00-\x1F\x7F]/', $file)) return false;
		if ($file[0] === '/' || strpos($file, '\\') !== false || strpos($file, '//') !== false) return false;
		$segments = explode('/', $file);
		foreach ($segments as $segment) {
			if ($segment === '' || $segment === '.' || $segment === '..' || preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,127}$/D', $segment) !== 1) return false;
		}
		if ($extension !== '') {
			$extension = ltrim(strtolower((string)$extension), '.');
			if ($extension === '' || strtolower(pathinfo($file, PATHINFO_EXTENSION)) !== $extension) return false;
		}
		return true;
	}

	private static function scriptAttributes($attributes)
	{
		if (!is_string($attributes)) return '';
		$allowed = array('async', 'defer', 'nomodule', 'type="module"', "type='module'");
		$tokens = preg_split('/\s+/', trim($attributes));
		if (!is_array($tokens)) return '';
		$safe = array();
		foreach (array_slice($tokens, 0, 5) as $token) {
			if ($token === '') continue;
			if (!in_array($token, $allowed, true)) return '';
			if (!in_array($token, $safe, true)) $safe[] = $token;
		}
		return implode(' ', $safe);
	}

	public static function socialNetworks()
	{
		global $site;
		$socialNetworks = array(
			'github' => 'Github',
			'gitlab' => 'GitLab',
			'twitter' => 'Twitter',
			'facebook' => 'Facebook',
			'instagram' => 'Instagram',
			'codepen' => 'Codepen',
			'linkedin' => 'Linkedin',
			'xing' => 'Xing',
			'telegram' => 'Telegram',
			'mastodon' => 'Mastodon',
			'vk' => 'VK',
			'dribbble' => 'Dribbble',
			'youtube' => 'Youtube',
			'bluesky' => 'Bluesky'
		);

		foreach ($socialNetworks as $key => $label) {
			$value = $site->{$key}();
			if (!is_string($value) || self::safePublicUrl($value) === '') {
				unset($socialNetworks[$key]);
			}
		}
		return $socialNetworks;
	}

	public static function socialIcon($network)
	{
		$icons = array(
			'github' => 'bi-github', 'gitlab' => 'bi-code-slash', 'twitter' => 'bi-twitter',
			'facebook' => 'bi-facebook', 'instagram' => 'bi-instagram', 'codepen' => 'bi-code-slash',
			'linkedin' => 'bi-linkedin', 'telegram' => 'bi-telegram', 'mastodon' => 'bi-chat-dots',
			'youtube' => 'bi-youtube', 'dribbble' => 'bi-circle', 'bluesky' => 'bi-cloud',
			'xing' => 'bi-people', 'vk' => 'bi-chat-dots'
		);
		return is_string($network) && isset($icons[$network]) ? $icons[$network] : 'bi-link-45deg';
	}

	public static function title()
	{
		global $site;
		return $site->title();
	}

	public static function description()
	{
		global $site;
		return $site->description();
	}

	public static function slogan()
	{
		global $site;
		return $site->slogan();
	}

	public static function footer()
	{
		global $site;
		return $site->footer();
	}

	public static function lang()
	{
		global $language;
		return $language->currentLanguageShortVersion();
	}


	public static function sitemapUrl()
	{
		if (pluginActivated('BrendyPluginSitemap')) {
			return DOMAIN_BASE . 'sitemap.xml';
		}
		return false;
	}

	// Returns the absolute URL of the site
	// Ex. https://example.com the method returns https://example.com/
	// Ex. https://example.com/brendy/ returns https://example.com/brendy/
	public static function siteUrl()
	{
		return DOMAIN_BASE;
	}

	// Returns the absolute URL of admin panel
	// Ex. https://example.com/admin/ the method returns https://example.com/admin/
	// Ex. https://example.com/brendy/admin/ returns https://example.com/brendy/admin/
	public static function adminUrl()
	{
		return DOMAIN_ADMIN;
	}

	private static function safeCssClassList($classes, $fallback = '')
	{
		$tokens = is_string($classes) ? preg_split('/\s+/', trim($classes)) : array();
		$safe = array();
		if (is_array($tokens)) {
			foreach (array_slice($tokens, 0, 40) as $token) {
				if (is_string($token) && preg_match('/^[A-Za-z][A-Za-z0-9_-]{0,63}$/D', $token) === 1) $safe[] = $token;
			}
		}
		if (empty($safe) && is_string($fallback) && preg_match('/^[A-Za-z][A-Za-z0-9_-]{0,63}$/D', $fallback) === 1) $safe[] = $fallback;
		return implode(' ', array_values(array_unique($safe)));
	}

	public static function emptyState($labelKey = 'No pages found', $icon = 'bi-inbox', $classes = 'mt-4')
	{
		global $L;
		$icon = is_string($icon) && preg_match('/^bi-[a-z0-9-]{1,50}$/D', $icon) === 1 ? $icon : 'bi-inbox';
		$classes = self::safeCssClassList('brendy-empty-state ' . (is_string($classes) ? $classes : ''), 'brendy-empty-state');
		$label = is_object($L) ? $L->get(is_string($labelKey) ? $labelKey : 'No pages found') : (string)$labelKey;
		return '<div class="' . self::escape($classes) . '"><i class="bi ' . self::escape($icon) . '" aria-hidden="true"></i><span>' .
			self::escape($label) . '</span></div>' . PHP_EOL;
	}

	/** Shared paginator state so themes only own presentation markup. */
	public static function pagerData()
	{
		$total = max(1, (int)Paginator::numberOfPages());
		$current = max(1, min($total, (int)Paginator::currentPage()));
		$previousUrl = Paginator::showPrev() ? Paginator::previousPageUrl() : '';
		$nextUrl = Paginator::showNext() ? Paginator::nextPageUrl() : '';
		return array(
			'visible' => $total > 1,
			'current' => $current,
			'total' => $total,
			'hasPrevious' => is_string($previousUrl) && $previousUrl !== '',
			'previousUrl' => is_string($previousUrl) ? $previousUrl : '',
			'hasNext' => is_string($nextUrl) && $nextUrl !== '',
			'nextUrl' => is_string($nextUrl) ? $nextUrl : ''
		);
	}

	public static function pagination($classes = 'mt-5')
	{
		if (!class_exists('Paginator') || Paginator::numberOfPages() <= 1) return '';
		$classes = self::safeCssClassList($classes);
		$attr = $classes !== '' ? ' class="' . self::escape($classes) . '"' : '';
		return '<div' . $attr . '>' . Paginator::bootstrap_html() . '</div>' . PHP_EOL;
	}

	/** Shared taxonomy renderer; bundled themes provide classes, not duplicate loops. */
	public static function taxonomy($pageObject, $options = array())
	{
		if (!is_object($pageObject) || !method_exists($pageObject, 'tags') || !method_exists($pageObject, 'categoryKey')) return '';
		$options = is_array($options) ? $options : array();
		$wrapperClass = self::safeCssClassList(isset($options['wrapperClass']) ? $options['wrapperClass'] : 'post-taxonomy mt-3');
		$wrapperTag = isset($options['wrapperTag']) && in_array($options['wrapperTag'], array('div', 'footer', 'nav'), true) ? $options['wrapperTag'] : 'div';
		$categoryClass = self::safeCssClassList(isset($options['categoryClass']) ? $options['categoryClass'] : 'taxonomy-badge taxonomy-category');
		$tagClass = self::safeCssClassList(isset($options['tagClass']) ? $options['tagClass'] : 'taxonomy-badge taxonomy-tag');
		$categoryIcon = isset($options['categoryIcon']) && is_string($options['categoryIcon']) && preg_match('/^bi-[a-z0-9-]{1,50}$/D', $options['categoryIcon']) === 1 ? $options['categoryIcon'] : '';
		$tagIcon = isset($options['tagIcon']) && is_string($options['tagIcon']) && preg_match('/^bi-[a-z0-9-]{1,50}$/D', $options['tagIcon']) === 1 ? $options['tagIcon'] : '';
		$tagPrefix = isset($options['tagPrefix']) && is_scalar($options['tagPrefix']) ? mb_substr((string)$options['tagPrefix'], 0, 4, CHARSET) : '';
		$showCategory = !array_key_exists('showCategory', $options) || $options['showCategory'] !== false;
		$showTags = !array_key_exists('showTags', $options) || $options['showTags'] !== false;
		$tags = $showTags ? $pageObject->tags(true) : array();
		$tags = is_array($tags) ? $tags : array();
		$categoryKey = $showCategory ? $pageObject->categoryKey() : false;
		$hasCategory = is_string($categoryKey) && $categoryKey !== '';
		if (empty($tags) && !$hasCategory) return '';
		$out = '<' . $wrapperTag . ($wrapperClass !== '' ? ' class="' . self::escape($wrapperClass) . '"' : '') . '>';
		if ($hasCategory && method_exists($pageObject, 'categoryPermalink') && method_exists($pageObject, 'category')) {
			$out .= '<a' . ($categoryClass !== '' ? ' class="' . self::escape($categoryClass) . '"' : '') . ' href="' . self::escape($pageObject->categoryPermalink()) . '">';
			if ($categoryIcon !== '') $out .= '<i class="bi ' . self::escape($categoryIcon) . '" aria-hidden="true"></i> ';
			$out .= self::escape($pageObject->category()) . '</a>';
		}
		$count = 0;
		foreach ($tags as $tagKey => $tagName) {
			if (++$count > 100 || !is_scalar($tagKey) || !is_scalar($tagName)) continue;
			$out .= '<a' . ($tagClass !== '' ? ' class="' . self::escape($tagClass) . '"' : '') . ' href="' . self::escape(DOMAIN_TAGS . rawurlencode((string)$tagKey)) . '">';
			if ($tagIcon !== '') $out .= '<i class="bi ' . self::escape($tagIcon) . '" aria-hidden="true"></i> ';
			$out .= self::escape($tagPrefix . (string)$tagName) . '</a>';
		}
		return $out . '</' . $wrapperTag . '>' . PHP_EOL;
	}

	/** Shared, side-effect-free search context for themes. */
	public static function searchContext()
	{
		$context = array(
			'active' => false,
			'action' => defined('DOMAIN_BASE') ? DOMAIN_BASE . 'search/' : '',
			'minChars' => 3,
			'term' => '',
			'resultCount' => null
		);
		if (!function_exists('pluginActivated') || !pluginActivated('BrendyPluginSearch') || !function_exists('getPlugin')) return $context;
		try {
			$plugin = getPlugin('BrendyPluginSearch');
			if (!is_object($plugin)) return $context;
			$minimum = method_exists($plugin, 'getValue') ? (int)$plugin->getValue('minChars') : 3;
			$context['minChars'] = max(1, min(100, $minimum));
			if (method_exists($plugin, 'getSearchTerm')) {
				$term = $plugin->getSearchTerm();
				if (is_string($term) && strlen($term) <= 2000 && preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $term) !== 1) $context['term'] = $term;
			}
			if (method_exists($plugin, 'getResultCount')) {
				$count = $plugin->getResultCount();
				if (is_int($count) || (is_string($count) && preg_match('/^[0-9]{1,10}$/D', $count) === 1)) $context['resultCount'] = max(0, (int)$count);
			}
			$context['active'] = true;
		} catch (Throwable $e) {
			if (class_exists('Log')) Log::set(__METHOD__ . LOG_SEP . substr((string)$e->getMessage(), 0, 300), LOG_TYPE_ERROR);
		}
		return $context;
	}


	/** Safely include one PHP partial from the active theme while exposing the usual theme globals. */
	public static function includePartial($filename)
	{
		global $site, $page, $content, $url, $L, $language, $themePlugin, $WHERE_AM_I;
		if (!is_string($filename) || $filename !== basename($filename) ||
			preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,127}\.php$/D', $filename) !== 1) return false;
		$path = THEME_DIR_PHP . $filename;
		if (!is_file($path) || is_link($path) || !is_readable($path)) return false;
		$root = realpath(THEME_DIR_PHP);
		$real = realpath($path);
		if (!is_string($root) || !is_string($real) || strpos($real, $root . DS) !== 0) return false;
		include($real);
		return true;
	}

	public static function includeCurrentContent($notFoundTemplate = '')
	{
		global $WHERE_AM_I, $url;
		if (is_string($notFoundTemplate) && $notFoundTemplate !== '' && is_object($url) && method_exists($url, 'notFound') && $url->notFound()) {
			return self::includePartial($notFoundTemplate);
		}
		return self::includePartial($WHERE_AM_I === 'page' ? 'stranica.php' : 'naslovnica.php');
	}

	public static function archiveHeading($className = 'brendy-visually-hidden')
	{
		$className = is_string($className) && preg_match('/^[A-Za-z][A-Za-z0-9_-]{0,63}$/D', $className) === 1
			? $className : 'brendy-visually-hidden';
		return '<h1 class="' . self::escape($className) . '">' . self::escape(self::seoTitleText()) . '</h1>' . PHP_EOL;
	}

	/** Standardized product signature used by bundled themes and the frontend fallback. */
	public static function brandSignature($tag = 'span', $className = '', $linkClass = '')
	{
		$tag = is_string($tag) && in_array(strtolower($tag), array('span', 'p', 'div'), true)
			? strtolower($tag) : 'span';
		$className = is_string($className) && strlen($className) <= 500 &&
			preg_match('/[\x00-\x1F\x7F]/', $className) !== 1 ? trim($className) : '';
		$linkClass = is_string($linkClass) && strlen($linkClass) <= 500 &&
			preg_match('/[\x00-\x1F\x7F]/', $linkClass) !== 1 ? trim($linkClass) : '';
		$classAttribute = $className === '' ? '' : ' class="' . self::escape($className) . '"';
		$linkClassAttribute = $linkClass === '' ? '' : ' class="' . self::escape($linkClass) . '"';
		$name = defined('BRENDY_NAME') ? BRENDY_NAME : 'Brendy CMS';
		$website = defined('BRENDY_WEBSITE') ? BRENDY_WEBSITE : 'https://brendigo.com';
		return '<' . $tag . $classAttribute . ' data-brendy-brand-signature>' . self::escape($name) .
			' · <a href="' . self::escape($website) . '" target="_blank" rel="noopener noreferrer"' .
			$linkClassAttribute . '>Brendigo</a></' . $tag . '>';
	}

	public static function skipLink($target = 'main-content')
	{
		global $L;
		$target = is_string($target) && preg_match('/^[A-Za-z][A-Za-z0-9_-]{0,63}$/D', $target) === 1
			? $target : 'main-content';
		$label = is_object($L) ? $L->get('Skip to main content') : 'Skip to main content';
		return '<a class="brendy-skip-link" href="#' . self::escape($target) . '">' . self::escape($label) . '</a>' . PHP_EOL;
	}

	/** Render sidebar plugins as a theme-neutral responsive region. */
	public static function pluginRegion($className = '')
	{
		global $plugins, $L;
		if (!isset($plugins['siteSidebar']) || !is_array($plugins['siteSidebar']) || empty($plugins['siteSidebar'])) return '';
		$tokens = array();
		if (is_string($className)) {
			foreach (preg_split('/\s+/', trim($className)) ?: array() as $token) {
				if (preg_match('/^[A-Za-z][A-Za-z0-9_-]{0,63}$/D', $token) === 1) $tokens[] = $token;
			}
		}
		$classes = trim('brendy-plugin-region ' . implode(' ', array_slice(array_unique($tokens), 0, 10)));

		ob_start();
		try {
			self::plugins('siteSidebar');
			$content = ob_get_clean();
		} catch (Throwable $e) {
			ob_end_clean();
			Log::set(__METHOD__ . LOG_SEP . substr((string)$e->getMessage(), 0, 500), LOG_TYPE_ERROR);
			return '';
		}
		if (!is_string($content) || trim($content) === '') return '';
		$label = is_object($L) ? $L->get('Plugins') : 'Plugins';
		return '<aside class="' . self::escape($classes) . '" aria-label="' . self::escape($label) . '">' .
			'<div class="brendy-plugin-region__grid">' . $content . '</div></aside>' . PHP_EOL;
	}

	public static function publicScripts($themeScripts = array(), $includeBootstrap = true)
	{
		if (!is_array($themeScripts)) $themeScripts = array($themeScripts);
		$output = '';
		if ($includeBootstrap) {
			$output .= self::jquery();
			$output .= self::jsBootstrap();
		}
		foreach (array_slice($themeScripts, 0, 20) as $script) {
			if (!is_string($script) || preg_match('#^(?!/)(?!.*(?:^|/)\.{1,2}(?:/|$))[A-Za-z0-9][A-Za-z0-9._/-]{0,254}\.js$#D', $script) !== 1) continue;
			$output .= self::js($script, DOMAIN_THEME, 'defer');
		}
		return $output . self::brendyFrontendScripts();
	}

	public static function charset($charset)
	{
		$charset = is_string($charset) && preg_match('/^[A-Za-z0-9._-]{1,40}$/D', $charset) === 1 ? $charset : 'UTF-8';
		return '<meta charset="' . htmlspecialchars($charset, ENT_QUOTES | ENT_SUBSTITUTE, CHARSET) . '">' . PHP_EOL;
	}

	public static function viewport($content)
	{
		return '<meta name="viewport" content="' . htmlspecialchars(is_scalar($content) ? (string)$content : '', ENT_QUOTES | ENT_SUBSTITUTE, CHARSET) . '">' . PHP_EOL;
	}

	public static function src($file, $base = DOMAIN_THEME)
	{
		if (!self::safeRelativeAsset($file) || !is_string($base) || $base === '' ||
			preg_match('/[\x00-\x1F\x7F]/', $base)) return '';
		return htmlspecialchars($base . $file, ENT_QUOTES | ENT_SUBSTITUTE, CHARSET);
	}

	public static function css($files, $base = DOMAIN_THEME)
	{
		if (!is_array($files)) {
			$files = array($files);
		}

		$links = '';
		foreach (array_slice($files, 0, 100) as $file) {
			if (!self::safeRelativeAsset($file, 'css') || !is_string($base) || $base === '' || preg_match('/[\x00-\x1F\x7F]/', $base)) continue;
			$url = htmlspecialchars($base . $file . '?version=' . rawurlencode(BRENDY_BUILD), ENT_QUOTES | ENT_SUBSTITUTE, CHARSET);
			$links .= '<link rel="stylesheet" type="text/css" href="' . $url . '">' . PHP_EOL;
		}

		return $links;
	}

	public static function javascript($files, $base = DOMAIN_THEME, $attributes = '')
	{
		if (!is_array($files)) {
			$files = array($files);
		}

		$scripts = '';
		$attributes = self::scriptAttributes($attributes);
		$attributePrefix = $attributes === '' ? '' : $attributes . ' ';
		foreach (array_slice($files, 0, 100) as $file) {
			if (!self::safeRelativeAsset($file, 'js') || !is_string($base) || $base === '' || preg_match('/[\x00-\x1F\x7F]/', $base)) continue;
			$url = htmlspecialchars($base . $file . '?version=' . rawurlencode(BRENDY_BUILD), ENT_QUOTES | ENT_SUBSTITUTE, CHARSET);
			$scripts .= '<script ' . $attributePrefix . 'src="' . $url . '"></script>' . PHP_EOL;
		}

		return $scripts;
	}

	public static function js($files, $base = DOMAIN_THEME, $attributes = '')
	{
		return self::javascript($files, $base, $attributes);
	}

	/**
	 * Execute a page hook with an explicit Page context and restore the previous
	 * global afterwards. Listing themes must not leak the last iterated item into
	 * later plugin hooks or the footer.
	 */
	public static function isCurrentPage($candidate)
	{
		global $page;
		if (!is_object($page) || !is_object($candidate) ||
			!is_callable(array($page, 'key')) || !is_callable(array($candidate, 'key'))) return false;
		$currentKey = $page->key();
		$candidateKey = $candidate->key();
		return is_string($currentKey) && is_string($candidateKey) && $currentKey !== '' && $currentKey === $candidateKey;
	}

	public static function pageHook($type, $pageObject)
	{
		if (!in_array($type, array('pageBegin', 'pageEnd'), true) || !is_object($pageObject)) return false;
		$hadPage = array_key_exists('page', $GLOBALS);
		$previousPage = $hadPage ? $GLOBALS['page'] : null;
		$GLOBALS['page'] = $pageObject;
		try {
			return self::plugins($type);
		} finally {
			if ($hadPage) $GLOBALS['page'] = $previousPage;
			else unset($GLOBALS['page']);
		}
	}

	public static function plugins($type, $args = array())
	{
		global $plugins;
		if (!is_string($type) || preg_match('/^[A-Za-z][A-Za-z0-9_]{0,63}$/D', $type) !== 1 ||
			!isset($plugins[$type]) || !is_array($plugins[$type]) || !is_array($args)) return false;
		$hookArgs = array_slice($args, 0, 20);
		$lifecycleHooks = array('afterPageCreate', 'afterPageModify', 'afterPageDelete',
			'afterCategoryCreate', 'afterCategoryModify', 'afterCategoryDelete', 'afterSettingsModify');
		$discardOutput = in_array($type, $lifecycleHooks, true);
		foreach (array_slice($plugins[$type], 0, 1000) as $plugin) {
			if (!is_object($plugin) || !is_callable(array($plugin, $type))) continue;
			$bufferLevel = ob_get_level();
			$buffering = false;
			if ($discardOutput) {
				ob_start();
				$buffering = true;
			}
			try {
				$result = $plugin->{$type}(...$hookArgs);
			} catch (Throwable $e) {
				if ($buffering) {
					while (ob_get_level() > $bufferLevel) @ob_end_clean();
				}
				// A broken extension hook must not take down the complete public/admin
				// response. Core authorization/security never depends on plugin hooks;
				// log the failure and let the remaining extensions continue.
				$className = get_class($plugin);
				Log::set(__METHOD__ . LOG_SEP . $type . LOG_SEP . $className . LOG_SEP .
					substr((string)$e->getMessage(), 0, 500), LOG_TYPE_ERROR);
				continue;
			}
			if ($buffering) {
				$unexpected = '';
				while (ob_get_level() > $bufferLevel) {
					$chunk = ob_get_clean();
					if (is_string($chunk)) $unexpected = $chunk . $unexpected;
				}
				if ($unexpected !== '') {
					Log::set(__METHOD__ . LOG_SEP . $type . LOG_SEP . get_class($plugin) .
						LOG_SEP . 'Discarded unexpected lifecycle hook output.', LOG_TYPE_WARN);
				}
				continue;
			}
			// Only strings are renderable hook output. Boolean/integer return values are
			// lifecycle status signals and must never leak into HTML/JSON responses.
			if (is_string($result)) echo $result;
		}
		return true;
	}

	public static function coreImage($file)
	{
		if (!is_string($file) || $file === '' || basename($file) !== $file ||
			preg_match('/[\x00-\x1F\x7F]/', $file) === 1 || !defined('DOMAIN_CORE_IMG')) return '';
		$path = PATH_ROOT . 'jezgra' . DS . 'img' . DS . $file;
		if (!is_file($path) || is_link($path)) return '';
		return DOMAIN_CORE_IMG . rawurlencode($file) . '?version=' . rawurlencode((string)BRENDY_BUILD);
	}

	public static function coreFavicon($typeIcon = 'image/png')
	{
		$typeIcon = is_string($typeIcon) && preg_match('#^[A-Za-z0-9.+-]+/[A-Za-z0-9.+-]+$#D', $typeIcon)
			? $typeIcon : 'image/png';
		$url = self::coreImage('favicon.png');
		if ($url === '') return '';
		return '<link rel="icon" href="' . self::escape($url) . '" type="' . self::escape($typeIcon) . '">' . PHP_EOL;
	}

	public static function favicon($file = 'favicon.png', $typeIcon = 'image/png')
	{
		$file = self::safeRelativeAsset($file) ? $file : '';
		if ($file === '') return '';
		$typeIcon = is_string($typeIcon) && preg_match('#^[A-Za-z0-9.+-]+/[A-Za-z0-9.+-]+$#D', $typeIcon) ? $typeIcon : 'image/png';
		$url = DOMAIN_THEME . $file . '?version=' . rawurlencode((string)BRENDY_BUILD);
		return '<link rel="icon" href="' . htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, CHARSET) .
			'" type="' . htmlspecialchars($typeIcon, ENT_QUOTES | ENT_SUBSTITUTE, CHARSET) . '">' . PHP_EOL;
	}

	public static function keywords($keywords)
	{
		if (is_array($keywords)) {
			$keywords = implode(',', $keywords);
		}
		return '<meta name="keywords" content="' . self::escapeStoredText($keywords) . '">' . PHP_EOL;
	}

	public static function jquery()
	{
		return '<script src="' . DOMAIN_CORE_JS . 'jquery.min.js?version=' . BRENDY_BUILD . '"></script>' . PHP_EOL;
	}

	public static function jsBootstrap($attributes = '')
	{
		$attributes = self::scriptAttributes($attributes);
		$attributePrefix = $attributes === '' ? '' : $attributes . ' ';
		return '<script ' . $attributePrefix . 'src="' . DOMAIN_CORE_JS . 'bootstrap.bundle.min.js?version=' . rawurlencode(BRENDY_BUILD) . '"></script>' . PHP_EOL;
	}

	public static function cssBootstrap()
	{
		return '<link rel="stylesheet" type="text/css" href="' . DOMAIN_CORE_CSS . 'bootstrap.min.css?version=' . BRENDY_BUILD . '">' . PHP_EOL . '<link rel="stylesheet" href="' . DOMAIN_CORE_CSS . 'brendy-bootstrap-compat.css?version=' . BRENDY_BUILD . '">' . PHP_EOL;
	}

	public static function cssBootstrapIcons()
	{
		// https://icons.getbootstrap.com/
		return '<link rel="stylesheet" type="text/css" href="' . DOMAIN_CORE_CSS . 'bootstrap-icons/bootstrap-icons.css?version=' . BRENDY_BUILD . '">' . PHP_EOL . '<link rel="stylesheet" href="' . DOMAIN_CORE_CSS . 'bootstrap-icons/brendy-compat.css?version=' . BRENDY_BUILD . '">' . PHP_EOL;
	}

	public static function jsSortable($attributes = '')
	{
		// Public legacy-compatible sortable helper backed by Brendy's native adapter.
		$attributes = self::scriptAttributes($attributes);
		$attributePrefix = $attributes === '' ? '' : $attributes . ' ';
		return '<script ' . $attributePrefix . 'src="' . DOMAIN_CORE_JS . 'jquery.sortable.min.js?version=' . rawurlencode(BRENDY_BUILD) . '"></script>' . PHP_EOL;
	}
}
