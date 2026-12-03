#!/usr/bin/env python3
"""Provjera stvarnog PHP prikaza redoslijeda i nativnog drag/drop ponašanja."""
from pathlib import Path
import os, shutil, subprocess
from playwright.sync_api import sync_playwright, expect
ROOT = Path(__file__).resolve().parent.parent
markup = subprocess.check_output(['php','-r',"""
require 'tests/bootstrap.php';
require 'jezgra/functions.php';
require 'jezgra/pomocnici/admin-content-order.class.php';
require 'jezgra/pomocnici/admin-content-move.class.php';
define('HTML_PATH_ADMIN_ROOT','/admin/');
$L = new class { public function g($s) { return $s; } };
$security = new class { public function getTokenCSRF() { return str_repeat('a',64); } };
$orderParent = '';
$db = ['a'=>['type'=>'static','position'=>1,'title'=>'Alpha','uuid'=>str_repeat('a',32)],
       'b'=>['type'=>'static','position'=>2,'title'=>'Beta','uuid'=>str_repeat('b',32)],
       'c'=>['type'=>'static','position'=>3,'title'=>'Gamma','uuid'=>str_repeat('c',32)]];
$orderRows = BrendyAdminContentOrder::group($db,'','admin');
$moveChoices = BrendyAdminContentMove::choices($db,$orderRows);
include 'jezgra/administracija/pogledi/content-order.php';
"""],cwd=ROOT,text=True)
css = ''.join('<style>'+ (ROOT/p).read_text() +'</style>' for p in [
    'jezgra/css/bootstrap.min.css','jezgra/administracija/teme/brendy-admin/css/brendy.css'])
with sync_playwright() as pw:
    browser = pw.chromium.launch(executable_path=os.environ.get('CHROMIUM',shutil.which('chromium') or ''),args=['--no-sandbox'])
    for width in (360,390,768,1024,1280,1440,1920,2560):
        page = browser.new_page(viewport={'width':width,'height':900})
        page.set_default_timeout(5000)
        errors=[]
        page.on('pageerror',lambda e: errors.append(str(e)))
        page.set_content('<!doctype html><html><head><meta name="viewport" content="width=device-width, initial-scale=1">'+css+'</head><body class="brendy-admin"><main class="container p-3">'+markup+'</main></body></html>')
        rows=page.locator('.brendy-order-row')
        keys=lambda: rows.evaluate_all("(els)=>els.map(x=>x.querySelector('input').value.split(':')[0])")
        save=page.locator('#brendy-order-save')
        assert keys()==['a','b','c']
        expect(save).to_be_disabled()
        rows.nth(1).locator('[data-order-move="up"]').click()
        assert keys()==['b','a','c']
        expect(save).to_be_enabled()
        rows.nth(0).locator('[data-order-move="down"]').click()
        assert keys()==['a','b','c']
        expect(save).to_be_disabled()
        rows.nth(2).drag_to(rows.nth(0),source_position={'x':15,'y':10},target_position={'x':15,'y':3})
        assert keys()==['c','a','b'], keys()
        expect(save).to_be_enabled()
        page.evaluate("""() => document.querySelector('#brendy-order-form').addEventListener('submit',e=>{
            e.preventDefault(); window.submitted=Array.from(new FormData(e.target).getAll('order_tokens[]')).map(x=>x.split(':')[0]);
        })""")
        save.click()
        assert page.evaluate('window.submitted')==['c','a','b']
        # Povlačenje bira izvor, ali ne šalje zahtjev prije potvrde promjene URL-a.
        grip=rows.nth(1).locator('.bi-grip-vertical')
        drop=page.locator('#brendy-move-drop')
        drop.scroll_into_view_if_needed()
        grip.scroll_into_view_if_needed()
        start=grip.bounding_box()
        end=drop.bounding_box()
        assert start and end and end['y']+10 < 900, (width,start,end)
        page.mouse.move(start['x']+start['width']/2,start['y']+start['height']/2)
        page.mouse.down()
        page.mouse.move(end['x']+15,end['y']+12,steps=12)
        page.mouse.move(end['x']+20,end['y']+16,steps=3)
        page.mouse.up()
        source=page.locator('#brendy-move-source')
        destination=page.locator('#brendy-move-target')
        assert source.input_value().split(':')[0]=='a', (width,source.input_value(),keys())
        expect(destination.locator('option[data-page-key="a"]')).to_be_disabled()
        expect(destination.locator('option[data-page-key=""]')).to_be_disabled()
        destination.select_option(value=destination.locator('option[data-page-key="b"]').get_attribute('value'))
        form=page.locator('#brendy-move-form')
        assert not form.evaluate('(el)=>el.checkValidity()')
        form.locator('[name=move_confirm]').check()
        assert form.evaluate('(el)=>el.checkValidity()')
        page.evaluate("""() => document.querySelector('#brendy-move-form').addEventListener('submit',e=>{
            e.preventDefault(); window.moveSubmitted=Object.fromEntries(new FormData(e.target));
        })""")
        form.locator('button[type=submit]').click()
        payload=page.evaluate('window.moveSubmitted')
        assert payload['move_source'].split(':')[0]=='a' and payload['move_target'].split(':')[0]=='b' and payload['move_confirm']=='1'
        assert page.evaluate('document.documentElement.scrollWidth <= window.innerWidth')
        assert not errors,errors
        print(f'[PASS] Static order rendered PHP, keyboard buttons, native drag/drop, form order and explicit cross-parent confirmation at {width}px')
        page.close()
    browser.close()
