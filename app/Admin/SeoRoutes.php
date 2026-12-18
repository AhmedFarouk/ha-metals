<?php
declare(strict_types=1);
namespace HM5\Admin;

use HM5\Core\SiteSettings;
use HM5\Integration\CurrentPriceSettings;
use HM5\Market\CountryCatalog;

/** One canonical URL registry for metadata, sitemap, search ingestion and analytics. */
final class SeoRoutes
{
    public static function path(string $route,string $lang):?string
    {
        $root='/'.($lang==='en'?'en':'ar').'/markets';
        if($route==='markets')return $root;
        if(in_array($route,['comparison','calculator','price-api'],true))return $root.'/'.$route;
        if(!preg_match('/^(country|current-price|market):([A-Z]{2})(?::(gold|silver))?$/D',$route,$m)||!CountryCatalog::valid($m[2]))return null;
        $c=CountryCatalog::get($m[2]);
        if($m[1]==='current-price'&&!isset($m[3]))return CurrentPriceSettings::path($lang,$m[2],CurrentPriceSettings::get()['default_country']);
        if($m[1]==='country'&&!isset($m[3]))return $root.'/'.$c['slug'];
        if($m[1]==='market'&&isset($m[3]))return $root.($m[2]==='EG'?'':'/'.$c['slug']).'/'.$m[3];
        return null;
    }
    public static function url(string $route,string $lang):?string
    {
        $path=self::path($route,$lang);return $path===null?null:SiteSettings::publicUrl().$path;
    }
    public static function robots(string $value):string
    {
        $v=strtolower(preg_replace('/\s+/','',trim($value))??'');
        if(in_array($v,['index,follow','index,nofollow','noindex,follow','noindex,nofollow','noindex','nofollow','index','all','none'],true))return $v;
        // Preserve restrictive legacy directives when normalizing malformed or extended input.
        $tokens=explode(',',$v);$index=in_array('noindex',$tokens,true)||in_array('none',$tokens,true)?'noindex':'index';
        $follow=in_array('nofollow',$tokens,true)||in_array('none',$tokens,true)?'nofollow':'follow';
        $extra=array_values(array_unique(array_filter($tokens,static fn($t)=>preg_match('/^(?:nosnippet|noarchive|notranslate|noimageindex|max-snippet:-?\d+|max-video-preview:-?\d+|max-image-preview:(?:none|standard|large))$/D',$t))));
        return implode(',',[$index,$follow,...$extra]);
    }
    public static function indexable(string $robots):bool
    {
        return !preg_match('/(?:^|,)(?:noindex|none)(?:,|$)/',self::robots($robots));
    }
    public static function currentDefaults(string $country,string $lang,array $settings):array
    {
        $ar=$lang==='ar';$c=CountryCatalog::get($country);$name=$c['name_'.$lang];
        $items=[];
        if($settings['gold'])$items[]=$ar?'الذهب':'Gold';
        if($settings['silver'])$items[]=$ar?'الفضة':'Silver';
        if($settings['fx'])$items[]=$ar?'الدولار الرسمي':'official USD rate';
        $metals=array_slice($items,0,count($items)-($settings['fx']?1:0));
        $join=static fn(array $list)=>implode($ar?' و':' & ',$list);
        $subject=$metals?$join($metals):$join($items);
        $title=$ar?'أسعار '.$subject.' اليوم في '.$name:ucfirst($subject).' Prices Today in '.$name;
        $metrics=[];
        foreach(['gold','silver'] as $asset)foreach($settings[$asset] as $metric)$metrics[$metric]=true;
        $metricLabels=$ar?['average_buy'=>'متوسط الشراء','average_sell'=>'متوسط البيع','highest_sell'=>'أعلى بيع من المصادر']:['average_buy'=>'average buy','average_sell'=>'average sell','highest_sell'=>'highest source sell'];
        $metricText=implode($ar?'، ':', ',array_intersect_key($metricLabels,$metrics));
        $desc=$ar?'تابع أسعار '.$join($items).' اليوم في '.$name.'. ':'View today’s '.$join($items).' in '.$name.'. ';
        if($metals)$desc.=$ar?'سعر الجرام بعملة '.$c['currency'].($metricText?'، '.$metricText:'').'. ':'Per gram in '.$c['currency'].($metricText?': '.$metricText:'').'. ';
        if($settings['show_meta']==='1')$desc.=$ar?'مع حالة البيانات ووقت آخر تحديث.':'With data status and latest update time.';
        else $desc.=$ar?'مع بيان القراءات غير الحديثة أو غير المتاحة.':'Stale or unavailable readings are identified.';
        return ['title'=>$title,'description'=>$desc,'canonical_url'=>self::url('current-price:'.$country,$lang),'country'=>$country];
    }
}
