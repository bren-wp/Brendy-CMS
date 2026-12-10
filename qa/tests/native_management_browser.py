import os
from pathlib import Path
from playwright.sync_api import sync_playwright
root=Path(os.environ['BRENDY_ROOT']);out=Path(os.environ['BRENDY_QA_OUTPUT']);n=0
html=(out/'native-management.html').read_text()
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
  for group in ('categories','tags'):
   form=page.locator(f'form:has(input[name="page_key"][value="{group}"])')
   form.locator('[name=name]').fill('Novi naziv')
   form.evaluate('e=>e.addEventListener("submit",ev=>{ev.preventDefault();window.fixtureSubmission=Object.fromEntries(new FormData(e));})')
   form.locator('button[type=submit]').click();data=page.evaluate('window.fixtureSubmission')
   check(data['name']=='Novi naziv' and data['revision'] and data['page_key']==group,f'{group} actual form data {width}')
  form=page.locator('form:has(input[name="page_key"][value="categories"])')
  form.locator('[name=slug]').fill('novi-slug');form.locator('[name=confirm_slug]').check();form.locator('button[type=submit]').click();data=page.evaluate('window.fixtureSubmission')
  check(data['slug']=='novi-slug' and data['confirm_slug']=='1',f'confirmed slug data {width}')
  form=page.locator('form:has(input[name="action"][value="brendy_account_sessions"])').first
  form.evaluate('e=>e.addEventListener("submit",ev=>{ev.preventDefault();window.sessionSubmission=Object.fromEntries(new FormData(e));})')
  form.locator('button[type=submit]').click();check(page.evaluate('!window.sessionSubmission'),f'session confirmation required {width}')
  form.locator('[name=confirm]').check();form.locator('button[type=submit]').click();data=page.evaluate('window.sessionSubmission')
  check(data['confirm']=='1' and data['id'] and data['revision'],f'confirmed session data {width}')
  form=page.locator('form:has(input[name="action"][value="brendy_account_role"])').first
  form.evaluate('e=>e.addEventListener("submit",ev=>{ev.preventDefault();window.roleSubmission=Object.fromEntries(new FormData(e));})')
  form.locator('button[type=submit]').click();check(page.evaluate('!window.roleSubmission'),f'confirmation required {width}')
  form.locator('[name=confirm]').check();form.locator('button[type=submit]').click();data=page.evaluate('window.roleSubmission')
  check(data['confirm']=='1' and data['revision'] and data['target'] in ('subscriber','administrator'),f'confirmed role form {width}')
  form=page.locator('form:has(input[name="action"][value="brendy_account_create"])')
  form.locator('[name=login]').fill('novi-admin');form.locator('[name=email]').fill('new@example.test');form.locator('[name=confirm]').check()
  form.evaluate('e=>e.addEventListener("submit",ev=>{ev.preventDefault();window.createSubmission=Object.fromEntries(new FormData(e));})')
  form.locator('button[type=submit]').click();data=page.evaluate('window.createSubmission')
  check(data['login']=='novi-admin' and data['email']=='new@example.test' and 'password' not in data,f'account creation form {width}')
  page.close()
 browser.close()
print('TOTAL',n)
