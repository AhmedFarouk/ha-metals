<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
use HM5\Core\{Theme,View,SiteEnhancements};
$n=0;function check(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException('FAIL '.$name);echo 'PASS '.(++$n).' '.$name.PHP_EOL;}
unset($_COOKIE[Theme::COOKIE]);
check(Theme::current()==='light','default light independent of device preference');
$_COOKIE[Theme::COOKIE]='dark';check(Theme::current()==='dark','dark preference');
$_COOKIE[Theme::COOKIE]=['dark'];check(Theme::current()==='light','malformed cookie safely falls back');
$base='/metals';$url=$base.'/en/markets/current-price?country=AE&gold_purity=18';
check(Theme::returnPath($url,$base)===$url,'retains current language and selection');
check(Theme::returnPath($base.'/admin/api?ui=en&edit=sample',$base)===$base.'/admin/api?ui=en&edit=sample','retains admin edit route');
foreach(['https://bad.test','//bad.test','/metals//bad.test','/metals/../outside','/metals/en/markets%2f%2fbad.test','/metals/ar/markets%5cbad.test',"/metals/ar/markets\r\nLocation: x",['bad']] as $bad)check(Theme::returnPath($bad,$base)===$base.'/ar/markets/current-price','blocks external or invalid return');
foreach(['light','dark'] as $theme){
    $_COOKIE[Theme::COOKIE]=$theme;
    foreach(['ar','en'] as $lang){
        $_SERVER['REQUEST_URI']=$base.'/'.$lang.'/markets/current-price?country=EG';
        $html=Theme::apply('current_price','<!doctype html><html lang="'.$lang.'" dir="'.($lang==='ar'?'rtl':'ltr').'"><head><meta name="theme-color" content="#000"></head><body><nav></nav><div class="hm-tv-tools"></div></body></html>',['lang'=>$lang,'base'=>$base]);
        check(str_contains($html,'data-theme="'.$theme.'"')&&str_contains($html,'themes.css')&&substr_count($html,'name="theme-color"')===1&&str_contains($html,'hm-theme-switch'),'common theme render '.$lang.' '.$theme);
        check(str_contains($html,$lang==='ar'?($theme==='light'?'النمط الداكن':'النمط الفاتح'):($theme==='light'?'Dark mode':'Light mode')),'localized theme control '.$lang.' '.$theme);
        check(SiteEnhancements::manifest($lang)['theme_color']===($theme==='light'?'#f3f6fa':'#071a30'),'PWA theme '.$lang.' '.$theme);
    }
}
echo "ALL $n THEME CHECKS PASSED\n";
