<?php
declare(strict_types=1);
require __DIR__.'/app/bootstrap.php';
use HM5\Core\{Config,Schema,Security};
Security::sendHeaders();Security::noStore();$isCli=PHP_SAPI==='cli';
if(!$isCli){$given=(string)($_GET['token']??$_POST['token']??'');$expected=Config::get('CRON_TOKEN','');if($expected===''||$given===''||!hash_equals($expected,$given)){http_response_code(403);exit("Forbidden\n");}header('Content-Type: application/json; charset=utf-8');}
try{$r=Schema::migrate();echo json_encode($r,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT).PHP_EOL;}catch(\Throwable $e){http_response_code(500);echo json_encode(['ok'=>false,'error'=>'migration_failed','message'=>$e->getMessage(),'version'=>Config::version()],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT).PHP_EOL;exit(1);}
