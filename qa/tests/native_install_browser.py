import os
from pathlib import Path
from playwright.sync_api import sync_playwright
out=Path(os.environ['BRENDY_QA_OUTPUT']);n=0
def check(value,label):
 global n
 assert value,label
 n+=1;print('PASS',label)
with sync_playwright() as pw:
 browser=pw.chromium.launch(executable_path=os.environ.get('BRENDY_QA_CHROMIUM','/usr/bin/chromium'),args=['--no-sandbox'])
 for name in ('database','site'):
  for width in (320,390,1280):
   page=browser.new_page(viewport={'width':width,'height':900});page.route('**/*',lambda route:route.abort());page.set_content((out/f'native-install-{name}.html').read_text())
   if name=='site':page.locator('body').evaluate("e=>e.classList.add('no-js')")
   check(page.evaluate('document.documentElement.scrollWidth <= innerWidth'),f'{name} responsive {width}')
   if name=='database':
    check(page.locator('script,link[rel=stylesheet]').count()==0,f'{name} no external scripts/styles {width}')
    mark=page.locator('.b-install-mark img')
    check(mark.count()==1 and mark.evaluate('(e)=>e.complete && e.naturalWidth>0'),f'{name} original mark renders offline {width}')
    check(page.locator('head link[rel=icon]').get_attribute('href')==mark.get_attribute('src'),f'{name} same mark in browser tab {width}')
   else:
    check(page.locator('link[rel=stylesheet]').count()==1 and page.locator('#brendy-site-install-style').count()==1,f'{name} actual native CSS and Brendy override {width}')
    icon=page.locator('head link[rel=icon]').get_attribute('href')
    check(icon.startswith('data:image/svg+xml;base64,') and icon in page.locator('#logo').evaluate('(e)=>getComputedStyle(e).backgroundImage'),f'{name} canonical mark in native logo and browser tab {width}')
    check(page.locator('#logo').inner_text().strip()=='Brendy:CMS',f'{name} visible brand {width}')
   if name=='site':
    # Reproduce missing upstream CSS independently of the real network test.
    page.locator('link[rel=stylesheet]').evaluate('e=>e.remove()')
    check(page.locator('#admin_email').bounding_box()['height']>=44,f'fallback email field has accessible height {width}')
    check(page.locator('#submit').bounding_box()['height']>=44,f'fallback submit button has accessible height {width}')
    page.locator('.password-input-wrapper').evaluate("""e=>e.insertAdjacentHTML('beforeend','<div class="caps-warning" style="display:block"><span class="caps-icon"><svg viewBox="0 0 24 26"><path d="M12 5L19 15H16V19H8V15H5L12 5Z"/></svg></span><span class="caps-warning-text">Caps lock je uključen.</span></div>')""")
    rect=page.locator('.caps-icon svg').bounding_box()
    check(rect and rect['width']<=20 and rect['height']<=22,f'fallback Caps Lock icon bounded {width}')
    check(page.evaluate('document.documentElement.scrollWidth <= innerWidth'),f'fallback site responsive {width}')
   if name=='database':
    fields={'dbname':'qa_database','uname':'qa_user','pwd':'  exact QA password  ','dbhost':'localhost','prefix':'brendy_'}
    check(page.get_by_label('Lozinka baze',exact=True).input_value()=='',f'database password blank {width}')
   else:
    fields={'weblog_title':'QA Site','user_name':'qa-admin','admin_password':'QA-example-password','admin_password2':'QA-example-password','admin_email':'qa@example.test'}
    check(page.get_by_label('Lozinka administratora',exact=True).input_value()=='' and page.get_by_label('Ponovite lozinku',exact=True).input_value()=='',f'administrator passwords blank {width}')
   for field,value in fields.items():page.locator(f'[name="{field}"]').fill(value)
   page.evaluate('''()=>document.querySelector('form').addEventListener('submit',e=>{e.preventDefault();window.fixtureSubmission=Object.fromEntries(new FormData(e.target));})''')
   page.locator('form :is(button,input)[type=submit]').click()
   data=page.evaluate('window.fixtureSubmission')
   check(all(data[k]==v for k,v in fields.items()) and data['language']=='hr',f'{name} original POST contract {width}')
   page.close()
 browser.close()
print('TOTAL',n)
