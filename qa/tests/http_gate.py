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
print('TOTAL',n)
