'use strict';
(() => {
  const menu = document.querySelector('.b-menu');
  const nav = document.querySelector('.b-sidebar');
  if (menu && nav) {
    const mobile = window.matchMedia('(max-width: 760px)');
    const closeMenu = (restoreFocus = false) => {
      nav.classList.remove('is-open');
      menu.setAttribute('aria-expanded', 'false');
      if (restoreFocus && mobile.matches) menu.focus();
    };
    menu.addEventListener('click', () => {
      if (!mobile.matches) return;
      if (nav.classList.contains('is-open')) { closeMenu(true); return; }
      nav.classList.add('is-open');
      menu.setAttribute('aria-expanded', 'true');
      (nav.querySelector('a[aria-current="page"]') || nav.querySelector('a[href]'))?.focus();
    });
    document.addEventListener('keydown', e => {
      if (e.key === 'Escape' && mobile.matches && nav.classList.contains('is-open')) {
        e.preventDefault();
        closeMenu(true);
      }
    });
    document.addEventListener('focusin', e => {
      if (mobile.matches && nav.classList.contains('is-open') && !nav.contains(e.target) && e.target !== menu) closeMenu();
    });
    mobile.addEventListener('change', () => {
      // A delayed mobile breakpoint notification must not undo a new user opening.
      if (mobile.matches && nav.classList.contains('is-open')) return;
      const wasInside = nav.contains(document.activeElement);
      closeMenu(mobile.matches && wasInside);
    });
  }
  const form = document.querySelector('[data-brendy-editor]');
  if (form) {
    const source = form.querySelector('#b-content'); const visual = form.querySelector('#b-visual'); const toolbar = form.querySelector('.b-toolbar');
    source.hidden = true; visual.hidden = false; toolbar.hidden = false;
    let changed = false;
    const sync = () => { changed = true; source.value = visual.innerHTML; };
    visual.addEventListener('input', sync);
    visual.addEventListener('paste', e => { e.preventDefault(); const text = e.clipboardData?.getData('text/plain') || ''; document.execCommand('insertText', false, text); sync(); });
    visual.addEventListener('drop', e => e.preventDefault());
    toolbar.addEventListener('mousedown', e => { if (e.target.closest('button')) e.preventDefault(); });
    toolbar.addEventListener('click', e => { const button = e.target.closest('[data-command]'); if (!button) return; visual.focus(); if (document.execCommand(button.dataset.command, false, button.dataset.value || null)) sync(); });
    form.addEventListener('input', () => { changed = true; });
    form.addEventListener('submit', () => { changed = false; });
    window.addEventListener('beforeunload', e => { if (changed) { e.preventDefault(); e.returnValue = ''; } });
  }
  const layout = document.querySelector('[data-brendy-layout]'); const preview = document.querySelector('#b-preview');
  if (layout && preview) {
    const field = name => layout.elements.namedItem(`layout[${name}]`);
    const update = () => { preview.querySelector('[data-preview=title]').textContent = field('header_title').value || preview.dataset.siteName; preview.querySelector('[data-preview=footer]').textContent = field('footer_text').value || preview.dataset.siteName; preview.querySelector('[data-preview=nav]').hidden = !field('show_navigation').checked; const color = field('header_color').value; preview.style.setProperty('--preview-bg', color); const rgb = color.slice(1).match(/../g).map(x => parseInt(x, 16) / 255).map(x => x <= .04045 ? x / 12.92 : ((x + .055) / 1.055) ** 2.4); preview.style.setProperty('--preview-ink', .2126 * rgb[0] + .7152 * rgb[1] + .0722 * rgb[2] > .179 ? '#000' : '#fff'); preview.style.setProperty('--preview-accent', field('accent_color').value); preview.dataset.headerLayout=field('header_layout')?.value||'split'; preview.dataset.footerLayout=field('footer_layout')?.value||'split'; preview.dataset.font=field('font')?.value||'system'; preview.style.setProperty('--preview-size',(field('font_size')?.value||'16')+'px'); preview.style.setProperty('--preview-text',field('body_color')?.value||'#12243a'); preview.style.setProperty('--preview-paper',field('page_color')?.value||'#f6f8fa'); preview.style.setProperty('--preview-width',((Number(field('content_width')?.value||820)/1120)*100)+'%'); };
    layout.addEventListener('input', update); update();
  }
  document.querySelectorAll('[data-dialog-open]').forEach(button => button.addEventListener('click', () => document.getElementById(button.dataset.dialogOpen)?.showModal()));
  document.querySelectorAll('[data-dialog-close]').forEach(button => button.addEventListener('click', () => button.closest('dialog')?.close()));
})();

