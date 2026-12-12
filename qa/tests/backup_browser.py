"""Rendered native PHP panel, isolated browser; no live auth or database."""
import os
from pathlib import Path
from playwright.sync_api import sync_playwright
root=Path(os.environ['BRENDY_ROOT']);out=Path(os.environ['BRENDY_QA_OUTPUT']);n=0
html=(out/'native-backup.html').read_text()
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
  details=page.locator('details').filter(has_text='Napredne upute za sigurnosne kopije i oporavak')
  check(details.count()==1 and not details.evaluate('e=>e.open'),f'advanced backup instructions collapsed by default {width}')
  summary=details.locator('summary');heading=page.get_by_role('heading',name='Šifrirana pohrana i oporavak')
  check(summary.is_visible() and heading.count()==0 and 'backup-verify-sealed' not in page.locator('main').inner_text(),f'technical commands hidden by default {width}')
  summary.click()
  check(details.evaluate('e=>e.open') and heading.is_visible() and 'backup-verify-sealed' in details.inner_text(),f'encrypted operations documented {width}')
  check('backup-create-sealed' in details.inner_text() and 'backup-key-create' in details.inner_text(),f'direct backup and key creation documented {width}')
  check(page.evaluate('document.documentElement.scrollWidth <= innerWidth'),f'expanded instructions fit viewport {width}')
  summary.click()
  check(not details.evaluate('e=>e.open') and heading.count()==0,f'advanced backup instructions can be closed {width}')
  form=page.locator('form');button=form.get_by_role('button',name='Provjeri integritet kopije');form.evaluate('e=>e.addEventListener("submit",ev=>{ev.preventDefault();window.fixtureSubmission=Object.fromEntries(new FormData(e,ev.submitter));})')
  button.click();check(page.evaluate('!window.fixtureSubmission'),f'empty ID rejected by browser {width}')
  sid='snapshot-20261210T120000Z-0123456789abcdef';form.get_by_label('Oznaka sigurnosne kopije').fill(sid);button.click();data=page.evaluate('window.fixtureSubmission')
  check(data['backup_id']==sid and data['brendy_backup_verify']=='1' and data['_wpnonce']=='test',f'actual form submission {width}')
  page.close()
 browser.close()
print('TOTAL',n)
