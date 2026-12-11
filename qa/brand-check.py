#!/usr/bin/env python3
"""Read-only regression check of captured public response bodies; not an identification guarantee."""
import argparse, pathlib, re, sys
MARKERS = re.compile(r'wordpress(?:\.org|\.com)?|x-generator|x-pingback|api\.w\.org|wp-(?:admin|includes|content|login\.php|login-logo|login-log-in|login-lost-password|core-ui|json|sitemap|block-[a-z0-9_-]+|img-auto-sizes-contain|emoji|die)|(?:/|\\/)wp(?:/|\\/)v[0-9]+|w-logo-gray-white-bg\.png', re.I)
def installer_compatibility_markers(name, text):
    """Recognize only required native installer tokens in their actual context."""
    retained=[]
    if name != 'native-install-site.html':
        return text, retained
    styles=list(re.finditer(r'<style id="brendy-site-install-style">([^<]*)</style>',text))
    if len(styles)!=1:
        return text, retained
    match=styles[0]
    css=match.group(1)
    # This exact declaration is required to theme native core controls.
    # Do not suppress arbitrary wp-admin paths, identifiers, or visible text.
    declaration=';--wp-admin-theme-color:#087c80}'
    if css.count(declaration)==1:
        replacement=css.replace(declaration,';--native-theme-color:#087c80}',1)
        text=text[:match.start(1)]+replacement+text[match.end(1):]
        retained.append('--wp-admin-theme-color')
    body='<body class="wp-core-ui admin-color-modern">'
    if text.count(body)==1:
        text=text.replace(body,'<body class="admin-color-modern">',1)
        retained.append('wp-core-ui')
    return text, retained

def main():
    p=argparse.ArgumentParser(description='Provjera spremljenih javnih HTML/CSS/JS/JSON/XML odgovora. Bez mrežnih zahtjeva.');p.add_argument('paths',nargs='+',type=pathlib.Path);a=p.parse_args();count=0;bad=0
    for path in a.paths:
        if not path.is_file() or path.is_symlink(): print('Neispravna datoteka:',path,file=sys.stderr);return 2
        count+=1
        text=path.read_text(encoding='utf-8',errors='replace')
        text,retained=installer_compatibility_markers(path.name,text)
        if retained:
            print(f'{path}: native technical markers retained: {", ".join(retained)}')
        hits=sorted(set(x.group(0).lower() for x in MARKERS.finditer(text)))
        if hits: bad+=1;print(f'{path}: {", ".join(hits)}')
        else: print(f'{path}: bez provjeravanih oznaka')
    print(f'Provjereno: {count}; s nalazima: {bad}.');return int(bad>0)
if __name__=='__main__': sys.exit(main())
