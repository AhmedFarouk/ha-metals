<?php
declare(strict_types=1);
require __DIR__.'/app/bootstrap.php';

use HM5\Core\{Config,Response,Schema,Security,Db,UpdateAuditService};
use HM5\Market\CollectorService;

Security::sendHeaders();Security::noStore();
try{Schema::assertReady();}catch(\Throwable $e){Response::json(['ok'=>false,'error'=>'migration_required','message'=>$e->getMessage(),'version'=>Config::version()],503);}
if(strtoupper((string)($_SERVER['REQUEST_METHOD']??'GET'))!=='POST')Response::json(['ok'=>false,'error'=>'method_not_allowed'],405);
if(Config::bool('PUBLIC_REFRESH_TOKEN_REQUIRED',true)&&!Security::checkPublicRefreshToken())Response::json(['ok'=>false,'error'=>'refresh_token_invalid'],403);

ignore_user_abort(true);@set_time_limit(25);
$mode=(string)($_POST['refresh_mode']??'browser_auto');if(!in_array($mode,['browser_auto','manual'],true))$mode='browser_auto';
$origin=$mode==='manual'?'manual_topbar':'browser_drain';
$runUuid=UpdateAuditService::startRun($mode==='manual'?'manual':'browser_auto',$origin,null,['path'=>(string)($_POST['path']??($_SERVER['HTTP_REFERER']??''))]);
$collector=new CollectorService();$summary=[];$overallStart=microtime(true);
try{
    $t=microtime(true);$before=$collector->scheduleStats();UpdateAuditService::step($runUuid,10,'preflight','Preflight / queue snapshot','success',(int)round((microtime(true)-$t)*1000),'Queue state captured',['schedule'=>$before]);

    $t=microtime(true);$boot=['skipped'=>true];
    try{$rows=(int)Db::pdo()->query("SELECT COUNT(*) FROM hm5_market_current WHERE country_code<>'GL' AND sell>0")->fetchColumn();if($rows===0)$boot=$collector->bootstrapOverview(Config::int('PUBLIC_BOOTSTRAP_OVERVIEW_BUDGET_SECONDS',12));}
    catch(\Throwable $e){$boot=['ok'=>false,'error'=>$e->getMessage()];}
    UpdateAuditService::step($runUuid,20,'bootstrap','Bootstrap market references',($boot['ok']??true)?'success':'warning',(int)round((microtime(true)-$t)*1000),($boot['error']??($boot['skipped']??false?'Not required':'Bootstrap checked')),$boot);

    $limit=$mode==='manual'?max(3,min(20,Config::int('MANUAL_REFRESH_DRAIN_LIMIT',10))):max(1,min(5,Config::int('PUBLIC_BROWSER_DRAIN_LIMIT_PER_REQUEST',3)));
    $budget=$mode==='manual'?max(8,min(22,Config::int('MANUAL_REFRESH_BUDGET_SECONDS',20))):max(4,min(16,Config::int('PUBLIC_BROWSER_DRAIN_BUDGET_SECONDS',14)));
    $t=microtime(true);$summary=$collector->drainDue($limit,$origin,$budget);
    $collectorStatus=(int)($summary['failed']??0)>0?'warning':'success';
    UpdateAuditService::step($runUuid,30,'collector_drain','Drain due sources',$collectorStatus,(int)round((microtime(true)-$t)*1000),'Collector finished',['attempted'=>$summary['attempted']??0,'success'=>$summary['success']??0,'failed'=>$summary['failed']??0,'remaining_due'=>$summary['remaining_due']??0,'runs'=>$summary['runs']??[]]);

    $t=microtime(true);$after=$collector->scheduleStats();$last=UpdateAuditService::latestDataUpdateAt();$verifyStatus=((int)($summary['attempted']??0)>0&&(int)($summary['success']??0)===0)?'warning':'success';
    UpdateAuditService::step($runUuid,40,'verify','Verify refresh result',$verifyStatus,(int)round((microtime(true)-$t)*1000),'Refresh verification completed',['schedule'=>$after,'last_data_update_at'=>$last]);

    $summary['due']=$summary['remaining_due']??$collector->dueCount();$summary['version']=Config::version();$summary['refresh_token']=Security::publicRefreshToken();$summary['refresh_mode']=$mode;$summary['run_uuid']=$runUuid;$summary['last_data_update_at']=$last;$summary['elapsed_total_ms']=(int)round((microtime(true)-$overallStart)*1000);
    UpdateAuditService::finishRun($runUuid,((int)($summary['failed']??0)>0?'warning':'success'),$summary,'Public refresh completed');
    $redirectTo=trim((string)($_POST['redirect_to']??''));
    if($redirectTo!==''&&str_starts_with($redirectTo,'/')&&!str_starts_with($redirectTo,'//'))Response::redirect($redirectTo);
    Response::json($summary);
}catch(\Throwable $e){
    UpdateAuditService::step($runUuid,99,'fatal','Unhandled refresh failure','error',(int)round((microtime(true)-$overallStart)*1000),$e->getMessage());
    UpdateAuditService::finishRun($runUuid,'error',$summary,$e->getMessage());
    Response::json(['ok'=>false,'error'=>'refresh_failed','message'=>$e->getMessage(),'run_uuid'=>$runUuid,'last_data_update_at'=>UpdateAuditService::latestDataUpdateAt(),'version'=>Config::version()],500);
}
