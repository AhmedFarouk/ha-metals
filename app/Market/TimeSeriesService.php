<?php
declare(strict_types=1);
namespace HM5\Market;

use HM5\Core\{Config,Db,Logger};
use PDO;

/**
 * Materializes chart-ready local-currency candles from the current market and
 * the global historical series already stored in MySQL.
 *
 * Public chart endpoints remain read-only. Historical recovery is performed
 * at deploy/admin/collector time; ChartService can also build an in-memory
 * derived fallback from the same DB data when materialization has not run yet.
 */
final class TimeSeriesService
{
    private const OZ_GRAMS=31.1034768;

    /** Capture every fresh market target at most once per configured heartbeat. */
    public function heartbeat(bool $force=false):array
    {
        $interval=max(30,min(300,Config::int('TIME_SERIES_HEARTBEAT_SECONDS',60)));
        if(!$force&&!$this->acquireHeartbeat($interval))return ['ok'=>true,'skipped'=>true,'written'=>0,'recalculated'=>0];
        $maxAge=max(120,min(3600,Config::int('CHART_OBSERVATION_MAX_AGE_SECONDS',600)));$pdo=Db::pdo();
        $st=$pdo->query("SELECT country_code,asset,purity,sell,source_count,confidence,updated_at FROM hm5_market_current WHERE country_code<>'GL' AND sell>0 AND updated_at>=DATE_SUB(NOW(),INTERVAL {$maxAge} SECOND)");
        $candle=new CandleService();$ind=new IndicatorService();$written=0;$recalc=0;
        foreach($st->fetchAll() as $r){$new=$candle->ensureMinute((string)$r['country_code'],(string)$r['asset'],(string)$r['purity'],(float)$r['sell'],(int)$r['source_count'],(float)$r['confidence']);if($new){$written++;try{$ind->recalculate((string)$r['country_code'],(string)$r['asset'],(string)$r['purity'],(float)$r['confidence']);$recalc++;}catch(\Throwable $e){Logger::error('timeseries_indicator_heartbeat',['country'=>$r['country_code'],'asset'=>$r['asset'],'purity'=>$r['purity'],'error'=>$e->getMessage()]);}}}
        return ['ok'=>true,'skipped'=>false,'written'=>$written,'recalculated'=>$recalc,'time'=>date(DATE_ATOM)];
    }

    /**
     * Backfill every supported country/asset/purity from the historical global
     * series already present in hm5_global_series. Current local premium is
     * carried across the derived history and tightly bounded. Real candles are
     * never overwritten.
     */
    public function recoverAll(?int $hours=null):array
    {
        $hours=max(24,min(24*90,$hours??Config::int('TIME_SERIES_BACKFILL_HOURS',720)));$maxPoints=max(60,min(1500,Config::int('TIME_SERIES_BACKFILL_MAX_POINTS',720)));$pdo=Db::pdo();$candle=new CandleService();$indicator=new IndicatorService();$targets=0;$written=0;$recalc=0;$assets=[];
        foreach(['gold','silver'] as $asset){$series=$this->globalRows($asset,$hours,$maxPoints);$assets[$asset]=count($series);if(!$series)continue;foreach(CountryCatalog::all() as $country=>$cfg){$fx=$this->fxMid($cfg['currency']);if($fx===null)continue;foreach(CountryCatalog::purities($asset) as $purity){$targets++;$ctx=$this->conversionContext($country,$asset,$purity,$fx,$series);$targetWritten=0;foreach($series as $row){$price=$this->convertGlobal((float)$row['price_usd_oz'],$asset,$purity,$fx,$ctx['premium']);if($price<=0)continue;if($candle->insertDerived($country,$asset,$purity,(string)$row['period_start'],$price,0,$ctx['confidence'],'global_derived_seed')){$written++;$targetWritten++;}}
                    $market=$this->marketRow($country,$asset,$purity);if($market&&(float)$market['sell']>0){$candle->ensureMinute($country,$asset,$purity,(float)$market['sell'],(int)$market['source_count'],(float)$market['confidence']);}
                    if($targetWritten>0||$market){try{$indicator->recalculate($country,$asset,$purity,(float)($market['confidence']??$ctx['confidence']));$recalc++;}catch(\Throwable $e){Logger::error('timeseries_indicator_recovery',['country'=>$country,'asset'=>$asset,'purity'=>$purity,'error'=>$e->getMessage()]);}}
                }}
        }
        if($written>0)$candle->bumpRevision();
        return ['ok'=>$written>0||$recalc>0,'hours'=>$hours,'assets'=>$assets,'targets'=>$targets,'written'=>$written,'recalculated'=>$recalc,'time'=>date(DATE_ATOM)];
    }

