"""Official commerce archive verification and disposable customer acceptance."""
import hashlib, json, os, re, secrets, stat, subprocess, zipfile
from urllib.parse import urlsplit, urljoin, parse_qs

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
    if os.environ.get('BRENDY_QA_COMMERCE_BUNDLED')!='1':
        subprocess.run(json.loads(os.environ['BRENDY_QA_COMMERCE_COPY']),check=True,capture_output=True,timeout=120)
    workspace('shop')
    require('Trgovina je isključena.' in page.locator('.b-main').inner_text(),'real commerce package detected inactive')
    def php(source):
        result=subprocess.run(json.loads(os.environ['BRENDY_QA_COMMERCE_PHP']),input=source.encode(),check=True,capture_output=True,timeout=90)
        return json.loads(result.stdout)
    def engine_state():
        return php("""<?php
require '/var/www/html/wp-load.php';
echo json_encode(['active'=>in_array('woocommerce/woocommerce.php',(array)get_option('active_plugins'),true),'loaded'=>class_exists('WooCommerce')]);
""")
    def toggle(expected):
        workspace('shop')
        form=page.locator('form:has(input[name=package_id][value="woocommerce/woocommerce.php"])')
        operation='activate' if expected=='activated' else 'deactivate'
        require(form.locator('input[name=operation]').input_value()==operation,'commerce operation '+operation)
        form.locator('input[name=shop_confirm]').check()
        with page.expect_response(lambda response: response.request.method=='POST' and urlsplit(response.url).netloc==u.netloc and urlsplit(response.url).path in ('/admin/admin-post.php','/wp-admin/admin-post.php'),timeout=90000) as action:
            form.locator('button[type=submit]').click(timeout=90000)
        response=action.value
        page.wait_for_load_state('domcontentloaded',timeout=90000)
        status=parse_qs(urlsplit(page.url).query).get('package_status',[''])[0]
        if status not in ('activated','deactivated','failed','busy','stale','dependent',''):
            status='other'
        state=engine_state()
        print('COMMERCE ACTION:',operation,'HTTP',response.status,'redirect status',status or 'none','active',state.get('active'),'loaded',state.get('loaded'),flush=True)
        require(response.status in (200,302,303,307,308),'commerce action HTTP accepted '+operation)
        require(urlsplit(page.url).netloc==u.netloc,'commerce action stays on disposable origin')
        require(status not in ('failed','busy','stale','dependent','other'),'commerce action does not report failure '+operation)
        require(state.get('active') is (expected=='activated') and state.get('loaded') is (expected=='activated'),'real commerce persisted '+expected+' through Brendy')
        workspace('shop')
        expected_message='Mehanizam trgovine je aktivan.' if expected=='activated' else 'Trgovina je isključena.'
        require(expected_message in page.locator('.b-main').inner_text(),'native workspace confirms commerce '+expected)
        state_selector='.b-shop-state-active' if expected=='activated' else '.b-shop-state-inactive'
        require(page.locator(state_selector).inner_text()==expected_message,'Brendy state presentation tracks real commerce '+expected)
    require(engine_state()=={'active':False,'loaded':False},'commerce inactive before activation')
    completed=False
    try:
        toggle('activated')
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
            original_viewport=cp.viewport_size
            for width in (320,390,768,1280):
                cp.set_viewport_size({'width':width,'height':844})
                require(registration.locator('[name=email]').evaluate('(e)=>e.getBoundingClientRect().width <= e.closest("form").getBoundingClientRect().width+1'),'native shop email field fits form '+str(width))
            if original_viewport: cp.set_viewport_size(original_viewport)
            registration.locator('[name=username]').fill('brendyqacustomer')
            registration.locator('[name=email]').fill('qa-shop@example.invalid')
            password=secrets.token_urlsafe(27)+'Aa9!'
            require(registration.locator('[name=woocommerce-register-nonce]').count()==1,'registration core nonce present')
            # The core strength library loads asynchronously. Real key events
            # and blur are required by the commerce password-strength handler;
            # fill() alone may leave the native submit button disabled.
            password_field=registration.locator('[name=password]')
            submit_button=registration.locator('[name=register]')
            from playwright.sync_api import expect
            try:
                cp.wait_for_function("() => typeof window.zxcvbn === 'function'",timeout=30000)
                require(True,'customer password strength library ready')
                password_field.press_sequentially(password)
                password_field.press('Tab')
                expect(submit_button).to_be_enabled(timeout=30000)
            except Exception:
                # Diagnostics are booleans only; no credentials, nonce values
                # or browser exception text (which may contain input values).
                print('CUSTOMER FORM: strength library ready',cp.evaluate("typeof window.zxcvbn === 'function'"),'submit enabled',submit_button.is_enabled(),'form valid',registration.evaluate('(form) => form.checkValidity()'),flush=True)
                raise
            require(True,'native customer registration submit enabled')
            # Match the real form POST, including its nonce field, irrespective
            # of field order. Never retry the POST or bypass the native button.
            def is_registration(request):
                return (request.method=='POST' and urlsplit(request.url).netloc==u.netloc
                        and 'woocommerce-register-nonce' in parse_qs(request.post_data or '',keep_blank_values=True))
            posted=[]
            cp.on('request',lambda request: posted.append(True) if is_registration(request) else None)
            try:
                with cp.expect_response(lambda response: is_registration(response.request),timeout=90000) as submitted:
                    submit_button.click(timeout=30000)
                response=submitted.value
            except Exception:
                print('CUSTOMER REGISTRATION: matching POST observed',bool(posted),flush=True)
                raise
            cp.wait_for_load_state('domcontentloaded',timeout=90000)
            state=customer_state()
            signed_in=any(cookie['name'].startswith('brendy_session_') for cookie in customer.cookies())
            errors=cp.locator('.woocommerce-error, .wc-block-components-notice-banner.is-error')
            # Never log submitted values, cookie values, notice text or URLs.
            print('CUSTOMER REGISTRATION: HTTP',response.status,'persisted',bool(state.get('exists')),'session',signed_in,'error notices',errors.count(),'account navigation',cp.locator('.woocommerce-MyAccount-navigation').count(),flush=True)
            require(response.status in (200,302,303,307,308),'customer registration HTTP response accepted')
            require(state.get('exists') and state.get('roles')==['customer'] and not state.get('admin'),'real customer persisted with limited role')
            require(signed_in,'customer registration established core authenticated session')
            response=cp.goto(account_url,wait_until='domcontentloaded')
            require(response.status==200 and cp.locator('.woocommerce-MyAccount-navigation').count()==1,'registered customer can open account independently')
            # A new context must authenticate using the actual credentials,
            # not rely on the automatic session created during registration.
            login=browser.new_context()
            try:
                login.route('**/*',lambda route: route.continue_() if urlsplit(route.request.url).netloc==u.netloc else route.abort())
                lp=login.new_page()
                lp.goto(account_url,wait_until='domcontentloaded')
                login_form=lp.locator('form.woocommerce-form-login')
                require(login_form.count()==1,'independent customer login form available')
                login_form.locator('[name=username]').fill('brendyqacustomer')
                login_form.locator('[name=password]').fill(password)
                login_form.locator('[name=login]').click(timeout=90000)
                lp.wait_for_load_state('domcontentloaded',timeout=90000)
                require(any(cookie['name'].startswith('brendy_session_') for cookie in login.cookies()),'customer credentials establish independent session')
                lp.goto(account_url,wait_until='domcontentloaded')
                require(lp.locator('.woocommerce-MyAccount-navigation').count()==1,'customer login opens own account')
            finally:
                login.close()
            response=cp.goto(urljoin(base,'admin/admin.php?page=brendy-overview'),wait_until='domcontentloaded')
            require(response.status==403 or cp.locator('.b-app').count()==0,'customer cannot enter Brendy administration')
        finally:
            customer.close()
        # Real persisted WooCommerce CRUD, stock and order lifecycle; no live payment.
        # All data is generated exclusively in the disposable database.
        # Select the actual HPOS engine in the fresh disposable database.
        # Do not toggle storage on installations containing existing orders.
        hpos=php("""<?php
require '/var/www/html/wp-load.php';
if (wc_get_orders(['limit'=>1,'return'=>'ids'])) exit(6);
update_option('woocommerce_custom_orders_table_enabled','yes');
echo wp_json_encode(['selected'=>get_option('woocommerce_custom_orders_table_enabled')==='yes']);
""")
        require(hpos=={'selected':True},'HPOS selected on empty disposable commerce database')
        records=php("""<?php
require '/var/www/html/wp-load.php';
if (!\\Automattic\\WooCommerce\\Utilities\\OrderUtil::custom_orders_table_usage_is_enabled()) exit(7);
$customer=get_user_by('email','qa-shop@example.invalid');
if (!$customer || !class_exists('WC_Product_Simple')) exit(2);
$product=new WC_Product_Simple();
$product->set_name('Brendy QA stock product');
$product->set_status('publish');
$product->set_regular_price('19.90');
$product->set_manage_stock(true);
$product->set_stock_quantity(8);
$product->set_virtual(true);
$product_id=$product->save();
$order=wc_create_order(['customer_id'=>$customer->ID,'created_via'=>'brendy-qa']);
if (is_wp_error($order)) exit(3);
$item_id=$order->add_product($product,2);
$order->calculate_totals();
$order->save();
if (!$product_id || !$item_id || !$order->get_id()) exit(4);
wc_reduce_stock_levels($order->get_id());
echo wp_json_encode(['product'=>(int)$product_id,'order'=>(int)$order->get_id(),'customer'=>(int)$customer->ID]);
""")
        require(all(isinstance(records.get(key),int) and records[key]>0 for key in ('product','order','customer')),'real product and order created via WooCommerce CRUD')
        def persisted_records():
            ids=json.dumps([records['product'],records['order'],records['customer']])
            return php("""<?php
require '/var/www/html/wp-load.php';
$ids=json_decode('"""+ids+"""',true);
$product=wc_get_product($ids[0]);
$order=wc_get_order($ids[1]);
if (!$product || !$order) exit(5);
$items=array_values($order->get_items());
echo wp_json_encode([
    'product'=>(int)$product->get_id(),
    'name'=>$product->get_name(),
    'stock'=>(int)$product->get_stock_quantity(),
    'price'=>(float)$product->get_regular_price(),
    'order'=>(int)$order->get_id(),
    'customer'=>(int)$order->get_customer_id(),
    'status'=>$order->get_status(),
    'total'=>(float)$order->get_total(),
    'items'=>count($items),
    'item_product'=>count($items)===1?(int)$items[0]->get_product_id():0,
    'quantity'=>count($items)===1?(int)$items[0]->get_quantity():0,
]);
""")
        before=persisted_records()
        require(before.get('product')==records['product'] and before.get('order')==records['order']
                and before.get('customer')==records['customer'] and before.get('name')=='Brendy QA stock product'
                and before.get('stock')==6 and before.get('price')==19.90
                and before.get('total')==39.80 and before.get('items')==1
                and before.get('item_product')==records['product'] and before.get('quantity')==2,
                'real order totals, item ownership and stock reduction persisted')
        toggle('deactivated')
        state=customer_state()
        require(state.get('exists') and state.get('roles')==['customer'],'customer data retained after deactivation')
        toggle('activated')
        require(persisted_records()==before,'products, order, stock and customer survive commerce reactivation')
        restored=php("""<?php
require '/var/www/html/wp-load.php';
$order_id="""+str(records['order'])+""";
$product_id="""+str(records['product'])+""";
wc_increase_stock_levels($order_id);
echo wp_json_encode(['stock'=>(int)wc_get_product($product_id)->get_stock_quantity()]);
""")
        require(restored.get('stock')==8,'native stock restoration persisted')
        # Exercise a real manual partial refund without contacting a payment
        # gateway or changing stock a second time.
        refund=php("""<?php
require '/var/www/html/wp-load.php';
$order=wc_get_order("""+str(records['order'])+""");
if (!$order || !\\Automattic\\WooCommerce\\Utilities\\OrderUtil::custom_orders_table_usage_is_enabled()) exit(8);
$items=$order->get_items();
$item_id=(int)array_key_first($items);
$refund=wc_create_refund([
 'order_id'=>$order->get_id(), 'amount'=>'19.90',
 'reason'=>'Brendy QA manual partial refund',
 'line_items'=>[$item_id=>['qty'=>1,'refund_total'=>'19.90','refund_tax'=>[]]],
 'refund_payment'=>false,'restock_items'=>false,
]);
if (is_wp_error($refund) || !$refund->get_id()) exit(9);
echo wp_json_encode(['id'=>(int)$refund->get_id(),'item'=>$item_id]);
""")
        require(isinstance(refund.get('id'),int) and refund['id']>0 and refund.get('item',0)>0,'real manual partial refund created')
        def refund_state():
            ids=json.dumps([records['order'],refund['id'],refund['item'],records['product']])
            return php("""<?php
require '/var/www/html/wp-load.php';
global $wpdb;
$ids=json_decode('"""+ids+"""',true);
$order=wc_get_order($ids[0]);$refund=wc_get_order($ids[1]);$product=wc_get_product($ids[3]);
if (!$order || !($refund instanceof WC_Order_Refund) || !$product) exit(10);
$table=$wpdb->prefix.'wc_orders';
$rows=$wpdb->get_results($wpdb->prepare("SELECT id,type,parent_order_id FROM ".$table." WHERE id IN (%d,%d) ORDER BY id",$ids[0],$ids[1]),ARRAY_A);
if ($wpdb->last_error || !is_array($rows)) exit(11);
$stored=[];
foreach($rows as $row){$stored[(int)$row['id']]=[$row['type'],(int)$row['parent_order_id']];}
echo wp_json_encode([
 'hpos'=>\\Automattic\\WooCommerce\\Utilities\\OrderUtil::custom_orders_table_usage_is_enabled(),
 'order_row'=>($stored[$ids[0]][0]??null)==='shop_order',
 'refund_row'=>($stored[$ids[1]]??null)===['shop_order_refund',$ids[0]],
 'parent'=>(int)$refund->get_parent_id(),
 'amount'=>(float)$refund->get_amount(),
 'total_refunded'=>(float)$order->get_total_refunded(),
 'remaining'=>(float)$order->get_remaining_refund_amount(),
 'quantity'=>abs((int)$order->get_qty_refunded_for_item($ids[2])),
 'count'=>count($order->get_refunds()),
 'stock'=>(int)$product->get_stock_quantity(),
 'reason'=>$refund->get_reason(),
]);
""")
        expected_refund={'hpos':True,'order_row':True,'refund_row':True,
                         'parent':records['order'],'amount':19.90,'total_refunded':19.90,
                         'remaining':19.90,'quantity':1,'count':1,'stock':8,
                         'reason':'Brendy QA manual partial refund'}
        require(refund_state()==expected_refund,'HPOS order and refund rows, amounts, quantity and unchanged stock independently verified')
        toggle('deactivated')
        require(customer_state().get('exists') is True,'customer remains after second deactivation')
        toggle('activated')
        require(refund_state()==expected_refund,'HPOS refund and order survive commerce reactivation without duplicate or stock change')
        toggle('deactivated')
        require(customer_state().get('exists') is True,'customer remains after final deactivation')
        completed=True
    finally:
        if not completed:
            # The normal native deactivation remains mandatory on success. On
            # failure restore only the disposable fixture, without hiding the
            # original failing test or altering customer records.
            try:
                cleanup=php("""<?php
require '/var/www/html/wp-load.php';
require_once ABSPATH.'wp-admin/includes/plugin.php';
if (is_plugin_active('woocommerce/woocommerce.php')) {
    deactivate_plugins('woocommerce/woocommerce.php');
}
echo json_encode(['inactive'=>!is_plugin_active('woocommerce/woocommerce.php')]);
""")
                require(cleanup.get('inactive') is True,'failed commerce fixture safely deactivated')
            except Exception:
                print('FAIL commerce fixture cleanup; disposable container will be destroyed',flush=True)
