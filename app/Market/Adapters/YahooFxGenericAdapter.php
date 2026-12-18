<?php
declare(strict_types=1);
namespace HM5\Market\Adapters;
use HM5\Http\HttpClient;use HM5\Market\{AdapterResult,CountryCatalog,Parsing,SourceAdapter};
final class YahooFxGenericAdapter implements SourceAdapter
{
    public function fetch(array $source):AdapterResult
    {
        $r=(new HttpClient())->get((string)$source['source_url'],(int)$source['timeout_seconds'],['Accept: application/json']);if(!$r['ok'])return new AdapterResult(false,[],[],[],'HTTP '.$r['code'].' '.$r['error'],$r['code'],$r['duration_ms']);
        $j=json_decode($r['body'],true);$result=$j['chart']['result'][0]??null;$price=Parsing::num($result['meta']['regularMarketPrice']??$result['meta']['previousClose']??null);if(!$price||$price<=0)return new AdapterResult(false,[],[],[],'Yahoo FX missing price',$r['code'],$r['duration_ms']);
        $symbol=strtoupper((string)($result['meta']['symbol']??''));$country=strtoupper((string)($source['country_code']??''));$quote=CountryCatalog::valid($country)?CountryCatalog::currency($country):'';if(strlen($quote)!==3&&preg_match('/USD([A-Z]{3})=X/',$symbol,$m))$quote=$m[1];if(strlen($quote)!==3)return new AdapterResult(false,[],[],[],'Yahoo FX quote currency unresolved',$r['code'],$r['duration_ms']);
        return new AdapterResult(true,[],[['base'=>'USD','quote'=>$quote,'buy'=>$price,'sell'=>$price,'mid'=>$price,'source_timestamp'=>isset($result['meta']['regularMarketTime'])?date('Y-m-d H:i:s',(int)$result['meta']['regularMarketTime']):null,'meta'=>['symbol'=>$symbol]]],[],'ok',$r['code'],$r['duration_ms']);
    }
}
