#!/usr/bin/env python3
"""Disposable Apache/mod_php routing fixture; no real CMS or database."""
import argparse, json, os, pathlib, pwd, shutil, socket, subprocess, tempfile, time, urllib.request, urllib.error

def main():
    p=argparse.ArgumentParser(description=__doc__);p.add_argument('root',type=pathlib.Path);a=p.parse_args()
    apache=shutil.which('apache2');mods=pathlib.Path('/usr/lib/apache2/modules');php=sorted(mods.glob('libphp*.so'))
    names=['mpm_prefork','authz_core','rewrite','mime','dir']
    if not apache or not php or any(not (mods/f'mod_{n}.so').exists() for n in names): print('BLOCKED: Apache/mod_php not available');return 2
    user=pwd.getpwuid(os.getuid()).pw_name if os.getuid() else 'www-data';group=pwd.getpwnam(user).pw_gid
    with tempfile.TemporaryDirectory(prefix='brendy-apache-') as tmp:
        t=pathlib.Path(tmp);t.chmod(0o755);doc=t/'site';doc.mkdir(mode=0o755)
        for site in [doc,doc/'sub']:
            site.mkdir(exist_ok=True,mode=0o755);shutil.copyfile(a.root/'.htaccess',site/'.htaccess')
            (site/'index.php').write_text('<?php header("Content-Type: application/json"); echo json_encode(["method"=>$_SERVER["REQUEST_METHOD"],"route"=>$_GET["rest_route"]??null,"q"=>$_GET["q"]??null,"body"=>file_get_contents("php://input")]);')
        with socket.socket() as sock:
            try:sock.bind(('127.0.0.1',0));port=sock.getsockname()[1]
            except OSError as e: print('BLOCKED: local socket:',e);return 2
        config='\n'.join([f'ServerRoot "{t}"',f'PidFile "{t}/httpd.pid"',f'Listen 127.0.0.1:{port}','ServerName localhost','TypesConfig /etc/mime.types',*[f'LoadModule {n}_module "{mods}/mod_{n}.so"' for n in names],f'LoadModule php_module "{php[-1]}"',f'User {user}',f'Group #{group}',f'ErrorLog "{t}/error.log"',f'DocumentRoot "{doc}"',f'<Directory "{doc}">','AllowOverride All','Require all granted','DirectoryIndex index.php','</Directory>','<FilesMatch "\\.php$">','SetHandler application/x-httpd-php','</FilesMatch>'])
        (t/'httpd.conf').write_text(config)
        process=subprocess.Popen([apache,'-f',str(t/'httpd.conf'),'-DFOREGROUND'],stdout=subprocess.PIPE,stderr=subprocess.PIPE,start_new_session=True)
        try:
            base=f'http://127.0.0.1:{port}/';opener=urllib.request.build_opener(urllib.request.ProxyHandler({}));
            for i in range(25):
                if process.poll() is not None: print('BLOCKED: Apache failed to start',process.stderr.read().decode(),(t/'error.log').read_text() if (t/'error.log').exists() else '');return 2
                try:
                    with opener.open(base,timeout=.5) as response: json.load(response)
                    break
                except (OSError,ValueError):time.sleep(.12)
            else: print('BLOCKED: HTTP unavailable');return 2
            n=0
            for prefix in ('','sub/'):
                for alias in ('api','wp-json'):
                    for path,route in [('', '/'),('/qa/v1/check','/qa/v1/check')]:
                        for method in ('GET','POST'):
                            body=b'{"probe":true}' if method=='POST' else None
                            request=urllib.request.Request(base+prefix+alias+path+'?q=keep',data=body,method=method,headers={'Content-Type':'application/json'})
                            with opener.open(request,timeout=2) as response:
                                result=json.load(response);assert response.status==200 and response.url==request.full_url and result=={'method':method,'route':route,'q':'keep','body':body.decode() if body else ''}, (request.full_url,result)
                            n+=1;print('PASS',prefix+alias+path,method)
            print('TOTAL',n);return 0
        finally:
            process.terminate()
            try:process.wait(timeout=5)
            except subprocess.TimeoutExpired:process.kill();process.wait()
if __name__=='__main__':raise SystemExit(main())
