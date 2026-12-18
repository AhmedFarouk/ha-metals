<?php
declare(strict_types=1);
namespace HM5\Http;

use HM5\Core\Config;

final class HttpClient
{
    public function get(string $url,int $timeout=8,array $headers=[]):array
    {
        $maxTimeout=max(3,min(30,Config::int('REQUEST_TIMEOUT_SECONDS',Config::int('COLLECTOR_SOURCE_TIMEOUT_SECONDS',12))));$timeout=max(3,min($maxTimeout,$timeout));$connect=max(2,min(max(2,$timeout-1),Config::int('COLLECTOR_CONNECT_TIMEOUT_SECONDS',4)));
        $default=['Accept: text/html,application/xhtml+xml,application/json;q=0.9,*/*;q=0.8','Accept-Language: ar-EG,ar;q=0.9,en-US;q=0.8,en;q=0.7','Cache-Control: no-cache','Pragma: no-cache','User-Agent: Mozilla/5.0 (compatible; HAMetals/'.Config::version().'; +https://example.com/metals)'];$all=array_merge($default,$headers);
        [$userAgent,$all]=$this->extractUserAgent($all);
        if(function_exists('curl_init'))return $this->curl($url,$timeout,$connect,$all,$userAgent);
        if((bool)ini_get('allow_url_fopen'))return $this->stream($url,$timeout,array_merge($all,['User-Agent: '.$userAgent]));
        throw new \RuntimeException('No outbound HTTP transport: enable PHP cURL or allow_url_fopen');
    }
    private function curl(string $url,int $timeout,int $connect,array $headers,string $userAgent):array
    {
        $ch=curl_init($url);$start=microtime(true);curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>true,CURLOPT_MAXREDIRS=>3,CURLOPT_CONNECTTIMEOUT=>$connect,CURLOPT_TIMEOUT=>$timeout,CURLOPT_ENCODING=>'',CURLOPT_USERAGENT=>$userAgent,CURLOPT_HTTPHEADER=>$headers,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2]);$body=curl_exec($ch);$error=curl_error($ch);$code=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);$type=(string)curl_getinfo($ch,CURLINFO_CONTENT_TYPE);curl_close($ch);return ['ok'=>$body!==false&&$code>=200&&$code<400,'code'=>$code,'body'=>$body===false?'':(string)$body,'error'=>$error,'content_type'=>$type,'duration_ms'=>(int)round((microtime(true)-$start)*1000),'transport'=>'curl'];
    }

    /** Allow adapters to override the default UA without sending duplicate User-Agent headers. */
    private function extractUserAgent(array $headers):array
    {
        $ua='Mozilla/5.0 (compatible; HAMetals/'.Config::version().'; +https://example.com/metals)';$clean=[];
        foreach($headers as $h){
            if(stripos((string)$h,'User-Agent:')===0){$candidate=trim(substr((string)$h,11));if($candidate!=='')$ua=$candidate;continue;}
            $clean[]=$h;
        }
        return [$ua,$clean];
    }

    private function stream(string $url,int $timeout,array $headers):array
    {
        $start=microtime(true);$ctx=stream_context_create(['http'=>['method'=>'GET','timeout'=>$timeout,'ignore_errors'=>true,'follow_location'=>1,'max_redirects'=>3,'header'=>implode("\r\n",$headers)],'ssl'=>['verify_peer'=>true,'verify_peer_name'=>true]]);$body=@file_get_contents($url,false,$ctx);$responseHeaders=$http_response_header??[];$code=0;$type='';foreach($responseHeaders as $h){if(preg_match('#^HTTP/\S+\s+(\d{3})#i',$h,$m))$code=(int)$m[1];if(stripos($h,'Content-Type:')===0)$type=trim(substr($h,13));}$error=$body===false?'stream request failed':'';return ['ok'=>$body!==false&&$code>=200&&$code<400,'code'=>$code,'body'=>$body===false?'':(string)$body,'error'=>$error,'content_type'=>$type,'duration_ms'=>(int)round((microtime(true)-$start)*1000),'transport'=>'stream'];
    }
}
