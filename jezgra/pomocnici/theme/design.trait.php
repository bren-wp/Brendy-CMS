<?php defined('BRENDY') or die('Brendy CMS.');

trait BrendyThemeDesign
{
	/**
	 * Shared, theme-neutral design layer used by every bundled Brendy theme.
	 * Values come from strictly validated Site fields before reaching CSS.
	 */
	public static function brendyDesignSystem()
	{
		global $site;

		$accent = $site->accentColor();
		if (!is_string($accent) || preg_match('/^#[0-9A-Fa-f]{6}$/D', $accent) !== 1) $accent = '#2563eb';
		$widths = array('compact' => '860px', 'wide' => '1180px', 'full' => '1440px');
		$contentWidth = $site->contentWidth();
		$width = isset($widths[$contentWidth]) ? $widths[$contentWidth] : $widths['wide'];
		$scales = array('compact' => '0.95', 'comfortable' => '1', 'large' => '1.075');
		$typography = $site->typographyScale();
		$fontScale = isset($scales[$typography]) ? $scales[$typography] : $scales['comfortable'];
		$radius = $site->roundedCards() ? '1rem' : '0.25rem';

		$output = '<meta name="application-name" content="' . self::escape(BRENDY_NAME) . '">' . PHP_EOL;
		$output .= '<meta name="theme-color" content="' . self::escapeStoredText($accent) . '">' . PHP_EOL;
		$output .= '<meta name="color-scheme" content="light dark">' . PHP_EOL;
		$output .= self::cssBootstrapIcons();
		$output .= '<link rel="stylesheet" type="text/css" href="' . DOMAIN_CORE_CSS .
			'brendy-theme.css?version=' . rawurlencode(BRENDY_BUILD) . '">' . PHP_EOL;
		$output .= '<style id="brendy-design-tokens">:root{' .
			'--brendy-accent:' . $accent . ';' .
			'--sadrzaj-width:' . $width . ';' .
			'--brendy-font-scale:' . $fontScale . ';' .
			'--brendy-card-radius:' . $radius .
			'}</style>' . PHP_EOL;
		return $output;
	}

	public static function brendyHtmlAttributes()
	{
		global $site;
		$scheme = $site->colorScheme();
		if (!in_array($scheme, array('auto', 'light', 'dark'), true)) $scheme = 'auto';
		return 'data-brendy-color-scheme="' . self::escapeStoredText($scheme) . '"';
	}

	public static function brendyBodyClass($classes = '')
	{
		global $site;
		$tokens = is_string($classes) ? preg_split('/\s+/', trim($classes)) : array();
		$safe = array('brendy-theme', $site->roundedCards() ? 'brendy-rounded' : 'brendy-square');
		$cardStyle = $site->cardStyle();
		if (!in_array($cardStyle, array('elevated', 'outlined', 'flat'), true)) $cardStyle = 'elevated';
		$animationLevel = $site->animationLevel();
		if (!in_array($animationLevel, array('full', 'subtle', 'off'), true)) $animationLevel = 'subtle';
		$typography = $site->typographyScale();
		if (!in_array($typography, array('compact', 'comfortable', 'large'), true)) $typography = 'comfortable';
		$safe[] = 'brendy-cards-' . $cardStyle;
		$safe[] = 'brendy-motion-' . $animationLevel;
		$safe[] = 'brendy-type-' . $typography;
		if (!$site->showPostMeta()) $safe[] = 'brendy-hide-post-meta';
		if (is_array($tokens)) {
			foreach (array_slice($tokens, 0, 30) as $token) {
				if (is_string($token) && preg_match('/^[A-Za-z][A-Za-z0-9_:.-]{0,95}$/D', $token) === 1) $safe[] = $token;
			}
		}
		return self::escapeStoredText(implode(' ', array_values(array_unique($safe))));
	}

	private static function readingProgressPreferences()
	{
		global $site;
		return array(
			'position' => $site->readingProgressPosition(),
			'height' => $site->readingProgressHeight(),
			'color' => $site->readingProgressColor()
		);
	}

