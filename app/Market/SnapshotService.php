<?php
declare(strict_types=1);
namespace HM5\Market;

use HM5\Core\{Config,Db,Security};

final class SnapshotService
{
    public function get(string $country='EG',string $asset='gold',string $purity='21'):array
    {
        $pdo=Db::pdo();$country=strtoupper($country);if(!CountryCatalog::valid($country))$country='EG';$asset=in_array($asset,['gold','silver'],true)?$asset:'gold';$purity=CountryCatalog::normalizePurity($asset,$purity,$country,false);$countryCfg=CountryCatalog::get($country);$quality=new DataQualityService();
        $st=$pdo->prepare('SELECT * FROM hm5_market_current WHERE country_code=? AND asset=? AND purity=? LIMIT 1');$st->execute([$country,$asset,$purity]);$market=$st->fetch()?:null;
        if($market){if($market['buy']!==null&&Parsing::validLocalBuy((float)$market['sell'],(float)$market['buy'])===null)$market['buy']=null;$market=$quality->decorateMarket($market);}
        $st=$pdo->prepare('SELECT purity,sell,buy,mid,change_percent,confidence,basis,revision,updated_at,country_code,asset,currency,high_24h,low_24h,source_count FROM hm5_market_current WHERE country_code=? AND asset=? ORDER BY CAST(purity AS UNSIGNED) DESC');$st->execute([$country,$asset]);$purities=[];foreach($st->fetchAll() as $row){if($row['buy']!==null&&Parsing::validLocalBuy((float)$row['sell'],(float)$row['buy'])===null)$row['buy']=null;$purities[]=$quality->decorateMarket($row);}
        $st=$pdo->prepare('SELECT * FROM hm5_indicators_current WHERE country_code=? AND asset=? AND purity=? LIMIT 1');$st->execute([$country,$asset,$purity]);$ind=$st->fetch()?:null;
        if(Config::bool('INDICATOR_FALLBACK_ENABLED',true)&&(!$ind||(string)($ind['direction']??'warming')==='warming'||(int)($ind['sample_count']??0)<20)){
            try{$chart=(new ChartService())->get($country,$asset,$purity,'7d');if(count($chart['points']??[])>=20){$calc=(new IndicatorService())->calculateFromChartPoints($chart['points'],(float)($market['confidence']??35));$calc['updated_at']=$chart['server_time']??date('Y-m-d H:i:s');$calc['series_basis']=$chart['series_basis']??$calc['series_basis']??'database';$calc['provisional']=(bool)($chart['provisional']??$calc['provisional']??false);$ind=array_merge($ind?:[],$calc);}}catch(\Throwable){}
        }
        $globalSt=$pdo->prepare("SELECT * FROM hm5_market_current WHERE country_code='GL' AND purity='spot' AND asset IN ('gold','silver')");$globalSt->execute();$global=[];foreach($globalSt->fetchAll() as $r)$global[$r['asset']]=$quality->decorateMarket($r);
        $fxMarket=$this->fxConsensus('USD',$countryCfg['currency'],'market');
        $fxOfficial=$this->fxConsensus('USD',$countryCfg['currency'],'official');
        $fx=$fxMarket??$fxOfficial;
        $marketStats=$this->marketQuoteStats($country,$asset,$purity,$market);
        $sources=$this->sources($country,$asset);$rev=$this->revisionPayload();
        return ['ok'=>true,'version'=>Config::version(),'refresh_token'=>Security::publicRefreshToken(),'revision'=>$rev['market_revision'],'chart_revision'=>$rev['chart_revision'],'country'=>$countryCfg,'market'=>$market,'market_stats'=>$marketStats,'purities'=>$purities,'indicators'=>$ind,'global'=>$global,'fx'=>$fx,'fx_market'=>$fxMarket,'fx_official'=>$fxOfficial,'sources'=>$sources,'collector'=>$rev['collector'],'server_time'=>date(DATE_ATOM)];
    }

    public function revisionPayload():array
    {
        $pdo=Db::pdo();$meta=[];foreach($pdo->query("SELECT meta_key,meta_value,updated_at FROM hm5_meta WHERE meta_key IN ('market_revision','chart_revision','schema_version')")->fetchAll() as $r)$meta[$r['meta_key']]=$r;
        $collector=(new CollectorService())->scheduleStats();
        return ['ok'=>true,'version'=>Config::version(),'market_revision'=>(int)($meta['market_revision']['meta_value']??1),'chart_revision'=>(int)($meta['chart_revision']['meta_value']??1),'schema_version'=>(string)($meta['schema_version']['meta_value']??''),'collector'=>$collector,'server_time'=>date(DATE_ATOM)];
    }

