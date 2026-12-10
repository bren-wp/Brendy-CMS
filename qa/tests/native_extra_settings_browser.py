import os
from pathlib import Path
from playwright.sync_api import sync_playwright
root=Path(os.environ['BRENDY_ROOT']);out=Path(os.environ['BRENDY_QA_OUTPUT']);n=0
html=(out/'native-extra-settings.html').read_text()
def check(value,label):
 global n
 assert value,label
 n+=1;print('PASS',label,flush=True)
with sync_playwright() as pw:
 browser=pw.chromium.launch(executable_path=os.environ.get('BRENDY_QA_CHROMIUM','/usr/bin/chromium'),args=['--no-sandbox'])
 for width in (320,390,768,1280):
  page=browser.new_page(viewport={'width':width,'height':900});page.route('**/*',lambda route:route.abort())
  page.set_content('<!doctype html><html lang="hr"><meta name="viewport" content="width=device-width, initial-scale=1"><body class="b-app"><div class="b-body"><main class="b-main">'+html+'</main></div></body></html>');page.add_style_tag(content=(root/'wp-content/mu-plugins/brendy-cms/workspace.css').read_text())
  check(page.evaluate('document.documentElement.scrollWidth <= innerWidth'),f'no horizontal overflow {width}')
  for group in ('media','clock'):
   form=page.locator(f'form:has(input[name="group"][value="{group}"])')
   check(form.locator('button[type=submit]').count()==1,f'{group} submit {width}')
   if group=='media':form.locator('[name=thumbnail_size_w]').fill('512');form.locator('[name=thumbnail_crop]').select_option('1')
   else:form.locator('[name=timezone_string]').select_option('Europe/Zagreb');form.locator('[name=date_format]').fill('d.m.Y.')
   form.evaluate('e=>e.addEventListener("submit",ev=>{ev.preventDefault();window.fixtureSubmission=Object.fromEntries(new FormData(e));})')
   form.locator('button[type=submit]').click();data=page.evaluate('window.fixtureSubmission')
   check(data['group']==group and data['revision'] and (data['thumbnail_size_w']=='512' if group=='media' else data['timezone_string']=='Europe/Zagreb'),f'{group} actual form data {width}')
  page.close()
 browser.close()
print('TOTAL',n)
