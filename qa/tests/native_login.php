<?php
error_reporting(E_ALL);define('ABSPATH',rtrim(getenv('BRENDY_ROOT'),'/').'/');define('WPMU_PLUGIN_URL','https://example.test/site/wp-content/mu-plugins');
$clean=true;$recovery=false;$opt=true;$headers=0;$called=0;$n=0;$register=false;
function get_option($key){return $key==='users_can_register'&&$GLOBALS['register'];}
function wp_registration_url(){return site_url('login?action=register','login');}
function brendy_clean_public_theme(){global $clean;return $clean;}function wp_is_recovery_mode(){global $recovery;return $recovery;}function apply_filters($k,$v){global $opt;return $opt;}
function brendy_route_url($u){return str_replace(['/wp-content/','/wp-admin/'],['/cms-assets/content/','/admin/'],$u);}function esc_attr($s){return htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}function esc_html($s){return esc_attr($s);}function esc_url($s){return esc_attr($s);}function nocache_headers(){global $headers;++$headers;}function home_url($p){return 'https://example.test/site'.$p;}function site_url($p,$scheme){return 'https://example.test/site/'.$p;}function wp_lostpassword_url(){return site_url('login?action=lostpassword','login');}function checked($v){if($v)echo 'checked="checked"';}function do_action($name){global $called;if($name==='login_form')++$called;}
class WP_Error{function __construct(public $code=''){}function get_error_code(){return $this->code;}function has_errors(){return $this->code!=='';}}
function check($v,$label){global $n;if(!$v)throw new RuntimeException('FAIL '.$label);++$n;echo "PASS $label\n";}
require ABSPATH.'wp-content/mu-plugins/brendy-cms/login-native.php';
check(brendy_native_login_enabled('login',false,false),'clean default login native');check(brendy_native_login_enabled('lostpassword',false,false),'native recovery enabled');check(!brendy_native_login_enabled('login',true,false),'interim login retained');check(!brendy_native_login_enabled('login',false,true),'customizer retained');$clean=false;check(!brendy_native_login_enabled('login',false,false),'plugin and custom theme fallback');$clean=true;$recovery=true;check(!brendy_native_login_enabled('login',false,false),'recovery mode fallback');$recovery=false;$opt=false;check(!brendy_native_login_enabled('login',false,false),'explicit opt out');$opt=true;
function render($code='', $name='', $redirect='https://example.test/site/wp-admin/', $remember=false){ob_start();brendy_native_login_render(new WP_Error($code),$name,$redirect,$remember);return ob_get_clean();}
$html=render();check(str_contains($html,'id="loginform"')&&str_contains($html,'method="post"')&&str_contains($html,'action="https://example.test/site/login"'),'native form posts to canonical controller');check(str_contains($html,'name="log"')&&str_contains($html,'name="pwd"')&&str_contains($html,'name="testcookie" value="1"'),'core credential and test cookie contract');check(str_contains($html,'name="redirect_to" value="https://example.test/site/admin/"'),'neutral redirect preserved');check(str_contains($html,'name="rememberme" value="forever"'),'remember contract');check(!preg_match('/wordpress|wp-(admin|includes|content|core-ui|login-logo|login\.php)/i',$html),'normal HTML without checked identity markers');check(str_contains($html,'Powered by Brendigo')&&str_contains($html,'login-native.css')&&str_contains($html,'action=lostpassword'),'brand and recovery link');check(!str_contains($html,'<script')&&!str_contains($html,'action=register'),'no legacy JS or registration');
$bad=render('incorrect_password','"><script>alert(1)</script>','https://example.test/site/?x="<script>',true);check(!str_contains($bad,'<script>')&&str_contains($bad,'&lt;script&gt;'),'input attributes escaped');check(str_contains($bad,'Prijava nije uspjela')&&str_contains($bad,'role="alert"')&&str_contains($bad,'checked="checked"'),'generic failure and remember state');check(str_contains(render('test_cookie'),'Omogućite kolačiće'),'cookie guidance');check(str_contains(render('loggedout'),'Uspješno ste se odjavili')&&str_contains(render('loggedout'),'wp-autosave-'),'logout notice and prior local draft cleanup');check($headers===5&&$called===5,'no-cache and login form hook');
$register=true;$registration=render();check(str_contains($registration,'login?action=register')&&str_contains($registration,'Izradi račun'),'registration link follows core option');$register=false;
$controller=file_get_contents(ABSPATH.'wp-login.php');
check(strpos($controller,'wp_signon(')<strpos($controller,"login_header( __( 'Log In' )")&&!str_contains($controller,'brendy_native_login_render('),'upstream authentication precedes upstream login form');
$login_hooks=[];
function add_filter($name,$callback,...$args){global $login_hooks;$login_hooks[$name]=$callback;}
function did_action($name){return $GLOBALS['reset_done']??0;}
brendy_register_core_login_presentation();
check(($login_hooks['login_body_class']??null)==='brendy_core_login_classes'&&($login_hooks['login_message']??null)==='brendy_core_login_message','native presentation uses standard core hooks');
check(brendy_core_login_classes(['original'],'login')===['original','brendy-access'],'core body classes preserved');
$clean=false;check(brendy_core_login_classes(['original'],'login')===['original'],'external theme native classes retained');$clean=true;
$_REQUEST=['interim-login'=>1];check(brendy_core_login_classes(['original'],'login')===['original'],'interim login untouched');$_REQUEST=[];
check(($login_hooks['enable_login_autofocus']??null)==='brendy_core_login_autofocus','native delayed focus controlled through supported filter');
$action='login';check(!brendy_core_login_autofocus(true),'Brendy login never clears an entered retry password with delayed focus');
$clean=false;check(brendy_core_login_autofocus(true),'external theme focus retained');$clean=true;
$_REQUEST=['interim-login'=>1];check(brendy_core_login_autofocus(true),'interim login focus retained');$_REQUEST=['customize-login'=>1];check(brendy_core_login_autofocus(true),'customizer login focus retained');$_REQUEST=[];
$action='rp';check(brendy_core_login_autofocus(true),'password reset focus untouched');check(!brendy_core_login_autofocus(false),'disabled native focus is not enabled');
check(($login_hooks['gettext']??null)==='brendy_core_registration_labels','registration localization uses standard gettext filter');
$pagenow='wp-login.php';$action='login';
check(brendy_core_registration_labels('Registracija','Register','default')==='Izradi račun','native registration link has Brendy label');
check(brendy_core_registration_labels('Plugin label','Register','third-party')==='Plugin label','plugin translation unchanged');
check(brendy_core_registration_labels('Existing title','Registration Form','default')==='Existing title','registration form labels limited to registration action');
$action='register';
check(brendy_core_registration_labels('Obrazac','Registration Form','default')==='Izrada računa','registration screen title localized');
check(brendy_core_registration_labels('Register','Register','default')==='Izradi račun','native submit label localized');
check(brendy_core_registration_labels('Original notice','Registration confirmation will be emailed to you.','default')==='Potvrdu registracije primit ćete e-poštom.','registration mail guidance localized');
$clean=false;check(brendy_core_registration_labels('Registracija','Register','default')==='Registracija','external theme registration unchanged');$clean=true;
$_REQUEST=['customize-login'=>1];check(brendy_core_registration_labels('Register','Register','default')==='Register','customizer registration unchanged');$_REQUEST=[];
$pagenow='options-general.php';check(brendy_core_registration_labels('Register','Register','default')==='Register','admin and frontend translations unchanged');unset($pagenow);
$action='checkemail';$_GET=['checkemail'=>'registered'];check(str_contains(brendy_core_login_message('<p>Core notice</p>'),'Registracija završena')&&str_contains(brendy_core_login_message('<p>Core notice</p>'),'<p>Core notice</p>'),'registration heading preserves actual core notice');
$action='rp';$reset_done=1;check(str_contains(brendy_core_login_message('<p>Core reset</p>'),'Lozinka je promijenjena'),'completed reset title follows core action');$reset_done=0;$_GET=[];
check(str_contains(file_get_contents(ABSPATH.'wp-content/mu-plugins/brendy-cms.php'),'brendy_register_core_login_presentation();'),'production loader registers presentation');
$out=getenv('BRENDY_QA_OUTPUT');if($out&&is_dir($out)){file_put_contents($out.'/native-login.html',$html);file_put_contents($out.'/native-login-error.html',$bad);}
function recovery($mode,$code='',$value='',$redirect='',$key=''){ob_start();brendy_native_recovery_render($mode,new WP_Error($code),$value,$redirect,$key);return ob_get_clean();}
$lost=recovery('request','expiredkey','<script>','https://example.test/site/wp-admin/');$reset=recovery('reset','password_reset_mismatch','','','key"<x>');$sent=recovery('sent','confirm');$done=recovery('done');
check(str_contains($lost,'id="lostpasswordform"')&&str_contains($lost,'login?action=lostpassword')&&str_contains($lost,'name="user_login"'),'recovery request contract');
check(str_contains($lost,'&lt;script&gt;')&&!str_contains($lost,'<script>')&&str_contains($lost,'/site/admin/'),'recovery escapes input and routes redirect');
check(str_contains($lost,'Poveznica nije valjana')&&str_contains($lost,'role="alert"'),'expired key notice');
check(str_contains($reset,'id="resetpassform"')&&str_contains($reset,'name="pass1"')&&str_contains($reset,'name="pass2"')&&str_contains($reset,'name="rp_key"'),'reset contract');
check(str_contains($reset,'key&quot;&lt;x&gt;')&&!str_contains($reset,'key"<x>')&&str_contains($reset,'Lozinke se ne podudaraju'),'reset token escaped and mismatch notice');
check(substr_count($reset,'autocomplete="new-password"')===2&&!str_contains($reset,'name="pass1" value='),'password fields not populated');
check(str_contains($sent,'Provjerite e-poštu')&&!str_contains($sent,'<form')&&str_contains($done,'Lozinka je promijenjena')&&!str_contains($done,'<form'),'distinct recovery status pages');
foreach (array($lost,$reset,$sent,$done) as $view) check(!preg_match('/wordpress|wp-(admin|includes|content|core-ui|login-logo|login\.php)/i',$view)&&str_contains($view,'Powered by Brendigo')&&str_contains($view,'content="no-referrer"'),'recovery branded HTML and referrer protection');
check(brendy_native_login_enabled('rp',false,false)&&brendy_native_login_enabled('checkemail',false,false)&&brendy_native_login_enabled('register',false,false),'native registration and recovery actions');
check(strpos($controller,'check_password_reset_key(')<strpos($controller,'reset_password( $user')&&strpos($controller,'reset_password( $user')<strpos($controller,"__( 'Password Reset' )"),'upstream key validation precedes mutation and confirmation');
$access=file_get_contents(ABSPATH.'wp-content/mu-plugins/brendy-cms/access.php');
check(str_contains($access,"add_action( 'login_init'")&&str_contains($access,'brendy_reset_request_shape_valid(')&&strpos($controller,"do_action( 'login_init' )")<strpos($controller,'check_password_reset_key('),'request guards run before native reset validation');
if($out&&is_dir($out)){foreach(array('lost'=>$lost,'reset'=>$reset,'sent'=>$sent,'done'=>$done) as $name=>$view)file_put_contents($out.'/native-'.$name.'.html',$view);}
ob_start();brendy_native_recovery_render('register',new WP_Error('existing_user_login'),'<script>','https://example.test/site/wp-admin/','',null,'"><x>');$reg=ob_get_clean();
check(str_contains($reg,'id="registerform"')&&str_contains($reg,'login?action=register')&&str_contains($reg,'name="user_email"')&&str_contains($reg,'name="user_login"'),'native registration core form contract');
check(str_contains($reg,'&lt;script&gt;')&&str_contains($reg,'&quot;&gt;&lt;x&gt;')&&!str_contains($reg,'<script>')&&str_contains($reg,'/site/admin/'),'native registration escapes inputs and redirect');
check(str_contains($reg,'Registracija nije uspjela')&&str_contains($reg,'Powered by Brendigo'),'branded registration error');
$registered=recovery('registered','registered');check(str_contains($registered,'Registracija završena')&&!str_contains($registered,'<form'),'native registration confirmation');
check(strpos($controller,'register_new_user(')<strpos($controller,"__( 'Registration Form' )"),'core registration runs before core form rendering');
echo "TOTAL $n\n";
