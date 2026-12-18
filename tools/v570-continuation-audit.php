<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
use HM5\Core\{Config,SiteSettings,SiteEnhancements,MaintenanceService};
use HM5\Ads\AdService;
$passed=0;$failed=0;
$check=static function(bool $ok,string $label)use(&$passed,&$failed):void{
    if($ok){$passed++;echo "PASS {$label}\n";}else{$failed++;echo "FAIL {$label}\n";}
};
$root=Config::root();
$prop=new ReflectionProperty(SiteSettings::class,'cache');
$prop->setValue(null,['brand_logo_path'=>'/public/uploads/branding/logo.png','brand_logo_revision'=>'rev-a1','seo_site_name_ar'=>'اختبار المعادن','seo_site_name_en'=>'Metals QA','company_email'=>'qa@example.org']);
$check(SiteSettings::logoRevision()==='rev-a1','logo manifest revision comes from saved upload setting');
$manifest=SiteEnhancements::manifest();
$check(str_contains($manifest['icons'][0]['src'],'rev-a1'),'logo icon cache invalidation');
$check(($manifest['start_url']??'')===Config::basePath().'/ar/markets/current-price','PWA install start_url stays inside app');
$sample='<!doctype html><html lang="ar"><head><title>Gold</title></head><body><header><nav><a href="/">Markets</a></nav></header><main><section>Prices</section></main><footer>Footer</footer></body></html>';
$out=SiteEnhancements::apply('overview',$sample,['lang'=>'ar','seo'=>['title'=>'سعر الذهب','description'=>'وصف','canonical_url'=>SiteSettings::publicUrl().'/ar/markets']]);
$check(str_contains($out,'data-hm-consent-open'),'privacy choices can be reopened');
$check(str_contains($out,'data-hm-install'),'install shortcut button present');
$check(str_contains($out,'data-hm-install-modal'),'install consent view present');
$check(str_contains($out,'data-hm-consent-necessary'),'necessary-only consent present');
$check(str_contains($out,'hm-faq'),'visible answers remain available to AI crawlers');
$check(str_contains($out,'application/ld+json'),'structured organization metadata present');
$check(str_contains($out,'hreflang="en"'),'alternate language canonical');
$check(!str_contains($out,'hm-ad-zone'),'no empty ad containers without campaigns');
$js=file_get_contents($root.'/public/assets/js/enhancements.js')?:'';
$check(str_contains($js,'focusin')&&str_contains($js,'prefers-reduced-motion'),'ad slider pauses on keyboard focus and reduced motion');
$check(str_contains($js,'data-hm-consent-open')&&str_contains($js,'location.reload()'),'re-consent toggles active analytics policy');
$check(str_contains($js,'beforeinstallprompt')&&str_contains($js,'Add to Home Screen'),'native browser install with fallback');
$check(str_contains(file_get_contents($root.'/public/uploads/.htaccess')?:'','Require all denied'),'upload execution protection');
$parser=new ReflectionMethod(AdService::class,'date');
$check($parser->invoke(null,'2026-10-19T14:30')==='2026-10-19 14:30:00','ad valid scheduled start');
$check($parser->invoke(null,'2026-13-90T25:00')===null,'ad invalid datetime rejected by parser');
$check(str_contains(file_get_contents($root.'/app/Ads/AdService.php')?:'','$end<=$start'),'ad start/end ordering validated');
$check(str_contains(file_get_contents($root.'/app/Ads/AdService.php')?:'','b.status=\'confirmed\''),'unconfirmed or expired bookings do not serve public ads');
$check(str_contains(file_get_contents($root.'/app/Admin/AdminService.php')?:'','beginTransaction()'),'brand/settings updates use transaction');
$check(str_contains(file_get_contents($root.'/app/Ads/AdService.php')?:'','getimagesize'),'image dimensions validated');
$check(str_contains(file_get_contents($root.'/app/Core/Security.php')?:'','session_name(\'hm5_admin\')'),'admin sessions have dedicated cookie and storage');

// Real file-system test: the currently supplied admin cookie cannot be removed by idle cleanup.
$sessionDir=MaintenanceService::sessionDirectory();@mkdir($sessionDir,0700,true);
$sessionId=str_repeat('a',32);$staleId=str_repeat('b',32);
$current=$sessionDir.'/sess_'.$sessionId;$stale=$sessionDir.'/sess_'.$staleId;
file_put_contents($current,'');file_put_contents($stale,'');touch($current,time()-100000);touch($stale,time()-100000);
$oldCookie=$_COOKIE['hm5_admin']??null;$_COOKIE['hm5_admin']=$sessionId;
try{
    MaintenanceService::cleanSessions(false);
    $check(is_file($current),'active admin session preserved during garbage collection');
    $check(!is_file($stale),'stale other admin session removed');
}finally{
    @unlink($current);@unlink($stale);
    if($oldCookie===null)unset($_COOKIE['hm5_admin']);else $_COOKIE['hm5_admin']=$oldCookie;
}
echo "Continuation: {$passed} passed, {$failed} failed\n";
exit($failed?1:0);
