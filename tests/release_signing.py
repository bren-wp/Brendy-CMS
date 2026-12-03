#!/usr/bin/env python3
"""Potpis i provjera release manifesta pomoću eksplicitno pouzdanog Ed25519 ključa.

Privatni ključ mora biti izvan repozitorija i distribucijskih paketa.
Nema automatskog stvaranja produkcijskog ključa. Self-test koristi samo
privremeni ključ; njegovi izlazi nikada nisu release artefakti.
"""
import argparse
import subprocess
import tempfile
from pathlib import Path

def run(*args,check=True):
    return subprocess.run(['openssl',*map(str,args)],check=check,capture_output=True)

def verify(manifest, signature, public_key):
    return run('pkeyutl','-verify','-pubin','-inkey',public_key,'-rawin',
               '-in',manifest,'-sigfile',signature,check=False).returncode==0

def sign(manifest, signature, private_key, public_key):
    if signature.exists() or signature.is_symlink():
        raise ValueError('Signature already exists')
    with tempfile.TemporaryDirectory(prefix='brendy-sign-') as tmp:
        staged=Path(tmp)/'manifest.sig'
        run('pkeyutl','-sign','-inkey',private_key,'-rawin','-in',manifest,'-out',staged)
        if not verify(manifest,staged,public_key):
            raise ValueError('Signature does not match trusted public key')
        with signature.open('xb') as f:
            f.write(staged.read_bytes())

def self_test(manifest):
    with tempfile.TemporaryDirectory(prefix='brendy-sign-test-') as tmp:
        d=Path(tmp)
        key=d/'test-private.pem'; pub=d/'test-public.pem'; sig=d/'test.sig'
        run('genpkey','-algorithm','ED25519','-out',key)
        run('pkey','-in',key,'-pubout','-out',pub)
        sign(manifest,sig,key,pub)
        assert verify(manifest,sig,pub)
        tampered=d/'tampered.json';tampered.write_bytes(manifest.read_bytes()+b' ')
        assert not verify(tampered,sig,pub)
        other=d/'other.pem';other_pub=d/'other-public.pem'
        run('genpkey','-algorithm','ED25519','-out',other)
        run('pkey','-in',other,'-pubout','-out',other_pub)
        assert not verify(manifest,sig,other_pub)
    print('[PASS] Ed25519 signature, modified manifest and wrong-key rejection; ephemeral test key only')

if __name__=='__main__':
    parser=argparse.ArgumentParser()
    parser.add_argument('mode',choices=('sign','verify','self-test'))
    parser.add_argument('--manifest',type=Path,required=True)
    parser.add_argument('--signature',type=Path)
    parser.add_argument('--public-key',type=Path)
    parser.add_argument('--private-key',type=Path)
    args=parser.parse_args()
    if args.mode=='self-test':
        self_test(args.manifest)
    elif not args.signature or not args.public_key:
        parser.error('A signature path and trusted public key are required')
    elif args.mode=='sign':
        if not args.private_key: parser.error('An approved private key is required')
        sign(args.manifest,args.signature,args.private_key,args.public_key)
    elif not verify(args.manifest,args.signature,args.public_key):
        raise SystemExit('Invalid signature')
