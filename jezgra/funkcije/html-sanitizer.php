<?php defined('BRENDY') or die('Brendy CMS.');
/**
 * Sanitizira HTML sadržaj prije javnog prikaza.
 *
 * Brendy namjerno pohranjuje izvorni sadržaj radi uređivanja, ali javni prikaz
 * prolazi kroz strogi allowlist. Time se blokiraju script/iframe/object/embed,
 * event-handler atributi, javascript/data URL-ovi i opasan inline CSS.
 */
function brendySanitizeContentHtml($html)
{
	if (!is_string($html) || $html === '') return '';
	if (strlen($html) > BRENDY_MAX_CONTENT_BYTES) {
		Log::set(__FUNCTION__ . LOG_SEP . 'Content exceeds the configured rendering limit.', LOG_TYPE_ERROR);
		return '';
	}

	static $cache = array();
	$cacheKey = hash('sha256', $html);
	if (isset($cache[$cacheKey])) return $cache[$cacheKey];

	// ext-dom is mandatory in the installer. Keep a fail-closed fallback for
	// installations where the module is removed after setup.
	if (!class_exists('DOMDocument')) {
		$safe = nl2br(htmlspecialchars(strip_tags($html), ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, CHARSET));
		Log::set(__FUNCTION__ . LOG_SEP . 'DOM extension unavailable; rendered content as plain text.', LOG_TYPE_ERROR);
		return $safe;
	}

	$allowedTags = array_fill_keys(array(
		'p','br','h1','h2','h3','h4','h5','h6','strong','b','em','i','u','s','del','ins',
		'blockquote','ul','ol','li','a','img','figure','figcaption','table','thead','tbody',
		'tfoot','tr','th','td','hr','pre','code','span','div','sup','sub','mark','small',
		'kbd','samp','var','section','article','aside','header','footer','main','details','summary','time','video','audio'
	), true);
	$dropWithChildren = array_fill_keys(array(
		'script','style','iframe','object','embed','form','input','button','textarea','select','option',
		'meta','link','base','svg','math','template','canvas','applet','frameset','frame'
	), true);

	$dom = new DOMDocument('1.0', 'UTF-8');
	$previous = libxml_use_internal_errors(true);
	$loaded = $dom->loadHTML(
		'<!DOCTYPE html><html><head><meta charset="utf-8"></head><body>' . $html . '</body></html>',
		LIBXML_NONET | LIBXML_COMPACT
	);
	libxml_clear_errors();
	libxml_use_internal_errors($previous);
	if (!$loaded) {
		return nl2br(htmlspecialchars(strip_tags($html), ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, CHARSET));
	}

	$sanitizeNode = function ($node) use (&$sanitizeNode, $allowedTags, $dropWithChildren, $dom) {
		if ($node instanceof DOMComment) {
			if (trim($node->nodeValue) !== 'pagebreak') {
				$node->parentNode && $node->parentNode->removeChild($node);
			}
			return;
		}
		if ($node instanceof DOMProcessingInstruction) {
			$node->parentNode && $node->parentNode->removeChild($node);
			return;
		}
		if (!($node instanceof DOMElement)) {
			if ($node->hasChildNodes()) {
				foreach (iterator_to_array($node->childNodes) as $child) $sanitizeNode($child);
			}
			return;
		}

		$tag = strtolower($node->tagName);
		if (isset($dropWithChildren[$tag])) {
			$node->parentNode && $node->parentNode->removeChild($node);
			return;
		}
		if (!isset($allowedTags[$tag])) {
			$parent = $node->parentNode;
			if (!$parent) return;
			foreach (iterator_to_array($node->childNodes) as $child) {
				$sanitizeNode($child);
				if ($child->parentNode === $node) $parent->insertBefore($child, $node);
			}
			$parent->removeChild($node);
			return;
		}

		foreach (iterator_to_array($node->attributes) as $attribute) {
			$name = strtolower($attribute->name);
			$value = (string)$attribute->value;
			$keep = false;
			$clean = $value;

			if (strpos($name, 'on') === 0 || strpos($name, 'xmlns') === 0 || strpos($name, 'xlink') === 0) {
				$keep = false;
			} elseif ($name === 'class') {
				$tokens = preg_split('/\s+/', trim($value));
				$tokens = array_values(array_filter(array_slice($tokens ?: array(), 0, 24), static function ($token) {
					return is_string($token) && preg_match('/^[A-Za-z0-9_-]{1,80}$/D', $token) === 1;
				}));
				$clean = implode(' ', $tokens);
				$keep = ($clean !== '');
			} elseif ($name === 'title' || $name === 'alt') {
				$clean = mb_substr($value, 0, 1000, CHARSET);
				$keep = true;
			} elseif ($name === 'dir') {
				$clean = strtolower(trim($value));
				$keep = in_array($clean, array('ltr','rtl','auto'), true);
			} elseif ($name === 'lang') {
				$clean = trim($value);
				$keep = preg_match('/^[A-Za-z]{2,8}(?:-[A-Za-z0-9]{1,8}){0,4}$/D', $clean) === 1;
			} elseif ($name === 'role' || preg_match('/^aria-[a-z0-9-]{1,40}$/D', $name) === 1) {
				$clean = mb_substr(trim($value), 0, 500, CHARSET);
				$keep = ($clean !== '');
			} elseif ($name === 'style') {
				$clean = brendySanitizeInlineStyle($value);
				$keep = ($clean !== '');
			} elseif ($tag === 'a' && $name === 'href') {
				$clean = brendySanitizeContentUrl($value, false);
				$keep = ($clean !== false);
			} elseif ($tag === 'a' && $name === 'target') {
				$clean = strtolower(trim($value));
				$keep = in_array($clean, array('_blank','_self'), true);
			} elseif ($tag === 'a' && $name === 'rel') {
				$tokens = preg_split('/\s+/', strtolower(trim($value)));
				$tokens = array_values(array_unique(array_intersect($tokens ?: array(), array('noopener','noreferrer','nofollow','ugc','sponsored'))));
				$clean = implode(' ', $tokens);
				$keep = ($clean !== '');
			} elseif (in_array($tag, array('video','audio'), true) && $name === 'src') {
                $clean = brendySanitizeContentUrl($value, true);
                $keep = $clean !== false && $clean[0] !== '#';
            } elseif (in_array($tag, array('video','audio'), true) && $name === 'controls') {
                $clean = 'controls'; $keep = true;
            } elseif (in_array($tag, array('video','audio'), true) && $name === 'preload') {
                $clean = 'none'; $keep = true;
            } elseif ($tag === 'video' && $name === 'playsinline') {
                $clean = 'playsinline'; $keep = true;
            } elseif ($tag === 'img' && $name === 'src') {
				$clean = brendySanitizeContentUrl($value, true);
				$keep = ($clean !== false);
			} elseif ($tag === 'img' && in_array($name, array('width','height'), true)) {
				$clean = trim($value);
				$keep = preg_match('/^[0-9]{1,5}$/D', $clean) === 1 && (int)$clean <= 20000;
			} elseif ($tag === 'img' && $name === 'loading') {
				$clean = strtolower(trim($value));
				$keep = in_array($clean, array('lazy','eager'), true);
			} elseif ($tag === 'img' && $name === 'decoding') {
				$clean = strtolower(trim($value));
				$keep = in_array($clean, array('async','sync','auto'), true);
			} elseif (in_array($tag, array('td','th'), true) && in_array($name, array('colspan','rowspan'), true)) {
				$clean = trim($value);
				$keep = preg_match('/^[1-9][0-9]{0,2}$/D', $clean) === 1 && (int)$clean <= 100;
			} elseif ($tag === 'th' && $name === 'scope') {
				$clean = strtolower(trim($value));
				$keep = in_array($clean, array('row','col','rowgroup','colgroup'), true);
			} elseif ($tag === 'ol' && $name === 'start') {
				$clean = trim($value);
				$keep = preg_match('/^-?[0-9]{1,9}$/D', $clean) === 1;
			} elseif ($tag === 'li' && $name === 'value') {
				$clean = trim($value);
				$keep = preg_match('/^-?[0-9]{1,9}$/D', $clean) === 1;
			} elseif ($tag === 'time' && $name === 'datetime') {
				$clean = trim($value);
				$keep = strlen($clean) <= 64 && preg_match('/^[0-9T:+.Z -]+$/D', $clean) === 1;
			}

			if ($keep) $node->setAttribute($name, $clean);
			else $node->removeAttributeNode($attribute);
		}

        if (in_array($tag, array('video','audio'), true)) {
            $node->setAttribute('controls','controls');
            $node->setAttribute('preload','none');
        }

		if ($tag === 'a' && strtolower($node->getAttribute('target')) === '_blank') {
			$rel = preg_split('/\s+/', strtolower(trim($node->getAttribute('rel')))) ?: array();
			$rel[] = 'noopener';
			$rel[] = 'noreferrer';
			$node->setAttribute('rel', implode(' ', array_values(array_unique(array_filter($rel)))));
		}

		foreach (iterator_to_array($node->childNodes) as $child) $sanitizeNode($child);
	};

	$body = $dom->getElementsByTagName('body')->item(0);
	if (!$body) return '';
	foreach (iterator_to_array($body->childNodes) as $child) $sanitizeNode($child);

	$output = '';
	foreach (iterator_to_array($body->childNodes) as $child) $output .= $dom->saveHTML($child);
	if (!is_string($output)) $output = '';

	if (count($cache) >= 64) $cache = array();
	$cache[$cacheKey] = $output;
	return $output;
}

