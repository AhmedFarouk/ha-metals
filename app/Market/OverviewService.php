<?php
declare(strict_types=1);
namespace HM5\Market;
use HM5\Core\Db;

final class OverviewService
{
    public function overview():array
    {
        $out=[];foreach(CountryCatalog::all() as $code=>$cfg){$out[$code]=['country'=>$cfg,'gold'=>$this->summary($code,'gold',CountryCatalog::overviewPurity($code,'gold')),'silver'=>$this->summary($code,'silver',CountryCatalog::overviewPurity($code,'silver'))];}
        return ['countries'=>$out,'updated_at'=>date(DATE_ATOM),'coverage'=>$this->coverage()];
    }

    public function country(string $code):array
    {
        $code=strtoupper($code);if(!CountryCatalog::valid($code))$code='EG';$cfg=CountryCatalog::get($code);
        return ['country'=>$cfg,'gold'=>$this->assetBundle($code,'gold'),'silver'=>$this->assetBundle($code,'silver'),'source_health'=>$this->sourceHealth($code),'market_info'=>['currency'=>$cfg['currency'],'currency_name_ar'=>$cfg['currency_name_ar'],'timezone'=>$cfg['timezone'],'gold_default'=>$cfg['gold_default'],'silver_default'=>$cfg['silver_default']],'updated_at'=>date(DATE_ATOM)];
    }

    public function comparison(string $asset='gold',string $purity='24',int $hours=24):array
    {
        $asset=in_array($asset,['gold','silver'],true)?$asset:'gold';$purity=CountryCatalog::normalizePurity($asset,$purity,'EG',true);$hours=max(1,min(720,$hours));$rows=[];
        foreach(CountryCatalog::all() as $code=>$cfg){
            $p=CountryCatalog::normalizePurity($asset,$purity,$code,true);$cur=$this->summary($code,$asset,$p);
            $range=$hours<=1?'1h':($hours<=6?'6h':($hours<=24?'24h':($hours<=168?'7d':'30d')));$chart=(new ChartService())->get($code,$asset,$p,$range);$pts=$chart['points']??[];
            $rebased=[];$base=null;foreach($pts as $r){$v=(float)($r['c']??0);if($base===null&&$v>0)$base=$v;if($base&&$v>0)$rebased[]=['t'=>$r['t'],'v'=>(($v/$base)-1)*100];}
            $fx=$cfg['currency']==='USD'?1.0:$this->fx('USD',$cfg['currency']);$usd=($fx&&isset($cur['sell'])&&$cur['sell']!==null)?((float)$cur['sell']/$fx):null;
            $rows[$code]=['country'=>$cfg,'purity'=>$p,'current'=>$cur,'normalized_usd_g'=>$usd,'fx'=>$fx,'points'=>$rebased];
        }
        return ['asset'=>$asset,'purity'=>$purity,'hours'=>$hours,'countries'=>$rows,'updated_at'=>date(DATE_ATOM)];
    }

    private function coverage():array
    {
        $pdo=Db::pdo();$out=[];foreach(CountryCatalog::codes() as $code){$st=$pdo->prepare('SELECT COUNT(*) FROM hm5_market_current WHERE country_code=? AND sell>0');$st->execute([$code]);$out[$code]=(int)$st->fetchColumn();}return $out;
    }

    private function summary(string $country,string $asset,string $purity):array
    {
        $st=Db::pdo()->prepare('SELECT * FROM hm5_market_current WHERE country_code=? AND asset=? AND purity=? LIMIT 1');$st->execute([$country,$asset,$purity]);$r=$st->fetch();if($r&&$r['buy']!==null&&Parsing::validLocalBuy((float)$r['sell'],(float)$r['buy'])===null)$r['buy']=null;
        if(!$r)$r=['country_code'=>$country,'asset'=>$asset,'purity'=>$purity,'currency'=>CountryCatalog::currency($country),'sell'=>null,'buy'=>null,'mid'=>null,'change_percent'=>null,'high_24h'=>null,'low_24h'=>null,'source_count'=>0,'confidence'=>0,'basis'=>'pending','updated_at'=>null];
        return (new DataQualityService())->decorateMarket($r);
    }

