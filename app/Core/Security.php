<?php
declare(strict_types=1);
namespace HM5\Core;

final class Security
{
    public static function sendHeaders():void
    {
        if(headers_sent())return;
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('X-Frame-Options: SAMEORIGIN');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
        header("Content-Security-Policy: default-src 'self'; img-src 'self' data: https:; style-src 'self' 'unsafe-inline'; script-src 'self' 'unsafe-inline'; connect-src 'self'; font-src 'self' data:; frame-ancestors 'self'; base-uri 'self'; form-action 'self'");
        if((!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off')||strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO']??''))==='https')header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
        header('X-HA-Metals-Version: '.Config::version());
    }
    public static function noStore():void
    {
        if(headers_sent())return;header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');header('Pragma: no-cache');header('Expires: 0');header('CDN-Cache-Control: no-store');header('Surrogate-Control: no-store');
    }
    public static function startSession():void
    {
        if(session_status()===PHP_SESSION_ACTIVE)return;
        ini_set('session.use_strict_mode','1');session_name('hm5_admin');$path=MaintenanceService::sessionDirectory();if((is_dir($path)||@mkdir($path,0700,true))&&is_writable($path)){
            session_save_path($path);
            // Check once per minute of admin activity; no external Cron is required.
            $marker=$path.'/.cleanup-last-check';
            if(!is_file($marker)||(int)@filemtime($marker)<time()-60){
                $result=MaintenanceService::cleanSessions();
                if(!isset($result['error']))@touch($marker);
            }
        }session_set_cookie_params(['httponly'=>true,'secure'=>(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off'),'samesite'=>'Lax','path'=>Config::basePath()?:'/']);session_start();
    }
    public static function csrf():string{self::startSession();if(empty($_SESSION['csrf']))$_SESSION['csrf']=bin2hex(random_bytes(24));return (string)$_SESSION['csrf'];}
    public static function checkCsrf():bool{self::startSession();$given=(string)($_POST['_csrf']??($_SERVER['HTTP_X_CSRF_TOKEN']??''));return $given!==''&&hash_equals((string)($_SESSION['csrf']??''),$given);}
    public static function collectorToken(?int $bucket=null):string{$bucket=$bucket??intdiv(time(),600);return hash_hmac('sha256','collector|'.$bucket,Config::appKey());}
    public static function checkCollectorToken(?string $given=null):bool{$given=$given??(string)($_SERVER['HTTP_X_HM5_COLLECTOR']??'');if($given==='')return false;$bucket=intdiv(time(),600);return hash_equals(self::collectorToken($bucket),$given)||hash_equals(self::collectorToken($bucket-1),$given);}
    public static function publicRefreshToken(?int $bucket=null):string{$bucket=$bucket??intdiv(time(),1800);return hash_hmac('sha256','public-refresh|'.$bucket,Config::appKey());}
    public static function checkPublicRefreshToken(?string $given=null):bool{$given=$given??(string)($_POST['refresh_token']??'');if($given==='')return false;$b=intdiv(time(),1800);return hash_equals(self::publicRefreshToken($b),$given)||hash_equals(self::publicRefreshToken($b-1),$given);}
    public static function admin():bool{self::startSession();return ($_SESSION['admin']??false)===true;}
    public static function requireAdmin():void{if(!self::admin())Response::redirect((Config::basePath()?:'').'/admin/login');}
    public static function clientIp():string
    {
        $ip=(string)($_SERVER['REMOTE_ADDR']??'unknown');return substr($ip,0,64);
    }
}
