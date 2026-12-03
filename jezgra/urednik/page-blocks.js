(function (window, document) {
    'use strict';
    // Blokovi se sastavljaju DOM metodama. Korisnički tekst nikad nije HTML.
    const fields = Object.freeze({
        heading:['text','level'], paragraph:['text'], image:['text','extra','url'],
        button:['text','url'], section:['text','extra'], container:['text'],
        columns:['text','extra'], spacer:['size'], divider:[], faq:['text','extra'],
        table:['text','extra'], cta:['text','extra','url'],
        'icon':["text","size"],
        'gallery':["text","extra"],
        'document':["text","url"],
        'services':["text","extra"],
        'pricing':["text","extra","url"],
        'team':["text","extra","url"],
        'testimonials':["text","extra"],
        'partners':["text","extra"],
        'accordion':["text","extra"],
        'contact-details':["text","extra"],
        'social-links':["text","extra"],
        'opening-hours':["text","extra"],
        'statistics':["text","extra"],
        'timeline':["text","extra"],
        'portfolio':["text","extra","url"],
        slider:['text','extra'], video:['text','url'], audio:['text','url'],
        tabs:['text','extra'], modal:['text','extra'], countdown:['text','extra'],
        posts:['text'], categories:['text'], 'related-content':['text'], breadcrumb:['text'], search:['text'], map:['text','extra'], 'contact-form':['text']
    });
    function node(tag, text, className) {
        const element = document.createElement(tag);
        if (typeof text === 'string') element.textContent = text;
        if (className) element.className = className;
        return element;
    }
    function url(value, image) {
        if (typeof value !== 'string') return null;
        const clean = value.trim();
        if (!clean || clean.length > 2048 || /[\u0000-\u0020\u007f\\]/.test(clean) || clean.startsWith('//')) return null;
        if (!image && clean.startsWith('#')) return clean;
        // Dekodirani početak ne smije sakriti shemu ili kontrolni znak.
        let decoded;
        try { decoded = decodeURIComponent(clean); } catch (error) { return null; }
        if (/^[\u0000-\u0020]|[\u0000-\u001f\u007f\\]/.test(decoded) || decoded.startsWith('//')) return null;
        const scheme = decoded.match(/^([a-z][a-z0-9+.-]*):/i);
        if (scheme) {
            if (!/^https?:\/\//i.test(clean)) return null;
            try {
                const parsed = new URL(clean);
                if (!['http:','https:'].includes(parsed.protocol) || !parsed.hostname || parsed.username || parsed.password) return null;
            } catch (error) { return null; }
        } else if (decoded.split(/[\/?#]/,1)[0].includes(':')) return null;
        return clean;
    }
    // Dodatni blokovi ostaju običan, siguran HTML, bez izvršnog sadržaja.
    function buildAdditional(type, values, text, extra) {
        const card = (tag, cls, title, body) => {
            if (!title || !body) return null;
            const element=node(tag,null,cls);
            element.append(node('h3',title),node('p',body));
            return element;
        };
        function pairs(value, limit=20) {
            const lines=value.split(/\r?\n/).map(line=>line.split('|').map(v=>v.trim()));
            return value && lines.length<=limit && lines.every(row=>row.length===2 && row.every(Boolean)) ? lines : null;
        }
        function links(value,cls,title) {
            const rows=pairs(value);
            if (!rows) return null;
            const el=node('section',null,cls), list=node('ul');
            if (title) el.append(node('h3',title));
            for (const [label,address] of rows) {
                const target=url(address,false); if (!target) return null;
                const a=node('a',label); a.setAttribute('href',target);
                const li=node('li'); li.append(a); list.append(li);
            }
            el.append(list); return el;
        }
        function image(address,alt) {
            const target=url(address,true); if (!target || !alt) return null;
            const img=node('img'); img.setAttribute('src',target); img.setAttribute('alt',alt);
            img.setAttribute('loading','lazy'); img.setAttribute('decoding','async'); return img;
        }
        let el;
        switch(type) {
            case 'icon': {
                const icons={'star':'★','check':'✓','heart':'♥','info':'ℹ','arrow':'➜'};
                if (!Object.prototype.hasOwnProperty.call(icons,text) || !['small','medium','large'].includes(values.size)) return null;
                el=node('span',icons[text],'brendy-block-icon brendy-block-icon-'+values.size);
                el.setAttribute('aria-hidden','true'); return el;
            }
            case 'slider':
            case 'gallery': {
                const rows=pairs(extra,12); if (!rows) return null;
                el=node('section',null,type==='slider'?'brendy-block-slider':'brendy-block-gallery');
                if(text) el.append(node('h3',text));
                const grid=node('div',null,type==='slider'?'brendy-block-slider-track':'brendy-block-gallery-grid');
                for (const [alt,address] of rows) {
                    const img=image(address,alt); if(!img) return null;
                    const fig=node('figure'); fig.append(img,node('figcaption',alt)); grid.append(fig);
                }
                el.append(grid); return el;
            }
            case 'video':
            case 'audio': {
                const src=url(values.url,true);
                // Media files are loaded by the browser, never fetched by the server.
                if (!src || !text || src.startsWith('#')) return null;
                el=node('figure',null,'brendy-block-media');
                const media=node(type); media.setAttribute('src',src);
                media.setAttribute('controls',''); media.setAttribute('preload','none');
                if(type==='video') media.setAttribute('playsinline','');
                const fallback=node('a',text);fallback.setAttribute('href',src);
                media.append(fallback);el.append(media,node('figcaption',text));return el;
            }
            case 'tabs': {
                const rows=pairs(extra,8); if(!rows) return null;
                el=node('section',null,'brendy-block-tabs');
                if(text)el.append(node('h3',text));
                for(const [label,body] of rows){
                    const item=node('section',null,'brendy-block-tab');
                    item.append(node('h4',label),node('p',body));el.append(item);
                }
                return el;
            }
            case 'modal':
                if(!text||!extra)return null;
                el=node('details',null,'brendy-block-modal');el.append(node('summary',text),node('p',extra));return el;
            case 'countdown': {
                if(!text||!/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/.test(extra))return null;
                const date=new Date(extra);
                if(!Number.isFinite(date.getTime()) || date.toISOString().replace('.000Z','Z')!==extra)return null;
                el=node('section',null,'brendy-block-countdown');el.append(node('h3',text));
                const time=node('time',extra);time.setAttribute('datetime',extra);el.append(time);return el;
            }
            case 'map': {
                if(!text)return null;
                const m=extra.match(/^(-?\d{1,3}(?:\.\d{1,7})?)\s*,\s*(-?\d{1,3}(?:\.\d{1,7})?)$/);
                if(!m)return null;
                const lat=Number(m[1]),lon=Number(m[2]);
                if(!Number.isFinite(lat)||!Number.isFinite(lon)||Math.abs(lat)>85||Math.abs(lon)>180)return null;
                el=node('section',null,'brendy-block-map');el.append(node('h3',text));
                const a=node('a',text,'brendy-map-link');
                a.setAttribute('href','https://www.openstreetmap.org/?mlat='+lat+'&mlon='+lon+'#map=16/'+lat+'/'+lon);
                a.setAttribute('target','_blank');a.setAttribute('rel','noopener noreferrer');el.append(a);return el;
            }
            case 'posts':
            case 'categories':
            case 'related-content':
            case 'breadcrumb':
            case 'search':
            case 'contact-form':
                if(!text)return null;
                el=node('section',null,'brendy-dynamic-block brendy-dynamic-'+type);
                el.append(node('h3',text));return el;
            case 'document': {
                const target=url(values.url,false); if(!target||!text) return null;
                el=node('a',text,'brendy-block-document'); el.setAttribute('href',target); return el;
            }
            case 'services': return card('section','brendy-block-service',text,extra);
            case 'pricing': {
                if(!text||!extra) return null;
                el=node('section',null,'brendy-block-pricing'); el.append(node('h3',text),node('p',extra,'brendy-block-price'));
                if(values.url) {const target=url(values.url,false); if(!target) return null; const a=node('a',text,'brendy-content-button');a.setAttribute('href',target);el.append(a);}
                return el;
            }
            case 'team': {
                el=card('section','brendy-block-team',text,extra); if(!el) return null;
                if(values.url) {const img=image(values.url,text);if(!img)return null;el.prepend(img);} return el;
            }
            case 'testimonials':
                if(!text||!extra)return null; el=node('figure',null,'brendy-block-testimonial');el.append(node('blockquote',extra),node('figcaption',text));return el;
            case 'partners': return links(extra,'brendy-block-partners',text);
            case 'accordion':
                if(!text||!extra)return null;el=node('details',null,'brendy-block-accordion');el.append(node('summary',text),node('p',extra));return el;
            case 'contact-details':
                return card('section','brendy-block-contact',text,extra);
            case 'social-links': return links(extra,'brendy-block-social',text);
            case 'opening-hours':
            case 'statistics':
            case 'timeline': {
                const rows=pairs(extra);if(!text||!rows)return null;
                el=node('section',null,'brendy-block-'+type);el.append(node('h3',text));
                const list=node(type==='timeline'?'ol':'ul');
                for(const [label,value] of rows){const li=node('li');li.append(node('strong',label),node('span',' — '+value));list.append(li);}
                el.append(list);return el;
            }
            case 'portfolio':
                el=card('article','brendy-block-portfolio',text,extra);if(!el)return null;
                if(values.url){const img=image(values.url,text);if(!img)return null;el.prepend(img);}return el;
        }
        return null;
    }
    function build(type, values) {
        if (!Object.prototype.hasOwnProperty.call(fields,type) || !values || typeof values !== 'object') return null;
        const text = typeof values.text === 'string' ? values.text.trim() : '';
        const extra = typeof values.extra === 'string' ? values.extra.trim() : '';
        if (text.length > 4000 || extra.length > 4000) return null;
        let el;
        const link = function(label, address) {
            const target = url(address,false);
            if (!label || !target) return null;
            const a = node('a',label,'brendy-content-button');
            a.setAttribute('href',target);
            return a;
        };
        switch (type) {
            case 'heading':
                if (!text || !['2','3','4'].includes(values.level)) return null;
                el=node('h'+values.level,text); break;
            case 'paragraph':
                if (!text) return null; el=node('p',text); break;
            case 'image': {
                const src=url(values.url,true);
                if (!src || !text) return null;
                el=node('figure',null,'brendy-editor-image');
                const img=node('img'); img.setAttribute('src',src); img.setAttribute('alt',text);
                img.setAttribute('loading','lazy'); img.setAttribute('decoding','async'); el.append(img);
                if (extra) el.append(node('figcaption',extra)); break;
            }
            case 'button':
                el=link(text,values.url); break;
            case 'section':
                if (!text || !extra) return null;
                el=node('section',null,'brendy-block-section'); el.append(node('h2',text),node('p',extra)); break;
            case 'container':
                if (!text) return null; el=node('div',null,'brendy-block-container'); el.append(node('p',text)); break;
            case 'columns':
                if (!text || !extra) return null;
                el=node('div',null,'brendy-block-columns');
                el.append(node('p',text),node('p',extra)); break;
            case 'spacer':
                if (!['small','medium','large'].includes(values.size)) return null;
                el=node('div','\u00a0','brendy-block-spacer brendy-block-spacer-'+values.size); el.setAttribute('aria-hidden','true'); break;
            case 'divider': el=node('hr'); break;
            case 'faq':
                if (!text || !extra) return null;
                el=node('div',null,'brendy-block-faq'); el.append(node('h3',text),node('p',extra)); break;
            case 'table': {
                const heads=text.split('|').map(v=>v.trim());
                const rows=extra.split(/\r?\n/).map(line=>line.split('|').map(v=>v.trim()));
                if (heads.length!==2 || heads.some(v=>!v) || !extra || rows.length>30 || rows.some(r=>r.length!==2 || r.some(v=>!v))) return null;
                el=node('table',null,'brendy-block-table'); const thead=node('thead'), tr=node('tr'), body=node('tbody');
                heads.forEach(v=>{const th=node('th',v);th.setAttribute('scope','col');tr.append(th);}); thead.append(tr);
                rows.forEach(row=>{const r=node('tr');row.forEach(v=>r.append(node('td',v)));body.append(r);}); el.append(thead,body); break;
            }
            case 'cta': {
                const a=link(extra,values.url);
                if (!text || !a) return null;
                el=node('aside',null,'brendy-content-callout'); el.append(node('h2',text),a); break;
            }
        }
        if (!el) el=buildAdditional(type,values,text,extra);
        return el ? el.outerHTML : null;
    }
    function init() {
        const panel=document.getElementById('brendy-block-builder');
        if (!panel) return;
        const select=panel.querySelector('#brendy-block-type');
        const status=panel.querySelector('#brendy-block-status');
        const control=panel.querySelector('#brendy-block-insert');
        function update() {
            const active=fields[select.value] || [];
            panel.querySelectorAll('[data-block-field]').forEach(group=>{group.hidden=!active.includes(group.dataset.blockField);});
            panel.querySelectorAll('[data-block-help]').forEach(group=>{group.hidden=group.dataset.blockHelp!==select.value;});
            status.textContent='';
        }
        select.addEventListener('change',update);
        control.addEventListener('click',function() {
            const values={};
            (fields[select.value] || []).forEach(key=>{values[key]=panel.querySelector('#brendy-block-'+key).value;});
            const html=build(select.value,values);
            if (!html) {status.textContent=panel.dataset.invalid;return;}
            if (control.dataset.queue==='1') {
                if (!window.BrendyLayout || !window.BrendyLayout.add(select.value,html)) {status.textContent=panel.dataset.unavailable;return;}
            } else if (typeof window.editorInsertHtml!=='function' || !window.editorInsertHtml(html)) {status.textContent=panel.dataset.unavailable;return;}
            status.textContent=panel.dataset.inserted;
        });
        const queue=panel.querySelector('#brendy-block-queue');
        if(queue)queue.addEventListener('click',function(){control.dataset.queue='1';try{control.click();}finally{delete control.dataset.queue;}});
        update();
    }
    if (document.readyState==='loading') document.addEventListener('DOMContentLoaded',init,{once:true}); else init();
})(window,document);
