from pathlib import Path
from importlib.machinery import SourceFileLoader
m=SourceFileLoader('http_gate',str(Path(__file__).resolve().parents[1]/'http-check.py')).load_module()
n=0
def check(v,s):
 global n
 assert v,s
 n+=1;print('PASS',s)
home='<main id="content">Powered by Brendigo</main>'
login='<form id="loginform">Brendy:CMS</form>'
check(m.expected_response('',200,home,'text/html'),'real starter homepage shape')
check(not m.expected_response('',500,home,'text/html'),'HTTP 500 rejected')
check(m.expected_response('login',200,login,'text/html'),'login form shape')
check(not m.expected_response('login',200,home,'text/html'),'homepage instead of login rejected')
check(not m.expected_response('',200,login,'text/html'),'login instead of homepage rejected')
check(m.expected_response('sitemap.xml',200,'<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"/>','application/xml'),'XML sitemap accepted')
check(not m.expected_response('sitemap.xml',200,home,'text/html'),'HTML fallback sitemap rejected')
check(not m.expected_response('sitemap.xml',200,'<html/>','application/xml'),'wrong XML root rejected')
check(m.expected_response('api/',404,'{"code":"brendy_route_unavailable"}','application/json'),'expected REST rejection')
check(not m.expected_response('api/',404,'{"code":"rest_no_route"}','application/json'),'generic REST failure rejected')
check(not m.expected_response('api/',404,home,'text/html'),'HTML API error rejected')
check(not m.expected_response('api/',404,'[]','application/json'),'non-object API response rejected')
check(m.expected_asset('style',200,'text/css') and m.expected_asset('script',200,'application/javascript'),'correct asset MIME types')
check(not m.expected_asset('style',200,'text/html') and not m.expected_asset('script',404,'text/javascript'),'wrong MIME/status rejected')
check(m.MARKERS.search('class="wp-login-logo wp-core-ui"') is not None,'additional login fingerprints detected')
lost='<form id="lostpasswordform">Brendy:CMS Obnova lozinke</form>'
check(m.expected_response('login?action=lostpassword',200,lost,'text/html'),'recovery request shape')
check(m.expected_response('login?action=resetpass',200,lost,'text/html'),'invalid reset leads to recovery request')
check(not m.expected_response('login?action=lostpassword',200,login,'text/html'),'ordinary login rejected for recovery')
check(m.expected_response('login?checkemail=confirm',200,'<h1>Brendy:CMS Provjerite e-poštu</h1>','text/html'),'recovery status shape')
check(not m.expected_response('login?checkemail=confirm',500,'<h1>Brendy:CMS Provjerite e-poštu</h1>','text/html'),'recovery error rejected')
check(m.MARKERS.search(m.header_identity([('Link','<https://example.test/api/>; rel="https://api.w.org/"')])) is not None,'REST discovery header fingerprint detected')
check(m.MARKERS.search('id="wp-img-auto-sizes-contain-inline-css"') is not None,'image sizing style fingerprint detected')
check('SECRET' not in m.header_identity([('Set-Cookie','brendy_session_test=SECRET; Secure')]),'cookie values excluded')
check(m.expected_response('api/batch/v1',404,'{"code":"brendy_route_unavailable"}','application/json'),'batch discovery blocked')
check(m.MARKERS.search(m.header_identity([('X-GeNeRaToR','generic')])) is not None,'generator header name detected')
check(m.MARKERS.search(m.header_identity([('X-Pingback','hidden')])) is not None,'pingback header name detected')

base='https://example.test/'
native_style='<style id="wp-img-auto-sizes-contain-inline-css">img{contain-intrinsic-size:3000px 1500px}</style>'
native_link='<https://example.test/api/>; rel="https://api.w.org/"'
check(not m.compatibility_marker_hits('',native_style,'','text/html',base),'exact native inline style identifier permitted')
check(m.compatibility_marker_hits('','<p>wp-img-auto-sizes-contain</p>','','text/html',base),'visible marker still rejected')
check(m.compatibility_marker_hits('',native_style+'<p>WordPress</p>','','text/html',base),'stock visible branding still rejected')
check(m.compatibility_marker_hits('','<div id="wp-img-auto-sizes-contain-inline-css"></div>','','text/html',base),'non-style identifier still reported')
check(not m.compatibility_marker_hits('api/','{}',native_link,'application/json',base),'same-site native REST relation permitted')
check(m.compatibility_marker_hits('api/','{}',native_link+'\nx-generator','application/json',base),'other response markers still rejected')
check(m.compatibility_marker_hits('api/','{}','<https://other.test/api/>; rel="https://api.w.org/"','application/json',base),'foreign discovery link rejected')
check(m.compatibility_marker_hits('','',native_link,'text/html',base),'REST exception restricted to REST responses')
check(m.compatibility_marker_hits('api/','{"text":"WordPress"}',native_link,'application/json',base),'REST body branding still checked')

