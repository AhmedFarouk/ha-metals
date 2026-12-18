// r7: Actual user-facing flow: privacy first, optional install invitation, opt-out and mobile CTA.
const vm=require('node:vm');
const fs=require('node:fs');
const assert=require('node:assert/strict');
const src=fs.readFileSync(__dirname+'/../public/assets/js/enhancements.js','utf8');
let passed=0;
const check=(ok,label)=>{assert.ok(ok,label);++passed;console.log('PASS '+label)};
function boot({locale='ar',prefs={necessary:true,analytics:false,notifications:false},persist=new Map(),session=new Map(),standalone=false,nativeOffer=null}={}){
  const els=new Map(),listeners={};
  function node(key){
    if(!els.has(key))els.set(key,{key,hidden:true,checked:false,disabled:false,textContent:'',events:{},focus(){},classList:{add(){},remove(){}},
      getAttribute(k){return key==='manifest'&&k==='href'?'/metals/manifest.webmanifest?lang='+locale:null;},
      addEventListener(type,fn){this.events[type]=fn},querySelector(selector){return node(selector)}});
    return els.get(key);
  }
  // HTML has hidden dialogs and a hidden retry button on initial load.
  node('[data-hm-install-modal]').hidden=true;node('[data-hm-consent]').hidden=true;
  const doc={documentElement:{lang:locale},activeElement:null,hidden:false,
    querySelector(s){return s==='link[rel="manifest"]'?node('manifest'):node(s)},
    querySelectorAll(s){if(s==='[data-hm-install]')return [node('navButton'),node('mobileButton')];return [];},
    addEventListener(name,fn){listeners['document:'+name]=fn}};
  const window={__hm5InstallEvent:nativeOffer,matchMedia:()=>({matches:standalone}),isSecureContext:true,
    addEventListener(n,fn){listeners[n]=fn},dispatchEvent(){}};
  const location={href:'https://example.com/metals/ar/markets',protocol:'https:',reload(){this.reloaded=true}};
  const localStorage={getItem(k){return k==='hm5_cookie_choice'?(prefs?JSON.stringify(prefs):null):persist.get(k)||null},
    setItem(k,v){if(k==='hm5_cookie_choice')prefs=JSON.parse(v);else persist.set(k,v)},removeItem(k){persist.delete(k)}};
  const sessionStorage={getItem:k=>session.get(k)||null,setItem:(k,v)=>session.set(k,v)};
  const notification={permission:'default',requestPermission:async()=>{throw Error('Unexpected notification prompt')}};
  const nav={userAgent:'Android'};
  vm.runInNewContext(src,{document:doc,window,location,localStorage,sessionStorage,Notification:notification,navigator:nav,
    Date,URL,Event:class{constructor(type){this.type=type;}}},{timeout:3000});
  async function click(key){assert.equal(typeof node(key).events.click,'function',key+' must have click listener');await node(key).events.click()}
  return {node,click,els,persist,session,listeners,window,location};
}
(async()=>{
  let s=boot();
  check(!s.node('[data-hm-install-modal]').hidden&&s.node('[data-hm-install-intro]').hidden===false,
    'Returning visitor sees installation invitation automatically');
  check(s.node('[data-hm-install-retry]').hidden&&s.node('[data-hm-ios-help]').hidden,
    'Initial invitation does not display troubleshooting instructions or retry');
  check(s.session.get('hm5_install_prompt_seen_session')==='1','Invite is displayed once per browser tab session');
  await s.click('[data-hm-install-close]');
  check(s.node('[data-hm-install-modal]').hidden,'Not now closes the invitation');
  let another=boot({session:s.session});
  check(another.node('[data-hm-install-modal]').hidden,'Within same session no repeated invite on subsequent pages');
  s=boot({session:new Map(),persist:new Map()});
  s.node('[data-hm-install-never]').checked=true;
  s.node('[data-hm-install-never]').events.change();
  await s.click('[data-hm-install-close]');
  check(s.persist.get('hm5_install_prompt_optout')==='1','Do not show again persists to localStorage');
  another=boot({session:new Map(),persist:s.persist});
  check(another.node('[data-hm-install-modal]').hidden,'Saved opt-out prevents future site-open invitations');
  check(another.node('[data-hm-install-never]').checked,'Opt-out remains checked when the visitor explicitly opens manual install later');
  await another.click('navButton');
  await another.click('[data-hm-install-close]');
  check(another.persist.get('hm5_install_prompt_optout')==='1','Manual install attempt does not accidentally revoke previous opt-out');
  s=boot({prefs:null});
  check(!s.node('[data-hm-consent]').hidden&&s.node('[data-hm-install-modal]').hidden,
    'Privacy consent is shown first, without stacking two dialogs');
  await s.click('[data-hm-consent-necessary]');
  check(s.node('[data-hm-consent]').hidden&&!s.node('[data-hm-install-modal]').hidden,
    'Install invitation follows privacy decision on the same visit');
  let called=0;
  s=boot({nativeOffer:{prompt(){called++;return Promise.resolve()},userChoice:Promise.resolve({outcome:'accepted'})}});
  await s.click('[data-hm-install-start]');
  check(called===1&&s.node('[data-hm-install-modal]').hidden,
    'Invitation Install button invokes browser-native install immediately on real click');
  s=boot({standalone:true});
  check(s.node('[data-hm-install-modal]').hidden&&s.node('mobileButton').disabled,
    'Installed standalone application suppresses invitation and disables CTA');
  s=boot({locale:'en'});
  check(!s.node('[data-hm-install-modal]').hidden,'English site uses the same optional invitation');
  s=boot();await s.click('mobileButton');
  check(!s.node('[data-hm-android-help]').hidden,'Mobile CTA falls back to Android guidance when browser offers no native install');
  console.log(`ALL ${passed} r7 INSTALL INVITATION CHECKS PASSED`);
})().catch(e=>{console.error('FAIL',e);process.exitCode=1});
