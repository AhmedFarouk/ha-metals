<?php
declare(strict_types=1);
namespace HM5\Market\Adapters;

use HM5\Http\HttpClient;
use HM5\Market\{AdapterResult,Parsing,SourceAdapter};

final class ISaghaEgyptAdapter implements SourceAdapter
{
    public function fetch(array $source):AdapterResult
    {
        $r=(new HttpClient())->get((string)$source['source_url'],(int)$source['timeout_seconds'],['Referer: https://market.isagha.com/']);
        if(!$r['ok']) return new AdapterResult(false,[],[],[],'HTTP '.$r['code'].' '.$r['error'],$r['code'],$r['duration_ms']);
        return $this->parse($r['body'],$r['code'],$r['duration_ms']);
    }

    public function parse(string $body,int $httpCode=200,int $durationMs=0):AdapterResult
    {
        $text=Parsing::text($body);$quotes=[];
        foreach(['24','22','21','18'] as $p){
            // Current market table: purity | sell | movement | buy.
            $pat='/عيار\s*'.$p.'\s+([0-9][0-9,.]*)\s*ج\.?\s*م\s+[-+]?[0-9][0-9,.]*\s*ج\.?\s*م\s+([0-9][0-9,.]*)\s*ج\.?\s*م/iu';
            if(!preg_match($pat,$text,$m)) continue;
            $sell=Parsing::num($m[1]);$buy=Parsing::num($m[2]);if(!$sell||$sell<=0)continue;
            if($buy&&$buy>$sell)[$sell,$buy]=[$buy,$sell];
            $quotes[]=Parsing::quote('EG','gold',$p,'EGP',$sell,$buy,null,null,null,['price_role'=>'sell/buy']);
        }
        foreach(['999','925','900','800','600'] as $p){
            $pat='/عيار\s*'.$p.'\s+([0-9][0-9,.]*)\s*ج\.?\s*م\s+[-+]?[0-9][0-9,.]*\s*ج\.?\s*م\s+([0-9][0-9,.]*)\s*ج\.?\s*م/iu';
            if(!preg_match($pat,$text,$m)) continue;
            $sell=Parsing::num($m[1]);$buy=Parsing::num($m[2]);if(!$sell||$sell<=0)continue;
            if($buy&&$buy>$sell)[$sell,$buy]=[$buy,$sell];
            $quotes[]=Parsing::quote('EG','silver',$p,'EGP',$sell,$buy,null,null,null,['price_role'=>'sell/buy']);
        }
        $fx=[];
        if(preg_match('/الدولار\s+الأمريكي\s+([0-9][0-9,.]*)\s*ج\.?\s*م\s+([0-9][0-9,.]*)\s*ج\.?\s*م/iu',$text,$m)){
            $sell=Parsing::num($m[1]);$buy=Parsing::num($m[2]);if($sell&&$sell>0)$fx[]=['base'=>'USD','quote'=>'EGP','buy'=>$buy,'sell'=>$sell,'mid'=>$buy?($buy+$sell)/2:$sell,'source_timestamp'=>null,'meta'=>['market'=>'isagha']];
        }
        return new AdapterResult(!empty($quotes),$quotes,$fx,[],empty($quotes)?'iSagha parsed no supported rows':'ok',$httpCode,$durationMs);
    }
}
