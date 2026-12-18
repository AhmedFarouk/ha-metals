<?php
declare(strict_types=1);
namespace HM5\Market;

use HM5\Core\{Config,Db};

final class ChartService
{
    public function get(string $country,string $asset,string $purity,string $range):array
    {
        [$seconds,$bucket]=$this->range($range);$country=strtoupper($country);if(!CountryCatalog::valid($country))$country='EG';$asset=in_array($asset,['gold','silver'],true)?$asset:'gold';$purity=CountryCatalog::normalizePurity($asset,$purity,$country,false);$pdo=Db::pdo();
        $sql="SELECT FROM_UNIXTIME(FLOOR(UNIX_TIMESTAMP(period_start)/{$bucket})*{$bucket}) bucket, SUBSTRING_INDEX(GROUP_CONCAT(open ORDER BY period_start ASC),',',1) o, MAX(high) h, MIN(low) l, SUBSTRING_INDEX(GROUP_CONCAT(close ORDER BY period_start DESC),',',1) c, MAX(source_count) source_count, AVG(confidence) confidence, MIN(is_derived) all_derived, SUM(is_derived=0) live_samples, MAX(basis) basis FROM hm5_candles WHERE country_code=? AND asset=? AND purity=? AND period_start>=DATE_SUB(NOW(),INTERVAL {$seconds} SECOND) GROUP BY FLOOR(UNIX_TIMESTAMP(period_start)/{$bucket}) ORDER BY bucket ASC";
        $st=$pdo->prepare($sql);$st->execute([$country,$asset,$purity]);$raw=$st->fetchAll();$points=[];foreach($raw as $r)$points[]=['t'=>$r['bucket'],'o'=>(float)$r['o'],'h'=>(float)$r['h'],'l'=>(float)$r['l'],'c'=>(float)$r['c'],'source_count'=>(int)$r['source_count'],'confidence'=>round((float)$r['confidence'],2),'is_derived'=>(int)($r['all_derived']??0),'basis'=>(string)($r['basis']??'database')];

        // Read-only safety net: if the materialized local series is still sparse after a deploy,
        // derive historical points from hm5_global_series and merge real candles on top.
        if(Config::bool('TIME_SERIES_FALLBACK_ENABLED',true)&&count($points)<20){$derived=(new TimeSeriesService())->derivedSeries($country,$asset,$purity,$seconds,$bucket);if($derived)$points=$this->mergePoints($derived,$points);}
        $closes=array_map(fn($p)=>(float)$p['c'],$points);$ema20=$this->emaSeries($closes,20);$ema50=$this->emaSeries($closes,50);$derivedCount=0;$liveCount=0;foreach($points as $i=>&$p){$p['ema20']=$ema20[$i];$p['ema50']=$ema50[$i];if((int)($p['is_derived']??0)===1)$derivedCount++;else$liveCount++;}unset($p);
        $global=$this->globalSeries($asset,$seconds,$bucket);$provisional=$derivedCount>0&&$derivedCount>=max(1,$liveCount);
        return ['ok'=>true,'range'=>$range,'bucket_seconds'=>$bucket,'points'=>$points,'global'=>$global,'stats'=>$this->stats($points),'series_basis'=>$provisional?'global_derived_seed':'local_market_database','provisional'=>$provisional,'derived_points'=>$derivedCount,'live_points'=>$liveCount,'server_time'=>date(DATE_ATOM)];
    }
    private function range(string $r):array{return match($r){'1h'=>[3600,60],'6h'=>[21600,300],'7d'=>[604800,1800],'30d'=>[2592000,3600],default=>[86400,300]};}
    private function mergePoints(array $derived,array $live):array{$map=[];foreach($derived as $p)$map[(string)$p['t']]=$p;foreach($live as $p)$map[(string)$p['t']]=$p;ksort($map);return array_values($map);}
    private function emaSeries(array $v,int $p):array{$out=array_fill(0,count($v),null);if(count($v)<$p)return $out;$e=array_sum(array_slice($v,0,$p))/$p;$out[$p-1]=round($e,6);$k=2/($p+1);for($i=$p;$i<count($v);$i++){$e=$v[$i]*$k+$e*(1-$k);$out[$i]=round($e,6);}return $out;}
    private function stats(array $p):array{if(!$p)return ['open'=>null,'close'=>null,'high'=>null,'low'=>null,'change_percent'=>null,'points'=>0];$o=(float)$p[0]['o'];$last=$p[count($p)-1];$c=(float)$last['c'];$high=max(array_column($p,'h'));$low=min(array_column($p,'l'));return ['open'=>$o,'close'=>$c,'high'=>$high,'low'=>$low,'change_percent'=>$o!=0?(($c-$o)/$o)*100:null,'points'=>count($p)];}
    private function globalSeries(string $asset,int $seconds,int $bucket):array{$pdo=Db::pdo();$sql="SELECT FROM_UNIXTIME(FLOOR(UNIX_TIMESTAMP(period_start)/{$bucket})*{$bucket}) bucket, AVG(price_usd_oz) price FROM hm5_global_series WHERE asset=? AND period_start>=DATE_SUB(NOW(),INTERVAL {$seconds} SECOND) GROUP BY FLOOR(UNIX_TIMESTAMP(period_start)/{$bucket}) ORDER BY bucket ASC";$st=$pdo->prepare($sql);$st->execute([$asset]);$rows=$st->fetchAll();if(!$rows)return [];$first=(float)$rows[0]['price'];return array_map(fn($r)=>['t'=>$r['bucket'],'price'=>(float)$r['price'],'index'=>$first>0?((float)$r['price']/$first)*100:null],$rows);}
}
