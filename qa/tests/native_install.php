<?php
error_reporting(E_ALL);
define('ABSPATH',rtrim(getenv('BRENDY_ROOT'),'/').'/');
require ABSPATH.'wp-content/mu-plugins/brendy-cms/brendy-install.php';
function esc_html($s){return htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function esc_attr($s){return esc_html($s);}
function language_attributes(){echo 'lang="hr"';}
function __($s){return $s;}
function _e($s){echo esc_html($s);}
function _x($s,$c){return $s;}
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
$a=strpos($s,'<form method="post" action="setup-config.php?step=2">');$b=strpos($s,'</form>',$a)+strlen('</form>');
$autofocus='';$_GET=[];$_POST=[];
ob_start();brendy_install_header('Postavljanje baze podataka');echo '<h1>Postavljanje veze s bazom</h1>';eval('?>'.substr($s,$a,$b-$a));brendy_install_footer();$db=ob_get_clean();
$_POST=['weblog_title'=>'Test <script>alert(1)</script>','user_name'=>'qa-admin','admin_email'=>'qa@example.test','admin_password'=>'SENSITIVE_PREVIOUS_PASSWORD','admin_password2'=>'SENSITIVE_PREVIOUS_PASSWORD'];
ob_start();display_header();display_setup_form('Lozinke se ne podudaraju.');brendy_install_footer();$install=ob_get_clean();
foreach(['database'=>$db,'site'=>$install] as $name=>$html){
 file_put_contents($out.'/native-install-'.$name.'.html',$html);
 check(str_contains($html,'Powered by Brendigo')&&str_contains($html,'Brendy:CMS')&&str_contains($html,'</main><footer'),'shared shell '.$name);
 $mark='data:image/svg+xml;base64,'.base64_encode(file_get_contents(ABSPATH.'wp-content/mu-plugins/brendy-cms/mark.svg'));
 check(str_contains($html,'<link rel="icon" type="image/svg+xml" href="'.$mark.'">')&&str_contains($html,'<img src="'.$mark.'" alt="" width="48" height="48">'),'canonical local Brendy mark and favicon '.$name);
 $without_mark=str_replace('<link rel="icon" type="image/svg+xml" href="'.$mark.'">','',$html);
 check(!preg_match('/<script\b|<link\b|wp-core-ui|wp-includes|wp-content|wp-admin|wordpress/i',$without_mark),'no legacy assets or brand '.$name);
 check(!str_contains($html,'SENSITIVE_PREVIOUS_PASSWORD'),'no password reflection '.$name);
}
check(str_contains($install,'&lt;script&gt;')&&!str_contains($install,'<script>'),'title escaped');
check(str_contains($install,'role="alert"'),'validation announced');
check(str_contains($install,'name="language" value="hr"'),'Croatian locale retained in form');
check(brendy_install_local_language('', ['hr'])==='hr','bundled Croatian default');
check(brendy_install_local_language('de_DE',['hr'])==='de_DE','explicit locale retained');
check(brendy_install_local_language('',[])==='','missing local translation fallback retained');
check(brendy_install_password_valid('')&&brendy_install_password_valid('123456789012'),'generated or 12-character password accepted');
check(!brendy_install_password_valid('short')&&!brendy_install_password_valid(str_repeat('č',6)),'short ASCII and Unicode passwords rejected');
check(brendy_install_password_valid(str_repeat('č',12)),'Unicode character count');
check(!str_contains($i,'wp_print_scripts(')&&!str_contains($s,'wp_print_scripts(')&&!str_contains($i,'wp_admin_css(')&&!str_contains($s,'wp_admin_css('),'both controllers independent of core assets');
check(str_contains($i,'brendy_install_password_valid( $admin_password )'),'server enforces password minimum');
echo "TOTAL $n\n";
