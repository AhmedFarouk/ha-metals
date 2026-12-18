<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
use HM5\Market\Adapters\MetalsDevAdapter;

$svc=new MetalsDevAdapter();$tests=[];$a=function(bool $ok,string $name,string $detail='')use(&$tests){$tests[]=[$ok,$name,$detail];};
$sample=json_encode(['status'=>'success','currency'=>'USD','unit'=>'toz','timestamp'=>'2026-08-28T16:16:00Z','metals'=>['gold'=>4500.25,'silver'=>70.125]]);
$r=$svc->parse($sample);$a($r->ok&&count($r->quotes)===2,'Metals.dev parse gold+silver');
$ref=new ReflectionMethod($svc,'businessDay');$ref->setAccessible(true);$tz=new DateTimeZone('Europe/London');
$a($ref->invoke($svc,new DateTimeImmutable('2026-08-31 17:00:00',$tz))===false,'UK summer bank holiday skipped');
$a($ref->invoke($svc,new DateTimeImmutable('2026-09-01 17:00:00',$tz))===true,'Next normal UK business day allowed');
$next=new ReflectionMethod($svc,'nextWindow');$next->setAccessible(true);$n=$next->invoke($svc,new DateTimeImmutable('2026-08-30 10:00:00',$tz),false);
$a($n->format('Y-m-d H:i')==='2026-09-01 16:15','Next daily window skips weekend + bank holiday',$n->format('Y-m-d H:i'));
$fail=0;foreach($tests as [$ok,$name,$detail]){echo ($ok?'PASS':'FAIL')."  $name".($detail?" :: $detail":'').PHP_EOL;if(!$ok)$fail++;}echo "\n".(count($tests)-$fail).'/'.count($tests)." passed\n";exit($fail?1:0);