    /** Automatic one-shot recovery after a historical global source succeeds. */
    public function recoverIfSparse():array
    {
        $stats=$this->stats();if(($stats['targets']??0)>=16&&($stats['total']??0)>=200)return ['ok'=>true,'skipped'=>true,'reason'=>'history_present','stats'=>$stats];
        if(!$this->acquireRecoveryCooldown(900))return ['ok'=>true,'skipped'=>true,'reason'=>'cooldown','stats'=>$stats];
        return $this->recoverAll();
    }

    /** Read-only chart fallback built from MySQL global history. */
    public function derivedSeries(string $country,string $asset,string $purity,int $seconds,int $bucket):array
    {
        $country=strtoupper($country);if(!CountryCatalog::valid($country))$country='EG';$asset=$asset==='silver'?'silver':'gold';$purity=CountryCatalog::normalizePurity($asset,$purity,$country,false);$currency=CountryCatalog::currency($country);$fx=$this->fxMid($currency);if($fx===null)return [];$hours=(int)ceil($seconds/3600);$rows=$this->globalRows($asset,max(1,$hours),1500);if(!$rows)return [];$ctx=$this->conversionContext($country,$asset,$purity,$fx,$rows);$bars=[];
        foreach($rows as $row){$ts=strtotime((string)$row['period_start']);if(!$ts||$ts<time()-$seconds)continue;$price=$this->convertGlobal((float)$row['price_usd_oz'],$asset,$purity,$fx,$ctx['premium']);if($price<=0)continue;$k=(int)(floor($ts/$bucket)*$bucket);if(!isset($bars[$k]))$bars[$k]=['t'=>date('Y-m-d H:i:s',$k),'o'=>$price,'h'=>$price,'l'=>$price,'c'=>$price,'source_count'=>0,'confidence'=>$ctx['confidence'],'basis'=>'global_derived_fallback','is_derived'=>1];else{$bars[$k]['h']=max((float)$bars[$k]['h'],$price);$bars[$k]['l']=min((float)$bars[$k]['l'],$price);$bars[$k]['c']=$price;}}
        ksort($bars);return array_values($bars);
    }

    public function stats():array
    {
        $pdo=Db::pdo();$row=$pdo->query("SELECT COUNT(*) total, SUM(is_derived=0) live_rows, SUM(is_derived=1) derived_rows, COUNT(DISTINCT CONCAT(country_code,'|',asset,'|',purity)) targets, MIN(period_start) first_at, MAX(period_start) last_at FROM hm5_candles")->fetch()?:[];foreach(['total','live_rows','derived_rows','targets'] as $k)$row[$k]=(int)($row[$k]??0);return $row;
    }

    private function acquireRecoveryCooldown(int $interval):bool
    {
        return Db::tx(function(PDO $pdo)use($interval){$key='timeseries_recovery';$pdo->prepare("INSERT IGNORE INTO hm5_meta(meta_key,meta_value,updated_at) VALUES(?, '0', NOW())")->execute([$key]);$st=$pdo->prepare('SELECT meta_value FROM hm5_meta WHERE meta_key=? FOR UPDATE');$st->execute([$key]);$last=(int)($st->fetchColumn()?:0);if($last>0&&(time()-$last)<$interval)return false;$pdo->prepare('UPDATE hm5_meta SET meta_value=?,updated_at=NOW() WHERE meta_key=?')->execute([(string)time(),$key]);return true;});
    }