function brendyIsSafeHttpUrl($url, $maxLength = 4096)
{
  if (!is_string($url)) return false;
  $maxLength = max(1, min(16384, (int)$maxLength));
  $url = trim(html_entity_decode($url, ENT_QUOTES | ENT_HTML5, CHARSET));
  if ($url === '' || strlen($url) > $maxLength || preg_match('/[\x00-\x20\x7F]/', $url) || strpos($url, '\\') !== false ||
      filter_var($url, FILTER_VALIDATE_URL) === false) return false;
  $parts = parse_url($url);
  return is_array($parts) && isset($parts['scheme'], $parts['host']) && $parts['host'] !== '' &&
    in_array(strtolower((string)$parts['scheme']), array('http', 'https'), true) &&
    !isset($parts['user']) && !isset($parts['pass']);
}

function brendySanitizeContentUrl($url, $imageSource = false)
{
	if (!is_string($url)) return false;
	$url = html_entity_decode(trim($url), ENT_QUOTES | ENT_HTML5, CHARSET);
	if ($url === '' || strlen($url) > 4096 || preg_match('/[\x00-\x20\x7F]/', $url) || strpos($url, '\\') !== false) return false;
	if (!$imageSource && $url[0] === '#') return $url;
	if (strpos($url, '//') === 0) return false;

	if (preg_match('/^([A-Za-z][A-Za-z0-9+.-]*):/', $url, $match) === 1) {
		$scheme = strtolower($match[1]);
		$allowed = $imageSource ? array('http','https') : array('http','https','mailto','tel');
		if (!in_array($scheme, $allowed, true)) return false;
		if (in_array($scheme, array('http','https'), true)) {
			$parts = parse_url($url);
			if (!is_array($parts) || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) return false;
		}
		return $url;
	}

	// Relative URLs are valid, but reject a colon before any slash/query/hash so
	// an unknown scheme cannot masquerade as a local path.
	$colon = strpos($url, ':');
	$slash = strcspn($url, '/?#');
	if ($colon !== false && $colon < $slash) return false;
	return $url;
}

function brendySanitizeInlineStyle($style)
{
	if (!is_string($style) || strlen($style) > 4096) return '';
	$allowed = array_fill_keys(array(
		'text-align','color','background-color','font-weight','font-style','text-decoration',
		'font-size','line-height','margin-left','margin-right','padding-left','padding-right'
	), true);
	$safe = array();
	foreach (array_slice(explode(';', $style), 0, 40) as $declaration) {
		$parts = explode(':', $declaration, 2);
		if (count($parts) !== 2) continue;
		$property = strtolower(trim($parts[0]));
		$value = trim($parts[1]);
		if (!isset($allowed[$property]) || $value === '' || strlen($value) > 200) continue;
		if (preg_match('/[\x00-\x1F\x7F<>\\\\]/', $value) || preg_match('/(?:url\s*\(|expression\s*\(|@import|javascript:|vbscript:|data:)/i', $value)) continue;
		if (preg_match('/^[#(),.%+\-\sA-Za-z0-9]+$/D', $value) !== 1) continue;
		$safe[] = $property . ': ' . $value;
	}
	return implode('; ', $safe);
}
