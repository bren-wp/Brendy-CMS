#!/usr/bin/env python3
"""Destructive functional scenarios ONLY for a newly created disposable loopback installation."""
import os, sys, secrets, zipfile, io, json, subprocess, struct, zlib, hashlib
from pathlib import Path
from PIL import Image
from mail_link import recovery_link, sender_branded
from xmlrpc.client import dumps as rpc_dumps, loads as rpc_loads, Fault
from urllib.parse import urlsplit, urljoin, parse_qs
from playwright.sync_api import sync_playwright

def require(condition, label):
    if not condition: raise AssertionError(label)
    print('PASS',label,flush=True)

def fixture(kind):
    b=io.BytesIO()
    with zipfile.ZipFile(b,'w',zipfile.ZIP_DEFLATED) as z:
        if kind=='plugins':
            z.writestr('brendy-qa-fixture/fixture.php', '''<?php
/* Plugin Name: Brendy QA Fixture
Version: 1.0.0
Author: Brendigo */
if (!defined('ABSPATH')) exit;
add_action('admin_menu', static function(){add_menu_page('QA integracija','QA integracija','manage_options','qa-integration',static function(){echo '<div class="wrap"><h1 id="qa-integration">QA integracija</h1></div>';});});
add_action('rest_api_init', static function(){register_rest_route('qa-integration/v1','/check',array('methods'=>array('GET','POST'),'permission_callback'=>'__return_true','callback'=>static function($request){return array('qa'=>true,'method'=>$request->get_method());}));});
add_filter('plugin_action_links_brendy-qa-fixture/fixture.php',static function($links){$links[]='<a href="'.esc_url(admin_url('admin.php?page=qa-integration')).'">QA postavke</a>';return $links;});
add_filter('manage_posts_columns',static function($columns){$columns['qa_extra']='QA stupac';return $columns;});
add_filter('admin_footer_text',static function($text){return $text.' <span id="qa-extension-credit">QA licencna napomena</span>';});
add_filter('update_footer',static function($text){return $text.' <span id="qa-extension-update">QA stanje dodatka</span>';},20);
// Test-only signals scoped to the disposable notification view; no database mutation.
add_filter('pre_site_option_auto_core_update_failed',static function($value){
    if (is_admin() && current_user_can('manage_options') && 'brendy-notifications' === ($_GET['page'] ?? null) && '1' === ($_GET['qa_notice'] ?? null)) {
        return array('critical'=>true,'attempted'=>wp_get_wp_version());
    }
    return $value;
});
add_action('admin_notices',static function(){
    if (current_user_can('manage_options') && '1' === ($_GET['brendy_advanced'] ?? null)) echo '<div id="qa-extension-notice" class="notice notice-warning"><p>QA obavijest dodatka</p></div>';
});
// Exercise a normal plugin that selects the classic post editor.
add_filter('use_block_editor_for_post_type', static function($enabled,$type){return $type==='post'?false:$enabled;},10,2);
add_action('admin_init',static function(){if(defined('WP_LOAD_IMPORTERS')&&WP_LOAD_IMPORTERS){register_importer('brendy-qa','QA prijenos','QA lokalni importer',static function(){echo '<div id="qa-importer">QA importer radi</div>';});}});
add_action('admin_bar_menu',static function($bar){$bar->add_node(['id'=>'qa-toolbar-child','parent'=>'wp-logo','title'=>'QA alat','href'=>admin_url('admin.php?page=qa-integration')]);$bar->add_node(['id'=>'qa-toolbar-grouped','parent'=>'wp-logo-external','title'=>'QA grupirani alat','href'=>admin_url('admin.php?page=qa-integration')]);},300);
''')
        elif kind=='child':
            z.writestr('brendy-qa-child/style.css','/* Theme Name: Brendy QA Child\nTemplate: brendy-starter\nVersion: 1.0.0\nAuthor: Brendigo */\n:root{--qa-child:1}')
        elif kind=='block':
            z.writestr('brendy-qa-block/style.css','/* Theme Name: Brendy QA Block\nVersion: 1.0.0\nAuthor: Brendigo */')
            z.writestr('brendy-qa-block/templates/index.html','<!-- wp:heading --><h2 class="wp-block-heading">Brendy QA Block Theme</h2><!-- /wp:heading -->')
            z.writestr('brendy-qa-block/theme.json',json.dumps({'version':3,'settings':{'layout':{'contentSize':'800px'}}}))
        else:
            z.writestr('brendy-qa-theme/style.css','/* Theme Name: Brendy QA Theme\nVersion: 1.0.0\nAuthor: Brendigo */')
            z.writestr('brendy-qa-theme/index.php','<?php if (!defined("ABSPATH")) exit; ?><!doctype html><html><head><title>QA</title></head><body>Brendy QA Theme</body></html>')
    return b.getvalue()

