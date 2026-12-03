<?php defined('BRENDY') or die('Brendy CMS.');
/*
| Validate uploaded extension PHP without executing it. TOKEN_PARSE asks PHP's
| own parser to reject syntax errors before any code is moved into dodaci/teme.
*/
function brendyParsePhpSourceFile($filename, $maxBytes = 8388608)
{
  if (!is_string($filename) || !is_int($maxBytes) || $maxBytes < 1 || $maxBytes > 16777216) return false;
  $source = Filesystem::readFileBounded($filename, $maxBytes, 1);
  if (!is_string($source) || strpos($source, "\0") !== false) return false;
  try {
    $tokens = token_get_all($source, TOKEN_PARSE);
  } catch (ParseError $e) {
    return false;
  }
  return array('source' => $source, 'tokens' => $tokens);
}

function brendyValidatePhpSourceFile($filename)
{
  return is_array(brendyParsePhpSourceFile($filename));
}

function brendyValidateExtensionPhpSecurity($filename, $maxBytes = 8388608, $expectedSha256 = null)
{
  $parsed = brendyParsePhpSourceFile($filename, $maxBytes);
  if (!is_array($parsed) || !isset($parsed['source'], $parsed['tokens']) ||
      !is_string($parsed['source']) || !is_array($parsed['tokens'])) return false;
  $source = $parsed['source'];
  $tokens = $parsed['tokens'];
  if ($expectedSha256 !== null) {
    if (!is_string($expectedSha256) || preg_match('/^[a-f0-9]{64}$/D', $expectedSha256) !== 1 ||
        !hash_equals($expectedSha256, hash('sha256', $source))) return false;
  }

  // Uploaded PHP must *enforce* a Brendy bootstrap guard as its first
  // executable statement. Merely mentioning defined('BRENDY') is insufficient:
  // a malicious archive could otherwise satisfy the scanner without stopping
  // direct execution. Accept the canonical `defined(...) or die/exit` form and
  // the equivalent `if (!defined(...)) exit/die` form.
  $significant = array();
  foreach ($tokens as $token) {
    if (is_array($token) && in_array($token[0], array(T_WHITESPACE, T_COMMENT, T_DOC_COMMENT, T_OPEN_TAG), true)) continue;
    $significant[] = $token;
    if (count($significant) >= 32) break;
  }
  $tokenId = function ($token) { return is_array($token) ? $token[0] : null; };
  $tokenText = function ($token) { return is_array($token) ? $token[1] : $token; };
  $isBrendyLiteral = function ($token) use ($tokenId, $tokenText) {
    return $tokenId($token) === T_CONSTANT_ENCAPSED_STRING && trim((string)$tokenText($token), "'\"") === 'BRENDY';
  };
  $guardOk = false;
  if (count($significant) >= 6 && $tokenId($significant[0]) === T_STRING &&
      strtolower((string)$tokenText($significant[0])) === 'defined' && $significant[1] === '(' &&
      $isBrendyLiteral($significant[2]) && $significant[3] === ')' &&
      in_array($tokenId($significant[4]), array(T_LOGICAL_OR, T_BOOLEAN_OR), true) &&
      $tokenId($significant[5]) === T_EXIT) {
    $guardOk = true;
  } elseif (count($significant) >= 10 && $tokenId($significant[0]) === T_IF && $significant[1] === '(' &&
      $significant[2] === '!' && $tokenId($significant[3]) === T_STRING &&
      strtolower((string)$tokenText($significant[3])) === 'defined' && $significant[4] === '(' &&
      $isBrendyLiteral($significant[5]) && $significant[6] === ')' && $significant[7] === ')') {
    // The exit must be the immediate body, not a nested conditional.
    $g = $significant[8] === '{' ? 9 : 8;
    $guardOk = isset($significant[$g]) && $tokenId($significant[$g]) === T_EXIT;
  }
  if (!$guardOk) return false;
  $blockedFunctions = array(
    'exec', 'shell_exec', 'system', 'passthru', 'proc_open', 'popen', 'pcntl_exec',
    'dl', 'assert', 'create_function', 'unserialize',
    // Prevent common indirection paths that can trivially bypass a scanner by
    // passing a blocked function name as data. Bundled extensions do not rely
    // on these dynamic invocation primitives.
    'call_user_func', 'call_user_func_array', 'forward_static_call', 'forward_static_call_array',
    'reflectionfunction', 'reflectionmethod'
  );
  // PHP 8 tokenizes namespaced/fully-qualified calls such as \exec() as
  // T_NAME_FULLY_QUALIFIED rather than T_STRING. Treat every callable-name
  // token form consistently or a leading backslash becomes a scanner bypass.
  $callableNameTokens = array(T_STRING);
  foreach (array('T_NAME_FULLY_QUALIFIED', 'T_NAME_QUALIFIED', 'T_NAME_RELATIVE') as $tokenConstant) {
    if (defined($tokenConstant)) $callableNameTokens[] = constant($tokenConstant);
  }
  $normalizeCallableName = static function ($raw) {
    if (!is_string($raw) || $raw === '') return '';
    $raw = strtolower(trim($raw, "\\"));
    $pos = strrpos($raw, '\\');
    return $pos === false ? $raw : substr($raw, $pos + 1);
  };
  $decodeStaticString = static function ($raw) {
    if (!is_string($raw) || strlen($raw) < 2) return false;
    $quote = $raw[0];
    if (($quote !== "'" && $quote !== '"') || substr($raw, -1) !== $quote) return false;
    $value = substr($raw, 1, -1);
    if ($quote === "'") return str_replace(array('\\\\', "\\'"), array('\\', "'"), $value);
    return stripcslashes($value);
  };
  $isIgnorableToken = static function ($token) {
    return is_array($token) && in_array($token[0], array(T_WHITESPACE, T_COMMENT, T_DOC_COMMENT), true);
  };
  $count = count($tokens);
  $nextSignificantIndex = static function ($tokens, $start, $count) use ($isIgnorableToken) {
    for ($index = $start; $index < $count; $index++) {
      if (!$isIgnorableToken($tokens[$index])) return $index;
    }
    return false;
  };
  // PHP control-flow blocks do not create variable scopes. Track static
  // blocked-callable assignments per function/method/closure scope instead of
  // per brace depth, otherwise an `if (...) { $fn = 'exec'; } $fn();` pattern
  // could lose its taint when the block closes. Once tainted, a variable stays
  // tainted for that function scope: branch-sensitive proof of a safe
  // reassignment is deliberately outside this lightweight scanner.
  $braceDepth = 0;
  $pendingFunctionScope = false;
  $functionScopes = array(array('depth' => 0, 'tainted' => array()));
  for ($i = 0; $i < $count; $i++) {
    $token = $tokens[$i];
    if (is_array($token) && $token[0] === T_FUNCTION) $pendingFunctionScope = true;
    if ($token === '{') {
      $braceDepth++;
      if ($pendingFunctionScope) {
        $functionScopes[] = array('depth' => $braceDepth, 'tainted' => array());
        $pendingFunctionScope = false;
      }
      continue;
    }
    if ($token === '}') {
      $last = count($functionScopes) - 1;
      if ($last > 0 && $functionScopes[$last]['depth'] === $braceDepth) array_pop($functionScopes);
      $braceDepth = max(0, $braceDepth - 1);
      continue;
    }
    if ($token === '`') return false;
    if (!is_array($token)) continue;

    // PHP allows strings and variables to be invoked directly as callables. A
    // blocked function name must not become executable merely by moving it from
    // a name token into a literal/variable (e.g. "exec"(...) or
    // $fn = "exec"; $fn(...)). Track only static assignments within the
    // current brace scope so ordinary closure variables remain compatible.
    if ($token[0] === T_CONSTANT_ENCAPSED_STRING) {
      $literal = $decodeStaticString($token[1]);
      $literalName = is_string($literal) ? $normalizeCallableName($literal) : '';
      if ($literalName !== '' && in_array($literalName, $blockedFunctions, true)) {
        $nextIndex = $nextSignificantIndex($tokens, $i + 1, $count);
        if ($nextIndex !== false && $tokens[$nextIndex] === '(') return false;
        if ($nextIndex !== false && $tokens[$nextIndex] === ')') {
          $afterParen = $nextSignificantIndex($tokens, $nextIndex + 1, $count);
          if ($afterParen !== false && $tokens[$afterParen] === '(') return false;
        }
      }
    }

    if ($token[0] === T_VARIABLE) {
      $variable = $token[1];
      $nextIndex = $nextSignificantIndex($tokens, $i + 1, $count);
      if ($nextIndex !== false && $tokens[$nextIndex] === '=') {
        $valueIndex = $nextSignificantIndex($tokens, $nextIndex + 1, $count);
        $tainted = false;
        if ($valueIndex !== false && is_array($tokens[$valueIndex])) {
          $valueToken = $tokens[$valueIndex];
          if ($valueToken[0] === T_CONSTANT_ENCAPSED_STRING) {
            $literal = $decodeStaticString($valueToken[1]);
            $literalName = is_string($literal) ? $normalizeCallableName($literal) : '';
            $tainted = $literalName !== '' && in_array($literalName, $blockedFunctions, true);
          } elseif ($valueToken[0] === T_VARIABLE) {
            $scopeIndex = count($functionScopes) - 1;
            $tainted = !empty($functionScopes[$scopeIndex]['tainted'][$valueToken[1]]);
          }
        }
        if ($tainted) {
          $scopeIndex = count($functionScopes) - 1;
          $functionScopes[$scopeIndex]['tainted'][$variable] = true;
        }
      } elseif ($nextIndex !== false && $tokens[$nextIndex] === '(') {
        $scopeIndex = count($functionScopes) - 1;
        if (!empty($functionScopes[$scopeIndex]['tainted'][$variable])) return false;
      }
    }
    if (defined('T_EVAL') && $token[0] === T_EVAL) return false;

    // Import aliases can hide a blocked global/class name from the later call
    // site (for example `use function exec as run; run(...)`). Reject imports
    // that mention a blocked callable name so aliases cannot bypass scanning.
    if ($token[0] === T_USE) {
      for ($j = $i + 1; $j < $count; $j++) {
        $next = $tokens[$j];
        if ($next === ';') break;
        if (!is_array($next) || !in_array($next[0], $callableNameTokens, true)) continue;
        $importedName = $normalizeCallableName($next[1]);
        if (in_array($importedName, $blockedFunctions, true)) return false;
      }
    }

    // Extension includes are deliberately narrower than normal PHP includes.
    // A package may only include a path anchored to its theme directory or to
    // the current source directory and completed with static path literals.
    // Reject variables, function calls, stream wrappers and traversal instead
    // of assuming that a later runtime boundary will contain them.
    if (in_array($token[0], array(T_INCLUDE, T_INCLUDE_ONCE, T_REQUIRE, T_REQUIRE_ONCE), true)) {
      $includeAnchor = false;
      $includeLiteral = false;
      $includeSuffix = '';
      $includeValid = true;
      $includeEnded = false;
      for ($j = $i + 1; $j < $count; $j++) {
        $next = $tokens[$j];
        if (is_array($next) && in_array($next[0], array(T_WHITESPACE, T_COMMENT, T_DOC_COMMENT), true)) continue;
        if ($next === ';' || (is_array($next) && $next[0] === T_CLOSE_TAG)) {
          $includeEnded = true;
          break;
        }
        if ($next === '(' || $next === ')' || $next === '.') continue;
        if (is_array($next) && defined('T_DIR') && $next[0] === T_DIR) {
          if ($includeAnchor || $includeLiteral) { $includeValid = false; break; }
          $includeAnchor = true;
          continue;
        }
        if (is_array($next) && $next[0] === T_STRING) {
          $identifier = strtoupper($next[1]);
          if ($identifier === 'THEME_DIR_PHP') {
            if ($includeAnchor || $includeLiteral) { $includeValid = false; break; }
            $includeAnchor = true;
            continue;
          }
          if ($includeAnchor && in_array($identifier, array('DS', 'DIRECTORY_SEPARATOR'), true)) {
            $includeSuffix .= '/';
            continue;
          }
          $includeValid = false;
          break;
        }
        if (is_array($next) && $next[0] === T_CONSTANT_ENCAPSED_STRING) {
          if (!$includeAnchor || strlen($next[1]) < 2) { $includeValid = false; break; }
          $quote = $next[1][0];
          if (($quote !== "'" && $quote !== '"') || substr($next[1], -1) !== $quote) { $includeValid = false; break; }
          $literal = substr($next[1], 1, -1);
          // Backslash escapes would require evaluating PHP to know the final
          // path. They are unnecessary for local extension file names, so fail
          // closed and keep the scanner deterministic.
          if ($literal === '' || strpos($literal, '\\') !== false ||
              preg_match('/[\x00-\x1F\x7F]/', $literal) === 1 ||
              preg_match('~(?:^|[\\/])\.\.(?:[\\/]|$)~', $literal) === 1 ||
              preg_match('~(?:https?|ftp|ftps|data|phar|zip|expect|glob):~i', $literal) === 1) {
            $includeValid = false;
            break;
          }
          $includeLiteral = true;
          $includeSuffix .= str_replace('\\', '/', $literal);
          if (strlen($includeSuffix) > 1024) { $includeValid = false; break; }
          continue;
        }
        $includeValid = false;
        break;
      }
      if (!$includeValid || !$includeEnded || !$includeAnchor || !$includeLiteral ||
          preg_match('~(?:^|/)\.\.(?:/|$)~', str_replace('\\', '/', $includeSuffix)) === 1) return false;
      continue;
    }

    if (!in_array($token[0], $callableNameTokens, true)) continue;
    $name = $normalizeCallableName($token[1]);
    if (!in_array($name, $blockedFunctions, true)) continue;
    // Only treat it as a call when the next significant token opens args.
    for ($j = $i + 1; $j < $count; $j++) {
      $next = $tokens[$j];
      if (is_array($next) && in_array($next[0], array(T_WHITESPACE, T_COMMENT, T_DOC_COMMENT), true)) continue;
      if ($next === '(') return false;
      break;
    }
  }
  return true;
}


