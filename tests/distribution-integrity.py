#!/usr/bin/env python3
"""Provjera stvarnih galerijskih datoteka i JSON sintakse verzioniranog izvornog koda."""
import json
import re
import struct
import subprocess
import sys
import zlib
from pathlib import Path

root = Path(__file__).resolve().parent.parent
readme = (root / 'README.md').read_text(encoding='utf-8')
names = ('installer', 'login', 'dashboard', 'content', 'editor',
         'themes', 'extensions', 'website', 'website-mobile')
errors = []
if '<!-- PRODUCT_GALLERY -->' in readme:
    errors.append('README contains unpublished gallery placeholder')
tracked = set(subprocess.check_output(
    ['git', 'ls-files', '-z'], cwd=root).decode('utf-8').rstrip('\0').split('\0'))
for name in names:
    rel = 'branding/screenshots/' + name + '.png'
    path = root / rel
    if rel not in tracked or not path.is_file() or path.is_symlink():
        errors.append('Missing tracked screenshot: ' + rel)
        continue
    if not re.search(r'<img\b[^>]*\bsrc=["\']' + re.escape(rel) + r'["\']', readme):
        errors.append('README does not embed: ' + rel)
    data = path.read_bytes()
    if len(data) < 10000 or data[:8] != b'\x89PNG\r\n\x1a\n':
        errors.append('Invalid PNG: ' + rel)
        continue
    # Provjeri dimenzije i CRC svih PNG segmenata, uključujući završni IEND.
    offset = 8
    dimensions = (390, 844) if name == 'website-mobile' else (1440, 1000)
    try:
        if data[12:16] != b'IHDR' or struct.unpack('>II', data[16:24]) != dimensions:
            raise ValueError('unexpected image dimensions')
        seen_idat = False
        while offset < len(data):
            if offset + 12 > len(data):
                raise ValueError('truncated chunk')
            size = struct.unpack_from('>I', data, offset)[0]
            end = offset + 12 + size
            if end > len(data):
                raise ValueError('truncated chunk payload')
            kind = data[offset + 4:offset + 8]
            expected = struct.unpack_from('>I', data, end - 4)[0]
            if zlib.crc32(data[offset + 4:end - 4]) & 0xffffffff != expected:
                raise ValueError('invalid chunk CRC')
            seen_idat |= kind == b'IDAT'
            offset = end
            if kind == b'IEND':
                if size or offset != len(data) or not seen_idat:
                    raise ValueError('invalid PNG termination')
                break
        else:
            raise ValueError('missing IEND')
    except (ValueError, struct.error) as exc:
        errors.append(rel + ': ' + str(exc))
count = 0
for rel in sorted(tracked):
    if not rel.endswith('.json'):
        continue
    count += 1
    try:
        json.loads((root / rel).read_text(encoding='utf-8'))
    except (OSError, UnicodeError, ValueError) as exc:
        errors.append(rel + ': ' + str(exc))
if errors:
    print('\n'.join(errors), file=sys.stderr)
    sys.exit(1)
print(f'[PASS] {len(names)} tracked product screenshots, README links and PNG integrity')
print(f'[PASS] {count} tracked JSON files parsed')
