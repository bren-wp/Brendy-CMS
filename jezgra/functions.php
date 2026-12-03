<?php defined('BRENDY') or die('Brendy CMS.');

// Kompatibilna ulazna točka; moduli se učitavaju isključivo iz fiksnih putanja.
require_once __DIR__ . '/funkcije/runtime-protection.php';
require_once __DIR__ . '/funkcije/content-lock-revisions.php';
require_once __DIR__ . '/funkcije/content-status.php';
require_once __DIR__ . '/funkcije/public-content.php';
require_once __DIR__ . '/funkcije/plugin-lifecycle.php';
require_once __DIR__ . '/funkcije/content-crud.php';
require_once __DIR__ . '/funkcije/user-management.php';
require_once __DIR__ . '/funkcije/settings-password.php';
require_once __DIR__ . '/funkcije/request-authorization.php';
require_once __DIR__ . '/funkcije/media-identity-upload.php';
require_once __DIR__ . '/funkcije/taxonomy.php';
require_once __DIR__ . '/funkcije/extension-security.php';
require_once __DIR__ . '/funkcije/extension-installation.php';
require_once __DIR__ . '/funkcije/http-response.php';
require_once __DIR__ . '/funkcije/media-files.php';
require_once __DIR__ . '/funkcije/html-sanitizer.php';
