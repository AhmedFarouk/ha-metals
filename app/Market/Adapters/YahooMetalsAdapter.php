<?php
declare(strict_types=1);
namespace HM5\Market\Adapters;

use HM5\Http\HttpClient;
use HM5\Market\{AdapterResult,Parsing,SourceAdapter};

/** Futures fallback with one-month hourly series, used only as a lower-weight global reference. */
final class YahooMetalsAdapter implements SourceAdapter
{
    public function fetch(array $source):AdapterResult
    {
        $asset=(string)($source['asset']??'gold')==='silver'?'silver':'gold';$symbol=$asset==='silver'?'SI=F':'GC=F';
        $url='https://query1.finance.yahoo.com/v8/finance/chart/'.rawurlencode($symbol).'?interval=1h&range=1mo&includePrePost=true';
        $r=(new HttpClient())->get($url,(int)($source['timeout_seconds']??10),['Accept: application/json']);
        if(!$r['ok'])return new AdapterResult(false,[],[],[],'Yahoo HTTP '.$r['code'].' '.$r['error'],$r['code'],$r['duration_ms']);
        return $this->parseFor($r['body'],$asset,$r['code'],$r['duration_ms']);
    }
    public function parse(string $body,int $httpCode=200,int $durationMs=0):AdapterResult{return $this->parseFor($body,'gold',$httpCode,$durationMs);}
    private function parseFor(string $body,string $asset,int $httpCode,int $durationMs):AdapterResult
    {
        $j=json_decode($body,true);$res=$j['chart']['result'][0]??null;if(!is_array($res))return new AdapterResult(false,[],[],[],'Invalid Yahoo metals JSON',$httpCode,$durationMs);
        $meta=is_array($res['meta']??null)?$res['meta']:[];$ts=$res['timestamp']??[];$close=$res['indicators']['quote'][0]['close']??[];$series=[];$last=null;
        if(is_array($ts)&&is_array($close))foreach($ts as $i=>$t){$v=$close[$i]??null;if(!is_numeric($t)||!is_numeric($v)||(float)$v<=0)continue;$last=(float)$v;$series[]=['asset'=>$asset,'period_start'=>date('Y-m-d H:00:00',(int)$t),'price_usd_oz'=>$last];}
        $price=Parsing::num($meta['regularMarketPrice']??$last);if(!$price||$price<=0)return new AdapterResult(false,[],[],[],'Yahoo metals price missing',$httpCode,$durationMs);
        $prev=Parsing::num($meta['chartPreviousClose']??$meta['previousClose']??null);$chg=$prev&&$prev>0?$price-$prev:null;$pct=$chg!==null?($chg/$prev)*100:null;$time=isset($meta['regularMarketTime'])?date('Y-m-d H:i:s',(int)$meta['regularMarketTime']):null;
        $q=Parsing::globalQuote($asset,$price,$time,['provider'=>'Yahoo Finance','kind'=>'futures_fallback']);$q['change_value']=$chg;$q['change_percent']=$pct;
        return new AdapterResult(true,[$q],[],$series,'ok',$httpCode,$durationMs);
    }
}
