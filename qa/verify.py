#!/usr/bin/env python3
"""Read-only Brendy:CMS integrity verification. Python 3 standard library."""
import argparse, hashlib, json, pathlib, sys, zipfile

def digest(f):
    h=hashlib.sha256()
    while True:
        data=f.read(1024*1024)
        if not data: return h.hexdigest()
        h.update(data)

def main():
    parser=argparse.ArgumentParser(description='Provjera ZIP paketa ili čiste raspakirane distribucije. Ne izvršava CMS kod.')
    parser.add_argument('target',type=pathlib.Path)
    args=parser.parse_args(); target=args.target
    manifest=json.loads(pathlib.Path(__file__).with_name('manifest.json').read_text(encoding='utf-8'))
    if target.is_file():
        expected=manifest['packages'].get(target.name)
        if not expected: print('Nepoznati naziv paketa.'); return 2
        with target.open('rb') as f: actual=digest(f)
        if actual!=expected: print('SHA-256 se ne podudara.'); return 1
        with zipfile.ZipFile(target) as z:
            if z.testzip() is not None: print('ZIP CRC ne prolazi.'); return 1
        print('SHA-256 i ZIP CRC odgovaraju manifestu.'); return 0
    if not target.is_dir() or target.is_symlink(): print('Neispravna mapa.'); return 2
    root=target.resolve(); expected=manifest['files']; issues=[]; found=set()
    for name,want in expected.items():
        path=root
        for part in pathlib.PurePosixPath(name).parts:
            path=path/part
            if path.is_symlink(): break
        if path.is_symlink() or not path.is_file(): issues.append((name,'nedostaje ili simbolička poveznica'));continue
        with path.open('rb') as f: got=digest(f)
        if got!=want: issues.append((name,'razlika'))
    for path in root.rglob('*'):
        if path.is_file() or path.is_symlink(): found.add(path.relative_to(root).as_posix())
    for name in sorted(found-set(expected)): issues.append((name,'dodatna datoteka'))
    for name,kind in issues[:100]: print(kind+': '+name)
    print(f'Provjereno {len(expected)} očekivanih datoteka; ukupno razlika: {len(issues)}')
    return 1 if issues else 0

if __name__=='__main__': sys.exit(main())
