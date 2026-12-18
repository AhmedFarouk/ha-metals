<?php
declare(strict_types=1);
namespace HM5\Market;

use HM5\Core\{Config,Db};

final class MarketProjector
{
    private array $purities=['gold'=>['24','22','21','18','14','12','10','9'],'silver'=>['999','925','900','800','600']];

    public function rebuildAll():void
    {
        $this->rebuildGlobal('gold');$this->rebuildGlobal('silver');
        foreach(CountryCatalog::all() as $country=>$cfg)foreach($this->purities as $asset=>$purities){foreach($purities as $purity)$this->rebuildLocal($country,$asset,$purity,$cfg['currency']);$this->repairPurityLadder($country,$asset,$cfg['currency']);}
    }

    public function rebuildFromResult(AdapterResult $result):void
    {
        $global=[];$local=[];$fxChanged=!empty($result->fx);
        foreach($result->quotes as $q){$country=(string)($q['country_code']??'');$asset=(string)($q['asset']??'');$purity=(string)($q['purity']??'');if($country==='GL'&&$asset!=='')$global[$asset]=true;elseif(CountryCatalog::valid($country)&&$asset!==''&&$purity!=='')$local[$country.'|'.$asset.'|'.$purity]=[$country,$asset,$purity,(string)($q['currency']??CountryCatalog::currency($country))];}
        foreach(array_keys($global) as $asset)$this->rebuildGlobal($asset);
        foreach($local as [$country,$asset,$purity,$currency])$this->rebuildLocal($country,$asset,$purity,$currency);
        if($global||$fxChanged){foreach(CountryCatalog::all() as $country=>$cfg)foreach($this->purities as $asset=>$purities)foreach($purities as $purity){if(!isset($local[$country.'|'.$asset.'|'.$purity])&&$this->needsTheoreticalRefresh($country,$asset,$purity))$this->rebuildLocal($country,$asset,$purity,$cfg['currency']);}}
        $touched=[];foreach($local as [$c,$a])$touched[$c.'|'.$a]=[$c,$a,CountryCatalog::currency($c)];if($global||$fxChanged){foreach(CountryCatalog::all() as $c=>$cfg)foreach(array_keys($this->purities) as $a)$touched[$c.'|'.$a]=[$c,$a,$cfg['currency']];}foreach($touched as [$c,$a,$cur])$this->repairPurityLadder($c,$a,$cur);
    }

    private function rebuildGlobal(string $asset):void
    {
        $maxAge=max(120,min(Config::int('QUOTE_MAX_AGE_SECONDS',900),Config::int('MARKET_REFRESH_SECONDS',60)*3));$pdo=Db::pdo();$st=$pdo->prepare("SELECT q.mid,q.sell,q.buy,q.fetched_at,s.weight FROM hm5_quotes_current q JOIN hm5_sources s ON s.id=q.source_id WHERE q.country_code='GL' AND q.asset=? AND q.purity='spot' AND s.is_enabled=1 AND q.fetched_at>=DATE_SUB(NOW(),INTERVAL {$maxAge} SECOND)");$st->execute([$asset]);$rows=$st->fetchAll();if(!$rows)return;$values=[];foreach($rows as $r){$v=(float)($r['mid']??$r['sell']??0);if($v>0)$values[]=['value'=>$v,'weight'=>(float)$r['weight'],'fetched_at'=>$r['fetched_at']];}if(!$values)return;$filtered=$this->filterOutliers($values);$mid=$this->weightedMedian($filtered);$confidence=$this->confidence($filtered,$mid);$this->saveMarket('GL',$asset,'spot','USD',$mid,$mid,$mid,count($filtered),$confidence,'global_reference');
    }

