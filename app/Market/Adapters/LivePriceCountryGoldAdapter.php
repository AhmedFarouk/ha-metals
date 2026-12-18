<?php
declare(strict_types=1);
namespace HM5\Market\Adapters;

use HM5\Http\HttpClient;
use HM5\Market\{AdapterResult,CountryCatalog,Parsing,SourceAdapter};

final class LivePriceCountryGoldAdapter implements SourceAdapter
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
        foreach(['24','22','21','18','14','10','8'] as $p){
            $patterns=[
                '/\b'.$p.'K\s+Gold\s*\/\s*gram\s+[-+]?[0-9.,]+%?\s+([0-9][0-9,.]*)\s+([0-9][0-9,.]*)\s+([0-9][0-9,.]*)/iu',
                '/\b'.$p.'K\s+Gold\s*\/\s*gram\s+[-+]?[0-9.,]+\s+([0-9][0-9,.]*)\s+([0-9][0-9,.]*)\s+([0-9][0-9,.]*)/iu',
            ];
            $m=null;foreach($patterns as $pat){if(preg_match($pat,$text,$mm)){$m=$mm;break;}}
            if(!$m)continue;$rate=Parsing::num($m[1]);$bid=Parsing::num($m[2]);$ask=Parsing::num($m[3]);if(!$rate||$rate<=0)continue;
            $quotes[]=Parsing::quote($country,'gold',$p,$currency,$rate,$bid,null,null,null,['price_basis'=>'Rate/'.$currency,'source_ask'=>$ask]);
        }
        $fx=$this->parseFx($text,$currency);
        return new AdapterResult(!empty($quotes),$quotes,$fx,[],empty($quotes)?'LivePriceOfGold parsed no gold rows':'ok',$httpCode,$durationMs);
    }
    private function parseFx(string $text,string $currency):array
    {
        if($currency==='USD')return [['base'=>'USD','quote'=>'USD','buy'=>1.0,'sell'=>1.0,'mid'=>1.0,'source_timestamp'=>null,'meta'=>['basis'=>'identity']]];
        $q=preg_quote($currency,'/');
        if(preg_match('/USD\s*\/\s*'.$q.'\s+[-+]?[0-9.,]+%?\s+([0-9][0-9,.]*)\s+([0-9][0-9,.]*)\s+([0-9][0-9,.]*)/iu',$text,$m)){
            $rate=Parsing::num($m[1]);$bid=Parsing::num($m[2]);$ask=Parsing::num($m[3]);if($rate&&$rate>0)return [['base'=>'USD','quote'=>$currency,'buy'=>$bid,'sell'=>$ask,'mid'=>$rate,'source_timestamp'=>null,'meta'=>['basis'=>'Rate/'.$currency]]];
        }
        if(preg_match('/USD\s*\/\s*'.$q.'\s+([0-9][0-9,.]*)/iu',$text,$m)){$rate=Parsing::num($m[1]);if($rate&&$rate>0)return [['base'=>'USD','quote'=>$currency,'buy'=>$rate,'sell'=>$rate,'mid'=>$rate,'source_timestamp'=>null,'meta'=>['basis'=>'page_fx']]];}
        return [];
    }
}
