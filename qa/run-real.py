#!/usr/bin/env python3
"""Build and test a fresh, disposable local Apache/PHP/MariaDB environment; never target a real site."""
import argparse, json, os, pathlib, re, secrets, shutil, socket, subprocess, sys, tempfile, time, urllib.request, urllib.error, zipfile
HERE=pathlib.Path(__file__).resolve().parent
from prepare_review import prepare
from candidate_install import extract_candidate
from staging.commerce_fixture import prepare_commerce
from commerce_distribution import commerce_files
from source_layout import repository_root, verified_snapshot

def main():
    p=argparse.ArgumentParser(description='Disposable local Brendy:CMS installation with a real database (Docker Compose).')
    p.add_argument('package',type=pathlib.Path,nargs='?',help='Izvorni RC3 ZIP za reprodukciju.')
    p.add_argument('--candidate',type=pathlib.Path,help='Generated installation candidate ZIP with SHA-256 sidecar.')
    p.add_argument('--source',type=pathlib.Path,help='Čista konsolidirana distribucija, provjerena manifestom.')
    p.add_argument('--commerce-zip',type=pathlib.Path,help='Verified official commerce ZIP; bundled for --candidate, test-only for legacy source modes.')
    p.add_argument('--commerce-sha256',help='Expected SHA-256 from official release metadata.')
    p.add_argument('--original-plugins',type=pathlib.Path,help='Verified test-only original plugin report.')
    p.add_argument('--sibeling-zip',type=pathlib.Path,help='Pinned original Sibeling theme ZIP for inactive installation acceptance only.')
    p.add_argument('--screenshots',type=pathlib.Path,help='New directory for actual disposable browser screenshots; not reference acceptance.')
    a=p.parse_args()
    if bool(a.commerce_zip)!=bool(a.commerce_sha256): p.error('Commerce ZIP and SHA-256 must be supplied together.')
    if sum(value is not None for value in (a.package, a.source, a.candidate)) != 1: p.error('Odaberite točno jedan izvor: RC3 ZIP, --source ili --candidate.')
    if not shutil.which('docker'):
        print('BLOCKED: Docker nije dostupan. Stvarna baza nije verificirana.');return 2
    if subprocess.run(['docker','compose','version'],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL).returncode:
        print('BLOCKED: Docker Compose nije dostupan.');return 2
    # prepare() validates the exact original RC3 archive SHA-256 and every final file.
    with socket.socket() as sock:
        sock.bind(('127.0.0.1',0));port=sock.getsockname()[1]
    project='brendyqa'+secrets.token_hex(7);env=dict(os.environ,BRENDY_QA_PORT=str(port),BRENDY_QA_DB_PASSWORD='  '+secrets.token_hex(24)+'  ',BRENDY_QA_ROOT_PASSWORD=secrets.token_hex(24),BRENDY_QA_URL=f'http://127.0.0.1:{port}/',BRENDY_QA_DISPOSABLE='1')
    env.pop('BRENDY_QA_SCREENSHOTS',None)
    if a.screenshots is not None:
        output=a.screenshots.absolute()
        if output.exists() or output.is_symlink(): p.error('Screenshot destination must be a new directory.')
        output.mkdir(mode=0o700)
        env['BRENDY_QA_SCREENSHOTS']=str(output.resolve(strict=True))
    with tempfile.TemporaryDirectory(prefix='brendy-real-') as tmp:
        root=pathlib.Path(tmp);site=root/'site'
        for f in ('Dockerfile','compose.yaml','start.sh','mail-capture.php'):shutil.copy2(HERE/'staging'/f,root/f)
        if a.source is not None:
            if repository_root(a.source):
                reference=root/'source-reference'
                manifest=json.loads((HERE/'manifest.json').read_text(encoding='utf-8'))
                verified_snapshot(a.source,reference,manifest)
                shutil.copytree(reference,site)
            else:
                subprocess.run([sys.executable,str(HERE/'verify.py'),str(a.source)],check=True)
                shutil.copytree(a.source.resolve(strict=True),site,symlinks=True)
                subprocess.run([sys.executable,str(HERE/'verify.py'),str(site)],check=True)
        elif a.candidate is not None:
            reference=root/'candidate-reference'
            manifest=json.loads((HERE/'manifest.json').read_text(encoding='utf-8'))
            bundled=commerce_files(a.commerce_zip,a.commerce_sha256,root/'commerce') if a.commerce_zip else None
            extract_candidate(a.candidate,reference,manifest,bundled)
            shutil.copytree(reference,site)
        else:
            prepare(a.package,site)
        cmd=['docker','compose','-p',project,'-f',str(root/'compose.yaml')]
        if a.commerce_zip:
            if a.candidate is not None:
                env['BRENDY_QA_COMMERCE_BUNDLED']='1'
                env.pop('BRENDY_QA_COMMERCE_COPY',None)
            else:
                plugin=prepare_commerce(a.commerce_zip,a.commerce_sha256,root/'commerce')
                env['BRENDY_QA_COMMERCE_COPY']=json.dumps(cmd+['cp',str(plugin),'web:/var/www/html/wp-content/plugins/woocommerce'])
            env['BRENDY_QA_COMMERCE_PHP']=json.dumps(cmd+['exec','-T','-u','www-data','web','php'])
        if a.original_plugins:
            env['BRENDY_QA_ORIGINAL_PLUGINS']=str(a.original_plugins.resolve(strict=True))
            env['BRENDY_QA_PLUGIN_PHP']=json.dumps(cmd+['exec','-T','-u','www-data','web','php'])
        if a.sibeling_zip:
            env['BRENDY_QA_SIBELING_ZIP']=str(a.sibeling_zip.resolve(strict=True))
            env['BRENDY_QA_SIBELING_PHP']=json.dumps(cmd+['exec','-T','-u','www-data','web','php'])
        try:
            subprocess.run(cmd+['up','--build','-d'],cwd=root,env=env,check=True,timeout=900)
            for _ in range(60):
                try:
                    urllib.request.urlopen(env['BRENDY_QA_URL']+'admin/setup-config.php?step=1',timeout=2).close();break
                except (OSError,urllib.error.URLError):time.sleep(2)
            else:print('BLOCKED: Apache/PHP staging nije spreman.');return 2
            env['BRENDY_QA_MAIL_COMMAND']=json.dumps(cmd+['exec','-T','web','cat','/var/lib/brendy-qa-mail/latest.eml'])
            functional=subprocess.run([sys.executable,str(HERE/'staging'/'acceptance.py')],env=env,timeout=900).returncode
            backup=1
            if functional==0:
                # Dedicated test container only; no commands target the user's hosting.
                cli=cmd+['exec','-T','-u','www-data','web']
                # Verify private mode and exact credential preservation without printing secrets.
                subprocess.run(cli+['php','-r','require "/var/www/html/wp-config.php"; if ((fileperms("/var/www/html/wp-config.php") & 0777) !== 0600 || !hash_equals(DB_PASSWORD,$argv[1])) exit(1); echo "PASS private configuration and exact database password\\n";',env['BRENDY_QA_DB_PASSWORD']],cwd=root,env=env,check=True,timeout=30)
                subprocess.run(cli+['sh','-c','mkdir -p /var/www/html/wp-content/uploads && printf "Brendy QA binary\\000\\377" > /var/www/html/wp-content/uploads/brendy-qa-backup.bin'],cwd=root,env=env,check=True,timeout=30)
                base=cli+['php','/var/www/html/brendy-update.php']; args=['/var/lib/brendy-qa-backups','/var/www/html']
                result=subprocess.run(base+['backup-create']+args+['--maintenance'],cwd=root,env=env,check=True,capture_output=True,text=True,timeout=120)
                ids=re.findall(r'snapshot-[0-9]{8}T[0-9]{6}Z-[a-f0-9]{16}',result.stdout)
                if len(ids)!=1: raise RuntimeError('Snapshot ID nije potvrđen.')
                sid=ids[0]; result=subprocess.run(base+['backup-verify']+args+[sid],cwd=root,env=env,check=True,capture_output=True,text=True,timeout=120)
                if 'zapis baze: da' not in result.stdout: raise RuntimeError('DB snapshot nije potvrđen.')
                result=subprocess.run(base+['backup-stage-media']+args+[sid],cwd=root,env=env,check=True,capture_output=True,text=True,timeout=120)
                stage=re.findall(r'restore-'+re.escape(sid)+r'-[a-f0-9]{16}',result.stdout)
                if len(stage)!=1: raise RuntimeError('Media stage nije potvrđen.')
                subprocess.run(cli+['cmp','/var/www/html/wp-content/uploads/brendy-qa-backup.bin',args[0]+'/'+stage[0]+'/brendy-qa-backup.bin'],cwd=root,env=env,check=True,timeout=30)
                key='/var/lib/brendy-qa-mail/backup-test.key'
                subprocess.run(cli+['php','-r','umask(0077); $f=fopen($argv[1], "xb"); if (!$f || fwrite($f, random_bytes(32)) !== 32) exit(1); fclose($f);',key],cwd=root,env=env,check=True,timeout=30)
                for command in ('backup-seal','backup-verify-sealed','backup-unseal'):
                    result=subprocess.run(base+[command]+args+[sid,key],cwd=root,env=env,check=True,capture_output=True,text=True,timeout=180)
                stage=re.findall(r'unsealed-'+re.escape(sid)+r'-[a-f0-9]{16}',result.stdout)
                if len(stage)!=1: raise RuntimeError('Encrypted stage nije potvrđen.')
                subprocess.run(cli+['cmp','/var/www/html/wp-content/uploads/brendy-qa-backup.bin',args[0]+'/'+stage[0]+'/media/brendy-qa-backup.bin'],cwd=root,env=env,check=True,timeout=30)
                subprocess.run(cli+['cmp',args[0]+'/'+sid+'/database.jsonl',args[0]+'/'+stage[0]+'/database.jsonl'],cwd=root,env=env,check=True,timeout=30)
                new_key='/var/lib/brendy-qa-mail/backup-direct.key'
                subprocess.run(base+['backup-key-create']+args+[new_key],cwd=root,env=env,check=True,timeout=30)
                result=subprocess.run(base+['backup-create-sealed']+args+['--maintenance',new_key],cwd=root,env=env,check=True,capture_output=True,text=True,timeout=180)
                ids=re.findall(r'snapshot-[0-9]{8}T[0-9]{6}Z-[a-f0-9]{16}',result.stdout)
                if len(ids)!=1: raise RuntimeError('Direct snapshot ID nije potvrđen.')
                direct=ids[0]
                subprocess.run(cli+['test','!','-e',args[0]+'/'+direct],cwd=root,env=env,check=True,timeout=30)
                subprocess.run(base+['backup-verify-sealed']+args+[direct,new_key],cwd=root,env=env,check=True,timeout=180)
                result=subprocess.run(base+['backup-unseal']+args+[direct,new_key],cwd=root,env=env,check=True,capture_output=True,text=True,timeout=180)
                stage=re.findall(r'unsealed-'+re.escape(direct)+r'-[a-f0-9]{16}',result.stdout)
                if len(stage)!=1: raise RuntimeError('Direct encrypted stage nije potvrđen.')
                subprocess.run(cli+['cmp','/var/www/html/wp-content/uploads/brendy-qa-backup.bin',args[0]+'/'+stage[0]+'/media/brendy-qa-backup.bin'],cwd=root,env=env,check=True,timeout=30)
                subprocess.run(cli+['test','-s',args[0]+'/'+stage[0]+'/database.jsonl'],cwd=root,env=env,check=True,timeout=30)
                # Provision a separate empty schema, accessible only inside the disposable Compose project.
                subprocess.run(cmd+['exec','-T','db','sh','-c','MYSQL_PWD="$MARIADB_ROOT_PASSWORD" mariadb -uroot'],input="CREATE DATABASE brendy_restore_qa; GRANT ALL PRIVILEGES ON brendy_restore_qa.* TO 'brendy_qa'@'%'; CREATE DATABASE brendy_restore_cli_qa; GRANT ALL PRIVILEGES ON brendy_restore_cli_qa.* TO 'brendy_qa'@'%';\n",text=True,cwd=root,env=env,check=True,timeout=30)
                restore_script=(HERE/'staging'/'database_restore.php').read_text(encoding='utf-8')
                result=subprocess.run(cli+['env','BRENDY_QA_RESTORE=1','php'],input=restore_script,text=True,cwd=root,env=env,check=True,capture_output=True,timeout=120)
                print(result.stdout,flush=True)
                ids=re.findall(r'^CLI_SNAPSHOT=(snapshot-[0-9]{8}T[0-9]{6}Z-[a-f0-9]{16})$',result.stdout,re.M)
                if len(ids)!=1: raise RuntimeError('CLI restore fixture not confirmed.')
                restore=base+['backup-restore-db']+args+[ids[0],'brendy_restore_cli_qa','qa_restore_']
                for invalid in (restore,base+['backup-restore-db']+args+[ids[0],'brendy_qa','qa_restore_','--maintenance']):
                    if subprocess.run(invalid,cwd=root,env=env,capture_output=True,timeout=30).returncode==0: raise RuntimeError('Unsafe CLI restore accepted.')
                result=subprocess.run(restore+['--maintenance'],cwd=root,env=env,check=True,capture_output=True,text=True,timeout=120)
                if '1 tablica; 2 redaka.' not in result.stdout: raise RuntimeError('CLI restore counts not confirmed.')
                if subprocess.run(restore+['--maintenance'],cwd=root,env=env,capture_output=True,timeout=30).returncode==0: raise RuntimeError('Nonempty CLI destination accepted.')
                sql="SELECT id,IFNULL(HEX(payload),'NULL'),HEX(label) FROM brendy_restore_cli_qa.qa_restore_data ORDER BY id;"
                result=subprocess.run(cmd+['exec','-T','db','sh','-c','MYSQL_PWD="$MARIADB_ROOT_PASSWORD" mariadb -uroot --batch --skip-column-names'],input=sql,text=True,cwd=root,env=env,check=True,capture_output=True,timeout=30)
                if result.stdout.splitlines()!=['1\t00FF0A\tC48DC487','2\tNULL\t']: raise RuntimeError('CLI restored values differ.')
                print('PASS native database restore CLI, active database guard, maintenance guard, repeat import refusal and exact row values',flush=True)
                print('REAL BACKUP: export, encrypted round trip, private media stage and transactional import into an empty separate MariaDB schema passed.',flush=True);backup=0
            branding=subprocess.run([sys.executable,str(HERE/'http-check.py'),env['BRENDY_QA_URL'],'--source',str(reference if a.candidate or (a.source and repository_root(a.source)) else a.source.resolve() if a.source else site)],env=env,timeout=300).returncode
            return int(bool(functional or branding or backup))
        except (subprocess.CalledProcessError,subprocess.TimeoutExpired,RuntimeError):print('FAIL: Docker build, staging ili scenarij nije završio.');return 1
        finally:
            subprocess.run(cmd+['down','--volumes','--remove-orphans'],cwd=root,env=env,timeout=120)
if __name__=='__main__':sys.exit(main())