    private function rebuildLocal(string $country,string $asset,string $purity,string $currency):void
    {
        $maxAge=max(120,min(Config::int('QUOTE_MAX_AGE_SECONDS',900),Config::int('LOCAL_REFRESH_SECONDS',90)*3));$pdo=Db::pdo();$st=$pdo->prepare("SELECT q.sell,q.buy,q.mid,q.fetched_at,s.weight,s.code FROM hm5_quotes_current q JOIN hm5_sources s ON s.id=q.source_id WHERE q.country_code=? AND q.asset=? AND q.purity=? AND s.is_enabled=1 AND q.fetched_at>=DATE_SUB(NOW(),INTERVAL {$maxAge} SECOND)");$st->execute([$country,$asset,$purity]);$rows=$st->fetchAll();$sellRows=[];$buyRows=[];$minBuy=max(.10,min(.95,Config::float('LOCAL_BUY_MIN_RATIO',.55)));$maxBuy=max(1.0,min(1.50,Config::float('LOCAL_BUY_MAX_RATIO',1.05)));foreach($rows as $r){$w=(float)$r['weight'];$sell=(float)($r['sell']??0);$buy=(float)($r['buy']??0);if($sell>0)$sellRows[]=['value'=>$sell,'weight'=>$w,'fetched_at'=>$r['fetched_at']];if($buy>0&&$sell>0){$ratio=$buy/$sell;if($ratio>=$minBuy&&$ratio<=$maxBuy)$buyRows[]=['value'=>$buy,'weight'=>$w,'fetched_at'=>$r['fetched_at']];}}
        if($sellRows){$sf=$this->filterOutliers($sellRows);$sell=$this->weightedMedian($sf);$buy=$buyRows?$this->weightedMedian($this->filterOutliers($buyRows)):null;$mid=$buy?($sell+$buy)/2:$sell;$confidence=$this->confidence($sf,$sell);$this->saveMarket($country,$asset,$purity,$currency,$sell,$buy,$mid,count($sf),$confidence,'local_consensus');return;}
        $theoretical=$this->theoretical($country,$asset,$purity,$currency);if($theoretical!==null)$this->saveMarket($country,$asset,$purity,$currency,$theoretical,null,$theoretical,0,32.0,'global_theoretical_fallback');
    }

    private function theoretical(string $country,string $asset,string $purity,string $currency):?float
    {
        $pdo=Db::pdo();$st=$pdo->prepare("SELECT mid FROM hm5_market_current WHERE country_code='GL' AND asset=? AND purity='spot' LIMIT 1");$st->execute([$asset]);$oz=(float)($st->fetchColumn()?:0);if($oz<=0)return null;$fx=$currency==='USD'?1.0:$this->fxMid('USD',$currency);if(!$fx)return null;$ratio=$asset==='gold'?max(0.01,min(1,((float)$purity)/24)):max(0.01,min(1,((float)$purity)/999));return ($oz/31.1034768)*$fx*$ratio;
    }

    private function fxMid(string $base,string $quote):?float
    {
        if($base===$quote)return 1.0;$pdo=Db::pdo();$maxAge=max(1200,Config::int('FX_MAX_AGE_SECONDS',21600));
        foreach(["s.price_category IN ('currency_market','mixed')","s.price_category='currency_official'"] as $categoryWhere){$st=$pdo->prepare("SELECT f.mid,s.weight,f.fetched_at FROM hm5_fx_current f JOIN hm5_sources s ON s.id=f.source_id WHERE f.base_currency=? AND f.quote_currency=? AND s.is_enabled=1 AND s.is_deleted=0 AND {$categoryWhere} AND f.fetched_at>=DATE_SUB(NOW(),INTERVAL {$maxAge} SECOND)");$st->execute([$base,$quote]);$rows=[];foreach($st->fetchAll() as $r){$v=(float)$r['mid'];if($v>0)$rows[]=['value'=>$v,'weight'=>(float)$r['weight'],'fetched_at'=>$r['fetched_at']];}if($rows)return $this->weightedMedian($this->filterOutliers($rows));}
        return null;
    }