    private function assetBundle(string $country,string $asset):array
    {
        $pdo=Db::pdo();$st=$pdo->prepare('SELECT * FROM hm5_market_current WHERE country_code=? AND asset=? ORDER BY CAST(purity AS UNSIGNED) DESC');$st->execute([$country,$asset]);$q=new DataQualityService();$rows=[];foreach($st->fetchAll() as $row){if($row['buy']!==null&&Parsing::validLocalBuy((float)$row['sell'],(float)$row['buy'])===null)$row['buy']=null;$rows[]=$q->decorateMarket($row);} $def=CountryCatalog::defaultPurity($country,$asset);$main=null;foreach($rows as $r)if((string)$r['purity']===$def){$main=$r;break;}if(!$main)$main=$this->summary($country,$asset,$def);
        $i=$pdo->prepare('SELECT * FROM hm5_indicators_current WHERE country_code=? AND asset=? AND purity=? LIMIT 1');$i->execute([$country,$asset,$def]);$ind=$i->fetch()?:null;
        if(!$ind||(string)($ind['direction']??'warming')==='warming'||(int)($ind['sample_count']??0)<20){try{$chart=(new ChartService())->get($country,$asset,$def,'7d');if(count($chart['points']??[])>=20){$calc=(new IndicatorService())->calculateFromChartPoints($chart['points'],(float)($main['confidence']??35));$calc['updated_at']=$chart['server_time']??date('Y-m-d H:i:s');$calc['series_basis']=$chart['series_basis']??$calc['series_basis']??'database';$calc['provisional']=(bool)($chart['provisional']??false);$ind=array_merge($ind?:[],$calc);}}catch(\Throwable){}}
        return ['default_purity'=>$def,'market'=>$main,'purities'=>$rows,'indicators'=>$ind,'outlook'=>$this->outlook($ind,$main)];
    }

    private function outlook(?array $i,array $m):array
    {
        $direction=(string)($i['direction']??'warming');$confidence=min((float)($i['confidence']??0),(float)($m['confidence']??0));
        return ['direction'=>$direction,'confidence'=>$confidence,'forecast_15m_pct'=>$i['forecast_15m_pct']??null,'forecast_60m_pct'=>$i['forecast_60m_pct']??null,'forecast_240m_pct'=>$i['forecast_240m_pct']??null,'range_low_pct'=>$i['forecast_low_pct']??null,'range_high_pct'=>$i['forecast_high_pct']??null,'sample_count'=>(int)($i['sample_count']??0),'updated_at'=>$i['updated_at']??$m['updated_at']??null];
    }

    private function sourceHealth(string $country):array
    {
        $st=Db::pdo()->prepare("SELECT code,name_ar,name_en,asset,market_scope,status,health_class,is_enabled,refresh_seconds,last_success_at,last_attempt_at,last_http_code,last_duration_ms,last_message,consecutive_failures FROM hm5_sources WHERE is_deleted=0 AND is_enabled=1 AND (country_code=? OR country_code IS NULL) ORDER BY CASE WHEN country_code=? THEN 0 ELSE 1 END,priority,id LIMIT 80");$st->execute([$country,$country]);$q=new DataQualityService();return array_map(fn($r)=>$q->sourceHealth($r),$st->fetchAll());
    }

    private function fx(string $base,string $quote):?float
    {
        if($base===$quote)return 1.0;foreach(["s.price_category IN ('currency_market','mixed')","s.price_category='currency_official'"] as $categoryWhere){$st=Db::pdo()->prepare("SELECT f.mid FROM hm5_fx_current f JOIN hm5_sources s ON s.id=f.source_id WHERE f.base_currency=? AND f.quote_currency=? AND s.is_enabled=1 AND s.is_deleted=0 AND {$categoryWhere} AND f.fetched_at>=DATE_SUB(NOW(),INTERVAL 12 HOUR) ORDER BY f.fetched_at DESC,s.weight DESC LIMIT 8");$st->execute([$base,$quote]);$vals=array_map('floatval',$st->fetchAll(\PDO::FETCH_COLUMN));$vals=array_values(array_filter($vals,fn($v)=>$v>0));if($vals){sort($vals,SORT_NUMERIC);$n=count($vals);return $n%2?$vals[intdiv($n,2)]:($vals[$n/2-1]+$vals[$n/2])/2;}}return null;
    }
}
