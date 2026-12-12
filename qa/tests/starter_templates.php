<?php
/** Real core template resolver; isolated fixture, not a live site. */
error_reporting(E_ALL);
define('ABSPATH',rtrim(getenv('BRENDY_ROOT'),'/').'/');
define('WPINC','wp-includes');
$parent=ABSPATH.'wp-content/themes/brendy-starter';
$child=sys_get_temp_dir().'/brendy-child-'.bin2hex(random_bytes(8));
mkdir($child,0700);
$child_active=false;$events=[];$styles=[];$checks=0;$wp_query=(object)['query_vars'=>[]];
function add_action($name,$callback,...$args){} function add_filter($name,$callback,...$args){}
function do_action($name,...$args){$GLOBALS['events'][]=$name;}
function get_template_directory(){return $GLOBALS['parent'];}
function get_stylesheet_directory(){return $GLOBALS['child_active']?$GLOBALS['child']:$GLOBALS['parent'];}
function is_child_theme(){return $GLOBALS['child_active'];}
function wp_normalize_path($path){return $path;}
function get_template_directory_uri(){return 'https://example.test/cms-assets/content/themes/brendy-starter';}
function get_stylesheet_uri(){return $GLOBALS['child_active']?'https://example.test/cms-assets/content/themes/example-child/style.css':get_template_directory_uri().'/style.css';}
function wp_get_theme(){return new class {function get($key){return $key==='Version'?'1.4.0':'';}};}
function wp_enqueue_style(...$args){$GLOBALS['styles'][]=$args;}
function check($ok,$label){if(!$ok)throw new RuntimeException('FAIL '.$label);echo "PASS $label\n";++$GLOBALS['checks'];}
require ABSPATH.WPINC.'/template.php';
require ABSPATH.WPINC.'/general-template.php';
require $parent.'/functions.php';
try {
    check(locate_template(['header.php'])===$parent.'/header.php','real core locates parent header');
    check(locate_template(['footer.php'])===$parent.'/footer.php','real core locates parent footer');
    check(locate_template(['header-shop.php','header.php'])===$parent.'/header.php','named shop header falls back to original Brendy header');
    check(locate_template(['footer-shop.php','footer.php'])===$parent.'/footer.php','named shop footer falls back to original Brendy footer');
    brendy_starter_enqueue_styles();
    check(preg_match('/^Version:\\s*([0-9]+\\.[0-9]+\\.[0-9]+)\\s*$/m', file_get_contents($parent.'/style.css'), $theme_version)===1,'parent stylesheet has semantic version');
    check(count($styles)===1&&$styles[0]===['brendy-starter',get_template_directory_uri().'/style.css',[],$theme_version[1]],'parent stylesheet queued once with current theme version');
    $styles=[];$child_active=true;wp_set_template_globals();
    check(locate_template(['header.php'])===$parent.'/header.php','child inherits branded header');
    check(locate_template(['footer.php'])===$parent.'/footer.php','child inherits branded footer');
    brendy_starter_enqueue_styles();
    check(count($styles)===2&&$styles[0][1]===get_template_directory_uri().'/style.css','child retains parent style');
    check($styles[1]===['brendy-starter-child',get_stylesheet_uri(),['brendy-starter'],'1.4.0'],'child style loads after parent with own version');
    file_put_contents($child.'/header.php','<?php echo "child-header";');
    file_put_contents($child.'/footer.php','<?php echo "child-footer";');
    file_put_contents($child.'/header-shop.php','<?php echo "child-shop-header";');
    file_put_contents($child.'/footer-shop.php','<?php echo "child-shop-footer";');
    check(locate_template(['header.php'])===$child.'/header.php','child overrides header');
    check(locate_template(['footer.php'])===$child.'/footer.php','child overrides footer');
    ob_start();get_header();get_footer();$html=ob_get_clean();
    check($html==='child-headerchild-footer','real get_header/get_footer load child templates');
    check($events===['get_header','wp_before_load_template','wp_after_load_template','get_footer','wp_before_load_template','wp_after_load_template'],'core template lifecycle hooks preserved');
    ob_start();get_header('shop');get_footer('shop');$html=ob_get_clean();
    check($html==='child-shop-headerchild-shop-footer','real named commerce templates load child overrides');
    $header=file_get_contents($parent.'/header.php');$footer=file_get_contents($parent.'/footer.php');$index=file_get_contents($parent.'/index.php');
    check(substr_count($header,'wp_head()')===1&&substr_count($header,'wp_body_open()')===1&&substr_count($footer,'wp_footer()')===1,'parent shell preserves required extension hooks');
    check(str_contains($index,"get_header( \$brendy_shop_view ? 'shop' : null )")&&str_contains($index,"get_footer( \$brendy_shop_view ? 'shop' : null )"),'commerce and normal views use standard loader');
    check(str_contains($footer,'Powered by Brendigo')&&str_contains($header,'Glavna navigacija'),'original footer branding and Croatian navigation retained');
    check(brendy_starter_layout()['header_color']==='#14263a','standalone theme has branded fallback');
} finally {foreach(glob($child.'/*') as $f)unlink($f);rmdir($child);}
echo "TOTAL $checks\n";