def run():
    base=os.environ['BRENDY_QA_URL'].rstrip('/')+'/'
    u=urlsplit(base)
    if u.scheme!='http' or u.hostname!='127.0.0.1' or u.path!='/' or os.environ.get('BRENDY_QA_DISPOSABLE')!='1': raise ValueError('Disposable loopback environment required.')
    password=secrets.token_urlsafe(27)+'Aa9!'; user='administrator'; marker='Brendy QA '+secrets.token_hex(5)
    stage='bootstrap'
    with sync_playwright() as pw:
        browser=pw.chromium.launch(executable_path=os.environ.get('BRENDY_QA_CHROMIUM','/usr/bin/chromium'),args=['--no-sandbox'])
        ctx=browser.new_context(locale='hr-HR');page=ctx.new_page();page.set_default_timeout(20000)
        # Do not let browser follow external assets or send test data beyond the disposable origin.
        ctx.route('**/*',lambda route: route.continue_() if urlsplit(route.request.url).netloc==u.netloc else route.abort())
        capture_dir = Path(os.environ['BRENDY_QA_SCREENSHOTS']) if os.environ.get('BRENDY_QA_SCREENSHOTS') else None
        capture_records = []
        def capture_access(view, screen, form_selector):
            if capture_dir is None:
                return
            original = view.viewport_size
            try:
                for width,height in ((1600,1000),(1280,800),(768,1024),(390,844)):
                    view.set_viewport_size({'width':width,'height':height})
                    require(urlsplit(view.url).netloc==u.netloc,'access screenshot stays on disposable origin')
                    require(view.locator(form_selector).is_visible(),'native access form visible '+screen)
                    require(view.locator('body.brendy-access').evaluate("(e)=>getComputedStyle(e).backgroundColor==='rgb(11, 23, 36)'"),'dark native access '+screen)
                    require(view.evaluate('document.documentElement.scrollWidth <= innerWidth + 1'),'access fits viewport '+screen+' '+str(width))
                    require(view.locator(form_selector+' :is(input[type=submit],button[type=submit])').first.bounding_box()['height']>=44,'access submit touch target '+screen)
                    require(view.locator(form_selector+' input:not([type=hidden]):not([type=submit]):not([type=checkbox]):not([type=button])').evaluate_all("(nodes)=>nodes.every(e=>e.value==='')"),'access screenshot contains no entered credentials '+screen)
                    view.evaluate('document.fonts.ready')
                    data=view.screenshot(animations='disabled',scale='css',timeout=20000)
                    with Image.open(io.BytesIO(data)) as png:
                        require(png.format=='PNG' and png.size==(width,height),'actual access screenshot geometry '+screen)
                        png.verify()
                    name=f'{screen}-{width}x{height}.png'
                    with (capture_dir/name).open('xb') as target: target.write(data)
                    capture_records.append({'file':name,'screen':screen,'width':width,'height':height,'sha256':hashlib.sha256(data).hexdigest()})
            finally:
                if original: view.set_viewport_size(original)
        def go(path):
            response=page.goto(urljoin(base,path),wait_until='domcontentloaded',timeout=90000)
            if not response or response.status>=400: raise AssertionError('Unexpected HTTP status')
        def form(action): return page.locator(f'form:has(input[name="action"][value="{action}"])')
        def login_state():
            # Only fixed categories and boolean flags. No URLs, query strings,
            # cookie values, form data, error text or account identifiers.
            path=urlsplit(page.url).path
            action=parse_qs(urlsplit(page.url).query).get('action',[])
            return {'route':'login' if path in ('/login','/wp-login.php') else 'admin' if path.startswith(('/admin/','/wp-admin/')) else 'other',
                    'email_confirmation':action==['confirm_admin_email'],
                    'login_form':page.locator('#loginform').count()==1,
                    'login_error':page.locator('#login_error').count()>0,
                    'workspace':page.locator('.b-app').count()>0,
                    'session_cookie':any(c['name'].startswith('brendy_session_') for c in ctx.cookies()),
                    'admin_cookie':any(c['name'].startswith(('brendy_auth_','brendy_secure_')) for c in ctx.cookies())}
        def authenticated_admin_landing():
            page.wait_for_load_state('domcontentloaded')
            state=login_state();print('LOGIN state:',json.dumps(state,sort_keys=True),flush=True)
            if state['email_confirmation']:
                require(state['session_cookie'],'admin email confirmation follows authenticated session')
                require(page.locator('.admin-email-confirm-form .admin-email__details strong').filter(has_text='qa@example.invalid').count()==1,'correct disposable administrator email displayed')
                page.locator('#correct-admin-email').click();page.wait_for_load_state('domcontentloaded')
                state=login_state();print('LOGIN confirmed state:',json.dumps(state,sort_keys=True),flush=True)
            require(state['session_cookie'] and state['admin_cookie'],'successful native login issues both session and admin cookies')
            require(state['route']=='admin' and not state['login_form'],'successful login navigates to administration')
            page.locator('.b-app').wait_for(timeout=20000)
        def reset_with_exact_password(reset_page, password):
            # Core initializes its generated password asynchronously (zxcvbn).
            # Wait for the native generator and the strength indicator before typing;
            # never bypass the actual browser form or disable strength validation.
            reset_page.wait_for_load_state('load')
            reset_page.wait_for_function("""() => {
                const input = document.querySelector('#resetpassform #pass1');
                const meter = document.querySelector('#pass-strength-result');
                return typeof window.zxcvbn === 'function' && input &&
                    input.value.length > 0 && meter &&
                    ['strong','good','bad','short'].some(c => meter.classList.contains(c));
            }""",timeout=20000)
            # Drain the core's 50 ms deferred generator callbacks, not a network retry.
            reset_page.wait_for_timeout(200)
            form=reset_page.locator('#resetpassform')
            require(form.count()==1,'native reset form present after password generator initialization')
            target=urlsplit(urljoin(reset_page.url,form.get_attribute('action')))
            require(target.netloc==u.netloc and target.path in ('/login','/wp-login.php') and parse_qs(target.query).get('action')==['resetpass'],'reset form posts to original same-origin controller')
            form.locator('#pass1').fill(password)
            if form.locator('#pass2').is_visible(): form.locator('#pass2').fill(password)
            reset_page.wait_for_timeout(350)
            require(form.locator('#pass1').input_value()==password,'entered reset password survives native initialization')
            require(form.locator('#wp-submit').is_enabled(),'native password validation allows generated strong test password')
            with reset_page.expect_request(lambda r:r.method=='POST' and urlsplit(r.url).netloc==u.netloc and urlsplit(r.url).path in ('/login','/wp-login.php') and parse_qs(urlsplit(r.url).query).get('action')==['resetpass']) as submitted:
                form.locator('#wp-submit').click()
            fields=parse_qs(submitted.value.post_data or '',keep_blank_values=True)
            require(fields.get('pass1')==[password] and fields.get('pass2')==[password] and bool(fields.get('rp_key',[''])[0]),'native reset submits both exact password fields and key')
            del fields
            reset_page.wait_for_load_state('domcontentloaded')
            require(reset_page.locator('#resetpassform').count()==0 and reset_page.locator('#lostpasswordform').count()==0,'reset completed without returning to recovery request')
            require(reset_page.locator('.brendy-access-title').inner_text()=='Lozinka je promijenjena','native password reset success confirmed')
        def submit_exact_login(login_page,login_context,login_name,password):
            form=login_page.locator('#loginform')
            require(form.count()==1,'native login form available')
            form.locator('#user_login').fill(login_name)
            form.locator('#user_pass').fill(password)
            login_page.wait_for_timeout(350)
            require(form.locator('#user_pass').input_value()==password,'login retains the selected password')
            require(any(c['name']=='brendy_test_cookie' for c in login_context.cookies()),'native login test cookie available')
            with login_page.expect_request(lambda r:r.method=='POST' and urlsplit(r.url).netloc==u.netloc and urlsplit(r.url).path in ('/login','/wp-login.php')) as submitted:
                form.locator('#brendy-submit, #wp-submit').click()
            fields=parse_qs(submitted.value.post_data or '',keep_blank_values=True)
            require(fields.get('log')==[login_name] and fields.get('pwd')==[password] and fields.get('testcookie')==['1'],'native login submits exact credentials')
            del fields
            login_page.wait_for_load_state('domcontentloaded')
        def workspace(module):
            go('admin/admin.php?page=brendy-'+module);page.locator('.b-app').wait_for()
            require(page.locator('.b-main h1').count()==1,'workspace '+module)
        try:
            stage='database request guard'
            for path,method,data,status in (
                ('admin/setup-config.php?step=2','GET',None,405),
                ('admin/setup-config.php?step%5B%5D=2','GET',None,400),
                ('admin/setup-config.php?step=2','POST',{'dbname':'QA'},400),
            ):
                response=ctx.request.fetch(urljoin(base,path),method=method,form=data,max_redirects=0)
                require(response.status==status and response.headers.get('x-brendy-database-validation')=='rejected','database bootstrap hook rejects invalid request before controller')
                require(response.headers.get('referrer-policy')=='no-referrer','database bootstrap referrer protection')
            stage='database configuration';go('admin/setup-config.php?step=1');require(page.locator('.b-install-main').count()==1 and page.locator('script,link[rel=stylesheet]').count()==0,'native setup view without legacy assets')
            mark=page.locator('.b-install-mark img');require(mark.count()==1 and mark.evaluate('(e)=>e.complete && e.naturalWidth>0') and page.locator('head link[rel=icon]').get_attribute('href')==mark.get_attribute('src'),'real installer canonical Brendy icon')
            for k,v in {'dbname':'brendy_qa','uname':'brendy_qa','pwd':os.environ['BRENDY_QA_DB_PASSWORD'],'dbhost':'db','prefix':'brendy_'}.items(): page.locator('#'+k).fill(v)
            with page.expect_response(lambda r:r.request.method=='POST' and urlsplit(r.url).netloc==u.netloc and urlsplit(r.url).path.endswith('/setup-config.php')) as configured:
                page.locator('form:has(#dbname) input[type=submit], form:has(#dbname) button[type=submit]').first.click()
            page.wait_for_load_state('domcontentloaded',timeout=90000)
            require(configured.value.status==200 and configured.value.headers.get('x-brendy-database-validation')=='service','database provisioned by early MU-plugin service')
            require(page.locator('a[href*="install.php"]').count()>0,'database credentials accepted')
            require(os.environ['BRENDY_QA_DB_PASSWORD'] not in page.content(),'successful configuration does not reflect database password')
            stage='native installation request guard'
            # These requests must be rejected before the existing controller runs.
            for path,method,data,status in (
                ('admin/install.php?step=2','GET',None,405),
                ('admin/install.php?step%5B%5D=2','GET',None,400),
                ('admin/install.php?step=3','GET',None,400),
                ('admin/install.php?step=2','POST',{'weblog_title':'QA','user_name':user,'admin_email':'qa@example.invalid','admin_password[]':'invalid'},400),
                ('admin/install.php?step=2','POST',{'weblog_title':'QA','user_name':user},400),
            ):
                response=ctx.request.fetch(urljoin(base,path),method=method,form=data,max_redirects=0)
                require(response.status==status and response.headers.get('x-brendy-install-validation')=='rejected',f'MU-plugin rejects malformed installer request before controller: {method}, expected={status}, actual={response.status}, guard={response.headers.get("x-brendy-install-validation")=="rejected"}')
                require(response.headers.get('referrer-policy')=='no-referrer','rejected installer request retains referrer protection')
            stage='installer semantic validation'
            sentinel='QA-invalid-secret-'+secrets.token_hex(12)
            valid={'weblog_title':'QA','user_name':user,'admin_email':'qa@example.invalid','admin_password':sentinel,'admin_password2':sentinel,'blog_public':'1'}
            for patch in ({'admin_password2':'mismatch'},{'admin_email':'invalid'},{'admin_email':''},{'user_name':'<invalid>'},{'admin_password':'short','admin_password2':'short'},{'admin_password':' '+sentinel,'admin_password2':' '+sentinel}):
                response=ctx.request.post(urljoin(base,'admin/install.php?step=2'),form=dict(valid,**patch))
                require(response.status==400 and response.headers.get('x-brendy-install-validation')=='rejected','invalid site installer credentials rejected before native rendering')
                require(sentinel not in response.text(),'failed installation never reflects submitted secret')
                require('Povratak na instalaciju' in response.text() and 'b-install-main' in response.text() and 'javascript:history.back()' not in response.text(),'branded credential rejection with safe local retry')
            stage='installation';go('admin/install.php?step=1')
            require(page.locator('#setup').count()==1 and page.locator('#brendy-site-install-style').count()==1 and page.locator('#logo').inner_text().strip()=='Brendy:CMS','native site installer with branded presentation')
            icon=page.locator('head link[rel=icon]').get_attribute('href');require(icon.startswith('data:image/svg+xml;base64,') and icon in page.locator('#logo').evaluate('(e)=>getComputedStyle(e).backgroundImage'),'native installer uses canonical Brendy mark and favicon')
            require(page.locator('link[rel=stylesheet]').count()>0 and page.locator('script[src]').count()>0,'native installer retains real core dependencies')
            for width in (320,390,1280):
                page.set_viewport_size({'width':width,'height':900})
                require(page.evaluate('document.documentElement.scrollWidth <= innerWidth'),'native installer responsive '+str(width))
                require(page.locator('#admin_email').is_visible() and page.locator('#admin_email').bounding_box()['height']>=44 and page.locator('#submit').bounding_box()['height']>=44,'native installer readable email field and button '+str(width))
                require(page.locator('label[for=admin_email]').is_visible() and page.locator('#admin_email').get_attribute('type')=='email','visible associated administrator email label '+str(width))
            page.wait_for_function("""() => {const p=document.querySelector('#pass1'),m=document.querySelector('#pass-strength-result');return typeof window.zxcvbn==='function' && p && p.value.length>0 && m && ['strong','good','bad','short'].some(c=>m.classList.contains(c));}""",timeout=20000)
            page.wait_for_timeout(200)
            page.locator('#weblog_title').fill('Moja web-stranica');page.locator('#user_login').fill(user)
            page.locator('#pass1').fill(password)
            if page.locator('#pass2').is_visible():page.locator('#pass2').fill(password)
            page.locator('#admin_email').fill('qa@example.invalid')
            page.wait_for_timeout(350)
            require(page.locator('#pass1').input_value()==password,'native installer keeps chosen password')
            if page.locator('#blog_public').count():page.locator('#blog_public').uncheck()
            if page.locator('#blog-public').count():page.locator('#blog-public').check()
            if page.locator('input[name=pw_weak]').is_visible():page.locator('input[name=pw_weak]').check()
            with page.expect_request(lambda r:r.method=='POST' and urlsplit(r.url).netloc==u.netloc and urlsplit(r.url).path in ('/admin/install.php','/wp-admin/install.php')) as submitted:
                page.locator('#submit').click(timeout=30000)
            fields=parse_qs(submitted.value.post_data or '',keep_blank_values=True)
            require(fields.get('admin_password')==[password] and fields.get('admin_password2')==[password],'native installer submits both exact password fields')
            require(fields.get('admin_email')==['qa@example.invalid'],'native installer submits exact administrator email')
            del fields
            page.wait_for_load_state('domcontentloaded',timeout=90000)
            require(page.locator('.install-success').count()==1,'native installation success confirmed')
            stage='public homepage';go('');require(page.locator('#content').count()==1 and 'Powered by Brendigo' in page.content(),'installed starter renders real homepage')
            stage='unauthenticated admin';go('admin/');require(page.locator('#loginform').count()==1,'anonymous administrator request redirected to login')
            go('admin/admin.php?page=brendy-notifications');require(page.locator('#loginform').count()==1 and page.locator('.b-app').count()==0,'anonymous notification center requires login')
            stage='recovery public views';go('login?action=lostpassword');require(page.locator('#lostpasswordform').count()==1,'native recovery request');capture_access(page,'access-recovery','#lostpasswordform');go('login?action=resetpass');require(page.locator('#lostpasswordform').count()==1,'missing recovery token rejected');go('login?checkemail=confirm');require('Provjerite e-poštu' in page.locator('.brendy-access-title').inner_text(),'native recovery confirmation');go('login');
            capture_access(page,'access-login','#loginform')
            stage='invalid credentials';page.locator('#user_login').fill(user);page.locator('#user_pass').fill('wrong-'+secrets.token_hex(8));page.locator('#brendy-submit, #wp-submit').click();page.wait_for_load_state('domcontentloaded');require(page.locator('#loginform').count()==1,'incorrect password denied')
            stage='valid credentials'
            # The upstream focus callback used to clear retry input after 200 ms.
            # Exercise the actual browser and verify that the entered credentials
            # survive that window and are sent intact. Never log the values.
            page.locator('#user_login').fill(user);page.locator('#user_pass').fill(password)
            page.wait_for_timeout(350)
            require(page.locator('#user_pass').input_value()==password,'retry password survives native autofocus window')
            require(page.locator('#loginform [name=log]').count()==1 and page.locator('#loginform [name=pwd]').count()==1,'native credential fields retained')
            require(urlsplit(urljoin(page.url,page.locator('#loginform').get_attribute('action'))).netloc==u.netloc,'native login posts to disposable origin')
            require(any(c['name']=='brendy_test_cookie' for c in ctx.cookies()),'native login test cookie present before submission')
            with page.expect_request(lambda r: r.method=='POST' and urlsplit(r.url).netloc==u.netloc and urlsplit(r.url).path in ('/login','/wp-login.php')) as submitted:
                page.locator('#brendy-submit, #wp-submit').click()
            fields=parse_qs(submitted.value.post_data or '',keep_blank_values=True)
            require(fields.get('log')==[user] and fields.get('pwd')==[password] and fields.get('testcookie')==['1'],'native browser submitted the exact credentials and test cookie flag')
            del fields
            authenticated_admin_landing()
            require(any(c['name'].startswith('brendy_session_') for c in ctx.cookies()),'real administrator session cookie')
            stage='installed administrator email persistence'
            go('admin/options-general.php?brendy_advanced=1')
            require(page.locator('#new_admin_email').input_value()=='qa@example.invalid','site administration email persisted after installation')
            go('admin/profile.php?brendy_advanced=1')
            require(page.locator('#email').input_value()=='qa@example.invalid','administrator account email persisted after installation')
            workspace('overview')
            stage='canonical workspace branding'
            mark=page.locator('.b-brand .b-mark img')
            page.wait_for_function("() => { const e=document.querySelector('.b-brand .b-mark img'); return e && e.complete && e.naturalWidth>0; }")
            require(mark.get_attribute('src')==page.locator('head link[rel=icon]').get_attribute('href'),'workspace mark matches canonical favicon')
            require(mark.get_attribute('alt')=='' and 'Brendy:CMS' in page.locator('.b-brand').inner_text(),'workspace accessible brand link')
            go('admin/index.php?brendy_advanced=1')
            page.wait_for_function("() => { const e=document.querySelector('.brendy-native-brand img'); return e && e.complete && e.naturalWidth>0; }")
            require(page.locator('.brendy-native-brand img').get_attribute('src')==page.locator('head link[rel=icon][href*="/brendy-cms/mark.svg"]').get_attribute('href'),'native administration mark matches canonical favicon')
            require(page.locator('#dashboard_activity').count()==1,'native activity widget retained')
            require(page.locator('#dashboard_activity .postbox-header').evaluate('(e)=>getComputedStyle(e).backgroundColor')=='rgb(234, 241, 245)','activity header uses Brendy palette')
            require(page.locator('#dashboard_activity .handlediv').count()==1,'native activity collapse control retained')
            workspace('overview')
            require(page.locator('#b-navigation a[href*="options-writing.php"]').count()==1,'writing settings reachable from Brendy navigation')
            require(page.locator('#b-navigation a[href*="options-connectors.php"]').count()==1,'connector settings reachable from Brendy navigation')
            stage='branded standard administration controls'
            go('admin/edit.php?brendy_advanced=1')
            require(page.locator('.wp-list-table').count()==1,'standard post list remains available')
            require(page.locator('.wp-list-table thead').first.evaluate('(e)=>getComputedStyle(e).backgroundColor')=='rgb(234, 241, 245)','standard list header uses Brendy palette')
            require(page.locator('.page-title-action').first.evaluate('(e)=>getComputedStyle(e).borderTopLeftRadius')=='8px','standard action uses Brendy radius')
            require(page.locator('#bulk-action-selector-top').count()==1,'standard bulk actions retained')
            go('admin/options-writing.php?brendy_advanced=1')
            require(page.locator('form[action="options.php"]').count()==1,'standard writing settings available')
            require(page.locator('.form-table').count()>0,'standard settings controls retained')
            stage='clean starter public toolbar';go('');require(page.locator('#wpadminbar').count()==0,'clean starter keeps original public shell for administrator')
            stage='native legal attribution';workspace('overview')
            require(page.locator('.b-footer a[href$="freedoms.php"]').count()==1,'workspace exposes upstream licensing')
            require(page.locator('.b-footer a[href$="credits.php"]').count()==1,'workspace exposes upstream contributor credits')
            require(page.locator('.b-footer a[href$="privacy.php"]').count()==1,'workspace exposes upstream privacy information')
            for legal in ('freedoms.php','privacy.php'):
                go('admin/'+legal)
                require(page.locator('.about__container').count()==1,'native legal screen accessible '+legal)
                require('WordPress' in page.locator('.about__container').inner_text(),'upstream name retained in legal screen '+legal)
            stage='installed importer only';go('admin/import.php');require('Nema aktivnih alata za uvoz sadržaja.' in page.locator('.wrap').inner_text(),'clean importer screen has honest empty state');require(page.locator('.wrap .install-now,.wrap a[href*="tab=search"]').count()==0,'no blocked remote catalog links');require(page.locator('.wrap a[href*="tab=upload"]').count()==1,'local ZIP upload link available')
            stage='native ZIP upload compatibility'
            go('admin/plugin-install.php?tab=upload')
            require(page.locator('form.wp-upload-form input#pluginzip').is_visible(),'native plugin ZIP file field visible')
            require(page.locator('form.wp-upload-form input[name="_wpnonce"]').count()==1,'native plugin ZIP nonce retained')
            require('action=upload-plugin' in page.locator('form.wp-upload-form').get_attribute('action'),'native plugin ZIP action retained')
            require(page.locator('.plugin-install-tab-upload > .upload-view-toggle:visible').count()==0,'stock plugin browse toggle hidden')
            go('admin/theme-install.php?upload=')
            require(page.locator('form.wp-upload-form input#themezip').is_visible(),'native theme ZIP file field visible')
            require(page.locator('form.wp-upload-form input[name="_wpnonce"]').count()==1,'native theme ZIP nonce retained')
            require('action=upload-theme' in page.locator('form.wp-upload-form').get_attribute('action'),'native theme ZIP action retained')
            require(page.locator('.wrap > .theme-browser:visible,.wrap > .wp-filter:visible').count()==0,'stock theme catalogue hidden')
            stage='optional shop initial state';workspace('shop')
            if os.environ.get('BRENDY_QA_COMMERCE_BUNDLED')=='1':
                require('Trgovina je isključena.' in page.locator('.b-main').inner_text(),'bundled commerce inactive after fresh installation')
                require(page.locator('.b-shop-state-inactive').inner_text()=='Trgovina je isključena.','inactive shop has explicit Croatian state presentation')
                require(page.locator('.b-main form:has(input[name=operation][value=activate])').count()==1,'bundled commerce requires explicit activation')
            else:
                require('Trgovina nije instalirana.' in page.locator('.b-main').inner_text(),'missing optional commerce engine reported honestly')
                require(page.locator('.b-shop-state-missing').inner_text()=='Trgovina nije instalirana.','missing shop has explicit Croatian state presentation')
                require('Paket nije pronađen u ovoj instalaciji' in page.locator('.b-main').inner_text(),'missing package explanation describes current installation')
                require(page.locator('.b-main form:has(input[name=operation])').count()==0,'no activation action for missing engine')
            stage='workspace views'
            capture_modules = ('overview','studio','pages','posts','media','themes','plugins','shop',
                               'categories','tags','settings','reading','permalinks','seo','security','updates')
            for mod in ('overview','notifications','studio','create','pages','posts','categories','tags','accounts','media','themes','plugins','shop','settings','reading','permalinks','navigation','seo','security','updates'):
                workspace(mod)
                require(page.locator('#b-navigation .b-nav-group').count()==6,'all authorized navigation groups present '+mod)
                require(page.locator('#b-navigation a[aria-current=page]').count()==1,'single active navigation destination '+mod)
                for width,height in ((1600,1000),(1280,800),(768,1024),(390,844)):
                    page.set_viewport_size({'width':width,'height':height})
                    require(page.locator('.b-top-context').is_visible() and 'Brendy:CMS' in page.locator('.b-top-context').inner_text(),'visible branded context '+mod+' '+str(width))
                    require(page.locator('.b-main h1').is_visible(),'visible workspace heading '+mod+' '+str(width))
                    if mod in ('studio','updates'):
                        links=page.locator('.b-section-links a')
                        require(links.count()>0 and links.evaluate_all("(nodes)=>nodes.every(a=>{const target=document.getElementById(a.hash.slice(1));return target && target.getBoundingClientRect().width>0})"),'section navigation targets available '+mod+' '+str(width))
                        require(links.evaluate_all("(nodes)=>nodes.every(a=>a.getBoundingClientRect().height>=44)"),'section navigation touch targets '+mod+' '+str(width))
                    require(page.locator('body.b-app').evaluate("(e)=>getComputedStyle(e).backgroundColor==='rgb(11, 23, 36)'"),'Brendy dark workspace '+mod+' '+str(width))
                    if width>=768:
                        require(page.locator('.b-sidefoot').evaluate("(e)=>e.getBoundingClientRect().top>=e.previousElementSibling.getBoundingClientRect().bottom-1"),'sidebar footer does not overlap navigation '+mod+' '+str(width))
                    require(page.locator('.b-top').evaluate('(e)=>e.getBoundingClientRect().right<=window.innerWidth+1'),'header fits viewport '+mod+' '+str(width))
                    if capture_dir is not None and mod in capture_modules:
                        require(urlsplit(page.url).netloc==u.netloc,'screenshot stays on disposable origin')
                        require(page.locator('input[type=password]:visible').count()==0,'no password form in screenshot '+mod)
                        page.evaluate('document.fonts.ready')
                        image=page.screenshot(animations='disabled',scale='css',timeout=20000)
                        with Image.open(io.BytesIO(image)) as png:
                            require(png.format=='PNG' and png.size==(width,height),'actual screenshot geometry '+mod+' '+str(width))
                            png.verify()
                        name=f'{mod}-{width}x{height}.png'
                        with (capture_dir/name).open('xb') as target: target.write(image)
                        capture_records.append({'file':name,'screen':mod,'width':width,'height':height,'sha256':hashlib.sha256(image).hexdigest()})
                page.set_viewport_size({'width':1280,'height':800})
            workspace('overview')
            page.set_viewport_size({'width':390,'height':844})
            require(not page.locator('#b-navigation a').first.is_visible(),'closed phone navigation is not visible or keyboard reachable')
            page.locator('.b-menu').focus()
            page.keyboard.press('Enter')
            require(page.locator('.b-menu').get_attribute('aria-expanded')=='true' and page.locator('#b-navigation').evaluate("(e)=>e.classList.contains('is-open')"),'phone opens grouped navigation with keyboard')
            require(page.locator('#b-navigation a[aria-current=page]').evaluate('(e)=>document.activeElement===e'),'phone navigation focuses active destination')
            page.keyboard.press('Escape')
            require(page.locator('.b-menu').get_attribute('aria-expanded')=='false','phone closes grouped navigation with Escape')
            require(page.locator('.b-menu').evaluate('(e)=>document.activeElement===e'),'Escape restores focus to phone menu')
            require(not page.locator('#b-navigation a').first.is_visible(),'closed phone menu hides navigation links')
            page.locator('.b-menu').click()
            page.locator('#workspace').focus()
            require(page.locator('.b-menu').get_attribute('aria-expanded')=='false','moving focus into workspace closes phone navigation')
            page.locator('.b-menu').click()
            page.set_viewport_size({'width':1280,'height':800})
            require(page.locator('#b-navigation a').first.is_visible(),'desktop navigation remains available')
            page.wait_for_function("document.querySelector('.b-menu').getAttribute('aria-expanded') === 'false'")
            page.set_viewport_size({'width':390,'height':844})
            require(page.locator('.b-menu').get_attribute('aria-expanded')=='false' and not page.locator('#b-navigation a').first.is_visible(),'responsive resize resets mobile disclosure')
            page.set_viewport_size({'width':1280,'height':800})
            workspace('updates')
            require(page.locator('#brendy-system-notices').count()==1,'native Brendy system notices available in update center')
            require(page.locator('.b-main h2').filter(has_text='Centar oporavka').count()==1,'native recovery center present')
            require(page.locator('button[name=install_release]').count()==0,'web release installation is not enabled without explicit hosting trust configuration')
            stage='native update landing and compatibility'
            go('admin/update-core.php')
            require(parse_qs(urlsplit(page.url).query).get('page')==['brendy-updates'] and page.locator('.b-app').count()==1,'plain update landing opens native Brendy center')
            require(page.locator('#brendy-compatible-updates').count()==1,'compatible update entry available to administrator')
            advanced=page.locator('.b-main a[href*="update-core.php?brendy_advanced=1"]')
            require(advanced.count()==1,'explicit advanced update route retained')
            advanced.click();page.wait_for_load_state('domcontentloaded')
            require(page.locator('#adminmenu').count()==1 and page.locator('.b-app').count()==0,'compatible core update screen remains reachable without redirect loop')
            workspace('updates')
            stage='native notification center'
            workspace('overview')
            link=page.locator('#b-navigation a[href*="page=brendy-notifications"]')
            require(link.count()==1,'notification center linked from native navigation')
            link.click();page.locator('.b-main h1').wait_for()
            require(page.locator('.b-main h1').inner_text()=='Centar obavijesti','Croatian notification center renders through real authenticated route')
            require(page.locator('#b-navigation a[aria-current=page]').get_attribute('href').endswith('page=brendy-notifications'),'notification navigation active')
            require(page.locator('.b-main a[href*="wordpress.org"]').count()==0,'notification center contains no upstream promotional links')
            require(page.locator('.b-main a[href*="brendy_advanced=1"]').count()>=1,'compatible extension notification workspace remains accessible')
            stage='real branded media library'
            workspace('media')
            require(page.locator('#brendy-media-library-title svg').count()==1,'native media heading uses original design icon')
            def png_chunk(kind,data):
                return struct.pack('>I',len(data))+kind+data+struct.pack('>I',zlib.crc32(kind+data)&0xffffffff)
            png=b'\x89PNG\r\n\x1a\n'+png_chunk(b'IHDR',struct.pack('>IIBBBBB',16,16,8,2,0,0,0))+png_chunk(b'IDAT',zlib.compress((b'\x00'+b'\x08\x7c\x80'*16)*16))+png_chunk(b'IEND',b'')
            f=page.locator('form:has(input[name=action][value=brendy_media_upload])')
            f.locator('input[type=file]').set_input_files({'name':'brendy-qa-media.png','mimeType':'image/png','buffer':png})
            page.wait_for_function("() => !document.querySelector('[data-media-file]').disabled")
            f.locator('button[type=submit]').click();page.wait_for_load_state('domcontentloaded')
            require('state=uploaded' in page.url,'real native media upload')
            card=page.locator('.b-media-card:has(img[src*="brendy-qa-media"])').first
            card.wait_for();require(card.locator('input[name=title]').count()==1,'uploaded attachment appears in native library')
            f=card.locator('form');f.locator('input[name=alt]').fill('Brendy QA media description');f.locator('button[type=submit]').click();page.wait_for_load_state('domcontentloaded')
            require('state=saved' in page.url,'real media metadata saved')
            require(page.locator('.b-media-card:has(img[src*="brendy-qa-media"]) input[name=alt]').first.input_value()=='Brendy QA media description','media metadata persists')
            go('admin/upload.php?mode=grid&brendy_advanced=1')
            require(page.locator('.brendy-native-top').get_by_role('link',name='Medijska zbirka',exact=True).count()==1,'compatibility media header links to native library')
            require(page.locator('#wp-media-grid > h1').evaluate('(e)=>getComputedStyle(e).color')=='rgb(23, 40, 59)','compatibility media title uses Brendy design token')

            stage='native entry routes'
            for path,target in [('admin/post-new.php','create'),('admin/post-new.php?post_type=page','create'),('admin/edit.php?post_type=post','posts'),('admin/plugin-install.php?tab=popular','plugins'),('admin/theme-install.php','themes'),('admin/options-reading.php','reading'),('admin/options-permalink.php','permalinks'),('admin/options-media.php','settings'),('admin/edit-tags.php?taxonomy=category','categories'),('admin/edit-tags.php?taxonomy=post_tag','tags'),('admin/users.php','accounts'),('admin/user-new.php','accounts')]:
                go(path);require(parse_qs(urlsplit(page.url).query).get('page')==['brendy-'+target] and page.locator('.b-app').count()==1,'native entry '+target)
            stage='draft';workspace('create');f=form('brendy_create_draft');f.locator('input[name=title]').fill(marker);f.locator('button[type=submit]').click();page.wait_for_load_state('domcontentloaded');qid=parse_qs(urlsplit(page.url).query).get('id',[''])[0];require(qid.isdigit(),'new draft ID from real database')
            stage='native draft entry';go('admin/post.php?post='+qid+'&action=edit');require(parse_qs(urlsplit(page.url).query).get('page')==['brendy-studio'],'native editor entry for draft');
            stage='save';f=form('brendy_save_page');f.locator('#b-visual').fill(marker+' sadržaj');f.locator('button[type=submit]').click();page.wait_for_load_state('domcontentloaded');require('state=saved' in page.url and marker+' sadržaj' in page.locator('#b-content').input_value(),'saved content read from database')
            stage='publish';f=form('brendy_publish_draft');f.locator('input[name=confirmed]').check();f.locator('button[type=submit]').click();page.wait_for_load_state('domcontentloaded');require('state=saved' in page.url,'draft published through explicit confirmation')
            anon=browser.new_context();pub=anon.new_page();response=pub.goto(urljoin(base,'?page_id='+qid),wait_until='domcontentloaded');require(response.status==200 and marker+' sadržaj' in pub.locator('#entry-content').inner_text(),'anonymous public content persists');anon.close()
            stage='inline editor';go('?brendy_edit=1');page.locator('#brendy-inline-data').wait_for(state='attached');data=page.locator('#brendy-inline-data').evaluate('(e)=>JSON.parse(e.textContent)');model=data['model'];model['sections'][0]['items'][0]['text']=marker+' inline'
            payload={'action':'brendy_inline_save','id':str(data['id']),'nonce':data['nonce'],'revision':data['revision'],'title':'Početna','model':json.dumps(model,ensure_ascii=False,separators=(',',':'))}
            response=ctx.request.post(urljoin(base,'admin/admin-ajax.php'),form=payload);require(response.status==200 and response.json().get('success') is True,'inline editor writes to real database');go('');require(marker+' inline' in page.locator('#entry-content').inner_text(),'inline changes survive reload')
            stage='homepage settings';workspace('reading');f=form('brendy_reading_save');f.locator('select[name=mode]').select_option('page');f.locator('select[name=front]').select_option(qid);f.locator('select[name=posts]').select_option('0');f.locator('button[type=submit]').click();page.wait_for_load_state('domcontentloaded');require('saved=1' in page.url,'homepage options saved');go('');require(marker+' sadržaj' in page.locator('#entry-content').inner_text(),'homepage selection persisted in real database');workspace('reading');f=form('brendy_reading_save');f.locator('select[name=front]').select_option(str(data['id']));f.locator('button[type=submit]').click();page.wait_for_load_state('domcontentloaded');require('saved=1' in page.url,'original homepage restored');
            stage='display settings';workspace('reading');f=form('brendy_display_save');original={k:f.locator(f'[name={k}]').input_value() for k in ('posts_per_page','posts_per_rss','rss_use_excerpt','blog_public')};f.locator('[name=posts_per_page]').fill('17');f.locator('[name=posts_per_rss]').fill('7');f.locator('[name=rss_use_excerpt]').select_option('1');f.locator('button[type=submit]').click();page.wait_for_load_state('domcontentloaded');require('display_saved=1' in page.url,'display settings save');workspace('reading');f=form('brendy_display_save');require(f.locator('[name=posts_per_page]').input_value()=='17' and f.locator('[name=posts_per_rss]').input_value()=='7' and f.locator('[name=rss_use_excerpt]').input_value()=='1','display settings persisted');
            for k,v in original.items():
                field=f.locator(f'[name={k}]');field.fill(v) if k.startswith('posts_') else field.select_option(v)
            f.locator('button[type=submit]').click();page.wait_for_load_state('domcontentloaded');require('display_saved=1' in page.url,'display settings restored');
            stage='native media settings';workspace('settings');f=page.locator('form:has(input[name=group][value=media])');original=f.locator('[name=thumbnail_size_w]').input_value();changed='512' if original!='512' else '513';f.locator('[name=thumbnail_size_w]').fill(changed);f.locator('button[type=submit]').click();page.wait_for_load_state('domcontentloaded');require('extra_saved=media' in page.url,'media settings saved');workspace('settings');f=page.locator('form:has(input[name=group][value=media])');require(f.locator('[name=thumbnail_size_w]').input_value()==changed,'media settings persisted');f.locator('[name=thumbnail_size_w]').fill(original);f.locator('button[type=submit]').click();page.wait_for_load_state('domcontentloaded');require('extra_saved=media' in page.url,'media setting restored')
            stage='native clock settings';workspace('settings');f=page.locator('form:has(input[name=group][value=clock])');original=f.locator('[name=date_format]').input_value();changed='d.m.Y.' if original!='d.m.Y.' else 'Y-m-d';f.locator('[name=date_format]').fill(changed);f.locator('button[type=submit]').click();page.wait_for_load_state('domcontentloaded');require('extra_saved=clock' in page.url,'clock settings saved');workspace('settings');f=page.locator('form:has(input[name=group][value=clock])');require(f.locator('[name=date_format]').input_value()==changed,'clock settings persisted');f.locator('[name=date_format]').fill(original);f.locator('button[type=submit]').click();page.wait_for_load_state('domcontentloaded');require('extra_saved=clock' in page.url,'clock setting restored')
            stage='native categories and tags'
            for kind in ('categories','tags'):
                workspace(kind);f=form('brendy_taxonomy_save');label='QA-'+secrets.token_hex(5);f.locator('[name=name]').fill(label);f.locator('[name=description]').fill('QA opis');f.locator('button[type=submit]').click();page.wait_for_load_state('domcontentloaded');require('saved=1' in page.url,'real taxonomy creation '+kind);f=form('brendy_taxonomy_save');require(f.locator('[name=name]').input_value()==label,'taxonomy persists '+kind);f.locator('[name=name]').fill(label+' izmjena');f.locator('button[type=submit]').click();page.wait_for_load_state('domcontentloaded');require('saved=1' in page.url and form('brendy_taxonomy_save').locator('[name=name]').input_value()==label+' izmjena','real taxonomy edit '+kind)
            stage='standard editor role compatibility'
            editor_login='qa-editor-'+secrets.token_hex(4)
            editor_password=secrets.token_urlsafe(27)+'Aa9!'
            go('admin/user-new.php?brendy_advanced=1')
            # Submit the real core form contract, including the confirmation field normally
            # synchronized by user-profile.js. Do not rely on asynchronous password UI state.
            stage='standard editor role: core create form'
            f=page.locator('#createuser')
            require(f.count()==1 and f.locator('#role option[value=editor]').count()==1,'core editor role available')
            nonce=f.locator('[name=_wpnonce_create-user]').input_value()
            require(bool(nonce),'core create-user nonce present')
            stage='standard editor role: create request'
            response=ctx.request.post(urljoin(base,'admin/user-new.php'),form={
                'action':'createuser','_wpnonce_create-user':nonce,'_wp_http_referer':'/admin/user-new.php?brendy_advanced=1',
                'user_login':editor_login,'email':editor_login+'@example.invalid',
                'pass1':editor_password,'pass2':editor_password,'role':'editor','createuser':'1'
            },max_redirects=0)
            require(response.status in (302,303),'core user creation redirects')
            target=response.headers.get('location','')
            require(parse_qs(urlsplit(target).query).get('update')==['add'],'core editor creation')
            stage='standard editor role: persisted account'
            go('admin/users.php?brendy_advanced=1&s='+editor_login)
            require(page.locator('#the-list tr').filter(has_text=editor_login).count()==1,'editor persisted in core user list')
            stage='standard editor role: login'
            editor_ctx=browser.new_context()
            editor_ctx.route('**/*',lambda route: route.continue_() if urlsplit(route.request.url).netloc==u.netloc else route.abort())
            editor_page=editor_ctx.new_page()
            editor_page.goto(urljoin(base,'login'),wait_until='domcontentloaded')
            editor_page.locator('#user_login').fill(editor_login);editor_page.locator('#user_pass').fill(editor_password)
            editor_page.locator('#brendy-submit, #wp-submit').click();editor_page.wait_for_load_state('domcontentloaded')
            require(any(c['name'].startswith('brendy_session_') for c in editor_ctx.cookies()),'editor standard authentication')
            stage='standard editor role: allowed post management'
            response=editor_page.goto(urljoin(base,'admin/edit.php'),wait_until='domcontentloaded')
            require(response.status==200 and editor_page.locator('#posts-filter').count()==1,'editor core post management')
            stage='standard editor role: protected administration'
            response=editor_page.goto(urljoin(base,'admin/admin.php?page=brendy-overview'),wait_until='domcontentloaded')
            require(response.status==403,'editor cannot access administrator-only Brendy workspace')
            response=editor_page.goto(urljoin(base,'admin/admin.php?page=brendy-notifications'),wait_until='domcontentloaded')
            require(response.status==403,'editor cannot access privileged system notification center')
            response=editor_page.goto(urljoin(base,'admin/update-core.php'),wait_until='domcontentloaded')
            require(response.status==403 and editor_page.locator('.b-app').count()==0,'editor cannot bypass standard update permissions')
            editor_ctx.close()
            stage='standard registration settings'
            go('admin/options-general.php?brendy_advanced=1')
            require(not page.locator('#users_can_register').is_checked(),'fresh installation public registration disabled')
            page.locator('#default_role').select_option('subscriber')
            page.locator('#users_can_register').check()
            page.locator('#submit').click();page.wait_for_load_state('domcontentloaded')
            go('admin/options-general.php?brendy_advanced=1')
            require(page.locator('#users_can_register').is_checked(),'administrator can enable registration')
            stage='standard registration form'
            signup=browser.new_context(locale='hr-HR')
            signup.route('**/*',lambda route: route.continue_() if urlsplit(route.request.url).netloc==u.netloc else route.abort())
            signup_page=signup.new_page()
            signup_page.goto(urljoin(base,'login'),wait_until='domcontentloaded')
            # Keep both the native link contract and the required Croatian label.
            # Fail with a specific stage instead of a generic selector timeout.
            stage='registration entry link'
            entry=signup_page.locator('a.wp-login-register')
            require(entry.count()==1,'native registration entry exists when enabled')
            require(entry.inner_text().strip()=='Izradi račun','Brendy registration entry label')
            target=urlsplit(urljoin(signup_page.url,entry.get_attribute('href')))
            require(target.netloc==u.netloc and parse_qs(target.query).get('action')==['register'],'native registration link points to same-origin controller')
            entry.click();signup_page.wait_for_load_state('domcontentloaded')
            stage='registration form presentation'
            signup_page.locator('#registerform').wait_for()
            require(signup_page.locator('#registerform').count()==1,'core registration form available')
            require(signup_page.locator('body.brendy-access #registerform').count()==1,'Brendy native registration view')
            require('Izrada računa' in signup_page.title(),'Brendy registration title')
            require(signup_page.locator('#registerform #wp-submit').input_value()=='Izradi račun','Brendy registration submit label')
            capture_access(signup_page,'access-register','#registerform')
            stage='registration form submission'
            signup_login='qa-member-'+secrets.token_hex(4)
            signup_page.locator('#user_login').fill(signup_login)
            signup_page.locator('#user_email').fill(signup_login+'@example.invalid')
            signup_page.locator('#registerform #wp-submit').click();signup_page.wait_for_load_state('domcontentloaded')
            require(parse_qs(urlsplit(signup_page.url).query).get('checkemail')==['registered'],'core registration accepted')
            require(signup_page.locator('.brendy-access-title').inner_text()=='Registracija završena','Brendy native registration confirmation')
            stage='registered subscriber onboarding email'
            mail_cmd=json.loads(os.environ['BRENDY_QA_MAIL_COMMAND'])
            signup_mail=subprocess.run(mail_cmd,check=True,capture_output=True,timeout=20).stdout
            signup_link=recovery_link(signup_mail,base,signup_login)
            require(bool(signup_link),'registration email contains neutral same-origin password setup link')
            require(sender_branded(signup_mail),'registration email uses Brendy sender')
            stage='standard registration rejects duplicate identity'
            signup_page.goto(urljoin(base,'login?action=register'),wait_until='domcontentloaded')
            signup_page.locator('#registerform #user_login').fill(signup_login)
            signup_page.locator('#registerform #user_email').fill(signup_login+'@example.invalid')
            signup_page.locator('#registerform #wp-submit').click();signup_page.wait_for_load_state('domcontentloaded')
            require(parse_qs(urlsplit(signup_page.url).query).get('checkemail')!=['registered'] and signup_page.locator('#registerform').count()==1,'duplicate registration rejected')
            stage='registered subscriber password setup'
            signup_page.goto(signup_link,wait_until='domcontentloaded')
            require(signup_page.locator('#resetpassform').count()==1,'registration key accepted by core')
            require('key=' not in urlsplit(signup_page.url).query,'registration key removed from browser URL')
            member_password=secrets.token_urlsafe(27)+'Aa9!'
            reset_with_exact_password(signup_page,member_password)
            require(signup_page.locator('#resetpassform').count()==0,'subscriber password setup completed')
            signup_page.goto(signup_link,wait_until='domcontentloaded')
            require(signup_page.locator('#lostpasswordform').count()==1 and signup_page.locator('#resetpassform').count()==0,'subscriber setup key cannot be reused')
            stage='registered subscriber authentication and capability boundaries'
            signup_page.goto(urljoin(base,'login'),wait_until='domcontentloaded')
            submit_exact_login(signup_page,signup,signup_login,member_password)
            stage='registered subscriber session'
            print('SUBSCRIBER login state:',json.dumps({'login_form':signup_page.locator('#loginform').count()==1,'login_error':signup_page.locator('#login_error').count()>0,'session_cookie':any(c['name'].startswith('brendy_session_') for c in signup.cookies()),'admin_cookie':any(c['name'].startswith(('brendy_auth_','brendy_secure_')) for c in signup.cookies())},sort_keys=True),flush=True)
            require(any(c['name'].startswith('brendy_session_') for c in signup.cookies()),'registered subscriber creates authenticated session')
            stage='registered subscriber profile and permissions'
            response=signup_page.goto(urljoin(base,'admin/profile.php'),wait_until='domcontentloaded')
            require(response.status==200 and signup_page.locator('#your-profile').count()==1,'subscriber can access own standard profile')
            for protected in ('admin/admin.php?page=brendy-overview','admin/admin.php?page=brendy-notifications','admin/edit.php','admin/users.php'):
                response=signup_page.goto(urljoin(base,protected),wait_until='domcontentloaded')
                require(response.status==403,'subscriber cannot access '+protected)
            signup.close()
            go('admin/users.php?brendy_advanced=1&s='+signup_login)
            require(page.locator('#the-list tr').filter(has_text=signup_login).count()==1,'registered account persisted exactly once')
            go('admin/users.php?brendy_advanced=1&role=subscriber&s='+signup_login)
            require(page.locator('#the-list tr').filter(has_text=signup_login).count()==1,'public registration receives configured subscriber role')
            stage='standard registration restore'
            go('admin/options-general.php?brendy_advanced=1')
            page.locator('#users_can_register').uncheck()
            page.locator('#submit').click();page.wait_for_load_state('domcontentloaded')
            go('admin/options-general.php?brendy_advanced=1')
            require(not page.locator('#users_can_register').is_checked(),'registration disabled again')
            stage='disabled registration rejects direct POST'
            disabled_login='qa-disabled-'+secrets.token_hex(4)
            blocked=browser.new_context()
            try:
                response=blocked.request.post(urljoin(base,'login?action=register'),form={'user_login':disabled_login,'user_email':disabled_login+'@example.invalid'},max_redirects=0)
                require(response.status in (302,303) and parse_qs(urlsplit(response.headers.get('location','')).query).get('registration')==['disabled'],'disabled registration rejects direct POST')
            finally:
                blocked.close()
            go('admin/users.php?brendy_advanced=1&s='+disabled_login)
            require(page.locator('#the-list tr').filter(has_text=disabled_login).count()==0,'disabled registration does not persist account')
            stage='native administrator lifecycle';workspace('accounts');f=form('brendy_account_create');new_login='qa-'+secrets.token_hex(5);f.locator('[name=login]').fill(new_login);f.locator('[name=email]').fill(new_login+'@example.test');f.locator('[name=confirm]').check();f.locator('button[type=submit]').click();page.wait_for_load_state('domcontentloaded');require('created=1' in page.url,'real administrator creation');row=page.locator('tr').filter(has_text=new_login);require(row.count()==1,'new administrator persisted');f=row.locator('form:has(input[name=action][value=brendy_account_role])');require(f.locator('[name=target]').input_value()=='subscriber','new account has admin role');f.locator('[name=confirm]').check();f.locator('button[type=submit]').click();page.wait_for_load_state('domcontentloaded');require('saved=1' in page.url,'real administrator revoke');row=page.locator('tr').filter(has_text=new_login);f=row.locator('form:has(input[name=action][value=brendy_account_role])');require(f.locator('[name=target]').input_value()=='administrator','revoked account preserved');f.locator('[name=confirm]').check();f.locator('button[type=submit]').click();page.wait_for_load_state('domcontentloaded');require('saved=1' in page.url,'real administrator grant')
            stage='permalink settings';workspace('permalinks');original_pattern=page.locator('.b-panel code').inner_text();presets={'(Jednostavna)':'plain','/%postname%/':'name','/%year%/%monthnum%/%postname%/':'month','/%year%/%monthnum%/%day%/%postname%/':'day','/archives/%post_id%':'numeric'};require(original_pattern in presets,'fresh staging uses supported permalink preset');original_choice=presets[original_pattern]
            for choice in ('plain','name',original_choice):
                workspace('permalinks');f=form('brendy_permalink_save');f.locator('[name=structure]').select_option(choice);f.locator('[name=confirm]').check();f.locator('button[type=submit]').click();page.wait_for_load_state('domcontentloaded');require('saved=1' in page.url,'native permalink save '+choice);workspace('pages');row=page.locator('tr').filter(has_text=marker).filter(has=page.get_by_role('link',name='Otvori',exact=True));link=row.first.get_by_role('link',name='Otvori',exact=True).get_attribute('href');require(bool(link),'published page URL after permalink change');anon=browser.new_context();pub=anon.new_page();response=pub.goto(link,wait_until='domcontentloaded');require(response.status==200 and marker+' sadržaj' in pub.locator('#entry-content').inner_text(),'public page remains reachable '+choice);anon.close()
            stage='core comment compatibility routes'
            go('admin/options-discussion.php');require(page.locator('input[name=default_comment_status]').count()==1,'core discussion settings available')
            go('admin/edit-comments.php');require(page.locator('#the-comment-list').count()==1 or page.locator('#comments-form').count()==1,'core comment management available')
            for endpoint in ('comments/submit','wp-comments-post.php'):
                response=ctx.request.get(urljoin(base,endpoint))
                require(response.status==405 and response.headers.get('allow','').upper()=='POST','core comment endpoint rejects GET '+endpoint)
            stage='enable moderation and comments on disposable page'
            go('admin/options-discussion.php')
            page.locator('input[name=comment_moderation]').check()
            page.locator('input[name=comment_registration]').uncheck()
            page.locator('#submit').click();page.wait_for_load_state('domcontentloaded')
            go('admin/edit.php?post_type=page&brendy_advanced=1&s='+marker)
            row=page.locator('#post-'+qid);require(row.count()==1,'disposable page available for discussion')
            row.hover();row.locator('.editinline').click()
            inline=page.locator('#edit-'+qid);inline.locator('[name=comment_status]').check();inline.locator('.save').click()
            inline.wait_for(state='detached')
            stage='native discussion form and moderation'
            comment_text='Brendy QA komentar '+secrets.token_hex(5)
            visitor=browser.new_context()
            try:
                visitor.route('**/*',lambda route: route.continue_() if urlsplit(route.request.url).netloc==u.netloc else route.abort())
                discussion=visitor.new_page();discussion.goto(urljoin(base,'?page_id='+qid),wait_until='domcontentloaded')
                require(discussion.locator('#comments #commentform').count()==1,'Brendy discussion form rendered')
                require(urlsplit(discussion.locator('#commentform').get_attribute('action')).path=='/comments/submit','neutral comment form submission route')
                discussion.locator('#comment').fill(comment_text);discussion.locator('#author').fill('Brendy QA');discussion.locator('#email').fill('comment@example.invalid')
                discussion.locator('#submit').click();discussion.wait_for_load_state('domcontentloaded')
                go('admin/edit-comments.php?comment_status=moderated')
                comment_row=page.locator('#the-comment-list tr').filter(has_text=comment_text)
                require(comment_row.count()==1,'submitted comment persists in moderation queue')
                public=browser.new_context()
                try:
                    public_page=public.new_page();public_page.goto(urljoin(base,'?page_id='+qid),wait_until='domcontentloaded')
                    require(comment_text not in public_page.locator('#content').inner_text(),'pending comment not visible to independent visitor')
                    stage='core comment approval via nonce-protected action'
                    approve=comment_row.locator('.approve a')
                    require(approve.count()==1,'pending comment exposes core approval action')
                    approval_href=approve.get_attribute('href')
                    require(bool(approval_href),'core approval action has URL')
                    approval_url=urljoin(page.url,approval_href)
                    approval_parts=urlsplit(approval_url)
                    approval_query=parse_qs(approval_parts.query)
                    require(approval_parts.netloc==u.netloc and approval_parts.scheme==u.scheme and approval_parts.path in ('/admin/comment.php','/wp-admin/comment.php') and approval_query.get('action')==['approvecomment'] and bool(approval_query.get('_wpnonce')) and len(approval_query.get('c',[]))==1,'same-origin nonce-protected approval action')
                    # Core AJAX list transitions can hide rather than detach the row.
                    # Exercise the actual core non-JavaScript action exposed by the UI,
                    # then independently verify persisted moderation state.
                    page.goto(approval_url,wait_until='domcontentloaded')
                    stage='persisted approved comment'
                    go('admin/edit-comments.php?comment_status=approved')
                    require(page.locator('#the-comment-list tr').filter(has_text=comment_text).count()==1,'approved comment persists in approved queue')
                    go('admin/edit-comments.php?comment_status=moderated')
                    require(page.locator('#the-comment-list tr').filter(has_text=comment_text).count()==0,'approved comment no longer pending')
                    stage='public approved comment visibility'
                    public_page.reload(wait_until='domcontentloaded');require(comment_text in public_page.locator('#comments').inner_text(),'approved comment visible to independent visitor')
                    stage='AJAX moderation authorization'
                    comment_id=approval_query['c'][0]
                    require(comment_id.isdigit(),'core comment ID established')
                    ajax_url=urljoin(base,'admin/admin-ajax.php')
                    rejected=ctx.request.post(ajax_url,form={'action':'dim-comment','id':comment_id,'new':'unapproved','_ajax_nonce':'invalid'})
                    require(rejected.status==403 and rejected.text().strip()=='-1','AJAX moderation rejects invalid nonce')
                    rejected=public.request.post(ajax_url,form={'action':'dim-comment','id':comment_id,'new':'unapproved'})
                    require(rejected.status in (400,403),'anonymous AJAX moderation rejected')
                    def ajax_moderation_response(response):
                        request=response.request
                        return urlsplit(response.url).netloc==u.netloc and urlsplit(response.url).path in ('/admin/admin-ajax.php','/wp-admin/admin-ajax.php') and request.method=='POST' and parse_qs(request.post_data or '').get('action')==['dim-comment']
                    stage='AJAX unapproval via actual administration control'
                    go('admin/edit-comments.php?comment_status=all')
                    target=page.locator('#comment-'+comment_id)
                    require(target.count()==1 and 'unapproved' not in (target.get_attribute('class') or '').split(),'rejected requests preserved approved state')
                    target.hover()
                    with page.expect_response(ajax_moderation_response,timeout=20000) as ajax_result:
                        target.locator('.unapprove a').click()
                    response=ajax_result.value
                    require(response.status==200 and response.text().strip() not in ('','0','-1'),'core AJAX unapproval responded successfully')
                    go('admin/edit-comments.php?comment_status=moderated')
                    require(page.locator('#comment-'+comment_id).count()==1,'AJAX unapproval persisted in moderation queue')
                    public_page.reload(wait_until='domcontentloaded')
                    require(comment_text not in public_page.locator('#content').inner_text(),'AJAX unapproval removed public visibility')
                    stage='AJAX reapproval via actual administration control'
                    go('admin/edit-comments.php?comment_status=all')
                    target=page.locator('#comment-'+comment_id)
                    require(target.count()==1 and 'unapproved' in (target.get_attribute('class') or '').split(),'pending comment available for AJAX reapproval')
                    target.hover()
                    with page.expect_response(ajax_moderation_response,timeout=20000) as ajax_result:
                        target.locator('.approve a').click()
                    response=ajax_result.value
                    require(response.status==200 and response.text().strip() not in ('','0','-1'),'core AJAX reapproval responded successfully')
                    go('admin/edit-comments.php?comment_status=approved')
                    require(page.locator('#comment-'+comment_id).count()==1,'AJAX reapproval persisted in approved queue')
                    public_page.reload(wait_until='domcontentloaded')
                    require(comment_text in public_page.locator('#comments').inner_text(),'AJAX reapproval restored public visibility')
                    stage='responsive discussion acceptance'
                    for width,height in ((320,700),(390,844),(768,1024),(1280,800)):
                        public_page.set_viewport_size({'width':width,'height':height})
                        public_page.locator('#comments').wait_for(state='visible')
                        require(public_page.evaluate("document.documentElement.scrollWidth <= window.innerWidth + 1"),'discussion page has no horizontal overflow '+str(width))
                        for selector in ('#comments','#commentform','#comment','#author','#email','#submit'):
                            field=public_page.locator(selector)
                            require(field.count()==1 and field.is_visible(),'discussion control visible '+selector+' '+str(width))
                            rect=field.bounding_box()
                            require(rect is not None and rect['x']>=-1 and rect['x']+rect['width']<=width+1,'discussion control fits viewport '+selector+' '+str(width))
                        require(public_page.locator('#comment').evaluate("(e)=>!!e.labels && e.labels.length>0"),'comment input has accessible label '+str(width))
                    public_page.set_viewport_size({'width':1280,'height':800})
                    stage='native REST access preference and core permission boundaries'
                    endpoint='wp/v2/comments/'+comment_id
                    response=public.request.get(urljoin(base,'api/'+endpoint))
                    require(response.status==404 and response.json().get('code')=='brendy_route_unavailable','clean default restricts anonymous core REST')
                    nonce_response=ctx.request.get(urljoin(base,'admin/admin-ajax.php?action=rest-nonce'))
                    rest_nonce=nonce_response.text().strip()
                    require(nonce_response.status==200 and len(rest_nonce)==10 and rest_nonce.isalnum(),'authenticated core REST nonce issued')
                    response=ctx.request.get(urljoin(base,'api/'+endpoint+'?context=edit'),headers={'X-WP-Nonce':rest_nonce})
                    require(response.status==200 and response.json().get('id')==int(comment_id),'authenticated comment REST access works in restricted mode')
                    workspace('settings')
                    rest_form=page.locator('form:has(input[name=group][value=rest])')
                    require(rest_form.locator('select[name=brendy_public_rest_api]').input_value()=='0','native REST preference defaults to restricted')
                    rest_form.locator('select[name=brendy_public_rest_api]').select_option('1')
                    rest_form.locator('button[type=submit]').click();page.wait_for_load_state('domcontentloaded')
                    require('extra_saved=rest' in page.url,'administrator enabled standard REST access')
                    for prefix in ('api/','wp-json/'):
                        response=public.request.get(urljoin(base,prefix+endpoint))
                        require(response.status==200 and response.json().get('id')==int(comment_id) and comment_text in response.json().get('content',{}).get('rendered',''),'public approved comment REST compatibility '+prefix)
                        require('author_email' not in response.json(),'anonymous REST does not expose private author email '+prefix)
                    response=public.request.get(urljoin(base,'api/'+endpoint+'?context=edit'))
                    require(response.status in (401,403),'anonymous REST edit context denied')
                    response=public.request.post(urljoin(base,'api/'+endpoint),data={'status':'hold'})
                    require(response.status in (401,403),'anonymous REST moderation denied')
                    workspace('settings')
                    rest_form=page.locator('form:has(input[name=group][value=rest])')
                    require(rest_form.locator('select[name=brendy_public_rest_api]').input_value()=='1','REST preference persisted')
                    rest_form.locator('select[name=brendy_public_rest_api]').select_option('0')
                    rest_form.locator('button[type=submit]').click();page.wait_for_load_state('domcontentloaded')
                    require('extra_saved=rest' in page.url,'administrator restored restricted mode')
                    response=public.request.get(urljoin(base,'api/'+endpoint))
                    require(response.status==404 and response.json().get('code')=='brendy_route_unavailable','restored privacy policy applies')
                    stage='optional XML-RPC configuration and authentication'
                    def rpc_call(endpoint, method, params=()):
                        body=rpc_dumps(params,methodname=method)
                        return public.request.post(urljoin(base,endpoint),data=body,headers={'Content-Type':'text/xml'})
                    for endpoint in ('remote-api','xmlrpc.php'):
                        require(rpc_call(endpoint,'system.listMethods').status==404,'XML-RPC disabled by default '+endpoint)
                        require(public.request.get(urljoin(base,endpoint+'?rsd')).status==404,'XML-RPC discovery disabled by default '+endpoint)
                    workspace('settings')
                    rpc_form=page.locator('form:has(input[name=group][value=rpc])')
                    require(rpc_form.locator('select[name=brendy_xmlrpc_enabled]').input_value()=='0','native XML-RPC preference defaults off')
                    rpc_form.locator('select[name=brendy_xmlrpc_enabled]').select_option('1')
                    rpc_form.locator('button[type=submit]').click();page.wait_for_load_state('domcontentloaded')
                    require('extra_saved=rpc' in page.url,'administrator enabled XML-RPC')
                    for endpoint in ('remote-api','xmlrpc.php'):
                        discovery=public.request.get(urljoin(base,endpoint+'?rsd'))
                        require(discovery.status==200 and '<engineName>WordPress</engineName>' in discovery.text(),'native RSD compatibility retained '+endpoint)
                        invalid=public.request.get(urljoin(base,endpoint))
                        require(invalid.status==405 and invalid.headers.get('allow')=='POST','XML-RPC rejects non-POST transport '+endpoint)
                        require(rpc_call(endpoint+'?rsd','system.listMethods').status==405,'RSD rejects POST '+endpoint)
                        response=rpc_call(endpoint,'system.listMethods')
                        require(response.status==200,'XML-RPC endpoint available '+endpoint)
                        methods=rpc_loads(response.text())[0][0]
                        require('wp.getUsersBlogs' in methods and 'pingback.ping' not in methods and 'pingback.extensions.getPingbacks' not in methods,'publishing methods retained and pingbacks absent '+endpoint)
                        response=rpc_call(endpoint,'wp.getUsersBlogs',(user,password))
                        require(response.status==200 and len(rpc_loads(response.text())[0][0])>=1,'real authenticated XML-RPC blog listing '+endpoint)
                    response=rpc_call('remote-api','wp.getUsersBlogs',(user,'wrong-'+secrets.token_hex(8)))
                    denied=False
                    try:
                        rpc_loads(response.text())
                    except Fault as fault:
                        denied=fault.faultCode==403
                    require(denied,'XML-RPC rejects incorrect credentials')
                    stage='XML-RPC remote draft and subscriber capability boundaries'
                    remote_title='Brendy QA remote '+secrets.token_hex(5)
                    response=rpc_call('remote-api','wp.newPost',(0,signup_login,member_password,{'post_type':'post','post_status':'draft','post_title':remote_title}))
                    denied=False
                    try:
                        rpc_loads(response.text())
                    except Fault as fault:
                        denied=fault.faultCode in (401,403)
                    require(denied,'XML-RPC subscriber cannot create posts')
                    response=rpc_call('remote-api','wp.newPost',(0,user,password,{'post_type':'post','post_status':'draft','post_title':remote_title,'post_content':'Brendy QA remote draft'}))
                    require(response.status==200,'XML-RPC draft creation transport succeeds')
                    remote_id=str(rpc_loads(response.text())[0][0])
                    require(remote_id.isdigit() and int(remote_id)>0,'XML-RPC creates real draft ID')
                    response=rpc_call('xmlrpc.php','wp.getPost',(0,user,password,int(remote_id)))
                    record=rpc_loads(response.text())[0][0]
                    require(record.get('post_status')=='draft' and record.get('post_title')==remote_title,'XML-RPC draft persisted through alternate endpoint')
                    response=rpc_call('remote-api','wp.editPost',(0,user,password,int(remote_id),{'post_title':remote_title+' updated','post_content':'Brendy QA remote updated'}))
                    require(rpc_loads(response.text())[0][0] is True,'XML-RPC draft edit accepted')
                    response=rpc_call('xmlrpc.php','wp.getPost',(0,user,password,int(remote_id)))
                    record=rpc_loads(response.text())[0][0]
                    require(record.get('post_status')=='draft' and record.get('post_title')==remote_title+' updated' and record.get('post_content')=='Brendy QA remote updated','XML-RPC draft update persisted without publication')
                    response=public.request.get(urljoin(base,'?p='+remote_id))
                    require(response.status==404,'remote draft remains private to anonymous visitor')
                    response=rpc_call('remote-api','wp.editPost',(0,signup_login,member_password,int(remote_id),{'post_title':'Unauthorized change'}))
                    denied=False
                    try:
                        rpc_loads(response.text())
                    except Fault as fault:
                        denied=fault.faultCode in (401,403)
                    require(denied,'XML-RPC subscriber cannot edit administrator draft')
                    response=rpc_call('remote-api','wp.getPost',(0,user,password,int(remote_id)))
                    require(rpc_loads(response.text())[0][0].get('post_title')==remote_title+' updated','denied XML-RPC edit leaves draft intact')
                    workspace('settings')
                    rpc_form=page.locator('form:has(input[name=group][value=rpc])')
                    require(rpc_form.locator('select[name=brendy_xmlrpc_enabled]').input_value()=='1','XML-RPC preference persisted')
                    rpc_form.locator('select[name=brendy_xmlrpc_enabled]').select_option('0')
                    rpc_form.locator('button[type=submit]').click();page.wait_for_load_state('domcontentloaded')
                    require('extra_saved=rpc' in page.url,'administrator disabled XML-RPC')
                    require(rpc_call('remote-api','system.listMethods').status==404,'XML-RPC disabled policy restored')
                finally:
                    public.close()
            finally:
                visitor.close()
            stage='native admin fallback identity'
            go('admin/index.php?brendy_advanced=1')
            require(page.locator('head link[rel="icon"][href*="/brendy-cms/mark.svg"]').count()==1,'native compatibility dashboard has Brendy fallback favicon')
            stage='package archive security acceptance'
            workspace('plugins')
            archive=io.BytesIO()
            with zipfile.ZipFile(archive,'w',zipfile.ZIP_DEFLATED) as z:
                z.writestr('brendy-qa-unsafe/fixture.php','<?php /* Plugin Name: Brendy QA Unsafe Fixture */')
                z.writestr('brendy-qa-unsafe/nonportable?.txt','test only')
            upload=page.locator('form:has(input[name=operation][value=upload])')
            upload.locator('input[type=file]').set_input_files({'name':'brendy-qa-unsafe.zip','mimeType':'application/zip','buffer':archive.getvalue()})
            upload.locator('button[type=submit]').click(timeout=90000)
            page.wait_for_load_state('domcontentloaded',timeout=90000)
            require(parse_qs(urlsplit(page.url).query).get('package_status')==['failed'],'native uploader refuses nonportable ZIP before installation')
            require(page.locator('.b-package-library tbody tr').filter(has_text='Brendy QA Unsafe Fixture').count()==0,'rejected package absent from native library')
            stage='package lifecycle'
            for kind,key in [('plugins','brendy-qa-fixture/fixture.php'),('themes','brendy-qa-theme')]:
                if kind=='themes':
                    go('?page_id='+qid)
                    content_before_theme=page.locator('#entry-content').inner_text()
                    require(marker+' sadržaj' in content_before_theme,'existing published content before theme installation')
                workspace(kind);f=page.locator('form:has(input[name=operation][value=upload])');f.locator('input[type=file]').set_input_files({'name':'brendy-qa.zip','mimeType':'application/zip','buffer':fixture(kind)});f.locator('button[type=submit]').click();page.wait_for_load_state('domcontentloaded',timeout=90000);require('package_status=installed' in page.url,'real ZIP install '+kind)
                if kind=='themes':
                    require(page.locator('form:has(input[name=package_id][value="brendy-qa-theme"]) input[name=operation]').input_value()=='activate','uploaded classic theme remains inactive')
                    require(page.locator('.b-package-library tbody tr').filter(has_text='Brendy:Starter').locator('.b-package-state.is-active').count()==1,'default theme remains active after upload')
                    go('?page_id='+qid)
                    require(page.locator('#entry-content').inner_text()==content_before_theme,'inactive theme upload preserves published page')
                    workspace('themes')
                    f=page.locator('form:has(input[name=operation][value=upload])')
                    f.locator('input[type=file]').set_input_files({'name':'brendy-qa.zip','mimeType':'application/zip','buffer':fixture(kind)})
                    f.locator('button[type=submit]').click();page.wait_for_load_state('domcontentloaded',timeout=90000)
                    require(parse_qs(urlsplit(page.url).query).get('package_status')==['failed'],'duplicate inactive classic theme upload rejected')
                    require(page.locator('form:has(input[name=package_id][value="brendy-qa-theme"]) input[name=operation]').input_value()=='activate','duplicate upload leaves theme inactive')
                    go('?page_id='+qid)
                    require(page.locator('#entry-content').inner_text()==content_before_theme,'duplicate theme upload preserves published page')
                    workspace('themes')
                f=page.locator(f'form:has(input[name=package_id][value="{key}"])');f.locator('button[type=submit]').click();page.wait_for_load_state('domcontentloaded');require('package_status=activated' in page.url,'real activation '+kind)
                require(page.locator('#brendy-package-library-title svg').count()==1,'native package brand icon '+kind)
                require(page.locator('#brendy-package-upload-title svg').count()==1,'native package upload brand icon '+kind)
                expected_name='Brendy QA Fixture' if kind=='plugins' else 'Brendy QA Theme'
                row=page.locator('.b-package-library tbody tr').filter(has_text=expected_name)
                require(row.count()==1 and row.locator('td').first.inner_text()==expected_name,'original package name retained '+kind)
                require(row.locator('.b-package-state.is-active').inner_text()=='Aktivno','actual active package state '+kind)
                candidate=io.BytesIO()
                with zipfile.ZipFile(io.BytesIO(fixture(kind))) as original, zipfile.ZipFile(candidate,'w',zipfile.ZIP_DEFLATED) as newer:
                    for entry in original.namelist():
                        data=original.read(entry).replace(b'Version: 1.0.0',b'Version: 2.0.0')
                        newer.writestr(entry,data)
                f=page.locator('form:has(input[name=brendy_package_preflight])')
                require(f.count()==1,'native candidate preflight available '+kind)
                f.locator('select[name=candidate_target]').select_option(key)
                f.locator('input[name=candidate_zip]').set_input_files({'name':'candidate.zip','mimeType':'application/zip','buffer':candidate.getvalue()})
                f.locator('button[type=submit]').click();page.wait_for_load_state('domcontentloaded')
                require('Ništa nije instalirano.' in page.locator('.b-main [role=status]').filter(has_text='Provjera kandidata dovršena').inner_text(),'candidate verified without installation '+kind)
                row=page.locator('.b-package-library tbody tr').filter(has_text=expected_name)
                require(row.locator('td').nth(1).inner_text()=='1.0.0' and row.locator('.b-package-state.is-active').count()==1,'installed version and activity unchanged '+kind)
                go('admin/'+kind+'.php?brendy_advanced=1')
                label='Dodaci' if kind=='plugins' else 'Teme'
                require(page.locator('.brendy-native-top').get_by_role('link',name=label,exact=True).count()==1,'compatibility package header '+kind)

                if kind=='plugins':
                    go('admin/index.php?brendy_advanced=1');require(page.locator('#adminmenu').count()==1,'compatibility dashboard renders native menus');require('Brendy:CMS' in page.locator('#wp-admin-bar-wp-logo > .ab-item').inner_text(),'core toolbar visibly branded');require(page.locator('#wp-admin-bar-wp-logo #wp-admin-bar-qa-toolbar-child').count()==1 and page.locator('#wp-admin-bar-wp-logo #wp-admin-bar-qa-toolbar-grouped').count()==1,'third-party toolbar children preserved in real browser');require(page.locator('#wp-admin-bar-wporg').count()==0,'stock promotional toolbar link suppressed');go('');require(page.locator('#wpadminbar #wp-admin-bar-qa-toolbar-child').count()==1,'authenticated frontend extension toolbar preserved');require('Brendy:CMS' in page.locator('#wp-admin-bar-wp-logo > .ab-item').inner_text(),'frontend toolbar visibly branded');anon=browser.new_context();pub=anon.new_page();pub.goto(urljoin(base,''),wait_until='domcontentloaded');require(pub.locator('#wpadminbar').count()==0,'anonymous frontend has no toolbar');anon.close();go('admin/index.php?brendy_advanced=1');page.get_by_role('link',name='QA integracija',exact=True).first.click();page.locator('#qa-integration').wait_for();require(page.locator('#qa-integration').count()==1,'imported plugin own admin page');go('admin/edit.php');require(page.locator('#qa_extra').count()>0,'imported plugin post column preserved');response=ctx.request.get(urljoin(base,'api/qa-integration/v1/check'));require(response.status==200 and response.json().get('qa') is True,'imported plugin REST endpoint works');response=ctx.request.post(urljoin(base,'wp-json/qa-integration/v1/check'),data={'test':True});require(response.status==200 and response.json().get('method')=='POST','legacy REST POST alias works');go('admin/plugins.php');require(page.get_by_role('link',name='QA postavke',exact=True).count()==1,'imported plugin settings action preserved');go('admin/import.php');require(page.locator('.importer-title').filter(has_text='QA prijenos').count()==1,'registered external importer listed');require(page.locator('.wrap .install-now,.wrap a[href*="tab=search"]').count()==0,'remote catalog stays disabled with external plugin');page.locator('.importer-action a[href*="import=brendy-qa"]').click();page.locator('#qa-importer').wait_for();require(page.locator('#qa-importer').inner_text()=='QA importer radi','registered importer callback executes');workspace('plugins')
                    stage='compatibility branding and extension footer'
                    go('admin/index.php?brendy_advanced=1')
                    require('Powered by Brendigo' in page.locator('#footer-left').inner_text() and page.locator('#qa-extension-credit').count()==1,'original Brendy footer and extension credit coexist')
                    require('Brendy:CMS' in page.locator('#footer-upgrade').inner_text() and page.locator('#qa-extension-update').count()==1,'original Brendy update footer preserves extension status')
                    go('')
                    brand=page.locator('#wpadminbar #wp-admin-bar-wp-logo > .ab-item')
                    mark=brand.locator('img.brendy-toolbar-mark')
                    require(mark.count()==1 and 'mark.svg' in mark.get_attribute('src'),'frontend toolbar contains original Brendy image')
                    page.wait_for_function("() => {const e=document.querySelector('#wpadminbar img.brendy-toolbar-mark');return e && e.complete && e.naturalWidth>0}")
                    require(mark.is_visible(),'original Brendy mark loads and is visible')
                    page.set_viewport_size({'width':768,'height':1024})
                    mark.wait_for(state='visible')
                    require(mark.evaluate('(e)=>e.naturalWidth>0'),'tablet compatibility toolbar keeps Brendy mark')
                    page.set_viewport_size({'width':390,'height':844})
                    mark.wait_for(state='hidden')
                    require(mark.count()==1 and mark.evaluate('(e)=>e.naturalWidth>0'),'phone retains loaded Brendy mark while standard compact toolbar hides logo node')
                    require(page.locator('#wp-admin-bar-qa-toolbar-child').count()==1,'phone toolbar retains extension menu node')
                    require(page.locator('#wpadminbar #wp-admin-bar-my-account').is_visible(),'phone retains standard account control')
                    page.set_viewport_size({'width':1280,'height':720})
                    stage='real notification compatibility and maintenance fixture'
                    go('admin/admin.php?page=brendy-notifications&qa_notice=1')
                    require(page.locator('.b-main h1').inner_text()=='Centar obavijesti','notification center accessible with external package active')
                    critical=page.locator('.b-main [role=alert]').filter(has_text='prethodna nadogradnja')
                    require(critical.count()==1,'controlled critical maintenance signal renders through real installation')
                    require(critical.locator('..').locator('a[href*="page=brendy-updates"]').count()==1,'critical maintenance has native recovery navigation')
                    go('admin/index.php?brendy_advanced=1')
                    require(page.locator('#qa-extension-notice').count()==1,'external package notice preserved in compatibility workspace')
                    go('admin/post-new.php?post_type=post&brendy_advanced=1')
                    page.locator('#wp-content-wrap').wait_for()
                    require(page.locator('#content-html').count()==1 and page.locator('#content-tmce').count()==1,'external plugin can select classic editor')
                    page.locator('#content-html').click()
                    require(page.locator('#wp-content-wrap.html-active').count()==1,'classic Code mode switches')
                    require(page.locator('#content-html').evaluate('(e)=>getComputedStyle(e).backgroundColor')=='rgb(8, 124, 128)','classic Code tab uses Brendy accent')
                    page.locator('#content').fill('<p>Brendy QA classic content</p>')
                    page.locator('#content-tmce').click()
                    page.locator('#wp-content-wrap.tmce-active').wait_for()
                    page.locator('#content_ifr').wait_for(state='visible')
                    require(page.locator('#content-tmce').evaluate('(e)=>getComputedStyle(e).backgroundColor')=='rgb(8, 124, 128)','classic Visual tab uses Brendy accent')
                    require('Brendy QA classic content' in page.frame_locator('#content_ifr').locator('body').inner_text(),'classic visual iframe preserves document content')
                    page.locator('#content-html').click()
                    require('Brendy QA classic content' in page.locator('#content').input_value(),'classic Code round trip preserves content')
                    # The editor content is only a disposable unsaved draft.
                    workspace('plugins')
                    f=page.locator(f'form:has(input[name=package_id][value="{key}"])');f.locator('button[type=submit]').click();page.wait_for_load_state('domcontentloaded');require('package_status=deactivated' in page.url,'real plugin deactivation')
                else:
                    go('');require('Brendy QA Theme' in page.locator('body').inner_text(),'imported classic theme renders');workspace('themes')
                    f=page.locator('form:has(input[name=package_id][value="brendy-starter"])');f.locator('button[type=submit]').click();page.wait_for_load_state('domcontentloaded');require('package_status=activated' in page.url,'restore Brendy:Starter')
            stage='child and block theme lifecycle'
            for kind,key in [('child','brendy-qa-child'),('block','brendy-qa-block')]:
                workspace('themes');f=page.locator('form:has(input[name=operation][value=upload])');f.locator('input[type=file]').set_input_files({'name':key+'.zip','mimeType':'application/zip','buffer':fixture(kind)});f.locator('button[type=submit]').click();page.wait_for_load_state('domcontentloaded',timeout=90000);require('package_status=installed' in page.url,'real ZIP install '+kind)
                f=page.locator(f'form:has(input[name=package_id][value="{key}"])');f.locator('button[type=submit]').click();page.wait_for_load_state('domcontentloaded');require('package_status=activated' in page.url,'real activation '+kind)
                go('')
                if kind=='child':
                    require(page.locator('.site-header').count()==1 and 'Powered by Brendigo' in page.locator('.site-footer').inner_text(),'child inherits Brendy shell')
                    require(page.locator('link[href*="brendy-starter/style.css"]').count()==1 and page.locator('link[href*="brendy-qa-child/style.css"]').count()==1,'child and parent styles available')
                    require(page.locator('html').evaluate('(e)=>getComputedStyle(e).getPropertyValue("--qa-child").trim()')=='1','child stylesheet applies')
                else:
                    require(page.get_by_role('heading',name='Brendy QA Block Theme').count()==1,'imported block theme renders')
                    go('admin/site-editor.php')
                    navigation=page.locator('#site-editor .edit-site-layout__sidebar-region').first
                    navigation.wait_for(state='attached',timeout=60000)
                    # Verify the explicit dark administration design contract, not the legacy light token.
                    stage='block theme site editor dark navigation chrome'
                    shadow=navigation.evaluate('(e)=>getComputedStyle(e).boxShadow')
                    require(shadow.startswith('rgb(53, 83, 104)') and 'inset' in shadow, 'real site editor uses Brendy dark navigation chrome')
                    stage='child and block theme lifecycle'
                    page.wait_for_function("() => !document.title.endsWith('— WordPress')")
                    require('WordPress' not in page.title(),'real site editor browser title has no stock brand')
                    original='%1$s ‹ %2$s ‹ Editor — WordPress'
                    require(page.evaluate('(s)=>wp.i18n.__(s)',original).endswith('Brendy:CMS') or 'WordPress' not in page.evaluate('(s)=>wp.i18n.__(s)',original),'core editor title translation has no stock brand')
                    require(page.evaluate('(s)=>wp.i18n.__(s,"qa-external")',original)==original,'external editor translation domain unchanged')
                    require(page.evaluate('()=>wp.i18n.__("WordPress compatibility identifier")')=='WordPress compatibility identifier','unlisted translation key unchanged')
                    go('')
                    require(page.get_by_role('heading',name='Brendy QA Block Theme').count()==1,'site editor branding preserves public block theme')
                workspace('themes');f=page.locator('form:has(input[name=package_id][value="brendy-starter"])');f.locator('button[type=submit]').click();page.wait_for_load_state('domcontentloaded');require('package_status=activated' in page.url,'restore Brendy:Starter after '+kind)
            if os.environ.get('BRENDY_QA_COMMERCE_COPY') or os.environ.get('BRENDY_QA_COMMERCE_BUNDLED')=='1':
                stage='real commerce customer acceptance'
                from commerce_fixture import accept_commerce
                accept_commerce(browser,page,workspace,require,base,u)
            if os.environ.get('BRENDY_QA_ORIGINAL_PLUGINS'):
                stage='original plugin acceptance'
                from original_plugins import accept_original_plugins
                accept_original_plugins(page,workspace,go,require,base)
            if os.environ.get('BRENDY_QA_SIBELING_ZIP'):
                stage='original Sibeling inactive installation acceptance'
                from sibeling_fixture import accept_sibeling
                accept_sibeling(page,workspace,go,require,base)
            stage='logout';page.locator('.b-sidefoot a').first.click();page.wait_for_load_state('domcontentloaded');go('admin/');require(page.locator('#loginform').count()==1,'logout invalidates admin session')
            stage='real password reset request';go('login?action=lostpassword');page.locator('#lostpasswordform #user_login').fill(user);page.locator('#lostpasswordform :is(button,input)[type=submit]').click();page.wait_for_load_state('domcontentloaded');require('Provjerite e-poštu' in page.locator('.brendy-access-title').inner_text(),'real recovery request accepted')
            stage='captured recovery message';mail_cmd=json.loads(os.environ['BRENDY_QA_MAIL_COMMAND']);raw=subprocess.run(mail_cmd,check=True,capture_output=True,timeout=20).stdout;link=recovery_link(raw,base,user);require(bool(link),'actual test-only email contains neutral same-origin reset link')
            stage='valid recovery key';go(link);require(page.locator('#resetpassform').count()==1,'database-backed key accepted');require('key=' not in urlsplit(page.url).query,'reset key removed from browser URL')
            new_password=secrets.token_urlsafe(27)+'Aa9!'
            # Core password JS synchronizes the hidden confirmation field. Submit a
            # deliberate mismatch directly to verify the server, not browser autofill.
            reset_form=page.locator('#resetpassform');reset_url=urljoin(page.url,reset_form.get_attribute('action'));reset_key=reset_form.locator('[name=rp_key]').input_value()
            rejected=ctx.request.post(reset_url,form={'pass1':new_password,'pass2':new_password+'mismatch','rp_key':reset_key})
            require(rejected.status==200 and 'id="resetpassform"' in rejected.text() and 'password_reset_mismatch' not in rejected.url,'mismatched reset password denied')
            require(page.locator('#resetpassform').count()==1,'reset form remains available after mismatch')
            stage='password change';reset_with_exact_password(page,new_password)
            require(page.locator('#resetpassform').count()==0,'reset form closed after password change')
            stage='reset replay';go(link);require(page.locator('#lostpasswordform').count()==1 and page.locator('#resetpassform').count()==0,'used recovery key rejected')
            stage='old password rejected';go('login');page.locator('#user_login').fill(user);page.locator('#user_pass').fill(password);page.locator('#brendy-submit, #wp-submit').click();page.wait_for_load_state('domcontentloaded');require(page.locator('#loginform').count()==1,'previous password denied')
            stage='new password authentication';submit_exact_login(page,ctx,user,new_password);authenticated_admin_landing();require(any(c['name'].startswith('brendy_session_') for c in ctx.cookies()),'new password creates real administrator session');page.locator('.b-sidefoot a').first.click();page.wait_for_load_state('domcontentloaded');go('admin/');require(page.locator('#loginform').count()==1,'final logout invalidates administrator session')
            stage='email identity';require(sender_branded(raw),'clean installation uses branded default sender')
            if capture_dir is not None:
                require(len(capture_records)==(len(capture_modules)+3)*4,'76 actual screenshots captured for independent comparison')
                with (capture_dir/'screenshots.json').open('x',encoding='utf-8') as target:
                    json.dump({'kind':'disposable-real-staging','reference_comparison':False,'screenshots':capture_records},target,indent=2)
            print('FUNCTIONAL STAGING SCENARIOS PASSED (not full security acceptance).',flush=True)
            return 0
        except Exception as e:
            # Never include credentials, cookies, HTML dumps, request payloads or browser exceptions in logs.
            print('FAIL stage:',stage,'type:',type(e).__name__,flush=True);return 1
        finally: browser.close()
if __name__=='__main__': sys.exit(run())
