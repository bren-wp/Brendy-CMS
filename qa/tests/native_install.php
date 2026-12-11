<?php
error_reporting(E_ALL);
define('ABSPATH',rtrim(getenv('BRENDY_ROOT'),'/').'/');
require ABSPATH.'wp-content/mu-plugins/brendy-cms/brendy-install.php';
function esc_html($s){return htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function esc_attr($s){return esc_html($s);}
function language_attributes(){echo 'lang="hr"';}
function __($s){return brendy_install_native_label($s,$s,'default');}
function _e($s){echo esc_html(__($s));}
function _x($s,$c){return $s;}
function _ex($s,$c){echo esc_html(_x($s,$c));}
function esc_attr_e($s){echo esc_attr(__($s));}
function is_rtl(){return false;}
function wp_generate_password($length){return str_repeat('Q', $length);}
function submit_button($label,$class,$name,$wrap,$attrs){echo '<input type="submit" id="'.esc_attr($attrs['id']).'" name="'.esc_attr($name).'" value="'.esc_attr($label).'">';}
function wp_admin_css($handle,$force){
 // Isolated fixture: actual core CSS bytes, with production presentation hook.
 // Real staging separately loads the unmodified dependency graph over HTTP.
 $css=base64_encode(file_get_contents(ABSPATH.'wp-admin/css/install.css'));
 echo brendy_install_native_style_tag('<link rel="stylesheet" href="data:text/css;base64,'.$css.'">',$handle);
}
function wp_unslash($s){return stripslashes($s);}
function sanitize_user($s,$strict){return preg_replace('/[^a-zA-Z0-9_@. -]/','',$s);}
function has_action($s){return false;}
function checked($a,$b){if($a===$b)echo ' checked="checked"';}
function wp_kses($s,$allowed){return strip_tags($s,'<code>');}
class StubDB{public $users='brendy_users';function prepare(...$args){return $args[0];}function esc_like($s){return $s;}function get_var($s){return null;}}
$wpdb=new StubDB();$language='hr';$out=getenv('BRENDY_QA_OUTPUT');$n=0;
function check($b,$s){global $n;if(!$b)throw new RuntimeException('FAIL '.$s);echo "PASS $s\n";++$n;}
// Exercise actual controller view functions, not a separately recreated mock form. DB and translation functions are isolated stubs.
$i=file_get_contents(ABSPATH.'wp-admin/install.php');$s=file_get_contents(ABSPATH.'wp-admin/setup-config.php');
$a=strpos($i,'function display_header(');$b=strpos($i,'// Let\'s check to make sure WP isn\'t already installed.',$a);eval(substr($i,$a,$b-$a));
$_GET=[];$_POST=[];
ob_start();brendy_install_database_form($language);$db=ob_get_clean();
ob_start();brendy_install_database_form($language,true);$db_desktop=ob_get_clean();
$_REQUEST=['language'=>'hr'];$_POST=['weblog_title'=>'Test <script>alert(1)</script>','user_name'=>'qa-admin','admin_email'=>'qa@example.test'];
ob_start();display_header();display_setup_form('Lozinke se ne podudaraju.');brendy_install_native_credit();echo '</body></html>';$install=ob_get_clean();
check(!preg_match('/<input[^>]+autofocus/', $db)&&preg_match('/<input[^>]+autofocus/', $db_desktop),'database autofocus only when explicitly enabled');
foreach(['database'=>$db,'site'=>$install] as $name=>$html){
 file_put_contents($out.'/native-install-'.$name.'.html',$html);
 check(str_contains($html,'Powered by Brendigo')&&str_contains($html,'Brendy:CMS'),'Brendy identity '.$name);
 $mark='data:image/svg+xml;base64,'.base64_encode(file_get_contents(ABSPATH.'wp-content/mu-plugins/brendy-cms/mark.svg'));
 check(str_contains($html,'<link rel="icon" type="image/svg+xml" href="'.$mark.'">'),'canonical local favicon '.$name);
 if($name==='database'){
  check(str_contains($html,'</main><footer')&&str_contains($html,'<img src="'.$mark.'" alt="" width="48" height="48">'),'database shell and canonical mark');
  $without_mark=str_replace('<link rel="icon" type="image/svg+xml" href="'.$mark.'">','',$html);
  check(!preg_match('/<script\b|<link\b|wp-core-ui|wp-includes|wp-content|wp-admin|wordpress/i',$without_mark),'database bootstrap remains independent of legacy assets');
 }else{
  check(str_contains($html,'id="brendy-site-install-style"')&&str_contains($html,'background-image:url("'.$mark.'")'),'native site stylesheet and same canonical mark');
  check(str_contains($html,'wp-core-ui')&&str_contains($html,'id="setup"')&&str_contains($html,'data-pw="QQQQQQQQQQQQQQQQQQ"'),'native form, selector and generated password retained');
 }
 check(!str_contains($html,'SENSITIVE_PREVIOUS_PASSWORD'),'no submitted secret in fixture '.$name);
}
check(str_contains($install,'&lt;script&gt;')&&!str_contains($install,'<script>'),'title escaped');
check(str_contains($install,'Lozinke se ne podudaraju.'),'native validation notice visible');
check(str_contains($install,'name="language" value="hr"'),'Croatian locale retained in form');
check(brendy_install_local_language('', ['hr'])==='hr','bundled Croatian default');
check(brendy_install_local_language('de_DE',['hr'])==='de_DE','explicit locale retained');
check(brendy_install_local_language('',[])==='','missing local translation fallback retained');
check(brendy_install_password_valid('')&&brendy_install_password_valid('123456789012'),'generated or 12-character password accepted');
check(!brendy_install_password_valid('short')&&!brendy_install_password_valid(str_repeat('č',6)),'short ASCII and Unicode passwords rejected');
check(brendy_install_password_valid(str_repeat('č',12)),'Unicode character count');
check(str_contains($i,'wp_print_scripts(')&&str_contains($i,'wp_admin_css(')&&str_contains($s,'wp_admin_css(')&&!str_contains($db,'<script')&&!str_contains($db,'rel="stylesheet"'),'native site dependencies retained and database bootstrap independent');
check(str_contains(file_get_contents(ABSPATH.'wp-content/mu-plugins/brendy-cms/brendy-install.php'),'brendy_install_password_valid( $password )'),'MU-plugin enforces server password minimum');
echo "TOTAL $n\n";
