<?php
declare(strict_types=1);
namespace HM5\Market\Adapters;

use HM5\Http\HttpClient;
use HM5\Market\{AdapterResult,Parsing,SourceAdapter};

/**
 * Official CBE USD/EGP source.
 *
 * CBE sometimes returns a WAF "Request Rejected / Support ID" document to server-side
 * clients even when the public page is available in browsers. To keep the official rate
 * official, fallbacks stay exclusively on cbe.org.eg and can use CBE's own search index,
 * which republishes the current official exchange-rate snippet.
 */
final class CbeFxAdapter implements SourceAdapter
{
    private const BROWSER_UA='Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/152.0.0.0 Safari/537.36';

    public function fetch(array $source):AdapterResult
    {
        $urls=$this->candidateUrls((string)($source['source_url']??''));
        $budget=max(6,min(15,(int)($source['timeout_seconds']??12)));$started=microtime(true);
        $last=null;$messages=[];
        foreach($urls as $url){
            $remaining=$budget-(microtime(true)-$started);if($remaining<2.0){$messages[]='CBE fallback budget exhausted';break;}
            $perAttempt=str_contains($url,'search-results')?min(5,(int)ceil($remaining)):min(3,(int)ceil($remaining));$perAttempt=max(2,$perAttempt);
            $r=(new HttpClient())->get($url,$perAttempt,[
                'User-Agent: '.self::BROWSER_UA,
                'Accept: text/html,application/xhtml+xml,application/xml;q=0.9,image/avif,image/webp,*/*;q=0.8',
                'Accept-Language: en-US,en;q=0.9,ar-EG;q=0.8,ar;q=0.7',
                'Referer: https://www.cbe.org.eg/en/',
                'Upgrade-Insecure-Requests: 1',
            ]);
            $last=$r;
            if(!$r['ok']){$messages[]='HTTP '.$r['code'].' @ '.$this->labelFor($url);continue;}

            if($this->looksRejected((string)$r['body'])){
                $messages[]='CBE WAF rejected '.$this->labelFor($url);
                continue;
            }

            $parsed=$this->parse((string)$r['body'],(int)$r['code'],(int)$r['duration_ms']);
            if($parsed->ok)return $this->decorateSuccess($parsed,$url);
            $messages[]=$parsed->message.' @ '.$this->labelFor($url);
        }
        $detail=$messages?(' · '.implode(' | ',array_slice(array_values(array_unique($messages)),-5))):'';
        return new AdapterResult(false,[],[],[],'CBE official USD/EGP unavailable'.$detail,(int)($last['code']??0),(int)($last['duration_ms']??0));
    }

    public function parse(string $body,int $httpCode=200,int $durationMs=0):AdapterResult
    {
        if($this->looksRejected($body))return new AdapterResult(false,[],[],[],'CBE WAF rejection page returned instead of exchange-rate table',$httpCode,$durationMs);

        $buy=null;$sell=null;$sourceDate=$this->extractDate($body);

        // Parse actual table rows first. This works for both Arabic and English official pages.
        if(preg_match_all('/<tr\b[^>]*>(.*?)<\/tr>/isu',$body,$rows)){
            foreach($rows[1] as $rowHtml){
                $rowText=Parsing::text((string)$rowHtml);
                if(!$this->isUsdLabel($rowText))continue;
                $nums=$this->numbers($rowText);
                if(count($nums)>=2){$a=$nums[0];$b=$nums[1];if($this->valid($a)&&$this->valid($b)){$buy=min($a,$b);$sell=max($a,$b);break;}}
            }
        }

        $text=Parsing::text($body);
        if(!$buy||!$sell){
            $labels='(?:US\s*Dollar|U\.?S\.?\s*Dollar|دولار\s*أمريك[يى]|الدولار\s*الأمريك[يى])';
            $number='([0-9]{2,3}(?:[.,][0-9]{2,6}))';
            $patterns=[
                // Official detail page, CBE search-result snippet, or flattened table.
                '/'.$labels.'[^0-9]{0,180}'.$number.'[^0-9]{0,120}'.$number.'/iu',
                // Concatenated table cells, e.g. US Dollar50.148150.2880.
                '/'.$labels.'[^0-9]{0,120}([0-9]{2,3}[.,][0-9]{4})\s*([0-9]{2,3}[.,][0-9]{4})/iu',
                // Cards with explicit Buy/Sell labels.
                '/'.$labels.'[^0-9]{0,120}(?:Buy|شراء)[^0-9]{0,50}'.$number.'[^0-9]{0,100}(?:Sell|بيع)[^0-9]{0,50}'.$number.'/iu',
                '/(?:العملة|Currency)[^\n]{0,100}'.$labels.'[^0-9]{0,120}(?:شراء|Buy)[^0-9]{0,40}'.$number.'[^0-9]{0,100}(?:بيع|Sell)[^0-9]{0,40}'.$number.'/iu',
            ];
            foreach($patterns as $p){
                if(!preg_match($p,$text,$m))continue;
                $a=Parsing::num($m[count($m)-2]??null);$b=Parsing::num($m[count($m)-1]??null);
                if(!$this->valid($a)||!$this->valid($b))continue;
                $buy=min($a,$b);$sell=max($a,$b);break;
            }
        }

        if(!$buy||!$sell)return new AdapterResult(false,[],[],[],'CBE page fetched but official USD/EGP row was not parsed',$httpCode,$durationMs);
        $mid=($buy+$sell)/2;
        return new AdapterResult(true,[],[[
            'base'=>'USD','quote'=>'EGP','buy'=>$buy,'sell'=>$sell,'mid'=>$mid,'source_timestamp'=>$sourceDate,
            'meta'=>['provider'=>'Central Bank of Egypt','official'=>true,'rate_type'=>'official_cbe']
        ]],[],'ok · official CBE USD/EGP',$httpCode,$durationMs);
    }

