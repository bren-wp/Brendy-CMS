<?php
/** Isolated contract checks; no commerce engine, database, or payment network. */
error_reporting(E_ALL);
define('ABSPATH',rtrim(getenv('BRENDY_ROOT'),'/').'/');
$admin=false;$catalogue_access=false;$product_access=true;$hooks=[];$n=0;
function add_filter($hook,$callback,...$a){$GLOBALS['hooks'][$hook]=$callback;}
function add_action($hook,$callback,...$a){add_filter($hook,$callback,...$a);}
function current_user_can($cap,...$args){return $cap==='manage_options' ? $GLOBALS['admin'] : ($cap==='edit_post' ? $GLOBALS['product_access'] : $GLOBALS['catalogue_access']);}
class TestErrors {public $errors=[]; function add($code,$msg){$this->errors[$code]=$msg;}}
function check($ok,$label){if(!$ok)throw new RuntimeException('FAIL '.$label);++$GLOBALS['n'];echo "PASS $label\n";}
require ABSPATH.'wp-content/mu-plugins/brendy-cms/shop.php';
$p=[BRENDY_SHOP_PACKAGE=>['Version'=>'test']];
check(brendy_shop_state([],false,false)==='missing','missing package');
check(brendy_shop_state([],true,true)==='missing','missing package never reported loaded');
check(brendy_shop_state($p,false,true)==='inactive','inactive package');
check(brendy_shop_state($p,true,false)==='unavailable','active but unloaded package');
check(brendy_shop_state($p,true,true)==='active','loaded active package');
foreach(['activate','deactivate'] as $op)check(brendy_shop_return_allowed('shop','plugins',$op,BRENDY_SHOP_PACKAGE),'valid shop '.$op);
foreach([['shop','themes','activate',BRENDY_SHOP_PACKAGE],['shop','plugins','upload',BRENDY_SHOP_PACKAGE],['shop','plugins','activate','other/other.php'],['https://evil.test','plugins','activate',BRENDY_SHOP_PACKAGE],['shop','plugins',['activate'],BRENDY_SHOP_PACKAGE]] as $a)check(!brendy_shop_return_allowed(...$a),'invalid return contract '.json_encode($a));
$options=['woocommerce_enable_guest_checkout'=>'yes','woocommerce_enable_signup_and_login_from_checkout'=>'no','woocommerce_enable_myaccount_registration'=>'no','woocommerce_enable_checkout_login_reminder'=>'no','woocommerce_enable_delayed_account_creation'=>'no','woocommerce_enable_signup_from_checkout_for_subscriptions'=>'no'];
check(brendy_shop_guest_ready($options),'basic guest settings');
foreach($options as $key=>$v){$copy=$options;$copy[$key]=$v==='yes'?'no':'yes';check(!brendy_shop_guest_ready($copy),'reject conflicting '.$key);unset($copy[$key]);check(!brendy_shop_guest_ready($copy),'reject absent '.$key);}
check(!isset($hooks['woocommerce_registration_errors']),'commerce engine owns registration validation without Brendy veto');
$settings=brendy_shop_customer_settings($options);
check(count($settings)===4&&$settings['woocommerce_enable_guest_checkout']['state']==='enabled'&&$settings['woocommerce_enable_myaccount_registration']['state']==='disabled','guest and registration modes reported independently');
$enabled=$options;$enabled['woocommerce_enable_myaccount_registration']='yes';$enabled['woocommerce_enable_signup_and_login_from_checkout']='yes';
$settings=brendy_shop_customer_settings($enabled);
check($settings['woocommerce_enable_myaccount_registration']['state']==='enabled'&&$settings['woocommerce_enable_signup_and_login_from_checkout']['state']==='enabled','customer registration settings recognized');
foreach([null,'',true,1,[], 'unexpected'] as $value){$settings=brendy_shop_customer_settings(['woocommerce_enable_myaccount_registration'=>$value]);check($settings['woocommerce_enable_myaccount_registration']['state']==='unknown','invalid or missing registration setting never treated as enabled');}
check($options['woocommerce_enable_myaccount_registration']==='no','status reporting does not mutate settings');
$admin=true;
$theme=ABSPATH.'wp-content/themes/brendy-starter/';check(str_contains(file_get_contents($theme.'functions.php'),"add_theme_support( 'woocommerce' )"),'starter declares commerce support');check(str_contains(file_get_contents($theme.'index.php'),'woocommerce_content()')&&str_contains(file_get_contents($theme.'woocommerce.php'),"'/index.php'"),'commerce template uses starter shell');
$ids=['shop'=>1,'cart'=>2,'checkout'=>3,'myaccount'=>4];$statuses=[1=>'publish',2=>'publish',3=>'publish',4=>'publish'];$urls=[1=>'/shop',2=>'/cart',3=>'/checkout',4=>'/account'];
$types=[1=>'page',2=>'page',3=>'page',4=>'page'];$passwords=[];
$read=function()use(&$ids,&$statuses,&$urls,&$types,&$passwords){return brendy_shop_pages(fn($key)=>$ids[$key],fn($id)=>isset($statuses[$id])?(object)['post_status'=>$statuses[$id],'post_type'=>$types[$id]??'','post_password'=>$passwords[$id]??'']:null,fn($id)=>$urls[$id]??false);};
$pages=$read();check(count(array_filter($pages,fn($p)=>$p['ready']))===4,'four configured public pages including customer account');
$ids['myaccount']=3;$pages=$read();check(!$pages['myaccount']['ready']&&!$pages['checkout']['ready'],'account and checkout duplicate rejected');$ids['myaccount']=4;
$statuses[2]='draft';$pages=$read();check(!$pages['cart']['ready']&&$pages['cart']['url']==='','draft cart not linked');
$statuses[2]='publish';$ids['checkout']=-1;$pages=$read();check(!$pages['checkout']['ready'],'missing checkout');
$ids['checkout']=2;$pages=$read();check(!$pages['cart']['ready']&&!$pages['checkout']['ready']&&$pages['shop']['ready'],'duplicate page assignments rejected');
$ids['checkout']=3;$urls[3]=false;$pages=$read();check(!$pages['checkout']['ready'],'invalid permalink rejected');
$statuses[1]='private';$pages=$read();check(!$pages['shop']['ready']&&$pages['shop']['url']==='','private page not linked');
$statuses[1]='publish';$types[1]='post';$pages=$read();check(!$pages['shop']['ready'],'wrong post type rejected');
$types[1]='page';$passwords[1]='protected';$pages=$read();check(!$pages['shop']['ready'],'protected page not considered ready');
class WC_Product {
 function get_id(){return 8;}function get_name(){return 'Test <product>';}function get_sku(){return 'A-8';}function get_status(){return 'publish';}function get_stock_status(){return 'instock';}function managing_stock(){return true;}function get_stock_quantity(){return 0;}
}
$args=[];$catalogue=brendy_shop_catalogue(function($a)use(&$args){$args=$a;return (object)['products'=>[new WC_Product()],'total'=>25,'max_num_pages'=>2];},2);
check($args['limit']===20&&$args['page']===2&&$args['paginate']===true,'bounded product query');
check($catalogue['rows'][0]['quantity']===0&&$catalogue['rows'][0]['id']===8,'preserve zero stock and product identity');
check($catalogue['total']===25&&$catalogue['pages']===2,'engine pagination retained');
check(brendy_shop_catalogue(fn($a)=>(object)['products'=>[],'total'=>0,'max_num_pages'=>0],0)['page']===1,'empty product result');
check(brendy_shop_catalogue(fn($a)=>(object)['products'=>[],'total'=>0,'max_num_pages'=>0],99999)['page']===10000,'bounded page number');
check(brendy_shop_catalogue(fn($a)=>false,1)===null,'unavailable engine fails closed');
check(brendy_shop_catalogue(fn($a)=>throw new RuntimeException('database'),1)===null,'engine error fails closed');
check(brendy_shop_catalogue(fn($a)=>(object)['products'=>[new stdClass()],'total'=>1,'max_num_pages'=>1],1)===null,'invalid product rejected');
check(brendy_shop_catalogue(fn($a)=>(object)['products'=>array_fill(0,21,new WC_Product()),'total'=>21,'max_num_pages'=>2],1)===null,'oversized product response rejected');
check(brendy_shop_catalogue(fn($a)=>(object)['products'=>[],'total'=>'bad','max_num_pages'=>0],1)===null,'invalid engine totals rejected');
ob_start();brendy_shop_catalogue_render();check(ob_get_clean()==='','missing product capability prevents rendering');
function wc_get_products($args){$GLOBALS['last_args']=$args;return (object)['products'=>[new WC_Product()],'total'=>25,'max_num_pages'=>2];}
function esc_html($s){return htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}function esc_url($s){return esc_html($s);}function admin_url($p){return '/admin/'.$p;}function brendy_workspace_url($page){return '/admin/admin.php?page=brendy-'.$page;}function add_query_arg($key,$value,$url){return $url.'&'.$key.'='.$value;}
$catalogue_access=true;$_GET['shop_page']='1';ob_start();brendy_shop_catalogue_render();$html=ob_get_clean();
check(str_contains($html,'Test &lt;product&gt;')&&!str_contains($html,'Test <product>'),'product name escaped in native catalogue');
check(str_contains($html,'<td>0</td>')&&str_contains($html,'shop_page=2'),'native stock and pagination visible');
$product_access=false;ob_start();brendy_shop_catalogue_render();$html=ob_get_clean();check(!str_contains($html,'A-8'),'per-product authorization enforced');$product_access=true;
$_GET['shop_page']=['2'];ob_start();brendy_shop_catalogue_render();ob_end_clean();check($last_args['page']===1,'invalid page type uses safe default');
// Test the adapter against WordPress menu tuple contracts, not a commerce runtime.
$badge=' <span class="awaiting-mod">3</span>';
$menu=[55=>['WooCommerce'.$badge,'manage_woocommerce','woocommerce','WooCommerce','menu-top','toplevel_page_woocommerce','data:image/svg+xml;base64,abc'],56=>['WooCommerce Reports','view_woocommerce_reports','external-reports','External title','menu-top','external','dashicons-chart-bar'],57=>['Custom commerce','manage_woocommerce','custom-shop','WooCommerce','menu-top','custom','dashicons-cart']];
$sub=['woocommerce'=>[['WooCommerce','manage_woocommerce','woocommerce','WooCommerce'],['Settings','manage_woocommerce','wc-settings','Settings'],['WooCommerce extension','read','qa-extension','WooCommerce extension']],'other'=>[['WooCommerce','read','woocommerce','WooCommerce']]];
check(brendy_shop_brand_menu($menu,$sub,false)===[$menu,$sub],'inactive engine leaves all navigation untouched');
[$branded,$children]=brendy_shop_brand_menu($menu,$sub,true);
check($branded[55][0]==='Brendy:Shop'.$badge&&$branded[55][3]==='Brendy:Shop'&&$branded[55][6]==='dashicons-cart','commerce brand replaces stock label and icon while retaining badge');
check(array_slice($branded[55],1,2)===array_slice($menu[55],1,2)&&array_slice($branded[55],4,2)===array_slice($menu[55],4,2)&&array_keys($branded)===array_keys($menu),'menu capability slug class hook and position retained');
check($branded[56]===$menu[56]&&$branded[57]===$menu[57],'unrelated top-level menus unchanged');
check($children['woocommerce'][0]===['Brendy:Shop','manage_woocommerce','woocommerce','Brendy:Shop'],'stock child label branded');
check(array_slice($children['woocommerce'],1)===array_slice($sub['woocommerce'],1)&&$children['other']===$sub['other'],'extension children and unrelated menus unchanged');
check(brendy_shop_brand_menu($branded,$children,true)===[$branded,$children],'menu adapter idempotent');
check(brendy_shop_menu_label('WooCommerce extension')==='WooCommerce extension'&&brendy_shop_menu_label(null)===null,'unrelated or malformed label unchanged');
check(is_callable($hooks['admin_menu']??null),'branding hook registered');
$custom=$branded;$custom[55][6]='custom-icon';
check(brendy_shop_brand_menu($custom,$children,true)===[$custom,$children],'already branded custom icon preserved');
foreach(['toplevel_page_woocommerce','woocommerce_page_wc-settings','woocommerce_page_wc-orders','woocommerce_page_wc-status'] as $screen)check(brendy_shop_native_screen($screen,true),'native screen '.$screen);
foreach(['woocommerce_page_external','edit-product','toplevel_page_other','woocommerce_page_wc-admin'] as $screen)check(!brendy_shop_native_screen($screen,true),'unrelated or ambiguous screen '.$screen);
check(!brendy_shop_native_screen('toplevel_page_woocommerce',false),'inactive commerce screen not branded');
$title='WooCommerce &lsaquo; WooCommerce Shop &#8212; Brendy:CMS';
check(brendy_shop_admin_title($title,'WooCommerce','toplevel_page_woocommerce',true)==='Brendy:Shop &lsaquo; WooCommerce Shop &#8212; Brendy:CMS','only stock title prefix rebranded');
check(brendy_shop_admin_title($title,'Custom screen','toplevel_page_woocommerce',true)===$title,'custom original title preserved');
check(brendy_shop_admin_title($title,'WooCommerce','woocommerce_page_external',true)===$title,'extension title preserved');
check(brendy_shop_admin_title($title,'WooCommerce','toplevel_page_woocommerce',false)===$title,'inactive title preserved');
check(is_callable($hooks['admin_title']??null),'admin title adapter registered');
echo 'TOTAL '.$n."\n";