    private function acquireHeartbeat(int $interval):bool
    {
        return Db::tx(function(PDO $pdo)use($interval){$key='timeseries_heartbeat';$pdo->prepare("INSERT IGNORE INTO hm5_meta(meta_key,meta_value,updated_at) VALUES(?, '0', NOW())")->execute([$key]);$st=$pdo->prepare('SELECT meta_value FROM hm5_meta WHERE meta_key=? FOR UPDATE');$st->execute([$key]);$last=(int)($st->fetchColumn()?:0);if($last>0&&(time()-$last)<$interval)return false;$pdo->prepare('UPDATE hm5_meta SET meta_value=?,updated_at=NOW() WHERE meta_key=?')->execute([(string)time(),$key]);return true;});
    }

    private function globalRows(string $asset,int $hours,int $maxPoints):array
    {
        $pdo=Db::pdo();$hours=max(1,min(2160,$hours));$st=$pdo->prepare("SELECT period_start,price_usd_oz FROM hm5_global_series WHERE asset=? AND period_start>=DATE_SUB(NOW(),INTERVAL {$hours} HOUR) AND price_usd_oz>0 ORDER BY period_start ASC");$st->execute([$asset]);$rows=$st->fetchAll();$n=count($rows);if($n<=$maxPoints)return $rows;$step=max(1,(int)floor($n/$maxPoints));$out=[];for($i=0;$i<$n;$i+=$step)$out[]=$rows[$i];if($out&&end($out)!==end($rows))$out[]=$rows[$n-1];return $out;
    }

    private function fxMid(string $currency):?float
    {
        if($currency==='USD')return 1.0;$pdo=Db::pdo();foreach(["s.price_category IN ('currency_market','mixed')","s.price_category='currency_official'"] as $where){$st=$pdo->prepare("SELECT f.mid FROM hm5_fx_current f JOIN hm5_sources s ON s.id=f.source_id WHERE f.base_currency='USD' AND f.quote_currency=? AND f.mid>0 AND s.is_enabled=1 AND s.is_deleted=0 AND {$where} ORDER BY f.fetched_at DESC,s.weight DESC LIMIT 12");$st->execute([$currency]);$vals=array_map('floatval',$st->fetchAll(PDO::FETCH_COLUMN));$vals=array_values(array_filter($vals,fn($v)=>$v>0));if($vals){sort($vals,SORT_NUMERIC);$n=count($vals);return $n%2?$vals[intdiv($n,2)]:($vals[$n/2-1]+$vals[$n/2])/2;}}return null;
    }

    private function conversionContext(string $country,string $asset,string $purity,float $fx,array $series):array
    {
        $last=(float)($series[count($series)-1]['price_usd_oz']??0);$market=$this->marketRow($country,$asset,$purity);$theoretical=$this->convertGlobal($last,$asset,$purity,$fx,1.0);$premium=1.0;if($market&&$theoretical>0&&(float)$market['sell']>0){$candidate=(float)$market['sell']/$theoretical;$lo=max(.5,min(.95,Config::float('TIME_SERIES_DERIVED_PREMIUM_MIN',.70)));$hi=max(1.05,min(1.60,Config::float('TIME_SERIES_DERIVED_PREMIUM_MAX',1.30)));$premium=max($lo,min($hi,$candidate));}$confidence=min(55.0,max(20.0,(float)($market['confidence']??35)*0.60));return ['premium'=>$premium,'confidence'=>$confidence];
    }

    private function convertGlobal(float $usdOz,string $asset,string $purity,float $fx,float $premium):float
    {
        if($usdOz<=0||$fx<=0)return 0.0;$factor=$asset==='silver'?((float)$purity/999.0):((float)$purity/24.0);return ($usdOz/self::OZ_GRAMS)*$factor*$fx*$premium;
    }

    private function marketRow(string $country,string $asset,string $purity):?array
    {
        $st=Db::pdo()->prepare('SELECT sell,source_count,confidence,basis,updated_at FROM hm5_market_current WHERE country_code=? AND asset=? AND purity=? LIMIT 1');$st->execute([$country,$asset,$purity]);$r=$st->fetch();return $r?:null;
    }
}
