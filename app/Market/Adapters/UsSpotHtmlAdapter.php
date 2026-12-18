<?php
declare(strict_types=1);
namespace HM5\Market\Adapters;

use HM5\Http\HttpClient;
use HM5\Market\{AdapterResult,Parsing,SourceAdapter};

/** US spot-price pages: Kitco, APMEX, JM Bullion and Monex. Values are normalized to USD/gram. */
final class UsSpotHtmlAdapter implements SourceAdapter
{
    private const OZ_TO_G=31.1034768;
    public function fetch(array $source):AdapterResult
    {
        $r=(new HttpClient())->get((string)$source['source_url'],(int)($source['timeout_seconds']??10),['Accept-Language: en-US,en;q=0.9']);
        if(!$r['ok'])return new AdapterResult(false,[],[],[],'HTTP '.$r['code'].' '.$r['error'],$r['code'],$r['duration_ms']);
        return $this->parseFor($r['body'],(string)$source['adapter'],(string)($source['asset']??'gold'),(string)$source['source_url'],$r['code'],$r['duration_ms']);
    }
    public function parse(string $body,int $httpCode=200,int $durationMs=0):AdapterResult{return $this->parseFor($body,'kitco','gold','fixture',$httpCode,$durationMs);}
    private function parseFor(string $body,string $provider,string $asset,string $url,int $httpCode,int $durationMs):AdapterResult
    {
        $asset=$asset==='silver'?'silver':'gold';$name=$asset==='gold'?'Gold':'Silver';$text=Parsing::text($body);$gram=null;$bid=null;$ask=null;
        $gramPatterns=[
            '/'.$name.'\s+Price(?:s)?\s+Per\s+Gram\s+\$?([0-9][0-9,.]*)/iu',
            '/1\s+gram\s+of\s+'.$name.'\s+is\s+\$?([0-9][0-9,.]*)/iu',
            '/gram\s+\$?([0-9][0-9,.]*)/iu',
        ];
        foreach($gramPatterns as $p){if(preg_match($p,$text,$m)){ $v=Parsing::num($m[1]); if($v&&$v>0&&$v<1000){$gram=$v;break;}}}
        $oz=null;
        $ozPatterns=['/'.$name.'\s+Spot\s+Price[^0-9]{0,25}\$?([0-9][0-9,.]*)/iu','/Live\s+'.$name.'\s+Price.*?Bid\s+([0-9][0-9,.]*)/iu'];
        foreach($ozPatterns as $p){if(preg_match($p,$text,$m)){ $v=Parsing::num($m[1]); if($v&&$v>100){$oz=$v;break;}}}
        if($gram===null&&$oz!==null)$gram=$oz/self::OZ_TO_G;
        if(preg_match('/Bid\s*:?\s*\$?([0-9][0-9,.]*)/iu',$text,$m)){$v=Parsing::num($m[1]);if($v&&$v>0)$bid=$v>100?$v/self::OZ_TO_G:$v;}
        if(preg_match('/Ask\s*:?\s*\$?([0-9][0-9,.]*)/iu',$text,$m)){$v=Parsing::num($m[1]);if($v&&$v>0)$ask=$v>100?$v/self::OZ_TO_G:$v;}
        if(!$gram||$gram<=0)return new AdapterResult(false,[],[],[],'US spot page fetched but USD/gram was not parsed',$httpCode,$durationMs);
        $sell=$ask&&$ask>0?$ask:$gram;$buy=$bid&&$bid>0?$bid:null;
        return new AdapterResult(true,[Parsing::quote('US',$asset,$asset==='gold'?'24':'999','USD',$sell,$buy,null,null,null,['provider'=>$provider,'source_url'=>$url,'kind'=>'spot'])],[],[],'ok',$httpCode,$durationMs);
    }
}
