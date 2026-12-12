"""Real native plugin installation acceptance for independently checked archives."""
import hashlib
import json
import os
from pathlib import Path
import subprocess
from urllib.parse import parse_qs, urlsplit

from plugin_provenance import PACKAGES


def accept_original_plugins(page, workspace, go, require, base):
    if os.environ.get("BRENDY_QA_DISPOSABLE") != "1" or urlsplit(base).hostname != "127.0.0.1":
        raise ValueError("Disposable staging required")
    report = json.loads(Path(os.environ["BRENDY_QA_ORIGINAL_PLUGINS"]).read_text(encoding="utf-8"))
    expected = {(entrypoint, version, activate) for _, entrypoint, version, activate in PACKAGES}
    if len(report) != len(expected) or {(r["entrypoint"],r["version"],r["activate"]) for r in report} != expected:
        raise ValueError("Unexpected plugin acceptance manifest")

    def php(source):
        result = subprocess.run(json.loads(os.environ["BRENDY_QA_PLUGIN_PHP"]),
                                input=source.encode(), check=True, capture_output=True, timeout=90)
        return json.loads(result.stdout)

    def state(key):
        return php("""<?php
require '/var/www/html/wp-load.php';
require_once ABSPATH.'wp-admin/includes/plugin.php';
$key=""" + json.dumps(key) + """;
$plugins=get_plugins();
echo wp_json_encode(['version'=>$plugins[$key]['Version']??null,'active'=>is_plugin_active($key)]);
""")

    for item in report:
        key, version = item["entrypoint"], item["version"]
        package = Path(item["path"])
        with package.open("rb") as stream:
            require(hashlib.file_digest(stream,"sha256").hexdigest()==item["sha256"],"verified upload bytes "+key)
        require(state(key)=={"version":None,"active":False},"original plugin absent initially "+key)
        workspace("plugins")
        upload = page.locator('form:has(input[name=operation][value=upload])')
        upload.locator('input[type=file]').set_input_files(str(package))
        upload.locator('button[type=submit]').click(timeout=90000)
        page.wait_for_load_state("domcontentloaded",timeout=90000)
        require(parse_qs(urlsplit(page.url).query).get("package_status")==["installed"],"original native ZIP installation "+key)
        require(state(key)=={"version":version,"active":False},"original plugin version and inactive state "+key)
        if not item["activate"]:
            continue  # Cache/server side effects require their own dedicated acceptance environment.
        for operation, status, active in (("activate","activated",True),("deactivate","deactivated",False)):
            workspace("plugins")
            form = page.locator(f'form:has(input[name=package_id][value="{key}"])')
            require(form.locator('input[name=operation]').input_value()==operation,"native plugin action "+operation+" "+key)
            form.locator('button[type=submit]').click(timeout=90000)
            page.wait_for_load_state("domcontentloaded",timeout=90000)
            require(parse_qs(urlsplit(page.url).query).get("package_status")==[status],"original plugin "+status+" "+key)
            require(state(key)=={"version":version,"active":active},"persisted plugin state "+status+" "+key)
            if active and key=="classic-editor/classic-editor.php":
                go("admin/post-new.php?post_type=post&brendy_advanced=1")
                page.locator("#wp-content-wrap").wait_for(timeout=30000)
                require(page.locator("#content-tmce").count()==1,"original Classic Editor renders native visual editor")
            if active and key=="contact-form-7/wp-contact-form-7.php":
                require(php("""<?php
require '/var/www/html/wp-load.php';
echo wp_json_encode(['engine'=>class_exists('WPCF7_ContactForm'),'shortcode'=>shortcode_exists('contact-form-7')]);
""")=={"engine":True,"shortcode":True},"original Contact Form 7 engine and shortcode loaded")
        require(state(key)=={"version":version,"active":False},"original plugin retained without uninstall "+key)
