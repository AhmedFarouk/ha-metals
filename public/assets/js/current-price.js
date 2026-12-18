/* Optional fullscreen enhancement only. PHP delivers every price and refresh instruction. */
(function(){
    'use strict';
    var root=document.getElementById('hm-current-price');
    if(!root)return;
    var button=root.querySelector('[data-tv-fullscreen]');
    var status=root.querySelector('[data-tv-status]');
    var doc=document.documentElement;
    var enter=doc.requestFullscreen||doc.webkitRequestFullscreen||doc.msRequestFullscreen||doc.mozRequestFullScreen;
    var exit=document.exitFullscreen||document.webkitExitFullscreen||document.msExitFullscreen||document.mozCancelFullScreen;
    var ar=root.getAttribute('data-lang')==='ar';
    if(!button||!enter)return;
    button.removeAttribute('hidden');
    function unavailable(){if(status)status.textContent=ar?'استخدم وضع ملء الشاشة في المتصفح':'Use the browser full screen mode';}
    button.addEventListener('click',function(){
        try{
            var active=document.fullscreenElement||document.webkitFullscreenElement||document.msFullscreenElement||document.mozFullScreenElement;
            var result=active?(exit&&exit.call(document)):enter.call(doc);
            if(result&&typeof result.catch==='function')result.catch(unavailable);
        }catch(e){unavailable();}
    });
}());
