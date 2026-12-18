<?php
declare(strict_types=1);
namespace HM5\Market\Adapters;

use HM5\Http\HttpClient;
use HM5\Market\{AdapterResult,Parsing,SourceAdapter};

final class GoldApiComAdapter implements SourceAdapter
{
    public function fetch(array $source):AdapterResult
    {
        $asset=(string)($source['asset']??'gold')==='silver'?'silver':'gold';
        $r=(new HttpClient())->get((string)$source['source_url'],(int)$source['timeout_seconds'],['Accept: application/json','Referer: https://gold-api.com/']);
        if(!$r['ok'])return new AdapterResult(false,[],[],[],'HTTP '.$r['code'].' '.$r['error'],$r['code'],$r['duration_ms']);
        return $this->parse((string)$r['body'],$asset,(int)$r['code'],(int)$r['duration_ms']);
    }

    /** Parse the public Gold-API.com payload independently so QA can test real response shapes without HTTP. */
    public function parse(string $body,string $asset='gold',int $httpCode=200,int $durationMs=0):AdapterResult
    {
        $asset=$asset==='silver'?'silver':'gold';$j=json_decode($body,true);
        if(!is_array($j))return new AdapterResult(false,[],[],[],'Gold-API.com invalid JSON',$httpCode,$durationMs);
        $price=Parsing::num($j['price']??null);
        if(!$price||$price<=0)return new AdapterResult(false,[],[],[],'Gold-API.com price missing',$httpCode,$durationMs);
        $timestamp=Parsing::isoDate((string)($j['updatedAt']??($j['updated_at']??'')));
        $q=Parsing::globalQuote($asset,$price,$timestamp,['provider'=>'Gold-API.com','symbol'=>(string)($j['symbol']??($asset==='gold'?'XAU':'XAG'))]);
        $q['buy']=Parsing::num($j['bid']??null)??$price;
        $q['sell']=Parsing::num($j['ask']??null)??$price;
        $q['mid']=$price;
        $q['change_value']=Parsing::num($j['change']??($j['change_value']??null));
        $q['change_percent']=Parsing::num($j['changePercent']??($j['change_percent']??null));
        return new AdapterResult(true,[$q],[],[],'ok',$httpCode,$durationMs);
    }
}
