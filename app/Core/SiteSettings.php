<?php
declare(strict_types=1);
namespace HM5\Core;

/** Public branding and policy options; secrets remain in .env. */
final class SiteSettings
{
    private static ?array $cache=null;
    public static function all():array
    {
        if(self::$cache!==null)return self::$cache;
        try{$rows=Db::pdo()->query('SELECT setting_key,setting_value FROM hm5_settings')->fetchAll();$out=[];foreach($rows as $r)$out[$r['setting_key']]=(string)$r['setting_value'];return self::$cache=$out;}
        catch(\Throwable){return self::$cache=[];}
    }
    public static function get(string $key,string $default=''):string{return self::all()[$key]??$default;}
    public static function invalidate():void{self::$cache=null;}
    public static function logo():string{return self::get('brand_logo_path');}
    public static function logoRevision():string{
        $rev=self::get('brand_logo_revision');
        return $rev!==''?$rev:(string)(@filemtime(Config::root().self::logo())?:Config::version());
    }
    public static function publicUrl():string{return rtrim(Config::get('APP_URL',''),'/');}
    /** The same configured public name must be used for titles, native install and home-screen labels. */
    public static function companyName(string $lang='ar'):string
    {
        $lang=$lang==='en'?'en':'ar';
        foreach(['seo_site_name_'.$lang,'company_trade_name','seo_site_name_'.($lang==='ar'?'en':'ar')] as $key){
            $value=trim(self::get($key));
            if($value!=='')return $value;
        }
        return Config::get('APP_NAME','HA Metals');
    }
    /** Cache key changes when the dashboard updates either the brand name or the uploaded logo. */
    public static function appIdentityRevision(string $lang='ar'):string
    {
        return substr(hash('sha256',$lang.'|'.self::companyName($lang).'|'.self::logoRevision().'|'.Config::version()),0,16);
    }
}
