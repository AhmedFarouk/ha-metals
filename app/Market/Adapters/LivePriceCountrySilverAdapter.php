<?php
declare(strict_types=1);
namespace HM5\Market\Adapters;

use HM5\Http\HttpClient;
use HM5\Market\{AdapterResult,CountryCatalog,Parsing,SourceAdapter};

final class LivePriceCountrySilverAdapter implements SourceAdapter
{
    public function fetch(array $source):AdapterResult
    {
        $r=(new HttpClient())->get((string)$source['source_url'],(int)$source['timeout_seconds'],['Referer: https://www.livepriceofgold.com/']);
        if(!$r['ok'])return new AdapterResult(false,[],[],[],'HTTP '.$r['code'].' '.$r['error'],$r['code'],$r['duration_ms']);
        return $this->parse($r['body'],$source,$r['code'],$r['duration_ms']);
    }
    public function parse(string $body,array $source=[],int $httpCode=200,int $durationMs=0):AdapterResult
    {
        $country=strtoupper((string)($source['country_code']??'EG'));$currency=CountryCatalog::currency($country);$text=Parsing::text($body);$quotes=[];
        $this->append($quotes,$text,$country,$currency,'999',['/Silver\s*\/\s*Gram\s+([0-9][0-9,.]*)\s+([0-9][0-9,.]*)\s+([0-9][0-9,.]*)/iu','/\(999\)\s*Silver\s*\/\s*gram\s+([0-9][0-9,.]*)/iu']);
        $this->append($quotes,$text,$country,$currency,'925',['/925\s+Sterling\s+([0-9][0-9,.]*)\s+([0-9][0-9,.]*)\s+([0-9][0-9,.]*)/iu','/Sterling\s+Silver\s+([0-9][0-9,.]*)\s+([0-9][0-9,.]*)\s+([0-9][0-9,.]*)/iu','/\(925\)\s*Sterling\s*\/\s*gram\s+([0-9][0-9,.]*)/iu']);
        $fx=[];if($currency==='USD')$fx[]=['base'=>'USD','quote'=>'USD','buy'=>1.0,'sell'=>1.0,'mid'=>1.0,'source_timestamp'=>null,'meta'=>['basis'=>'identity']];else{$q=preg_quote($currency,'/');if(preg_match('/USD\s*\/\s*'.$q.'\s+([0-9][0-9,.]*)/iu',$text,$m)){$v=Parsing::num($m[1]);if($v&&$v>0)$fx[]=['base'=>'USD','quote'=>$currency,'buy'=>$v,'sell'=>$v,'mid'=>$v,'source_timestamp'=>null,'meta'=>['basis'=>'page_fx']];}}
        return new AdapterResult(!empty($quotes),$quotes,$fx,[],empty($quotes)?'LivePriceOfGold parsed no silver rows':'ok',$httpCode,$durationMs);
    }
    private function append(array &$quotes,string $text,string $country,string $currency,string $purity,array $patterns):void
    {
        foreach($patterns as $pat){if(!preg_match($pat,$text,$m))continue;$rate=Parsing::num($m[1]??null);if(!$rate||$rate<=0)continue;$bid=isset($m[2])?Parsing::num($m[2]):null;$ask=isset($m[3])?Parsing::num($m[3]):null;$quotes[]=Parsing::quote($country,'silver',$purity,$currency,$rate,$bid,null,null,null,['price_basis'=>'Rate/'.$currency,'source_ask'=>$ask]);return;}
    }
}
