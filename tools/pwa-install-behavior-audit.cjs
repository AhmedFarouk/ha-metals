// r5 functional user-gesture audit: native installation, separate user consent,
// durable preferences, browser-owned notification permission, and safe fallbacks.
const vm=require('node:vm');
const fs=require('node:fs');
const assert=require('node:assert/strict');
const source=fs.readFileSync(__dirname+'/../public/assets/js/enhancements.js','utf8');
function setup({platform='android',locale='ar',stored=null,notificationPermission='default',secure=true}={}){
  const callbacks={};const elements=new Map();
  function element(key){
    if(elements.has(key))return elements.get(key);
    const value={key,hidden:true,checked:false,disabled:false,textContent:'',events:{},classList:{add(){},remove(){}},
      addEventListener(type,fn){this.events[type]=fn;},focus(){},
      getAttribute(name){return key==='link[rel="manifest"]'&&name==='href'?'/metals/manifest.webmanifest?lang=ar':null;},
      querySelector(selector){return nodes[selector]||element(selector);}
    };
    elements.set(key,value);return value;
  }
  const nodes={
    '[data-hm-consent]':element('consent'),
    '[data-hm-install-modal]':element('install'),
    '[data-hm-analytics-opt]':element('analytics'),
    '[data-hm-notification-opt]':element('notification'),
    '[data-hm-notification-status]':element('status'),
    '[data-hm-consent-save]':element('save'),
    '[data-hm-consent-necessary]':element('necessary'),
    '[data-hm-install-close]':element('close'),
    '[data-hm-install-accept]':element('accept'),
    '[data-hm-android-help]':element('androidHelp'),
    '[data-hm-ios-help]':element('iosHelp'),
    'link[rel="manifest"]':element('link[rel="manifest"]'),
  };
  const document={documentElement:{lang:locale},hidden:false,activeElement:null,
    querySelector(selector){return nodes[selector]||null;},
    querySelectorAll(selector){if(selector==='[data-hm-install]')return [element('installButton')];if(selector==='[data-hm-consent-open]')return [element('privacyButton')];return [];},
    addEventListener(type,fn){callbacks['document:'+type]=fn;}
  };
  const storage=new Map(stored?[['hm5_cookie_choice',JSON.stringify(stored)]]:[]);
  const localStorage={getItem:k=>storage.get(k)||null,setItem:(k,v)=>storage.set(k,v)};
  const calls={prompt:0,permission:0,reload:0,events:[],notifications:0};
  const navigator={userAgent:platform==='android'?'Mozilla/5.0 (Linux; Android 16)':platform==='ios'?'Mozilla/5.0 (iPhone; CPU iPhone OS 18)':'Mozilla/5.0 (Windows NT 10.0)'};
  const window={isSecureContext:secure,matchMedia:()=>({matches:false}),
    addEventListener:(name,fn)=>callbacks[name]=fn,
    dispatchEvent:event=>{calls.events.push(event.type);},
  };
  const Notification={permission:notificationPermission,requestPermission(){calls.permission++;return Promise.resolve(Notification.permission)}};
  window.Notification=Notification;
  const location={href:'https://example.com/metals/ar/markets',protocol:'https:',reload:()=>{calls.reload++;}};
  const sandbox={document,window,navigator,Notification,location,localStorage,URL,Date,Event:class{constructor(type){this.type=type;}},console};
  vm.runInNewContext(source,sandbox,{timeout:3000});
  return {callbacks,nodes,element,calls,Notification,storage,window,click:async key=>{assert.equal(typeof element(key).events.click,'function',`${key} has click handler`);return element(key).events.click();}};
}
async function run(){
  let count=0;
  const verify=(ok,message)=>{assert.ok(ok,message);console.log('PASS '+message);count++};
  // No automatic install, notification prompts or implied analytics on first visit.
  let s=setup();
  verify(!s.element('consent').hidden,'First visit opens granular consent dialog');
  verify(s.calls.prompt===0&&s.calls.permission===0,'First visit never triggers browser-owned permissions');
  verify(s.window.HM5Privacy.analyticsAllowed()===false,'Analytics defaults to off');
  verify(s.element('analytics').checked===false&&s.element('notification').checked===false,'Optional choices default unchecked');
  s.callbacks.beforeinstallprompt({preventDefault(){},prompt(){s.calls.prompt++;return Promise.resolve();},userChoice:Promise.resolve({outcome:'accepted'})});
  await s.click('installButton');
  verify(s.calls.prompt===1&&s.element('install').hidden,'Android native install prompt starts with single explicit click, without extra site dialog');
  // Android fallback in unsupported browsers must never bypass Play Protect.
  s=setup({platform:'android',stored:{necessary:true,analytics:false}});
  await s.click('installButton');
  verify(!s.element('install').hidden&&!s.element('androidHelp').hidden,'No native prompt: safe Android home-screen instructions displayed');
  verify(s.element('accept').hidden,'No redundant install click for fallback');
  // iOS: instructions; native UI cannot be silently triggered.
  s=setup({platform:'ios'});await s.click('installButton');
  verify(!s.element('iosHelp').hidden,'iOS explains native Add to Home Screen workflow');
  // Native prompt should also work on desktop and never require cookie acceptance.
  s=setup({platform:'desktop'});s.callbacks.beforeinstallprompt({preventDefault(){},prompt(){s.calls.prompt++;return Promise.resolve();},userChoice:Promise.resolve({outcome:'dismissed'})});
  await s.click('installButton');
  verify(s.calls.prompt===1,'Native prompt works without cookies on desktop');
  // Consent options persist independently.
  s=setup();await s.click('necessary');
  let pref=JSON.parse(s.storage.get('hm5_cookie_choice'));
  verify(pref.analytics===false&&pref.notifications===false&&pref.necessary===true,'Essential-only persists refusal for both optional purposes');
  // Saved analytics choice is migrated from 5.8 (no surprise reprompt)
  s=setup({stored:{necessary:true,analytics:true,date:'2026-10-19'}});
  verify(s.window.HM5Privacy.analyticsAllowed()===true&&s.window.HM5Privacy.notificationsAllowed()===false,'Existing analytics consent is retained, notifications are opt-in');
  // User-selected analytics only must not call browser notification permission.
  s=setup();s.element('analytics').checked=true;await s.click('save');
  pref=JSON.parse(s.storage.get('hm5_cookie_choice'));
  verify(pref.analytics===true&&pref.notifications===false&&s.calls.permission===0,'Analytics-only permission never invokes notification prompt');
  // Request notifications ONLY after an explicit checkbox and save click, with granted browser permission.
  s=setup();s.element('notification').checked=true;s.Notification.permission='granted';await s.click('save');
  pref=JSON.parse(s.storage.get('hm5_cookie_choice'));
  verify(pref.notifications===true&&s.window.HM5Privacy.notificationsAllowed(),'Granted browser notification preference persists');
  s=setup();s.element('notification').checked=true;s.Notification.permission='default';
  // Simulate the permission prompt granting access within the click callback.
  s.Notification.requestPermission=()=>{s.calls.permission++;s.Notification.permission='granted';return Promise.resolve('granted');};
  await s.click('save');
  verify(s.calls.permission===1&&s.window.HM5Privacy.notificationsAllowed(),'Notification permission requested on explicit user action');
  s=setup();s.element('notification').checked=true;s.Notification.permission='denied';await s.click('save');
  verify(s.calls.permission===0&&!s.window.HM5Privacy.notificationsAllowed(),'Denied browser permission not bypassed or reprompted');
  // Withdrawal is durable even though browsers do not permit JavaScript to revoke OS permissions.
  s=setup({stored:{necessary:true,analytics:true,notifications:true},notificationPermission:'granted'});
  await s.click('necessary');
  verify(!s.window.HM5Privacy.analyticsAllowed()&&!s.window.HM5Privacy.notificationsAllowed(),'Consent withdrawal takes effect without removing essential cookies');
  console.log(`ALL ${count} PWA / PRIVACY CHECKS PASSED`);
}
run().catch(e=>{console.error('FAIL',e);process.exitCode=1;});
