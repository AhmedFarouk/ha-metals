<?php
declare(strict_types=1);
$root=dirname(__DIR__);$tests=[];$a=function(bool $ok,string $name,string $detail='')use(&$tests){$tests[]=[$ok,$name,$detail];};
$app=(string)file_get_contents($root.'/app/Core/App.php');$top=(string)file_get_contents($root.'/app/Views/_admin_top.php');$service=(string)file_get_contents($root.'/app/Admin/AdminService.php');
$pages=[
 '/admin'=>'admin_dashboard.php',
 '/admin/markets'=>'admin_markets.php',
 '/admin/countries'=>'admin_countries.php',
 '/admin/gold'=>'admin_asset.php',
 '/admin/silver'=>'admin_asset.php',
 '/admin/comparison'=>'admin_comparison.php',
 '/admin/sources'=>'admin_sources.php',
 '/admin/source-tests'=>'admin_source_tests.php',
 '/admin/updates'=>'admin_updates.php',
 '/admin/analytics'=>'admin_analytics.php',
 '/admin/seo'=>'admin_seo.php',
 '/admin/users'=>'admin_users.php',
 '/admin/settings'=>'admin_settings.php',
 '/admin/system'=>'admin_system.php',
 '/admin/logs'=>'admin_logs.php',
 '/admin/search'=>'admin_search.php',
 '/admin/account'=>'admin_account.php',
];
foreach($pages as $route=>$view){$needle="\$path==='".$route."'";$needle2='\$path===\"'.$route.'\"';$a(str_contains($app,$needle)||str_contains($app,$needle2),'GET route '.$route);$a(is_file($root.'/app/Views/'.$view),'view '.$view);}
foreach([
 '/admin/source-tests/run','/admin/updates/run','/admin/updates/run-all','/admin/updates/force-all','/admin/updates/bootstrap','/admin/updates/rebuild',
 '/admin/users/save','/admin/users/toggle','/admin/users/delete','/admin/sources/save','/admin/sources/test','/admin/sources/toggle','/admin/sources/delete',
 '/admin/seo/save','/admin/seo/page','/admin/seo/settings','/admin/system/refresh','/admin/system/bootstrap','/admin/system/rebuild','/admin/system/optimize','/admin/system/cache','/admin/account/password'
] as $route)$a(str_contains($app,$route),'action route '.$route);
foreach(['لوحة التحكم','الأسواق','الدول','الذهب','الفضة','المقارنة','المصادر','اختبار المصادر','التحديثات والجدولة','التحليلات','SEO','المستخدمون','الإعدادات','صحة النظام','السجلات','الحساب'] as $label)$a(str_contains($top,$label),'sidebar item '.$label);
$a(str_contains($top,'/admin/search'),'topbar search route');
$a(str_contains($top,'HM5Admin'),'admin realtime scheduler config');
$a(is_file($root.'/public/assets/js/admin-scheduler.js'),'admin scheduler JS exists');
foreach(['marketsPage','countriesPage','assetPage','comparisonPage','sourceTestsPage','updatesPage','users','logsPage','search','systemHealth'] as $method)$a(str_contains($service,'function '.$method.'('),'AdminService method '.$method);
$a(str_contains((string)file_get_contents($root.'/app/Views/admin_updates.php'),'جدول كل المصادر المفعلة'),'updates has full source schedule table');
$a(str_contains((string)file_get_contents($root.'/app/Views/admin_sources.php'),'Refresh seconds'),'sources exposes per-source cadence');
$a(str_contains((string)file_get_contents($root.'/app/Views/admin_system.php'),'سلامة جدولة جميع المصادر'),'system page exposes scheduler health');
$fail=0;foreach($tests as [$ok,$name,$detail]){echo ($ok?'PASS':'FAIL')."  $name".($detail!==''?" :: $detail":'').PHP_EOL;if(!$ok)$fail++;}
echo "\n".(count($tests)-$fail).'/'.count($tests)." passed\n";exit($fail?1:0);
