<?php
declare(strict_types=1);
namespace HM5\Market;

use HM5\Core\{Config,Db};

final class DataQualityService
{
    public function decorateMarket(array $market):array
    {
        $country=(string)($market['country_code']??'EG');
        $asset=(string)($market['asset']??'gold');
        $updated=(string)($market['updated_at']??'');
        $expected=$country==='GL'?max(30,Config::int('MARKET_REFRESH_SECONDS',60)):max(30,Config::int('LOCAL_REFRESH_SECONDS',90));
        $age=$updated!==''&&($ts=strtotime($updated))?max(0,time()-$ts):null;
        $state=$this->freshnessState($age,$expected);
        $factor=$this->freshnessFactor($state);
        $raw=max(0.0,min(100.0,(float)($market['confidence']??0)));
        if(($market['basis']??'')==='global_theoretical_fallback')$raw=min($raw,45.0);
        $effective=round($raw*$factor,2);
        $market['raw_confidence']=$raw;
        $market['confidence']=$effective;
        $market['freshness_state']=$state;
        $market['freshness_age_seconds']=$age;
        $market['expected_refresh_seconds']=$expected;
        $market['is_live']=$state==='live';

        $coverage=$this->historyCoverage($country,$asset,(string)($market['purity']??''));
        $market['history_24h']=$coverage;
        if(!$coverage['usable_24h']){
            $market['high_24h']=null;
            $market['low_24h']=null;
        }
        return $market;
    }

    public function freshnessFactor(string $state):float
    {
        return match($state){'live'=>1.0,'degraded'=>0.72,'stale'=>0.35,default=>0.0};
    }

    public function freshnessState(?int $age,int $expected):string
    {
        if($age===null)return 'offline';
        $live=max(120,$expected*2);
        $degraded=max(300,$expected*4);
        $stale=max(600,$expected*8);
        if($age<=$live)return 'live';
        if($age<=$degraded)return 'degraded';
        if($age<=$stale)return 'stale';
        return 'offline';
    }

    public function historyCoverage(string $country,string $asset,string $purity):array
    {
        if($country===''||$asset===''||$purity==='')return ['points'=>0,'span_seconds'=>0,'usable_24h'=>false];
        try{
            $st=Db::pdo()->prepare("SELECT COUNT(*) points,MIN(period_start) first_at,MAX(period_start) last_at FROM hm5_candles WHERE country_code=? AND asset=? AND purity=? AND period_start>=DATE_SUB(NOW(),INTERVAL 24 HOUR)");
            $st->execute([$country,$asset,$purity]);$r=$st->fetch()?:[];
            $points=(int)($r['points']??0);$first=$r['first_at']??null;$last=$r['last_at']??null;
            $span=($first&&$last)?max(0,(int)(strtotime((string)$last)-strtotime((string)$first))):0;
            // Do not call a single/current point a 24-hour high/low. A minimum of 12 points
            // spanning at least two hours provides a conservative "usable" label.
            $usable=$points>=12&&$span>=7200;
            return ['points'=>$points,'span_seconds'=>$span,'first_at'=>$first,'last_at'=>$last,'usable_24h'=>$usable];
        }catch(\Throwable){return ['points'=>0,'span_seconds'=>0,'usable_24h'=>false];}
    }

    public function sourceHealth(array $row):array
    {
        $enabled=(int)($row['is_enabled']??1)===1;
        $refresh=max(30,(int)($row['refresh_seconds']??60));
        $last=(string)($row['last_success_at']??'');
        $age=$last!==''&&($ts=strtotime($last))?max(0,time()-$ts):null;
        $dbStatus=(string)($row['status']??'new');
        $class=(string)($row['health_class']??'');
        if(!$enabled){$effective='disabled';$class='disabled';}
        elseif($age!==null&&$age>$refresh*3&&$dbStatus==='ok'){$effective='stale';$class='stale';}
        else{$effective=$dbStatus;$class=$class!==''?$class:$dbStatus;}
        $row['status']=$effective;$row['health_class']=$class;$row['age_seconds']=$age;
        return $row;
    }
}
