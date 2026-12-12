from pathlib import Path
import os
from playwright.sync_api import sync_playwright
from PIL import Image
from io import BytesIO
r=Path(os.environ['BRENDY_ROOT'])/'wp-content/mu-plugins/brendy-cms'
b=BytesIO(); img=Image.new('RGB',(16,8),'red'); img.paste('blue',(0,0,16,4));img.save(b,'PNG');png=b.getvalue()
html=(Path(os.environ['BRENDY_QA_OUTPUT'])/'navigation.html').read_text()+'''<form><input type=file data-media-file><div data-image-tools hidden><img data-image-preview><button type=button data-image-rotate>rotate</button><button type=button data-image-flip>flip</button><button type=button data-image-crop>crop</button><button type=button data-image-flip-vertical>vertical</button><button type=button data-image-half>half</button><button type=button data-image-reset>reset</button><p data-image-status></p></div></form><button data-image-source="https://outside.test/image.png">external</button><form data-brendy-layout><input name="layout[header_title]" value="Naziv"><input name="layout[footer_text]" value="Footer"><input type=checkbox name="layout[show_navigation]" checked><input type=color name="layout[header_color]" value="#14263a"><input type=color name="layout[accent_color]" value="#087c80"><input name="layout[header_layout]" value="split"><input name="layout[footer_layout]" value="split"><select name="layout[font]"><option value="system">system</option><option value="serif">serif</option></select><input name="layout[font_size]" value="16"><input type=color name="layout[body_color]" value="#12243a"><input type=color name="layout[page_color]" value="#f6f8fa"><input name="layout[content_width]" value="820"></form><div class=b-preview id=b-preview data-site-name=Site><div data-preview=title></div><div data-preview=nav></div><div class=b-preview-body><strong>Title</strong><p>Body</p></div><div data-preview=footer></div></div>'''
n=0
def check(v,label):
 global n
 assert v,label
 n+=1;print('PASS',label)