    private function saveMarket(string $country,string $asset,string $purity,string $currency,float $sell,?float $buy,float $mid,int $sourceCount,float $confidence,string $basis):void
    {
        $pdo=Db::pdo();$oldSt=$pdo->prepare('SELECT sell,buy,revision FROM hm5_market_current WHERE country_code=? AND asset=? AND purity=?');$oldSt->execute([$country,$asset,$purity]);$old=$oldSt->fetch();$changed=!$old||abs((float)$old['sell']-$sell)>=0.0005||abs((float)($old['buy']??0)-(float)($buy??0))>=0.0005;$stats=$this->dayStats($country,$asset,$purity);$previous=$stats['open'];$high=$stats['high']===null?$sell:max((float)$stats['high'],$sell);$low=$stats['low']===null?$sell:min((float)$stats['low'],$sell);$change=$previous!==null?$sell-$previous:null;$changePct=$previous&&$previous!=0?($change/$previous)*100:null;$revision=$changed?$this->bumpRevision():(int)($old['revision']??$this->globalRevision());$st=$pdo->prepare("INSERT INTO hm5_market_current(country_code,asset,purity,currency,sell,buy,mid,previous_close,change_value,change_percent,high_24h,low_24h,source_count,confidence,basis,revision,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,NOW()) ON DUPLICATE KEY UPDATE currency=VALUES(currency),sell=VALUES(sell),buy=VALUES(buy),mid=VALUES(mid),previous_close=VALUES(previous_close),change_value=VALUES(change_value),change_percent=VALUES(change_percent),high_24h=VALUES(high_24h),low_24h=VALUES(low_24h),source_count=VALUES(source_count),confidence=VALUES(confidence),basis=VALUES(basis),revision=VALUES(revision),updated_at=NOW()");$st->execute([$country,$asset,$purity,$currency,$sell,$buy,$mid,$previous,$change,$changePct,$high,$low,$sourceCount,$confidence,$basis,$revision]);$newCandle=(new CandleService())->capture($country,$asset,$purity,$sell,$sourceCount,$confidence);if($country!=='GL'&&($changed||$newCandle))(new IndicatorService())->recalculate($country,$asset,$purity,$confidence);
    }

    /**
     * Cross-purity integrity guard. A lower purity may have a local premium/discount,
     * but it cannot economically collapse into another karat. When a projected row
     * deviates too far from the country's fresh reference purity, replace only that
     * row with a clearly-labelled derived value until local providers recover.
     */
    private function repairPurityLadder(string $country,string $asset,string $currency):void
    {
        $basePurity=$asset==='gold'?'24':'999';$pdo=Db::pdo();$st=$pdo->prepare('SELECT * FROM hm5_market_current WHERE country_code=? AND asset=? AND purity=? LIMIT 1');$st->execute([$country,$asset,$basePurity]);$base=$st->fetch();if(!$base||(float)($base['sell']??0)<=0)return;
        $baseSell=(float)$base['sell'];$baseBuy=$base['buy']!==null?(float)$base['buy']:null;$threshold=max(3.0,min(25.0,Config::float('PURITY_LADDER_MAX_DEVIATION_PERCENT',10.0)))/100.0;
        foreach($this->purities[$asset]??[] as $purity){if($purity===$basePurity)continue;$q=$pdo->prepare('SELECT * FROM hm5_market_current WHERE country_code=? AND asset=? AND purity=? LIMIT 1');$q->execute([$country,$asset,$purity]);$row=$q->fetch();if(!$row||(float)($row['sell']??0)<=0)continue;$ratio=$asset==='gold'?((float)$purity/24.0):((float)$purity/999.0);$expected=$baseSell*$ratio;if($expected<=0)continue;$deviation=abs((float)$row['sell']-$expected)/$expected;if($deviation<=$threshold)continue;$derivedBuy=$baseBuy!==null?$baseBuy*$ratio:null;$confidence=min(45.0,max(15.0,(float)($base['confidence']??30)*0.65));$this->saveMarket($country,$asset,$purity,$currency,$expected,$derivedBuy,$derivedBuy!==null?($expected+$derivedBuy)/2:$expected,0,$confidence,'theoretical');}
    }

