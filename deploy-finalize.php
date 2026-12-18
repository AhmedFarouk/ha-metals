<?php
declare(strict_types=1);
require __DIR__.'/app/bootstrap.php';
use HM5\Core\{Config,Schema,Security};
use HM5\Market\TimeSeriesService;
Security::sendHeaders();Security::noStore();$isCli=PHP_SAPI==='cli';
if(!$isCli){$given=(string)($_GET['token']??$_POST['token']??'');$expected=Config::get('CRON_TOKEN','');if($expected===''||$given===''||!hash_equals($expected,$given)){http_response_code(403);exit("Forbidden\n");}header('Content-Type: application/json; charset=utf-8');}
$out=['ok'=>false,'version'=>Config::version(),'migration'=>null,'timeseries'=>null,'cache_removed'=>0,'opcache_reset'=>false,'time'=>date(DATE_ATOM)];
try{$out['migration']=Schema::migrate();try{$out['timeseries']=(new TimeSeriesService())->recoverAll();}catch(\Throwable $te){$out['timeseries']=['ok'=>false,'error'=>$te->getMessage()];}$dir=__DIR__.'/storage/cache';foreach(glob($dir.'/*')?:[] as $f){if(is_file($f)&&basename($f)!=='.keep'&&@unlink($f))$out['cache_removed']++;}foreach(glob($dir.'/build-*.ready')?:[] as $f)@unlink($f);if(function_exists('opcache_reset'))$out['opcache_reset']=(bool)@opcache_reset();$marker=$dir.'/build-'.Config::version().'.ready';@file_put_contents($marker,date(DATE_ATOM));$out['deploy_marker']=basename($marker);$out['ok']=true;echo json_encode($out,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT).PHP_EOL;}catch(\Throwable $e){http_response_code(500);$out['error']=$e->getMessage();echo json_encode($out,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT).PHP_EOL;exit(1);}
