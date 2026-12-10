<?php
/** Brendy:CMS upload-only package administration. Modified distribution; GPL v2 or later. */
require_once __DIR__ . '/admin.php';
if ( ! current_user_can( 'install_plugins' ) ) { wp_die( 'Nemate dopuštenje za instalaciju.', '', array( 'response' => 403 ) ); }
if ( is_multisite() && ! is_network_admin() ) { wp_safe_redirect( network_admin_url( 'plugin-install.php' ) ); exit; }
require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
$title = 'Učitaj dodatak';
$parent_file = 'plugins.php';
require_once ABSPATH . 'wp-admin/admin-header.php';
?>
<div class="wrap brendy-upload"><h1><?php echo esc_html( $title ); ?></h1>
<p>Odaberite vlastiti ZIP paket iz pouzdanog izvora. Paket se instalira lokalno; javni katalog nije dostupan.</p>
<p>Najveća dopuštena veličina: <?php echo esc_html( size_format( wp_max_upload_size() ) ); ?>.</p>
<?php install_plugins_upload(); ?>
<p><a class="button" href="<?php echo esc_url( self_admin_url( 'plugins.php' ) ); ?>">Povratak na pregled</a></p></div>
<?php require_once ABSPATH . 'wp-admin/admin-footer.php';
