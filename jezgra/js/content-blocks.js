(function () {
    'use strict';
    // Nadogradnja samo poznatih struktura nakon serverske sanitizacije.
    // Nema korisničkog JavaScripta, HTML stringova ni vanjskih servisa.
    function button(label, action) {
        const b=document.createElement('button');b.type='button';b.textContent=label;b.addEventListener('click',action);return b;
    }
    function init() {
        const hr=document.documentElement.lang.toLowerCase().startsWith('hr');
        const labels=hr?{prev:'Prethodno',next:'Sljedeće',close:'Zatvori',days:'d',ended:'Završeno'}:
            {prev:'Previous',next:'Next',close:'Close',days:'d',ended:'Ended'};
        document.querySelectorAll('.brendy-block-slider').forEach(section=>{
            const track=section.querySelector(':scope > .brendy-block-slider-track');
            if(!track || track.children.length<2)return;
            let index=0;
            const items=Array.from(track.children);
            const controls=document.createElement('div');controls.className='brendy-block-controls';
            const move=delta=>{index=Math.max(0,Math.min(items.length-1,index+delta));track.scrollTo({left:items[index].offsetLeft-track.offsetLeft,behavior:'auto'});};
            controls.append(button(labels.prev,()=>move(-1)),button(labels.next,()=>move(1)));section.append(controls);
        });
        document.querySelectorAll('.brendy-block-tabs').forEach(section=>{
            const items=Array.from(section.children).filter(el=>el.classList.contains('brendy-block-tab'));
            if(items.length<2 || items.length>8 || items.some(el=>!el.querySelector(':scope > h4')))return;
            const bar=document.createElement('div');bar.className='brendy-block-controls';bar.setAttribute('role','tablist');
            const buttons=[];
            function activate(index,focus) {
                items.forEach((item,i)=>{item.hidden=i!==index;buttons[i].setAttribute('aria-selected',String(i===index));buttons[i].tabIndex=i===index?0:-1;});
                if(focus)buttons[index].focus();
            }
            items.forEach((item,i)=>{
                const b=button(item.querySelector(':scope > h4').textContent,()=>activate(i,false));
                b.setAttribute('role','tab');item.setAttribute('role','tabpanel');
                b.addEventListener('keydown',e=>{let next=i;if(e.key==='ArrowRight')next=(i+1)%items.length;else if(e.key==='ArrowLeft')next=(i+items.length-1)%items.length;else if(e.key==='Home')next=0;else if(e.key==='End')next=items.length-1;else return;e.preventDefault();activate(next,true);});
                buttons.push(b);bar.append(b);
            });
            section.insertBefore(bar,items[0]);activate(0,false);
        });
        document.querySelectorAll('details.brendy-block-modal').forEach(details=>{
            if(typeof HTMLDialogElement==='undefined' || typeof HTMLDialogElement.prototype.showModal!=='function')return;
            const summary=details.querySelector(':scope > summary');if(!summary)return;
            const dialog=document.createElement('dialog');dialog.className='brendy-block-dialog';
            dialog.setAttribute('aria-label',summary.textContent);
            const close=button(labels.close,()=>dialog.close());
            for(const child of Array.from(details.children))if(child!==summary)dialog.append(child.cloneNode(true));
            dialog.append(close);details.after(dialog);
            summary.addEventListener('click',event=>{event.preventDefault();if(!dialog.open)dialog.showModal();});
            dialog.addEventListener('close',()=>summary.focus());
        });
        document.querySelectorAll('.brendy-block-map').forEach(section=>{
            const link=section.querySelector(':scope > a.brendy-map-link');if(!link)return;
            let address;try{address=new URL(link.getAttribute('href'));}catch(error){return;}
            if(address.origin!=='https://www.openstreetmap.org'||address.pathname!=='/'||address.username||address.password)return;
            const lat=Number(address.searchParams.get('mlat')),lon=Number(address.searchParams.get('mlon'));
            if(!address.searchParams.has('mlat')||!address.searchParams.has('mlon')||!Number.isFinite(lat)||!Number.isFinite(lon)||Math.abs(lat)>85||Math.abs(lon)>180)return;
            const control=button(hr?'Učitaj vanjsku kartu':'Load external map',()=>{
                const frame=document.createElement('iframe');const url=new URL('https://www.openstreetmap.org/export/embed.html');
                url.searchParams.set('bbox',[Math.max(-180,lon-.008),Math.max(-85,lat-.005),Math.min(180,lon+.008),Math.min(85,lat+.005)].join(','));
                url.searchParams.set('layer','mapnik');url.searchParams.set('marker',lat+','+lon);
                frame.title=link.textContent;frame.referrerPolicy='no-referrer';frame.setAttribute('sandbox','allow-scripts allow-same-origin');frame.src=url.href;
                frame.className='brendy-map-frame';control.replaceWith(frame);
            });section.append(control);
        });
        const timers=[];
        document.querySelectorAll('.brendy-block-countdown > time[datetime]').forEach(time=>{
            const raw=time.getAttribute('datetime');if(!/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/.test(raw))return;
            const target=Date.parse(raw);if(!Number.isFinite(target))return;
            const output=document.createElement('p');output.className='brendy-block-countdown-value';time.after(output);
            timers.push({target,output});
        });
        function tick(){
            const now=Date.now();let active=false;
            for(const timer of timers){let seconds=Math.max(0,Math.ceil((timer.target-now)/1000));
                if(!seconds){timer.output.textContent=labels.ended;continue;}active=true;
                const days=Math.floor(seconds/86400);seconds%=86400;
                const format=v=>String(v).padStart(2,'0');
                timer.output.textContent=days+labels.days+' '+format(Math.floor(seconds/3600))+':'+format(Math.floor(seconds%3600/60))+':'+format(seconds%60);
            }
            if(active)window.setTimeout(tick,1000);
        }
        if(timers.length)tick();
    }
    if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init,{once:true});else init();
})();
