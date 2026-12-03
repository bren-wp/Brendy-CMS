(function (window, document) {
    'use strict';
    // Blokovi se sastavljaju DOM metodama. Korisnički tekst nikad nije HTML.
    const fields = Object.freeze({
        heading:['text','level'], paragraph:['text'], image:['text','extra','url'],
        button:['text','url'], section:['text','extra'], container:['text'],
        columns:['text','extra'], spacer:['size'], divider:[], faq:['text','extra'],
        table:['text','extra'], cta:['text','extra','url']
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
            if (typeof window.editorInsertHtml!=='function' || !window.editorInsertHtml(html)) {status.textContent=panel.dataset.unavailable;return;}
            status.textContent=panel.dataset.inserted;
        });
        update();
    }
    if (document.readyState==='loading') document.addEventListener('DOMContentLoaded',init,{once:true}); else init();
})(window,document);
