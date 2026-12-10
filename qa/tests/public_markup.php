<?php
/** Real shipped HTML tag processor; isolated URL and hook environment. */
error_reporting(E_ALL);define('ABSPATH',rtrim(getenv('BRENDY_ROOT'),'/').'/');
$hooks=[];$admin=false;$n=0;
function add_action($name,$callback,...$a){$GLOBALS['hooks'][$name][]=$callback;}function add_filter($name,$callback,...$a){add_action($name,$callback);}function wp_parse_url($u){return parse_url($u);}function get_option($k,$d=false){return $k==='siteurl'?'https://example.test/site':$d;}function is_admin(){return $GLOBALS['admin'];}function wp_has_noncharacters($s){return false;}function wp_kses_uri_attributes(){return ['src','href','poster'];}function esc_url($s){return htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}function _doing_it_wrong(...$a){throw new RuntimeException('Unexpected parser warning');}
require ABSPATH."wp-includes/class-wp-token-map.php";
require ABSPATH."wp-includes/compat.php";
foreach(['html5-named-character-references','class-wp-html-decoder','class-wp-html-attribute-token','class-wp-html-span','class-wp-html-text-replacement','class-wp-html-tag-processor'] as $f)require ABSPATH.'wp-includes/html-api/'.$f.'.php';
require ABSPATH.'wp-content/mu-plugins/brendy-cms/identity.php';
function check($b,$s){if(!$b)throw new RuntimeException('FAIL '.$s);echo "PASS $s\n";++$GLOBALS['n'];}
$markup='<img src="/site/wp-content/uploads/a.jpg" srcset="/site/wp-content/uploads/a.jpg 320w, https://other.test/site/wp-content/uploads/b.jpg 640w" alt="wp-content"><video poster="/site/wp-content/uploads/p.jpg"></video><p>/site/wp-content/</p>';
$out=brendy_public_asset_markup($markup);
check(str_contains($out,'src="/site/cms-assets/content/uploads/a.jpg"'),'local image alias');
check(str_contains($out,'/site/cms-assets/content/uploads/a.jpg 320w'),'local srcset alias');
check(str_contains($out,'https://other.test/site/wp-content/uploads/b.jpg 640w'),'external srcset untouched');
check(str_contains($out,'poster="/site/cms-assets/content/uploads/p.jpg"'),'poster alias');
check(str_contains($out,'alt="wp-content"')&&str_contains($out,'<p>/site/wp-content/</p>'),'user text untouched');
check($hooks['get_custom_logo'][0]==='brendy_public_asset_markup'&&$hooks['wp_get_attachment_image'][0]==='brendy_public_asset_markup','logo and image hooks');
check(brendy_public_asset_markup($out)===$out,'idempotent rendering');
$lazy='<img data-lazy-src="/site/&#119;p-content/uploads/a.jpg" data-srcset="/site/wp-content/uploads/a.jpg 320w, https://other.test/site/wp-content/uploads/b.jpg 640w" data-original="/site/wp-content/uploads/c.jpg"><source data-lazy-srcset="/site/wp-content/uploads/a.jpg 1x"><p>&#119;p-content</p>';
$lout=brendy_public_asset_markup($lazy);
check(str_contains($lout,'data-lazy-src="/site/cms-assets/content/uploads/a.jpg"'),'encoded local lazy URL');
check(str_contains($lout,'data-srcset="/site/cms-assets/content/uploads/a.jpg 320w, https://other.test/site/wp-content/uploads/b.jpg 640w"'),'lazy srcset with external preserved');
check(str_contains($lout,'data-original="/site/cms-assets/content/uploads/c.jpg"'),'original image URL');
check(str_contains($lout,'data-lazy-srcset="/site/cms-assets/content/uploads/a.jpg 1x"'),'lazy responsive source');
check(str_contains($lout,'<p>&#119;p-content</p>'),'encoded user text remains');
check(brendy_public_asset_markup('<img src="/site/&#119;p-content/uploads/a.jpg">')==='<img src="/site/cms-assets/content/uploads/a.jpg">','encoded-only input processed');
$admin=true;check(brendy_public_asset_markup($markup)===$markup,'admin compatibility untouched');
echo "TOTAL $n\n";
