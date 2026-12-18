<?php
declare(strict_types=1);
namespace HM5\Market;
use HM5\Core\Db;

final class CandleService
{
    /** Returns true when a new minute bucket was created. Live observations always replace a derived bucket for the same minute. */
    public function capture(string $country,string $asset,string $purity,float $price,int $sourceCount,float $confidence):bool
    {
        if($price<=0)return false;$period=date('Y-m-d H:i:00');$pdo=Db::pdo();
        $ins=$pdo->prepare("INSERT IGNORE INTO hm5_candles(country_code,asset,purity,period_start,open,high,low,close,source_count,confidence,samples,basis,is_derived) VALUES(?,?,?,?,?,?,?,?,?,?,1,'live_market',0)");
        $ins->execute([$country,$asset,$purity,$period,$price,$price,$price,$price,$sourceCount,$confidence]);$new=$ins->rowCount()===1;
        if(!$new){$up=$pdo->prepare("UPDATE hm5_candles SET high=GREATEST(high,?),low=LEAST(low,?),close=?,source_count=?,confidence=?,samples=CASE WHEN is_derived=1 THEN 1 ELSE samples+1 END,basis='live_market',is_derived=0 WHERE country_code=? AND asset=? AND purity=? AND period_start=?");$up->execute([$price,$price,$price,$sourceCount,$confidence,$country,$asset,$purity,$period]);}
        if($new)$this->bumpRevision();
        return $new;
    }

    /** Ensure one live observation for the current minute without inflating sample counts on page polling. */
    public function ensureMinute(string $country,string $asset,string $purity,float $price,int $sourceCount,float $confidence):bool
    {
        if($price<=0)return false;$period=date('Y-m-d H:i:00');$pdo=Db::pdo();
        $ins=$pdo->prepare("INSERT IGNORE INTO hm5_candles(country_code,asset,purity,period_start,open,high,low,close,source_count,confidence,samples,basis,is_derived) VALUES(?,?,?,?,?,?,?,?,?,?,1,'live_market',0)");
        $ins->execute([$country,$asset,$purity,$period,$price,$price,$price,$price,$sourceCount,$confidence]);$new=$ins->rowCount()===1;
        if(!$new){$st=$pdo->prepare('SELECT is_derived FROM hm5_candles WHERE country_code=? AND asset=? AND purity=? AND period_start=?');$st->execute([$country,$asset,$purity,$period]);if((int)$st->fetchColumn()===1){$up=$pdo->prepare("UPDATE hm5_candles SET open=?,high=?,low=?,close=?,source_count=?,confidence=?,samples=1,basis='live_market',is_derived=0 WHERE country_code=? AND asset=? AND purity=? AND period_start=?");$up->execute([$price,$price,$price,$price,$sourceCount,$confidence,$country,$asset,$purity,$period]);}}
        if($new)$this->bumpRevision();
        return $new;
    }

    /** Insert a historical derived point without overwriting any real market candle. */
    public function insertDerived(string $country,string $asset,string $purity,string $period,float $price,int $sourceCount,float $confidence,string $basis='global_derived_seed'):bool
    {
        if($price<=0||strtotime($period)===false)return false;$pdo=Db::pdo();
        $ins=$pdo->prepare('INSERT IGNORE INTO hm5_candles(country_code,asset,purity,period_start,open,high,low,close,source_count,confidence,samples,basis,is_derived) VALUES(?,?,?,?,?,?,?,?,?,?,1,?,1)');
        $ins->execute([$country,$asset,$purity,$period,$price,$price,$price,$price,$sourceCount,$confidence,$basis]);return $ins->rowCount()===1;
    }

    public function bumpRevision():void
    {
        Db::pdo()->exec("UPDATE hm5_meta SET meta_value=CAST(meta_value AS UNSIGNED)+1,updated_at=NOW() WHERE meta_key='chart_revision'");
    }
}
