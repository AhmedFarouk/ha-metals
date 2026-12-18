/* API manager: live query generation and same-origin, bounded preview. */
(function(){
'use strict';
const METRICS=['average_buy','average_sell','highest_sell'], FX=['mid','buy','sell'];
const GROUPS=['gold','silver','fx'];
function buildParams(input){
    const p=new URLSearchParams();
    p.set('country',input.country);p.set('lang',input.lang);
    const assets=[];
    for(const a of ['gold','silver']){
        const fields=METRICS.filter(v=>input[a].includes(v));
        if(fields.length){assets.push(a);p.set(a+'_purity',input[a+'_purity']);p.set(a+'_metrics',fields.join(','));}
    }
    const fx=FX.filter(v=>input.fx.includes(v));
    if(!assets.length&&!fx.length)return null;
    p.set('assets',assets.join(',')||'none');p.set('fx',fx.length?'1':'0');
    if(fx.length)p.set('fx_fields',fx.join(','));
    return p;
}
function embedCode(widget,params){
    const escape=v=>String(v).replace(/&/g,'&amp;').replace(/"/g,'&quot;').replace(/</g,'&lt;').replace(/>/g,'&gt;');
    const attrs=Array.from(params,([k,v])=>'data-'+k.replace(/_/g,'-')+'="'+escape(v)+'"');
    return '<script async src="'+escape(widget)+'" '+attrs.join(' ')+'></script>';
}
if(typeof module!=='undefined'&&module.exports){module.exports={buildParams,embedCode};return;}
const root=document.getElementById('api-manager');if(!root)return;
const ar=root.dataset.ui!=='en',t=(a,b)=>ar?a:b,form=document.getElementById('api-form');
const el=id=>document.getElementById(id), status=el('api-test-status'),json=el('api-json');
const url=el('api-url'),embed=el('api-embed'),test=el('api-test'),open=el('api-open'),save=el('api-save');
let params=null,controller=null,sequence=0;
const choices=g=>Array.from(form.querySelectorAll('input[name="'+g+'_fields[]"]:checked'),e=>e.value);
function values(){
    return {country:form.elements.country.value,lang:form.elements.lang.value,
        gold_purity:form.elements.gold_purity.value,silver_purity:form.elements.silver_purity.value,
        gold:choices('gold'),silver:choices('silver'),fx:choices('fx')};
}
function cancelPreview(){
    sequence++;if(controller)controller.abort();controller=null;
    json.hidden=true;json.textContent='';status.textContent=t('اضغط اختبار الاستجابة الحية.','Test the live response.');
}
function render(){
    cancelPreview();
    const v=values();params=buildParams(v);
    const count=GROUPS.reduce((n,g)=>n+v[g].length,0);
    el('api-selection').textContent=count?t('الحقول المختارة: ','Selected fields: ')+count:t('اختر سعرًا واحدًا على الأقل.','Select at least one price.');
    url.value=params?root.dataset.endpoint+'?'+params.toString():'';
    embed.value=params?embedCode(root.dataset.widget,params):'';
    open.hidden=!params;if(params)open.href=url.value;else open.removeAttribute('href');
    test.disabled=!params;save.disabled=!params||save.dataset.unavailable==='1';
    root.querySelectorAll('[data-copy="api-url"],[data-copy="api-embed"]').forEach(b=>b.disabled=!params);
}
form.addEventListener('change',e=>{
    if(e.target.name==='country'){
        const opt=e.target.selectedOptions[0];form.elements.gold_purity.value=opt.dataset.gold;form.elements.silver_purity.value=opt.dataset.silver;
    }
    if(e.target.name==='country'||e.target.name==='lang'||e.target.name.endsWith('_purity')||e.target.name.endsWith('_fields[]'))render();
});
root.querySelectorAll('[data-fields]').forEach(b=>b.addEventListener('click',()=>{
    for(const g of GROUPS)form.querySelectorAll('input[name="'+g+'_fields[]"]').forEach(e=>e.checked=b.dataset.fields==='all');render();
}));
form.addEventListener('submit',e=>{if(!params){e.preventDefault();render();}});
root.querySelectorAll('[data-delete]').forEach(f=>f.addEventListener('submit',e=>{if(!window.confirm(t('سيتم إيقاف الرابط المُدار نهائيًا. هل تريد حذفه؟','This managed URL will stop working permanently. Delete it?')))e.preventDefault();}));
root.querySelectorAll('[data-copy]').forEach(b=>b.addEventListener('click',async()=>{
    const input=el(b.dataset.copy);if(!input||!input.value)return;
    const original=b.textContent;
    try{if(!navigator.clipboard)throw Error('clipboard');await navigator.clipboard.writeText(input.value);b.textContent=t('تم النسخ','Copied');}
    catch(e){input.focus();input.select();try{if(!document.execCommand('copy'))throw Error('copy');b.textContent=t('تم النسخ','Copied');}catch(e){b.textContent=t('حدّد وانسخ يدويًا','Select and copy manually');}}
    setTimeout(()=>b.textContent=original,1800);
}));
test.addEventListener('click',async()=>{
    if(!params)return;
    cancelPreview();const run=sequence;controller=new AbortController();const current=controller;
    test.disabled=true;status.textContent=t('جاري الاتصال بالـAPI…','Calling the API…');
    const started=performance.now(),timeout=setTimeout(()=>current.abort(),45000);
    try{
        const r=await fetch(root.dataset.local+'?'+params.toString(),{cache:'no-store',credentials:'omit',signal:current.signal});
        const data=await r.json();if(run!==sequence)return;
        json.textContent=JSON.stringify(data,null,2);json.hidden=false;
        const prices=Object.values(data.metals||{}).flatMap(m=>Object.values(m.prices||{}));
        if(params.get('fx')==='1')for(const k of (params.get('fx_fields')||'').split(','))prices.push(data.official_fx?.[k]??null);
        const missing=prices.filter(x=>x===null||x===undefined).length;
        status.textContent='HTTP '+r.status+' · '+Math.round(performance.now()-started)+' ms'+(r.ok&&data.ok?(missing?' · '+t('قيم غير متاحة: ','Unavailable values: ')+missing:' · '+t('استجابة ناجحة','Successful response')):' · '+t('فشل الطلب','Request failed'));
    }catch(e){if(run===sequence)status.textContent=t('تعذر الاتصال أو انتهت مهلة الطلب.','Connection failed or timed out.');}
    finally{clearTimeout(timeout);if(run===sequence){controller=null;test.disabled=!params;}}
});
render();
})();
