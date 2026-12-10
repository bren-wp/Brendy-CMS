(() => {
  'use strict';
  const config = document.getElementById('brendy-inline-data');
  const root = document.getElementById('entry-content');
  const title = document.getElementById('entry-title');
  const bar = document.getElementById('brendy-inline-bar');
  if (!config || !root || !title || !bar) return;
  const data = JSON.parse(config.textContent);
  const media = new Map((data.media || []).map(x => [x.id,x]));
  let model = data.model, undo = [], redo = [], dirty = false, busy = false, drag = null;
  const status = document.getElementById('brendy-inline-status');
  const say = text => { status.textContent = text; };
  const id = () => Array.from(crypto.getRandomValues(new Uint8Array(16)), x => x.toString(16).padStart(2, '0')).join('');
  const snap = () => JSON.stringify({ model, title: title.innerText });
  const controls = () => { bar.querySelector('[data-action=undo]').disabled = (!undo.length && !hasDrafts()) || busy; bar.querySelector('[data-action=redo]').disabled = !redo.length || busy; bar.querySelector('[data-action=save]').disabled = busy; recovery?.persist(); };
  let baseline = snap();
  let recovery = null;
  const extensionDrafts = [];
  const hasDrafts = () => extensionDrafts.some(d => d.changed());
  const flushDrafts = () => {
    const changes = [];
    for (const draft of extensionDrafts) {
      if (!draft.changed()) continue;
      const code = draft.read();
      if (code === null) return false;
      changes.push([draft.item, code]);
    }
    const before = snap();
    for (const [item, code] of changes) item.text = code;
    record(before);
    return true;
  };
  const record = before => { if (before === snap()) return; undo.push(before); if (undo.length > 50) undo.shift(); redo = []; dirty = snap() !== baseline; controls(); };
  const change = fn => { if (busy || !flushDrafts()) return; const before = snap(); fn(); record(before); render(); };
  const restore = serialized => { const state = JSON.parse(serialized); model = state.model; title.textContent = state.title; dirty = snap() !== baseline; render(); controls(); };
  const button = (label, action) => { const b = document.createElement('button'); b.type = 'button'; b.textContent = label; b.addEventListener('click', action); return b; };
  const editable = (el, onInput) => {
    el.contentEditable = 'plaintext-only'; el.setAttribute('role','textbox'); el.setAttribute('aria-multiline','true');
    let before;
    el.addEventListener('focus', () => { before = snap(); });
    el.addEventListener('input', () => { onInput(el.innerText); dirty = snap() !== baseline; recovery?.persist(); });
    el.addEventListener('blur', () => { if (before) record(before); before = null; });
  };
  editable(title, () => {}); title.setAttribute('aria-label','Naslov stranice');
  const move = (from, item, to, target) => {
    if (!from || !to || (from === to && item === target)) return;
    const index = from.items.findIndex(x => x.id === item); if (index < 0) return;
    const [node] = from.items.splice(index, 1); const pos = to.items.findIndex(x => x.id === target);
    to.items.splice(pos < 0 ? to.items.length : pos, 0, node);
  };
  // Native configuration for the six bundled modules; advanced codes remain intact.
  const extensionFields = {
    brendy_faq: [['question','Pitanje',''],['body','Odgovor','']],
    brendy_contact: [['email','E-adresa',''],['phone','Telefon','']],
    brendy_hours: ['mon','tue','wed','thu','fri','sat','sun'].map((k,i)=>[k,['Ponedjeljak','Utorak','Srijeda','Četvrtak','Petak','Subota','Nedjelja'][i],'Zatvoreno']),
    brendy_notice: [['title','Naslov obavijesti','Obavijest'],['tone','Vrsta obavijesti','info'],['body','Sadržaj obavijesti','']],
    brendy_reading: [], brendy_sitemap: [['limit','Najveći broj stranica','50']]
  };
  const parseExtension = code => {
    const m=/^\[(brendy_[a-z]+)((?: [a-z]+=(?:"[^"\[\]\\\r\n]*"|'[^'\[\]\\\r\n]*'))*)\](?:([^\[]*)\[\/\1\])?$/.exec(code);
    if(!m || !Object.hasOwn(extensionFields,m[1]))return null;
    const fields=extensionFields[m[1]],values=Object.create(null);
    for(const a of m[2].matchAll(/ ([a-z]+)=(?:"([^"]*)"|'([^']*)')/g)){
      if(!fields.some(f=>f[0]===a[1]&&f[0]!=='body')||Object.hasOwn(values,a[1]))return null;
      values[a[1]]=a[2]??a[3];
    }
    if(m[3]!==undefined){if(!fields.some(f=>f[0]==='body'))return null;values.body=m[3];}
    if(values.tone!==undefined&&!['info','warning','success'].includes(values.tone))return null;
    if(values.limit!==undefined&&!/^(?:[1-9][0-9]?|100)$/.test(values.limit))return null;
    return {name:m[1],fields,values};
  };
  const extensionEditor=(item,row)=>{
    const parsed=parseExtension(item.text);
    const raw=document.createElement('details'),summary=document.createElement('summary');summary.textContent='Napredno: kratki kod';raw.append(summary);
    const input=document.createElement('textarea');input.value=item.text;input.maxLength=16000;input.rows=4;input.setAttribute('aria-label','Kratki kod Brendy dodatka');raw.append(input);if(!parsed)raw.open=true;
    const fields=[], rawInitial=input.value;
    const apply=()=>{if(!busy&&flushDrafts()){render();say('Postavke dodatka su primijenjene. Spremite stranicu za objavu.');}};
    raw.append(button('Primijeni kratki kod',apply),button('Odbaci izmjene kratkog koda',()=>{input.value=rawInitial;controls();}));
    if(parsed){
      const panel=document.createElement('fieldset');panel.className='extension-fields';const legend=document.createElement('legend');legend.textContent='Postavke Brendy dodatka';panel.append(legend);
      for(const [key,name,def] of parsed.fields){const label=document.createElement('label');label.textContent=name;const el=document.createElement(key==='body'?'textarea':key==='tone'?'select':'input');if(key==='tone'){for(const [v,t] of [['info','Informativno'],['warning','Važno'],['success','Pozitivno']])el.add(new Option(t,v));}else if(key==='body'){el.rows=4;el.maxLength=12000;}else if(key==='limit'){el.type='number';el.min='1';el.max='100';el.step='1';el.required=true;}else{el.type=key==='email'?'email':key==='phone'?'tel':'text';el.maxLength=2000;}el.setAttribute('aria-label',name);el.value=parsed.values[key]??def;label.append(el);panel.append(label);fields.push([key,el,el.value]);}
      if(!fields.length){const p=document.createElement('p');p.textContent='Vrijeme čitanja izračunava se automatski iz sadržaja.';panel.append(p);}
      else panel.append(button('Primijeni postavke',apply),button('Odbaci izmjene postavki',()=>{for(const [,el,initial] of fields)el.value=initial;controls();}));
      row.append(panel);
    }else{const p=document.createElement('p');p.textContent='Postojeći kod sačuvan je u naprednom uređivaču.';row.append(p);}
    const visualChanged=()=>fields.some(([,el,initial])=>el.value!==initial||el.validity.badInput);
    const rawChanged=()=>input.value!==rawInitial;
    extensionDrafts.push({item, capture:()=>({id:item.id, raw:input.value, fields:fields.map(([key,el])=>[key,el.value])}), recover:entry=>{
      if(typeof entry.raw==='string')input.value=entry.raw;
      for(const [key,el] of fields){const pair=entry.fields.find(x=>Array.isArray(x)&&x[0]===key&&typeof x[1]==='string');if(pair)el.value=pair[1];}
      if(rawChanged())raw.open=true;
    },changed:()=>visualChanged()||rawChanged(),read:()=>{
      if(rawChanged()&&visualChanged()){say('Postavke i kratki kod izmijenjeni su istodobno. Odbacite jedan skup izmjena prije spremanja.');return null;}
      if(rawChanged()){
        if(new TextEncoder().encode(input.value).length>16000||!/^\[brendy_(faq|contact|hours|notice|reading|sitemap)(?=\s|\])/.test(input.value)||/[\x00-\x08\x0b\x0c\x0e-\x1f]/.test(input.value)){say('Provjerite kratki kod Brendy dodatka.');return null;}
        return input.value;
      }
      let attrs='',body='';for(const [key,el] of fields){const value=el.value;if(!el.checkValidity()||/[\[\]\\\x00-\x08\x0b\x0c\x0e-\x1f]/.test(value)){say('Provjerite vrijednosti dodatka. Uglate zagrade i kontrolni znakovi nisu podržani.');return null;}if(key==='body'){body=value;continue;}if(/[\r\n]/.test(value)||(value.includes('"')&&value.includes("'"))){say('Vrijednost ne može sadržavati obje vrste navodnika ili novi redak.');return null;}const quote=value.includes('"')?"'":'"';attrs+=' '+key+'='+quote+value+quote;}
      const code='['+parsed.name+attrs+']'+(parsed.fields.some(f=>f[0]==='body')?body+'[/'+parsed.name+']':'');if(new TextEncoder().encode(code).length>16000){say('Postavke dodatka su preduge.');return null;}return code;
    }});
    row.addEventListener('input',controls);row.addEventListener('change',controls);
    row.append(raw);
  };
  const render = () => {
    extensionDrafts.length = 0;
    root.replaceChildren();
    for (const section of model.sections) {
      const box = document.createElement('section'); box.className = 'layout-section layout-' + section.style + (section.columns ? ' layout-cols-' + section.columns : '') + (section.tablet ? ' layout-tablet-' + section.tablet : '') + (section.mobile ? ' layout-mobile-' + section.mobile : '') + (section.gap ? ' layout-gap-' + section.gap : ''); box.dataset.element = section.id;
      const tools = document.createElement('div'); tools.className = 'edit-tools';
      const select = document.createElement('select'); select.setAttribute('aria-label','Stil odjeljka');
      for (const [value,label] of [['plain','Neutralno'],['soft','Svijetlo'],['accent','Naglašeno']]) { const option = new Option(label,value); select.add(option); }
      select.value = section.style; select.addEventListener('change', () => change(() => { section.style = select.value; }));
      const add=document.createElement('select');add.setAttribute('aria-label','Biblioteka elemenata');add.add(new Option('Dodaj element…',''));for(const [type,label] of [['quote','Citat'],['code','Kod'],['list','Popis']])add.add(new Option(label,type));add.addEventListener('change',()=>{if(add.value)change(()=>{if(model.sections.reduce((n,s)=>n+s.items.length,0)<200)section.items.push({id:id(),type:add.value,text:add.value==='list'?'Prva stavka\nDruga stavka':add.value==='quote'?'Novi citat':'Primjer koda'});});});
      const extensions = data.extensions || []; if(extensions.length){const ext=document.createElement('select');ext.setAttribute('aria-label','Brendy dodaci');ext.add(new Option('Dodaj Brendy dodatak…',''));extensions.forEach((entry,i)=>ext.add(new Option(entry.name,String(i))));ext.addEventListener('change',()=>{if(ext.value!=='')change(()=>{if(model.sections.reduce((n,s)=>n+s.items.length,0)<200)section.items.push({id:id(),type:'extension',text:extensions[Number(ext.value)].code});});});tools.append(ext);}
      const columns = document.createElement('select');columns.setAttribute('aria-label','Broj stupaca');for(const n of [1,2,3])columns.add(new Option(n+' stupac'+(n===1?'':'a'),String(n)));columns.value=String(section.columns||1);columns.addEventListener('change',()=>change(()=>{section.columns=Number(columns.value);}));
      const gap=document.createElement('select');gap.setAttribute('aria-label','Razmak elemenata');for(const [v,n] of [['compact','Mali razmak'],['normal','Srednji razmak'],['airy','Veliki razmak']])gap.add(new Option(n,v));gap.value=section.gap||'normal';gap.addEventListener('change',()=>change(()=>{section.gap=gap.value;}));
      tools.append(columns,gap);for(const [key,label,max] of [['tablet','Stupci na tabletu',3],['mobile','Stupci na mobitelu',2]]){const select=document.createElement('select');select.setAttribute('aria-label',label);select.add(new Option(label+' · Automatski',''));for(let n=1;n<=max;n++)select.add(new Option(label+' · '+n,String(n)));select.value=section[key]||'';select.addEventListener('change',()=>change(()=>{if(select.value)section[key]=Number(select.value);else delete section[key];}));tools.append(select);}if(data.mediaEnabled)for(const [kind,label] of [['video','Video'],['audio','Zvuk']])tools.append(button('+ '+label,()=>{if(model.sections.reduce((n,s)=>n+s.items.length,0)<200)chooseImage(entry=>change(()=>section.items.push({id:id(),type:kind,media:entry.id,text:''})),kind);}));if(data.mediaEnabled)tools.append(button('+ Slika',()=>{if(model.sections.reduce((n,s)=>n+s.items.length,0)<200)chooseImage(entry=>change(()=>section.items.push({id:id(),type:'image',media:entry.id,alt:entry.alt||'',text:''})));}));
      tools.append(select,add,button('+ Naslov', () => change(() => { if (model.sections.reduce((n,s)=>n+s.items.length,0)<200) section.items.push({id:id(),type:'heading',text:'Novi naslov'}); })),button('+ Tekst', () => change(() => { if(model.sections.reduce((n,s)=>n+s.items.length,0)<200) section.items.push({id:id(),type:'paragraph',text:'Novi tekst'}); })),button('Ukloni odjeljak', () => { if (model.sections.length>1 && confirm('Ukloniti odjeljak i njegov sadržaj?')) change(() => { model.sections = model.sections.filter(s=>s!==section); }); }));
      tools.append(button('↑ Odjeljak',()=>change(()=>{const i=model.sections.indexOf(section);if(i>0){model.sections.splice(i,1);model.sections.splice(i-1,0,section);}})),button('↓ Odjeljak',()=>change(()=>{const i=model.sections.indexOf(section);if(i<model.sections.length-1){model.sections.splice(i,1);model.sections.splice(i+1,0,section);}})),button('Dupliciraj odjeljak',()=>change(()=>{if(model.sections.length<30&&model.sections.reduce((n,s)=>n+s.items.length,0)+section.items.length<=200)model.sections.splice(model.sections.indexOf(section)+1,0,{...section,id:id(),items:section.items.map(x=>({...x,id:id()}))});})));
      box.append(tools);
      for (const item of section.items) {
        const row = document.createElement('div'); row.className='edit-item';
        const actions = document.createElement('div'); actions.className='edit-tools';
        const handle = button('↕ Povuci', () => {}); handle.draggable = true;
        handle.addEventListener('dragstart', e => { drag={section,item:item.id}; e.dataTransfer.effectAllowed='move'; e.dataTransfer.setData('text/plain',item.id); });
        handle.addEventListener('dragend', () => { drag=null; });
        row.addEventListener('dragover', e => { if(drag){e.preventDefault();e.stopPropagation();} });
        row.addEventListener('drop', e => { if(drag){ e.preventDefault();e.stopPropagation(); const d=drag; drag=null; change(()=>move(d.section,d.item,section,item.id)); } });
        const destination=document.createElement('select'); destination.setAttribute('aria-label','Premjesti u odjeljak');
        destination.add(new Option('Premjesti…','')); model.sections.forEach((s,i)=>{if(s!==section)destination.add(new Option('Odjeljak '+(i+1),s.id));});
        destination.addEventListener('change',()=>{const to=model.sections.find(s=>s.id===destination.value); if(to)change(()=>move(section,item.id,to,null));});
        actions.append(button('Dupliciraj',()=>change(()=>{if(model.sections.reduce((n,s)=>n+s.items.length,0)<200)section.items.splice(section.items.indexOf(item)+1,0,{...item,id:id()});})),handle,button('↑',()=>change(()=>{const i=section.items.indexOf(item);if(i>0)move(section,item.id,section,section.items[i-1].id);})),button('↓',()=>change(()=>{const i=section.items.indexOf(item);if(i<section.items.length-1)move(section,item.id,section,section.items[i+2]?.id); })),destination,button('Ukloni',()=>{if(confirm('Ukloniti element?'))change(()=>{section.items=section.items.filter(x=>x!==item);});}));
        if(item.type==='extension'){row.append(actions);extensionEditor(item,row);box.append(row);continue;}
        if(item.type==='image'){
          const figure=document.createElement('figure');figure.className='layout-image';figure.dataset.element=item.id;const entry=media.get(item.media);
          if(entry){const img=document.createElement('img');img.src=entry.url;img.alt=item.alt;figure.append(img);}else{const missing=document.createElement('p');missing.textContent='Slika nije dostupna.';figure.append(missing);}
          const altLabel=document.createElement('label');altLabel.textContent='Alternativni tekst';const alt=document.createElement('input');alt.value=item.alt;alt.maxLength=250;alt.setAttribute('aria-label','Alternativni tekst slike');alt.addEventListener('change',()=>change(()=>{item.alt=alt.value;}));altLabel.append(alt);const caption=document.createElement('figcaption');caption.textContent=item.text;caption.setAttribute('aria-label','Opis slike');editable(caption,value=>{item.text=value;});
          if(data.mediaEnabled)actions.append(button('Zamijeni sliku',()=>chooseImage(entry=>change(()=>{item.media=entry.id;item.alt=entry.alt||'';}))));row.append(actions,figure,altLabel,caption);box.append(row);continue;
        }
        if(['video','audio'].includes(item.type)){const figure=document.createElement('figure');figure.className='layout-av';figure.dataset.element=item.id;const entry=media.get(item.media);if(entry){const player=document.createElement(item.type);player.controls=true;player.preload='none';player.src=entry.url;figure.append(player);}else{figure.textContent='Medij nije dostupan.';}const caption=document.createElement('figcaption');caption.textContent=item.text;caption.setAttribute('aria-label','Opis medija');editable(caption,value=>{item.text=value;});if(data.mediaEnabled)actions.append(button('Zamijeni medij',()=>chooseImage(entry=>change(()=>{item.media=entry.id;}),item.type)));row.append(actions,figure,caption);box.append(row);continue;}
        const text=document.createElement(({heading:'h2',paragraph:'p',quote:'blockquote',code:'pre',list:'div'})[item.type]||'p'); if(item.type==='list'){text.className='edit-list';text.title='Svaki redak predstavlja jednu stavku popisa.';} text.dataset.element=item.id; text.textContent=item.text; text.setAttribute('aria-label',item.type==='heading'?'Naslov elementa':'Tekst elementa'); editable(text,value=>{item.text=value;});
        row.append(actions,text); box.append(row);
      }
      box.addEventListener('dragover',e=>{if(drag)e.preventDefault();});box.addEventListener('drop',e=>{if(drag){e.preventDefault();const d=drag;drag=null;change(()=>move(d.section,d.item,section,null));}});
      root.append(box);
    }
    controls();
  };
  async function request(action, fields){
    const body=new URLSearchParams({action,id:String(data.id),nonce:data.nonce,...fields});
    const response=await fetch(data.endpoint,{method:'POST',credentials:'same-origin',body,redirect:'error'});
    const result=await response.json(); if(!response.ok||!result.success)throw new Error(result.data?.message||'Zahtjev nije uspio.'); return result.data;
  }
  function chooseImage(onChoose,kind='image'){
    const dialog=document.createElement('dialog');dialog.className='edit-dialog edit-media-dialog';const form=document.createElement('form');const search=document.createElement('input');search.setAttribute('aria-label',kind==='image'?'Pretraži slike':'Pretraži medije');search.placeholder=search.getAttribute('aria-label');const submit=document.createElement('button');submit.type='submit';submit.textContent='Traži';const list=document.createElement('div');list.className='edit-media-grid';const message=document.createElement('p');message.setAttribute('role','status');const prev=button('Prethodno',()=>load(page-1));const next=button('Sljedeće',()=>load(page+1));let page=1,seq=0;prev.disabled=next.disabled=true;
    async function load(n){const current=++seq;message.textContent='Učitavanje…';prev.disabled=next.disabled=true;list.replaceChildren();try{const result=await request('brendy_inline_media',{search:search.value,page:String(n),kind});if(current!==seq||!dialog.open)return;page=result.page;prev.disabled=page<=1;next.disabled=page>=result.pages;message.textContent=result.items.length?'Stranica '+page+' / '+result.pages:'Nema dostupnih medija.';for(const entry of result.items){media.set(entry.id,entry);const choice=button(entry.label,()=>{dialog.close();onChoose(entry);});if(kind==='image'){const img=document.createElement('img');img.src=entry.url;img.alt='';choice.prepend(img);}list.append(choice);}}catch(error){if(current===seq)message.textContent=error.message;}}
    form.append(search,submit);form.addEventListener('submit',e=>{e.preventDefault();load(1);});dialog.append(form,message,list,prev,next,button('Zatvori',()=>dialog.close()));dialog.addEventListener('close',()=>dialog.remove(),{once:true});document.body.append(dialog);dialog.showModal();load(1);
  }
  bar.addEventListener('click', async e => {
    const action=e.target.closest('button')?.dataset.action; if(!action||busy)return;
    if(action==='section')change(()=>{if(model.sections.length<30)model.sections.push({id:id(),style:'plain',items:[]});});
    if(action==='undo'){if(!flushDrafts())return;if(undo.length){redo.push(snap());restore(undo.pop());}}
    if(action==='redo'){if(!flushDrafts())return;if(redo.length){undo.push(snap());restore(redo.pop());}else render();}
    if(action==='save'){
      if(!flushDrafts())return;render();
      busy=true;controls();say('Spremanje…'); const submitted=snap();
      try{const result=await request('brendy_inline_save',{revision:data.revision,title:title.innerText,model:JSON.stringify(model)});data.revision=result.revision;baseline=submitted;dirty=snap()!==baseline;say('Stranica je spremljena.');}catch(error){say(error.message||'Spremanje nije uspjelo.');}finally{busy=false;controls();}
    }
  });
  if(data.canLayout){
    const edit=button('Zaglavlje i podnožje',()=>dialog.showModal());bar.insertBefore(edit,bar.querySelector('[data-action=save]'));
    const dialog=document.createElement('dialog');dialog.className='edit-dialog';const form=document.createElement('form');
    const fields={};for(const [key,label,type] of [['header_title','Naslov zaglavlja','text'],['footer_text','Tekst podnožja','text'],['header_color','Boja zaglavlja','color'],['accent_color','Naglasna boja','color'],['body_color','Boja teksta','color'],['page_color','Boja pozadine','color'],['show_navigation','Prikaži navigaciju','checkbox']]){
      const wrap=document.createElement('label');wrap.textContent=label;const input=document.createElement('input');input.type=type;if(type==='checkbox')input.checked=!!data.layout[key];else input.value=data.layout[key]||({body_color:'#12243a',page_color:'#f6f8fa'}[key]||'');fields[key]=input;wrap.append(input);form.append(wrap);
    }
    for(const [key,label] of [['header_layout','Raspored zaglavlja'],['footer_layout','Raspored podnožja']]){const wrap=document.createElement('label');wrap.textContent=label;const select=document.createElement('select');for(const [v,n] of [['split','Razdvojeno'],['center','Centrirano'],['stack','Okomito']])select.add(new Option(n,v));select.value=data.layout[key]||'split';fields[key]=select;wrap.append(select);form.append(wrap);}
    for(const [key,label,options,def] of [['font','Tipografija',[['system','Sistemska'],['serif','Serifna'],['humanist','Humanistička']],'system'],['font_size','Veličina teksta',[['16','16 px'],['18','18 px'],['20','20 px']],'16'],['content_width','Širina sadržaja',[['820','820 px'],['1000','1000 px'],['1120','1120 px']],'820']]){const wrap=document.createElement('label');wrap.textContent=label;const select=document.createElement('select');for(const [v,n] of options)select.add(new Option(n,v));select.value=data.layout[key]||def;fields[key]=select;wrap.append(select);form.append(wrap);}
    const msg=document.createElement('p');msg.setAttribute('role','status');const save=document.createElement('button');save.type='submit';save.textContent='Spremi zajednički izgled';form.append(msg,save,button('Zatvori',()=>dialog.close()));dialog.append(form);document.body.append(dialog);
    form.addEventListener('submit',async e=>{e.preventDefault();if(busy)return;busy=true;save.disabled=true;controls();const layout={};for(const [k,v] of Object.entries(fields))layout[k]=v.type==='checkbox'?Number(v.checked):v.value;try{const result=await request('brendy_inline_layout',{revision:data.layoutRevision,layout:JSON.stringify(layout)});data.layoutRevision=result.revision;data.layout=result.layout;msg.textContent='Spremljeno. Osvježite stranicu za konačni prikaz.';const name=document.querySelector('.site-name');if(name)name.textContent=result.layout.header_title||data.siteName||name.textContent;const foot=document.getElementById('site-footer-text');if(foot)foot.textContent=result.layout.footer_text||data.footerDefault||foot.textContent;document.body.style.setProperty('--header-bg',result.layout.header_color);const hex=result.layout.header_color.replace('#','');const full=hex.length===3?hex.split('').map(x=>x+x).join(''):hex;const rgb=full.match(/../g).map(x=>parseInt(x,16)/255).map(x=>x<=.04045?x/12.92:((x+.055)/1.055)**2.4);document.body.style.setProperty('--header-ink',.2126*rgb[0]+.7152*rgb[1]+.0722*rgb[2]>.179?'#000':'#fff');document.body.style.setProperty('--accent',result.layout.accent_color);document.body.style.setProperty('--ink',result.layout.body_color);document.body.style.setProperty('--paper',result.layout.page_color);document.body.style.setProperty('--font-size',result.layout.font_size+'px');document.body.style.setProperty('--content-width',result.layout.content_width+'px');document.body.dataset.font=result.layout.font;const nav=document.querySelector('.site-nav');if(nav)nav.hidden=!result.layout.show_navigation;const header=document.querySelector('.site-header');const footer=document.querySelector('.site-footer');if(header)header.dataset.layout=result.layout.header_layout||'split';if(footer)footer.dataset.layout=result.layout.footer_layout||'split';}catch(error){msg.textContent=error.message;}finally{busy=false;save.disabled=false;controls();}});
  }
  // Explicit device-local recovery. Never stores credentials, nonce or transport metadata.
  function setupRecovery(){
    if(!/^[a-f0-9]{64}$/.test(data.recoveryScope||''))return null;
    const key='brendy:visual-recovery:v1:'+data.recoveryScope;
    const limit=2*1024*1024, encoder=new TextEncoder();
    let owned=null, enabled=false, suspended=false;
    const panel=document.createElement('div');panel.className='edit-recovery';
    const info=document.createElement('span');info.setAttribute('role','status');
    const toggle=button('Lokalni oporavak',()=>{
      if(enabled){enabled=false;toggle.textContent='Lokalni oporavak';info.textContent='Lokalno zapisivanje je zaustavljeno. Postojeća kopija je sačuvana.';show();return;}
      if(read()!==null){show();return;}
      if(!window.confirm('Spremati neobjavljeni sadržaj u ovom pregledniku? Kopija nije šifrirana. Koristite samo pouzdani osobni uređaj.'))return;
      enabled=true;toggle.textContent='Zaustavi lokalni oporavak';info.textContent='Lokalni oporavak je uključen.';persist();
    });
    const recoverButton=button('Vrati lokalnu kopiju',()=>{
      const raw=read(), entry=decode(raw);if(!entry||entry.revision!==data.revision||dirty||hasDrafts()){info.textContent='Povrat nije siguran: revizija ili otvoreni sadržaj se razlikuju. Izvezite kopiju.';return;}
      if(!window.confirm('Vratiti nespremljene lokalne izmjene u uređivač? Objavljeni sadržaj neće se promijeniti.'))return;
      if(read()!==raw)return;
      suspended=true;try{const before=snap();restore(JSON.stringify(entry.state));for(const draft of extensionDrafts){const saved=entry.drafts.find(x=>x.id===draft.item.id);if(saved)draft.recover(saved);}record(before);owned=raw;enabled=true;toggle.textContent='Zaustavi lokalni oporavak';info.textContent='Lokalne izmjene su vraćene. Pregledajte ih prije spremanja.';}finally{suspended=false;persist();show();}
    });
    const exportButton=button('Izvezi lokalnu kopiju',()=>{const raw=read();if(raw===null)return;const url=URL.createObjectURL(new Blob([raw],{type:'application/json'}));const a=document.createElement('a');a.href=url;a.download='brendy-lokalni-oporavak.json';a.click();setTimeout(()=>URL.revokeObjectURL(url),1000);});
    const discard=button('Ukloni lokalnu kopiju',()=>{const raw=read();if(raw===null||!window.confirm('Trajno ukloniti lokalnu kopiju s ovog uređaja?'))return;try{if(localStorage.getItem(key)!==raw){show();return;}localStorage.removeItem(key);owned=null;enabled=false;toggle.textContent='Lokalni oporavak';info.textContent='Lokalna kopija je uklonjena.';show();}catch{info.textContent='Lokalna pohrana nije dostupna.';}});
    function read(){try{return localStorage.getItem(key);}catch{info.textContent='Lokalna pohrana nije dostupna.';return null;}}
    function decode(raw){
      try{if(!raw||encoder.encode(raw).length>limit)return null;const e=JSON.parse(raw), m=e.state?.model;
        if(e.version!==1||typeof e.revision!=='string'||typeof e.state?.title!=='string'||!Array.isArray(m?.sections)||m.sections.length<1||m.sections.length>30||!Array.isArray(e.drafts)||e.drafts.length>200)return null;
        const ids=new Set(), take=x=>typeof x==='string'&&/^[a-f0-9]{32}$/.test(x)&&!ids.has(x)&&(ids.add(x),true);let total=0;
        for(const section of m.sections){if(!section||!take(section.id)||!['plain','soft','accent'].includes(section.style)||!Array.isArray(section.items))return null;
          for(const [field,allowed] of [['columns',[1,2,3]],['tablet',[1,2,3]],['mobile',[1,2]],['gap',['compact','normal','airy']]])if(Object.hasOwn(section,field)&&!allowed.includes(section[field]))return null;
          for(const item of section.items){if(!item||++total>200||!take(item.id)||!['heading','paragraph','quote','code','list','image','video','audio','extension'].includes(item.type)||typeof item.text!=='string')return null;if(['image','video','audio'].includes(item.type)&&(!Number.isInteger(item.media)||item.media<1))return null;if(item.type==='image'&&typeof item.alt!=='string')return null;}}
        if(e.drafts.some(d=>!d||!ids.has(d.id)||typeof d.raw!=='string'||!Array.isArray(d.fields)||d.fields.length>7||d.fields.some(x=>!Array.isArray(x)||x.length!==2||typeof x[0]!=='string'||typeof x[1]!=='string')))return null;
        return e;
      }catch{return null;}
    }
    function show(){const raw=read(), entry=decode(raw);recoverButton.hidden=!raw||enabled||!entry||entry.revision!==data.revision;exportButton.hidden=discard.hidden=raw===null;if(raw!==null&&!enabled)info.textContent=entry&&entry.revision===data.revision?'Pronađena je lokalna kopija. Vratite je ili izvezite.':'Lokalna kopija pripada drugoj reviziji ili nije valjana. Izvezite je prije uklanjanja.';}
    function persist(){if(!enabled||suspended)return;try{
      if(localStorage.getItem(key)!==owned){enabled=false;toggle.textContent='Lokalni oporavak';show();info.textContent='Druga kartica promijenila je lokalnu kopiju. Zapisivanje je zaustavljeno.';return;}
      if(!dirty&&!hasDrafts()){if(owned!==null)localStorage.removeItem(key);owned=null;show();return;}
      const raw=JSON.stringify({version:1,revision:data.revision,state:JSON.parse(snap()),drafts:extensionDrafts.filter(d=>d.changed()).map(d=>d.capture())});
      if(encoder.encode(raw).length>limit){info.textContent='Lokalna kopija prelazi 2 MiB. Prethodna kopija ostaje sačuvana.';return;}
      if(raw!==owned){localStorage.setItem(key,raw);owned=raw;}show();info.textContent='Nespremljene izmjene su lokalno zabilježene.';
    }catch{info.textContent='Lokalni zapis nije uspio. Spremite sadržaj ili oslobodite prostor.';}}
    panel.append(toggle,recoverButton,exportButton,discard,info);bar.append(panel);show();
    window.addEventListener('storage',e=>{if(e.key===key||e.key===null){if(enabled&&read()!==owned){enabled=false;toggle.textContent='Lokalni oporavak';}show();}});
    window.addEventListener('pagehide',persist);return {persist};
  }
  window.addEventListener('beforeunload', e=>{if(dirty||hasDrafts()){e.preventDefault();e.returnValue='';}});
  render();recovery=setupRecovery();controls();
})();