check(m.expected_response('login?checkemail=confirm',200,'<h2>Brendy:CMS Provjerite e-poštu</h2><form id="language-switcher"></form>','text/html'),'native language switcher retained on confirmation')
check(not m.expected_response('login?checkemail=confirm',200,'<h2>Brendy:CMS Provjerite e-poštu</h2><form id="loginform"></form>','text/html'),'credential form still rejected on confirmation')
native_login='<body class="login wp-core-ui brendy-access"><h2>Brendy:CMS</h2><form id="loginform" action="/wp-login.php"><label>Lozinka</label></form><script>/* wp-admin */</script></body>'
check(not m.compatibility_marker_hits('login',native_login,'','text/html',base),'native technical selectors allowed on branded login')
check(m.compatibility_marker_hits('login',native_login.replace('Lozinka','WordPress'),'','text/html',base),'visible stock brand remains rejected')
check(m.compatibility_marker_hits('login',native_login,'x-pingback','text/html',base),'native login does not exempt security headers')
check(m.compatibility_marker_hits('login',native_login.replace(' brendy-access',''),'','text/html',base),'unbranded native response remains rejected')
check(m.compatibility_marker_hits('',native_login,'','text/html',base),'login-only compatibility policy')
import tempfile
with tempfile.TemporaryDirectory() as tmp:
 source=Path(tmp); asset=source/'wp-admin/css/login.css';asset.parent.mkdir(parents=True);asset.write_text('.wp-core-ui{}',encoding='utf-8')
 check(m.checked_core_asset(base+'admin/css/login.css',base,'.wp-core-ui{}',source) is True,'exact native served bytes verified')
 check(m.checked_core_asset(base+'admin/css/login.css',base,'.wp-core-ui{bad}',source) is False,'modified native resource rejected')
 check(m.checked_core_asset(base+'admin/css/missing.css',base,'',source) is False,'missing native resource rejected')
 check(m.checked_core_asset('https://other.test/admin/css/login.css',base,'.wp-core-ui{}',source) is None,'foreign resource not exempt')
 check(m.checked_core_asset(base+'admin/css/../login.css',base,'.wp-core-ui{}',source) is None,'traversal not exempt')
brand_gate=SourceFileLoader('brand_gate',str(Path(__file__).resolve().parents[1]/'brand-check.py')).load_module()
site_name='native-install-site.html'
site_html='<style id="brendy-site-install-style">body{color:#12243a;--wp-admin-theme-color:#087c80}</style><body class="wp-core-ui admin-color-modern"><p>Brendy:CMS</p></body>'
def brand_hits(name,html):
 cleaned,retained=brand_gate.installer_compatibility_markers(name,html)
 return bool(brand_gate.MARKERS.search(cleaned)),retained
check(brand_hits(site_name,site_html)==(False,['--wp-admin-theme-color','wp-core-ui']),'exact native installer technical markers recognized and reported')
check(brand_hits('native-install-database.html',site_html)[0],'database bootstrap retains strict raw marker gate')
check(brand_hits(site_name,site_html+'<p>WordPress</p>')[0],'visible stock product name still rejected')
check(brand_hits(site_name,site_html+'<p>wp-admin</p>')[0],'visible technical path still rejected')
check(brand_hits(site_name,site_html.replace(':#087c80}',':#ffffff}'))[0],'different CSS declaration not exempt')
check(brand_hits(site_name,site_html.replace('brendy-site-install-style','other-style'))[0],'other style scope not exempt')
check(brand_hits(site_name,site_html+'<style>body{color:red;--wp-admin-theme-color:#087c80}</style>')[0],'duplicate declaration in another style not exempt')
check(brand_hits(site_name,site_html+'<a href="/wp-admin/">Admin</a>')[0],'unrelated core URL still rejected')
check(brand_hits(site_name,site_html.replace('</style>',';--wp-admin-theme-color:#087c80}</style>'))[0],'ambiguous repeated declaration not exempt')
print('TOTAL',n)
