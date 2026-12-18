<?php
declare(strict_types=1);
namespace HM5\Market\Adapters;
use HM5\Http\HttpClient;use HM5\Market\{AdapterResult,Parsing,SourceAdapter};
final class EDahabEgyptAdapter implements SourceAdapter
{
    public function fetch(array $source):AdapterResult
    {
        $r=(new HttpClient())->get((string)$source['source_url'],(int)$source['timeout_seconds']);
        if(!$r['ok'])return new AdapterResult(false,[],[],[],'HTTP '.$r['code'].' '.$r['error'],$r['code'],$r['duration_ms']);
        return $this->parse($r['body'],$r['code'],$r['duration_ms']);
    }
    public function parse(string $body,int $httpCode=200,int $durationMs=0):AdapterResult
    {
        $text=Parsing::text($body);$quotes=[];
        foreach(['24','22','21','18','14'] as $p){if(!preg_match('/الذهب\s+عيار\s*'.$p.'\s*:?\s*بيع\s*:?\s*([0-9][0-9,.]*)\s*(?:جنيه|ج\.?\s*م)?\s*شراء\s*:?\s*([0-9][0-9,.]*)/iu',$text,$m))continue;$sell=Parsing::num($m[1]);$buy=Parsing::num($m[2]);if($sell&&$sell>0)$quotes[]=Parsing::quote('EG','gold',$p,'EGP',$sell,$buy);}
        $fx=[];if(preg_match('/الدولار\s+الأمريكي\s*:?\s*([0-9][0-9,.]*)\s*(?:جنيه|ج\.?\s*م)/iu',$text,$m)){$mid=Parsing::num($m[1]);if($mid&&$mid>0)$fx[]=['base'=>'USD','quote'=>'EGP','buy'=>$mid,'sell'=>$mid,'mid'=>$mid,'source_timestamp'=>null,'meta'=>['market'=>'reference']];}
        return new AdapterResult(!empty($quotes),$quotes,$fx,[],empty($quotes)?'eDahab parsed no supported rows':'ok',$httpCode,$durationMs);
    }
}
