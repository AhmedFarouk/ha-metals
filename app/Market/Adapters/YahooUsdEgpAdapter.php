<?php
declare(strict_types=1);
namespace HM5\Market\Adapters;
use HM5\Http\HttpClient;use HM5\Market\{AdapterResult,Parsing,SourceAdapter};
final class YahooUsdEgpAdapter implements SourceAdapter
{
    public function fetch(array $source):AdapterResult
    {
        $r=(new HttpClient())->get((string)$source['source_url'],(int)$source['timeout_seconds'],['Accept: application/json','Referer: https://finance.yahoo.com/']);if(!$r['ok'])return new AdapterResult(false,[],[],[],'HTTP '.$r['code'].' '.$r['error'],$r['code'],$r['duration_ms']);$j=json_decode($r['body'],true);$meta=$j['chart']['result'][0]['meta']??null;if(!is_array($meta))return new AdapterResult(false,[],[],[],'Invalid Yahoo FX JSON',$r['code'],$r['duration_ms']);$mid=Parsing::num($meta['regularMarketPrice']??null);if(!$mid||$mid<=0)return new AdapterResult(false,[],[],[],'Yahoo FX price missing',$r['code'],$r['duration_ms']);$ts=isset($meta['regularMarketTime'])?date('Y-m-d H:i:s',(int)$meta['regularMarketTime']):null;
        return new AdapterResult(true,[],[['base'=>'USD','quote'=>'EGP','buy'=>$mid,'sell'=>$mid,'mid'=>$mid,'source_timestamp'=>$ts,'meta'=>['symbol'=>'USDEGP=X']]],[],'ok',$r['code'],$r['duration_ms']);
    }
}
