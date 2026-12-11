<?php
/** Render the shipped PHP theme against isolated CMS hooks; no live DB. */
error_reporting(E_ALL);
define('ABSPATH',rtrim(getenv('BRENDY_ROOT'),'/').'/');
$theme=ABSPATH.'wp-content/themes/brendy-starter';$shop=false;$calls=[];$cursor=0;$count=0;
function add_action(...$a){} function add_filter(...$a){}
function brendy_clean_public_theme(){return !$GLOBALS['shop'];}
function esc_attr($s){return htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function esc_html($s){return esc_attr($s);} function esc_url($s){return esc_attr($s);}
function get_header($name=null){$GLOBALS['calls'][]=['header',$name];require $GLOBALS['theme'].'/header.php';}
function get_footer($name=null){$GLOBALS['calls'][]=['footer',$name];require $GLOBALS['theme'].'/footer.php';}
function language_attributes(){echo 'lang="hr"';}function bloginfo($k){echo $k==='charset'?'UTF-8':'Testna stranica';}
function wp_head(){$GLOBALS['calls'][]=['head'];echo '<link rel="stylesheet" href="/cms-assets/content/themes/brendy-starter/style.css">';}
function wp_body_open(){$GLOBALS['calls'][]=['body_open'];}function wp_footer(){$GLOBALS['calls'][]=['footer_hook'];}
function body_class($c){echo 'class="'.esc_attr($c).' commerce-fixture"';}
function home_url($path){return 'https://example.test'.$path;}function has_custom_logo(){return false;}
function get_option($k,$d=false){return $d;}function wp_nav_menu($a){echo '<ul class="site-links"><li><a href="/">Početna</a></li></ul>';}
function wp_date($f){return '2026';}function is_woocommerce(){return $GLOBALS['shop'];}function woocommerce_content(){echo '<p>Testni proizvod</p>';}
function have_posts(){return $GLOBALS['cursor']===0;}function the_post(){++$GLOBALS['cursor'];}function is_singular(){return true;}function the_title(){echo 'Naslov stranice';}function the_content(){echo '<p>Testni sadržaj.</p>';}
function post_password_required(){return $GLOBALS['protected']??false;}function comments_open(){return $GLOBALS['open_comments']??false;}function get_comments_number(){return 0;}function have_comments(){return false;}function comments_template(){require $GLOBALS['theme'].'/comments.php';}function comment_form($args){echo '<form class="'.esc_attr($args['class_form']).'"><button>'.esc_html($args['label_submit']).'</button></form>';}
function the_posts_pagination($a){}function check($ok,$msg){if(!$ok)throw new RuntimeException('FAIL '.$msg);echo "PASS $msg\n";++$GLOBALS['count'];}
function render_theme($shop){$GLOBALS['shop']=$shop;$GLOBALS['calls']=[];$GLOBALS['cursor']=0;ob_start();require $GLOBALS['theme'].'/'.($shop?'woocommerce.php':'index.php');return ob_get_clean();}
require $theme.'/functions.php';
$html=render_theme(false);
check(substr_count($html,'<!doctype html>')===1&&substr_count($html,'</html>')===1,'one complete document');
check(substr_count($html,'<header ')===1&&substr_count($html,'<footer ')===1,'one branded header and footer');
check(str_contains($html,'class="brendy-site"')&&str_contains($html,'Powered by Brendigo'),'clean branded shell');
check(str_contains($html,'<main id="content"')&&str_contains($html,'Testni sadržaj.'),'actual index content rendered');
check($calls===[['header',null],['head'],['body_open'],['footer',null],['footer_hook']],'normal shell hook order');
check(!preg_match('#wordpress|wp-(?:admin|includes|content|block-|json)#i',$html),'clean generated fixture has no tested public identity markers');
if($out=getenv('BRENDY_QA_OUTPUT'))file_put_contents($out.'/starter-render.html',$html);
$GLOBALS['open_comments']=true;$discussion=render_theme(false);check(str_contains($discussion,'id="comments"')&&str_contains($discussion,'Pošalji komentar'),'open discussion uses core form renderer');
$GLOBALS['protected']=true;check(!str_contains(render_theme(false),'id="comments"'),'password protected discussion hidden');$GLOBALS['protected']=false;$GLOBALS['open_comments']=false;
check(!str_contains(render_theme(false),'id="comments"'),'closed empty discussion hidden');
$html=render_theme(true);
check(str_contains($html,'Testni proizvod')&&str_contains($html,'commerce-fixture'),'commerce renderer and plugin body class retained');
check($calls===[['header','shop'],['head'],['body_open'],['footer','shop'],['footer_hook']],'commerce shell uses named templates');
check(substr_count($html,'Powered by Brendigo')===1,'commerce retains original branding');
echo "TOTAL $count\n";