	public static function brendyFrontendScripts()
	{
		global $site, $L;
		$config = array(
			'colorScheme' => $site->colorScheme(),
			'showReadingProgress' => $site->showReadingProgress(),
			'readingProgress' => self::readingProgressPreferences(),
			'showBackToTop' => $site->showBackToTop(),
			'lazyLoadImages' => $site->enableImageLazyLoading(),
			'animationLevel' => $site->animationLevel(),
			'labels' => array(
				'backToTop' => $L->g('Back to top'),
				'useLightTheme' => $L->g('Use light theme'),
				'useDarkTheme' => $L->g('Use dark theme'),
				'share' => $L->g('Share'),
				'copyLink' => $L->g('Copy link'),
				'linkCopied' => $L->g('Link copied'),
				'print' => $L->g('Print'),
				'searchMinimum' => $L->g('Please enter at least %d characters to search')
			)
		);
		$json = json_encode($config, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE |
			JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
		if (!is_string($json)) $json = '{}';
		return '<script type="application/json"' . brendyCspNonceAttribute() . ' id="brendy-frontend-config">' . $json . '</script>' . PHP_EOL .
			'<script defer src="' . DOMAIN_CORE_JS . 'brendy-theme.js?version=' . rawurlencode(BRENDY_BUILD) . '"></script>' . PHP_EOL;
	}

	public static function brendyArticleTools($page)
	{
		global $site, $L;
		if (!is_object($page) || !method_exists($page, 'permalink') ||
			(!$site->showArticleTools() && !$site->showReadingTime())) return '';

		$title = method_exists($page, 'title') ? $page->title() : '';
		$url = $page->permalink(true);
		$output = '<aside class="brendy-article-tools" aria-label="' . self::escapeStoredText($L->g('Article tools')) . '">';
		if ($site->showReadingTime() && method_exists($page, 'readingTime')) {
			$output .= '<span class="brendy-reading-time"><i class="bi bi-clock" aria-hidden="true"></i>' .
				self::escapeStoredText($page->readingTime()) . '</span>';
		}
		if ($site->showArticleTools()) {
			$output .= '<div class="brendy-article-tools__actions">';
			$output .= '<button type="button" data-brendy-share data-share-title="' . self::escapeStoredText($title) .
				'" data-share-url="' . self::escapeStoredText($url) . '"><i class="bi bi-share" aria-hidden="true"></i><span>' .
				self::escapeStoredText($L->g('Share')) . '</span></button>';
			$output .= '<button type="button" data-brendy-print><i class="bi bi-printer" aria-hidden="true"></i><span>' .
				self::escapeStoredText($L->g('Print')) . '</span></button>';
			$output .= '</div>';
		}
		return $output . '</aside>' . PHP_EOL;
	}

	public static function brendyRelatedContent($page, $limit = 3)
	{
		global $site, $L;
		if (!$site->showRelatedContent() || !is_object($page) || !method_exists($page, 'related')) return '';
		$limit = max(1, min(6, (int)$limit));
		try {
			$keys = $page->related();
		} catch (Throwable $e) {
			return '';
		}
		if (!is_array($keys) || empty($keys)) return '';

		$cards = '';
		foreach (array_slice($keys, 0, $limit) as $key) {
			if (!is_string($key) || $key === '') continue;
			try {
				$related = new Page($key);
			} catch (Throwable $e) {
				continue;
			}
			$relatedDescription = $related->description();
			$cards .= '<article class="brendy-related-card brendy-card">' .
				'<div class="brendy-related-card__icon"><i class="bi bi-file-earmark-text" aria-hidden="true"></i></div>' .
				'<div><h3><a href="' . self::escapeStoredText($related->permalink()) . '">' .
				self::escapeStoredText($related->title()) . '</a></h3>' .
				'<p class="brendy-meta"><i class="bi bi-calendar3" aria-hidden="true"></i>' .
				self::escapeStoredText($related->date()) . '</p>' .
				(self::hasText($relatedDescription) ? '<p>' . self::escapeStoredText($relatedDescription) . '</p>' : '') .
				'</div></article>';
		}
		if ($cards === '') return '';
		return '<section class="brendy-related" aria-labelledby="brendy-related-title">' .
			'<div class="brendy-section-heading"><i class="bi bi-link-45deg" aria-hidden="true"></i><h2 id="brendy-related-title">' .
			self::escapeStoredText($L->g('Related pages')) . '</h2></div><div class="brendy-related-grid">' .
			$cards . '</div></section>' . PHP_EOL;
	}

}
