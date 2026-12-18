<?php
declare(strict_types=1);
namespace HM5\Integration;

use HM5\Core\{Db,SiteSettings};
use HM5\Market\CountryCatalog;

/** Display-only settings. The external export API contract remains independent. */
final class CurrentPriceSettings
{
    public const KEY='current_price_display';
    public const MIN_REFRESH=15;
    public const MAX_REFRESH=3600;
    public const FLAGS=['auto_refresh','show_countries','show_purities','show_ad','show_header','show_meta','show_details'];

    public static function defaults():array
    {
        return [
            'auto_refresh'=>'1','refresh_seconds'=>60,'default_country'=>'EG',
            'gold_purity'=>'auto','silver_purity'=>'auto',
            'show_countries'=>'1','show_purities'=>'1','show_ad'=>'1','show_header'=>'1','show_meta'=>'1','show_details'=>'1',
            'gold'=>PriceExport::METRICS,'silver'=>PriceExport::METRICS,'fx'=>['mid'],
        ];
    }

    /** Strict form and persisted-value validation; empty slots hide cards. */
    public static function validate(array $input):array
    {
        $str=static function(string $key)use($input):string{
            $value=$input[$key]??null;
            if(!is_string($value)&&!is_int($value))throw new \InvalidArgumentException('قيمة غير صالحة في إعدادات السعر الحالي');
            return (string)$value;
        };
        $result=[];
        foreach(self::FLAGS as $flag){
            $value=$str($flag);
            if(!in_array($value,['0','1'],true))throw new \InvalidArgumentException('حالة العرض غير صالحة');
            $result[$flag]=$value;
        }
        $seconds=$str('refresh_seconds');
        if(!preg_match('/^[0-9]{1,4}$/D',$seconds)||(int)$seconds<self::MIN_REFRESH||(int)$seconds>self::MAX_REFRESH)
            throw new \InvalidArgumentException('مدة إعادة التحميل يجب أن تكون بين '.self::MIN_REFRESH.' و'.self::MAX_REFRESH.' ثانية');
        $result['refresh_seconds']=(int)$seconds;
        $country=$str('default_country');
        if(!in_array($country,CountryCatalog::codes(),true))throw new \InvalidArgumentException('الدولة الافتراضية غير صالحة');
        $result['default_country']=$country;
        foreach(['gold','silver'] as $asset){
            $key=$asset.'_purity';$value=$str($key);
            if(!in_array($value,array_merge(['auto'],CountryCatalog::purities($asset)),true))throw new \InvalidArgumentException('العيار أو النقاء غير صالح');
            $result[$key]=$value;
        }
        foreach(['gold','silver','fx'] as $group){
            $allowed=$group==='fx'?PriceExport::FX_FIELDS:PriceExport::METRICS;
            $slots=$input[$group]??null;
            if(!is_array($slots)||count($slots)>count($allowed)||array_keys($slots)!==array_keys(array_values($slots)))
                throw new \InvalidArgumentException('خانات الأسعار غير صالحة');
            $result[$group]=[];
            foreach($slots as $slot){
                if($slot==='')continue;
                if(!is_string($slot)||!in_array($slot,$allowed,true)||in_array($slot,$result[$group],true))
                    throw new \InvalidArgumentException('اختر كل نوع سعر مرة واحدة فقط داخل كل مجموعة');
                $result[$group][]=$slot;
            }
        }
        if(!$result['gold']&&!$result['silver']&&!$result['fx'])
            throw new \InvalidArgumentException('يجب اختيار خانة سعر واحدة على الأقل');
        return $result;
    }

    public static function get():array
    {
        $raw=SiteSettings::get(self::KEY);
        if($raw==='')return self::defaults();
        try{
            $decoded=json_decode($raw,true,16,JSON_THROW_ON_ERROR);
            return is_array($decoded)?self::validate($decoded):self::defaults();
        }catch(\Throwable){return self::defaults();}
    }

    /** One atomic row; no schema changes, no overwrite of SEO/branding settings. */
    public static function save(array $input):array
    {
        $settings=self::validate($input);
        Db::pdo()->prepare('INSERT INTO hm5_settings(setting_key,setting_value,updated_at) VALUES(?,?,NOW()) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_at=NOW()')
            ->execute([self::KEY,json_encode($settings,JSON_THROW_ON_ERROR)]);
        SiteSettings::invalidate();
        return $settings;
    }

    /** Public GET choices cannot alter which cards or reload policy the administrator saved. */
    public static function options(array $settings,array $query,string $lang):array
    {
        $country=is_string($query['country']??null)?CountryCatalog::slugToCode($query['country']):null;
        $country=$country??$settings['default_country'];
        $q=['country'=>$country,'lang'=>$lang,'assets'=>implode(',',array_filter(['gold','silver'],static fn($a)=>count($settings[$a])>0))?:'none','fx'=>$settings['fx']?'1':'0'];
        foreach(['gold','silver'] as $asset){
            $key=$asset.'_purity';
            $selected=$query[$key]??null;
            $fallback=$settings[$key]==='auto'?CountryCatalog::defaultPurity($country,$asset):$settings[$key];
            $q[$key]=is_string($selected)&&in_array($selected,CountryCatalog::purities($asset),true)?$selected:$fallback;
            if($settings[$asset])$q[$asset.'_metrics']=implode(',',$settings[$asset]);
        }
        if($settings['fx'])$q['fx_fields']=implode(',',$settings['fx']);
        return PriceExport::options($q);
    }

    public static function path(string $lang,string $country,string $defaultCountry):string
    {
        $root='/'.($lang==='en'?'en':'ar').'/markets/current-price';
        return $country===$defaultCountry?$root:$root.'/'.CountryCatalog::get($country)['slug'];
    }

    public static function url(string $base,string $lang,array $options,?string $defaultCountry=null):string
    {
        // Legacy callers retain query URL support; public links use clean canonical country paths.
        if($defaultCountry===null)return $base.'/'.$lang.'/markets/current-price?'.http_build_query([
            'country'=>$options['country'],'gold_purity'=>$options['purities']['gold'],'silver_purity'=>$options['purities']['silver']
        ]);
        return $base.self::path($lang,$options['country'],$defaultCountry).'?'.http_build_query([
            'gold_purity'=>$options['purities']['gold'],'silver_purity'=>$options['purities']['silver']
        ]);
    }
}
