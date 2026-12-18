<?php
declare(strict_types=1);
namespace HM5\Core;

final class Config
{
    private static array $values=[];
    private static string $root='';

    public static function boot(string $root):void
    {
        self::$root=$root;
        $file=$root.'/.env';
        if(is_file($file)) self::loadFile($file);
        foreach($_ENV as $k=>$v) if(is_string($k)) self::$values[$k]=(string)$v;
        foreach($_SERVER as $k=>$v) if(is_string($k)&&is_scalar($v)&&preg_match('/^[A-Z][A-Z0-9_]+$/',$k)) self::$values[$k]=(string)$v;
    }

    private static function loadFile(string $file):void
    {
        $lines=file($file,FILE_IGNORE_NEW_LINES|FILE_SKIP_EMPTY_LINES)?:[];
        foreach($lines as $line){
            $line=trim($line);
            if($line===''||str_starts_with($line,'#')||!str_contains($line,'=')) continue;
            [$k,$v]=array_map('trim',explode('=',$line,2));
            if($k==='') continue;
            if((str_starts_with($v,'"')&&str_ends_with($v,'"'))||(str_starts_with($v,"'")&&str_ends_with($v,"'"))) $v=substr($v,1,-1);
            self::$values[$k]=$v;
        }
    }

    public static function get(string $key,?string $default=null):string
    {
        $v=self::$values[$key]??getenv($key);
        return ($v===false||$v===null||$v==='')?(string)($default??''):(string)$v;
    }
    /** No predictable signing key may be used by a deployed instance. */
    public static function appKey():string
    {
        $key=self::get('APP_KEY');
        if(strlen($key)<48||preg_match('/change[_ -]?me|change_to|example|^test$/i',$key))throw new \RuntimeException('Configure a unique random APP_KEY (at least 48 characters).');
        return $key;
    }
    public static function int(string $key,int $default=0):int{return (int)self::get($key,(string)$default);}
    public static function float(string $key,float $default=0.0):float{return (float)self::get($key,(string)$default);}
    public static function bool(string $key,bool $default=false):bool
    {
        $v=strtolower(self::get($key,$default?'true':'false'));
        return in_array($v,['1','true','yes','on'],true);
    }
    public static function root():string{return self::$root;}
    public static function version():string
    {
        static $version=null;
        if($version!==null)return $version;
        $file=self::$root.'/VERSION';
        $version=is_file($file)?trim((string)file_get_contents($file)):'5.6.0';
        return $version!==''?$version:'5.6.0';
    }
    /**
     * Content-addressed asset token.
     * Keeps long browser caching safe even when a hotfix is published under
     * the same application version.
     */
    public static function assetVersion(string $relativePath):string
    {
        static $cache=[];
        $relativePath=ltrim(str_replace('\\','/',$relativePath),'/');
        if(isset($cache[$relativePath])) return $cache[$relativePath];
        $file=self::$root.'/'.$relativePath;
        $hash=is_file($file)?@sha1_file($file):false;
        $suffix=is_string($hash)&&$hash!==''?substr($hash,0,12):(string)(is_file($file)?@filemtime($file):time());
        return $cache[$relativePath]=self::version().'-'.$suffix;
    }

    public static function basePath():string
    {
        $configured=rtrim(self::get('APP_BASE_PATH',''),'/');
        if($configured!=='') return $configured==='/'?'':$configured;
        $script=(string)($_SERVER['SCRIPT_NAME']??'');
        $dir=str_replace('\\','/',dirname($script));
        return $dir==='/'||$dir==='.'?'':rtrim($dir,'/');
    }
}
