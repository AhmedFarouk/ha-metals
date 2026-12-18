<?php
declare(strict_types=1);
namespace HM5\Market\Adapters;

use HM5\Http\HttpClient;
use HM5\Market\{AdapterResult,Parsing,SourceAdapter};

final class OpenErFxAdapter implements SourceAdapter
{
    public function fetch(array $source):AdapterResult
    {
        $r=(new HttpClient())->get((string)$source['source_url'],(int)$source['timeout_seconds'],['Accept: application/json']);
        if(!$r['ok'])return new AdapterResult(false,[],[],[],'HTTP '.$r['code'].' '.$r['error'],$r['code'],$r['duration_ms']);
        return $this->parse((string)$r['body'],(int)$r['code'],(int)$r['duration_ms']);
    }

    /** One keyless response contains every supported quote currency. */
    public function parse(string $body,int $httpCode=200,int $durationMs=0):AdapterResult
    {
        $j=json_decode($body,true);
        if(!is_array($j)||($j['result']??'')!=='success')return new AdapterResult(false,[],[],[],'Invalid open ExchangeRate-API response',$httpCode,$durationMs);
        $ts=!empty($j['time_last_update_unix'])?date('Y-m-d H:i:s',(int)$j['time_last_update_unix']):null;$fx=[];
        foreach(['EGP','AED','SAR'] as $quote){
            $rate=Parsing::num($j['rates'][$quote]??null);
            if($rate&&$rate>0)$fx[]=['base'=>'USD','quote'=>$quote,'buy'=>$rate,'sell'=>$rate,'mid'=>$rate,'source_timestamp'=>$ts,'meta'=>['provider'=>'open.er-api.com','bundle'=>true]];
        }
        $fx[]=['base'=>'USD','quote'=>'USD','buy'=>1.0,'sell'=>1.0,'mid'=>1.0,'source_timestamp'=>$ts,'meta'=>['provider'=>'identity']];
        return new AdapterResult(count($fx)>1,[],$fx,[],count($fx)>1?'ok':'Supported FX rates missing',$httpCode,$durationMs);
    }
}
