<?php
declare(strict_types=1);
namespace HM5\Market;

use HM5\Core\Db;

/** Statistical indicator engine. Calculations are cadence-aware so recovered hourly DB history can warm the model immediately. */
final class IndicatorService
{
    public function recalculate(string $country,string $asset,string $purity,float $marketConfidence):void
    {
        $pdo=Db::pdo();$st=$pdo->prepare('SELECT period_start,open,high,low,close,is_derived,basis FROM hm5_candles WHERE country_code=? AND asset=? AND purity=? ORDER BY period_start DESC LIMIT 720');$st->execute([$country,$asset,$purity]);$rows=array_reverse($st->fetchAll());$d=$this->calculate($rows,$marketConfidence);
        $up=$pdo->prepare("INSERT INTO hm5_indicators_current(country_code,asset,purity,sample_count,sma20,ema20,ema50,rsi14,atr14,momentum_15m,momentum_60m,volatility,trend_score,direction,confidence,forecast_15m_pct,forecast_60m_pct,forecast_240m_pct,forecast_low_pct,forecast_high_pct,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,NOW()) ON DUPLICATE KEY UPDATE sample_count=VALUES(sample_count),sma20=VALUES(sma20),ema20=VALUES(ema20),ema50=VALUES(ema50),rsi14=VALUES(rsi14),atr14=VALUES(atr14),momentum_15m=VALUES(momentum_15m),momentum_60m=VALUES(momentum_60m),volatility=VALUES(volatility),trend_score=VALUES(trend_score),direction=VALUES(direction),confidence=VALUES(confidence),forecast_15m_pct=VALUES(forecast_15m_pct),forecast_60m_pct=VALUES(forecast_60m_pct),forecast_240m_pct=VALUES(forecast_240m_pct),forecast_low_pct=VALUES(forecast_low_pct),forecast_high_pct=VALUES(forecast_high_pct),updated_at=NOW()");
        $up->execute([$country,$asset,$purity,$d['sample_count'],$d['sma20'],$d['ema20'],$d['ema50'],$d['rsi14'],$d['atr14'],$d['momentum_15m'],$d['momentum_60m'],$d['volatility'],$d['trend_score'],$d['direction'],$d['confidence'],$d['forecast_15m_pct'],$d['forecast_60m_pct'],$d['forecast_240m_pct'],$d['forecast_low_pct'],$d['forecast_high_pct']]);
    }