    private function needsTheoreticalRefresh(string $country,string $asset,string $purity):bool
    {
        $maxAge=max(120,min(Config::int('QUOTE_MAX_AGE_SECONDS',900),Config::int('LOCAL_REFRESH_SECONDS',90)*3));$pdo=Db::pdo();$st=$pdo->prepare("SELECT 1 FROM hm5_quotes_current q JOIN hm5_sources s ON s.id=q.source_id WHERE q.country_code=? AND q.asset=? AND q.purity=? AND s.is_enabled=1 AND q.sell>0 AND q.fetched_at>=DATE_SUB(NOW(),INTERVAL {$maxAge} SECOND) LIMIT 1");$st->execute([$country,$asset,$purity]);return !$st->fetchColumn();
    }
    private function dayStats(string $country,string $asset,string $purity):array{$pdo=Db::pdo();$st=$pdo->prepare("SELECT open,high,low FROM hm5_candles WHERE country_code=? AND asset=? AND purity=? AND period_start>=DATE_SUB(NOW(),INTERVAL 24 HOUR) ORDER BY period_start ASC");$st->execute([$country,$asset,$purity]);$rows=$st->fetchAll();if(!$rows)return ['open'=>null,'high'=>null,'low'=>null];$high=null;$low=null;foreach($rows as $r){$high=$high===null?(float)$r['high']:max($high,(float)$r['high']);$low=$low===null?(float)$r['low']:min($low,(float)$r['low']);}return ['open'=>(float)$rows[0]['open'],'high'=>$high,'low'=>$low];}
    private function filterOutliers(array $rows):array{if(count($rows)<3)return $rows;$vals=array_column($rows,'value');sort($vals,SORT_NUMERIC);$median=$this->median($vals);$pct=max(.5,Config::float('CONSENSUS_OUTLIER_PERCENT',3.5));$abs=array_map(fn($v)=>abs($v-$median),$vals);sort($abs,SORT_NUMERIC);$mad=$this->median($abs);$limit=max($median*($pct/100),$mad*3.5);$f=array_values(array_filter($rows,fn($r)=>abs((float)$r['value']-$median)<=$limit));return $f?:$rows;}
    private function weightedMedian(array $rows):float{usort($rows,fn($a,$b)=>$a['value']<=>$b['value']);$total=array_sum(array_map(fn($r)=>max(.01,(float)$r['weight']),$rows));$acc=0;foreach($rows as $r){$acc+=max(.01,(float)$r['weight']);if($acc>=$total/2)return (float)$r['value'];}return (float)end($rows)['value'];}
    private function median(array $v):float{sort($v,SORT_NUMERIC);$n=count($v);if(!$n)return 0;$m=intdiv($n,2);return $n%2?(float)$v[$m]:((float)$v[$m-1]+(float)$v[$m])/2;}
    private function confidence(array $rows,float $center):float{$n=count($rows);if(!$n)return 0;$spread=0;foreach($rows as $r)$spread+=abs((float)$r['value']-$center)/max($center,.0001);$spread/=$n;$coverage=min(1,$n/4);return max(5,min(99,round(35+55*$coverage-300*$spread,2)));}
    private function bumpRevision():int{$pdo=Db::pdo();$pdo->exec("UPDATE hm5_meta SET meta_value=CAST(meta_value AS UNSIGNED)+1,updated_at=NOW() WHERE meta_key='market_revision'");return $this->globalRevision();}
    private function globalRevision():int{return (int)(Db::pdo()->query("SELECT meta_value FROM hm5_meta WHERE meta_key='market_revision'")->fetchColumn()?:1);}
}
