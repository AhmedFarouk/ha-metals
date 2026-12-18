<?php
declare(strict_types=1);
namespace HM5\Market\Adapters;

use HM5\Http\HttpClient;
use HM5\Market\{AdapterResult,CountryCatalog,Parsing,SourceAdapter};

/** Admin-configurable JSON path / regex adapter. */
final class GenericAdapter implements SourceAdapter
{
    public function fetch(array $source):AdapterResult
    {
        $url=trim((string)($source['source_url']??''));
        if($url===''||!filter_var($url,FILTER_VALIDATE_URL))return new AdapterResult(false,[],[],[],'Generic source URL invalid');
        $r=(new HttpClient())->get($url,(int)($source['timeout_seconds']??8),['Accept: application/json,text/html,text/plain;q=0.9,*/*;q=0.8']);
        if(!$r['ok'])return new AdapterResult(false,[],[],[],'HTTP '.$r['code'].' '.$r['error'],$r['code'],$r['duration_ms']);
        $cfg=json_decode((string)($source['config_json']??''),true);if(!is_array($cfg))$cfg=[];
        $json=json_decode($r['body'],true);$hasJson=is_array($json);$body=(string)$r['body'];
        $value=function(string $field,array $fallback=[])use($cfg,$json,$hasJson,$body):?float{$path=trim((string)($cfg[$field.'_path']??''));if($hasJson){foreach($path!==''?[$path]:$fallback as $p){$n=Parsing::num($this->dot($json,$p));if($n!==null)return $n;}}$rx=trim((string)($cfg[$field.'_regex']??''));if($rx!=='')return Parsing::num($this->match($rx,$body));return null;};
        $scope=(string)($source['market_scope']??'local');$country=strtoupper((string)($source['country_code']??''));$asset=(string)($source['asset']??'gold');
        if($scope==='fx'){
            $mid=$value('price',['mid','rate','price','data.mid','data.rate','data.price']);$buy=$value('bid',['bid','buy','data.bid','data.buy']);$sell=$value('ask',['ask','sell','data.ask','data.sell']);if($mid===null){if($buy&&$sell)$mid=($buy+$sell)/2;else$mid=$sell??$buy;}if(!$mid||$mid<=0)return new AdapterResult(false,[],[],[],'Generic FX parser could not extract rate',$r['code'],$r['duration_ms']);$quote=strtoupper((string)($cfg['quote_currency']??(CountryCatalog::valid($country)?CountryCatalog::currency($country):'EGP')));$base=strtoupper((string)($cfg['base_currency']??'USD'));return new AdapterResult(true,[],[['base'=>$base,'quote'=>$quote,'buy'=>$buy,'sell'=>$sell,'mid'=>$mid,'source_timestamp'=>null,'meta'=>['provider'=>'generic']]],[],'ok',$r['code'],$r['duration_ms']);
        }
        $price=$value('price',['price','rate','last','close','data.price','data.rate','data.last','data.close']);$bid=$value('bid',['bid','buy','data.bid','data.buy']);$ask=$value('ask',['ask','sell','data.ask','data.sell']);if(!$price||$price<=0)return new AdapterResult(false,[],[],[],'Generic parser could not extract price',$r['code'],$r['duration_ms']);
        if($scope==='global'){$q=Parsing::globalQuote($asset,$price,null,['provider'=>'generic']);$q['buy']=$bid;$q['sell']=$ask??$price;$q['mid']=$price;return new AdapterResult(true,[$q],[],[],'ok',$r['code'],$r['duration_ms']);}
        if(!CountryCatalog::valid($country))return new AdapterResult(false,[],[],[],'Generic local source requires country',$r['code'],$r['duration_ms']);$currency=strtoupper((string)($cfg['currency']??CountryCatalog::currency($country)));$purity=preg_replace('/[^0-9]/','',(string)($cfg['purity']??CountryCatalog::defaultPurity($country,$asset)))?:CountryCatalog::defaultPurity($country,$asset);$sell=$ask??$price;return new AdapterResult(true,[Parsing::quote($country,$asset,$purity,$currency,$sell,$bid,null,null,null,['provider'=>'generic','source_url'=>$url])],[],[],'ok',$r['code'],$r['duration_ms']);
    }
    private function dot(array $data,string $path):mixed{$cur=$data;foreach(explode('.',trim($path)) as $part){if($part==='')return null;if(is_array($cur)&&array_key_exists($part,$cur)){$cur=$cur[$part];continue;}if(is_array($cur)&&ctype_digit($part)&&array_key_exists((int)$part,$cur)){$cur=$cur[(int)$part];continue;}return null;}return $cur;}
    private function match(string $rx,string $body):?string{$p=$rx;$d=$p[0]??'';if($d===''||ctype_alnum($d)||$d==='\\')$p='~'.$p.'~iu';$ok=@preg_match($p,$body,$m);return $ok===1?(string)($m[1]??$m[0]??''):null;}
}
