#!/usr/bin/env python3
"""Import only the verified baseline CMS and QA files without replacing existing files."""
import argparse
import hashlib
import json
from pathlib import Path, PurePosixPath
import shutil
import stat
import tempfile
import zipfile

EXPECTED = '64709e1146e62ebf154c7114c328831e7d45617ec80c757323096c5ed2c9543f'


def digest(path):
    with path.open('rb') as stream:
        return hashlib.file_digest(stream, 'sha256').hexdigest()


def import_baseline(archive, root, apply):
    if digest(archive) != EXPECTED:
        raise ValueError('SHA-256 migracijskog paketa ne odgovara provjerenom izvorniku.')
    if (root / 'wp-includes/version.php').exists():
        raise ValueError('Povijesni uvoz nije dopušten u migrirani korijen repozitorija.')
    if not (root / '.git').exists():
        raise ValueError('Odredište mora biti lokalna radna kopija Git repozitorija.')
    with tempfile.TemporaryDirectory(prefix='brendy-import-') as tmp:
        staging = Path(tmp)
        seen = set()
        with zipfile.ZipFile(archive) as source:
            if source.testzip() is not None:
                raise ValueError('ZIP integritet nije potvrđen.')
            for entry in source.infolist():
                path = PurePosixPath(entry.filename)
                if path.is_absolute() or '..' in path.parts or '\\' in entry.filename or not path.parts:
                    raise ValueError('Nedopuštena putanja: ' + entry.filename)
                if path.parts[0] not in ('cms', 'qa') or entry.is_dir():
                    continue
                if path in seen or stat.S_ISLNK(entry.external_attr >> 16):
                    raise ValueError('Duplicirana putanja ili simbolička poveznica: ' + entry.filename)
                seen.add(path)
                target = staging.joinpath(*path.parts)
                target.parent.mkdir(parents=True, exist_ok=True)
                with source.open(entry) as inp, target.open('xb') as out:
                    shutil.copyfileobj(inp, out)
        manifest = json.loads((staging / 'qa/manifest.json').read_text(encoding='utf-8'))['files']
        actual = {p.relative_to(staging / 'cms').as_posix(): digest(p) for p in (staging / 'cms').rglob('*') if p.is_file()}
        if len(manifest) != 3699 or actual != manifest:
            raise ValueError('Izvorni CMS ne odgovara manifestu od 3699 datoteka.')
        missing = []
        for path in sorted(seen):
            target = root.joinpath(*path.parts)
            if any(p.is_symlink() for p in (target, *target.parents)):
                raise ValueError('Simbolička poveznica na odredištu: ' + str(path))
            if target.exists():
                if not target.is_file() or digest(target) != digest(staging.joinpath(*path.parts)):
                    raise ValueError('Sukob; postojeća datoteka neće biti prepisana: ' + str(path))
            else:
                missing.append(path)
        # Reject extra CMS files, including untracked runtime files, before copying.
        if (root / 'cms').exists():
            for p in (root / 'cms').rglob('*'):
                if (p.is_file() or p.is_symlink()) and PurePosixPath(p.relative_to(root).as_posix()) not in seen:
                    raise ValueError('Dodatna CMS datoteka: ' + str(p.relative_to(root)))
        print(f'Provjereno {len(actual)} CMS datoteka; {len(seen)-len(missing)} već postoji; {len(missing)} nedostaje (CMS + QA).')
        if apply:
            for path in missing:
                target = root.joinpath(*path.parts)
                target.parent.mkdir(parents=True, exist_ok=True)
                with staging.joinpath(*path.parts).open('rb') as inp, target.open('xb') as out:
                    shutil.copyfileobj(inp, out)
            print('Uvoz završen; prije commita pokrenite python qa/verify.py cms.')
        else:
            print('Probna provjera; ništa nije izmijenjeno. Za uvoz dodajte --apply.')


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('archive', type=Path)
    parser.add_argument('--root', type=Path, default=Path.cwd())
    parser.add_argument('--apply', action='store_true')
    args = parser.parse_args()
    try:
        import_baseline(args.archive.resolve(strict=True), args.root.resolve(strict=True), args.apply)
    except (OSError, ValueError, zipfile.BadZipFile, KeyError) as err:
        parser.exit(1, f'Uvoz nije prošao: {err}\n')


if __name__ == '__main__':
    main()
