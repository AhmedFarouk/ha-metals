<?php
declare(strict_types=1);

spl_autoload_register(static function(string $class):void{
    $prefix='HM5\\';
    if(!str_starts_with($class,$prefix)) return;
    $relative=substr($class,strlen($prefix));
    $file=__DIR__.'/'.str_replace('\\','/',$relative).'.php';
    if(is_file($file)) require $file;
});

use HM5\Core\Config;
use HM5\Core\Logger;

Config::boot(dirname(__DIR__));
date_default_timezone_set(Config::get('APP_TIMEZONE','Africa/Cairo'));
error_reporting(E_ALL);
ini_set('display_errors',Config::bool('APP_DEBUG',false)?'1':'0');
set_exception_handler(static function(Throwable $e):void{
    Logger::error('uncaught',['type'=>get_class($e),'message'=>$e->getMessage(),'file'=>$e->getFile(),'line'=>$e->getLine()]);
    if(PHP_SAPI==='cli'){fwrite(STDERR,$e.PHP_EOL);exit(1);} 
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok'=>false,'error'=>'internal_error','message'=>Config::bool('APP_DEBUG',false)?$e->getMessage():'Unexpected server error'],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
});
