<?php
declare(strict_types=1);
namespace HM5\Market\Adapters;

use HM5\Http\HttpClient;
use HM5\Market\{AdapterResult,Parsing,SourceAdapter};

/**
 * gold-price-live.com Egypt parser.
 *
 * The provider has used more than one public layout over time: a buy/sell table,
 * a compact homepage and a detail page with one EGP value per purity.  Parsing is
 * deliberately semantic and tolerant to the wording changes, while all values are
 * range checked before entering the market projector.
 */
final class GoldPriceLiveEgyptAdapter implements SourceAdapter
{
    public function fetch(array $source):AdapterResult
    {
        $urls=array_values(array_unique(array_filter([
            trim((string)($source['source_url']??'')),
            'https://gold-price-live.com/gold',
            'https://gold-price-live.com/',
        ])));
        $last=null;
        foreach($urls as $url){
            $r=(new HttpClient())->get($url,(int)($source['timeout_seconds']??10),['Accept-Language: ar-EG,ar;q=0.95,en;q=0.7']);
            $last=$r;
            if(!$r['ok'])continue;
            $parsed=$this->parse($r['body'],$r['code'],$r['duration_ms']);
            if($parsed->ok)return $parsed;
        }
        return new AdapterResult(false,[],[],[],'Gold Price Live unavailable'.($last?' · HTTP '.$last['code'].' '.$last['error']:''),(int)($last['code']??0),(int)($last['duration_ms']??0));
    }

    public function parse(string $body,int $httpCode=200,int $durationMs=0):AdapterResult
    {
        $text=Parsing::text($body);$byPurity=[];

        // Preferred two-value rows. The public site can label the columns from the
        // shopper/dealer perspective, so normalize the larger retail value as sell
        // and the lower value as buy, matching the rest of HM5's local-source model.
        foreach(['24','22','21','18','14','12'] as $p){
            $patterns=[
                '/ذهب\s+عيار\s*'.$p.'(?:\s*قيراط)?\s+([0-9][0-9,.]*)\s+([0-9][0-9,.]*)/iu',
                '/ذهب\s*'.$p.'\s*(?:عيار|قيراط)?[^0-9]{0,30}([0-9][0-9,.]*)\s+([0-9][0-9,.]*)/iu',
                '/'.$p.'\s*(?:K|قيراط)[^0-9]{0,40}([0-9][0-9,.]*)\s+([0-9][0-9,.]*)/iu',
            ];
            foreach($patterns as $pat){
                if(!preg_match($pat,$text,$m))continue;
                $a=Parsing::num($m[1]);$b=Parsing::num($m[2]);
                if(!$this->validGold($a)||!$this->validGold($b))continue;
                $byPurity[$p]=Parsing::quote('EG','gold',$p,'EGP',max($a,$b),min($a,$b),null,null,null,['provider'=>'Gold Price Live','price_role'=>'normalized retail/buy pair']);
                break;
            }
        }

        // Fallback detail-page wording: "سعر الذهب عيار 21 قيراط ... 6,300 جنيه".
        // Used only when a two-sided row for the purity was not found.
        foreach(['24','22','21','18','14','12'] as $p){
            if(isset($byPurity[$p]))continue;
            $patterns=[
                '/سعر\s+الذهب\s+عيار\s*'.$p.'\s*قيراط(?:\s*\([^)]*\))?[^0-9]{0,80}([0-9][0-9,.]*)\s*(?:جنيه|ج\.م|EGP)/iu',
                '/عيار\s*'.$p.'[^0-9]{0,50}([0-9][0-9,.]*)\s*(?:جنيه\/جرام|جنيه\s*مصري|جنيه)/iu',
            ];
            foreach($patterns as $pat){
                if(!preg_match($pat,$text,$m))continue;
                $v=Parsing::num($m[1]);if(!$this->validGold($v))continue;
                $byPurity[$p]=Parsing::quote('EG','gold',$p,'EGP',$v,null,null,null,null,['provider'=>'Gold Price Live','price_role'=>'single published retail price']);break;
            }
        }

        $quotes=array_values($byPurity);
        // The provider also exposes the current silver gram price on its homepage.
        if(preg_match('/سعر\s+الفضة[^0-9]{0,40}([0-9][0-9,.]*)\s*(?:جنيه|EGP)?/iu',$text,$m)){
            $v=Parsing::num($m[1]);if($v!==null&&$v>=1&&$v<=5000)$quotes[]=Parsing::quote('EG','silver','999','EGP',$v,null,null,null,null,['provider'=>'Gold Price Live','price_role'=>'published silver gram']);
        }

        $fx=[];
        foreach([
            '/الدولار\s+في\s+البنوك[^0-9]{0,40}([0-9][0-9,.]*)/iu',
            '/دولار\s+البنوك[^0-9]{0,40}([0-9][0-9,.]*)/iu',
        ] as $pat){
            if(!preg_match($pat,$text,$m))continue;$mid=Parsing::num($m[1]);
            if($mid!==null&&$mid>=10&&$mid<=200){$fx[]=['base'=>'USD','quote'=>'EGP','buy'=>$mid,'sell'=>$mid,'mid'=>$mid,'source_timestamp'=>null,'meta'=>['provider'=>'Gold Price Live','market'=>'bank_reference']];break;}
        }
        return new AdapterResult(!empty($quotes),$quotes,$fx,[],empty($quotes)?'Gold Price Live parsed no supported rows':'ok',$httpCode,$durationMs);
    }

    private function validGold(?float $v):bool{return $v!==null&&$v>=100&&$v<=100000;}
}
