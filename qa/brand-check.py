#!/usr/bin/env python3
"""Read-only regression check of captured public response bodies; not an identification guarantee."""
import argparse, pathlib, re, sys
MARKERS = re.compile(r'wordpress(?:\.org|\.com)?|x-generator|x-pingback|api\.w\.org|wp-(?:admin|includes|content|login\.php|login-logo|login-log-in|login-lost-password|core-ui|json|sitemap|block-[a-z0-9_-]+|img-auto-sizes-contain|emoji|die)|(?:/|\\/)wp(?:/|\\/)v[0-9]+|w-logo-gray-white-bg\.png', re.I)
def main():
    p=argparse.ArgumentParser(description='Provjera spremljenih javnih HTML/CSS/JS/JSON/XML odgovora. Bez mrežnih zahtjeva.');p.add_argument('paths',nargs='+',type=pathlib.Path);a=p.parse_args();count=0;bad=0
    for path in a.paths:
        if not path.is_file() or path.is_symlink(): print('Neispravna datoteka:',path,file=sys.stderr);return 2
        count+=1
        text=path.read_text(encoding='utf-8',errors='replace')
        hits=sorted(set(x.group(0).lower() for x in MARKERS.finditer(text)))
        if hits: bad+=1;print(f'{path}: {", ".join(hits)}')
        else: print(f'{path}: bez provjeravanih oznaka')
    print(f'Provjereno: {count}; s nalazima: {bad}.');return int(bad>0)
if __name__=='__main__': sys.exit(main())
