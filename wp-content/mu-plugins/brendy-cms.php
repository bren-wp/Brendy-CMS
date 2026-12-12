<?php
/**
 * Plugin Name: Brendy:CMS — identitet i pravila sustava
 * Description: Središnji identitet, administracijski pristup i javna prezentacija.
 * Author: Brendigo
 * Version: 2.0.4
 * License: GPL-2.0-or-later
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }
require_once __DIR__ . '/brendy-cms/brendy-extensions.php';
require_once __DIR__ . '/brendy-cms/identity.php';
require_once __DIR__ . '/brendy-cms/access.php';
require_once __DIR__ . '/brendy-cms/brendy-install.php';
add_filter( 'wp_installed_email', 'brendy_installed_email', PHP_INT_MAX, 4 );
add_action( 'wp_loaded', 'brendy_install_site_request_guard', -PHP_INT_MAX );
add_action( 'wp_loaded', 'brendy_install_database_request_guard', -PHP_INT_MAX );

require_once __DIR__ . '/brendy-cms/administration.php';
require_once __DIR__ . '/brendy-cms/workspace.php';
require_once __DIR__ . '/brendy-cms/content-lock.php';
require_once __DIR__ . '/brendy-cms/studio.php';
require_once __DIR__ . '/brendy-cms/updates.php';

require_once __DIR__ . '/brendy-cms/inline.php';
require_once __DIR__ . '/brendy-cms/native-admin.php';

require_once __DIR__ . '/brendy-cms/packages.php';
require_once __DIR__ . '/brendy-cms/shop.php';
require_once __DIR__ . '/brendy-cms/revisions.php';

require_once __DIR__ . '/brendy-cms/media.php';

require_once __DIR__ . '/brendy-cms/site-tools.php';

require_once __DIR__ . '/brendy-cms/seo.php';

require_once __DIR__ . '/brendy-cms/content-recovery.php';

require_once __DIR__ . '/brendy-cms/navigation-model.php';

require_once __DIR__ . '/brendy-cms/integrity.php';

require_once __DIR__ . '/brendy-cms/create.php';

require_once __DIR__ . '/brendy-cms/login-native.php';
brendy_register_core_login_presentation();
