<?php
declare(strict_types=1);
namespace HM5\Market\Adapters;

use HM5\Http\HttpClient;
use HM5\Market\{AdapterResult,Parsing,SourceAdapter};

/** XAUS first-party intraday series (1..48h), including millisecond timestamps. */
final class XausIntradayAdapter implements SourceAdapter
{
    public function fetch(array $source):AdapterResult
    {
        $r=(new HttpClient())->get((string)$source['source_url'],(int)($source['timeout_seconds']??10),['Accept: application/json']);
        if(!$r['ok'])return new AdapterResult(false,[],[],[],'HTTP '.$r['code'].' '.$r['error'],$r['code'],$r['duration_ms']);
        $j=json_decode($r['body'],true);if(!is_array($j))return new AdapterResult(false,[],[],[],'Invalid XAUS intraday JSON',$r['code'],$r['duration_ms']);
        $points=$j['points']??($j['data']['points']??[]);$series=[];$asset=str_contains(strtolower((string)$source['source_url']),'symbol=xag')?'silver':'gold';
        if(is_array($points))foreach($points as $p){
            if(!is_array($p))continue;$price=Parsing::num($p['p']??$p['price']??$p['c']??null);$t=$p['t']??$p['time']??$p['timestamp']??null;
            if(!$price||$price<=0||$t===null)continue;$ts=null;
            if(is_numeric($t)){$epoch=(float)$t;if($epoch>20000000000)$epoch/=1000;$sec=(int)round($epoch);if($sec>946684800&&$sec<4102444800)$ts=date('Y-m-d H:i:s',$sec);}else{$ts=Parsing::isoDate((string)$t);}
            if($ts)$series[]=['asset'=>$asset,'period_start'=>$ts,'price_usd_oz'=>$price,'source_code'=>(string)$source['code']];
        }
        $state=(string)($j['data_state']['status']??'');$msg=$series?'ok'.($state!==''?' · '.$state:''):'No XAUS intraday points'.($state!==''?' · '.$state:'');
        return new AdapterResult(!empty($series),[],[],$series,$msg,$r['code'],$r['duration_ms']);
    }
}
