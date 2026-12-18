<?php
declare(strict_types=1);
$root=dirname(__DIR__);$tests=[];$a=function(bool $ok,string $name,string $detail='')use(&$tests){$tests[]=[$ok,$name,$detail];};$r=static fn(string $p)=>(string)file_get_contents($p);
$collector=$r($root.'/app/Market/CollectorService.php');$schema=$r($root.'/database/schema.sql');$refresh=$r($root.'/refresh.php');$cron=$r($root.'/cron.php');$app=$r($root.'/app/Core/App.php');$updates=$r($root.'/app/Views/admin_updates.php');$sourcesView=$r($root.'/app/Views/admin_sources.php');$systemView=$r($root.'/app/Views/admin_system.php');$health=$r($root.'/health.php');
$a(str_contains($collector,"is_deleted=0 AND is_enabled=1 AND (next_due_at IS NULL OR next_due_at<=NOW())"),'global queue includes every enabled due source');
$claimStart=strpos($collector,'public function claimDue');$claimEnd=strpos($collector,'public function runNextDue',$claimStart?:0);$claim=$claimStart!==false?substr($collector,$claimStart,($claimEnd!==false?$claimEnd:strlen($collector))-$claimStart):'';$a(!preg_match('/WHERE[^;\n]+country_code=\?/i',$claim),'claim queue does not filter by country');
$a(str_contains($collector,"COALESCE(next_due_at,'1970-01-01 00:00:00') ASC, COALESCE(last_attempt_at,'1970-01-01 00:00:00') ASC"),'oldest due/attempt ordering prevents starvation');$a(!str_contains($claim,'CASE WHEN country_code'),'viewed market cannot promote sources in steady-state queue');
$duePos=strpos($collector,"COALESCE(next_due_at,'1970-01-01 00:00:00') ASC");$priPos=strpos($collector,'priority ASC');$a($duePos!==false&&$priPos!==false&&$duePos<$priPos,'due time outranks source priority');
$a(substr_count($collector,'$interval=$this->sourceInterval($source,$r)')>=3,'success skip failure all use source cadence');
$a(str_contains($collector,'$configured=max(30,(int)($source[\'refresh_seconds\']??60))'),'refresh_seconds authoritative');
$a(!str_contains(strtolower($collector),'exponential'),'no exponential scheduler backoff');
$a(!preg_match('/markFailure[\s\S]{0,900}pow\s*\(/i',$collector),'no failure pow/backoff');
$a(str_contains($collector,'scheduleStats()'),'scheduler health statistics');
$a(str_contains($collector,'seriously_overdue'),'overdue monitoring');
$a(str_contains($collector,'drainDue('),'manual fair drain exists');
$a(str_contains($refresh,'drainDue(')&&str_contains($refresh,"'browser_drain'"),'public refresh uses global fair queue');
$a(str_contains($cron,'drainDue(')&&str_contains($cron,"'cron_cli'")&&str_contains($cron,"'external_cron_lane_'"),'cron uses same fair queue');
foreach(['runtime-clean-553.js','portal.js','comparison.js','admin-scheduler.js'] as $js){$txt=$r($root.'/public/assets/js/'.$js);$a(str_contains($txt,'Promise.allSettled'),$js.' concurrent waves');$a(str_contains($txt,'schedulerConcurrency'),$js.' respects global concurrency config');$a(str_contains($txt,'/refresh.php'),$js.' uses physical refresh endpoint');}
foreach(['market.php','overview.php','country.php','comparison.php'] as $v){$txt=$r($root.'/app/Views/'.$v);$a(str_contains($txt,'schedulerConcurrency'),$v.' exports scheduler concurrency');$a(str_contains($txt,'schedulerTickSeconds'),$v.' exports scheduler tick');}
$a(str_contains($app,'/admin/updates/run-all'),'admin update-all-due action');$a(str_contains($app,'/admin/updates/force-all')&&str_contains((string)file_get_contents($root.'/app/Admin/AdminService.php'),'queueAllSourcesNow'),'admin force-all queue action');$a(str_contains($updates,'تحديث جميع المصادر المستحقة الآن'),'admin update-all button');$a(str_contains($updates,'Refresh seconds')||str_contains($updates,'حسب Refresh seconds'),'updates explains per-source cadence');$a(str_contains($sourcesView,'الفشل لا يخرجه من الجدولة'),'source page documents failure cadence');$a(str_contains($systemView,'سلامة جدولة جميع المصادر'),'system health covers scheduler');$a(str_contains($health,"'schedule'")||str_contains($health,'scheduleStats'),'health endpoint exposes scheduler stats');
// Every built-in source tuple must be enabled at seed time. A source may later be explicitly disabled by the administrator.
preg_match_all("/^\\s*\\('([a-z0-9_\\-]+)'\\s*,\\s*'[^']*'\\s*,\\s*'[^']*'\\s*,\\s*'([^']+)'\\s*,.*$/m",$schema,$m,PREG_SET_ORDER);$sourceLines=[];foreach($m as $row){$line=$row[0];if(str_contains($line,"'new',NOW(),NOW(),NOW())"))$sourceLines[$row[1]]=$line;}
$a(count($sourceLines)>=50,'broad seeded source catalog',(string)count($sourceLines));foreach($sourceLines as $code=>$line)$a((bool)preg_match("/,\\s*1\\s*,\\s*'new'\\s*,NOW\\(\\),NOW\\(\\),NOW\\(\\)\\)\\s*,?$/",trim($line)),'seed source enabled '.$code);
foreach(['goldapi_gold','goldapi_silver','metals_dev_daily','metals_dev_lbma'] as $code)$a(isset($sourceLines[$code]),'API/quota source stays in scheduler '.$code);
$fail=0;foreach($tests as [$ok,$name,$detail]){echo ($ok?'PASS':'FAIL')."  $name".($detail!==''?" :: $detail":'').PHP_EOL;if(!$ok)$fail++;}echo "\n".(count($tests)-$fail).'/'.count($tests)." passed\n";exit($fail?1:0);
