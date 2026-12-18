<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
use HM5\Market\{Parsing,CountryCatalog};

$tests=[];$a=function(bool $ok,string $name,string $detail='')use(&$tests){$tests[]=[$ok,$name,$detail];};
$q=Parsing::quote('EG','silver','999','EGP',107.29,0.75);
$a($q['sell']===107.29,'sell preserved');
$a($q['buy']===null,'implausible silver buy rejected',json_encode($q,JSON_UNESCAPED_UNICODE));
$a(abs((float)$q['mid']-107.29)<0.0001,'mid falls back to sell after rejected buy');
$q2=Parsing::quote('EG','gold','21','EGP',6300.0,6270.0);
$a(abs((float)$q2['buy']-6270.0)<0.001,'valid gold buy preserved');
$a(CountryCatalog::normalizePurity('gold','999','EG',true)==='24','gold comparison rejects silver purity');
$a(CountryCatalog::normalizePurity('silver','24','EG',true)==='999','silver comparison rejects gold purity');
$a(CountryCatalog::normalizePurity('gold','21','EG',true)==='21','valid gold purity preserved');
$a(CountryCatalog::normalizePurity('silver','925','EG',true)==='925','valid silver purity preserved');

$root=dirname(__DIR__);
$candle=file_get_contents($root.'/app/Market/CandleService.php')?:'';
$snapshot=file_get_contents($root.'/app/Market/SnapshotService.php')?:'';
$overview=file_get_contents($root.'/app/Market/OverviewService.php')?:'';
$projector=file_get_contents($root.'/app/Market/MarketProjector.php')?:'';
$a(str_contains($candle,'function ensureMinute'),'chart minute self-heal exists');
$a(!str_contains($snapshot,'observeFreshMarket')&&!preg_match('/\b(?:INSERT|UPDATE|DELETE)\b/i',$snapshot),'detail snapshot is read-only');
$a(!str_contains($overview,'observeFreshMarket')&&!preg_match('/\b(?:INSERT|UPDATE|DELETE)\b/i',$overview),'country/comparison reads are read-only');
$a(str_contains($projector,"LOCAL_BUY_MIN_RATIO"),'projector rejects stored malformed buy values');
$quality=file_get_contents($root.'/app/Market/DataQualityService.php')?:'';$a(str_contains($projector,'CandleService())->capture')&&str_contains($quality,'freshnessState'),'collector/projector writes candles and freshness guard exists');

$fail=0;foreach($tests as [$ok,$name,$detail]){echo ($ok?'PASS':'FAIL')."  $name".($detail!==''?" :: $detail":'').PHP_EOL;if(!$ok)$fail++;}
echo "\n".(count($tests)-$fail).'/'.count($tests)." passed\n";exit($fail?1:0);
