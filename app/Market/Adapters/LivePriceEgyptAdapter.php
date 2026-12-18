<?php
declare(strict_types=1);
namespace HM5\Market\Adapters;

use HM5\Http\HttpClient;
use HM5\Market\{AdapterResult,Parsing,SourceAdapter};

final class LivePriceEgyptAdapter implements SourceAdapter
{
    public function fetch(array $source):AdapterResult
    {
        $r=(new HttpClient())->get((string)$source['source_url'],(int)$source['timeout_seconds'],['Referer: https://www.livepriceofgold.com/']);
        if(!$r['ok']) return new AdapterResult(false,[],[],[],'HTTP '.$r['code'].' '.$r['error'],$r['code'],$r['duration_ms']);
        return $this->parse($r['body'],$r['code'],$r['duration_ms']);
    }

    public function parse(string $body,int $httpCode=200,int $durationMs=0):AdapterResult
    {
        $text=Parsing::text($body);$quotes=[];
        foreach(['24','22','21','18','14'] as $p){
            $pat='/\b'.$p.'K\s+Gold\s*\/\s*gram\s+[-+]?[0-9.,]+%?\s+([0-9][0-9,.]*)\s+([0-9][0-9,.]*)\s+([0-9][0-9,.]*)/iu';
            if(!preg_match($pat,$text,$m)) continue;
            $rate=Parsing::num($m[1]);$bid=Parsing::num($m[2]);$ask=Parsing::num($m[3]);
            if(!$rate||$rate<=0) continue;
            // Business meaning: Rate/EGP is the published market/sell value; Bid is buy. Ask is preserved only as metadata.
            $quotes[]=Parsing::quote('EG','gold',$p,'EGP',$rate,$bid,null,null,null,['price_basis'=>'Rate/EGP','source_ask'=>$ask]);
        }
        $fx=[];
        if(preg_match('/USD\s*\/\s*EGP\s+[-+]?[0-9.,]+%?\s+([0-9][0-9,.]*)\s+([0-9][0-9,.]*)\s+([0-9][0-9,.]*)/iu',$text,$m)){
            $rate=Parsing::num($m[1]);$bid=Parsing::num($m[2]);$ask=Parsing::num($m[3]);
            if($rate&&$rate>0)$fx[]=['base'=>'USD','quote'=>'EGP','buy'=>$bid,'sell'=>$ask,'mid'=>$rate,'source_timestamp'=>null,'meta'=>['price_basis'=>'Rate/EGP']];
        }
        return new AdapterResult(!empty($quotes),$quotes,$fx,[],empty($quotes)?'LivePriceOfGold parsed no supported rows':'ok',$httpCode,$durationMs);
    }
}
