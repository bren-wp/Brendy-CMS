<?php
error_reporting(E_ALL);define('ABSPATH',rtrim(getenv('BRENDY_ROOT'), '/').'/');$hooks=[];$opts=['siteurl'=>'https://example.test:8443/site','active_plugins'=>[]];$n=0;$singular=true;$preview=false;$theme='brendy-starter';$removed=[];$multi=false;
function add_action($name,$callback,...$a){global $hooks;$hooks[$name][]=$callback;}function add_filter($name,$callback,...$a){add_action($name,$callback);}function wp_parse_url($u){return parse_url($u);}function get_option($k,$d=false){global $opts;return $opts[$k]??$d;}function get_stylesheet(){global $theme;return $theme;}function is_multisite(){global $multi;return $multi;}function is_singular(){global $singular;return $singular;}function is_front_page(){return true;}function is_preview(){global $preview;return $preview;}function get_queried_object(){global $post;return $post;}function remove_action($hook,$cb,$priority=10){global $removed;$removed[]=$hook.':'.$cb.':'.$priority;}function has_blocks($p){return str_contains($p->post_content,'<!-- wp:');}function esc_attr($s){return htmlspecialchars($s,ENT_QUOTES);}function get_post_meta(...$a){return [];}function sanitize_text_field($s){return strip_tags($s);}function wp_html_excerpt($s,$n,$x){return substr($s,0,$n);}class WP_Post{public $post_type='page',$post_status='publish',$post_password='',$post_content='Text',$post_excerpt='Excerpt',$ID=1;}
function check($b,$s){global $n;if(!$b)throw new RuntimeException('FAIL '.$s);echo 'PASS '.$s."\n";++$n;}
$m=ABSPATH.'wp-content/mu-plugins/brendy-cms/';require $m.'identity.php';require $m.'seo.php';require $m.'site-tools.php';require $m.'native-admin.php';
check(brendy_route_url('https://example.test:8443/site/wp-content/file.js?x=1#id')==='https://example.test:8443/site/cms-assets/content/file.js?x=1#id','same origin with port preserves query and fragment');
check(brendy_route_url('//example.test:8443/site/wp-login.php')==='//example.test:8443/site/login','protocol relative URL');check(brendy_route_url('/site/wp-admin/index.php')==='/site/admin/index.php','root-relative subdirectory URL');check(brendy_route_url('https://example.test:8444/site/wp-content/file.js')==='https://example.test:8444/site/wp-content/file.js','external port untouched');check(brendy_route_url('https://example.test.evil:8443/site/wp-content/file.js')==='https://example.test.evil:8443/site/wp-content/file.js','external hostname untouched');check(brendy_route_url('https://example.test@example.test:8443/site/wp-content/file.js')==='https://example.test@example.test:8443/site/wp-content/file.js','userinfo untouched');check(brendy_route_url('/other/wp-content/file.js')==='/other/wp-content/file.js','external path untouched');
$opts['siteurl']='https://example.test/site';
check(brendy_route_url('https://example.test:443/site/wp-content/file.js?x=1#id')==='https://example.test:443/site/cms-assets/content/file.js?x=1#id','explicit HTTPS default port');
check(brendy_route_url('//example.test:443/site/wp-login.php')==='//example.test:443/site/login','protocol relative default port');
check(brendy_route_url('https://example.test:80/site/wp-content/file.js')==='https://example.test:80/site/wp-content/file.js','nondefault port untouched');
check(brendy_route_url('https://other.test:443/site/wp-content/file.js')==='https://other.test:443/site/wp-content/file.js','external hostname with default port untouched');
$opts['siteurl']='https://example.test:443/site';
check(brendy_route_url('https://example.test/site/wp-admin/')==='https://example.test/site/admin/','implicit HTTPS default port');
check(brendy_route_url('http://example.test/site/wp-admin/')==='http://example.test/site/wp-admin/','different effective port untouched');
$opts['siteurl']='http://example.test/site';
check(brendy_route_url('http://example.test:80/site/wp-login.php')==='http://example.test:80/site/login','explicit HTTP default port');
$opts['siteurl']='https://[::1]:8443/site';check(brendy_route_url('https://[::1]:8443/site/wp-admin/')==='https://[::1]:8443/site/admin/','IPv6 host with port');
check(brendy_sitemap_url('https://example.test/site/wp-sitemap.xml','/wp-sitemap.xml')==='https://example.test/site/sitemap.xml','neutral sitemap index');check(brendy_sitemap_url('https://example.test/wp-sitemap-site/wp-sitemap-posts-page-1.xml','/wp-sitemap-posts-page-1.xml')==='https://example.test/wp-sitemap-site/sitemap-posts-page-1.xml','nested site name preserved');check(brendy_sitemap_url('https://example.test/wp-sitemap-image.xml','/wp-sitemap-image.xml')==='https://example.test/wp-sitemap-image.xml','nonreserved path untouched');
$_SERVER['REQUEST_METHOD']='GET';$parse=$hooks['parse_request'][0];$q=(object)['request'=>'sitemap.xml','query_vars'=>['error'=>'404']];$parse($q);check($q->query_vars===['sitemap'=>'index'],'index resolved from legacy rewrite table');$q=(object)['request'=>'sitemap-posts-page-2.xml','query_vars'=>[]];$parse($q);check($q->query_vars===['sitemap'=>'posts','sitemap-subtype'=>'page','paged'=>'2'],'provider resolved');$q=(object)['request'=>'sitemap-posts-2.xml','query_vars'=>[]];$parse($q);check($q->query_vars===['sitemap'=>'posts','sitemap-subtype'=>'','paged'=>'2'],'provider without subtype resolved');$q=(object)['request'=>'sitemap-fake.xml','query_vars'=>['pagename'=>'sitemap-fake.xml']];$parse($q);check(isset($q->query_vars['pagename']),'unreserved content unchanged');$opts['active_plugins']=['custom'];check(brendy_sitemap_url('https://example.test/wp-sitemap.xml','/wp-sitemap.xml')==='https://example.test/wp-sitemap.xml','plugin compatibility');$q=(object)['request'=>'sitemap.xml','query_vars'=>['custom'=>'1']];$parse($q);check($q->query_vars===['custom'=>'1'],'plugin route unchanged');$opts['active_plugins']=[];
$archive=end($hooks['template_redirect']);$singular=false;$wp_query=(object)['posts'=>[new WP_Post()]];$archive();check(in_array('wp_enqueue_scripts:wp_enqueue_global_styles:10',$removed,true),'plain archive framework styles unhooked');$removed=[];$wp_query->posts[0]->post_content='<!-- wp:paragraph -->';$archive();check(!in_array('wp_enqueue_scripts:wp_enqueue_global_styles:10',$removed,true),'block archive styles kept');$removed=[];$wp_query->posts[0]->post_content='[gallery]';$archive();check(!in_array('wp_enqueue_scripts:wp_enqueue_global_styles:10',$removed,true),'shortcode archive styles kept');
$singular=true;$post=new WP_Post();$opts['brendy_seo_description']='Test description';$fallback=end($hooks['wp_head']);ob_start();$fallback();$output=ob_get_clean();check(str_contains($output,'Test description'),'public homepage description');$post->post_password='secret';ob_start();$fallback();check(ob_get_clean()==='','protected homepage description suppressed');$post->post_password='';$preview=true;ob_start();$fallback();check(ob_get_clean()==='','preview description suppressed');
$opts['blogname']='Naziv';$opts['blogdescription']='Opis';$h=brendy_settings_revision();$opts['blogdescription']='Novi opis';check($h!==brendy_settings_revision(),'settings conflict fingerprint changes');class WP_Error {public $errors=[];function get_error_message($k){return $this->errors[$k]??'';}function remove($k){unset($this->errors[$k]);}function add($k,$v){$this->errors[$k]=$v;}}$e=new WP_Error();$e->add('test_cookie','https://wordpress.org/support/forums/');$e->add('other','Keep');$login=$hooks['wp_login_errors'][0];$login($e);check(!str_contains($e->errors['test_cookie'],'wordpress.org')&&str_contains($e->errors['test_cookie'],'kolačiće'),'cookie error is branded');check($e->errors['other']==='Keep','unrelated authentication error preserved');$headers=['x-PINGBACK'=>'legacy','X-generator'=>'legacy','X-Content-Type-Options'=>'nosniff','Content-Security-Policy'=>"default-src 'self'",'Link'=>'<https://example.test/>; rel="canonical"'];$result=brendy_public_identity_headers($headers);check(!isset($result['x-PINGBACK'],$result['X-generator'])&&count($result)===3,'identity headers removed case-insensitively');check($result['X-Content-Type-Options']==='nosniff'&&$result['Content-Security-Policy']===$headers['Content-Security-Policy']&&$result['Link']===$headers['Link'],'security and unrelated headers preserved');$discovery=$hooks['init'][0];$assets=$hooks['init'][1];
$removed=[];$opts['active_plugins']=['third-party/main.php'];$discovery();$assets();check($removed===[],'third party plugin keeps discovery and public runtime callbacks');
$removed=[];$opts['active_plugins']=[];$theme='imported-block-theme';$discovery();$assets();check($removed===[],'imported theme keeps discovery and public runtime callbacks');
$removed=[];$theme='brendy-starter';$discovery();$assets();check(in_array('wp_head:wp_generator:10',$removed,true)&&in_array('wp_head:print_emoji_detection_script:7',$removed,true),'clean starter removes unnecessary public identity and runtime callbacks');
// Exercise all registered translation hook signatures, not just the singular path.
foreach ( [
 ['gettext', ['WordPress post','original','default'], 'Brendy:CMS post'],
 ['gettext', ['WordPress &rsaquo; Error','WordPress &rsaquo; Error','default'], 'Brendy:CMS — pogreška'],
 ['gettext', ['<strong>Error:</strong> The email could not be sent. Your site may not be correctly configured to send emails. <a href="%s">Get support for resetting your password</a>.','<strong>Error:</strong> The email could not be sent. Your site may not be correctly configured to send emails. <a href="%s">Get support for resetting your password</a>.','default'], '<strong>Pogreška:</strong> E-poruka nije poslana. Provjerite postavke slanja e-pošte ili se obratite administratoru hostinga.'],
 ['gettext', ['<strong>Error:</strong> The email could not be sent. Your site may not be correctly configured to send emails. <a href="%s">Get support for resetting your password</a>.','<strong>Error:</strong> The email could not be sent. Your site may not be correctly configured to send emails. <a href="%s">Get support for resetting your password</a>.','external'], '<strong>Error:</strong> The email could not be sent. Your site may not be correctly configured to send emails. <a href="%s">Get support for resetting your password</a>.'],
 ['gettext', ['WordPress &rsaquo; Error','WordPress &rsaquo; Error','third-party'], 'WordPress &rsaquo; Error'],
 ['gettext', ['WordPress connector','original','third-party'], 'WordPress connector'],
 ['gettext_with_context',['WordPress','original','label','default'],'Brendy:CMS'],
 ['gettext_with_context',['WordPress','original','technical','external'],'WordPress'],
 ['ngettext',['WordPress sites','single','plural',2,'default'],'Brendy:CMS sites'],
 ['ngettext',['WordPress sites','single','plural',2,'external'],'WordPress sites'],
 ['ngettext_with_context',['WordPress sites','single','plural',2,'label','default'],'Brendy:CMS sites'],
 ['ngettext_with_context',['WordPress sites','single','plural',2,'label','external'],'WordPress sites'],
] as [$hook,$args,$expected] ) { check($hooks[$hook][0](...$args)===$expected,'translation domain '.$hook.' '.end($args)); }
foreach ( ['brendy-starter','imported-block-theme'] as $candidate ) {
 $theme=$candidate;$opts['active_plugins']=$candidate==='brendy-starter'?['third-party/main.php']:[];$removed=[];
 foreach(array_slice($hooks['init'],0,4) as $callback){$callback();}
 check($removed===[],'all four discovery hooks preserved '.$candidate);
}
$theme='brendy-starter';$opts['active_plugins']=[];$removed=[];
foreach(array_slice($hooks['init'],0,4) as $callback){$callback();}
check(in_array('wp_head:wp_resource_hints:2',$removed,true)&&in_array('wp_head:wp_oembed_add_host_js:10',$removed,true),'clean starter keeps full discovery suppression');
define('WPMU_PLUGIN_DIR',ABSPATH.'wp-content/mu-plugins');
$mu=[WPMU_PLUGIN_DIR.'/brendy-cms.php'];
function wp_get_mu_plugins(){return $GLOBALS['mu'];}
function wp_normalize_path($path){return str_replace(chr(92),'/',$path);}
check(brendy_clean_public_theme(),'only own must-use plugin counts as clean');
$mu[]=WPMU_PLUGIN_DIR.'/external-integration.php';
check(!brendy_clean_public_theme(),'external must-use plugin triggers compatibility');
$removed=[];foreach(array_slice($hooks['init'],0,4) as $callback){$callback();}
check($removed===[],'must-use integration retains discovery and runtime hooks');
// Exercise the real node API, including partial updates and preserved extension children.
define('WPMU_PLUGIN_URL','https://example.test:8443/site/wp-content/mu-plugins');
function esc_url($url){return htmlspecialchars($url,ENT_QUOTES);}
function wp_parse_args($args,$defaults=[]){return array_merge($defaults,(array)$args);}
function admin_url($path=''){return 'https://example.test/admin/'.$path;}
require ABSPATH.'wp-includes/class-wp-admin-bar.php';
$bar=new WP_Admin_Bar();
$bar->add_node(['id'=>'wp-logo','title'=>'Original core','icon'=>'core-admin/wordpress','meta'=>['menu_title'=>'Original core']]);
$bar->add_group(['id'=>'wp-logo-external','parent'=>'wp-logo']);
$bar->add_node(['id'=>'about','parent'=>'wp-logo','title'=>'Original about']);
$bar->add_node(['id'=>'wporg','parent'=>'wp-logo-external','title'=>'Original external']);
$bar->add_node(['id'=>'qa-direct','parent'=>'wp-logo','title'=>'Extension direct']);
$bar->add_node(['id'=>'qa-group','parent'=>'wp-logo-external','title'=>'Extension grouped']);
$bar->add_node(['id'=>'qa-nested','parent'=>'about','title'=>'Extension nested','href'=>'/admin/custom.php']);
$bar->add_node(['id'=>'qa-other','title'=>'Other extension']);
$bar->add_node(['id'=>'comments','title'=>'Comments']);
$hooks['admin_bar_menu'][0]($bar);
$brand=$bar->get_node('wp-logo');
check(str_contains($brand->title,'Brendy:CMS')&&str_contains($brand->title,'brendy-toolbar-mark')&&str_contains($brand->title,'/brendy-cms/mark.svg')&&$brand->href===admin_url()&&$brand->icon===false&&$brand->meta['menu_title']==='Brendy:CMS','toolbar core identifier retained and visible brand replaced');
check(!$bar->get_node('about')&&!$bar->get_node('wporg')&&$bar->get_node('comments'),'stock promotion removed while comment moderation preserved');
check($bar->get_node('qa-direct')->parent==='wp-logo'&&$bar->get_node('qa-group')->parent==='wp-logo-external','direct and grouped extension children retained');
check($bar->get_node('qa-nested')->parent==='wp-logo'&&$bar->get_node('qa-nested')->href==='/admin/custom.php','child of removed stock item reparented without changing URL');
check($bar->get_node('qa-other')->title==='Other extension','unrelated extension node unchanged');
$hooks['admin_bar_menu'][0]($bar);
check($bar->get_node('qa-direct')->parent==='wp-logo'&&$bar->get_node('qa-nested')->parent==='wp-logo','toolbar branding idempotent');
// Frontend toolbar and taxonomy discovery must not force-enable disabled preferences.
$logged_in=true;$toolbar_visible=false;$inline_css=[];
function is_user_logged_in(){return $GLOBALS['logged_in'];}
function is_admin_bar_showing(){return $GLOBALS['toolbar_visible'];}
function wp_add_inline_style($handle,$css){$GLOBALS['inline_css'][]=[$handle,$css];}
$mu=[WPMU_PLUGIN_DIR.'/brendy-cms.php'];$theme='brendy-starter';$opts['active_plugins']=[];$_GET=[];
$pref=$hooks['show_admin_bar'][0];
check(!$pref(true),'clean starter keeps original public shell');
$opts['active_plugins']=['third-party/main.php'];
check($pref(true)&&!$pref(false),'extension toolbar respects existing user preference');
$_GET=['brendy_edit'=>'1'];check(!$pref(true),'native inline editor avoids competing toolbars');$_GET=[];
$logged_in=false;check(!$pref(true),'anonymous visitors never gain toolbar through branding');$logged_in=true;
$opts['active_plugins']=[];$theme='imported-block-theme';check($pref(true),'imported theme keeps authorized toolbar');
brendy_frontend_toolbar_style();check($inline_css===[],'hidden toolbar loads no extra styles');
$toolbar_visible=true;brendy_frontend_toolbar_style();
check(count($inline_css)===1&&$inline_css[0][0]==='admin-bar'&&str_contains($inline_css[0][1],'#wpadminbar')&&!str_contains($inline_css[0][1],'.wp-core-ui'),'frontend CSS scoped to core toolbar handle');
check(str_contains($inline_css[0][1],'.brendy-toolbar-mark')&&str_contains($inline_css[0][1],'max-width:782px')&&str_contains($inline_css[0][1],'.brendy-toolbar-label'),'desktop and mobile toolbar receive original mark without global theme styles');
foreach(['feed_links_extra_show_category_feed','feed_links_extra_show_tag_feed','feed_links_show_comments_feed','feed_links_extra_show_post_comments_feed'] as $hook){
    $cb=$hooks[$hook][0];check($cb(true)&&!$cb(false),'imported theme feed preference '.$hook);
    $theme='brendy-starter';check(!$cb(true),'clean starter suppresses '.$hook);
    $theme='imported-block-theme';
}
// Branding must not discard headers owned by imported integrations.
$theme='imported-block-theme';$opts['active_plugins']=[];
check(brendy_public_identity_headers($headers)===$headers,'imported theme identity and discovery headers preserved');
$theme='brendy-starter';$opts['active_plugins']=['third-party/main.php'];
check(brendy_public_identity_headers($headers)===$headers,'third-party plugin headers preserved');
$opts['active_plugins']=[];$multi=true;
check(brendy_public_identity_headers($headers)===$headers,'multisite headers preserved');
$multi=false;
check(!isset(brendy_public_identity_headers($headers)['x-PINGBACK']),'clean starter still suppresses platform headers');
$credit_filter=$hooks['admin_footer_text'][0];
check(count($hooks['admin_footer_text'])===1 && $credit_filter('<span id="footer-thankyou">Core credit</span>')===brendy_brand_credit(),'single branded administration credit');
check($credit_filter('<span id="custom-credit">External legal credit</span>')==='<span id="custom-credit">External legal credit</span>','extension-owned footer preserved');
check(brendy_admin_update_footer('')==='Brendy:CMS'&&brendy_admin_update_footer('External update status')==='External update status','brand update footer preserves previous extension output');
function remove_filter($hook,$callback,$priority=10){$GLOBALS['removed'][]=$hook.':'.$callback.':'.$priority;}
$removed=[];$hooks['admin_init'][0]();
check(in_array('update_footer:core_update_footer:10',$removed,true)&&in_array('brendy_admin_update_footer',$hooks['update_footer'],true),'only core update footer callback replaced');

