<?php
declare(strict_types=1);
namespace HM5\Market\Adapters;
use HM5\Http\HttpClient;use HM5\Market\{AdapterResult,Parsing,SourceAdapter};
final class MasarifUaeAdapter implements SourceAdapter
{
 public function fetch(array $source):AdapterResult{$r=(new HttpClient())->get((string)$source['source_url'],(int)$source['timeout_seconds'],['Accept-Language: en-AE,en;q=0.9']);if(!$r['ok'])return new AdapterResult(false,[],[],[],'HTTP '.$r['code'].' '.$r['error'],$r['code'],$r['duration_ms']);$text=Parsing::text($r['body']);$quotes=[];foreach(['24','22','21','18'] as $p){$patterns=['/'.$p.'K[^0-9]{0,90}AED\\s*([0-9][0-9,.]*)\\s*(?:per\\s*gram|\\/g)/iu','/'.$p.'K[^0-9]{0,45}([0-9][0-9,.]*)\\s*AED\\/g/iu'];foreach($patterns as $pat){if(!preg_match($pat,$text,$m))continue;$v=Parsing::num($m[1]);if($v&&$v>0){$quotes[]=Parsing::quote('AE','gold',$p,'AED',$v,null,null,null,null,['provider'=>'Masarif UAE','upstream'=>'Dubai Gold & Jewellery Group']);break;}}}return new AdapterResult(!empty($quotes),$quotes,[],[],empty($quotes)?'Masarif parsed no rows':'ok',$r['code'],$r['duration_ms']);}
}
