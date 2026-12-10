import os
from pathlib import Path
from urllib.parse import parse_qs
from playwright.sync_api import sync_playwright
r=Path(os.environ['BRENDY_ROOT'])/'wp-content/mu-plugins/brendy-cms'
out=Path(os.environ['BRENDY_QA_OUTPUT']);n=0

def check(v,label):
 global n
 assert v,label
 n+=1;print('PASS',label)
with sync_playwright() as pw:
 browser=pw.chromium.launch(executable_path='/usr/bin/chromium',args=['--no-sandbox'])
 for width in (320,390,1280):
  page=browser.new_page(viewport={'width':width,'height':800})
  page.route('**/*',lambda route:route.abort());page.set_content((out/'native-login.html').read_text());page.add_style_tag(content=(r/'login-native.css').read_text())
  check(page.evaluate('document.documentElement.scrollWidth <= innerWidth'),f'no horizontal overflow {width}px')
  check(page.get_by_label('Korisničko ime ili e-adresa').count()==1 and page.get_by_label('Lozinka',exact=True).count()==1,f'accessible labels {width}px')
  page.evaluate("""()=>{document.querySelector('form').addEventListener('submit',e=>{e.preventDefault();window.fixtureSubmission=Object.fromEntries(new FormData(e.target));});}""")
  page.get_by_label('Korisničko ime ili e-adresa').fill('qa-admin');page.get_by_label('Lozinka',exact=True).fill('fixture-password');page.get_by_label('Zapamti me na ovom uređaju').check();page.get_by_role('button',name='Prijavi se').click()
  captured=page.evaluate('window.fixtureSubmission')
  check(captured['log']=='qa-admin' and captured['pwd']=='fixture-password' and captured['testcookie']=='1' and captured['rememberme']=='forever',f'browser form data contract (no network) {width}px')
  page.close()
 page=browser.new_page();page.route('**/*',lambda route:route.abort());page.set_content((out/'native-login-error.html').read_text());check(page.get_by_role('alert').count()==1 and page.locator('#user_pass').input_value()=='','error announced; password not retained')
 for name,form in [('lost','lostpasswordform'),('reset','resetpassform')]:
  for width in (320,1280):
   page=browser.new_page(viewport={'width':width,'height':800});page.route('**/*',lambda route:route.abort());page.set_content((out/f'native-{name}.html').read_text());page.add_style_tag(content=(r/'login-native.css').read_text())
   check(page.evaluate('document.documentElement.scrollWidth <= innerWidth'),f'{name} responsive {width}px')
   page.evaluate("""()=>{document.querySelector('form').addEventListener('submit',e=>{e.preventDefault();window.fixtureSubmission=Object.fromEntries(new FormData(e.target));});}""")
   if name=='lost':
    page.get_by_label('Korisničko ime ili e-adresa').fill('qa-admin');page.get_by_role('button',name='Zatraži obnovu lozinke').click();check(page.evaluate('window.fixtureSubmission.user_login')=='qa-admin','recovery request data contract')
   else:
    page.locator('#pass1').fill('fixture-password');page.get_by_label('Ponovite novu lozinku').fill('fixture-password');page.get_by_role('button',name='Spremi novu lozinku').click();data=page.evaluate('window.fixtureSubmission');check(data['pass1']==data['pass2']=='fixture-password' and data['rp_key']=='key"<x>','reset data contract (no network)')
   page.close()
 browser.close()
print('TOTAL',n)
