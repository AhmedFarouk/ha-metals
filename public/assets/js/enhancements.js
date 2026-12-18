(()=>{
  'use strict';
  const $=(selector,root=document)=>root.querySelector(selector);
  const all=(selector,root=document)=>[...root.querySelectorAll(selector)];
  const consent=$('[data-hm-consent]');
  const install=$('[data-hm-install-modal]');
  const analyticsOption=$('[data-hm-analytics-opt]');
  const notificationOption=$('[data-hm-notification-opt]');
  const notificationStatus=$('[data-hm-notification-status]');
  const installIntro=$('[data-hm-install-intro]',install);
  const installIntroActions=$('[data-hm-install-intro-actions]',install);
  const installNever=$('[data-hm-install-never]',install);
  const installSuppressionKey='hm5_install_prompt_optout';
  const installSeenKey='hm5_install_prompt_seen_session';
  const choiceKey='hm5_cookie_choice'; // Retain consent from versions 5.7/5.8.
  const locale=document.documentElement.lang==='ar'?'ar':'en';
  const isAndroid=/android/i.test(navigator.userAgent);
  const isIOS=/iphone|ipad|ipod/i.test(navigator.userAgent);
  let pendingInstall=window.__hm5InstallEvent||null;
  const manifest=$('link[rel="manifest"]');
  const manifestUrl=new URL(manifest?.getAttribute('href')||'manifest.webmanifest',location.href);
  const appRoot=manifestUrl.pathname.replace(/manifest\.webmanifest.*$/,'');
  const standalone=()=>window.matchMedia('(display-mode: standalone)').matches||navigator.standalone===true;
  const notificationPermission=()=>{
    if(!window.isSecureContext||!('Notification' in window)||typeof Notification.requestPermission!=='function')return 'unsupported';
    return Notification.permission;
  };
  const readChoice=()=>{
    try {
      const data=JSON.parse(localStorage.getItem(choiceKey)||'null');
      return data&&data.necessary===true ? {
        necessary:true,analytics:data.analytics===true,notifications:data.notifications===true,
        date:data.date||null,version:Number(data.version||1)
      }:null;
    }catch(_){return null;}
  };
  window.HM5Privacy={
    analyticsAllowed:()=>readChoice()?.analytics===true,
    notificationsAllowed:()=>readChoice()?.notifications===true&&notificationPermission()==='granted',
    preferences:()=>readChoice()
  };
  function modalShow(el,selector){
    if(!el)return;
    el.hidden=false;
    const target=selector?$(selector,el):$('button',el);
    (target||el).focus({preventScroll:true});
  }
  function modalHide(el){if(el)el.hidden=true;}
  function syncChoices(){
    const data=readChoice();
    if(analyticsOption)analyticsOption.checked=data?.analytics===true;
    if(notificationOption){
      notificationOption.checked=data?.notifications===true&&notificationPermission()==='granted';
      notificationOption.disabled=notificationPermission()==='unsupported';
    }
    updatePermissionStatus();
  }
  function updatePermissionStatus(message){
    if(!notificationStatus)return;
    const state=notificationPermission();
    const labels={
      granted:locale==='ar'?'إذن المتصفح مسموح، ويمكن إيقاف الإشعارات هنا في أي وقت.':'Browser permission granted. You can disable site notifications here at any time.',
      denied:locale==='ar'?'المتصفح حظر الإشعارات. لتفعيلها، غيّر إذن الموقع من إعدادات المتصفح.':'The browser blocked notifications. Change the site permission in browser settings to enable them.',
      default:locale==='ar'?'سيطلب المتصفح إذنًا واحدًا بعد اختيار الإشعارات والضغط على حفظ.':'The browser will ask for permission after you select notifications and save.',
      unsupported:locale==='ar'?'إشعارات الجهاز غير متاحة على هذا المتصفح أو الاتصال.':'Device notifications are unavailable in this browser or connection.'
    };
    notificationStatus.textContent=message||labels[state]||'';
  }
  function saveChoice(analytics,notifications){
    const before=readChoice();
    const next={necessary:true,analytics:analytics===true,notifications:notifications===true,date:new Date().toISOString(),version:2};
    try{localStorage.setItem(choiceKey,JSON.stringify(next));}catch(_){}
    modalHide(consent);
    window.dispatchEvent(new Event('hm5:consent-updated'));
    // The pricing collector is independent of consent. Only page-view analytics changes.
    if(before?.analytics!==next.analytics&&next.analytics)location.reload();
    else offerInstallInvite(); // Never stack the installation invitation over the privacy dialog.
  }
  async function saveSelectedPreferences(){
    const allowAnalytics=analyticsOption?.checked===true;
    const wantsNotifications=notificationOption?.checked===true;
    let allowedNotifications=false;
    if(wantsNotifications){
      const state=notificationPermission();
      if(state==='granted')allowedNotifications=true;
      else if(state==='default'){
        // requestPermission MUST be called from this real click (user activation).
        // Neither cookie acceptance nor page load may silently authorize notifications.
        try {allowedNotifications=(await Notification.requestPermission())==='granted';}catch(_){}
      }
      if(!allowedNotifications){
        if(notificationOption)notificationOption.checked=false;
        updatePermissionStatus(locale==='ar'?'لم يتم تفعيل إشعارات الجهاز؛ تم حفظ اختيار التحليلات فقط.':'Device notifications were not enabled; only analytics choice was saved.');
      }
    }
    saveChoice(allowAnalytics,allowedNotifications);
    if(wantsNotifications&&!allowedNotifications){
      syncChoices();
      updatePermissionStatus(locale==='ar'?'المتصفح لم يسمح بالإشعارات. تم حفظ اختياراتك الأخرى.':'The browser did not allow notifications. Your other preferences were saved.');
      modalShow(consent,'[data-hm-consent-save]');
    }
  }
  $('[data-hm-consent-necessary]')?.addEventListener('click',()=>saveChoice(false,false));
  $('[data-hm-consent-save]')?.addEventListener('click',saveSelectedPreferences);
  notificationOption?.addEventListener('change',()=>updatePermissionStatus());
  all('[data-hm-consent-open]').forEach(el=>el.addEventListener('click',()=>{
    modalHide(install);syncChoices();modalShow(consent,'[data-hm-consent-save]');
  }));
  if(!readChoice()){syncChoices();modalShow(consent,'[data-hm-consent-save]');}
  function installOptedOut(){
    try{return localStorage.getItem(installSuppressionKey)==='1';}catch(_){return false;}
  }
  function persistInstallChoice(){
    if(!installNever)return;
    try{
      if(installNever.checked)localStorage.setItem(installSuppressionKey,'1');
      else if(typeof localStorage.removeItem==='function')localStorage.removeItem(installSuppressionKey);
    }catch(_){}
  }
  function installSeenThisSession(){
    try{return typeof sessionStorage!=='undefined'&&sessionStorage.getItem(installSeenKey)==='1';}catch(_){return false;}
  }
  function markInstallInviteSeen(){
    try{if(typeof sessionStorage!=='undefined')sessionStorage.setItem(installSeenKey,'1');}catch(_){}
  }
  let inviteShownOnPage=false;
  function offerInstallInvite(){
    // A site-owned invitation may appear on entry; the native OS prompt still needs a real user click.
    if(!install||standalone()||installOptedOut()||inviteShownOnPage||installSeenThisSession()||
       (consent&&!consent.hidden)||!install.hidden)return;
    inviteShownOnPage=true;
    markInstallInviteSeen();
    if(installIntro)installIntro.hidden=false;
    if(installIntroActions)installIntroActions.hidden=false;
    if(installNever)installNever.checked=false;
    for(const selector of ['[data-hm-ios-help]','[data-hm-android-help]','[data-hm-desktop-help]','[data-hm-install-ready]','[data-hm-install-retry]']){
      const el=$(selector,install);if(el)el.hidden=true;
    }
    modalShow(install,'[data-hm-install-start]');
  }
  if(installNever)installNever.checked=installOptedOut();
  installNever?.addEventListener('change',persistInstallChoice);
  // One click on the explicit Install button directly invokes the native browser prompt,
  // when offered. The OS confirmation (and Android security checks) cannot be bypassed.
  // Restore the native Chrome/Edge install flow from 5.8 (including Android).
  // The early <head> listener preserves offers that arrive before this deferred script.
  function updateInstallOffer(event){
    event.preventDefault();
    pendingInstall=event;
    window.__hm5InstallEvent=event;
    if(install&&!install.hidden&&(!installIntro||installIntro.hidden))showInstallHelp();
  }
  window.addEventListener('beforeinstallprompt',updateInstallOffer);
  const markInstalled=()=>{
    pendingInstall=null;window.__hm5InstallEvent=null;modalHide(install);
    all('[data-hm-install]').forEach(el=>{el.disabled=true;el.textContent=locale==='ar'?'التطبيق مثبت':'App installed';});
  };
  window.addEventListener('appinstalled',markInstalled);
  function showInstallHelp(){
    if(!install)return;
    if(installIntro)installIntro.hidden=true;
    if(installIntroActions)installIntroActions.hidden=true;
    const available=!!pendingInstall;
    const ready=$('[data-hm-install-ready]',install);
    const retry=$('[data-hm-install-retry]',install);
    const androidHelp=$('[data-hm-android-help]',install);
    const iosHelp=$('[data-hm-ios-help]',install);
    const desktopHelp=$('[data-hm-desktop-help]',install);
    if(ready)ready.hidden=!available;
    if(retry)retry.hidden=!available;
    if(androidHelp)androidHelp.hidden=available||!isAndroid;
    if(iosHelp)iosHelp.hidden=available||!isIOS;
    if(desktopHelp)desktopHelp.hidden=available||isAndroid||isIOS;
    if(install.hidden)modalShow(install,available?'[data-hm-install-retry]':'[data-hm-install-close]');
  }
  async function installOnClick(){
    if(standalone()){markInstalled();return;}
    if(!pendingInstall){showInstallHelp();return;}
    const event=pendingInstall;
    pendingInstall=null;
    window.__hm5InstallEvent=null;
    modalHide(install);
    try{
      // Invoke before the first await: required by browser user activation rules.
      await event.prompt();
      await event.userChoice;
    }catch(_){
      // Do not claim installation succeeded; the browser may reject or revoke the offer.
      showInstallHelp();
    }
  }
  all('[data-hm-install]').forEach(el=>el.addEventListener('click',installOnClick));
  $('[data-hm-install-start]')?.addEventListener('click',()=>{persistInstallChoice();installOnClick();});
  $('[data-hm-install-retry]')?.addEventListener('click',()=>{persistInstallChoice();installOnClick();});
  $('[data-hm-install-close]')?.addEventListener('click',()=>{persistInstallChoice();modalHide(install);});
  document.addEventListener('keydown',e=>{
    if(e.key==='Escape'&&install&&!install.hidden)modalHide(install);
    else if(e.key==='Escape'&&consent&&!consent.hidden&&readChoice())modalHide(consent);
  });
  if(standalone())all('[data-hm-install]').forEach(el=>{el.disabled=true;el.textContent=locale==='ar'?'التطبيق مثبت':'App installed';});
  offerInstallInvite();
  if('serviceWorker' in navigator&&location.protocol==='https:')navigator.serviceWorker.register(appRoot+'service-worker.js',{scope:appRoot}).catch(()=>{});

  all('.hm-ad-zone').forEach(zone=>{
    const slides=all('.hm-ad-slide',zone);
    if(slides.length<2)return;
    const position=$('.hm-ad-position',zone);
    let current=0;
    let timer=null;
    const reduceMotion=window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    function show(index){
      slides[current].hidden=true;
      slides[current].classList.remove('active');
      current=(index+slides.length)%slides.length;
      slides[current].hidden=false;
      slides[current].classList.add('active');
      zone.dataset.adSlider=slides[current].dataset.transitionType||'slide';
      if(position)position.textContent=`${current+1} / ${slides.length}`;
    }
    function stop(){if(timer!==null){clearInterval(timer);timer=null;}}
    function start(){if(timer===null&&!reduceMotion)timer=setInterval(()=>{if(!document.hidden)show(current+1);},6500);}
    $('[data-ad-next]',zone)?.addEventListener('click',()=>show(current+1));
    $('[data-ad-prev]',zone)?.addEventListener('click',()=>show(current-1));
    zone.addEventListener('mouseenter',stop);
    zone.addEventListener('mouseleave',start);
    zone.addEventListener('focusin',stop);
    zone.addEventListener('focusout',()=>{if(!zone.contains(document.activeElement))start();});
    document.addEventListener('visibilitychange',()=>{if(document.hidden)stop();else start();});
    show(0);start();
  });
})();
