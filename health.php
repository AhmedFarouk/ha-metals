<?php
declare(strict_types=1);
require __DIR__.'/app/bootstrap.php';
use HM5\Core\{Config,Db,Schema,Security,UpdateAuditService};
use HM5\Market\{CollectorService,TimeSeriesService};
Security::sendHeaders();Security::noStore();header('Content-Type: application/json; charset=utf-8');
$storage=__DIR__.'/storage';$fileVersion=trim((string)@file_get_contents(__DIR__.'/VERSION'));$appVersion=Config::version();
$requirements=[
    'php_8_plus'=>version_compare(PHP_VERSION,'8.0.0','>='),
    'http_transport'=>function_exists('curl_init')||(bool)ini_get('allow_url_fopen'),
    'curl'=>function_exists('curl_init'),
    'pdo_mysql'=>in_array('mysql',PDO::getAvailableDrivers(),true),
    'json'=>extension_loaded('json'),'openssl'=>extension_loaded('openssl'),
    'storage_writable'=>is_dir($storage)?is_writable($storage):is_writable(__DIR__),
];
$critical=['php_8_plus','http_transport','pdo_mysql','json','openssl','storage_writable'];$missing=array_values(array_filter($critical,fn($k)=>!($requirements[$k]??false)));
if($missing){http_response_code(500);echo json_encode(['ok'=>false,'version'=>$appVersion,'php'=>PHP_VERSION,'requirements'=>$requirements,'missing'=>$missing,'error'=>'server_requirements_missing','time'=>date(DATE_ATOM)],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);exit;}
try{
    Schema::assertReady();$pdo=Db::pdo();
    $schemaVersion=(string)($pdo->query("SELECT meta_value FROM hm5_meta WHERE meta_key='schema_version'")->fetchColumn()?:'');$buildVersion=(string)($pdo->query("SELECT meta_value FROM hm5_meta WHERE meta_key='build_version'")->fetchColumn()?:$schemaVersion);
    $marker=__DIR__.'/storage/cache/build-'.$appVersion.'.ready';$deployFinalized=is_file($marker);$consistent=$fileVersion===$appVersion&&$schemaVersion===$appVersion&&$buildVersion===$appVersion;
    $row=$pdo->query("SELECT COUNT(*) sources,SUM(is_enabled=1) enabled,SUM(health_class='healthy') healthy,SUM(health_class='stale') stale,SUM(health_class='blocked_by_origin') blocked,SUM(health_class='parser_error') parser_errors,SUM(health_class='missing_api_key') missing_api_key,SUM(status IN ('error','blocked')) errors,MAX(last_success_at) last_success FROM hm5_sources WHERE is_deleted=0")->fetch();
    $collector=new CollectorService();$schedule=$collector->scheduleStats();$due=(int)$schedule['due'];
    $markets=(int)$pdo->query("SELECT COUNT(*) FROM hm5_market_current")->fetchColumn();$candles=(int)$pdo->query("SELECT COUNT(*) FROM hm5_candles")->fetchColumn();$timeseries=(new TimeSeriesService())->stats();$indicators=(int)$pdo->query("SELECT COUNT(*) FROM hm5_indicators_current WHERE sample_count>=20 AND direction<>'warming'")->fetchColumn();$lastDataUpdate=UpdateAuditService::latestDataUpdateAt();$logCounts=UpdateAuditService::counts();$lastUpdateRun=$pdo->query("SELECT run_uuid,trigger_type,origin,lane,status,started_at,finished_at,duration_ms,sources_attempted,sources_succeeded,sources_failed,sources_due_after,last_data_update_at,message FROM hm5_update_runs ORDER BY id DESC LIMIT 1")->fetch()?:null;
    $schedulerState=$due===0?'healthy':(((int)($schedule['seriously_overdue']??0)>0|| (int)($schedule['max_lag_seconds']??0)>600)?'degraded':'catching_up');
    $ok=$consistent;
    if(!$ok)http_response_code(500);
    echo json_encode(['ok'=>$ok,'version'=>$appVersion,'build'=>['file'=>$fileVersion,'app'=>$appVersion,'schema'=>$schemaVersion,'db_build'=>$buildVersion,'consistent'=>$consistent,'deploy_finalized'=>$deployFinalized,'marker'=>$deployFinalized?basename($marker):null],'environment'=>Config::get('APP_ENV','production'),'php'=>PHP_VERSION,'requirements'=>$requirements,'db'=>true,'sources'=>$row,'due_sources'=>$due,'scheduler_state'=>$schedulerState,'schedule'=>$schedule,'market_rows'=>$markets,'candle_rows'=>$candles,'timeseries'=>$timeseries,'ready_indicators'=>$indicators,'last_data_update_at'=>$lastDataUpdate,'update_logs'=>$logCounts,'last_update_run'=>$lastUpdateRun,'log_table_max_rows'=>max(100,Config::int('LOG_TABLE_MAX_ROWS',5000)),'external_cron'=>['recommended_seconds'=>Config::int('EXTERNAL_CRON_RECOMMENDED_SECONDS',60),'parallel_lanes'=>max(1,min(3,Config::int('PUBLIC_SCHEDULER_CONCURRENCY',3)))],'time'=>date(DATE_ATOM)],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);exit;
}catch(Throwable $e){http_response_code(500);$debug=Config::bool('APP_DEBUG',false);echo json_encode(['ok'=>false,'version'=>$appVersion,'php'=>PHP_VERSION,'requirements'=>$requirements,'error'=>'database_or_schema_error','message'=>$debug?$e->getMessage():'Database/schema initialization failed. Run deploy-finalize.php once and check the server error log.','time'=>date(DATE_ATOM)],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);exit;}
