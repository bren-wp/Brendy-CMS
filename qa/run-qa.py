#!/usr/bin/env python3
"""Repeatable local QA gate, not a production or security certification."""
import argparse, os, pathlib, subprocess, sys, tempfile

HERE = pathlib.Path(__file__).resolve().parent
MOD = 'wp-content/mu-plugins/brendy-cms'
MODES = ('create-page create-post create-denied create-empty publish-page publish-post '
         'permission revision confirmation protected complex busy pending external-lock badnonce legacy').split()

def run(cmd, env):
    print('+', ' '.join(map(str, cmd)), flush=True)
    subprocess.run(list(map(str, cmd)), env=env, check=True)

def main():
    p = argparse.ArgumentParser(description='Brendy:CMS — ponovljiva lokalna verifikacija čiste distribucije.')
    p.add_argument('root', type=pathlib.Path)
    p.add_argument('--browser', action='store_true', help='Pokreni dodatne Chromium testove (Playwright, Pillow, Chromium).')
    p.add_argument('--full-lint', action='store_true', help='Provjeri sintaksu svih PHP datoteka, uključujući jezgru.')
    p.add_argument('--captures', nargs='+', type=pathlib.Path, help='Spremljeni stvarni javni odgovori sa staging hostinga.')
    p.add_argument('--staging-url', help='Stvarna čista staging instalacija; javna HTTP provjera bez prijave.')
    a = p.parse_args(); root = a.root.resolve(strict=True)
    if not (root / MOD / 'workspace.php').is_file(): p.error('Nije valjana Brendy distribucija.')
    env = dict(os.environ, BRENDY_ROOT=str(root))
    try:
        for script in sorted(HERE.rglob('*.py')):
            compile(script.read_bytes(), str(script), 'exec')
        print('Python QA syntax verified',flush=True)
        run([sys.executable, HERE/'verify.py',root],env)
        with tempfile.TemporaryDirectory(prefix='brendy-qa-') as tmp:
            env['BRENDY_QA_OUTPUT'] = tmp
            for name in ['update','backup','backup_encryption','backup_direct','regression','brand','public_markup','modules','auth','install','native_login','admin_alias','admin_portability','consolidation','native_entry','native_install','native_reading','native_lifecycle','native_permalinks','native_extra_settings','native_management','extensions','shop','starter_compat','starter_templates','starter_render']:
                run(['php',HERE/'tests'/f'{name}.php'],env)
            run([sys.executable,HERE/'tests/http_gate.py'],env)
            run([sys.executable,HERE/'tests/mail_link_test.py'],env)
            run([sys.executable,HERE/'tests/mail_sender.py'],env)
            for mode in MODES: run(['php',HERE/'tests/create.php',mode],env)
            for script in ('workspace.js','inline.js'): run(['node','--check',root/MOD/script],env)
            if a.full_lint:
                files = sorted(root.rglob('*.php'))
                version = int(subprocess.check_output(['php','-r','echo PHP_VERSION_ID;'],env=env,text=True))
                batch_size = 100 if version >= 80300 else 1
                for start in range(0,len(files),batch_size):
                    batch=files[start:start+batch_size]
                    result = subprocess.run(['php','-l',*map(str,batch)],env=env,capture_output=True,text=True)
                    if result.returncode or result.stdout.count('No syntax errors detected in ') != len(batch):
                        print(result.stdout,result.stderr); return 1
                print(f'PHP lint: {len(files)}/{len(files)}',flush=True)
            if a.browser:
                for name in ['browser','media','native_login_browser','native_install_browser','native_extra_settings_browser','native_management_browser','backup_browser','extensions_browser','recovery_browser']: run([sys.executable,HERE/'tests'/f'{name}.py'],env)
            run([sys.executable,HERE/'brand-check.py',root/'wp-content/themes/brendy-starter/style.css',root/'wp-content/themes/brendy-starter/mark.svg',root/MOD/'workspace.css',root/MOD/'workspace.js',root/MOD/'inline.css',root/MOD/'inline.js',root/MOD/'login-native.css',pathlib.Path(tmp)/'starter-render.html',pathlib.Path(tmp)/'native-login.html',pathlib.Path(tmp)/'native-login-error.html',*[pathlib.Path(tmp)/f'native-{x}.html' for x in ('lost','reset','sent','done')],*[pathlib.Path(tmp)/f'native-install-{x}.html' for x in ('database','site')]],env)
            if a.captures: run([sys.executable,HERE/'brand-check.py',*a.captures],env)
            elif not a.staging_url: print('STAGING NIJE PROVJEREN: nema snimljenih javnih odgovora.')
            if a.staging_url: run([sys.executable,HERE/'http-check.py',a.staging_url],env)
        print('LOKALNI QA USPJEŠAN. Produkcijska instalacija, baza, autorizacija i potpuni audit nisu potvrđeni ovim alatom.')
        return 0
    except (subprocess.CalledProcessError, FileNotFoundError) as e:
        print(f'QA NIJE PROŠAO: {e}',file=sys.stderr); return 1
if __name__ == '__main__': sys.exit(main())
