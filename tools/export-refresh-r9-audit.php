<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
use HM5\Market\SnapshotService as S;
use HM5\Integration\PriceExport as E;
use HM5\Integration\ExportRefresh;
$n=0;function verify(bool $v,string $name):void{global $n;if(!$v){echo "FAIL $name\n";exit(1);}echo 'PASS '.(++$n).' '.$name."\n";}
$now=date('Y-m-d H:i:s');$old=date('Y-m-d H:i:s',time()-3600);
$market=['sell'=>100,'buy'=>95,'basis'=>'local_consensus','source_count'=>3,'updated_at'=>$now];
$quotes=['average_buy'=>90,'average_sell'=>99,'highest_sell'=>105,'contributors'=>3,'updated_at'=>$old,'highest_source'=>'Source A'];
$r=S::mergeExternalStats([],$market,$quotes);
verify($r['average_sell']===100,'stored market sale used');verify($r['average_buy']===95.0,'stored market buy used');verify($r['highest_sell']===105,'actual last known maximum');verify($r['basis']==='mixed','mixed provenance');verify($r['metric_details']['highest_sell']['updated_at']===$old,'highest timestamp preserved');verify($r['highest_source']==='Source A','highest source preserved');
$f=E::format(E::options(['assets'=>'gold']),['gold'=>$r],null)['metals']['gold'];verify($f['prices']['average_sell']===100.0,'API emits numeric stored sale');verify($f['metric_details']['highest_sell']['freshness_state']==='offline','old maximum not advertised live');verify($f['metric_details']['average_sell']['freshness_state']==='live','fresh market sale differentiated');
$r=S::mergeExternalStats($quotes+['basis'=>'x'],$market,[]);verify($r['average_sell']===99,'direct quote takes priority');
$r=S::mergeExternalStats([],['sell'=>200,'buy'=>null,'basis'=>'global_theoretical_fallback','source_count'=>0,'updated_at'=>$now],[]);$f=E::format(E::options(['assets'=>'gold']),['gold'=>$r],null)['metals']['gold'];verify($f['prices']['average_sell']===200.0,'theoretical sale exported even without contributors');verify($f['basis']==='market_global_theoretical_fallback','theoretical basis explicit');verify($f['prices']['highest_sell']===null,'no fake maximum');verify($f['prices']['average_buy']===null,'no fake buy');
$r=S::mergeExternalStats([],[], $quotes);verify($r['average_sell']===99&&$r['basis']==='last_known_source_quotes','old direct data retained');
$r=S::mergeExternalStats([],['sell'=>100,'buy'=>1,'updated_at'=>$now],[]);verify($r['average_buy']===null,'invalid buy rejected');
$r=S::mergeExternalStats([],[],[]);verify($r['average_sell']===null&&$r['contributors']===0,'empty database not invented');
$o=E::options(['assets'=>'gold','metrics'=>'average_sell']);$d=E::format($o,['gold'=>S::mergeExternalStats([],$market,$quotes)],null);verify(array_keys($d['metals']['gold']['metric_details'])===['average_sell'],'selected metrics only');
$src=file_get_contents(dirname(__DIR__).'/app/Integration/ExportRefresh.php');verify(str_contains($src,'GET_LOCK(?,0)')&&str_contains($src,'RELEASE_LOCK(?)'),'global nonblocking lock and release');verify(str_contains($src,'UNIX_TIMESTAMP()-{$cooldown}')&&str_contains($src,'rowCount()!==1'),'atomic database cooldown');verify(str_contains($src,'drainDue($limit,$origin,$budget)')&&!str_contains($src,'->force('),'existing due scheduler without forced fetch');
$src=file_get_contents(dirname(__DIR__).'/app/Integration/PriceExport.php');verify(strpos($src,'self::options($_GET)')<strpos($src,'ExportRefresh::tick()'),'validate before triggering refresh');verify(strpos($src,'ExportRefresh::tick()')<strpos($src,'$data=self::collect($o)'),'refresh before collecting response');
putenv('EXPORT_AUTO_REFRESH_ENABLED=0');verify(ExportRefresh::tick()['state']==='disabled','opt-out returns without DB');putenv('EXPORT_AUTO_REFRESH_ENABLED');
echo "ALL $n R9 CHECKS PASSED\n";
