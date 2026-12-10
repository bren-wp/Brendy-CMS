from pathlib import Path
import os
from playwright.sync_api import sync_playwright
from PIL import Image
from io import BytesIO
r=Path(os.environ['BRENDY_ROOT'])/'wp-content/mu-plugins/brendy-cms'
b=BytesIO();im=Image.new('RGB',(16,8),'red');im.paste('blue',(0,0,16,4));im.save(b,'PNG');png=b.getvalue()
html='<form><input type=file data-media-file><div data-image-tools hidden><img data-image-preview><p data-image-status></p>'+''.join('<button type=button data-image-'+x+'>'+x+'</button>' for x in ['rotate','flip','flip-vertical','crop','half','undo','redo','reset'])+'</div></form>'
n=0
def check(v,s):
 global n
 assert v,s
 n+=1;print('PASS',s)
with sync_playwright() as pw:
 browser=pw.chromium.launch(executable_path='/usr/bin/chromium',args=['--no-sandbox']);page=browser.new_page();errors=[];page.on('pageerror',lambda e: errors.append(str(e)));page.set_content(html);page.add_script_tag(content=(r/'workspace.js').read_text());page.locator('[data-media-file]').set_input_files({'name':'test.png','mimeType':'image/png','buffer':png});page.wait_for_function("!document.querySelector('[data-image-tools]').hidden")
 def dims(w,h):page.wait_for_function(f"document.querySelector('[data-image-preview]').naturalWidth==={w}&&document.querySelector('[data-image-preview]').naturalHeight==={h}")
 def ready():page.wait_for_function("!document.querySelector('[data-media-file]').disabled")
 def click(s,w,h):page.locator('[data-image-'+s+']').click();dims(w,h);ready()
 check(page.locator('[data-image-undo]').is_disabled() and page.locator('[data-image-redo]').is_disabled(),'initial history empty')
 click('rotate',8,16);check(page.locator('[data-image-undo]').is_enabled(),'rotation recorded')
 click('half',4,8);check(page.locator('[data-image-redo]').is_disabled(),'new state has no redo')
 click('undo',8,16);check(page.locator('[data-image-redo]').is_enabled(),'undo restores prior dimensions')
 click('undo',16,8);check(page.locator('[data-image-undo]').is_disabled(),'undo reaches source')
 original=list(png);check(page.locator('[data-media-file]').evaluate('async e=>Array.from(new Uint8Array(await e.files[0].arrayBuffer()))')==original,'original bytes preserved')
 click('redo',8,16);check(page.locator('[data-image-redo]').is_enabled(),'redo restores edit')
 click('crop',8,8);check(page.locator('[data-image-redo]').is_disabled(),'new edit clears redo branch')
 click('reset',16,8);check(page.locator('[data-image-undo]').is_disabled() and page.locator('[data-image-redo]').is_disabled(),'reset clears history')
 check(not errors,'no JS exceptions');browser.close()
print('TOTAL',n)
