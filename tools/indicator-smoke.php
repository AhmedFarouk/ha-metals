<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
use HM5\Market\IndicatorService;

$svc=new IndicatorService();
$call=function(string $name,array $args)use($svc){$r=new ReflectionMethod($svc,$name);$r->setAccessible(true);return $r->invokeArgs($svc,$args);};
$rows=[];$start=strtotime('2026-08-30 06:00:00');for($i=0;$i<90;$i++){$v=100+$i*0.15+sin($i/5)*0.02;$rows[]=['period_start'=>date('Y-m-d H:i:s',$start+$i*60),'open'=>$v-.02,'high'=>$v+.05,'low'=>$v-.05,'close'=>$v];}
$down=[];for($i=0;$i<90;$i++){$v=120-$i*0.12+sin($i/5)*0.02;$down[]=['period_start'=>date('Y-m-d H:i:s',$start+$i*60),'open'=>$v+.02,'high'=>$v+.05,'low'=>$v-.05,'close'=>$v];}
$closes=array_column($rows,'close');$downCloses=array_column($down,'close');$tests=[];$a=function($ok,$name,$detail='')use(&$tests){$tests[]=[$ok,$name,$detail];};
$ema20=$call('ema',[$closes,20]);$ema50=$call('ema',[$closes,50]);$rsiUp=$call('rsi',[$closes,14]);$rsiDown=$call('rsi',[$downCloses,14]);$slopeUp=$call('regressionSlopePctPerMinute',[$rows,60]);$slopeDown=$call('regressionSlopePctPerMinute',[$down,60]);$m15=$call('momentumMinutes',[$rows,15]);$m60=$call('momentumMinutes',[$rows,60]);$vol=$call('minuteVolatility',[$rows,120]);$coverage=$call('coverageRatio',[$rows,60,1.0]);
$a($ema20!==null&&$ema50!==null&&$ema20>$ema50,'EMA rising hierarchy',json_encode([$ema20,$ema50]));
$a($rsiUp!==null&&$rsiUp>60,'RSI rising > 60',(string)$rsiUp);$a($rsiDown!==null&&$rsiDown<40,'RSI falling < 40',(string)$rsiDown);
$a($slopeUp>0,'Time regression rising positive',(string)$slopeUp);$a($slopeDown<0,'Time regression falling negative',(string)$slopeDown);
$a($m15!==null&&$m15>0,'15m momentum time-aware',(string)$m15);$a($m60!==null&&$m60>0,'60m momentum time-aware',(string)$m60);
$a($vol!==null&&$vol>=0,'Minute-normalized volatility finite',(string)$vol);$a($coverage>0.9&&$coverage<=1,'Coverage ratio',(string)$coverage);

$hourly=[];for($i=0;$i<80;$i++){$v=100+$i*0.4+sin($i/4)*0.1;$hourly[]=['t'=>date('Y-m-d H:i:s',time()-(79-$i)*3600),'o'=>$v-.1,'h'=>$v+.2,'l'=>$v-.2,'c'=>$v,'is_derived'=>1,'basis'=>'global_derived_seed'];}
$calc=$svc->calculateFromChartPoints($hourly,80);
$a(($calc['sample_count']??0)>=50,'Recovered hourly history has enough samples',(string)($calc['sample_count']??0));
$a(($calc['direction']??'warming')!=='warming','Cadence-aware indicators leave warming state',json_encode(['direction'=>$calc['direction']??null,'resolution'=>$calc['resolution_minutes']??null]));
$a(($calc['ema50']??null)!==null&&($calc['rsi14']??null)!==null,'EMA50 and RSI computed from recovered history');
$a(($calc['momentum_15m']??null)!==null,'15m momentum estimated from coarse recovered cadence',(string)($calc['momentum_15m']??null));
$a(($calc['provisional']??false)===true,'Recovered indicators marked provisional');

$fail=0;foreach($tests as [$ok,$name,$detail]){echo ($ok?'PASS':'FAIL')."  $name".($detail?" :: $detail":'').PHP_EOL;if(!$ok)$fail++;}echo "\n".(count($tests)-$fail).'/'.count($tests)." passed\n";exit($fail?1:0);
