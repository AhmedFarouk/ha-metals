<?php
declare(strict_types=1);
namespace HM5\Market\Adapters;

use HM5\Http\HttpClient;
use HM5\Market\{AdapterResult,CountryCatalog,Parsing,SourceAdapter};

/** Reliable multi-country local-currency reference. One source row = one country/asset. */
final class ZahabPriceCountryAdapter implements SourceAdapter
{
    public function fetch(array $source):AdapterResult
    {
        $country=strtoupper((string)($source['country_code']??'EG'));
        if(!CountryCatalog::valid($country))$country='EG';
        $asset=(string)($source['asset']??'gold')==='silver'?'silver':'gold';
        $map=[
            'EG'=>['locale'=>'ar-eg','currency'=>'EGP','rx'=>'(?:جنيه|ج\\.?\\s*م|EGP)'],
            'AE'=>['locale'=>'ar-ae','currency'=>'AED','rx'=>'(?:درهم|د\\.?إ|AED)'],
            'SA'=>['locale'=>'ar-sa','currency'=>'SAR','rx'=>'(?:ريال|ر\\.?س|SAR)'],
            'US'=>['locale'=>'ar-us','currency'=>'USD','rx'=>'(?:دولار|\\$|USD)'],
        ][$country];
        $url=trim((string)($source['source_url']??''));
        if($url==='')$url='https://www.zahabprice.com/'.$map['locale'].($asset==='silver'?'/silver':'');
        $r=(new HttpClient())->get($url,(int)($source['timeout_seconds']??8),['Accept-Language: ar,en;q=0.8','Referer: https://www.zahabprice.com/']);
        if(!$r['ok'])return new AdapterResult(false,[],[],[],'HTTP '.$r['code'].' '.$r['error'],$r['code'],$r['duration_ms']);
        return $this->parseFor($r['body'],$country,$asset,$map['currency'],$map['rx'],$url,$r['code'],$r['duration_ms']);
    }

    public function parse(string $body,int $httpCode=200,int $durationMs=0):AdapterResult
    {
        return $this->parseFor($body,'EG','gold','EGP','(?:جنيه|ج\\.?\\s*م|EGP)','fixture',$httpCode,$durationMs);
    }

    private function parseFor(string $body,string $country,string $asset,string $currency,string $currencyRx,string $url,int $httpCode,int $durationMs):AdapterResult
    {
        $text=Parsing::text($body);$quotes=[];
        if($asset==='gold'){
            foreach(['24','22','21','18','14'] as $p){
                $patterns=[
                    '/سعر\\s*(?:جرام\\s*)?(?:الذهب\\s*)?عيار\\s*'.$p.'[^0-9]{0,70}([0-9][0-9,.]*)\\s*'.$currencyRx.'/iu',
                    '/عيار\\s*'.$p.'[^0-9]{0,70}([0-9][0-9,.]*)\\s*'.$currencyRx.'/iu',
                    '/'.$p.'\\s*Karat\\s+Gold\\s+Price[^0-9]{0,45}([0-9][0-9,.]*)\\s*(?:Pound|Dirham|Riyal|Dollar|EGP|AED|SAR|USD)/iu',
                ];
                foreach($patterns as $pat){if(!preg_match($pat,$text,$m))continue;$v=Parsing::num($m[1]);if(!$v||$v<=0)continue;if($country==='US'&&$v>500)continue;$quotes[]=Parsing::quote($country,'gold',$p,$currency,$v,null,null,null,null,['provider'=>'ZahabPrice','source_url'=>$url,'price_role'=>'local_reference']);break;}
            }
        }else{
            foreach(['999','925','900','800','600'] as $p){
                $patterns=[
                    '/فضة\\s*(?:عيار\\s*)?'.$p.'[^0-9]{0,70}([0-9][0-9,.]*)\\s*'.$currencyRx.'/iu',
                    '/عيار\\s*'.$p.'[^0-9]{0,70}([0-9][0-9,.]*)\\s*'.$currencyRx.'/iu',
                    '/Silver\\s*'.$p.'[^0-9]{0,70}([0-9][0-9,.]*)\\s*(?:Pound|Dirham|Riyal|Dollar|EGP|AED|SAR|USD)/iu',
                ];
                foreach($patterns as $pat){if(!preg_match($pat,$text,$m))continue;$v=Parsing::num($m[1]);if(!$v||$v<=0)continue;if($country==='US'&&$v>30)continue;$quotes[]=Parsing::quote($country,'silver',$p,$currency,$v,null,null,null,null,['provider'=>'ZahabPrice','source_url'=>$url,'price_role'=>'local_reference']);break;}
            }
        }
        return new AdapterResult(!empty($quotes),$quotes,[],[],empty($quotes)?'ZahabPrice parsed no supported local rows':'ok',$httpCode,$durationMs);
    }
}