    /** Export uses the same fresh quote calculation as the site, then honest stored fallbacks. */
    public function externalPriceStats(string $country,string $asset,string $purity):array
    {
        $fresh=$this->marketQuoteStats($country,$asset,$purity,null,true);
        $st=Db::pdo()->prepare('SELECT sell,buy,updated_at,basis,source_count FROM hm5_market_current WHERE country_code=? AND asset=? AND purity=? AND currency=? AND sell>0 LIMIT 1');
        $st->execute([$country,$asset,$purity,CountryCatalog::currency($country)]);
        $market=$st->fetch()?:[];
        $old=[];
        if(($fresh['contributors']??0)===0||($fresh['average_buy']??null)===null)$old=$this->marketQuoteStats($country,$asset,$purity,null,true,true);
        if(($fresh['average_buy']??null)===null&&Parsing::validLocalBuy(isset($market['sell'])?(float)$market['sell']:null,isset($market['buy'])?(float)$market['buy']:null)===null&&($old['average_buy']??null)===null){
            $buyOnly=$this->marketQuoteStats($country,$asset,$purity,null,true,true,true);
            if(($buyOnly['average_buy']??null)!==null){$old['average_buy']=$buyOnly['average_buy'];$old['metric_times']['average_buy']=$buyOnly['metric_times']['average_buy']??$buyOnly['updated_at'];$old['metric_counts']['average_buy']=$buyOnly['metric_counts']['average_buy']??$buyOnly['contributors'];}
        }
        return self::mergeExternalStats($fresh,$market,$old);
    }
    /** Each price retains its own provenance; never manufacture a buy or a maximum. */
    public static function mergeExternalStats(array $fresh,array $market,array $old):array
    {
        $out=['contributors'=>0,'updated_at'=>null,'basis'=>'unavailable','metric_details'=>[]];
        $valid=static fn($v)=>is_numeric($v)&&is_finite((float)$v)&&(float)$v>0;
        $times=[];$bases=[];
        foreach(['average_buy','average_sell','highest_sell'] as $metric){
            $value=null;$at=null;$basis='unavailable';$count=0;$source=[];
            if($valid($fresh[$metric]??null)){$value=$fresh[$metric];$at=$fresh['metric_times'][$metric]??$fresh['updated_at']??null;$basis='filtered_weighted_source_quotes';$count=(int)($fresh['metric_counts'][$metric]??$fresh['contributors']??0);$source=$fresh;}
            elseif($metric!=='highest_sell'&&$valid($market['sell']??null)){
                $v=$metric==='average_sell'?$market['sell']:Parsing::validLocalBuy((float)$market['sell'],isset($market['buy'])?(float)$market['buy']:null);
                if($valid($v)){$value=$v;$at=$market['updated_at']??null;$basis='market_'.($market['basis']??'snapshot');$count=(int)($market['source_count']??0);}
            }
            if($value===null&&$valid($old[$metric]??null)){$value=$old[$metric];$at=$old['metric_times'][$metric]??$old['updated_at']??null;$basis='last_known_source_quotes';$count=(int)($old['metric_counts'][$metric]??$old['contributors']??0);$source=$old;}
            $out[$metric]=$value;$out['metric_details'][$metric]=['basis'=>$basis,'updated_at'=>$at,'contributors'=>$count];
            if($value!==null){$bases[$basis]=true;if($at)$times[]=$at;$out['contributors']=max($out['contributors'],$count);}
            if($metric==='highest_sell')foreach(['highest_source','highest_source_en','highest_source_code'] as $key)$out[$key]=$source[$key]??null;
        }
        $out['updated_at']=$times?min($times):null;
        $out['basis']=count($bases)>1?'mixed':(array_key_first($bases)??'unavailable');
        return $out;
    }
    public function externalOfficialFx(string $country):?array
    {
        return $this->fxConsensus('USD',CountryCatalog::currency($country),'official',true);
    }

