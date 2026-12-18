<?php
declare(strict_types=1);
$root=dirname(__DIR__);$r=static fn($f)=>(string)file_get_contents($f);$tests=[];$a=function(bool $ok,string $name)use(&$tests){$tests[]=[$ok,$name];};
$schema=$r($root.'/database/schema.sql');$app=$r($root.'/app/Core/App.php');$audit=$r($root.'/app/Core/UpdateAuditService.php');$cron=$r($root.'/cron.php');$refresh=$r($root.'/refresh.php');$overview=$r($root.'/app/Views/overview.php');$market=$r($root.'/app/Views/market.php');$partial=$r($root.'/app/Views/_public_update_status.php');$topbar=$r($root.'/public/assets/js/topbar-refresh-560.js');$system=$r($root.'/app/Views/admin_system.php');$logs=$r($root.'/app/Views/admin_logs.php');
$a(trim($r($root.'/VERSION'))==='5.8.0','version 5.8.0');
foreach(['hm5_update_runs','hm5_update_steps','hm5_page_refresh_logs'] as $t)$a(str_contains($schema,'CREATE TABLE IF NOT EXISTS '.$t),'schema '.$t);
$a(str_contains($audit,'MaintenanceService::pruneTable($table)')&&str_contains($r($root.'/app/Core/MaintenanceService.php'),'ORDER BY id ASC LIMIT'),'incremental configurable retention');
$a(str_contains($cron,"'preflight'")&&str_contains($cron,"'collector'")&&str_contains($cron,"'timeseries_heartbeat'")&&str_contains($cron,"'verify'")&&str_contains($cron,"'complete'"),'cron step-by-step audit');
$a(str_contains($refresh,"startRun('public_refresh'")||str_contains($refresh,'startRun('),'public/manual refresh run audit');
$a(str_contains($app,"/api/v5/page-refresh-log")&&str_contains($app,"/admin/system/logs/clear"),'log API + clear route');
$a(!str_contains($overview,'overview-kpis-v4'),'overview legacy KPI strip removed');
$a(!str_contains($market,'id="puritySelect"')&&!str_contains($market,'detail-control-v4'),'detail top purity control removed');
$a(str_contains($partial,'globalLastUpdated')&&str_contains($partial,'manualRefreshButton')&&str_contains($partial,'refresh_mode" value="manual'),'topbar timestamp + manual refresh');
$a(str_contains($topbar,'hm5:manual-refresh')&&str_contains($topbar,'logPageRefresh'),'topbar live refresh integration');
$a(str_contains($system,'/admin/system/logs/clear')&&str_contains($system,'تنظيف أقدم السجلات فقط'),'safe maintenance clean logs control');
$a(str_contains($logs,'دورات تحديث البيانات')&&str_contains($logs,'خطوات التحقق من التحديث')&&str_contains($logs,'تحديث الأسعار داخل الصفحات'),'diagnostic log screens');
$a(str_contains($r($root.'/public/assets/js/runtime-clean-553.js'),'logPageRefresh')&&str_contains($r($root.'/public/assets/js/portal.js'),'logPageRefresh')&&str_contains($r($root.'/public/assets/js/comparison.js'),'logPageRefresh'),'AJAX page refresh logging all public modes');
$a(str_contains($r($root.'/health.php'),'update_logs')&&str_contains($r($root.'/health.php'),'last_update_run'),'health audit visibility');
$fail=0;foreach($tests as [$ok,$name]){echo ($ok?'PASS':'FAIL')."  {$name}\n";if(!$ok)$fail++;}echo "\n".(count($tests)-$fail).'/'.count($tests)." passed\n";exit($fail?1:0);
