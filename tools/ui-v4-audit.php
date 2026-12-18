<?php
declare(strict_types=1);
$root=dirname(__DIR__);
$checks=[];
$add=function(bool $ok,string $name,string $detail='')use(&$checks){$checks[]=[$ok,$name,$detail];};
$read=static fn(string $p)=>(string)file_get_contents($p);
$views=[
 'overview'=>$read($root.'/app/Views/overview.php'),
 'country'=>$read($root.'/app/Views/country.php'),
 'comparison'=>$read($root.'/app/Views/comparison.php'),
 'market'=>$read($root.'/app/Views/market.php'),
 'admin_top'=>$read($root.'/app/Views/_admin_top.php'),
 'admin_dashboard'=>$read($root.'/app/Views/admin_dashboard.php'),
 'admin_sources'=>$read($root.'/app/Views/admin_sources.php'),
 'admin_system'=>$read($root.'/app/Views/admin_system.php'),
 'admin_login'=>$read($root.'/app/Views/admin_login.php'),
];
$css=$read($root.'/public/assets/css/app.css');
$runtime=$read($root.'/public/assets/js/runtime-clean-553.js');
$portal=$read($root.'/public/assets/js/portal.js');
$chart=$read($root.'/public/assets/js/market-chart-clean-553.js');
foreach(['overview','country','comparison'] as $v){$add(str_contains($views[$v],'v4-public-ui'),"$v uses V4 public shell");$add(str_contains($views[$v],'v4-public-header'),"$v V4 header");}
$add(str_contains($views['overview'],'overview-country-grid-v4'),'overview country cards');
$add(str_contains($views['overview'],'overview-summary-table'),'overview market summary');
$add(str_contains($views['country'],'country-summary-cards-v4'),'country gold/silver summaries');
$add(str_contains($views['country'],'data-asset-purities'),'country purity tables live-bound');
$add(str_contains($views['country'],'country-technical-v4'),'country technical summary');
$add(str_contains($views['comparison'],'comparison-country-cards-v4'),'comparison country cards');
$add(str_contains($views['comparison'],'comparisonChart'),'comparison chart retained');
$add(str_contains($views['comparison'],'comparisonTable'),'comparison table retained');
$add(str_contains($views['market'],'metal-detail-v4'),'detail uses approved new split layout');
$add(str_contains($views['market'],'detail-primary-band-v4'),'detail primary price band');
$add(str_contains($views['market'],'detail-reference-row-v4'),'detail global/FX/gap row');
$add(str_contains($views['market'],'detail-analysis-grid-v4'),'detail chart + indicators grid');
$add(str_contains($views['market'],'chartModeButtons'),'detail line/candles switch');
$add(str_contains($views['market'],'sourcesBody'),'detail source table live-bound');
foreach(['لوحة التحكم','الأسواق','الدول','الذهب','الفضة','المقارنة','المصادر','اختبار المصادر','التحديثات','التحليلات','SEO','الإعدادات','صحة النظام','الحساب'] as $label)$add(str_contains($views['admin_top'],$label),'admin menu '.$label);
$add(str_contains($views['admin_top'],'admin-sidebar-v4'),'admin V4 sidebar shell');
$add(str_contains($views['admin_dashboard'],'admin-kpis-v4'),'admin dashboard KPI layer');
$add(str_contains($views['admin_dashboard'],'حالة المصادر'),'admin source health table');
$add(str_contains($views['admin_dashboard'],'إجراءات سريعة'),'admin quick actions');
$add(str_contains($views['admin_sources'],'id="source-list"'),'admin source anchor');
$add(str_contains($views['admin_system'],'id="maintenance"'),'admin maintenance anchor');
$add(str_contains($views['admin_login'],'admin-login-v4'),'admin login V4 theme');
$add(str_contains($css,'V4 COMPLETE UI RESTORATION'),'V4 stylesheet layer');
$add(str_contains($css,'admin-sidebar-v4'),'admin sidebar CSS');
$add(str_contains($css,'metal-detail-v4'),'detail CSS isolated');
$add(str_contains($css,'@media(max-width:760px)'),'responsive mobile rules');
$add(!str_contains($runtime,'chartModeButtons')&&!str_contains($runtime,'/api/v5/chart'),'runtime isolated from chart rendering');
$add(str_contains($runtime,'theoreticalPrice'),'runtime theoretical price binding');
$add(str_contains($portal,'querySelectorAll'),'portal updates duplicate live fields');
$add(str_contains($chart,'chartModeButtons')&&str_contains($chart,"state.mode==='candle'"),'clean chart candlestick support');
$fail=0;foreach($checks as [$ok,$name,$detail]){echo ($ok?'PASS':'FAIL')."  $name".($detail?" :: $detail":'').PHP_EOL;if(!$ok)$fail++;}
echo "\n".(count($checks)-$fail).'/'.count($checks)." passed\n";exit($fail?1:0);
