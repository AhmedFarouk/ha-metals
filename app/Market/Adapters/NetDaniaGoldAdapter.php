<?php
declare(strict_types=1);
namespace HM5\Market\Adapters;
use HM5\Http\HttpClient;use HM5\Market\{AdapterResult,Parsing,SourceAdapter};
final class NetDaniaGoldAdapter implements SourceAdapter
{
    public function fetch(array $source):AdapterResult
    {
        $r=(new HttpClient())->get((string)$source['source_url'],(int)$source['timeout_seconds'],['Referer: https://www.netdania.com/']);if(!$r['ok'])return new AdapterResult(false,[],[],[],'HTTP '.$r['code'].' '.$r['error'],$r['code'],$r['duration_ms']);return $this->parse($r['body'],$r['code'],$r['duration_ms']);
    }
    public function parse(string $body,int $httpCode=200,int $durationMs=0):AdapterResult
    {
        $text=Parsing::text($body);$price=null;$changePct=null;
        if(preg_match('/XAU\s*\/\s*USD\s+([0-9][0-9,.]*)\s+[0-3]?[0-9]-[0-2][0-9]:[0-5][0-9]:[0-5][0-9]\s+GMT/iu',$text,$m))$price=Parsing::num($m[1]);
        elseif(preg_match('/\bGold\s+([0-9][0-9,.]*)\s+[0-3]?[0-9]-[0-2][0-9]:[0-5][0-9]:[0-5][0-9]\s+GMT/iu',$text,$m))$price=Parsing::num($m[1]);
        if(preg_match('/Realtime\s+[-+]?[0-9][0-9,.]*\s+([-+]?[0-9][0-9,.]*)%/iu',$text,$m))$changePct=Parsing::num($m[1]);
        if(!$price||$price<=0)return new AdapterResult(false,[],[],[],'NetDania parse failed',$httpCode,$durationMs);$q=Parsing::globalQuote('gold',$price,null,['change_percent'=>$changePct]);$q['change_percent']=$changePct;return new AdapterResult(true,[$q],[],[],'ok',$httpCode,$durationMs);
    }
}
