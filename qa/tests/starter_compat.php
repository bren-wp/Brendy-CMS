<?php
/** Isolated hook and rendering contracts, without a live CMS database. */
error_reporting(E_ALL);
define('ABSPATH',rtrim(getenv('BRENDY_ROOT'),'/').'/');
$hooks=[];$active=[];$n=0;$theme='brendy-starter';$protected=false;$stored='managed';$mu=[];
$private=sys_get_temp_dir().'/brendy-dropins-'.bin2hex(random_bytes(8));mkdir($private,0700);define('WP_CONTENT_DIR',$private);define('WPMU_PLUGIN_DIR',$private.'/mu-plugins');
function add_action($name,$callback,...$a){$GLOBALS['hooks'][$name][]=$callback;}function add_filter($name,$callback,...$a){add_action($name,$callback);}
function get_option($k,$d=false){return $k==='active_plugins'?$GLOBALS['active']:$d;}function get_stylesheet(){return $GLOBALS['theme'];}function is_multisite(){return false;}function wp_get_mu_plugins(){return $GLOBALS['mu'];}function wp_normalize_path($p){return $p;}
function body_class($c){echo 'class="'.$c.' external-commerce"';}function the_content(){echo $GLOBALS['protected']?'protected form':'filtered content';}function post_password_required(){return $GLOBALS['protected'];}function get_the_ID(){return 1;}function get_post_field(...$a){return $GLOBALS['stored'];}function brendy_model_decode($s){return $s==='managed'?['model'=>true]:null;}function brendy_model_html($m,$live){return 'native content';}function is_admin(){return false;}
function check($b,$s){if(!$b)throw new RuntimeException('FAIL '.$s);echo "PASS $s\n";++$GLOBALS['n'];}
function captured($fn){ob_start();$fn();return ob_get_clean();}
require ABSPATH.'wp-content/mu-plugins/brendy-cms/identity.php';require ABSPATH.'wp-content/themes/brendy-starter/functions.php';
try {
 $body='brendy_starter_body_attributes';$content='brendy_starter_entry_content';
 $classes=['menu-item','menu-item-7','current-menu-item','external-selector'];$args=(object)['theme_location'=>'main'];$nav=$hooks['nav_menu_css_class'][0];$id=$hooks['nav_menu_item_id'][0];
 check(!brendy_starter_compatibility(),'clean starter uses native renderer');
 check(captured($body)==='class="brendy-site"','clean body has neutral class');
 check(captured($content)==='native content','clean managed content uses native renderer');
 check($nav($classes,null,$args)===['site-link-item','is-current','external-selector'],'clean native menu classes');
 check($id('menu-item-7',null,$args)==='','clean menu ID omitted');
 $stored='plain';check(captured($content)==='filtered content','ordinary content uses core filters');$stored='managed';
 $protected=true;check(captured($content)==='protected form','protected managed content goes through core');$protected=false;
 $active=['woocommerce/woocommerce.php'];
 check(brendy_starter_compatibility(),'commerce enables compatibility');
 check(captured($body)==='class="brendy-site external-commerce"','plugin body classes retained');
 check(captured($content)==='filtered content','plugin content filters used');
 check($nav($classes,null,$args)===$classes,'plugin menu classes retained');
 check($id('menu-item-7',null,$args)==='menu-item-7','plugin menu ID retained');
 $active=[];$mu=[WPMU_PLUGIN_DIR.'/external.php'];check(brendy_starter_compatibility(),'unknown MU integration enables compatibility');$mu=[];
 foreach(['advanced-cache.php','object-cache.php','db.php','sunrise.php','maintenance.php'] as $name){file_put_contents($private.'/'.$name,'<?php');check(brendy_starter_compatibility(),'drop-in '.$name.' keeps compatibility');unlink($private.'/'.$name);}
 check(!brendy_starter_compatibility(),'clean mode restored after fixture removal');
 $theme='third-party';check(brendy_starter_compatibility(),'external theme keeps compatibility');
 $index=file_get_contents(ABSPATH.'wp-content/themes/brendy-starter/index.php');check(str_contains(file_get_contents(ABSPATH.'wp-content/themes/brendy-starter/header.php'),'brendy_starter_body_attributes()')&&str_contains($index,'brendy_starter_entry_content()'),'actual starter template uses new adapters');
} finally {foreach(glob($private.'/*') as $f)unlink($f);rmdir($private);}
echo "TOTAL $n\n";
