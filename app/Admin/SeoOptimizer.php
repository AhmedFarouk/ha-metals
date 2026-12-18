<?php
declare(strict_types=1);
namespace HM5\Admin;

use HM5\Core\{Config,Db,SiteSettings,Logger};
use HM5\Integration\CurrentPriceSettings;
use HM5\Market\CountryCatalog;

/** Aggregate-only, daily, conservative SEO/AEO decisions. Never writes manual metadata. */
final class SeoOptimizer
{
    public const KEY='seo_optimization_snapshot_v1';
    public const MIN_VISITORS=30;
    public const MIN_IMPRESSIONS=100;
    public const HOLD_SECONDS=604800;
    public static function enabled():bool
    {
        return SiteSettings::get('seo_auto_enabled','1')==='1'&&SiteSettings::get('seo_intelligence_enabled','1')==='1';
    }
    public static function snapshot():array
    {
        $s=json_decode(SiteSettings::get(self::KEY,'{}'),true);
        return is_array($s)?$s:[];
    }
    public static function focus(string $route,string $locale):string
    {
        if(!self::enabled())return 'balanced';
        $snapshot=self::snapshot();
        if((int)($snapshot['ran_at']??0)<time()-14*86400)return 'balanced';
        $focus=$snapshot['decisions'][$route.'|'.$locale]['focus']??'balanced';
        if(str_starts_with($route,'current-price:')){
            $settings=CurrentPriceSettings::get();
            if(in_array($focus,['gold','silver'],true)&&!$settings[$focus])return 'balanced';
            if($focus==='sources'&&(!$settings['gold']&&!$settings['silver']||$settings['show_meta']!=='1'))return 'balanced';
        }
        return in_array($focus,['gold','silver','sources','balanced'],true)?$focus:'balanced';
    }
    /** Pure, auditable threshold rule; repeated heartbeat events are not used as votes. */
    public static function decide(array $visitors,array $search,int $pageVisitors):array
    {
        $g=(int)($search['gold']??0);$s=(int)($search['silver']??0);$other=(int)($search['sources']??0);$mixed=(int)($search['balanced']??0);
        $vg=(int)($visitors['gold']??0);$vs=(int)($visitors['silver']??0);
        $dominant=static fn(int $a,int $b,int $min):bool=>$a>=$min&&$a>=1.5*max(1,$b);
        if($dominant($g,$s+10,self::MIN_IMPRESSIONS)&&$g>=$other+$mixed)return ['gold','search'];
        if($dominant($s,$g+10,self::MIN_IMPRESSIONS)&&$s>=$other+$mixed)return ['silver','search'];
        if($dominant($other,$g+$s+$mixed,self::MIN_IMPRESSIONS))return ['sources','search'];
        // Search data takes precedence if it is substantial but mixed.
        if($g+$s+$other+$mixed>=self::MIN_IMPRESSIONS)return ['balanced','mixed_search'];
        if($dominant($vg,$vs,self::MIN_VISITORS))return ['gold','consented_interest'];
        if($dominant($vs,$vg,self::MIN_VISITORS))return ['silver','consented_interest'];
        if($pageVisitors>=self::MIN_VISITORS)return ['sources','consented_page_interest'];
        return ['balanced','insufficient_signal'];
    }
    public static function copy(string $route,string $lang,string $description):string
    {
        $focus=self::focus($route,$lang);if($focus==='balanced')return $description;
        $ar=$lang==='ar';
        if(str_starts_with($route,'current-price:')){
            if(in_array($focus,['gold','silver'],true)){
                // Do not claim a specific purity for a query-selected alternative.
                $addition=$focus==='gold'?($ar?' تعرف على سعر جرام الذهب بحسب العيار المعروض.':' See gold prices per gram for the displayed karat.'):($ar?' تعرف على سعر جرام الفضة بحسب النقاء المعروض.':' See silver prices per gram for the displayed fineness.');
            }else $addition=$ar?' راجع حالة القراءة والمصادر قبل المقارنة.':' Check observation status and sources before comparing prices.';
        }elseif(str_starts_with($route,'country:')||$route==='markets'){
            if($focus==='gold')$addition=$ar?' استعرض سوق الذهب حسب الدولة والعيار.':' Explore gold markets by country and purity.';
            elseif($focus==='silver')$addition=$ar?' استعرض سوق الفضة حسب الدولة والنقاء.':' Explore silver markets by country and fineness.';
            else $addition=$ar?' راجع وقت آخر تحديث ومصدر التسعير قبل المقارنة.':' Check the recorded update time and price basis before comparing.';
        }elseif(str_starts_with($route,'market:')){
            $addition=$ar?' راجع وقت آخر تحديث ومصدر التسعير قبل المقارنة.':' Check the recorded update time and price basis before comparing.';
        }elseif($route==='comparison')$addition=$ar?' قارن القيم وفق الدولة والعملة والعيار.':' Compare values by country, currency and purity.';
        elseif($route==='calculator')$addition=$ar?' اختر الدولة والعيار والوزن قبل الحساب.':' Select country, purity and weight before calculating.';
        elseif($route==='price-api')$addition=$ar?' راجع معاملات الطلب وبيانات جودة الأسعار.':' Review request parameters and price quality metadata.';
        else return $description;
        return rtrim($description).$addition;
    }
    public static function runIfDue(bool $force=false):array
    {
        if(!self::enabled())return ['status'=>'disabled'];
        $previous=self::snapshot();
        if(!$force&&(int)($previous['ran_at']??0)>time()-86400)return ['status'=>'not_due'];
        try{$pdo=Db::pdo();$lock='hm5_seo_'.substr(hash('sha256',Config::get('APP_URL','')),0,32);
            $st=$pdo->prepare('SELECT GET_LOCK(?,0)');$st->execute([$lock]);if((int)$st->fetchColumn()!==1)return ['status'=>'locked'];
        }catch(\Throwable $e){Logger::error('seo_optimizer_lock_failed',['type'=>get_class($e)]);return ['status'=>'error'];}
        try{
            SiteSettings::invalidate();$previous=self::snapshot();
            if(!self::enabled())return ['status'=>'disabled'];
            if(!$force&&(int)($previous['ran_at']??0)>time()-86400)return ['status'=>'not_due'];
            $now=time();$interest=[];$pageVisitors=[];$search=[];$manual=[];$performance=[];
            // Distinct session hashes are counted within each country/metal/language, not by heartbeat frequency.
            if(Config::bool('ANALYTICS_ENABLED',true)){
                $rows=$pdo->query("SELECT locale,country_code,asset,COUNT(DISTINCT visitor_hash) n FROM hm5_analytics_events WHERE created_at>=DATE_SUB(NOW(),INTERVAL 28 DAY) AND asset IN ('gold','silver') GROUP BY locale,country_code,asset")->fetchAll();
                foreach($rows as $r)$interest[$r['country_code'].'|'.$r['locale']][$r['asset']]=(int)$r['n'];
                $rows=$pdo->query("SELECT path,COUNT(DISTINCT visitor_hash) n FROM hm5_analytics_events WHERE created_at>=DATE_SUB(NOW(),INTERVAL 28 DAY) GROUP BY path ORDER BY n DESC LIMIT 300")->fetchAll();
                foreach($rows as $r){$map=SeoIntelligenceService::routeFromPath((string)$r['path']);if(!$map)continue;$key=implode('|',$map);
                    // Max, not sum: legacy aliases may share the same session.
                    $pageVisitors[$key]=max($pageVisitors[$key]??0,(int)$r['n']);}
            }
            $rows=$pdo->query("SELECT route_key,locale,phrase,SUM(impressions) n FROM hm5_search_keywords WHERE metric_date>=DATE_SUB(CURDATE(),INTERVAL 31 DAY) AND metric_date<=DATE_SUB(CURDATE(),INTERVAL 3 DAY) GROUP BY route_key,locale,phrase ORDER BY n DESC LIMIT 5000")->fetchAll();
            foreach($rows as $r){
                $route=(string)$r['route_key'];$lang=(string)$r['locale'];$phrase=(string)$r['phrase'];
                if(!SeoIntelligenceService::relevant($route,$lang,$phrase))continue;
                $gold=preg_match('/ذهب|عيار|\bgold\b|\bkarat\b/iu',$phrase);$silver=preg_match('/فضة|\bsilver\b/iu',$phrase);
                $sourceIntent=preg_match('/مصدر|تحديث|لحظ|مباشر|ساعة|\bsource\b|\bupdate\b|\btime\b|\blive\b/iu',$phrase);
                $bucket=$gold&&!$silver?'gold':($silver&&!$gold?'silver':($sourceIntent?'sources':'balanced'));
                $key=$route.'|'.$lang;$search[$key][$bucket]=($search[$key][$bucket]??0)+(int)$r['n'];
            }
            // Measured outcomes: compare complete 14-day windows (not causal attribution).
            $rows=$pdo->query("SELECT route_key,locale,
                CASE WHEN metric_date>DATE_SUB(CURDATE(),INTERVAL 17 DAY) THEN 'recent' ELSE 'previous' END period,
                SUM(impressions) impressions,SUM(clicks) clicks,SUM(position_sum) position_sum
                FROM hm5_search_keywords WHERE metric_date>DATE_SUB(CURDATE(),INTERVAL 31 DAY) AND metric_date<=DATE_SUB(CURDATE(),INTERVAL 3 DAY)
                GROUP BY route_key,locale,period")->fetchAll();
            foreach($rows as $r){$n=(int)$r['impressions'];if($n<1)continue;
                $performance[$r['route_key'].'|'.$r['locale']][$r['period']]=['impressions'=>$n,'clicks'=>(int)$r['clicks'],'ctr'=>round((int)$r['clicks']*100/$n,2),'position'=>round((float)$r['position_sum']/$n,1)];
            }
            foreach((new SeoService())->all() as $r)if($r['mode']==='manual')$manual[$r['route_key'].'|'.$r['locale']]=true;
            $decisions=[];$changed=0;
            foreach((new SeoService())->routeOptions() as $route=>$label)foreach(['ar','en'] as $lang){
                $key=$route.'|'.$lang;if(isset($manual[$key]))continue;
                $country=preg_match('/^(?:current-price|country|market):([A-Z]{2})(?::|$)/',$route,$m)?$m[1]:null;
                // Only current-price and country overviews use cross-metal visitor interest; other pages use their own page signals.
                $v=$country&&(str_starts_with($route,'current-price:')||str_starts_with($route,'country:'))?($interest[$country.'|'.$lang]??[]):[];
                [$focus,$reason]=self::decide($v,$search[$key]??[],$pageVisitors[$key]??0);
                $old=$previous['decisions'][$key]??[];
                $changedAt=(int)($old['changed_at']??0);
                if(isset($old['focus'])&&$old['focus']!==$focus&&$changedAt>$now-self::HOLD_SECONDS){$focus=$old['focus'];$reason='cooldown';}
                if(($old['focus']??'balanced')!==$focus){$changedAt=$now;$changed++;}
                $decisions[$key]=['focus'=>$focus,'reason'=>$reason,'visitors'=>$pageVisitors[$key]??0,'metal_interest'=>$v,'impressions'=>array_sum($search[$key]??[]),'changed_at'=>$changedAt,'performance'=>$performance[$key]??[]];
            }
            $snapshot=['ran_at'=>$now,'period_days'=>28,'changed'=>$changed,'decisions'=>$decisions];
            $pdo->prepare('INSERT INTO hm5_settings(setting_key,setting_value,updated_at) VALUES(?,?,NOW()) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_at=NOW()')->execute([self::KEY,json_encode($snapshot,JSON_THROW_ON_ERROR)]);
            SiteSettings::invalidate();
            return ['status'=>'ok','pages'=>count($decisions),'changed'=>$changed,'ran_at'=>$now];
        }catch(\Throwable $e){Logger::error('seo_optimizer_failed',['type'=>get_class($e)]);return ['status'=>'error'];}
        finally{try{$pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]);}catch(\Throwable){}}
    }
}
