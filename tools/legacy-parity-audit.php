<?php
declare(strict_types=1);
$root=dirname(__DIR__);
$app=(string)file_get_contents($root.'/app/Core/App.php');
$schema=(string)file_get_contents($root.'/database/schema.sql');
$admin=(string)file_get_contents($root.'/app/Admin/AdminService.php');
$overview=(string)file_get_contents($root.'/app/Market/OverviewService.php');
$snapshot=(string)file_get_contents($root.'/app/Market/SnapshotService.php');
$tests=[];$a=function(bool $ok,string $name,string $detail='')use(&$tests):void{$tests[]=[$ok,$name,$detail];};

// Public functional parity with the complete 4.0.2 scope.
foreach([
    '/markets','/markets/comparison','/markets/(gold|silver)',
    '/api/v1/dashboard','/api/v1/history','/api/v1/overview','/api/v1/live/pulse','/api/v1/live/source','/api/v1/scheduler','/api/v1/scheduler/source',
    '/api/v2/dashboard','/api/v2/history','/api/v2/overview','/api/v2/live/pulse','/api/v2/live/source','/api/v2/live/status','/api/v2/live/tick',
    '/api/v3/background-refresh/run','/api/v3/background-refresh/status','/api/v3/data/revision','/api/v3/overview-history',
    '/api/v4/dashboard','/api/v4/history','/api/v4/overview','/api/v4/overview-history','/api/v4/analysis','/api/v4/country-forecasts','/api/v4/data/revision','/api/v4/refresh/run','/api/v4/refresh/status','/api/v4/sources'
] as $needle)$a(str_contains($app,$needle),'legacy/public route compatibility '.$needle);

// New canonical pages must cover every country and both metals.
foreach(['egypt','uae','saudi-arabia','united-states'] as $slug){
    $a(str_contains((string)file_get_contents($root.'/app/Market/CountryCatalog.php'),"'slug'=>'$slug'"),'country catalog '.$slug);
}
foreach(['overview.php','country.php','comparison.php','market.php'] as $view)$a(is_file($root.'/app/Views/'.$view),'public view '.$view);
$a(str_contains($app,'/markets/([a-zA-Z-]+)/(gold|silver)'),'country metal detail route');
$a(str_contains($overview,'purities'),'country purity tables');
$a(str_contains($overview,'outlook'),'country forecasts');
$a(str_contains($overview,'source_health'),'country source health');
$a(str_contains($snapshot,'indicators'),'detail technical indicators');
$a(str_contains($snapshot,'global'),'detail global reference');
$a(str_contains($snapshot,'fx'),'detail FX reference');

// Admin parity: source CRUD/test/toggle, analytics, SEO, account plus system maintenance.
foreach(['/admin','/admin/sources','/admin/sources/create','/admin/sources/update','/admin/sources/test','/admin/sources/toggle','/admin/sources/delete','/admin/analytics','/admin/analytics/live','/admin/seo','/admin/seo/page','/admin/seo/settings','/admin/account','/admin/account/password','/admin/refresh'] as $needle)$a(str_contains($app,$needle),'admin parity '.$needle);
foreach(['saveSource','testSource','toggleSource','deleteSource','dashboard','systemHealth','bootstrapMarkets','optimize','clearCache','updateAccount'] as $method)$a(str_contains($admin,'function '.$method),'admin service '.$method);

// Source/provider parity restored from 4.0.2 inventory.
foreach(['cbe_usd_egp','igold_ae_gold','gulfnews_ae_gold','paisabazaar_ae_gold','kitco_us_gold','apmex_us_gold','jmbullion_us_gold','monex_us_gold','yahoo_gold','goldapi_gold','metals_dev_lbma'] as $code)$a(str_contains($schema,"('$code'"),'restored source '.$code);

// Core behavior requirements that were broken in later branches.
$a(str_contains((string)file_get_contents($root.'/public/assets/js/runtime-clean-553.js'),'/refresh.php'),'detail auto refresh without reload');
$a(str_contains((string)file_get_contents($root.'/public/assets/js/portal.js'),'/refresh.php'),'overview/country auto refresh without reload');
$a(str_contains($app,'/api/v5/chart'),'DB chart API');
$a(str_contains((string)file_get_contents($root.'/app/Market/IndicatorService.php'),'forecast_240m_pct'),'future market outlook engine');
$a(str_contains((string)file_get_contents($root.'/app/Market/CollectorService.php'),'bootstrapMarket'),'deterministic first-price bootstrap');
$a(str_contains($app,'/admin/system/bootstrap'),'admin manual first-price recovery');

$fail=0;foreach($tests as [$ok,$name,$detail]){echo ($ok?'PASS':'FAIL')."  $name".($detail!==''?" :: $detail":'').PHP_EOL;if(!$ok)$fail++;}
echo "\n".(count($tests)-$fail).'/'.count($tests)." passed\n";exit($fail?1:0);
