<?php
declare(strict_types=1);
namespace HM5\Market\Adapters;
use HM5\Http\HttpClient;use HM5\Market\{AdapterResult,Parsing,SourceAdapter};
final class XausGlobalAdapter implements SourceAdapter
{
    public function fetch(array $source):AdapterResult
    {
        $sep=str_contains((string)$source['source_url'],'?')?'&':'?';$url=(string)$source['source_url'].$sep.'fresh='.time();$r=(new HttpClient())->get($url,(int)$source['timeout_seconds'],['Accept: application/json']);if(!$r['ok'])return new AdapterResult(false,[],[],[],'HTTP '.$r['code'].' '.$r['error'],$r['code'],$r['duration_ms']);return $this->parse($r['body'],$r['code'],$r['duration_ms']);
    }
    public function parse(string $body,int $httpCode=200,int $durationMs=0):AdapterResult
    {
        $j=json_decode($body,true);if(!is_array($j))return new AdapterResult(false,[],[],[],'Invalid XAUS JSON',$httpCode,$durationMs);
        $gold=Parsing::num($j['spot_usd_oz']??null);$silver=Parsing::num($j['silver_usd_oz']??null);$ts=Parsing::isoDate((string)($j['price_as_of']??$j['updated_at']??''));$quotes=[];
        if($gold&&$gold>0)$quotes[]=Parsing::globalQuote('gold',$gold,$ts,['stale'=>(bool)($j['stale']??false),'source'=>$j['price_source']??$j['source']??'xaus.com']);
        if($silver&&$silver>0)$quotes[]=Parsing::globalQuote('silver',$silver,$ts,['source'=>$j['silver_source']??'xaus.com']);
        $fx=[];$egp=Parsing::num($j['fx_rates']['EGP']??null);$currency=strtoupper((string)($j['xau']['currency']??$j['currency']??''));if(!$egp&&$currency==='EGP')$egp=Parsing::num($j['fx_rate']??null);
        if($egp&&$egp>0)$fx[]=['base'=>'USD','quote'=>'EGP','buy'=>$egp,'sell'=>$egp,'mid'=>$egp,'source_timestamp'=>$ts,'meta'=>['source'=>'xaus','stale'=>(bool)($j['fx_stale']??false)]];
        return new AdapterResult(!empty($quotes),$quotes,$fx,[],'ok',$httpCode,$durationMs);
    }
}
