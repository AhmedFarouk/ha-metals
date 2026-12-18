<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
use HM5\Core\{Config,SiteSettings,SiteEnhancements};

$pass=0;$fail=0;
$test=function(bool $condition,string $label)use(&$pass,&$fail):void{
    echo ($condition?'PASS ':'FAIL ').$label.PHP_EOL;
    $condition?$pass++:$fail++;
};
$property=new ReflectionProperty(SiteSettings::class,'cache');
$property->setValue(null,[
    'seo_site_name_ar'=>'مركز ذكاء المعادن الثمينة',
    'seo_site_name_en'=>'Precious Metals Intelligence Center',
    'brand_logo_path'=>'/public/uploads/branding/logo.webp',
    'brand_logo_revision'=>'brand-rev-2026',
]);
$ar=SiteEnhancements::manifest('ar');$en=SiteEnhancements::manifest('en');
$test($ar['name']==='مركز ذكاء المعادن الثمينة'&&$ar['short_name']===$ar['name'],'AR manifest full and short names sourced from settings');
$test($en['name']==='Precious Metals Intelligence Center'&&$en['short_name']===$en['name'],'EN manifest name and short_name from settings');
$test($ar['lang']==='ar'&&$ar['dir']==='rtl'&&$en['lang']==='en'&&$en['dir']==='ltr','Manifest language direction');
$test($ar['id']===$en['id']&&$ar['start_url']!==$en['start_url'],'Stable PWA identity, localized start pages');
$test(count($ar['icons'])===2&&str_contains($ar['icons'][0]['src'],'/public/uploads/branding/icon-192.png'),'Manifest icons from uploaded branding');
$oldRev=SiteSettings::appIdentityRevision('ar');
$property->setValue(null,[
    'seo_site_name_ar'=>'اسم جديد للتطبيق',
    'seo_site_name_en'=>'Changed App Name',
    'brand_logo_path'=>'/public/uploads/branding/logo.webp',
    'brand_logo_revision'=>'brand-rev-2026',
]);
$test(SiteSettings::appIdentityRevision('ar')!==$oldRev,'Renaming via settings changes manifest version');
$sample='<!doctype html><html lang="ar"><head><title>Old browser title</title></head><body><header><nav><a>Market</a></nav></header><main><section>Prices</section></main><footer>Footer</footer></body></html>';
$render=SiteEnhancements::apply('overview',$sample,['lang'=>'ar','seo'=>['title'=>'الذهب اليوم','description'=>'الوصف','canonical_url'=>SiteSettings::publicUrl().'/ar/markets']]);
$test(str_contains($render,'<title>الذهب اليوم | اسم جديد للتطبيق</title>'),'HTML title uses configured brand not stale app name');
$test(str_contains($render,'name="application-name" content="اسم جديد للتطبيق"')&&str_contains($render,'name="apple-mobile-web-app-title" content="اسم جديد للتطبيق"'),'Browser/Apple shortcut names branded');
$test(str_contains($render,'manifest.webmanifest?lang=ar&amp;v='),'Manifest URL escaped for HTML attribute');
$test(str_contains($render,'تثبيت التطبيق: اسم جديد للتطبيق'),'Custom install dialog identifies configured app');
$test(str_contains($render,'data-hm-android-help')&&str_contains($render,'Google Play Protect'),'Android safety instructions included');
$test(!str_contains($render,'LinkedIn'),'No unrelated install title');
$js=file_get_contents(Config::root().'/public/assets/js/enhancements.js');
$test(str_contains((string)$js,'beforeinstallprompt')&&str_contains((string)$js,'await event.prompt()')&&str_contains((string)$js,'showInstallHelp()'),'Single-click native browser installation with safe fallback');
$test(file_get_contents(Config::root().'/.env')!==false,'Environment file retained');
echo "$pass passed / $fail failed".PHP_EOL;
exit($fail>0?1:0);
