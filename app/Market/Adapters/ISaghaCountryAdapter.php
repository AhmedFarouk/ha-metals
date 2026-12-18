<?php
declare(strict_types=1);
namespace HM5\Market\Adapters;
use HM5\Http\HttpClient;use HM5\Market\{AdapterResult,CountryCatalog,Parsing,SourceAdapter};
final class ISaghaCountryAdapter implements SourceAdapter
{
    public function fetch(array $source):AdapterResult
    {
        $country=strtoupper((string)($source['country_code']??'EG'));if(!in_array($country,['EG','AE','SA'],true))$country='EG';
        $url=(string)$source['source_url'];$r=(new HttpClient())->get($url,(int)$source['timeout_seconds'],['Referer: https://market.isagha.com/','Accept-Language: ar,en;q=0.8']);
        if(!$r['ok'])return new AdapterResult(false,[],[],[],'HTTP '.$r['code'].' '.$r['error'],$r['code'],$r['duration_ms']);
        return $this->parseFor($r['body'],$country,CountryCatalog::currency($country),$r['code'],$r['duration_ms']);
    }
    public function parse(string $body,int $httpCode=200,int $durationMs=0):AdapterResult{return $this->parseFor($body,'EG','EGP',$httpCode,$durationMs);}
    private function parseFor(string $body,string $country,string $currency,int $httpCode,int $durationMs):AdapterResult
    {
        $text=Parsing::text($body);$quotes=[];$crx=match($country){'AE'=>'(?:د\\.?إ|AED)','SA'=>'(?:ر\\.?س|SAR)',default=>'(?:ج\\.?\\s*م|EGP)'};
        foreach(['24','22','21','18','14'] as $p){$pat='/عيار\\s*'.$p.'\\s+([0-9][0-9,.]*)\\s*'.$crx.'(?:\\s+[^0-9%]{0,25})?\\s+([0-9][0-9,.]*)\\s*'.$crx.'/iu';if(!preg_match($pat,$text,$m))continue;$sell=Parsing::num($m[1]);$buy=Parsing::num($m[2]);if(!$sell||$sell<=0)continue;if($buy&&$buy>$sell)[$sell,$buy]=[$buy,$sell];$quotes[]=Parsing::quote($country,'gold',$p,$currency,$sell,$buy,null,null,null,['provider'=>'iSagha','price_role'=>'sell/buy']);}
        foreach(['999','925','900','800','600'] as $p){$pat='/عيار\\s*'.$p.'\\s+([0-9][0-9,.]*)\\s*'.$crx.'(?:\\s+[^0-9%]{0,25})?\\s+([0-9][0-9,.]*)\\s*'.$crx.'/iu';if(!preg_match($pat,$text,$m))continue;$sell=Parsing::num($m[1]);$buy=Parsing::num($m[2]);if(!$sell||$sell<=0)continue;if($buy&&$buy>$sell)[$sell,$buy]=[$buy,$sell];$quotes[]=Parsing::quote($country,'silver',$p,$currency,$sell,$buy,null,null,null,['provider'=>'iSagha','price_role'=>'sell/buy']);}
        $fx=[];if($country==='EG'&&preg_match('/الدولار\\s+الأمريكي\\s+([0-9][0-9,.]*)\\s*(?:ج\\.?\\s*م|EGP)\\s+([0-9][0-9,.]*)\\s*(?:ج\\.?\\s*م|EGP)/iu',$text,$m)){$sell=Parsing::num($m[1]);$buy=Parsing::num($m[2]);if($sell&&$sell>0)$fx[]=['base'=>'USD','quote'=>'EGP','buy'=>$buy,'sell'=>$sell,'mid'=>$buy?($buy+$sell)/2:$sell,'source_timestamp'=>null,'meta'=>['provider'=>'iSagha']];}
        return new AdapterResult(!empty($quotes),$quotes,$fx,[],empty($quotes)?'iSagha parsed no supported rows':'ok',$httpCode,$durationMs);
    }
}
