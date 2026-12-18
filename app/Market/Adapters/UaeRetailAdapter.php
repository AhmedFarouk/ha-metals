<?php
declare(strict_types=1);
namespace HM5\Market\Adapters;

use HM5\Http\HttpClient;
use HM5\Market\{AdapterResult,Parsing,SourceAdapter};

/** UAE retail feeds retained from the original platform: iGold, Gulf News and PaisaBazaar. */
final class UaeRetailAdapter implements SourceAdapter
{
    public function fetch(array $source):AdapterResult
    {
        $r=(new HttpClient())->get((string)$source['source_url'],(int)($source['timeout_seconds']??10),['Accept-Language: en-AE,en;q=0.9','Referer: https://www.google.com/']);
        if(!$r['ok'])return new AdapterResult(false,[],[],[],'HTTP '.$r['code'].' '.$r['error'],$r['code'],$r['duration_ms']);
        return $this->parseFor($r['body'],(string)$source['adapter'],(string)($source['asset']??'gold'),(string)$source['source_url'],$r['code'],$r['duration_ms']);
    }
    public function parse(string $body,int $httpCode=200,int $durationMs=0):AdapterResult{return $this->parseFor($body,'igold_ae','gold','fixture',$httpCode,$durationMs);}
    private function parseFor(string $body,string $adapter,string $asset,string $url,int $httpCode,int $durationMs):AdapterResult
    {
        $text=Parsing::text($body);$quotes=[];$asset=$asset==='silver'?'silver':'gold';
        if($asset==='silver'){
            if($adapter==='igold_ae'){foreach(['/Silver[^0-9]{0,50}([0-9][0-9,.]*)\s*(?:AED|درهم)/iu','/Silver[^0-9]{0,50}([0-9][0-9,.]*)/iu','/فضة[^0-9]{0,50}([0-9][0-9,.]*)/iu'] as $pat){if(!preg_match($pat,$text,$m))continue;$v=Parsing::num($m[1]);if($v!==null&&$v>=0.1&&$v<=500){$quotes[]=Parsing::quote('AE','silver','999','AED',$v,null,null,null,null,['provider'=>'iGold UAE','source_url'=>$url]);break;}}}
        }else{
            foreach(['24','22','21','18','14'] as $p){
                $patterns=match($adapter){
                    'gulfnews_ae'=>['/'.$p.'\s*Carat\s+([0-9][0-9,.]*)/iu','/'.$p.'K[^0-9]{0,35}([0-9][0-9,.]*)/iu'],
                    'paisabazaar_ae'=>['/'.$p.'\s*KARAT\s+GOLD[^0-9]{0,100}(?:AED)?\s*([0-9][0-9,.]*)/iu','/Gold\s*'.$p.'k\s*AED\s*([0-9][0-9,.]*)/iu'],
                    default=>['/'.$p.'\s*Carat\s*Gold[^0-9]{0,45}([0-9][0-9,.]*)\s*AED/iu','/'.$p.'K[^0-9]{0,45}([0-9][0-9,.]*)\s*AED/iu'],
                };
                foreach($patterns as $pat){if(!preg_match($pat,$text,$m))continue;$v=Parsing::num($m[1]);if(!$v||$v<20||$v>2000)continue;$quotes[]=Parsing::quote('AE','gold',$p,'AED',$v,null,null,null,null,['provider'=>$adapter,'source_url'=>$url]);break;}
            }
        }
        return new AdapterResult((bool)$quotes,$quotes,[],[],$quotes?'ok':'UAE retail page parsed no supported rates',$httpCode,$durationMs);
    }
}
