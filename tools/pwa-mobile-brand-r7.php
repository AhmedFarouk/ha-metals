<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
use HM5\Core\{SiteEnhancements,SiteSettings,Config};
$reflect=new ReflectionProperty(SiteSettings::class,'cache');
$reflect->setValue(null,['seo_site_name_ar'=>'اسم المشروع بالعربية','seo_site_name_en'=>'Custom English App','brand_logo_path'=>'/public/uploads/branding/logo.webp','brand_logo_revision'=>'test-rev']);
$pass=0;
$test=static function(bool $condition,string $name) use (&$pass):void{
    if(!$condition){fwrite(STDERR,"FAIL $name\n");exit(1);}echo "PASS $name\n";$pass++;
};
foreach(['ar'=>'تثبيت التطبيق','en'=>'Install app'] as $lang=>$label){
    $sample='<!doctype html><html lang="'.$lang.'"><head><title>Market</title></head><body><header class="v4-public-header"><div class="shell v4-public-header-inner"><a class="pmic-brand" href="/markets"><span class="pmic-logo">PMIC</span><small>Metals</small></a><nav class="v4-public-nav"><a href="/markets">Markets</a></nav></div></header><main><section>Data</section></main><footer>Footer</footer></body></html>';
    $html=SiteEnhancements::apply('overview',$sample,['lang'=>$lang]);
    $test(str_contains($html,'<div class="hm-mobile-brand-stack"><a class="pmic-brand"'),'Logo wrapped in mobile brand stack '.$lang);
    $test((bool)preg_match('/<\/a><button[^>]+class="hm-install-shortcut hm-install-mobile"[^>]+>'.preg_quote($label,'/').'<\/button><\/div>/u',$html),'Mobile button immediately after logo '.$lang);
    $test(substr_count($html,'data-hm-install ' )===2,'One desktop and one mobile install button '.$lang);
    $test(str_contains($html,'data-hm-install-intro')&&str_contains($html,'data-hm-install-never')&&str_contains($html,'data-hm-install-start'),'Invite, opt-out, and native install controls '.$lang);
    $test(str_contains($html,$lang==='ar'?'اسم المشروع بالعربية':'Custom English App'),'Uses project name from dashboard '.$lang);
}
$css=file_get_contents(Config::root().'/public/assets/css/enhancements.css');
$test(str_contains($css,'@media(max-width:760px)')&&str_contains($css,'.hm-mobile-brand-stack')&&str_contains($css,'.v4-public-nav>.hm-install-shortcut{display:none!important}'),'Responsive mobile style and desktop button hidden on mobile');
echo "ALL $pass r7 VIEW / MOBILE CHECKS PASSED\n";
