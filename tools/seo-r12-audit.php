<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
use HM5\Core\{Config,SiteSettings,SiteEnhancements};
use HM5\Admin\{SeoRoutes,SeoService,SeoIntelligenceService,SeoOptimizer};
use HM5\Integration\CurrentPriceSettings as TV;
use HM5\Market\CountryCatalog;

$n=0;
function test(bool $ok,string $message):void{global $n;if(!$ok)throw new RuntimeException('FAIL '.$message);echo 'PASS '.(++$n).' '.$message.PHP_EOL;}
$cache=new ReflectionProperty(SiteSettings::class,'cache');$cache->setAccessible(true);
$settings=TV::defaults();$cache->setValue(null,[TV::KEY=>json_encode($settings)]);
$paths=[];
foreach((new SeoService())->routeOptions() as $route=>$label)foreach(['ar','en'] as $lang){
    $path=SeoRoutes::path($route,$lang);test(is_string($path)&&!isset($paths[$path]),'unique canonical '.$route.' '.$lang);$paths[$path]=true;
    test(SeoIntelligenceService::routeFromPath(Config::basePath().$path)===[$route,$lang],'round-trip '.$route.' '.$lang);
}
test(count($paths)===40,'40 canonical public pages');
test(SeoIntelligenceService::routeFromPath('/ar/markets/current-price?country=AE')===['current-price:AE','ar'],'legacy country query');
test(SeoIntelligenceService::routeFromPath('/en/markets/current-price/uae?country=EG')===['current-price:AE','en'],'explicit country path wins');
test(SeoIntelligenceService::routeFromPath('/ar/markets/current-price/not-a-country')===null,'invalid country not attributed');
test(!SeoRoutes::indexable('noindex, follow, max-snippet:120'),'legacy restrictive robots preserved');
test(SeoRoutes::indexable('index,follow'),'indexed robots');
test(SeoOptimizer::decide(['gold'=>100,'silver'=>3],[],0)===['gold','consented_interest'],'distinct interest threshold');
test(SeoOptimizer::decide(['gold'=>10,'silver'=>1],[],3)[0]==='balanced','insufficient visitor sample');
test(SeoOptimizer::decide(['gold'=>150],['silver'=>200],0)===['silver','search'],'verified search priority');
test(SeoOptimizer::decide([],['balanced'=>200],50)[0]==='balanced','mixed query intent stays balanced');
$desc=SeoRoutes::currentDefaults('EG','ar',$settings);
test(str_contains($desc['title'],'مصر')&&str_contains($desc['description'],'EGP'),'Egypt-specific metadata');
$settings['gold']=[];$settings['silver']=[];$desc=SeoRoutes::currentDefaults('US','en',$settings);
test(!str_contains($desc['title'],'Gold')&&!str_contains($desc['title'],'Silver'),'hidden metals not claimed');
$settings['default_country']='US';$cache->setValue(null,[TV::KEY=>json_encode($settings)]);
test(SeoRoutes::path('current-price:US','ar')==='/ar/markets/current-price','configurable country stays homepage');
test(SeoRoutes::path('current-price:EG','ar')==='/ar/markets/current-price/egypt','former default country remains reachable');
test(SiteEnhancements::manifest('ar')['start_url']===Config::basePath().'/ar/markets/current-price','PWA default current prices');
echo "ALL $n SEO R12 LOGIC CHECKS PASSED\n";
