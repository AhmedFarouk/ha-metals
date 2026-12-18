<?php
declare(strict_types=1);
namespace HM5\Core;

final class Response
{
    public static function json(array $data,int $status=200):void
    {
        http_response_code($status);header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');header('Pragma: no-cache');header('Expires: 0');header('CDN-Cache-Control: no-store');header('Surrogate-Control: no-store');header('X-HA-Metals-Version: '.Config::version());
        echo json_encode($data,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_INVALID_UTF8_SUBSTITUTE);exit;
    }
    public static function html(string $html,int $status=200):void
    {
        http_response_code($status);header('Content-Type: text/html; charset=utf-8');header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');header('Pragma: no-cache');header('Expires: 0');header('CDN-Cache-Control: no-store');header('Surrogate-Control: no-store');header('X-HA-Metals-Version: '.Config::version());echo $html;exit;
    }
    public static function redirect(string $url,int $status=302):void{header('Location: '.$url,true,$status);exit;}
}
