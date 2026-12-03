#!/usr/bin/env python3
"""Izrada i provjera kandidata za distribuciju iz jednog Git commita.

Nema objave, mrežnog pristupa, instalacijskih podataka ili release potpisa.
Izrada konačnog potpisa zahtijeva odobreni trajni ključ i licencijsku provjeru.
"""
import argparse
import hashlib
import json
import re
import subprocess
import tempfile
import zipfile
from pathlib import Path, PurePosixPath
from release_sbom import build_sbom
from release_signing import self_test

ROOT = Path(__file__).resolve().parent.parent

def git(*args):
    return subprocess.check_output(['git', *args], cwd=ROOT)

def sha(data):
    return hashlib.sha256(data).hexdigest()

def members():
    result = {}
    for entry in git('ls-tree', '-r', '-z', 'HEAD').split(b'\0'):
        if not entry:
            continue
        meta, raw = entry.split(b'\t', 1)
        mode, kind, oid = meta.decode('ascii').split()
        name = raw.decode('utf-8')
        path = PurePosixPath(name)
        if mode not in ('100644', '100755') or kind != 'blob' or path.is_absolute() or '..' in path.parts or '\\' in name:
            raise ValueError('Unsafe tracked path: ' + name)
        if name.startswith(('sadrzaj/', 'brendy-content/')) and name != 'sadrzaj/.keep':
            raise ValueError('Installation data in repository: ' + name)
        if any(part.lower() in ('.env', '.tinymce-cloud.json', '.git', '__pycache__') for part in path.parts):
            raise ValueError('Private or generated path: ' + name)
        if path.suffix.lower() in ('.pem', '.key', '.p12', '.pfx', '.sqlite', '.sql', '.zip'):
            raise ValueError('Unexpected sensitive/archive file: ' + name)
        result[name] = (mode, oid)
    return result

def write_zip(path, names, source):
    if not names:
        raise ValueError('Empty distribution')
    with zipfile.ZipFile(path, 'w', compression=zipfile.ZIP_DEFLATED, compresslevel=9) as z:
        for name in sorted(names):
            mode, oid = source[name]
            blob = git('cat-file', 'blob', oid)
            info = zipfile.ZipInfo(name, date_time=(1980,1,1,0,0,0))
            info.compress_type = zipfile.ZIP_DEFLATED
            info.create_system = 3
            info.external_attr = (int(mode,8) & 0xFFFF) << 16
            z.writestr(info, blob, compresslevel=9)
    with zipfile.ZipFile(path) as z:
        if z.testzip() is not None or z.namelist() != sorted(names):
            raise ValueError('Corrupt or incomplete archive: '+path.name)
        for name in z.namelist():
            if sha(z.read(name)) != sha(git('cat-file','blob',source[name][1])):
                raise ValueError('Archive differs from tracked source: '+name)

def build(out):
    source = members()
    metadata = git('show','HEAD:jezgra/release.php').decode()
    version = re.search(r"define\('BRENDY_VERSION',\s*'([0-9]+\.[0-9]+\.[0-9]+)'\)",metadata)
    if not version:
        raise ValueError('Invalid release metadata')
    version=version.group(1)
    commit=git('rev-parse','HEAD').decode().strip()
    docs={n for n in source if n.startswith(('docs/','LICENSES/')) or '/' not in n and (n.endswith('.md') or n in ('LICENSE','DEPENDENCIES.json'))}
    notices={n for n in docs if n.startswith('LICENSES/') or n in ('LICENSE','EULA.md','THIRD-PARTY-NOTICES.md','DEPENDENCIES.json')}
    runtime={n for n in source if n.startswith(('jezgra/','jezici/','teme/','dodaci/')) or n in ('index.php','install.php','.htaccess')}
    branding={n for n in source if n.startswith('branding/')}
    full=runtime|docs|branding|{'sadrzaj/.keep'}
    core={n for n in runtime if not n.startswith(('teme/','dodaci/'))}|notices
    update=runtime|notices|{'NADOGRADNJA.md'}
    groups={
        'full':full,'core':core,'update':update,
        'themes':{n for n in runtime if n.startswith('teme/')}|notices,
        'plugins':{n for n in runtime if n.startswith('dodaci/')}|notices,
        'documentation':docs|branding,
        # Source includes product source and branding, not CI tools or test fixtures.
        'source':full|{n for n in source if n.startswith('branding/')}
    }
    out.mkdir(parents=True,exist_ok=False)
    files={}
    for kind,names in groups.items():
        name=f'Brendy-CMS-v{version}-{kind}.zip'
        write_zip(out/name,names,source)
        files[name]={'sha256':sha((out/name).read_bytes()),'bytes':(out/name).stat().st_size,'entries':len(names)}
    if 'sadrzaj/.keep' in update or any(n.startswith(('tests/','.github/')) for names in groups.values() for n in names):
        raise ValueError('Unsafe distribution content')
    sbom=build_sbom(json.loads(git('show','HEAD:DEPENDENCIES.json')),source,lambda oid:git('cat-file','blob',oid),version,commit)
    sbom_path=out/'SBOM.cdx.json'
    sbom_path.write_text(json.dumps(sbom,indent=2,sort_keys=True)+'\n')
    manifest={'schema':1,'version':version,'commit':commit,'state':'UNSIGNED_CANDIDATE',
        'licenseApproval':False,'archives':files,'sbom':{'name':sbom_path.name,'sha256':sha(sbom_path.read_bytes()),'scope':'incomplete'}}
    (out/'release-manifest.json').write_text(json.dumps(manifest,indent=2,sort_keys=True)+'\n')
    names=sorted([*files,'release-manifest.json',sbom_path.name])
    (out/'SHA256SUMS.txt').write_text(''.join(f'{sha((out/n).read_bytes())}  {n}\n' for n in names))
    for line in (out/'SHA256SUMS.txt').read_text().splitlines():
        digest,name=line.split('  ',1)
        if sha((out/name).read_bytes())!=digest:
            raise ValueError('Checksum mismatch')
    print(f'[PASS] {len(files)} verified ZIP archives, manifest and checksums from {commit}; unsigned candidate only')
    self_test(out/'release-manifest.json')
    print('[BLOCKED] Distribution license approval, permanent release signature, complete SBOM coverage and upgrade acceptance are still required.')

if __name__=='__main__':
    parser=argparse.ArgumentParser()
    parser.add_argument('--output',type=Path)
    args=parser.parse_args()
    if args.output:
        build(args.output)
    else:
        with tempfile.TemporaryDirectory(prefix='brendy-package-check-') as tmp:
            build(Path(tmp)/'candidate')
