<?php
declare(strict_types=1);
require __DIR__.'/app/bootstrap.php';
use HM5\Core\{Config,Schema,Security};
use HM5\Admin\{SeoIntelligenceService,SeoOptimizer};
Security::sendHeaders();Security::noStore();header('X-Robots-Tag: noindex, nofollow');
if(PHP_SAPI!=='cli'){
    $given=(string)($_SERVER['HTTP_X_CRON_TOKEN']??$_GET['token']??'');$expected=Config::get('CRON_TOKEN','');
    if($expected===''||$given===''||!hash_equals($expected,$given)){http_response_code(403);exit('Forbidden');}
    header('Content-Type: application/json; charset=utf-8');@set_time_limit(55);
}
try{
    Schema::assertReady();$before=\HM5\Core\SiteSettings::get('seo_gsc_last_sync');(new SeoIntelligenceService())->syncIfDue();
    $result=SeoOptimizer::runIfDue($before!==\HM5\Core\SiteSettings::get('seo_gsc_last_sync'));if(($result['status']??'')==='error')http_response_code(503);
    echo json_encode($result,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR).PHP_EOL;
}catch(\Throwable $e){\HM5\Core\Logger::error('seo_cron_failed',['type'=>get_class($e)]);http_response_code(503);echo '{"status":"error"}';}