with sync_playwright() as pw:
 browser=pw.chromium.launch(executable_path='/usr/bin/chromium',args=['--no-sandbox']);page=browser.new_page();errors=[];page.on('pageerror',lambda e: errors.append(str(e)))
 page.set_content(html);page.add_style_tag(content=(r/'workspace.css').read_text());page.add_script_tag(content=(r/'workspace.js').read_text())
 check(page.locator('[data-nav-preview] .b-nav-preview-node').count()==3,'actual PHP form rendered hierarchy')
 check(page.locator('[data-nav-preview] > .b-nav-preview-node > span').all_text_contents()==['Stranica 1'],'root branch preview')
 check(page.locator('[data-nav-preview] .b-nav-preview-node .b-nav-preview-node .b-nav-preview-node > span').all_text_contents()==['Stranica 3'],'third level preview')
 page.locator('select[name="parents[3]"]').select_option('0');check(page.locator('[data-nav-preview] > .b-nav-preview-node > span').all_text_contents()==['Stranica 1','Stranica 3'],'move child to root')
 page.locator('select[name="parents[1]"]').select_option('2');check('petlja' in page.locator('[data-nav-preview]').inner_text(),'cycle warning')
 page.locator('select[name="parents[1]"]').select_option('0');page.locator('input[name="pages[]"][value="1"]').uncheck();check('petlja' in page.locator('[data-nav-preview]').inner_text(),'missing selected parent warning');check(page.locator('select[name="parents[2]"]').input_value()=='1','missing parent not silently rewritten')
 page.locator('select[name="parents[2]"]').select_option('0');check('petlja' not in page.locator('[data-nav-preview]').inner_text(),'repair preview')
 page.locator('[data-media-file]').set_input_files({'name':'test.png','mimeType':'image/png','buffer':png});page.wait_for_function("document.querySelector('[data-image-preview]').naturalWidth===16");check(True,'local image prepared')
 page.locator('[data-image-flip-vertical]').click();page.wait_for_function("document.querySelector('[data-image-status]').textContent.includes('Pripremljena')");check(page.evaluate("""async()=>{const f=document.querySelector('[data-media-file]').files[0];const b=await createImageBitmap(f);const c=document.createElement('canvas');c.width=b.width;c.height=b.height;const ctx=c.getContext('2d');ctx.drawImage(b,0,0);return [...ctx.getImageData(0,0,1,1).data].join(',')==='255,0,0,255';}"""),'vertical flip changes actual pixels')
 page.locator('[data-image-half]').click();page.wait_for_function("document.querySelector('[data-image-preview]').naturalWidth===8&&document.querySelector('[data-image-preview]').naturalHeight===4");check(True,'half dimensions')
 page.locator('[data-image-rotate]').click();page.wait_for_function("document.querySelector('[data-image-preview]').naturalWidth===4&&document.querySelector('[data-image-preview]').naturalHeight===8");check(True,'rotate resized copy')
 page.locator('[data-image-reset]').click();page.wait_for_function("document.querySelector('[data-image-preview]').naturalWidth===16");check(page.locator('[data-media-file]').evaluate('(e)=>e.files[0].name')=='test.png','original selection restored')
 page.locator('[data-image-source]').click();page.wait_for_function("document.querySelector('[data-image-status]').textContent.includes('istom poslužitelju')");check(True,'external origin rejected')
 page.locator('select[name="layout[font]"]').select_option('serif');page.locator('input[name="layout[font_size]"]').fill('20');page.locator('input[name="layout[body_color]"]').fill('#123456');page.locator('input[name="layout[page_color]"]').fill('#ffffff');page.locator('input[name="layout[content_width]"]').fill('1120');check(page.locator('#b-preview').evaluate("el=>getComputedStyle(el).fontSize==='20px'&&getComputedStyle(el).fontFamily.includes('Georgia')"),'live font preview');check(page.locator('.b-preview-body').evaluate("el=>getComputedStyle(el).backgroundColor==='rgb(255, 255, 255)'&&getComputedStyle(el).color==='rgb(18, 52, 86)'"),'live color preview');check(page.locator('#b-preview').evaluate("el=>el.style.getPropertyValue('--preview-width')==='100%'"),'live content width preview')
 check(not errors,'no JS exceptions')
 # Real theme-generated HTML, no JS required for native details
 pub=browser.new_page(viewport={'width':390,'height':844});pub.set_content('<nav class="site-nav">'+(Path(os.environ['BRENDY_QA_OUTPUT'])/'public-nav.html').read_text()+'</nav>');pub.add_style_tag(content=(Path(os.environ['BRENDY_ROOT'])/'wp-content/themes/brendy-starter/style.css').read_text());check(pub.locator('details[open]').count()==0,'collapsed native submenu');pub.locator('summary').first.click();check(pub.locator('details[open]').count()==1,'native submenu opens on mobile');pub.locator('summary').nth(1).click();check(pub.locator('details[open]').count()==2,'second-level submenu opens');check(pub.locator('a[aria-current=page]').count()==1,'current page semantic marker')
 # Preserve generated hierarchy and stress real theme styling at narrow widths.
 pub.set_content('<body class="brendy-site"><a class="skip-link" href="#content">Preskoči na sadržaj</a><header class="site-header"><div class="shell"><div><a class="site-name" href="#">Brendy test</a></div><nav class="site-nav">'+(Path(os.environ['BRENDY_QA_OUTPUT'])/'public-nav.html').read_text()+'</nav></div></header><main id="content">Sadržaj</main></body>')
 pub.add_style_tag(content=(Path(os.environ['BRENDY_ROOT'])/'wp-content/themes/brendy-starter/style.css').read_text())
 pub.locator('.site-name').evaluate("(e)=>e.textContent='DugačakNazivStranice'.repeat(12)")
 pub.locator('summary').first.evaluate("(e)=>e.textContent='DugačakNazivNavigacije'.repeat(12)")
 for width in (320,390,600,768,1280):
  pub.set_viewport_size({'width':width,'height':844})
  pub.locator('details').evaluate_all("(nodes)=>nodes.forEach(n=>n.open=true)")
  check(pub.evaluate("document.documentElement.scrollWidth <= innerWidth+1"),'starter nested navigation reflows '+str(width))
  # Enter keyboard modality with real Tab navigation, not pointer-dependent DOM focus.
  pub.locator('.skip-link').focus()
  pub.keyboard.press('Tab')
  for selector in ('.site-name','summary'):
   el=pub.locator(selector).first
   for _ in range(30):
    if el.evaluate("(e)=>e===document.activeElement"):
     break
    pub.keyboard.press('Tab')
   check(el.evaluate("(e)=>e===document.activeElement&&e.matches(':focus-visible')&&getComputedStyle(e).outlineStyle==='solid'&&getComputedStyle(e).outlineColor===getComputedStyle(e).color&&parseFloat(getComputedStyle(e).outlineWidth)>=2"),'starter visible contrasting focus '+selector+' '+str(width))
 pub.locator('.skip-link').focus()
 check(pub.locator('.skip-link').evaluate("(e)=>e.getBoundingClientRect().top>=0&&getComputedStyle(e).zIndex==='100001'"),'starter skip link stays visible above header')
 # Reproduce a delayed mobile breakpoint notification using the actual workspace handler.
 menu_page=browser.new_page(viewport={'width':390,'height':844})
 menu_page.set_content('<body class="b-app"><aside class="b-sidebar" id="b-navigation"><nav><a href="#" aria-current="page">Aktivno</a></nav></aside><button class="b-menu" type="button" aria-controls="b-navigation" aria-expanded="false">Izbornik</button><main id="workspace" tabindex="-1">Sadržaj</main></body>')
 menu_page.add_style_tag(content=(r/'workspace.css').read_text())
 menu_page.evaluate("""()=>{const original=window.matchMedia.bind(window);window.matchMedia=(query)=>{const result=original(query);if(query==='(max-width: 760px)')window.brendyQaMobile=result;return result;}}""")
 menu_page.add_script_tag(content=(r/'workspace.js').read_text())
 menu=menu_page.locator('.b-menu')
 menu.focus()
 menu_page.keyboard.press('Enter')
 menu_page.evaluate("()=>{const q=window.brendyQaMobile;q.dispatchEvent(new MediaQueryListEvent('change',{matches:true,media:q.media}));}")
 check(menu.get_attribute('aria-expanded')=='true' and menu_page.locator('#b-navigation').evaluate("(e)=>e.classList.contains('is-open')"),'delayed mobile breakpoint preserves newly opened menu')
 check(menu_page.locator('#b-navigation a').evaluate("(e)=>e===document.activeElement"),'delayed breakpoint preserves active destination focus')
 menu_page.keyboard.press('Escape')
 check(menu.get_attribute('aria-expanded')=='false' and menu.evaluate("(e)=>e===document.activeElement"),'Escape closes mobile menu and restores focus')
 menu.click()
 menu_page.locator('#workspace').focus()
 check(menu.get_attribute('aria-expanded')=='false','focus leaving mobile menu closes it')
 menu.click()
 menu_page.set_viewport_size({'width':1280,'height':800})
 menu_page.wait_for_function("document.querySelector('.b-menu').getAttribute('aria-expanded')==='false'")
 menu_page.set_viewport_size({'width':390,'height':844})
 check(not menu_page.locator('#b-navigation a').is_visible(),'desktop resize resets mobile disclosure')
 menu_page.close()
 # Verify actual workspace CSS controls at narrow widths and high contrast.
 controls=browser.new_page(viewport={'width':320,'height':844})
 controls.set_content('<body class="b-app"><div class="b-body"><main class="b-main"><section class="b-panel"><label class="b-field">Potvrda<input type="checkbox" name="confirm"></label><label class="b-field">Odabir<input type="radio" name="choice"></label><label class="b-field">Naziv<input type="text" name="title"></label><label class="b-field">Datoteka<input type="file" name="archive"></label><div class="b-toolbar"><button type="button">Formatiranje</button></div><div class="b-actions"><button class="b-button">Spremi promjene</button></div></section></main></div></body>')
 controls.add_style_tag(content=(r/'workspace.css').read_text())
 for width in (320,390,768,1280):
  controls.set_viewport_size({'width':width,'height':844})
  check(controls.evaluate("document.documentElement.scrollWidth <= innerWidth+1"),'workspace controls fit '+str(width))
  for selector in ('input[type=checkbox]','input[type=radio]'):
   check(controls.locator(selector).evaluate("(e)=>e.getBoundingClientRect().width===20&&e.getBoundingClientRect().height===20"),'native choice geometry '+selector+' '+str(width))
  controls.locator('input[type=checkbox]').focus()
  controls.keyboard.press('Tab')
  check(controls.locator('input[type=radio]').evaluate("(e)=>e===document.activeElement&&e.matches(':focus-visible')&&getComputedStyle(e).outlineColor==='rgb(104, 224, 213)'&&parseFloat(getComputedStyle(e).outlineWidth)>=3"),'workspace keyboard focus '+str(width))
  if width<=760:
   check(controls.locator('.b-button').evaluate("(e)=>e.getBoundingClientRect().height>=44"),'mobile primary touch target '+str(width))
   check(controls.locator('.b-toolbar button').evaluate("(e)=>e.getBoundingClientRect().height>=44"),'mobile editor touch target '+str(width))
 controls.emulate_media(forced_colors='active')
 check(controls.locator('input[type=radio]').evaluate("(e)=>getComputedStyle(e).outlineStyle==='solid'&&parseFloat(getComputedStyle(e).outlineWidth)>=3"),'forced colors retains keyboard outline')
 controls.close()
 # Presentation-only CSS: keep native commerce form controls and keyboard focus.
 shop=browser.new_page(viewport={'width':320,'height':844})
 shop.set_content('<body class="brendy-site"><main class="shell main-content"><article class="entry"><div class="woocommerce"><form><label for="email">Adresa e-pošte</label><input id="email" name="email" type="email" style="width:600px"><button type="submit">Prijavi se</button></form></div></article><section class="entry brendy-shop"><h2 class="woocommerce-loop-product__title">'+('DugačakNazivProizvoda'*12)+'</h2></section></main></body>')
 shop.add_style_tag(content=(Path(os.environ['BRENDY_ROOT'])/'wp-content/themes/brendy-starter/style.css').read_text())
 for width in (320,390,768,1280):
  shop.set_viewport_size({'width':width,'height':844})
  check(shop.evaluate("document.documentElement.scrollWidth <= innerWidth+1"),'starter commerce long labels and form fit '+str(width))
  check(shop.locator('[name=email]').evaluate("(e)=>e.getBoundingClientRect().width<=e.closest('form').getBoundingClientRect().width+1"),'starter native email field bounded '+str(width))
 shop.locator('[name=email]').fill('kupac@example.invalid')
 shop.keyboard.press('Tab')
 check(shop.locator('button[type=submit]').evaluate("(e)=>e===document.activeElement&&e.matches(':focus-visible')&&getComputedStyle(e).outlineStyle==='solid'"),'starter commerce retains keyboard focus')
 check(shop.locator('[name=email]').input_value()=='kupac@example.invalid','starter commerce form value retained')
 shop.close()
 browser.close()
 print('TOTAL',n)
