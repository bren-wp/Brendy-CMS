(function(window,document){
    'use strict';
    // Struktura je trajno pohranjena kao ograničen semantički HTML unutar
    // postojećeg sadržaja. Ugniježđeni model ne izvodi spremljene skripte.
    function init(){
        const ui=document.getElementById('brendy-layout');if(!ui)return;
        const tree=ui.querySelector('[data-layout-tree]'),status=ui.querySelector('[data-layout-status]');
        let root=null,selected=null,baseline=null,dragged=null,dirty=false;
        const types=new Set(['root','section','columns','column','block']);
        function id(){return Array.from(window.crypto.getRandomValues(new Uint8Array(8)),v=>v.toString(16).padStart(2,'0')).join('');}
        function item(kind,extra={}){return Object.assign({id:id(),kind,children:[]},extra);}
        function message(key){status.textContent=ui.dataset[key]||'';}
        function walk(node,fn,parent=null,depth=0){fn(node,parent,depth);node.children.forEach(child=>walk(child,fn,node,depth+1));}
        function find(key){let result=null;if(root)walk(root,(node,parent,depth)=>{if(node.id===key)result={node,parent,depth};});return result;}
        function valid(model){
            let count=0,ok=true;const ids=new Set();
            walk(model,(n,p,d)=>{
                if(++count>100||d>6||!types.has(n.kind)||ids.has(n.id)||!/^[a-f0-9]{16}$/.test(n.id))ok=false;
                ids.add(n.id);
                if(n.kind==='root'&&p)ok=false;
                if(n.kind==='columns'&&(n.children.length!==2||n.children.some(c=>c.kind!=='column')))ok=false;
                if(n.kind==='column'&&(!p||p.kind!=='columns'))ok=false;
                if(p&&p.kind==='columns'&&n.kind!=='column')ok=false;
                if(n.kind==='block'&&(n.children.length||typeof n.html!=='string'||n.html.length>40000||!/^[a-z-]{1,40}$/.test(n.type)))ok=false;
            });return ok;
        }
        function parse(html){
            const template=document.createElement('template');template.innerHTML=html;
            const roots=Array.from(template.content.querySelectorAll('.brendy-layout-root'));
            if(roots.length>1)return null;
            if(!roots.length)return {template,element:null,model:item('root')};
            if(roots[0].parentNode!==template.content)return null;
            function read(el,depth){
                if(depth>6)return null;
                const classes=Array.from(el.classList),k=classes.filter(c=>/^brendy-layout-(root|section|columns|column|block)$/.test(c)),
                    ids=classes.filter(c=>/^brendy-layout-id-[a-f0-9]{16}$/.test(c));
                if(k.length!==1||ids.length!==1)return null;
                const kind=k[0].substring(14),n={id:ids[0].substring(17),kind,children:[]};
                if(kind==='block'){
                    const t=classes.filter(c=>/^brendy-layout-type-[a-z-]{1,40}$/.test(c));if(t.length!==1)return null;
                    n.type=t[0].substring(19);n.html=el.innerHTML;return n;
                }
                for(const child of el.childNodes){
                    if(child.nodeType===3&&!child.textContent.trim())continue;
                    if(child.nodeType!==1)return null;
                    const next=read(child,depth+1);if(!next)return null;n.children.push(next);
                }
                return n;
            }
            const model=read(roots[0],0);
            return model&&model.kind==='root'&&valid(model)?{template,element:roots[0],model}:null;
        }
        function serialize(n){
            const el=document.createElement(n.kind==='root'||n.kind==='section'?'section':'div');
            el.className='brendy-layout-'+n.kind+' brendy-layout-id-'+n.id;
            if(n.kind==='block'){
                el.classList.add('brendy-layout-type-'+n.type);
                const t=document.createElement('template');t.innerHTML=n.html;el.append(t.content.cloneNode(true));
            }else n.children.forEach(child=>el.append(serialize(child)));
            return el;
        }
        function load(){
            if(!window.BrendyEditor)return false;
            if(dirty&&!window.confirm(ui.dataset.stale))return false;
            const current=window.BrendyEditor.getContent();const parsed=parse(current);
            if(!parsed){message('invalid');return false;}
            root=parsed.model;baseline=current;selected=root.id;dirty=false;render();message('loaded');return true;
        }
        function mutate(operation){
            if(!root&&!load())return false;
            const before=JSON.stringify(root),oldSelection=selected;
            if(!operation()||!valid(root)){root=JSON.parse(before);selected=oldSelection;message('invalid');render();return false;}
            dirty=true;render();return true;
        }
        function add(kind,extra={}){
            return mutate(()=>{
                const target=find(selected);if(!target||!['root','section','column'].includes(target.node.kind))return false;
                const n=item(kind,extra);
                if(kind==='columns')n.children=[item('column'),item('column')];
                target.node.children.push(n);return true;
            });
        }
        function move(key,targetKey){
            return mutate(()=>{
                const from=find(key),to=find(targetKey);
                if(!from||!from.parent||!to||from.node.kind==='column'||!['root','section','column'].includes(to.node.kind)||key===targetKey)return false;
                let cycle=false;walk(from.node,n=>{if(n.id===targetKey)cycle=true;});if(cycle)return false;
                from.parent.children.splice(from.parent.children.indexOf(from.node),1);to.node.children.push(from.node);return true;
            });
        }
        function reorder(key,delta){
            return mutate(()=>{
                const entry=find(key);if(!entry||!entry.parent||entry.node.kind==='column')return false;
                const list=entry.parent.children,i=list.indexOf(entry.node),j=i+delta;if(j<0||j>=list.length)return false;
                [list[i],list[j]]=[list[j],list[i]];return true;
            });
        }
        function remove(key){
            return mutate(()=>{
                const entry=find(key);if(!entry||!entry.parent||entry.node.kind==='column')return false;
                entry.parent.children.splice(entry.parent.children.indexOf(entry.node),1);selected=entry.parent.id;return true;
            });
        }
        function button(label,fn){const b=document.createElement('button');b.type='button';b.className='btn btn-sm btn-outline-secondary';b.textContent=label;b.addEventListener('click',fn);return b;}
        function render(){
            tree.replaceChildren();if(!root)return;
            function row(n,parent){
                const wrap=document.createElement('div');wrap.className='brendy-layout-entry';wrap.dataset.layoutId=n.id;wrap.dataset.kind=n.kind;
                const line=document.createElement('div');line.className='brendy-layout-row';
                const label=n.kind==='block'?n.type:ui.dataset[n.kind];
                const choose=button(label,()=>{selected=n.id;render();});
                choose.setAttribute('aria-pressed',String(selected===n.id));line.append(choose);
                if(parent&&n.kind!=='column'){
                    line.draggable=true;line.addEventListener('dragstart',e=>{dragged=n.id;e.dataTransfer.setData('text/plain',n.id);e.dataTransfer.effectAllowed='move';});
                    line.addEventListener('dragend',()=>{dragged=null;});
                    line.append(button(ui.dataset.up,()=>reorder(n.id,-1)),button(ui.dataset.down,()=>reorder(n.id,1)),button(ui.dataset.remove,()=>remove(n.id)));
                }
                if(['root','section','column'].includes(n.kind)){
                    line.addEventListener('dragover',e=>{if(dragged){e.preventDefault();e.dataTransfer.dropEffect='move';}});
                    line.addEventListener('drop',e=>{if(dragged&&e.dataTransfer.getData('text/plain')===dragged){e.preventDefault();e.stopPropagation();const key=dragged;dragged=null;move(key,n.id);}});
                }
                wrap.append(line);n.children.forEach(child=>wrap.append(row(child,n)));return wrap;
            }
            tree.append(row(root,null));
        }
        function apply(){
            if(!root||!valid(root)||!window.BrendyEditor){message('invalid');return;}
            if(window.BrendyEditor.getContent()!==baseline){message('stale');return;}
            const parsed=parse(baseline);if(!parsed){message('invalid');return;}
            const element=serialize(root);
            if(parsed.element)parsed.element.replaceWith(element);else parsed.template.content.append(element);
            const next=parsed.template.innerHTML;
            if(!window.BrendyEditor.replaceIfUnchanged(baseline,next)){message('stale');return;}
            baseline=window.BrendyEditor.getContent();
            const roundtrip=parse(baseline);
            if(!roundtrip || !roundtrip.element){message('invalid');return;}
            root=roundtrip.model;selected=root.id;dirty=false;render();message('applied');
        }
        ui.addEventListener('click',e=>{
            const b=e.target.closest('[data-layout-action]');if(!b)return;
            switch(b.dataset.layoutAction){case 'load':load();break;case 'section':add('section');break;case 'columns':add('columns');break;case 'apply':apply();break;}
        });
        window.BrendyLayout={add:(type,html)=>add('block',{type,html})};
    }
    if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init,{once:true});else init();
})(window,document);
