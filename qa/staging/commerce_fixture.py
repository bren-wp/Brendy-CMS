"""Test-only official commerce package provisioning and customer acceptance."""
import hashlib, json, os, re, secrets, stat, subprocess, zipfile
from urllib.parse import urlsplit, urljoin

VERSION='11.3.2'

def prepare_commerce(archive, expected, target):
    if not re.fullmatch(r'[0-9a-f]{64}', expected or ''):
        raise ValueError('Commerce SHA-256 required.')
    if archive.stat().st_size>100*1024*1024:
        raise ValueError('Commerce archive too large.')
    with archive.open('rb') as stream:
        if hashlib.file_digest(stream,'sha256').hexdigest()!=expected:
            raise ValueError('Commerce SHA-256 mismatch.')
    seen={}
    total=0
    with zipfile.ZipFile(archive) as z:
        entries=z.infolist()
        if not 1<=len(entries)<=50000:
            raise ValueError('Commerce archive entry count.')
        for entry in entries:
            name=entry.filename
            parts=name.rstrip('/').split('/')
            mode=stat.S_IFMT(entry.external_attr>>16)
            total+=entry.file_size
            key=name.casefold().rstrip('/')
            if (not parts or parts[0]!='woocommerce' or any(p in ('','.','..') for p in parts)
                    or '\\' in name or ':' in name or key in seen
                    or mode not in (0,stat.S_IFREG,stat.S_IFDIR) or entry.flag_bits & 1
                    or entry.file_size>64*1024*1024 or total>400*1024*1024
                    or (len(parts)==1 and not entry.is_dir())):
                raise ValueError('Unsafe commerce archive entry.')
            seen[key]=entry.is_dir()
        for key in seen:
            parts=key.split('/')
            if any(seen.get('/'.join(parts[:i])) is False for i in range(1,len(parts))):
                raise ValueError('Commerce archive file/directory conflict.')
        if seen.get('woocommerce/woocommerce.php') is not False:
            raise ValueError('Commerce entry point absent.')
        z.extractall(target)
    plugin=target/'woocommerce'
    header=(plugin/'woocommerce.php').read_text(encoding='utf-8-sig',errors='strict')[:8192]
    if not re.search(r'^\s*\*?\s*Version:\s*'+re.escape(VERSION)+r'\s*$',header,re.M):
        raise ValueError('Unexpected commerce version.')
    print('COMMERCE FIXTURE: verified SHA-256 and version '+VERSION,flush=True)
    return plugin

def accept_commerce(browser,page,workspace,require,base,u):
    if os.environ.get('BRENDY_QA_DISPOSABLE')!='1' or u.hostname!='127.0.0.1':
        raise ValueError('Disposable commerce environment required.')
    subprocess.run(json.loads(os.environ['BRENDY_QA_COMMERCE_COPY']),check=True,capture_output=True,timeout=120)
    workspace('shop')
    require('Trgovina je isključena.' in page.locator('.b-main').inner_text(),'real commerce package detected inactive')
    def toggle(expected):
        workspace('shop')
        form=page.locator('form:has(input[name=package_id][value="woocommerce/woocommerce.php"])')
        form.locator('input[name=shop_confirm]').check()
        form.locator('button[type=submit]').click()
        page.wait_for_load_state('domcontentloaded',timeout=90000)
        require('package_status='+expected in page.url,'real commerce engine '+expected+' through Brendy')
    toggle('activated')
    workspace('shop')
    require('Mehanizam trgovine je aktivan.' in page.locator('.b-main').inner_text(),'real commerce engine loaded')
    def php(source):
        result=subprocess.run(json.loads(os.environ['BRENDY_QA_COMMERCE_PHP']),input=source.encode(),check=True,capture_output=True,timeout=90)
        return json.loads(result.stdout)
    setup=php("""<?php
require '/var/www/html/wp-load.php';
if (!class_exists('WooCommerce') || !class_exists('WC_Install')) exit(2);
WC_Install::create_pages();
update_option('woocommerce_enable_myaccount_registration','yes');
update_option('woocommerce_registration_generate_username','no');
update_option('woocommerce_registration_generate_password','no');
$id=wc_get_page_id('myaccount');
echo json_encode(['id'=>$id,'url'=>get_permalink($id),'version'=>WC_VERSION]);
""")
    require(setup.get('version')==VERSION and int(setup.get('id',0))>0,'actual commerce account page configured')
    account_url=setup['url']
    require(urlsplit(account_url).netloc==u.netloc and urlsplit(account_url).scheme==u.scheme,'customer account URL remains isolated')
    workspace('shop')
    require('Registracija na stranici Moj račun' in page.locator('.b-main').inner_text(),'native customer settings displayed')
    def customer_state():
        return php("""<?php
require '/var/www/html/wp-load.php';
$u=get_user_by('email','qa-shop@example.invalid');
echo json_encode(['exists'=>(bool)$u,'roles'=>$u?array_values($u->roles):[],'admin'=>$u?user_can($u,'manage_options'):false]);
""")
    customer=browser.new_context()
    try:
        customer.route('**/*',lambda route: route.continue_() if urlsplit(route.request.url).netloc==u.netloc else route.abort())
        cp=customer.new_page()
        response=cp.goto(account_url,wait_until='domcontentloaded')
        registration=cp.locator('form.woocommerce-form-register')
        require(response.status==200 and registration.count()==1,'real public customer registration available')
        registration.locator('[name=username]').fill('brendyqacustomer')
        registration.locator('[name=email]').fill('qa-shop@example.invalid')
        password=secrets.token_urlsafe(27)+'Aa9!'
        registration.locator('[name=password]').fill(password)
        registration.locator('[name=register]').click()
        cp.wait_for_load_state('domcontentloaded',timeout=90000)
        require(cp.locator('.woocommerce-MyAccount-navigation').count()==1,'customer registered and authenticated')
        state=customer_state()
        require(state.get('exists') and state.get('roles')==['customer'] and not state.get('admin'),'real customer persisted with limited role')
        response=cp.goto(urljoin(base,'admin/admin.php?page=brendy-overview'),wait_until='domcontentloaded')
        require(response.status==403 or cp.locator('.b-app').count()==0,'customer cannot enter Brendy administration')
    finally:
        customer.close()
    toggle('deactivated')
    state=customer_state()
    require(state.get('exists') and state.get('roles')==['customer'],'customer data retained after deactivation')
