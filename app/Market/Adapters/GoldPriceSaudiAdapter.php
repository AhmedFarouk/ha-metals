<?php
declare(strict_types=1);
namespace HM5\Market\Adapters;
use HM5\Http\HttpClient;use HM5\Market\{AdapterResult,Parsing,SourceAdapter};
final class GoldPriceSaudiAdapter implements SourceAdapter
{
 public function fetch(array $source):AdapterResult{$asset=(string)($source['asset']??'gold')==='silver'?'silver':'gold';$r=(new HttpClient())->get((string)$source['source_url'],(int)$source['timeout_seconds'],['Accept-Language: en,en-US;q=0.9']);if(!$r['ok'])return new AdapterResult(false,[],[],[],'HTTP '.$r['code'].' '.$r['error'],$r['code'],$r['duration_ms']);$text=Parsing::text($r['body']);$quotes=[];if($asset==='gold'){foreach(['24','22','21','18'] as $p){$patterns=['/Gram\\s*'.$p.'K\\s+([0-9][0-9,.]*)/iu','/Saudi\\s+Riyals\\/gm\\s*'.$p.'k\\s+([0-9][0-9,.]*)/iu','/'.$p.'K[^0-9]{0,45}([0-9][0-9,.]*)\\s+(?:Saudi\\s+Arabian\\s+Riyal|SAR)/iu'];foreach($patterns as $pat){if(!preg_match($pat,$text,$m))continue;$v=Parsing::num($m[1]);if($v&&$v>0){$quotes[]=Parsing::quote('SA','gold',$p,'SAR',$v,null,null,null,null,['provider'=>'GoldPriceSaudi']);break;}}}}else{if(preg_match('/Gram\\s+Silver\\/SAR\\s+([0-9][0-9,.]*)/iu',$text,$m)){$v=Parsing::num($m[1]);if($v&&$v>0)$quotes[]=Parsing::quote('SA','silver','999','SAR',$v,null,null,null,null,['provider'=>'GoldPriceSaudi']);}}return new AdapterResult(!empty($quotes),$quotes,[],[],empty($quotes)?'GoldPriceSaudi parsed no rows':'ok',$r['code'],$r['duration_ms']);}
}