    /** @return list<string> */
    private function candidateUrls(string $configured):array
    {
        $configured=trim($configured);if(!$this->isCbeUrl($configured))$configured='';
        $arQuery=rawurlencode('أسعار صرف البنك المركزى');
        return array_values(array_unique(array_filter([
            $configured,
            // Alternate host + query variant for the same canonical official page.
            'https://cbe.org.eg/en/economic-research/statistics/cbe-exchange-rates',
            'https://www.cbe.org.eg/en/economic-research/statistics/cbe-exchange-rates?query=USD',
            // Official CBE search-index fallback; never leaves cbe.org.eg.
            'https://www.cbe.org.eg/en/search-results?query=CBE%20Exchange%20Rates',
            'https://cbe.org.eg/en/search-results?query=CBE%20Exchange%20Rates',
            'https://www.cbe.org.eg/ar/search-results?query='.$arQuery,
        ])));
    }

    private function isCbeUrl(string $url):bool
    {
        if($url==='')return false;$parts=parse_url($url);if(!is_array($parts))return false;
        $scheme=strtolower((string)($parts['scheme']??''));$host=strtolower((string)($parts['host']??''));
        return $scheme==='https'&&in_array($host,['cbe.org.eg','www.cbe.org.eg'],true);
    }

    private function decorateSuccess(AdapterResult $parsed,string $url):AdapterResult
    {
        $method=str_contains($url,'search-results')?'cbe_official_search_index':(str_contains($url,'cbe-exchange-rates')?'cbe_official_page':'cbe_homepage');
        $fx=[];
        foreach($parsed->fx as $row){
            $row['meta']=array_merge((array)($row['meta']??[]),['retrieval_method'=>$method,'retrieval_host'=>'cbe.org.eg']);
            $fx[]=$row;
        }
        return new AdapterResult(true,$parsed->quotes,$fx,$parsed->globalSeries,'ok · official CBE USD/EGP · '.$method,$parsed->httpCode,$parsed->durationMs,$parsed->nextDueSeconds,$parsed->dataFetched);
    }

    private function looksRejected(string $body):bool
    {
        $text=strtolower(Parsing::text($body));
        foreach(['requested url was rejected','please consult with your administrator','support id','access denied','request rejected','the request could not be satisfied'] as $needle)if(str_contains($text,$needle))return true;
        return false;
    }

    private function labelFor(string $url):string
    {
        if(str_contains($url,'search-results'))return 'official-search';
        if(str_contains($url,'cbe-exchange-rates'))return 'official-page';
        return 'homepage';
    }

    private function isUsdLabel(string $s):bool{return (bool)preg_match('/US\s*Dollar|U\.?S\.?\s*Dollar|دولار\s*أمريك[يى]|الدولار\s*الأمريك[يى]/iu',$s);}
    private function numbers(string $s):array{$out=[];if(preg_match_all('/[0-9]{2,3}(?:[.,][0-9]{2,6})/u',$s,$m))foreach($m[0] as $x){$v=Parsing::num($x);if($this->valid($v))$out[]=$v;}return $out;}

    private function extractDate(string $body):?string
    {
        $text=Parsing::text($body);
        if(preg_match('/(?:Rates\s+for\s+Date|الأسعار\s+لتاريخ)\s*:?\s*([0-9]{1,2}\/[0-9]{1,2}\/[0-9]{4})/iu',$text,$m)){$d=\DateTime::createFromFormat('d/m/Y',$m[1]);if($d)return $d->format('Y-m-d 00:00:00');}
        if(preg_match('/(?:last\s+updated|updated)\s*(?:on)?\s*([0-9]{1,2})\s+([A-Za-z]+)\s+([0-9]{4})/iu',$text,$m)){
            try{return (new \DateTimeImmutable($m[1].' '.$m[2].' '.$m[3]))->format('Y-m-d 00:00:00');}catch(\Throwable){}
        }
        return null;
    }

    private function valid(?float $v):bool{return $v!==null&&is_finite($v)&&$v>=10&&$v<=200;}
}