    /** Pure calculator used by DB materialization and the read-only API fallback. */
    public function calculate(array $inputRows,float $marketConfidence):array
    {
        $rows=$this->normalizeRows($inputRows);$n=count($rows);$closes=array_map(fn($r)=>(float)$r['close'],$rows);$cadence=$this->cadenceMinutes($rows);$span=$this->spanMinutes($rows);$age=$this->lastAgeMinutes($rows);$coverage=$this->coverageRatio($rows,60,$cadence);$derived=$n?count(array_filter($rows,fn($r)=>(int)($r['is_derived']??0)===1))/$n:0.0;
        $sma20=$this->sma($closes,20);$ema20=$this->ema($closes,20);$ema50=$this->ema($closes,50);$rsi=$this->rsi($closes,14);$atr=$this->atr($rows,14);$slope=$this->regressionSlopePctPerMinute($rows,max(60,(int)round($cadence*30)));$m15=$this->momentumMinutes($rows,15);$m60=$this->momentumMinutes($rows,60);if($cadence>22.5)$m15=$slope*15;if($cadence>90)$m60=$slope*60;$vol=$this->minuteVolatility($rows,max(120,(int)round($cadence*60)));
        $score=null;$fc15=$fc60=$fc240=$low=$high=null;$direction='warming';$freshLimit=max(15,$cadence*3+5);$enough=$n>=20&&$span>=max(15,$cadence*14)&&$age<=$freshLimit;
        if(!$enough){$conf=max(0,min(35,$marketConfidence*0.45+min(12,$coverage*12)));}
        else{
            $emaSignal=($ema20!==null&&$ema50!==null&&$ema50!=0)?(($ema20-$ema50)/$ema50)*100:0.0;$rsiSignal=$rsi===null?0.0:max(-1.0,min(1.0,($rsi-50)/25));$mom15=$m15??0.0;
            $score=0.34*$this->norm($emaSignal,0.35)+0.31*$this->norm($slope,0.04)+0.20*$rsiSignal+0.15*$this->norm($mom15,0.45);$direction=$score>0.55?'strong_up':($score>0.18?'up':($score<-0.55?'strong_down':($score<-0.18?'down':'sideways')));
            $fc15=$this->clamp($slope*15+($m15??0)*0.20,-3,3);$fc60=$this->clamp($slope*60+($m60??$m15??0)*0.25,-6,6);$fc240=$this->clamp($slope*240+($m60??0)*0.35,-10,10);$sigma1m=max(0.002,(float)($vol??0.02));$unc=$this->clamp($sigma1m*sqrt(60)*1.645,0.12,6.0);$low=$this->clamp($fc60-$unc,-12,12);$high=$this->clamp($fc60+$unc,-12,12);$freshness=max(0,1-min(1,$age/$freshLimit));$derivedPenalty=$derived*18;
            $conf=($marketConfidence*0.52)+($coverage*23)+(min(1,$n/90)*12)+($freshness*8)-min(20,$sigma1m*45)-$derivedPenalty;$conf=max(10,min(95,$conf));
        }
        return ['sample_count'=>$n,'sma20'=>$sma20,'ema20'=>$ema20,'ema50'=>$ema50,'rsi14'=>$rsi,'atr14'=>$atr,'momentum_15m'=>$m15,'momentum_60m'=>$m60,'volatility'=>$vol,'trend_score'=>$score,'direction'=>$direction,'confidence'=>$conf,'forecast_15m_pct'=>$fc15,'forecast_60m_pct'=>$fc60,'forecast_240m_pct'=>$fc240,'forecast_low_pct'=>$low,'forecast_high_pct'=>$high,'resolution_minutes'=>round($cadence,2),'span_minutes'=>round($span,2),'age_minutes'=>round($age,2),'derived_ratio'=>round($derived,4),'provisional'=>$derived>0.5,'series_basis'=>$derived>0.5?'global_derived':'local_live'];
    }

    public function calculateFromChartPoints(array $points,float $marketConfidence):array{return $this->calculate($points,$marketConfidence);}

