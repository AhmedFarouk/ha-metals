<?php
declare(strict_types=1);
namespace HM5\Integration;

use HM5\Core\{Config,Response,Security,View};
use HM5\Market\{CountryCatalog,SnapshotService,DataQualityService};

/** Public projection of market statistics with bounded demand-driven refresh. */
final class PriceExport
{
    public const METRICS=['average_buy','average_sell','highest_sell'];
    public const FX_FIELDS=['mid','buy','sell'];
    public static function options(array $q):array
    {
        $str=static function(string $k,string $default)use($q):string {
            $v=$q[$k]??$default;
            if(!is_string($v)||strlen($v)>128)throw new \InvalidArgumentException('invalid_'.$k);
            return trim($v);
        };
        $country=CountryCatalog::slugToCode($str('country','EG'));
        if(!$country)throw new \InvalidArgumentException('invalid_country');
        $lang=$str('lang','ar');if(!in_array($lang,['ar','en'],true))throw new \InvalidArgumentException('invalid_lang');
        $list=static function(string $v,array $allowed,string $error):array {
            $items=array_values(array_unique(array_map('trim',explode(',',$v))));
            if(!$items||array_diff($items,$allowed))throw new \InvalidArgumentException($error);
            // Stable response order independent of input order.
            return array_values(array_intersect($allowed,$items));
        };
        $rawAssets=$str('assets','gold,silver');
        $assets=$rawAssets==='none'?[]:$list($rawAssets,['gold','silver'],'invalid_assets');
        $metrics=$list($str('metrics',implode(',',self::METRICS)),self::METRICS,'invalid_metrics');
        $purities=[];foreach(['gold','silver'] as $a){$v=$str($a.'_purity',CountryCatalog::defaultPurity($country,$a));if(!in_array($v,CountryCatalog::purities($a),true))throw new \InvalidArgumentException('invalid_'.$a.'_purity');$purities[$a]=$v;}
        $fx=$str('fx','1');if(!in_array($fx,['0','1'],true))throw new \InvalidArgumentException('invalid_fx');
        if(!$assets&&$fx!=='1')throw new \InvalidArgumentException('empty_export');
        $metrics_by_asset=[];
        foreach(['gold','silver'] as $asset){$key=$asset.'_metrics';$metrics_by_asset[$asset]=array_key_exists($key,$q)?$list($str($key,''),self::METRICS,'invalid_'.$key):$metrics;}
        $fx_fields=$list($str('fx_fields',implode(',',self::FX_FIELDS)),self::FX_FIELDS,'invalid_fx_fields');
        return compact('country','lang','assets','metrics','purities','fx','metrics_by_asset','fx_fields');
    }
    public static function labels(string $lang):array
    {
        return $lang==='ar'?['gold'=>'الذهب','silver'=>'الفضة','average_buy'=>'متوسط سعر الشراء','average_sell'=>'متوسط سعر البيع','highest_sell'=>'أعلى سعر بيع','official_fx'=>'سعر الدولار الرسمي','unavailable'=>'غير متاح','updated'=>'آخر تحديث','sources'=>'المصادر','live'=>'حديث','degraded'=>'متأخر جزئيًا','stale'=>'قديم','offline'=>'غير حديث / غير متاح','filtered_weighted_source_quotes'=>'أسعار المصادر','last_known_source_quotes'=>'آخر قراءات محفوظة','market_local_consensus'=>'آخر سعر السوق','market_global_theoretical_fallback'=>'سعر نظري','market_theoretical'=>'سعر نظري','market_global_reference'=>'سعر مرجعي','mixed'=>'بيانات مختلطة']:['gold'=>'Gold','silver'=>'Silver','average_buy'=>'Average buy','average_sell'=>'Average sell','highest_sell'=>'Highest sell','official_fx'=>'Official USD rate','unavailable'=>'Unavailable','updated'=>'Updated','sources'=>'Sources','live'=>'Fresh','degraded'=>'Delayed','stale'=>'Stale','offline'=>'Not fresh / unavailable','filtered_weighted_source_quotes'=>'Source quotes','last_known_source_quotes'=>'Last stored quotes','market_local_consensus'=>'Stored market price','market_global_theoretical_fallback'=>'Theoretical price','market_theoretical'=>'Theoretical price','market_global_reference'=>'Reference price','mixed'=>'Mixed observations'];
    }
    public static function iso(?string $value):?string
    {
        if(!$value)return null;
        try{return (new \DateTimeImmutable($value,new \DateTimeZone(Config::get('APP_TIMEZONE','Africa/Cairo'))))->format(DATE_ATOM);}catch(\Throwable){return null;}
    }
    public static function collect(array $o):array
    {
        $svc=new SnapshotService();$stats=[];
        foreach($o['assets'] as $asset)$stats[$asset]=$svc->externalPriceStats($o['country'],$asset,$o['purities'][$asset]);
        return self::format($o,$stats,$o['fx']==='1'?$svc->externalOfficialFx($o['country']):null);
    }
    /** Pure formatting stage, also exercised with fixtures. */
    public static function format(array $o,array $stats,?array $fx):array
    {
        $c=CountryCatalog::get($o['country']);$labels=self::labels($o['lang']);$metals=[];$signature=[];
        $number=static fn($v)=>is_numeric($v)&&is_finite((float)$v)&&(float)$v>0?round((float)$v,6):null;
        foreach($o['assets'] as $a){
            $r=$stats[$a]??[];$count=(int)($r['contributors']??0);$details=[];$values=[];$times=[];$bases=[];$selectedCount=0;
            $quality=new DataQualityService();$expected=max(30,Config::int('LOCAL_REFRESH_SECONDS',90));
            $selected=$o['metrics_by_asset'][$a]??$o['metrics'];
            foreach($selected as $m){
                $values[$m]=$number($r[$m]??null);
                $detail=$r['metric_details'][$m]??['basis'=>$count>0?'filtered_weighted_source_quotes':'unavailable','updated_at'=>$r['updated_at']??null,'contributors'=>$count];
                $at=$values[$m]!==null?self::iso($detail['updated_at']??null):null;
                $basis=$values[$m]!==null?($detail['basis']??'unavailable'):'unavailable';
                $age=$at?max(0,time()-(strtotime($at)?:time())):null;
                $details[$m]=['basis'=>$basis,'updated_at'=>$at,'freshness_state'=>$quality->freshnessState($age,$expected),'contributors'=>$values[$m]!==null?(int)($detail['contributors']??0):0];
                if($values[$m]!==null){$bases[$basis]=true;if($at)$times[]=$at;$selectedCount=max($selectedCount,$details[$m]['contributors']);}
            }
            $at=$times?min($times):null;$age=$at?max(0,time()-(strtotime($at)?:time())):null;
            $metals[$a]=['label'=>$labels[$a],'purity'=>$o['purities'][$a],'unit'=>'gram','currency'=>$c['currency'],'prices'=>$values,'contributors'=>$selectedCount,'basis'=>count($bases)>1?'mixed':(array_key_first($bases)??'unavailable'),'updated_at'=>$at,'freshness_state'=>$quality->freshnessState($age,$expected),'metric_details'=>$details];
            if(in_array('highest_sell',$selected,true))$metals[$a]['highest_source']=$values['highest_sell']!==null?($r[$o['lang']==='ar'?'highest_source':'highest_source_en']??null):null;
            $signature[$a]=[$o['purities'][$a],$values];
        }
        $official=null;
        if($o['fx']==='1'&&$fx){$official=['base'=>'USD','quote'=>$c['currency'],'mid'=>$number($fx['mid']??null),'buy'=>$number($fx['buy']??null),'sell'=>$number($fx['sell']??null),'updated_at'=>self::iso($fx['updated_at']??null),'freshness_state'=>$fx['freshness_state']??'offline','kind'=>$c['currency']==='USD'?'identity':'official','contributors'=>(int)($fx['contributors']??0),'sources'=>array_values($fx['sources']??[])];}
        $fxFields=$o['fx_fields']??self::FX_FIELDS;
        if($official&&$fxFields!==self::FX_FIELDS){
            foreach(self::FX_FIELDS as $field)if(!in_array($field,$fxFields,true))unset($official[$field]);
            $signature['fx']=array_intersect_key($official,array_flip($fxFields));
        }else{$signature['fx']=$official?[$official['mid'],$official['buy'],$official['sell']]:null;}
        $observations=[];foreach($metals as $a=>$m)$observations[$a]=array_map(static fn($d)=>[$d['updated_at'],$d['contributors'],$d['basis']],$m['metric_details']);
        $observations['fx']=$official&&$official['kind']!=='identity'?[$official['updated_at'],$official['contributors']]:null;
        $priceRevision=hash('sha256',json_encode([$c['code'],$signature],JSON_THROW_ON_ERROR));
        $dataRevision=hash('sha256',json_encode([$priceRevision,$observations],JSON_THROW_ON_ERROR));
        return ['ok'=>true,'api_version'=>'1','country'=>['code'=>$c['code'],'name'=>$c['name_'.$o['lang']],'name_ar'=>$c['name_ar'],'name_en'=>$c['name_en'],'currency'=>$c['currency']],'lang'=>$o['lang'],'labels'=>$labels,'metals'=>$metals,'official_fx'=>$official,'price_revision'=>$priceRevision,'data_revision'=>$dataRevision,'server_time'=>date(DATE_ATOM),'data_timezone'=>Config::get('APP_TIMEZONE','Africa/Cairo'),'poll_seconds'=>60];
    }
    public static function route(string $path,string $method,string $base):void
    {
        if($path==='/api/v5/export/prices'){
            // Public data only, no cookies, tokens or credentialed CORS.
            header('Access-Control-Allow-Origin: *');header('Access-Control-Allow-Methods: GET, OPTIONS');
            if($method==='OPTIONS'){http_response_code(204);exit;}
            if($method!=='GET'){header('Allow: GET, OPTIONS');Response::json(['ok'=>false,'error'=>'method_not_allowed'],405);}
            try{
                if(array_key_exists('profile',$_GET)){
                    if(count($_GET)!==1)throw new \InvalidArgumentException('profile_parameters_not_allowed');
                    $profile=ExportProfiles::find($_GET['profile']);
                    if(!$profile||!$profile['enabled'])Response::json(['ok'=>false,'error'=>'profile_unavailable'],404);
                    $o=self::options($profile['query']);
                }else{$o=self::options($_GET);}
            }catch(\InvalidArgumentException $e){Response::json(['ok'=>false,'error'=>$e->getMessage()],400);}
            catch(\Throwable $e){\HM5\Core\Logger::error('price_profile_failed',['type'=>get_class($e)]);Response::json(['ok'=>false,'error'=>'data_unavailable'],503);}
            try{if(session_status()===PHP_SESSION_ACTIVE)session_write_close();$refresh=ExportRefresh::tick();$data=self::collect($o);$data['refresh']=$refresh;Response::json($data);}catch(\Throwable $e){\HM5\Core\Logger::error('price_export_failed',['type'=>get_class($e)]);Response::json(['ok'=>false,'error'=>'data_unavailable'],503);}
        }
        if(!in_array($method,['GET','HEAD'],true)||!preg_match('#^/(ar|en)/markets/(current-price|price-api)(?:/([a-z-]+))?$#D',$path,$m))return;
        if(isset($m[3])&&($m[2]!=='current-price'||!CountryCatalog::slugToCode($m[3])))return;
        $lang=$m[1];$ar=$lang==='ar';$tv=$m[2]==='current-price';
        $title=$tv?($ar?'السعر الحالي':'Current prices'):($ar?'ربط الأسعار — API':'Price integration — API');
        $desc=$tv?($ar?'شاشة أسعار الذهب والفضة والدولار الرسمي للتجار':'Gold, silver and official USD rate display for traders'):($ar?'توثيق واجهة أسعار المعادن للمطورين':'Precious metals price API documentation');
        $defaults=['title'=>$title,'description'=>$desc,'canonical_url'=>rtrim(Config::get('APP_URL',''),'/').$path,'robots'=>'index,follow'];$routeKey='price-api';
        $data=null;$options=null;
        $tvSettings=null;
        if($tv){
            $tvSettings=CurrentPriceSettings::get();
            // Server-issued Refresh header; the PHP-rendered meta tag provides legacy HTML fallback.
            if($tvSettings['auto_refresh']==='1')header('Refresh: '.(int)$tvSettings['refresh_seconds']);
            $query=$_GET;if(isset($m[3]))$query['country']=CountryCatalog::slugToCode($m[3]);
            $options=CurrentPriceSettings::options($tvSettings,$query,$lang);
            $routeKey='current-price:'.$options['country'];
            $defaults=\HM5\Admin\SeoRoutes::currentDefaults($options['country'],$lang,$tvSettings);
            // A TV/browser without JavaScript must still contribute to the shared due-source scheduler.
            // The existing export lock, cooldown, budget and collector flags protect the source workload.
            if(session_status()===PHP_SESSION_ACTIVE)session_write_close();
            if($method==='GET'&&Config::bool('PUBLIC_AUTO_REFRESH_ENABLED',true))ExportRefresh::tick();
            try{$data=self::collect($options);}catch(\Throwable $e){\HM5\Core\Logger::error('current_price_read_failed',['type'=>get_class($e)]);$data=self::format($options,[],null);}
        }
        $seo=(new \HM5\Admin\SeoService())->get($routeKey,$lang,$defaults);
        Response::html(View::render($tv?'current_price':'price_api',['lang'=>$lang,'base'=>$base,'seo'=>$seo,'data'=>$data,'options'=>$options,'tvSettings'=>$tvSettings,'refreshToken'=>Security::publicRefreshToken()]));
    }
}