    private function sources(string $country,string $asset):array
    {
        $pdo=Db::pdo();$st=$pdo->prepare("SELECT code,name_ar,name_en,market_scope,price_category,status,health_class,refresh_seconds,is_enabled,last_attempt_at,last_success_at,next_due_at,last_http_code,last_duration_ms,last_message,consecutive_failures FROM hm5_sources WHERE is_deleted=0 AND is_enabled=1 AND (country_code=? OR country_code IS NULL) AND (asset=? OR asset IS NULL) ORDER BY CASE WHEN country_code=? THEN 0 ELSE 1 END,priority,id");$st->execute([$country,$asset,$country]);$rows=$st->fetchAll();$quality=new DataQualityService();$rows=array_map(fn($r)=>$quality->sourceHealth($r),$rows);
        if(Config::bool('METALS_DEV_HIDE_WHEN_QUOTA_EXHAUSTED',true)){$month=date('Ym');$q=$pdo->prepare('SELECT meta_value FROM hm5_meta WHERE meta_key=?');$q->execute(['metals_dev_usage_'.$month]);$used=(int)($q->fetchColumn()?:0);$max=max(1,Config::int('METALS_DEV_MAX_REQUESTS_PER_MONTH',25));if($used>=$max)$rows=array_values(array_filter($rows,fn($r)=>($r['code']??'')!=='metals_dev_daily'));}
        return $rows;
    }

    private function marketQuoteStats(string $country,string $asset,string $purity,?array $market,bool $strictUnit=false,bool $allowOld=false,bool $buyOnly=false):array
    {
        $pdo=Db::pdo();$maxAge=max(120,min(Config::int('QUOTE_MAX_AGE_SECONDS',900),Config::int('LOCAL_REFRESH_SECONDS',90)*3));
        $ageFilter=$allowOld?'':" AND q.fetched_at>=DATE_SUB(NOW(),INTERVAL {$maxAge} SECOND)";
        $unitFilter=$strictUnit?" AND q.unit='gram' AND q.currency=?":"";
        $st=$pdo->prepare("SELECT q.sell,q.buy,q.fetched_at,s.weight,s.code,s.name_ar,s.name_en,s.price_category FROM hm5_quotes_current q JOIN hm5_sources s ON s.id=q.source_id WHERE q.country_code=? AND q.asset=? AND q.purity=? AND s.is_enabled=1 AND s.is_deleted=0 AND q.sell>0 {$ageFilter} {$unitFilter} ORDER BY q.fetched_at DESC,s.weight DESC");
        $st->execute($strictUnit?[$country,$asset,$purity,CountryCatalog::currency($country)]:[$country,$asset,$purity]);$rows=$st->fetchAll();$values=[];
        if($buyOnly)$rows=array_values(array_filter($rows,fn($r)=>Parsing::validLocalBuy((float)$r['sell'],$r['buy']!==null?(float)$r['buy']:null)!==null));
        // Last-known aggregate uses a coherent observation window, not quotes months apart.
        if($allowOld&&$rows){$cutoff=strtotime((string)$rows[0]['fetched_at'])-$maxAge;$rows=array_values(array_filter($rows,fn($r)=>strtotime((string)$r['fetched_at'])>=$cutoff));}
        foreach($rows as $r){$sell=(float)($r['sell']??0);if($sell<=0)continue;$values[]=['sell'=>$sell,'buy'=>$r['buy']!==null?Parsing::validLocalBuy($sell,(float)$r['buy']):null,'weight'=>max(.01,(float)($r['weight']??1)),'fetched_at'=>(string)$r['fetched_at'],'code'=>(string)$r['code'],'name_ar'=>(string)$r['name_ar'],'name_en'=>(string)$r['name_en']];}
        if(!$values){$fallback=$market&&isset($market['sell'])?(float)$market['sell']:null;return ['average_sell'=>$fallback,'average_buy'=>$market['buy']??null,'highest_sell'=>$fallback,'highest_source'=>null,'highest_source_code'=>null,'contributors'=>$fallback!==null?1:0,'updated_at'=>$market['updated_at']??null];}
        $sorted=array_column($values,'sell');sort($sorted,SORT_NUMERIC);$n=count($sorted);$median=$n%2?$sorted[intdiv($n,2)]:($sorted[$n/2-1]+$sorted[$n/2])/2;$limit=max(3.0,min(30.0,Config::float('LOCAL_DISPLAY_OUTLIER_PERCENT',15.0)))/100.0;
        $clean=$n<3?$values:array_values(array_filter($values,fn($r)=>$median<=0||abs($r['sell']-$median)/$median<=$limit));if(!$clean)$clean=$values;
        $sum=0.0;$weights=0.0;$buySum=0.0;$buyWeights=0.0;$highest=null;$updated='';$sellTimes=[];$buyTimes=[];
        foreach($clean as $r){$sellTimes[]=$r['fetched_at'];$sum+=$r['sell']*$r['weight'];$weights+=$r['weight'];if($r['buy']!==null){$buyTimes[]=$r['fetched_at'];$buySum+=(float)$r['buy']*$r['weight'];$buyWeights+=$r['weight'];}if($highest===null||$r['sell']>$highest['sell'])$highest=$r;if($r['fetched_at']>$updated)$updated=$r['fetched_at'];}
        return ['average_sell'=>$weights>0?$sum/$weights:null,'average_buy'=>$buyWeights>0?$buySum/$buyWeights:null,'highest_sell'=>$highest['sell']??null,'highest_source'=>$highest['name_ar']??null,'highest_source_en'=>$highest['name_en']??null,'highest_source_code'=>$highest['code']??null,'contributors'=>count($clean),'updated_at'=>$updated?:null]+($strictUnit?['metric_times'=>['average_sell'=>$sellTimes?min($sellTimes):null,'average_buy'=>$buyTimes?min($buyTimes):null,'highest_sell'=>$highest['fetched_at']??null],'metric_counts'=>['average_sell'=>count($sellTimes),'average_buy'=>count($buyTimes),'highest_sell'=>$highest===null?0:1]]:[]);
    }