(()=>{const order=document.querySelector('[data-nav-order]'),preview=document.querySelector('[data-nav-preview]');if(!order||!preview)return;
 let dragged=null;
 const render=()=>{
   const rows=[...order.querySelectorAll('[data-nav-item]')];
   const active=rows.filter(row=>row.querySelector('input[type=checkbox]').checked);
   const id=row=>row.querySelector('input[type=checkbox]').value;
   const name=row=>row.querySelector('[data-nav-label]')?.textContent||'';
   for(const row of rows){const select=row.querySelector('[data-nav-parent]');if(!select)continue;const previous=select.value;select.replaceChildren(new Option('Glavna razina','0'));for(const other of active){if(other!==row)select.add(new Option(name(other),id(other)));}if(previous&&!Array.from(select.options).some(o=>o.value===previous)){select.add(new Option('Nadređena stranica nije odabrana',previous));}select.value=previous||'0';select.disabled=!row.querySelector('input[type=checkbox]').checked;}
   const home=document.createElement('strong');home.textContent='Početna';preview.replaceChildren(home);
   const byParent=new Map();for(const row of active){const parent=row.querySelector('[data-nav-parent]')?.value||'0';if(!byParent.has(parent))byParent.set(parent,[]);byParent.get(parent).push(row);}
   const visited=new Set();let invalid=false;
   function branch(parent,depth,host){for(const row of byParent.get(parent)||[]){if(visited.has(id(row))||depth>3){invalid=true;continue;}visited.add(id(row));const group=document.createElement('div');group.className='b-nav-preview-node';const label=document.createElement('span');label.textContent=name(row);group.append(label);branch(id(row),depth+1,group);host.append(group);}}
   branch('0',1,preview);if(invalid||visited.size!==active.length){const warning=document.createElement('strong');warning.textContent='Provjerite hijerarhiju: petlja ili više od tri razine.';preview.append(warning);}
 };
 order.addEventListener('change',render);order.addEventListener('click',e=>{const b=e.target.closest('[data-nav-move]');if(!b)return;const item=b.closest('[data-nav-item]');if(b.dataset.navMove==='up'&&item.previousElementSibling)order.insertBefore(item,item.previousElementSibling);if(b.dataset.navMove==='down'&&item.nextElementSibling)order.insertBefore(item.nextElementSibling,item);render();b.focus();});
 order.addEventListener('dragstart',e=>{const grip=e.target.closest('[data-nav-grip]');if(!grip)return;dragged=grip.closest('[data-nav-item]');e.dataTransfer.effectAllowed='move';e.dataTransfer.setData('text/plain','brendy-navigation');dragged.classList.add('is-dragging');});
 order.addEventListener('dragover',e=>{if(dragged&&e.target.closest('[data-nav-item]'))e.preventDefault();});order.addEventListener('drop',e=>{const target=e.target.closest('[data-nav-item]');if(!dragged||!target)return;e.preventDefault();if(target!==dragged){const box=target.getBoundingClientRect();order.insertBefore(dragged,e.clientY<box.top+box.height/2?target:target.nextElementSibling);}render();});order.addEventListener('dragend',()=>{dragged?.classList.remove('is-dragging');dragged=null;});render();})();
