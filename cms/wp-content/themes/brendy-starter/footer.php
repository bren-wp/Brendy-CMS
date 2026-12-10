<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
$layout = brendy_starter_layout();
?>
<footer class="site-footer" data-layout="<?php echo esc_attr( $layout['footer_layout'] ?? 'split' ); ?>"><div class="shell"><span id="site-footer-text"><?php if ( '' !== $layout['footer_text'] ) { echo esc_html( $layout['footer_text'] ); } else { echo '© ' . esc_html( wp_date( 'Y' ) ) . ' '; bloginfo( 'name' ); } ?></span><a href="https://brendigo.com" rel="noopener">Powered by Brendigo</a></div></footer>
<?php wp_footer(); ?></body></html>
