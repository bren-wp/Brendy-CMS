#!/usr/bin/env python3
"""Prepare a NEW disposable source tree from the exact RC3 ZIP and reviewed replacements.
Never writes to an existing installation. Manifest is local integrity metadata, not a signature.
"""
import argparse, hashlib, json, os, pathlib, shutil, tempfile, zipfile
HERE=pathlib.Path(__file__).resolve().parent

def sha(data): return hashlib.sha256(data).hexdigest()

def prepare(package, destination):
    package=pathlib.Path(package).resolve(strict=True)
    destination=pathlib.Path(destination).absolute()
    if destination.exists() or destination.is_symlink(): raise ValueError('Odredište već postoji. Koristite novu mapu izvan produkcije.')
    if not destination.parent.is_dir(): raise ValueError('Nadređena mapa ne postoji.')
    review=json.loads((HERE/'review'/'changes.json').read_text(encoding='utf-8'))
    if sha(package.read_bytes()) != review['base_zip_sha256']: raise ValueError('Paket nije točan izvorni RC3 ZIP.')
    expected=json.loads((HERE/'manifest.json').read_text(encoding='utf-8'))['files']
    with tempfile.TemporaryDirectory(prefix='.brendy-review-',dir=destination.parent) as temp:
        tree=pathlib.Path(temp)/'site';tree.mkdir()
        with zipfile.ZipFile(package) as z:
            entries=[x for x in z.infolist() if not x.is_dir()]
            names=[x.filename for x in entries]
            additions={n for n,c in review['files'].items() if c['before'] is None}
            if not additions <= set(expected) or len(names)!=len(set(names)) or set(names)!=set(expected)-additions: raise ValueError('Neočekivan skup datoteka.')
            for x in entries:
                n=x.filename;rel=pathlib.PurePosixPath(n)
                if rel.is_absolute() or '..' in rel.parts or '\\' in n or ':' in n or (x.external_attr>>16)&0o170000==0o120000: raise ValueError('Nesigurna putanja ZIP-a.')
                b=z.read(x)
                change=review['files'].get(n)
                if change:
                    if sha(b)!=change['before']: raise ValueError('Polazna datoteka se razlikuje: '+n)
                    replacement=HERE/'review'/'files'/rel
                    if not replacement.is_file() or replacement.is_symlink(): raise ValueError('Nedostaje ispravak: '+n)
                    b=replacement.read_bytes()
                    if sha(b)!=change['after']: raise ValueError('Ispravak se razlikuje: '+n)
                if sha(b)!=expected[n]: raise ValueError('Izlazni sadržaj se razlikuje: '+n)
                out=tree/rel;out.parent.mkdir(parents=True,exist_ok=True);out.write_bytes(b)
            for n in sorted(additions):
                rel=pathlib.PurePosixPath(n)
                if rel.is_absolute() or '..' in rel.parts or '\\' in n or ':' in n: raise ValueError('Nesigurna nova putanja.')
                replacement=HERE/'review'/'files'/rel
                if not replacement.is_file() or replacement.is_symlink(): raise ValueError('Nedostaje nova datoteka: '+n)
                b=replacement.read_bytes()
                if sha(b)!=expected[n] or sha(b)!=review['files'][n]['after']: raise ValueError('Nova datoteka se razlikuje: '+n)
                out=tree/rel;out.parent.mkdir(parents=True,exist_ok=True)
                with out.open('xb') as f: f.write(b)
        # Do not replace an existing target. Creating the empty directory is exclusive;
        # the files are moved only into this newly owned directory.
        destination.mkdir(exist_ok=False)
        try:
            for item in tree.iterdir(): shutil.move(str(item),str(destination/item.name))
        except BaseException:
            shutil.rmtree(destination)
            raise
    print(f'Pripremljeno: {len(expected)} datoteka, {len(review["files"])} provjerenih zamjena. Samo testna kopija.')

def main():
    p=argparse.ArgumentParser(description=__doc__);p.add_argument('package',type=pathlib.Path);p.add_argument('destination',type=pathlib.Path);a=p.parse_args()
    try: prepare(a.package,a.destination)
    except (OSError,ValueError,zipfile.BadZipFile) as e: print('FAIL:',e);return 1
    return 0
if __name__=='__main__': raise SystemExit(main())