/**
 * Validate every executable-looking PHP source file in an installed extension
 * before the extension is executed. This closes the post-install tampering gap:
 * replacing a secondary .inc/.phtml file on disk cannot bypass the installer
 * scanner and become active on the next request.
 */
function brendyExtensionSecurityCacheKeyBinary()
{
  if (!isset($GLOBALS['security']) || !is_object($GLOBALS['security']) ||
      !method_exists($GLOBALS['security'], 'extensionSecurityCacheKey')) return false;
  $keyHex = $GLOBALS['security']->extensionSecurityCacheKey();
  if (!is_string($keyHex) || preg_match('/^[a-f0-9]{64}$/D', $keyHex) !== 1) return false;
  $key = hex2bin($keyHex);
  return is_string($key) && strlen($key) === 32 ? $key : false;
}

function brendyExtensionSecurityCachePath()
{
  return defined('PATH_TMP') ? PATH_TMP . 'extension-security-cache.json' : false;
}

function brendyExtensionSecurityCacheCanonical($entries)
{
  if (!is_array($entries) || count($entries) > 500) return false;
  ksort($entries, SORT_STRING);
  try {
    return json_encode($entries, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
  } catch (JsonException $e) {
    return false;
  }
}

function brendyExtensionSecurityPolicyVersion()
{
  // Increment whenever source-scanner semantics become stricter. This keeps
  // cache invalidation explicit even for an emergency rebuild that reuses the
  // same public version/build identifiers.
  return 5;
}

function brendyExtensionSecurityCacheContext()
{
  return array(
    'version' => 2,
    'core' => (string)BRENDY_EXTENSION_API,
    'policy' => brendyExtensionSecurityPolicyVersion(),
    // Scanner policy changes can happen in a patch release without changing
    // Extension API compatibility. Binding cache trust to the concrete build
    // guarantees that a result produced by an older scanner is never reused
    // after an upgrade with stricter source rules.
    'build' => defined('BRENDY_BUILD') ? (int)BRENDY_BUILD : 0
  );
}

function brendyExtensionSecurityCacheSignature($entries, $key)
{
  if (!is_string($key) || strlen($key) !== 32) return false;
  $canonical = brendyExtensionSecurityCacheCanonical($entries);
  if (!is_string($canonical)) return false;
  $context = brendyExtensionSecurityCacheContext();
  if ($context['build'] <= 0 || $context['policy'] < 1) return false;
  return hash_hmac(
    'sha256',
    "Brendy-Extension-Scan-Cache-v2\n" . $context['core'] . "\n" . $context['build'] . "\n" . $context['policy'] . "\n" . $canonical,
    $key
  );
}

/**
 * Validate an authenticated extension-scan cache payload independently from
 * filesystem I/O. Returning FALSE means the caller must perform a fresh live
 * scan; an empty array is a valid authenticated cache with no entries.
 */
function brendyValidateExtensionSecurityCachePayload($payload, $key)
{
  $context = brendyExtensionSecurityCacheContext();
  if (!is_array($payload) || !is_string($key) || strlen($key) !== 32 ||
      ($payload['version'] ?? null) !== $context['version'] ||
      !isset($payload['core'], $payload['build'], $payload['policy'], $payload['entries'], $payload['hmac']) ||
      !is_string($payload['core']) || !hash_equals($context['core'], $payload['core']) ||
      !is_int($payload['build']) || $payload['build'] !== $context['build'] ||
      !is_int($payload['policy']) || $payload['policy'] !== $context['policy'] ||
      !is_array($payload['entries']) || count($payload['entries']) > 500 ||
      !is_string($payload['hmac']) || preg_match('/^[a-f0-9]{64}$/D', $payload['hmac']) !== 1) return false;

  $entries = array();
  foreach ($payload['entries'] as $cacheId => $entry) {
    if (!is_string($cacheId) || preg_match('/^[a-f0-9]{64}$/D', $cacheId) !== 1 || !is_array($entry) ||
        !isset($entry['treeHash'], $entry['files'], $entry['bytes'], $entry['checkedAt']) ||
        !is_string($entry['treeHash']) || preg_match('/^[a-f0-9]{64}$/D', $entry['treeHash']) !== 1 ||
        !is_int($entry['files']) || $entry['files'] < 1 || $entry['files'] > 1000 ||
        !is_int($entry['bytes']) || $entry['bytes'] < 1 || $entry['bytes'] > 67108864 ||
        !is_int($entry['checkedAt']) || $entry['checkedAt'] < 0 || $entry['checkedAt'] > time() + 300) continue;
    $entries[$cacheId] = $entry;
  }

  $expected = brendyExtensionSecurityCacheSignature($entries, $key);
  if (!is_string($expected) || !hash_equals($expected, $payload['hmac'])) return false;
  return $entries;
}

function brendyLoadExtensionSecurityCache()
{
  $path = brendyExtensionSecurityCachePath();
  $key = brendyExtensionSecurityCacheKeyBinary();
  if (!is_string($path) || !is_string($key) || !is_file($path) || is_link($path)) return array();
  $raw = Filesystem::readFileBounded($path, 2097152, 10);
  if (!is_string($raw)) return array();
  try {
    $payload = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
  } catch (JsonException $e) {
    return array();
  }
  $entries = brendyValidateExtensionSecurityCachePayload($payload, $key);
  return is_array($entries) ? $entries : array();
}

function brendySaveExtensionSecurityCache($entries)
{
  $path = brendyExtensionSecurityCachePath();
  $key = brendyExtensionSecurityCacheKeyBinary();
  if (!is_string($path) || !is_string($key) || !is_array($entries)) return false;
  if ((!is_dir(PATH_TMP) && !Filesystem::mkdir(PATH_TMP, true)) || is_link(PATH_TMP)) return false;

  $lockPath = $path . '.lock';
  $lock = Filesystem::acquireLock($lockPath, LOCK_EX, 0600);
  if ($lock === false) return false;

  try {
    // Another request can complete a live scan while this request is waiting for
    // the lock. Merge only entries authenticated for this exact scanner build;
    // stale cache generations intentionally load as empty and are replaced.
    $diskEntries = brendyLoadExtensionSecurityCache();
    foreach ($diskEntries as $cacheId => $entry) {
      if (!isset($entries[$cacheId]) ||
          (int)($entry['checkedAt'] ?? 0) > (int)($entries[$cacheId]['checkedAt'] ?? 0)) {
        $entries[$cacheId] = $entry;
      }
    }

    uasort($entries, static function ($a, $b) {
      return ((int)($b['checkedAt'] ?? 0)) <=> ((int)($a['checkedAt'] ?? 0));
    });
    $entries = array_slice($entries, 0, 500, true);
    $context = brendyExtensionSecurityCacheContext();
    $signature = brendyExtensionSecurityCacheSignature($entries, $key);
    if (!is_string($signature)) return false;
    $payload = array(
      'version' => $context['version'],
      'core' => $context['core'],
      'build' => $context['build'],
      'policy' => $context['policy'],
      'entries' => $entries,
      'hmac' => $signature
    );
    try {
      $json = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    } catch (JsonException $e) {
      return false;
    }

    return Filesystem::atomicWrite($path, $json, 0600);
  } finally {
    Filesystem::releaseLock($lock);
  }
}

/**
 * Validate every executable-looking PHP source file in an installed extension
 * before the extension is executed. Brendy computes a SHA-256 manifest on
 * every request and reuses a HMAC-authenticated parser result only when every
 * executable byte is unchanged. This removes repeated token parsing on shared
 * hosting without trusting mtimes, filenames or a writable cache file.
 */
function brendyValidateExtensionPhpTreeSecurity($directory, $maxFiles = 250, $maxBytes = 8388608)
{
  if (!is_string($directory) || !is_dir($directory) || is_link($directory) ||
      !is_int($maxFiles) || $maxFiles < 1 || $maxFiles > 1000 ||
      !is_int($maxBytes) || $maxBytes < 1 || $maxBytes > 67108864) return false;
  $root = realpath($directory);
  if (!is_string($root)) return false;

  $files = array();
  $bytes = 0;
  $entries = 0;
  try {
    $iterator = new RecursiveIteratorIterator(
      new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
      RecursiveIteratorIterator::SELF_FIRST
    );
    foreach ($iterator as $item) {
      if (++$entries > 10000 || $item->isLink()) return false;
      $relativePath = substr($item->getPathname(), strlen($root) + 1);
      foreach (explode(DS, $relativePath) as $segment) {
        if ($segment === '' || $segment[0] === '.' || rtrim($segment, ' .') !== $segment || brendyIsServerControlFilename($segment)) return false;
      }
      $real = $item->getRealPath();
      if (!is_string($real) || strpos($real, $root . DS) !== 0) return false;
      if ($item->isDir()) continue;
      if (!$item->isFile()) return false;
      $name = $item->getFilename();
      // Reject executable-looking alternate or compound names, even when the
      // extension was copied over FTP instead of passing the ZIP installer.
      if (preg_match('/\.(?:php[0-9]*|pht|phtml|phar|phps|inc|module|install|cgi|fcgi|pl|py|sh|exe|dll|so|dylib|bin|cmd|bat|ps1|com|scr|jar|class)(?:\.|$)/iD', $name) !== 1) continue;
      if (preg_match('/\.php$/iD', $name) !== 1 ||
          preg_match('/\.(?:php[0-9]*|pht|phtml|phar|phps|cgi|fcgi)\./i', $name)) return false;
      $size = $item->getSize();
      if (!is_int($size) || $size < 1 || count($files) >= $maxFiles) return false;
      $bytes += $size;
      if ($bytes > $maxBytes) return false;
      $hash = Filesystem::hashFileBounded($real, 'sha256', $maxBytes, 1, $size);
      if (!is_string($hash) || preg_match('/^[a-f0-9]{64}$/D', $hash) !== 1) return false;
      $relative = substr($real, strlen($root) + 1);
      if (!is_string($relative) || $relative === '' || strpos($relative, "\0") !== false) return false;
      $files[$relative] = array('path' => $real, 'size' => $size, 'hash' => $hash);
    }
  } catch (Throwable $e) {
    return false;
  }
  if (empty($files)) return false;
  ksort($files, SORT_STRING);

  $ctx = hash_init('sha256');
  foreach ($files as $relative => $file) {
    hash_update($ctx, $relative . "\0" . $file['size'] . "\0" . $file['hash'] . "\n");
  }
  $treeHash = hash_final($ctx);
  $cacheId = hash('sha256', $root);
  $cache = brendyLoadExtensionSecurityCache();
  if (isset($cache[$cacheId]) && is_array($cache[$cacheId]) &&
      isset($cache[$cacheId]['treeHash'], $cache[$cacheId]['files'], $cache[$cacheId]['bytes']) &&
      is_string($cache[$cacheId]['treeHash']) && hash_equals($treeHash, $cache[$cacheId]['treeHash']) &&
      (int)$cache[$cacheId]['files'] === count($files) && (int)$cache[$cacheId]['bytes'] === $bytes) {
    return true;
  }

  foreach ($files as $file) {
    // Re-check the SHA-256 immediately before parsing. A mid-request file change
    // is treated as unsafe instead of allowing a stale manifest decision.
    if (!brendyValidateExtensionPhpSecurity($file['path'], 8388608, $file['hash'])) return false;
  }

  $cache[$cacheId] = array(
    'treeHash' => $treeHash,
    'files' => count($files),
    'bytes' => $bytes,
    'checkedAt' => time()
  );
  // Cache persistence is an optimization only. A successful live scan remains
  // authoritative even when a read-only hosting account cannot write the cache.
  brendySaveExtensionSecurityCache($cache);
  return true;
}

