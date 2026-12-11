#!/usr/bin/env python3
"""Read-only HTTP acceptance of a clean installed staging site; no credentials."""
import argparse, http.client, json, re, ssl, sys
from html.parser import HTMLParser
from urllib.parse import urlsplit, urljoin, urldefrag
from pathlib import Path
from importlib.machinery import SourceFileLoader
MARKERS=SourceFileLoader('brand_check', str(Path(__file__).with_name('brand-check.py'))).load_module().MARKERS
MAX=4*1024*1024
class Assets(HTMLParser):
    def __init__(self): super().__init__(convert_charrefs=True); self.urls=[]; self.forms=set()
    def handle_starttag(self,tag,attrs):
        a=dict(attrs)
        if tag=='form' and a.get('id'): self.forms.add(a['id'])
        if tag=='script' and a.get('src'): self.urls.append((a['src'],'script'))
        if tag=='link' and 'stylesheet' in (a.get('rel') or '').lower().split() and a.get('href'): self.urls.append((a['href'],'style'))

def origin(url):
    u=urlsplit(url); return (u.scheme.lower(),u.hostname,u.port or (443 if u.scheme=='https' else 80))
def header_identity(headers):
    # Do not expose cookie values, credentials or arbitrary response headers in diagnostics.
    return '\n'.join(k.lower() if k.lower() in ('x-generator','x-pingback') else v if k.lower() in ('x-redirect-by','link') else v.split('=',1)[0] if k.lower()=='set-cookie' else urlsplit(v).path for k,v in headers if k.lower() in ('x-redirect-by','set-cookie','location','link','x-generator','x-pingback'))

def fetch(url, expected_origin, depth=0):
    u=urlsplit(url)
    if u.username or u.password or origin(url)!=expected_origin or u.scheme not in ('http','https') or depth>5: raise ValueError('Nedopušteno preusmjeravanje ili URL.')
    conn=(http.client.HTTPSConnection(u.hostname,u.port,timeout=10,context=ssl.create_default_context()) if u.scheme=='https' else http.client.HTTPConnection(u.hostname,u.port,timeout=10))
    try:
        conn.request('GET',(u.path or '/')+('?' + u.query if u.query else ''),headers={'User-Agent':'Brendy-CMS-QA/2.0.2','Accept-Encoding':'identity'})
        res=conn.getresponse(); headers=res.getheaders(); status=res.status; body=res.read(MAX+1)
    finally: conn.close()
    if len(body)>MAX: raise ValueError('Odgovor premašuje sigurnosno ograničenje.')
    identity=header_identity(headers)
    if status in (301,302,303,307,308):
        dest=next((v for k,v in headers if k.lower()=='location'),None)
        if not dest: raise ValueError('Preusmjeravanje bez odredišta.')
        final,code,text,more,mime=fetch(urljoin(url,dest),expected_origin,depth+1)
        return final,code,text,identity+'\n'+more,mime
    mime=next((v.split(';',1)[0].strip().lower() for k,v in headers if k.lower()=='content-type'),'')
    return url,status,body.decode('utf-8','replace'),identity,mime


def compatibility_marker_hits(path, body, headers, mime, base):
    """Report all stock fingerprints except two exact native compatibility identifiers.

    The raw MARKERS scanner stays unchanged; never exempt visible text, foreign
    links, other attributes, other relations, or any security/response checks.
    """
    if mime == 'text/html':
        # Only the actual native inline stylesheet id, not arbitrary text or CSS.
        body = re.sub(r"""(<style\b[^>]*?\s+id\s*=\s*)(["'])wp-img-auto-sizes-contain-inline-css\2(?=\s|>)""",
                      r'\1\2native-inline-css\2', body, flags=re.I)
    if path.startswith('api/') and mime == 'application/json':
        native_link = '<' + urljoin(base, 'api/') + '>; rel="https://api.w.org/"'
        headers = '\n'.join(line for line in headers.splitlines() if line != native_link)
    return sorted(set(x.group(0).lower() for x in MARKERS.finditer(body+'\n'+headers)))

