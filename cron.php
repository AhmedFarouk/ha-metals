<?php
declare(strict_types=1);
require __DIR__.'/app/bootstrap.php';
use HM5\Core\{Config,Schema,Db,Security,UpdateAuditService};
use HM5\Market\{CollectorService,TimeSeriesService};

Security::sendHeaders();Security::noStore();$isCli=PHP_SAPI==='cli';$lane=1;
if(!$isCli){
    $given=(string)($_GET['token']??($_SERVER['HTTP_X_CRON_TOKEN']??''));$expected=Config::get('CRON_TOKEN','');
    if($expected===''||$given===''||!hash_equals($expected,$given)){http_response_code(403);exit("Forbidden\n");}
    $lane=max(1,min(3,(int)($_GET['lane']??1)));ignore_user_abort(true);@set_time_limit(55);header('Content-Type: application/json; charset=utf-8');
}
try{Schema::assertReady();}catch(\Throwable $e){http_response_code(503);echo json_encode(['ok'=>false,'error'=>'migration_required','message'=>$e->getMessage(),'version'=>Config::version()]);exit;}

$origin=$isCli?'cron_cli':'external_cron_lane_'.$lane;$runUuid=UpdateAuditService::startRun('cron',$origin,$lane,['sapi'=>PHP_SAPI]);$collector=new CollectorService();$summary=[];$started=microtime(true);
try{
    if($isCli||$lane===1){try{$summary['seo_optimizer']=\HM5\Admin\SeoOptimizer::runIfDue();}catch(\Throwable $e){$summary['seo_optimizer']=['status'=>'error'];}}
    $t=microtime(true);$before=$collector->scheduleStats();
    UpdateAuditService::step($runUuid,10,'preflight','Schema + scheduler preflight','success',(int)round((microtime(true)-$t)*1000),'Preflight passed',['version'=>Config::version(),'schedule'=>$before,'db_time'=>Db::pdo()->query('SELECT NOW()')->fetchColumn()]);

    $t=microtime(true);$boot=['skipped'=>true];
    try{$rows=(int)Db::pdo()->query("SELECT COUNT(*) FROM hm5_market_current WHERE country_code<>'GL' AND sell>0")->fetchColumn();if($rows===0)$boot=$collector->bootstrapOverview(12);}catch(\Throwable $e){$boot=['ok'=>false,'error'=>$e->getMessage()];}
    UpdateAuditService::step($runUuid,20,'bootstrap','Bootstrap references',($boot['ok']??true)?'success':'warning',(int)round((microtime(true)-$t)*1000),$boot['error']??(($boot['skipped']??false)?'Not required':'Bootstrap completed'),$boot);

    $budget=max(10,min(50,Config::int('CRON_BUDGET_SECONDS',Config::int('PUBLIC_SOURCE_WORKER_MAX_EXECUTION_SECONDS',45))));
    $t=microtime(true);$summary=array_merge($summary,$collector->drainDue(60,$origin,$budget));$collectorStatus=(int)($summary['failed']??0)>0?'warning':'success';
    UpdateAuditService::step($runUuid,30,'collector','Fetch due sources',$collectorStatus,(int)round((microtime(true)-$t)*1000),'Collector drain completed',['attempted'=>$summary['attempted']??0,'success'=>$summary['success']??0,'failed'=>$summary['failed']??0,'remaining_due'=>$summary['remaining_due']??0,'runs'=>$summary['runs']??[]]);

    $ts=new TimeSeriesService();$t=microtime(true);
    try{$summary['timeseries_heartbeat']=$ts->heartbeat($isCli||$lane===1);UpdateAuditService::step($runUuid,40,'timeseries_heartbeat','Time-series heartbeat','success',(int)round((microtime(true)-$t)*1000),'Heartbeat completed',$summary['timeseries_heartbeat']);}
    catch(\Throwable $e){$summary['timeseries_error']=$e->getMessage();UpdateAuditService::step($runUuid,40,'timeseries_heartbeat','Time-series heartbeat','error',(int)round((microtime(true)-$t)*1000),$e->getMessage());}

    $t=microtime(true);
    if($isCli||$lane===1){
        try{$summary['timeseries_recovery']=$ts->recoverIfSparse();UpdateAuditService::step($runUuid,50,'timeseries_recovery','Sparse time-series recovery','success',(int)round((microtime(true)-$t)*1000),'Recovery check completed',$summary['timeseries_recovery']);}
        catch(\Throwable $e){$summary['timeseries_recovery_error']=$e->getMessage();UpdateAuditService::step($runUuid,50,'timeseries_recovery','Sparse time-series recovery','warning',(int)round((microtime(true)-$t)*1000),$e->getMessage());}
    }else UpdateAuditService::step($runUuid,50,'timeseries_recovery','Sparse time-series recovery','skipped',0,'Lane 1/CLI only');
    try{$summary['timeseries']=$ts->stats();}catch(\Throwable $e){$summary['timeseries_error']=$e->getMessage();}

    $t=microtime(true);
    if($isCli||$lane===1){
        $pdo=Db::pdo();$runDays=max(7,Config::int('SOURCE_RUN_RETENTION_DAYS',30));$candleDays=max(30,Config::int('CANDLE_RETENTION_DAYS',90));$analyticsDays=max(30,Config::int('ANALYTICS_RETENTION_DAYS',365));
        $cleanup=[];$cleanup['source_runs']=$pdo->exec("DELETE FROM hm5_source_runs WHERE created_at < DATE_SUB(NOW(),INTERVAL {$runDays} DAY)");UpdateAuditService::syncCounter('hm5_source_runs');$cleanup['candles']=$pdo->exec("DELETE FROM hm5_candles WHERE period_start < DATE_SUB(NOW(),INTERVAL {$candleDays} DAY)");$cleanup['global_series']=$pdo->exec("DELETE FROM hm5_global_series WHERE period_start < DATE_SUB(NOW(),INTERVAL 30 DAY)");if(Config::bool('ANALYTICS_ENABLED',true))$cleanup['analytics']=$pdo->exec("DELETE FROM hm5_analytics_events WHERE created_at < DATE_SUB(NOW(),INTERVAL {$analyticsDays} DAY)");$summary['maintenance']=true;$summary['cleanup']=$cleanup;
        UpdateAuditService::step($runUuid,60,'maintenance','Retention maintenance','success',(int)round((microtime(true)-$t)*1000),'Retention cleanup completed',$cleanup);
    }else{$summary['maintenance']=false;UpdateAuditService::step($runUuid,60,'maintenance','Retention maintenance','skipped',0,'Lane 1/CLI only');}

    $t=microtime(true);$after=$collector->scheduleStats();$last=UpdateAuditService::latestDataUpdateAt();$verifyStatus=(int)($summary['attempted']??0)>0&&(int)($summary['success']??0)===0?'warning':'success';
    UpdateAuditService::step($runUuid,70,'verify','Post-update verification',$verifyStatus,(int)round((microtime(true)-$t)*1000),'Cron verification completed',['schedule_before'=>$before,'schedule_after'=>$after,'last_data_update_at'=>$last,'timeseries'=>$summary['timeseries']??null]);

    $summary['version']=Config::version();$summary['lane']=$lane;$summary['origin']=$origin;$summary['run_uuid']=$runUuid;$summary['last_data_update_at']=$last;$summary['recommended_parallel_lanes']=max(1,min(3,Config::int('PUBLIC_SCHEDULER_CONCURRENCY',3)));$summary['elapsed_total_ms']=(int)round((microtime(true)-$started)*1000);
    UpdateAuditService::step($runUuid,80,'complete','Finalize cron run','success',0,'Cron run finalized',['elapsed_ms'=>$summary['elapsed_total_ms']]);
    UpdateAuditService::finishRun($runUuid,((int)($summary['failed']??0)>0?'warning':'success'),$summary,'Cron update completed');
    echo json_encode($summary,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT).PHP_EOL;
}catch(\Throwable $e){
    UpdateAuditService::step($runUuid,99,'fatal','Unhandled cron failure','error',(int)round((microtime(true)-$started)*1000),$e->getMessage());
    UpdateAuditService::finishRun($runUuid,'error',$summary,$e->getMessage());http_response_code(500);echo json_encode(['ok'=>false,'error'=>'cron_failed','message'=>$e->getMessage(),'run_uuid'=>$runUuid,'version'=>Config::version()],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT).PHP_EOL;
}
