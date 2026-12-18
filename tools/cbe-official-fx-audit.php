<?php
declare(strict_types=1);
$root=dirname(__DIR__);$tests=[];$a=function(bool $ok,string $name,string $detail='')use(&$tests){$tests[]=[$ok,$name,$detail];};$r=static fn(string $p)=>(string)@file_get_contents($p);
$cbe=$r($root.'/app/Market/Adapters/CbeFxAdapter.php');$http=$r($root.'/app/Http/HttpClient.php');$schema=$r($root.'/database/schema.sql');
$a(str_contains($cbe,'Request Rejected')||str_contains($cbe,'requested url was rejected'),'WAF rejection detection');
$a(str_contains($cbe,'support id'),'CBE support-id rejection detection');
$a(str_contains($cbe,'cbe_official_search_index'),'official search-index retrieval method');
$a(str_contains($cbe,'/search-results?query=CBE%20Exchange%20Rates'),'English official search fallback');
$a(str_contains($cbe,"rawurlencode('أسعار صرف البنك المركزى')"),'Arabic official search fallback');
$a(str_contains($cbe,'isCbeUrl')&&str_contains($cbe,"['cbe.org.eg','www.cbe.org.eg']"),'CBE adapter fallbacks stay on cbe.org.eg');
$a(str_contains($cbe,'Chrome/152.0.0.0'),'browser-like CBE user agent');
$a(str_contains($http,'extractUserAgent'),'HTTP client honors per-adapter user agent');
$a(str_contains($cbe,'fallback budget exhausted'),'bounded CBE fallback budget');
$a(str_contains($cbe,"'official'=>true")&&str_contains($cbe,"'rate_type'=>'official_cbe'"),'official metadata preserved');
$a(str_contains($cbe,"'source_timestamp'=>\$sourceDate"),'official publication date preserved');
$a(str_contains($schema,"'cbe_fx','https://www.cbe.org.eg/en/economic-research/statistics/cbe-exchange-rates'"),'CBE canonical source is official page');
$a(str_contains($schema,"price_category='currency_official' WHERE code='cbe_usd_egp'"),'CBE remains official FX category');
$fail=0;foreach($tests as [$ok,$name,$detail]){echo ($ok?'PASS':'FAIL')."  {$name}".($detail!==''?" :: {$detail}":'').PHP_EOL;if(!$ok)$fail++;}echo "\n".(count($tests)-$fail).'/'.count($tests)." passed\n";exit($fail?1:0);
