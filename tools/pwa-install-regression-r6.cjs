// Regression coverage for the previously working v5.8 browser install flow.
const vm=require('node:vm');
const fs=require('node:fs');
const assert=require('node:assert/strict');
const source=fs.readFileSync(__dirname+'/../public/assets/js/enhancements.js','utf8');
const php=fs.readFileSync(__dirname+'/../app/Core/SiteEnhancements.php','utf8');
let passed=0;
function ok(condition,message){assert.ok(condition,message);passed++;console.log('PASS '+message);}
function setup({platform='android',initialOffer=null}={}){
  const listeners={};const els={};
  const node=key=>els[key]||(els[key]={hidden:true,disabled:false,checked:false,textContent:'',events:{},
    focus(){},addEventListener(type,fn){this.events[type]=fn;},
    classList:{add(){},remove(){}},getAttribute(name){return key==='manifest'&&name==='href'?'/metals/manifest.webmanifest?lang=ar':null},
    querySelector(selector){return node(selector);}});
  const doc={documentElement:{lang:'ar'},activeElement:null,hidden:false,
    querySelector(sel){return sel==='link[rel="manifest"]'?node('manifest'):node(sel)},
    querySelectorAll(sel){if(sel==='[data-hm-install]')return [node('installBtn')];return [];},
    addEventListener(name,cb){listeners['doc:'+name]=cb;}};
  let promptCount=0, permissionCount=0;
  const win={isSecureContext:true,__hm5InstallEvent:initialOffer,matchMedia:()=>({matches:false}),
    addEventListener(type,cb){listeners[type]=cb},dispatchEvent(){}};
  const notify={permission:'default',requestPermission(){permissionCount++;return Promise.resolve('granted')}};
  const nav={userAgent:platform==='android'?'Android':platform==='ios'?'iPhone':'Windows NT'};
  const ls={getItem(){return null},setItem(){}};
  const location={href:'https://example.test/metals/ar/markets',protocol:'https:',reload(){}};
  vm.runInNewContext(source,{window:win,document:doc,navigator:nav,Notification:notify,localStorage:ls,location,Date,URL,
    Event:class{constructor(type){this.type=type;}}}, {timeout:2000});
  return {node,win,listeners,press:async(key)=>{const fn=node(key).events.click;assert.equal(typeof fn,'function');await fn();},
    offer:()=>({preventDefault(){},prompt(){promptCount++;return Promise.resolve()},userChoice:Promise.resolve({outcome:'accepted'})}),
    get promptCount(){return promptCount},get permissionCount(){return permissionCount}};
}
(async()=>{
  ok(php.includes('window.__hm5InstallEvent=event')&&php.includes('beforeinstallprompt'), 'Early install event capture is injected before deferred JS');
  ok(php.includes('data-hm-install-retry')&&php.includes('data-hm-install-ready'),'Accessible retry control included only for later native offers');
  for(const platform of ['android','desktop']){
    const s=setup({platform,initialOffer:{preventDefault(){},prompt(){s._count=(s._count||0)+1;return Promise.resolve()},userChoice:Promise.resolve({outcome:'accepted'})}});
    await s.press('installBtn');
    ok(s._count===1&&s.node('[data-hm-install-modal]').hidden,`${platform}: head-captured install offer opens native UI on first click without custom dialog`);
    ok(s.permissionCount===0,`${platform}: install action does not ask for push permissions`);
  }
  {
    const s=setup({platform:'android'});const e=s.offer();s.listeners.beforeinstallprompt(e);
    await s.press('installBtn');
    ok(s.promptCount===1&&s.node('[data-hm-install-modal]').hidden,'Android: late event opens native install UI directly');
  }
  {
    const s=setup({platform:'desktop'});
    await s.press('installBtn');
    ok(!s.node('[data-hm-install-modal]').hidden,'No eligible native event: fallback explains browser limitations');
    ok(s.node('[data-hm-install-retry]').hidden,'Retry remains hidden until browser actually becomes installable');
    s.listeners.beforeinstallprompt(s.offer());
    ok(!s.node('[data-hm-install-retry]').hidden&&!s.node('[data-hm-install-ready]').hidden,'Late browser offer updates open fallback with native retry');
    await s.press('[data-hm-install-retry]');
    ok(s.promptCount===1&&s.node('[data-hm-install-modal]').hidden,'Explicit retry invokes the native install UI');
    s.listeners.appinstalled();
    ok(s.node('installBtn').disabled,'App-installed event updates install button state');
  }
  {
    const s=setup({platform:'ios'});await s.press('installBtn');
    ok(!s.node('[data-hm-ios-help]').hidden&&s.promptCount===0,'iOS: no unsupported programmatic app installation');
  }
  console.log(`ALL ${passed} PWA REGRESSION CHECKS PASSED`);
})().catch(e=>{console.error('FAIL',e);process.exitCode=1});