foreach (['about.php','credits.php','freedoms.php','privacy.php','contribute.php'] as $pagenow) {
    check(brendy_identity_translation('WordPress — GPL', 'default')==='WordPress — GPL','upstream legal attribution preserved '.$pagenow);
}
unset($pagenow);
check(brendy_identity_translation('WordPress post','default')==='Brendy:CMS post','normal branding remains after legal screen');
check(str_contains(brendy_brand_credit(),'Powered by Brendigo') && str_contains(brendy_brand_credit(),'https://brendigo.com') && str_contains(brendy_brand_credit(),'noopener noreferrer'),'official branded credit with safe external link');
check($hooks['login_headerurl'][0]()==='https://brendigo.com','fallback login uses official brand website');
ob_start();$hooks['login_footer'][0]();$credit=ob_get_clean();
check(str_contains($credit,brendy_brand_credit()),'fallback login uses same branded credit');
// The fallback mark must not override a user-configured icon or extension-owned admin head.
function has_site_icon(){return $GLOBALS['qa_site_icon'];}
$opts['siteurl']='https://example.test:8443/site';$theme='brendy-starter';$opts['active_plugins']=[];$qa_site_icon=false;
ob_start();brendy_fallback_site_icon();$mark=ob_get_clean();
check(str_contains($mark,'/site/cms-assets/content/mu-plugins/brendy-cms/mark.svg'),'fallback uses neutral Brendy icon URL');
ob_start();brendy_admin_fallback_site_icon();check(ob_get_clean()===$mark,'first-party native administration has fallback icon');
$qa_site_icon=true;ob_start();brendy_fallback_site_icon();check(ob_get_clean()==='','configured site icon wins');
$qa_site_icon=false;$opts['active_plugins']=['third-party/main.php'];ob_start();brendy_admin_fallback_site_icon();check(ob_get_clean()==='','third-party admin head preserved');
$editor_inline=[];
function wp_add_inline_script($handle,$script,$position){$GLOBALS['editor_inline'][]=[$handle,$script,$position];}
brendy_enqueue_editor_identity();
check(count($editor_inline)===1&&$editor_inline[0][0]==='wp-i18n'&&$editor_inline[0][2]==='after','editor identity registered before dependent editor scripts');
check(str_contains($editor_inline[0][1],'i18n.gettext_default')&&str_contains($editor_inline[0][1],'labels.indexOf(original)')&&!str_contains($editor_inline[0][1],'document.title'),'editor branding uses allowlisted core translations without mutating document or plugin domains');
foreach ([
 ['WordPress tutorials ‹ WordPress club &#8212; WordPress','WordPress tutorials ‹ WordPress club &#8212; Brendy:CMS'],
 ['WordPress club — Brendy:CMS','WordPress club — Brendy:CMS'],
 ['WordPress connector','WordPress connector'],
 ['WordPress club &mdash; WordPress','WordPress club &mdash; Brendy:CMS'],
 ['WordPress club — WordPress','WordPress club — Brendy:CMS'],
 ['WordPress club — WordPress integration','WordPress club — WordPress integration'],
] as [$input,$expected]) { check(brendy_admin_title($input)===$expected,'administration title preserves user and extension labels '.$input); }
echo "TOTAL $n\n";
