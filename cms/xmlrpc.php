<?php
/**
 * XML-RPC protocol support for WordPress.
 * Brendy:CMS adaptation: explicitly enabled remote publishing, branded discovery.
 *
 * @package WordPress
 */
define( 'XMLRPC_REQUEST', true );
$_COOKIE = array();
require_once __DIR__ . '/wp-load.php';

if ( '1' !== (string) get_option( 'brendy_xmlrpc_enabled', '0' ) ) {
    nocache_headers();
    status_header( 404 );
    exit;
}
nocache_headers();
if ( isset( $_GET['rsd'] ) && 'GET' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
    header( 'Content-Type: text/xml; charset=' . get_option( 'blog_charset' ), true );
    echo '<?xml version="1.0" encoding="' . esc_attr( get_option( 'blog_charset' ) ) . '"?' . '>';
    ?>
<rsd version="1.0" xmlns="http://archipelago.phrasewise.com/rsd">
    <service>
        <engineName>Brendy:CMS</engineName>
        <engineLink>https://brendigo.com/</engineLink>
        <homePageLink><?php bloginfo_rss( 'url' ); ?></homePageLink>
        <apis>
            <api name="WordPress" blogID="1" preferred="true" apiLink="<?php echo esc_url( site_url( 'xmlrpc.php', 'rpc' ) ); ?>" />
            <api name="Movable Type" blogID="1" preferred="false" apiLink="<?php echo esc_url( site_url( 'xmlrpc.php', 'rpc' ) ); ?>" />
            <api name="MetaWeblog" blogID="1" preferred="false" apiLink="<?php echo esc_url( site_url( 'xmlrpc.php', 'rpc' ) ); ?>" />
            <api name="Blogger" blogID="1" preferred="false" apiLink="<?php echo esc_url( site_url( 'xmlrpc.php', 'rpc' ) ); ?>" />
            <?php do_action( 'xmlrpc_rsd_apis' ); ?>
        </apis>
    </service>
</rsd>
    <?php
    exit;
}
if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
    header( 'Allow: POST' );
    status_header( 405 );
    exit;
}
if ( ! isset( $HTTP_RAW_POST_DATA ) ) {
    $HTTP_RAW_POST_DATA = file_get_contents( 'php://input' );
}
$HTTP_RAW_POST_DATA = trim( $HTTP_RAW_POST_DATA );
require_once ABSPATH . 'wp-admin/includes/admin.php';
require_once ABSPATH . WPINC . '/class-IXR.php';
require_once ABSPATH . WPINC . '/class-wp-xmlrpc-server.php';
$post_default_title = '';
$wp_xmlrpc_server_class = apply_filters( 'wp_xmlrpc_server_class', 'wp_xmlrpc_server' );
$wp_xmlrpc_server = new $wp_xmlrpc_server_class();
$wp_xmlrpc_server->serve_request();
exit;

/** Legacy extension logging contract. */
function logIO( $io, $msg ) {
    _deprecated_function( __FUNCTION__, '3.4.0', 'error_log()' );
    if ( ! empty( $GLOBALS['xmlrpc_logging'] ) ) {
        // Do not write request contents, which may contain credentials.
        error_log( 'Brendy:CMS XML-RPC event' );
    }
}
