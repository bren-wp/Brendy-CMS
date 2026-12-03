#!/usr/bin/env python3
"""Stvarni PHP panel, stvarni JS editor fallback i javni HTML sanitizer."""
import os, shutil, subprocess
from pathlib import Path
from playwright.sync_api import sync_playwright
ROOT=Path(__file__).resolve().parent.parent
markup=subprocess.check_output(['php','-r',"""require 'tests/bootstrap.php'; define('HTML_PATH_ROOT','/'); $L=new class {public function g($s){return $s;}}; include 'jezgra/administracija/pogledi/content-blocks.php';"""],cwd=ROOT,text=True)
markup=markup.split('<script src=',1)[0]
editor=(ROOT/'jezgra/urednik/urednik.js').read_text()
blocks=(ROOT/'jezgra/urednik/page-blocks.js').read_text()
layout=(ROOT/'jezgra/urednik/page-layout.js').read_text()
cases=[
('heading',{'text':'Title','level':'3'},'<h3>Title</h3>'),
('paragraph',{'text':'<img onerror=alert(1)>'},'&lt;img'),
('image',{'text':'Alt','extra':'Caption','url':'/uploads/image.jpg'},'alt="Alt"'),
('button',{'text':'Read','url':'/about'},'href="/about"'),
('section',{'text':'Services','extra':'Description'},'brendy-block-section'),
('container',{'text':'Inside'},'brendy-block-container'),
('columns',{'text':'Left','extra':'Right'},'brendy-block-columns'),
('spacer',{'size':'large'},'brendy-block-spacer-large'),
('divider',{},'<hr'),
('faq',{'text':'Question','extra':'Answer'},'brendy-block-faq'),
('table',{'text':'A|B','extra':'One|Two'},'<th scope="col">A</th>'),
('cta',{'text':'Next','extra':'Contact','url':'/contact'},'brendy-content-callout'),
("icon",{"text":"star","size":"medium"},"brendy-block-icon-medium"),
("gallery",{"text":"Photos","extra":"View | /uploads/photo.jpg"},"brendy-block-gallery-grid"),
("document",{"text":"Manual","url":"/manual.pdf"},"brendy-block-document"),
("services",{"text":"Design","extra":"Websites"},"brendy-block-service"),
("pricing",{"text":"Basic","extra":"20 EUR","url":"/contact"},"brendy-block-price"),
("team",{"text":"Ana","extra":"Designer","url":"/uploads/ana.jpg"},"brendy-block-team"),
("testimonials",{"text":"Client","extra":"Excellent"},"brendy-block-testimonial"),
("partners",{"text":"Partners","extra":"Example | https://example.org"},"brendy-block-partners"),
("accordion",{"text":"Question","extra":"Answer"},"<summary>Question</summary>"),
("contact-details",{"text":"Contact","extra":"Rijeka, Croatia"},"brendy-block-contact"),
("social-links",{"text":"Follow","extra":"Website | https://example.org"},"brendy-block-social"),
("opening-hours",{"text":"Hours","extra":"Monday | 09:00-17:00"},"brendy-block-opening-hours"),
("statistics",{"text":"Facts","extra":"Projects | 20"},"brendy-block-statistics"),
("timeline",{"text":"History","extra":"2020 | Founded"},"brendy-block-timeline"),
("portfolio",{"text":"Project","extra":"Description","url":"/uploads/project.jpg"},"brendy-block-portfolio"),
("slider",{"text":"Slides","extra":"One | /one.jpg\nTwo | /two.jpg"},"brendy-block-slider-track"),
("video",{"text":"Video","url":"/clip.mp4"},"<video"),
("audio",{"text":"Audio","url":"/clip.mp3"},"<audio"),
("tabs",{"text":"Info","extra":"One | First\nTwo | Second"},"brendy-block-tabs"),
("modal",{"text":"Open","extra":"Dialog content"},"brendy-block-modal"),
("countdown",{"text":"Launch","extra":"2099-01-01T12:00:00Z"},"datetime=\"2099-01-01T12:00:00Z\""),
("posts",{"text":"Latest posts"},"brendy-dynamic-posts"),
("categories",{"text":"Topics"},"brendy-dynamic-categories"),
("related-content",{"text":"Related"},"brendy-dynamic-related-content"),
("breadcrumb",{"text":"Location"},"brendy-dynamic-breadcrumb"),
("search",{"text":"Search"},"brendy-dynamic-search"),
("map",{"text":"Office","extra":"45.3271, 14.4422"},"brendy-map-link"),
("contact-form",{"text":"Contact"},"brendy-dynamic-contact-form")]
with sync_playwright() as pw:
    browser=pw.chromium.launch(executable_path=os.environ.get('CHROMIUM',shutil.which('chromium') or ''),args=['--no-sandbox'])
    for width in (360,768,1440):
        page=browser.new_page(viewport={'width':width,'height':900})
        page.set_content('<form id="jsform">'+markup+'<textarea id="jseditor"></textarea></form><script>'+editor+'</script><script>'+blocks+'</script><script>'+layout+'</script>')
        page.locator('.brendy-block-panel summary').first.click()
        for kind,values,expected in cases:
            page.locator('#brendy-block-type').select_option(kind)
            page.locator('#jseditor').fill('')
            for key,val in values.items():
                field=page.locator('#brendy-block-'+key)
                if key in ('level','size'):field.select_option(val)
                else:field.fill(val)
            page.locator('#brendy-block-insert').click()
            html=page.locator('#jseditor').input_value()
            assert expected in html,(kind,html)
            # Server-side public rendering must keep the block and escape text.
            result=subprocess.check_output(['php','-r',"require 'tests/bootstrap.php'; define('BRENDY_MAX_CONTENT_BYTES',2097152); require 'jezgra/functions.php'; echo brendySanitizeContentHtml(stream_get_contents(STDIN));"],input=html,cwd=ROOT,text=True)
            assert expected in result,(kind,result)
            assert '<script' not in result and '<img onerror' not in result
        page.locator('#brendy-block-type').select_option('button')
        page.locator('#brendy-block-text').fill('Unsafe')
        for bad in ['javascript:alert(1)','data:text/html,test','//example.org','https://user:pass@example.org']:
            page.locator('#jseditor').fill('')
            page.locator('#brendy-block-url').fill(bad)
            page.locator('#brendy-block-insert').click()
            assert page.locator('#jseditor').input_value()=='' and page.locator('#brendy-block-status').inner_text()=='Enter valid block fields'
        print(f'[PASS] 40 block insertions, actual fallback, public sanitizer and unsafe URL rejection {width}px')
        # Strukturirani raspored: učitavanje, ugniježđeni stupci, spremanje i stale zaštita.
        page.locator('#jseditor').fill('<p>Existing content</p>')
        page.locator('.brendy-block-panel summary').nth(1).click()
        page.locator('[data-layout-action=load]').click()
        page.locator('[data-layout-action=section]').click()
        page.locator('[data-kind=section] > .brendy-layout-row > button').first.click()
        page.locator('[data-layout-action=columns]').click()
        page.locator('[data-kind=column] > .brendy-layout-row > button').first.click()
        page.locator('#brendy-block-type').select_option('paragraph')
        page.locator('#brendy-block-text').fill('Nested content')
        page.locator('#brendy-block-queue').click()
        page.locator('[data-layout-action=apply]').click()
        persisted=page.locator('#jseditor').input_value()
        assert 'Existing content' in persisted and 'brendy-layout-columns' in persisted and 'Nested content' in persisted
        page.locator('[data-layout-action=load]').click()
        assert page.locator('[data-kind=column]').count()==2 and page.locator('[data-kind=block]').count()==1
        page.locator('#jseditor').fill(persisted+'<p>Newer edit</p>')
        page.locator('[data-layout-action=apply]').click()
        assert page.locator('#jseditor').input_value().endswith('<p>Newer edit</p>')
        assert 'Content changed' in page.locator('[data-layout-status]').inner_text()
        print(f'[PASS] Structured nested layout, reload and stale protection {width}px')
        # Stvarni javni JS: interaktivne kontrole rade na sanitiziranom izlazu.
        public=(ROOT/'jezgra/js/content-blocks.js').read_text()
        htmls=[]
        for kind,values,_ in cases[-13:-7]:
            page.locator('#brendy-block-type').select_option(kind)
            page.locator('#jseditor').fill('')
            for key,val in values.items(): page.locator('#brendy-block-'+key).fill(val)
            page.locator('#brendy-block-insert').click()
            htmls.append(page.locator('#jseditor').input_value())
        safe=subprocess.check_output(['php','-r',"require 'tests/bootstrap.php'; define('BRENDY_MAX_CONTENT_BYTES',2097152); require 'jezgra/functions.php'; echo brendySanitizeContentHtml(stream_get_contents(STDIN));"],input=''.join(htmls),cwd=ROOT,text=True)
        page.set_content('<html lang="en"><style>'+ (ROOT/'jezgra/css/brendy-theme.css').read_text() +'</style><body>'+safe+'<script>'+public+'</script></body></html>')
        assert page.locator('video').get_attribute('controls') is not None
        assert page.locator('audio').get_attribute('preload')=='none'
        tabs=page.locator('.brendy-block-tabs')
        assert tabs.locator('[role=tab]').count()==2
        tabs.locator('[role=tab]').nth(1).click()
        assert tabs.locator('[role=tabpanel]').nth(1).is_visible() and not tabs.locator('[role=tabpanel]').nth(0).is_visible()
        page.locator('details.brendy-block-modal summary').click()
        assert page.locator('dialog').evaluate('(el)=>el.open')
        page.locator('dialog button').click()
        assert not page.locator('dialog').evaluate('(el)=>el.open')
        assert page.locator('.brendy-block-countdown-value').inner_text()!=''
        slider=page.locator('.brendy-block-slider')
        slider.locator('button').nth(1).click()
        assert slider.locator('.brendy-block-slider-track').evaluate('(el)=>el.scrollLeft')>0
        print(f'[PASS] Public native media controls, slider, tabs, modal and countdown {width}px')
        map_html='<section class="brendy-block-map"><h3>Office</h3><a class="brendy-map-link" href="https://www.openstreetmap.org/?mlat=45.3271&amp;mlon=14.4422#map=16/45.3271/14.4422">Office</a></section>'
        page.route('https://www.openstreetmap.org/**',lambda route:route.fulfill(status=200,body='map test'))
        page.set_content('<html lang="en"><body>'+map_html+'<script>'+public+'</script></body></html>')
        assert page.locator('iframe').count()==0
        page.get_by_role('button',name='Load external map').click()
        assert page.locator('iframe').get_attribute('src').startswith('https://www.openstreetmap.org/export/embed.html?')
        assert page.locator('iframe').get_attribute('referrerpolicy')=='no-referrer'
        print(f'[PASS] Map consent and fixed provider URL {width}px')
        page.close()
    browser.close()
