"""CycloneDX 1.6 inventar isporučenih, deklariranih komponenti.

Hash datoteke nije hash izvornog upstream paketa. Opseg je namjerno
označen nepotpunim: host PHP, opcionalni Cloud i potpuni transitive graph
nisu dio ovog lokalnog inventara.
"""
import fnmatch
import hashlib
import json
from urllib.parse import quote

PACKAGES={
    'tinymce':('npm','tinymce'),'dompurify':('npm','dompurify'),
    'prismjs':('npm','prismjs'),'prism-themes':('npm','prism-themes'),
    'jquery':('npm','jquery'),'bootstrap':('npm','bootstrap'),
    'popper.js':('npm','@popperjs/core'),'select2':('npm','select2'),
    'bootstrap-icons':('npm','bootstrap-icons'),'parsedown':('composer','erusev/parsedown'),
    'jquery-ui':('npm','jquery-ui')
}

def build_sbom(inventory, source, read_blob, version, commit):
    components=[]
    files={}
    relations=[]
    seen=set()
    for entry in inventory['components']:
        name=entry['name']
        if name in seen:
            raise ValueError('Duplicate dependency: '+name)
        seen.add(name)
        ref='component:'+name
        matches=sorted(n for n in source if any(fnmatch.fnmatchcase(n,p) for p in entry['paths']))
        if not matches:
            raise ValueError('No tracked files for '+name)
        component={'type':'library','bom-ref':ref,'name':name,
                   'version':entry['installed'],
                   'properties':[{'name':'brendy:inventory:status','value':entry['status']}]}
        if name in PACKAGES:
            ecosystem,package=PACKAGES[name]
            component['purl']='pkg:'+ecosystem+'/'+quote(package,safe='/')+'@'+quote(entry['installed'],safe='.')
        if name=='tinymce':
            component['licenses']=[{'license':{'id':'GPL-2.0-or-later'}}]
            component['properties'].append({'name':'brendy:license:approval','value':'pending'})
        components.append(component)
        for path in matches:
            if path not in files:
                blob=read_blob(source[path][1])
                files[path]={'type':'file','bom-ref':'file:'+path,'name':path,
                             'hashes':[{'alg':'SHA-256','content':hashlib.sha256(blob).hexdigest()}]}
            component['properties'].append({'name':'brendy:bundled:file','value':path})
        relations.append({'ref':ref,'dependsOn':[]})
    app='application:brendy-cms'
    result={'$schema':'https://cyclonedx.org/schema/bom-1.6.schema.json',
            'bomFormat':'CycloneDX','specVersion':'1.6','version':1,
            'metadata':{'component':{'type':'application','bom-ref':app,'name':'Brendy CMS','version':version,
                                     'properties':[{'name':'brendy:git:commit','value':commit},
                                                   {'name':'brendy:inventory:scope','value':'Declared vendored runtime components; incomplete transitive inventory'}]}},
            'components':components+list(files.values()),
            'dependencies':[{'ref':app,'dependsOn':[c['bom-ref'] for c in components]}]+relations,
            'compositions':[{'aggregate':'incomplete','assemblies':[app]}]}
    refs=[c['bom-ref'] for c in result['components']]
    if len(refs)!=len(set(refs)) or set(seen)!=set(PACKAGES)|{'brendy-select2-skin','brendy-sortable-compat'}:
        raise ValueError('Unexpected SBOM inventory coverage')
    return result
