<?php
declare(strict_types=1);
require __DIR__.'/app/bootstrap.php';
use HM5\Core\{Config,Db,Schema,Security};
use HM5\Market\{CollectorService,TimeSeriesService};
Security::sendHeaders();Security::noStore();$isCli=PHP_SAPI==='cli';
if(!$isCli){$given=(string)($_GET['token']??$_POST['token']??'');$expected=Config::get('CRON_TOKEN','');if($expected===''||$given===''||!hash_equals($expected,$given)){http_response_code(403);exit("Forbidden\n");}ignore_user_abort(true);@set_time_limit(55);header('Content-Type: application/json; charset=utf-8');}
try{Schema::assertReady();$pdo=Db::pdo();$collector=new CollectorService();$bootstrap=[];foreach(['gold'=>'yahoo_gold','silver'=>'yahoo_silver'] as $asset=>$code){$st=$pdo->prepare("SELECT COUNT(*) FROM hm5_global_series WHERE asset=? AND period_start>=DATE_SUB(NOW(),INTERVAL 30 DAY)");$st->execute([$asset]);if((int)$st->fetchColumn()<20)$bootstrap[$asset]=$collector->force($code,'timeseries_rebuild',10,true);} $ts=new TimeSeriesService();$recovery=$ts->recoverAll();$heartbeat=$ts->heartbeat(true);echo json_encode(['ok'=>(bool)($recovery['ok']??false),'version'=>Config::version(),'history_bootstrap'=>$bootstrap,'recovery'=>$recovery,'heartbeat'=>$heartbeat,'stats'=>$ts->stats(),'time'=>date(DATE_ATOM)],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT).PHP_EOL;}catch(\Throwable $e){http_response_code(500);echo json_encode(['ok'=>false,'error'=>$e->getMessage(),'version'=>Config::version()],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT).PHP_EOL;exit(1);}