// Local image preparation. Original files on disk are never overwritten.
(()=>{
 const input=document.querySelector('[data-media-file]'),tools=document.querySelector('[data-image-tools]');if(!input||!tools)return;
 const preview=tools.querySelector('[data-image-preview]'),status=tools.querySelector('[data-image-status]');let original=null,canvas=null,url=null,epoch=0,busy=false,history=[],cursor=-1;
 const undo=tools.querySelector('[data-image-undo]'),redo=tools.querySelector('[data-image-redo]');
 function syncHistory(){if(undo)undo.disabled=busy||cursor<=0;if(redo)redo.disabled=busy||cursor<0||cursor>=history.length-1;}
 function checkpoint(file){history=history.slice(0,cursor+1);history.push(file);while(history.length>8||history.reduce((n,f)=>n+f.size,0)>40*1024*1024){history.shift();}cursor=history.length-1;syncHistory();}
 const buttons=[...tools.querySelectorAll('button')];function lock(v){busy=v;input.disabled=v;buttons.forEach(b=>b.disabled=v);syncHistory();}function show(blob){if(url)URL.revokeObjectURL(url);url=URL.createObjectURL(blob);preview.src=url;}function setFile(file){const transfer=new DataTransfer();transfer.items.add(file);input.files=transfer.files;}
 async function load(file,reset=true){const token=++epoch;canvas=null;if(reset){history=[];cursor=-1;syncHistory();}tools.hidden=true;if(!file||!['image/jpeg','image/png','image/webp'].includes(file.type)||file.size>20*1024*1024)return;try{const bitmap=await createImageBitmap(file);if(token!==epoch){bitmap.close();return;}if(bitmap.width*bitmap.height>40000000){bitmap.close();return;}canvas=document.createElement('canvas');canvas.width=bitmap.width;canvas.height=bitmap.height;canvas.getContext('2d').drawImage(bitmap,0,0);bitmap.close();show(file);tools.hidden=false;if(reset)checkpoint(file);status.textContent='Izvorna datoteka nije promijenjena.';}catch{canvas=null;}}
 input.addEventListener('change',()=>{original=input.files[0];load(original);});
 document.querySelectorAll('[data-image-source]').forEach(button=>button.addEventListener('click',async()=>{
   if(busy)return;lock(true);let token=++epoch;button.disabled=true;
   try{const source=new URL(button.dataset.imageSource,location.href);if(source.origin!==location.origin)throw Error('Slika nije na istom poslužitelju.');
     const response=await fetch(source,{credentials:'same-origin',redirect:'error'});if(!response.ok||!response.body)throw Error('Slika nije dostupna.');
     const type=(response.headers.get('content-type')||'').split(';')[0];if(!['image/jpeg','image/png','image/webp'].includes(type))throw Error('Format nije podržan.');
     const reader=response.body.getReader(),chunks=[];let total=0;while(true){const {done,value}=await reader.read();if(done)break;total+=value.byteLength;if(total>20*1024*1024){await reader.cancel();throw Error('Slika je prevelika.');}chunks.push(value);}
     if(token!==epoch)return;const ext={'image/jpeg':'jpg','image/png':'png','image/webp':'webp'}[type];original=new File(chunks,'medij-kopija.'+ext,{type});setFile(original);const loading=load(original);token=epoch;await loading;if(token!==epoch)return;if(!canvas)throw Error('Slika se ne može obraditi.');input.scrollIntoView({block:'center',behavior:'smooth'});status.textContent='Uređujete novu kopiju; postojeći medij ostaje nepromijenjen.';
   }catch(e){if(token===epoch){tools.hidden=false;status.textContent=e.message;}}finally{button.disabled=false;lock(false);}
 }));input.form.addEventListener('submit',e=>{if(busy){e.preventDefault();status.textContent='Pričekajte završetak obrade slike.';}});
 async function transform(mode){if(!canvas||busy)return;lock(true);const token=epoch;try{const next=document.createElement('canvas'),w=canvas.width,h=canvas.height,size=Math.min(w,h);next.width=mode==='rotate'?h:mode==='crop'?size:mode==='half'?Math.max(1,Math.round(w/2)):w;next.height=mode==='rotate'?w:mode==='crop'?size:mode==='half'?Math.max(1,Math.round(h/2)):h;const ctx=next.getContext('2d');if(mode==='rotate'){ctx.translate(h,0);ctx.rotate(Math.PI/2);ctx.drawImage(canvas,0,0);}else if(mode==='flip'){ctx.translate(w,0);ctx.scale(-1,1);ctx.drawImage(canvas,0,0);}else if(mode==='flip-vertical'){ctx.translate(0,h);ctx.scale(1,-1);ctx.drawImage(canvas,0,0);}else if(mode==='half'){ctx.imageSmoothingQuality='high';ctx.drawImage(canvas,0,0,next.width,next.height);}else ctx.drawImage(canvas,(w-size)/2,(h-size)/2,size,size,0,0,size,size);const blob=await new Promise(resolve=>next.toBlob(resolve,'image/png'));if(token!==epoch)return;if(!blob||blob.size>20*1024*1024)throw Error('Obrađena slika prelazi dopuštenu veličinu.');const file=new File([blob],original.name.replace(/\.[^.]+$/,'')+'-brendy.png',{type:'image/png'});setFile(file);canvas=next;show(file);checkpoint(file);status.textContent='Pripremljena nova PNG datoteka za učitavanje.';}catch(e){status.textContent=e.message;}finally{lock(false);}}
 async function step(delta){if(busy||cursor+delta<0||cursor+delta>=history.length)return;lock(true);const target=cursor+delta,file=history[target];try{await load(file,false);if(!canvas)throw Error('Korak povijesti nije moguće učitati.');setFile(file);cursor=target;status.textContent='Korak '+(cursor+1)+' / '+history.length+'; izvor ostaje nepromijenjen.';}catch(e){status.textContent=e.message;}finally{lock(false);}}
 if(undo)undo.onclick=()=>step(-1);if(redo)redo.onclick=()=>step(1);syncHistory();
 tools.querySelector('[data-image-rotate]').onclick=()=>transform('rotate');tools.querySelector('[data-image-flip]').onclick=()=>transform('flip');tools.querySelector('[data-image-crop]').onclick=()=>transform('crop');const vertical=tools.querySelector('[data-image-flip-vertical]'),half=tools.querySelector('[data-image-half]');if(vertical)vertical.onclick=()=>transform('flip-vertical');if(half)half.onclick=()=>transform('half');tools.querySelector('[data-image-reset]').onclick=()=>{if(original&&!busy){setFile(original);load(original);}};
})();