    private function normalizeRows(array $rows):array
    {
        $out=[];foreach($rows as $r){$t=(string)($r['period_start']??$r['t']??'');if($t===''||strtotime($t)===false)continue;$c=(float)($r['close']??$r['c']??0);if($c<=0)continue;$o=(float)($r['open']??$r['o']??$c);$h=(float)($r['high']??$r['h']??max($o,$c));$l=(float)($r['low']??$r['l']??min($o,$c));$out[]=['period_start'=>$t,'open'=>$o,'high'=>$h,'low'=>$l,'close'=>$c,'is_derived'=>(int)($r['is_derived']??0),'basis'=>(string)($r['basis']??'unknown')];}usort($out,fn($a,$b)=>strcmp($a['period_start'],$b['period_start']));return $out;
    }
    private function sma(array $v,int $p):?float{if(count($v)<$p)return null;$a=array_slice($v,-$p);return array_sum($a)/$p;}
    private function ema(array $v,int $p):?float{if(count($v)<$p)return null;$seed=array_sum(array_slice($v,0,$p))/$p;$k=2/($p+1);$e=$seed;for($i=$p;$i<count($v);$i++)$e=$v[$i]*$k+$e*(1-$k);return $e;}
    private function rsi(array $v,int $p):?float{if(count($v)<$p+1)return null;$g=0.0;$l=0.0;for($i=count($v)-$p;$i<count($v);$i++){$d=$v[$i]-$v[$i-1];if($d>=0)$g+=$d;else$l+=abs($d);}if($l==0.0)return $g==0.0?50.0:100.0;$rs=($g/$p)/($l/$p);return 100-(100/(1+$rs));}
    private function atr(array $rows,int $p):?float{if(count($rows)<$p+1)return null;$trs=[];for($i=1;$i<count($rows);$i++){$h=(float)$rows[$i]['high'];$l=(float)$rows[$i]['low'];$pc=(float)$rows[$i-1]['close'];$trs[]=max($h-$l,abs($h-$pc),abs($l-$pc));}return count($trs)<$p?null:array_sum(array_slice($trs,-$p))/$p;}
    private function momentumMinutes(array $rows,int $minutes):?float{if(count($rows)<2)return null;$last=end($rows);$lastTs=strtotime((string)$last['period_start']);$lastV=(float)$last['close'];if(!$lastTs||$lastV<=0)return null;$target=$lastTs-$minutes*60;$candidate=null;foreach($rows as $r){$ts=strtotime((string)$r['period_start']);if($ts!==false&&$ts<=$target)$candidate=$r;else if($ts!==false&&$ts>$target)break;}if(!$candidate)return null;$old=(float)$candidate['close'];return $old>0?(($lastV-$old)/$old)*100:null;}
    private function regressionSlopePctPerMinute(array $rows,int $windowMinutes):float{if(count($rows)<3)return 0.0;$lastTs=strtotime((string)end($rows)['period_start']);if(!$lastTs)return 0.0;$cut=$lastTs-$windowMinutes*60;$a=[];foreach($rows as $r){$ts=strtotime((string)$r['period_start']);if($ts!==false&&$ts>=$cut)$a[]=[$ts,(float)$r['close']];}if(count($a)<3)return 0.0;$t0=$a[0][0];$n=count($a);$sx=$sy=$sxy=$sxx=0.0;foreach($a as [$ts,$y]){$x=($ts-$t0)/60;$sx+=$x;$sy+=$y;$sxy+=$x*$y;$sxx+=$x*$x;}$den=$n*$sxx-$sx*$sx;if(abs($den)<1e-12)return 0.0;$slope=($n*$sxy-$sx*$sy)/$den;$last=(float)$a[$n-1][1];return $last!=0?($slope/$last)*100:0.0;}
    private function minuteVolatility(array $rows,int $windowMinutes):?float{if(count($rows)<4)return null;$lastTs=strtotime((string)end($rows)['period_start']);if(!$lastTs)return null;$cut=$lastTs-$windowMinutes*60;$returns=[];$prev=null;foreach($rows as $r){$ts=strtotime((string)$r['period_start']);$v=(float)$r['close'];if($ts===false||$ts<$cut||$v<=0)continue;if($prev){[$pts,$pv]=$prev;$dt=max(1/60,($ts-$pts)/60);$r=(log($v/$pv)*100)/sqrt($dt);if(is_finite($r)&&abs($r)<=20.0)$returns[]=$r;}$prev=[$ts,$v];}if(count($returns)<3)return null;$m=array_sum($returns)/count($returns);$ss=0.0;foreach($returns as $x)$ss+=($x-$m)**2;return sqrt($ss/(count($returns)-1));}
    private function cadenceMinutes(array $rows):float{if(count($rows)<2)return 1.0;$d=[];for($i=1;$i<count($rows);$i++){$a=strtotime((string)$rows[$i-1]['period_start']);$b=strtotime((string)$rows[$i]['period_start']);if($a&&$b&&$b>$a)$d[]=($b-$a)/60;}if(!$d)return 1.0;sort($d,SORT_NUMERIC);$n=count($d);return max(1/60,$n%2?$d[intdiv($n,2)]:($d[$n/2-1]+$d[$n/2])/2);}
    private function spanMinutes(array $rows):float{if(count($rows)<2)return 0.0;$a=strtotime((string)$rows[0]['period_start']);$b=strtotime((string)end($rows)['period_start']);return ($a&&$b)?max(0,($b-$a)/60):0.0;}
    private function coverageRatio(array $rows,int $minutes,float $cadence):float{if(!$rows)return 0.0;$last=strtotime((string)end($rows)['period_start']);if(!$last)return 0.0;$cut=$last-$minutes*60;$n=0;foreach($rows as $r){$ts=strtotime((string)$r['period_start']);if($ts!==false&&$ts>=$cut)$n++;}$expected=max(1,$minutes/max($cadence,1/60));return max(0,min(1,$n/$expected));}
    private function lastAgeMinutes(array $rows):float{if(!$rows)return INF;$ts=strtotime((string)end($rows)['period_start']);return $ts?max(0,(time()-$ts)/60):INF;}
    private function norm(float $v,float $scale):float{return max(-1,min(1,$v/max(0.000001,$scale)));}
    private function clamp(float $v,float $lo,float $hi):float{return max($lo,min($hi,$v));}
}