    private function fxConsensus(string $base,string $quote,string $kind='market',bool $allowOld=false):?array
    {
        if($base===$quote)return ['base'=>$base,'quote'=>$quote,'mid'=>1.0,'buy'=>1.0,'sell'=>1.0,'contributors'=>1,'updated_at'=>date('Y-m-d H:i:s'),'freshness_state'=>'live','age_seconds'=>0,'kind'=>$kind,'sources'=>['identity']];
        $pdo=Db::pdo();$where=$kind==='official'?"s.price_category='currency_official'":"s.price_category IN ('currency_market','mixed')";
        $st=$pdo->prepare("SELECT f.mid,f.buy,f.sell,f.fetched_at,s.weight,s.code,s.name_ar,s.name_en FROM hm5_fx_current f JOIN hm5_sources s ON s.id=f.source_id WHERE f.base_currency=? AND f.quote_currency=? AND s.is_enabled=1 AND s.is_deleted=0 AND {$where} ORDER BY f.fetched_at DESC,s.weight DESC LIMIT 16");$st->execute([$base,$quote]);$rows=$st->fetchAll();if(!$rows)return null;
        $maxAge=max(600,Config::int('FX_MAX_AGE_SECONDS',21600));$fresh=array_values(array_filter($rows,fn($r)=>strtotime((string)$r['fetched_at'])>=time()-$maxAge&&(float)$r['mid']>0));if(!$fresh&&$allowOld){$valid=array_values(array_filter($rows,fn($r)=>(float)$r['mid']>0));if($valid)$fresh=[$valid[0]];}if(!$fresh)return null;
        $vals=array_map(fn($r)=>(float)$r['mid'],$fresh);sort($vals,SORT_NUMERIC);$n=count($vals);$mid=$n%2?$vals[intdiv($n,2)]:($vals[$n/2-1]+$vals[$n/2])/2;
        $buyVals=array_values(array_filter(array_map(fn($r)=>$r['buy']!==null?(float)$r['buy']:null,$fresh),fn($v)=>$v!==null&&$v>0));$sellVals=array_values(array_filter(array_map(fn($r)=>$r['sell']!==null?(float)$r['sell']:null,$fresh),fn($v)=>$v!==null&&$v>0));sort($buyVals,SORT_NUMERIC);sort($sellVals,SORT_NUMERIC);$medianOf=static function(array $v):?float{$n=count($v);if(!$n)return null;return $n%2?$v[intdiv($n,2)]:($v[$n/2-1]+$v[$n/2])/2;};
        usort($fresh,fn($a,$b)=>strcmp((string)$b['fetched_at'],(string)$a['fetched_at']));$updated=(string)$fresh[0]['fetched_at'];$age=max(0,time()-(strtotime($updated)?:time()));$expected=max(60,Config::int('FX_REFRESH_SECONDS',300));$state=(new DataQualityService())->freshnessState($age,$expected);
        return ['base'=>$base,'quote'=>$quote,'mid'=>$mid,'buy'=>$medianOf($buyVals),'sell'=>$medianOf($sellVals),'contributors'=>count($fresh),'updated_at'=>$updated,'age_seconds'=>$age,'freshness_state'=>$state,'kind'=>$kind,'sources'=>array_values(array_unique(array_column($fresh,'code')))];
    }

}
