<?php
declare(strict_types=1);
namespace HM5\Market\Adapters;

use HM5\Core\Config;
use HM5\Http\HttpClient;
use HM5\Market\{AdapterResult,Parsing,SourceAdapter};

final class GoldApiIoAdapter implements SourceAdapter
{
    public function fetch(array $source):AdapterResult
    {
        $key=Config::get('GOLDAPI_KEY','');if($key==='')return new AdapterResult(true,[],[],[],'skipped: GOLDAPI_KEY is empty',0,0,null,false);
        $asset=(string)($source['asset']??'gold')==='silver'?'silver':'gold';$sym=$asset==='silver'?'XAG':'XAU';$url='https://www.goldapi.io/api/'.$sym.'/USD';
        $r=(new HttpClient())->get($url,(int)($source['timeout_seconds']??10),['x-access-token: '.$key,'Content-Type: application/json','Accept: application/json']);if(!$r['ok'])return new AdapterResult(false,[],[],[],'GoldAPI HTTP '.$r['code'].' '.$r['error'],$r['code'],$r['duration_ms']);
        $j=json_decode($r['body'],true);$price=Parsing::num($j['price']??null);if(!$price||$price<=0)return new AdapterResult(false,[],[],[],'GoldAPI price missing',$r['code'],$r['duration_ms']);$t=isset($j['timestamp'])?date('Y-m-d H:i:s',(int)$j['timestamp']):null;$q=Parsing::globalQuote($asset,$price,$t,['provider'=>'GoldAPI.io']);$q['buy']=Parsing::num($j['bid']??null)??$price;$q['sell']=Parsing::num($j['ask']??null)??$price;$q['mid']=$price;$q['change_value']=Parsing::num($j['ch']??null);$q['change_percent']=Parsing::num($j['chp']??null);return new AdapterResult(true,[$q],[],[],'ok',$r['code'],$r['duration_ms']);
    }
}
