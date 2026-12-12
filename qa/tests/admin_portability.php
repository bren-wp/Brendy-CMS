<?php
error_reporting(E_ALL);
define('ABSPATH', rtrim(getenv('BRENDY_ROOT'), '/').'/');
$hooks=[]; $removed=[]; $caps=[]; $ajax=false; $nonce=false; $n=0;
function add_action($name,$callback,...$args){global $hooks;$hooks[$name][]=$callback;}
function add_filter($name,$callback,...$args){add_action($name,$callback);}
function remove_menu_page($page){global $removed;$removed[]=$page;}
function remove_submenu_page($parent,$page){global $removed;$removed[]=$page;}
function current_user_can($cap){global $caps;return in_array($cap,$caps,true);}
function wp_doing_ajax(){global $ajax;return $ajax;}
function wp_die($message,$title='',$args=[]){throw new RuntimeException('blocked:'.($args['response']??0));}
function wp_send_json_error($data=null,$status=null){throw new RuntimeException('json:'.($status??0));}
function __($s){return $s;}
function check_ajax_referer($action,$key){global $nonce;if(!$nonce)throw new RuntimeException('nonce');}
function wp_get_user_request($id){throw new RuntimeException('core-request-lookup');}
function admin_url($path=''){return 'https://example.test/admin/'.$path;}
function add_query_arg($args,$url){return $url.'?'.http_build_query($args);}
function brendy_clean_public_theme(){return true;}
function check($ok,$label){global $n;if(!$ok)throw new RuntimeException('FAIL '.$label);echo "PASS $label\n";++$n;}
function outcome($fn){try{$fn();return 'allowed';}catch(RuntimeException $e){return $e->getMessage();}}
$m=ABSPATH.'wp-content/mu-plugins/brendy-cms/';
require $m.'administration.php';
require $m.'workspace.php';
require ABSPATH.'wp-admin/includes/ajax-actions.php';
brendy_prune_admin_menu();
check(empty($hooks['admin_head']),'administration does not remove native contextual help');
$gate=$hooks['admin_init'][0];
function __return_false(){return false;}
function get_user_locale(){return 'hr';}
function network_admin_url($path=''){return 'https://example.test/admin/'.$path;}
$key='pre_site_transient_popular_importers_'.md5(get_user_locale().wp_get_wp_version());
check(!isset($hooks[$key]),'import catalog filter does not affect unrelated screens');
$hooks['load-import.php'][0]();
check($hooks[$key][0](false)===['translated'=>true,'importers'=>[]],'native importer catalogue bypasses remote fetch');
$translate=$hooks['gettext'][count($hooks['gettext'])-1];
check($translate('original','No importers are available.','default')==='Nema aktivnih alata za uvoz sadržaja.','native importer empty state branded');
check($translate('external','No importers are available.','external')==='external','external importer translation preserved');
$zip=$hooks['import_filters'][0];ob_start();$zip();$empty=ob_get_clean();check($empty==='','ZIP link requires capability');
$caps=['install_plugins'];ob_start();$zip();$upload=ob_get_clean();check(str_contains($upload,'tab=upload')&&!str_contains($upload,'tab=search'),'native import ZIP link retained');$caps=[];
foreach(['import.php','export.php','export-personal-data.php','erase-personal-data.php','edit-comments.php','options-discussion.php','options-writing.php','options-connectors.php','link-manager.php','link-add.php','link.php','edit-tags.php?taxonomy=link_category'] as $page){
    $pagenow=$page;$_REQUEST=[];
    check(!in_array($page,$removed,true)&&outcome($gate)==='allowed','core screen preserved '.$page);
}
foreach (['about.php','credits.php','freedoms.php','privacy.php','contribute.php'] as $page) {
    $pagenow=$page;$_REQUEST=[];
    check(in_array($page,$removed,true)&&outcome($gate)==='allowed','upstream information hidden only in menu, direct core access preserved '.$page);
}
$pagenow='admin-ajax.php';$ajax=true;
foreach(['wp-privacy-export-personal-data','wp-privacy-erase-personal-data'] as $action){
    $_REQUEST=['action'=>$action];check(outcome($gate)==='allowed','core privacy dispatcher preserved '.$action);
}
$_REQUEST=['action'=>'install-plugin'];check(outcome($gate)==='json:403','existing catalog restriction retained');
$_POST=['id'=>1];
check(outcome('wp_ajax_wp_privacy_export_personal_data')==='json:0','export capability enforced by core');
check(outcome('wp_ajax_wp_privacy_erase_personal_data')==='json:0','erase capability enforced by core');
$caps=['erase_others_personal_data'];
check(outcome('wp_ajax_wp_privacy_erase_personal_data')==='json:0','erase also requires delete_users');
$caps=['import','export','export_others_personal_data','erase_others_personal_data','delete_users'];
check(outcome('wp_ajax_wp_privacy_export_personal_data')==='nonce','export nonce enforced by core');
check(outcome('wp_ajax_wp_privacy_erase_personal_data')==='nonce','erase nonce enforced by core');
$nonce=true;
check(outcome('wp_ajax_wp_privacy_export_personal_data')==='core-request-lookup','authorized export reaches core request validation');
check(outcome('wp_ajax_wp_privacy_erase_personal_data')==='core-request-lookup','authorized erase reaches core request validation');
$links=brendy_workspace_links();
check(($links['compatibility'][1]??null)===admin_url('index.php?brendy_advanced=1'),'clean starter provides branded advanced dashboard');
foreach(['import'=>'import.php','export'=>'export.php','privacy-export'=>'export-personal-data.php','privacy-erase'=>'erase-personal-data.php'] as $key=>$path){
    check(($links[$key][1]??null)===admin_url($path),'native navigation '.$key);
}
$caps=['edit_posts','manage_options'];$links=brendy_workspace_links();
check(($links['comments'][1]??null)===admin_url('edit-comments.php')&&($links['discussion'][1]??null)===admin_url('options-discussion.php'),'comment and discussion navigation available with required capabilities');
check(($links['writing'][1]??null)===admin_url('options-writing.php?brendy_advanced=1'),'writing settings linked for administrators');
check(($links['connectors'][1]??null)===admin_url('options-connectors.php?brendy_advanced=1'),'connector settings linked for administrators');
$caps=['erase_others_personal_data'];$links=brendy_workspace_links();
check(!isset($links['writing'])&&!isset($links['connectors']),'advanced settings navigation requires manage_options');
check(!isset($links['comments'])&&!isset($links['discussion']),'comment navigation requires standard capabilities');
check(!isset($links['import'],$links['export'],$links['privacy-export'],$links['privacy-erase'])&&!array_intersect(['import','export','privacy-export','privacy-erase'],array_keys($links)),'tools not linked without all required capabilities');
$stock=['featured'=>'Featured','popular'=>'Popular','search'=>'Search','upload'=>'Upload','qa-extension'=>'Extension'];
check(brendy_local_plugin_tabs($stock)===['upload'=>'Upload','qa-extension'=>'Extension'],'local ZIP tab default, stock catalogue hidden, extension tab preserved');
check(brendy_local_plugin_tabs(['featured'=>'Featured'])===['featured'=>'Featured'],'never fabricate upload capability');
check($hooks['install_plugins_tabs'][0]==='brendy_local_plugin_tabs','native plugin tab filter registered');
ob_start();$hooks['admin_head-plugin-install.php'][0]();$css=ob_get_clean();check(str_contains($css,'.plugin-install-tab-upload > .upload-view-toggle'),'native plugin browse toggle hidden only on upload tab');
$caps=['upload_themes'];ob_start();$hooks['admin_head-theme-install.php'][0]();$css=ob_get_clean();check(str_contains($css,'.upload-theme{display:block')&&str_contains($css,'.theme-browser'),'native theme ZIP form remains visible, catalogue hidden');
$caps=[];ob_start();$hooks['admin_head-theme-install.php'][0]();$css=ob_get_clean();check(str_contains($css,'.upload-theme{display:none'),'theme upload presentation respects capability');
class WP_Error { public function __construct( public $code, public $message ) {} }
foreach (['plugins'=>['plugin-install.php','query_plugins','plugin_information'],'themes'=>['theme-install.php','query_themes','theme_information']] as $kind=>$contract) {
    [$screen,$query,$detail]=$contract;
    $filter=$hooks[$kind.'_api'][0];
    $pagenow='admin.php';check($filter(false,$query)===false,'extension API query preserved '.$kind);
    $pagenow='admin-ajax.php';check($filter(false,$query)===false,'extension AJAX API query preserved '.$kind);
    $pagenow=$screen;check($filter(false,$query) instanceof WP_Error,'core catalogue UI restriction '.$kind);
    check($filter(false,$detail)===false,'package detail API preserved '.$kind);
    $provider=(object)['items'=>[]];check($filter($provider,$query)===$provider,'prior provider response preserved '.$kind);
}
$notice_output=[];$removed_actions=[];$core_update=(object)['response'=>'latest'];$multi=false;
function is_multisite(){return $GLOBALS['multi'];}
function get_preferred_from_update_core(){return $GLOBALS['core_update'];}
function esc_url($url){return htmlspecialchars($url,ENT_QUOTES);}
function wp_admin_notice($message,$args){$GLOBALS['notice_output'][]=[$message,$args];}
function remove_action($hook,$callback,$priority=10){$GLOBALS['removed_actions'][]=[$hook,$callback,$priority];}
brendy_register_core_update_notice();
check($removed_actions===[['admin_notices','update_nag',3],['admin_notices','maintenance_nag',10]],'only known core announcement and maintenance notice replaced');
check(in_array('brendy_core_update_notice',$hooks['admin_notices'],true),'Brendy warning registered');
$pagenow='index.php';$caps=['manage_options','update_core'];
brendy_core_update_notice();check($notice_output===[],'no notice when upstream reports latest');
$core_update=(object)['response'=>'upgrade','current'=>'99.99'];
brendy_core_update_notice();check(count($notice_output)===1&&str_contains($notice_output[0][0],'Brendy:CMS')&&str_contains($notice_output[0][0],'brendy-updates')&&!str_contains($notice_output[0][0],'99.99')&&!str_contains($notice_output[0][0],'wordpress.org'),'upstream availability warns without falsely announcing a Brendy release');
$caps=[];brendy_core_update_notice();check(count($notice_output)===2&&!str_contains($notice_output[1][0],'<a')&&str_contains($notice_output[1][0],'administrator'),'nonadministrator receives warning without privileged link');
$multi=true;brendy_core_update_notice();check(count($notice_output)===2,'multisite respects upstream capability restriction');
$multi=false;$pagenow='update-core.php';brendy_core_update_notice();check(count($notice_output)===2,'native update screen avoids duplicate warning');
$failed_update=false;
function get_site_option($key){return $key==='auto_core_update_failed'?$GLOBALS['failed_update']:false;}
function wp_get_wp_version(){return '7.1.0';}
check(in_array('brendy_core_maintenance_notice',$hooks['admin_notices'],true),'Brendy maintenance warning registered');
unset($upgrading);
check(!brendy_core_maintenance_pending(),'no warning without failed update');
foreach ([
 [false,'7.1.0',false],[false,'7.1.1',true],[true,'7.1.0',true],[true,'7.0.0',false]
] as [$critical,$attempted,$expected]) {
 $failed_update=['critical'=>$critical,'attempted'=>$attempted];
 check(brendy_core_maintenance_pending()===$expected,'maintenance version comparison '.(int)$critical.' '.$attempted);
}
$failed_update=false;$upgrading=true;
check(brendy_core_maintenance_pending(),'active maintenance preserved');
$caps=['manage_options','update_core'];brendy_core_maintenance_notice();
check(count($notice_output)===3&&str_contains($notice_output[2][0],'brendy-updates')&&str_contains($notice_output[2][0],'Brendy:CMS'),'administrator receives branded maintenance and recovery link');
$caps=[];brendy_core_maintenance_notice();
check(count($notice_output)===4&&!str_contains($notice_output[3][0],'<a'),'nonadministrator receives maintenance warning without privileged link');
unset($upgrading);brendy_core_maintenance_notice();check(count($notice_output)===4,'no spurious maintenance warning');
$cached_updates=[];$recovery_mode=false;
function get_site_transient($key){return $GLOBALS['cached_updates'][$key]??false;}
function wp_is_recovery_mode(){return $GLOBALS['recovery_mode'];}
function esc_html($value){return htmlspecialchars((string)$value,ENT_QUOTES);}
$caps=[];check(brendy_notification_items()===[],'notification snapshot denies unprivileged user');
ob_start();brendy_notifications_render();check(ob_get_clean()==='','notification view denies unprivileged user');
$caps=['manage_options','update_core','update_plugins','update_themes'];$core_update=(object)['response'=>'latest'];
$cached_updates=['update_plugins'=>(object)['response'=>['example/example.php'=>(object)[]]],'update_themes'=>(object)['response'=>[]]];
$items=brendy_notification_items();check(count($items)===1&&$items[0]['target']==='plugins','cached package updates reported by type');
$cached_updates=[];$core_update=null;check(count(brendy_notification_items())===3,'unknown metadata is not described as up to date');
$failed_update=['critical'=>true,'attempted'=>'7.1.0'];$recovery_mode=true;
$items=brendy_notification_items();check($items[0]['severity']==='error'&&$items[0]['target']==='updates'&&$items[1]['target']==='compatibility','critical maintenance and recovery remain visible');
$multi=true;check(brendy_notification_items()[0]['target']==='','no site recovery link on multisite');$multi=false;
$links=brendy_workspace_links();check(($links['notifications'][1]??null)===brendy_workspace_url('notifications'),'native notification center linked');
ob_start();brendy_notifications_render();$html=ob_get_clean();check(str_contains($html,'role="alert"')&&str_contains($html,'brendy-updates')&&!str_contains($html,'wordpress.org'),'native center renders branded critical status and recovery link');
check(brendy_update_landing_target('GET',[],false,true,true),'plain privileged update landing routes to Brendy');
foreach ([
 ['POST',[],false,true,true],['HEAD',[],false,true,true],['GET',[],true,true,true],
 ['GET',[],false,false,true],['GET',[],false,true,false],
 ['GET',['brendy_advanced'=>'1'],false,true,true],['GET',['force-check'=>'1'],false,true,true],
 ['GET',['action'=>'do-plugin-upgrade','_wpnonce'=>'token'],false,true,true],
 ['GET',['action'=>'do-core-upgrade'],false,true,true],['GET',['brendy_advanced'=>['1']],false,true,true]
] as [$method,$query,$network,$manage,$update]) {
 check(!brendy_update_landing_target($method,$query,$network,$manage,$update),'noncanonical or unauthorized update request preserved '.json_encode([$method,$query,$network,$manage,$update]));
}
check(count($hooks['load-update-core.php']??[])===1,'update landing hook registered');
$caps=['manage_options'];check(!brendy_can_manage_updates(),'management capability alone cannot authorize update access');
foreach(['update_core','update_plugins','update_themes','update_languages'] as $cap){$caps=[$cap];check(brendy_can_manage_updates(),'standard update capability preserved '.$cap);}
foreach ([null,false,(object)[],(object)['response'=>'unexpected']] as $core_update){check(brendy_core_update_state()==='unknown','missing or unexpected core metadata stays unknown');}
$core_update=(object)['response'=>'latest'];check(brendy_core_update_state()==='latest','known latest cache recognized');
$core_update=(object)['response'=>'upgrade'];check(brendy_core_update_state()==='upgrade','known upgrade cache recognized');
$sample=['overview'=>['Pregled','/overview'],'posts'=>['Objave','/posts'],'plugins'=>['Dodaci','/plugins'],'compatibility'=>['Napredno','/advanced'],'custom'=>['Vanjski alat','/external']];
$groups=brendy_workspace_navigation_groups($sample);$flat=[];
foreach($groups as $group){check(!array_intersect_key($flat,$group),'navigation group does not duplicate links');$flat+=$group;}
check($flat===$sample,'presentation groups preserve all example destinations and unknown links');
check(array_keys($groups)===['Radni prostor','Sadržaj','Proširenja','Održavanje i alati','Ostalo'],'navigation groups present only available categories');
check(brendy_workspace_navigation_groups([])===[],'empty navigation adds no links');
echo "TOTAL $n\n";
