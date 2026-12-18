<?php
declare(strict_types=1);
namespace HM5\Market\Adapters;
use HM5\Http\HttpClient;use HM5\Market\{AdapterResult,Parsing,SourceAdapter};
final class BankLiveEgyptAdapter implements SourceAdapter
{
    public function fetch(array $source):AdapterResult
    {
        $r=(new HttpClient())->get((string)$source['source_url'],(int)$source['timeout_seconds']);if(!$r['ok'])return new AdapterResult(false,[],[],[],'HTTP '.$r['code'].' '.$r['error'],$r['code'],$r['duration_ms']);return $this->parse($r['body'],$r['code'],$r['duration_ms']);
    }
    public function parse(string $body,int $httpCode=200,int $durationMs=0):AdapterResult
    {
        $text=Parsing::text($body);$quotes=[];
        foreach(['24','22','21','18','14','12','9'] as $p){if(!preg_match('/ذهب\s+عيار\s*'.$p.'\s+([0-9][0-9,.]*)\s*(?:[-+−]?[0-9][0-9,.]*%)?\s+([0-9][0-9,.]*)/iu',$text,$m))continue;$a=Parsing::num($m[1]);$b=Parsing::num($m[2]);if(!$a||!$b)continue;$quotes[]=Parsing::quote('EG','gold',$p,'EGP',max($a,$b),min($a,$b));}
        $fx=[];if(preg_match('/USD\s*\/\s*EGP\s+الدولار\s+الأمريكي\s+([0-9][0-9,.]*)\s*(?:[-+−]?[0-9][0-9,.]*%)?\s+([0-9][0-9,.]*)/iu',$text,$m)){$a=Parsing::num($m[1]);$b=Parsing::num($m[2]);if($a&&$b)$fx[]=['base'=>'USD','quote'=>'EGP','buy'=>min($a,$b),'sell'=>max($a,$b),'mid'=>($a+$b)/2,'source_timestamp'=>null,'meta'=>['market'=>'banklive']];}
        return new AdapterResult(!empty($quotes),$quotes,$fx,[],empty($quotes)?'BankLive parsed no supported rows':'ok',$httpCode,$durationMs);
    }
}
