<?php
declare(strict_types=1);
namespace HM5\Market;

final class CountryCatalog
{
    private const ITEMS = [
        'EG'=>['code'=>'EG','slug'=>'egypt','name_ar'=>'مصر','name_en'=>'Egypt','currency'=>'EGP','currency_name_ar'=>'جنيه مصري','timezone'=>'Africa/Cairo','gold_default'=>'21','gold_overview'=>'24','silver_default'=>'999','silver_overview'=>'999'],
        'AE'=>['code'=>'AE','slug'=>'uae','name_ar'=>'الإمارات','name_en'=>'United Arab Emirates','currency'=>'AED','currency_name_ar'=>'درهم إماراتي','timezone'=>'Asia/Dubai','gold_default'=>'24','gold_overview'=>'24','silver_default'=>'999','silver_overview'=>'999'],
        'SA'=>['code'=>'SA','slug'=>'saudi-arabia','name_ar'=>'السعودية','name_en'=>'Saudi Arabia','currency'=>'SAR','currency_name_ar'=>'ريال سعودي','timezone'=>'Asia/Riyadh','gold_default'=>'21','gold_overview'=>'24','silver_default'=>'999','silver_overview'=>'999'],
        'US'=>['code'=>'US','slug'=>'united-states','name_ar'=>'الولايات المتحدة','name_en'=>'United States','currency'=>'USD','currency_name_ar'=>'دولار أمريكي','timezone'=>'America/New_York','gold_default'=>'24','gold_overview'=>'24','silver_default'=>'999','silver_overview'=>'999'],
    ];
    public static function all():array{return self::ITEMS;}
    public static function codes():array{return array_keys(self::ITEMS);}
    public static function valid(string $code):bool{return isset(self::ITEMS[strtoupper($code)]);}
    public static function get(string $code):array{return self::ITEMS[strtoupper($code)]??self::ITEMS['EG'];}
    public static function currency(string $code):string{return self::get($code)['currency'];}
    public static function defaultPurity(string $code,string $asset):string{$c=self::get($code);return $asset==='silver'?$c['silver_default']:$c['gold_default'];}
    public static function overviewPurity(string $code,string $asset):string{$c=self::get($code);return $asset==='silver'?$c['silver_overview']:$c['gold_overview'];}
    public static function purities(string $asset):array{return $asset==='silver'?['999','925','900','800','600']:['24','22','21','18','14','12','10','9'];}
    public static function normalizePurity(string $asset,string $purity,?string $country=null,bool $overview=true):string
    {
        $asset=$asset==='silver'?'silver':'gold';$purity=preg_replace('/[^0-9]/','',$purity)??'';
        if(in_array($purity,self::purities($asset),true))return $purity;
        $code=$country&&self::valid($country)?strtoupper($country):'EG';
        return $overview?self::overviewPurity($code,$asset):self::defaultPurity($code,$asset);
    }
    public static function slugToCode(string $slug):?string{$slug=strtolower(trim($slug));foreach(self::ITEMS as $code=>$c){if(strtolower($code)===$slug||$c['slug']===$slug)return $code;}return null;}
}
