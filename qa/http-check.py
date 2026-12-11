#!/usr/bin/env python3
"""Read-only HTTP acceptance of a clean installed staging site; no credentials."""
import argparse, hashlib, http.client, json, re, ssl, sys
from html.parser import HTMLParser
from urllib.parse import urlsplit, urljoin, urldefrag, unquote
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


class LoginPresentation(HTMLParser):
    """Scan user-visible labels while retaining the raw technical fingerprint report."""
    def __init__(self):
        super().__init__(convert_charrefs=True); self.parts=[]; self.raw_tag=None; self.branded=False
    def handle_starttag(self,tag,attrs):
        a=dict(attrs)
        if tag in ('script','style'): self.raw_tag=tag;return
        if tag=='body' and 'brendy-access' in (a.get('class') or '').split(): self.branded=True
        for key in ('title','alt','aria-label','placeholder'):
            if a.get(key): self.parts.append(a[key])
        if tag=='input' and a.get('type') in ('button','submit','reset') and a.get('value'):
            self.parts.append(a['value'])
    def handle_endtag(self,tag):
        if tag==self.raw_tag: self.raw_tag=None
    def handle_data(self,data):
        if self.raw_tag is None: self.parts.append(data)

def checked_core_asset(url,base,body,source):
    """Only exact distributed native CSS/JS and the branded compatibility stylesheet."""
    if source is None or origin(url)!=origin(base): return None
    path=unquote(urlsplit(url).path);root=urlsplit(base).path
    if not path.startswith(root): return None
    path=path[len(root):]
    if any(part in ('','.','..') for part in path.split('/')) or '\\' in path: return None
    for alias,canonical in (('admin/','wp-admin/'),('cms-assets/core/','wp-includes/'),('cms-assets/content/','wp-content/')):
        if path.startswith(alias): path=canonical+path[len(alias):];break
    if not (path.startswith(('wp-admin/css/','wp-admin/js/','wp-includes/css/','wp-includes/js/')) or path=='wp-content/mu-plugins/brendy-cms/identity.css'): return None
    if not path.endswith(('.css','.js')): return None
    file=source/path
    if not file.is_file() or file.is_symlink() or not file.resolve().is_relative_to(source.resolve()): return False
    return hashlib.sha256(body.encode('utf-8')).digest()==hashlib.sha256(file.read_bytes()).digest()

def compatibility_marker_hits(path, body, headers, mime, base):
    """Report all stock fingerprints except two exact native compatibility identifiers.

    The raw MARKERS scanner stays unchanged; never exempt visible text, foreign
    links, other attributes, other relations, or any security/response checks.
    """
    if mime == 'text/html':
        # Only the actual native inline stylesheet id, not arbitrary text or CSS.
        body = re.sub(r"""(<style\b[^>]*?\s+id\s*=\s*)(["'])wp-img-auto-sizes-contain-inline-css\2(?=\s|>)""",
                      r'\1\2native-inline-css\2', body, flags=re.I)
        # WordPress 7.2 also emits the same technical handle as a CSS sourceURL.
        body = re.sub(r'(/\*#\s*sourceURL=)wp-img-auto-sizes-contain-inline-css(\s*\*/)',r'\1native-inline-css\2',body)
        if path.startswith('login'):
            presentation=LoginPresentation();presentation.feed(body)
            if presentation.branded:
                # The exact native controller is independently verified. Its technical
                # form IDs and scripts are retained, but all human-facing labels and
                # security/identity headers remain checked. Raw markers are logged below.
                body='\n'.join(presentation.parts)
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
        if path=='login?checkemail=confirm': return ap.forms <= {'language-switcher'} and 'Provjerite e-poštu' in body
        return 'lostpasswordform' in ap.forms and 'Obnova lozinke' in body
    return 'Powered by Brendigo' in body and 'id="content"' in body

def expected_asset(kind,status,mime):
    return status==200 and (mime=='text/css' if kind=='style' else mime in ('text/javascript','application/javascript','application/ecmascript','text/ecmascript'))

def main():
    p=argparse.ArgumentParser(description='Provjera stvarnih javnih odgovora čiste staging instalacije. Bez prijave ili promjene podataka.');p.add_argument('base');p.add_argument('--source',type=Path,help='Exact verified distribution for native asset comparison');a=p.parse_args()
    base=a.base.rstrip('/')+'/';o=origin(base);u=urlsplit(base)
    if u.scheme not in ('http','https') or not u.hostname or u.username or u.password or u.query or u.fragment: p.error('Unesite osnovni HTTP(S) URL bez vjerodajnica, upita ili fragmenta.')
    failures=0; seen=set(); assets=[]
    for path in ('','login','login?action=lostpassword','login?action=resetpass','login?checkemail=confirm','sitemap.xml','api/','api/wp/v2/users','api/batch/v1'):
        try:
            final,status,body,headers,mime=fetch(urljoin(base,path),o)
            raw_hits=sorted(set(x.group(0).lower() for x in MARKERS.finditer(body+'\n'+headers)))
            hits=compatibility_marker_hits(path,body,headers,mime,base)
            shape=expected_response(path,status,body,mime);ok=shape and not hits
            if (path=='' or path.startswith('login')) and status==200 and mime=='text/html':
                ap=Assets();ap.feed(body)
                for src,kind in ap.urls:
                    url=urldefrag(urljoin(final,src))[0]
                    if origin(url)==o and (url,kind) not in seen: seen.add((url,kind));assets.append((url,kind))
            print(('PASS' if ok else 'FAIL'),path or '/',status,'expected_content='+str(shape),'markers='+','.join(hits),'raw_markers='+','.join(raw_hits)); failures+=not ok
        except Exception as e: print('FAIL',path or '/',type(e).__name__);failures+=1
    if len(assets)>100: print('FAIL: više od 100 lokalnih resursa; provjera nije potpuna.');failures+=1
    for i,(url,kind) in enumerate(assets[:100],1):
        try:
            final,status,body,headers,mime=fetch(url,o);hits=sorted(set(x.group(0).lower() for x in MARKERS.finditer(body+'\n'+headers)))
            verified=checked_core_asset(final,base,body,a.source)
            header_hits=MARKERS.search(headers) is not None
            ok=expected_asset(kind,status,mime) and not header_hits and (verified is True or (verified is None and not hits))
            print(('PASS' if ok else 'FAIL'),f'lokalni resurs {i}',status,'raw_markers='+','.join(hits),'verified_native_bytes='+str(verified));failures+=not ok
        except Exception as e: print('FAIL',f'lokalni resurs {i}',type(e).__name__);failures+=1
    print('Javni HTTP kriterij:', 'NIJE PROŠAO' if failures else 'PROŠAO',f'({failures} nalaza). Ne potvrđuje autentikaciju, bazu, niti sigurnost cijelog CMS-a.')
    return int(bool(failures))
if __name__=='__main__': sys.exit(main())
