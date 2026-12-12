#!/usr/bin/env python3
"""Verify the original Sibeling release and non-destructive inactive native installation."""
import argparse
import hashlib
import json
import os
from pathlib import Path
import subprocess
from urllib.parse import parse_qs, urlsplit

from plugin_provenance import inventory, verify_pinned

VERSION = "1.0.68"
ENTRYPOINT = "sibeling/style.css"
RELEASE = "v1.0.68-dev.8e5e8cacd734"
SHA256 = "956062ae437862ae4433266e8eb43c82d84d0c3a7583bb0f6fcd0a7b3b5c19b3"


def verified_theme(path):
    path = Path(path)
    verify_pinned(path, ENTRYPOINT, VERSION, SHA256)
    files = inventory(path, ENTRYPOINT, VERSION)
    if "sibeling/functions.php" not in files or "sibeling/inc/instant-site.php" not in files:
        raise ValueError("Original Sibeling runtime incomplete")
    return files


def accept_sibeling(page, workspace, go, require, base):
    if os.environ.get("BRENDY_QA_DISPOSABLE") != "1" or urlsplit(base).hostname != "127.0.0.1":
        raise ValueError("Disposable staging required")
    archive = Path(os.environ["BRENDY_QA_SIBELING_ZIP"])
    expected = verified_theme(archive)

    def php(source):
        result = subprocess.run(json.loads(os.environ["BRENDY_QA_SIBELING_PHP"]),
                                input=source.encode(), check=True, capture_output=True, timeout=90)
        return json.loads(result.stdout)

    def snapshot():
        return php("""<?php
require '/var/www/html/wp-load.php';
global $wpdb;
$tables=['posts'=>$wpdb->posts,'postmeta'=>$wpdb->postmeta,'terms'=>$wpdb->terms,
 'termmeta'=>$wpdb->termmeta,'term_taxonomy'=>$wpdb->term_taxonomy,
 'term_relationships'=>$wpdb->term_relationships,'users'=>$wpdb->users,
 'usermeta'=>$wpdb->usermeta,'comments'=>$wpdb->comments,'commentmeta'=>$wpdb->commentmeta];
$hashes=[];
foreach($tables as $key=>$table){
 $rows=$wpdb->get_results("SELECT * FROM `".$table."`",ARRAY_N);
 if($wpdb->last_error || !is_array($rows)) throw new RuntimeException('Cannot snapshot content');
 // Ignore session/authentication metadata updated by unrelated administrative requests.
 if($key==='usermeta'){
  $rows=array_values(array_filter($rows,static fn($row)=>!in_array($row[2],['session_tokens','last_activity','wp_user-settings','wp_user-settings-time'],true)));
 }
 $encoded=array_map('serialize',$rows);sort($encoded,SORT_STRING);
 $hashes[$key]=hash('sha256',serialize($encoded));
}
$options=[];
foreach(['template','stylesheet','show_on_front','page_on_front','page_for_posts','permalink_structure','blogname','blogdescription','home','siteurl','active_plugins'] as $name){
 $options[$name]=get_option($name);
}
$import_options=$wpdb->get_results("SELECT option_name,option_value FROM `".$wpdb->options."` WHERE option_name LIKE 'sibeling%' ORDER BY option_name",ARRAY_N);
if($wpdb->last_error || !is_array($import_options)) throw new RuntimeException('Cannot snapshot theme options');
echo wp_json_encode(['content'=>$hashes,'options'=>$options,'import_options'=>hash('sha256',serialize($import_options)),
 'scheduled'=>wp_next_scheduled('sibeling_auto_setup_event')!==false]);
""")

    def installed():
        return php("""<?php
require '/var/www/html/wp-load.php';
$theme=wp_get_theme('sibeling');$root=get_theme_root('sibeling').'/sibeling';$files=[];
if(is_dir($root)){
 $iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS));
 foreach($iterator as $file){
  if($file->isLink() || !$file->isFile()) throw new RuntimeException('Unexpected installed theme entry');
  $name='sibeling/'.substr($file->getPathname(),strlen($root)+1);
  $files[$name]=hash_file('sha256',$file->getPathname());
 }
}
ksort($files,SORT_STRING);
echo wp_json_encode(['exists'=>$theme->exists(),'version'=>$theme->get('Version'),
 'name'=>$theme->get('Name'),'active'=>get_stylesheet()==='sibeling',
 'files'=>$files,'loaded'=>function_exists('sibeling_auto_begin')]);
""")

    workspace("themes")
    before = snapshot()
    require(before["options"]["stylesheet"] == "brendy-starter", "Brendy:Starter active before original Sibeling installation")
    require(not before["scheduled"], "no Sibeling import job before installation")
    require(not installed()["exists"], "original Sibeling absent initially")
    upload = page.locator('form:has(input[name=operation][value=upload])')
    upload.locator('input[type=file]').set_input_files(str(archive))
    upload.locator('button[type=submit]').click(timeout=90000)
    page.wait_for_load_state("domcontentloaded",timeout=90000)
    require(parse_qs(urlsplit(page.url).query).get("package_status")==["installed"], "native original Sibeling ZIP installation")
    state = installed()
    require(state["exists"] and state["version"]==VERSION and state["name"]=="Sibeling", "original Sibeling identity and version preserved")
    require(not state["active"] and not state["loaded"], "Sibeling inactive; no theme PHP executed")
    require(state["files"]==expected, "all installed Sibeling files match the original verified ZIP")
    require(snapshot()==before, "inactive Sibeling install preserves database content, front page, routing, plugins and import state")
    workspace("themes")
    require(page.locator('form:has(input[name=package_id][value="sibeling"]) input[name=operation]').input_value()=="activate", "native theme management recognizes inactive Sibeling")
    # Attempt to install the same archive again. The native uploader must not overwrite it.
    upload = page.locator('form:has(input[name=operation][value=upload])')
    upload.locator('input[type=file]').set_input_files(str(archive))
    upload.locator('button[type=submit]').click(timeout=90000)
    page.wait_for_load_state("domcontentloaded",timeout=90000)
    require(parse_qs(urlsplit(page.url).query).get("package_status")==["failed"], "duplicate Sibeling install rejected without overwrite")
    require(installed()==state and snapshot()==before, "duplicate install preserves theme bytes and database content")
    go("")
    require(snapshot()==before, "public request does not trigger inactive Sibeling import")
    workspace("themes")


if __name__ == "__main__":
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument("archive",type=Path)
    args=parser.parse_args()
    print(f"Verified original Sibeling {VERSION} ({RELEASE}): {len(verified_theme(args.archive))} files")