def expected_response(path,status,body,mime):
    if path.startswith('api/'):
        if status!=404 or mime!='application/json': return False
        try: return json.loads(body).get('code')=='brendy_route_unavailable'
        except (ValueError,AttributeError): return False
    if status!=200: return False
    if path=='sitemap.xml':
        import xml.etree.ElementTree as ET
        try: return mime in ('application/xml','text/xml') and ET.fromstring(body).tag.rsplit('}',1)[-1] in ('sitemapindex','urlset')
        except ET.ParseError: return False
    if mime!='text/html': return False
    if path in ('login','login?action=lostpassword','login?action=resetpass','login?checkemail=confirm'):
        ap=Assets();ap.feed(body)
        if 'Brendy:CMS' not in body: return False
        if path=='login': return 'loginform' in ap.forms
        if path=='login?checkemail=confirm': return not ap.forms and 'Provjerite e-poštu' in body
        return 'lostpasswordform' in ap.forms and 'Obnova lozinke' in body
    return 'Powered by Brendigo' in body and 'id="content"' in body

def expected_asset(kind,status,mime):
    return status==200 and (mime=='text/css' if kind=='style' else mime in ('text/javascript','application/javascript','application/ecmascript','text/ecmascript'))

def main():
    p=argparse.ArgumentParser(description='Provjera stvarnih javnih odgovora čiste staging instalacije. Bez prijave ili promjene podataka.');p.add_argument('base');a=p.parse_args()
    base=a.base.rstrip('/')+'/';o=origin(base);u=urlsplit(base)
    if u.scheme not in ('http','https') or not u.hostname or u.username or u.password or u.query or u.fragment: p.error('Unesite osnovni HTTP(S) URL bez vjerodajnica, upita ili fragmenta.')
    failures=0; seen=set(); assets=[]
    for path in ('','login','login?action=lostpassword','login?action=resetpass','login?checkemail=confirm','sitemap.xml','api/','api/wp/v2/users','api/batch/v1'):
        try:
            final,status,body,headers,mime=fetch(urljoin(base,path),o)
            hits=compatibility_marker_hits(path,body,headers,mime,base)
            shape=expected_response(path,status,body,mime);ok=shape and not hits
            if (path=='' or path.startswith('login')) and status==200 and mime=='text/html':
                ap=Assets();ap.feed(body)
                for src,kind in ap.urls:
                    url=urldefrag(urljoin(final,src))[0]
                    if origin(url)==o and (url,kind) not in seen: seen.add((url,kind));assets.append((url,kind))
            print(('PASS' if ok else 'FAIL'),path or '/',status,'expected_content='+str(shape),'markers='+','.join(hits)); failures+=not ok
        except Exception as e: print('FAIL',path or '/',type(e).__name__);failures+=1
    if len(assets)>100: print('FAIL: više od 100 lokalnih resursa; provjera nije potpuna.');failures+=1
    for i,(url,kind) in enumerate(assets[:100],1):
        try:
            _,status,body,headers,mime=fetch(url,o);hits=sorted(set(x.group(0).lower() for x in MARKERS.finditer(body+'\n'+headers)));ok=expected_asset(kind,status,mime) and not hits
            print(('PASS' if ok else 'FAIL'),f'lokalni resurs {i}',status,'markers='+','.join(hits));failures+=not ok
        except Exception as e: print('FAIL',f'lokalni resurs {i}',type(e).__name__);failures+=1
    print('Javni HTTP kriterij:', 'NIJE PROŠAO' if failures else 'PROŠAO',f'({failures} nalaza). Ne potvrđuje autentikaciju, bazu, niti sigurnost cijelog CMS-a.')
    return int(bool(failures))
if __name__=='__main__': sys.exit(main())
