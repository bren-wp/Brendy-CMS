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
define('HTML_PATH_ADMIN_ROOT','/admin/');
$L = new class { public function g($s) { return $s; } };
$security = new class { public function getTokenCSRF() { return str_repeat('a',64); } };
$orderParent = '';
$db = ['a'=>['type'=>'static','position'=>1,'title'=>'Alpha'],
       'b'=>['type'=>'static','position'=>2,'title'=>'Beta'],
       'c'=>['type'=>'static','position'=>3,'title'=>'Gamma']];
$orderRows = BrendyAdminContentOrder::group($db,'','admin');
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
        assert page.evaluate('document.documentElement.scrollWidth <= window.innerWidth')
        assert not errors,errors
        print(f'[PASS] Static order rendered PHP, keyboard buttons, native drag/drop and form order at {width}px')
        page.close()
    browser.close()
