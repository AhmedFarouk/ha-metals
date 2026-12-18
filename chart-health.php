<?php
declare(strict_types=1);
require __DIR__.'/app/bootstrap.php';
use HM5\Core\{Config,Security};
use HM5\Market\{ChartService,CountryCatalog};
Security::sendHeaders();Security::noStore();
header('Content-Type: application/json; charset=utf-8');
$svc=new ChartService();$targets=[];
foreach(CountryCatalog::codes() as $country){foreach(['gold','silver'] as $asset){$purity=CountryCatalog::defaultPurity($country,$asset);try{$chart=$svc->get($country,$asset,$purity,'24h');$targets[$country.'_'.$asset]=['purity'=>$purity,'points'=>(int)($chart['stats']['points']??count($chart['points']??[])),'open'=>$chart['stats']['open']??null,'close'=>$chart['stats']['close']??null,'series_basis'=>$chart['series_basis']??null,'provisional'=>$chart['provisional']??null];}catch(\Throwable $e){$targets[$country.'_'.$asset]=['purity'=>$purity,'points'=>0,'error'=>$e->getMessage()];}}}
$files=['app_core'=>__DIR__.'/app/Core/App.php','market_view'=>__DIR__.'/app/Views/market.php','comparison_view'=>__DIR__.'/app/Views/comparison.php','chart_service'=>__DIR__.'/app/Market/ChartService.php','chart_renderer'=>__DIR__.'/app/Market/ChartSvgRenderer.php','comparison_renderer'=>__DIR__.'/app/Market/ComparisonSvgRenderer.php','market_chart_js'=>__DIR__.'/public/assets/js/market-chart-clean-553.js','comparison_js'=>__DIR__.'/public/assets/js/comparison.js'];$hash=[];foreach($files as $k=>$f)$hash[$k]=is_file($f)?substr(sha1_file($f),0,12):null;
echo json_encode(['ok'=>true,'version'=>Config::version(),'chart_build'=>'SSR-R3-GENERALIZED','files'=>$hash,'targets'=>$targets,'time'=>date(DATE_ATOM)],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT);
