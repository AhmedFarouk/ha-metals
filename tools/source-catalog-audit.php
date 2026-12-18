<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';

use HM5\Market\AdapterFactory;

$root=dirname(__DIR__);
$schema=(string)file_get_contents($root.'/database/schema.sql');
$collector=(string)file_get_contents($root.'/app/Market/CollectorService.php');
$tests=[];
$a=function(bool $ok,string $name,string $detail='')use(&$tests):void{$tests[]=[$ok,$name,$detail];};

// Parse every seeded source tuple. This is intentionally static so QA can run without MySQL.
preg_match_all("/^\s*\('([^']+)'\s*,\s*'[^']*'\s*,\s*'[^']*'\s*,\s*'([^']+)'\s*,/m",$schema,$m,PREG_SET_ORDER);
$sources=[];
foreach($m as $row)$sources[$row[1]]=$row[2];
$a(count($sources)>=30,'source catalog breadth >= 30',(string)count($sources));

$options=AdapterFactory::options();
foreach($sources as $code=>$adapter){
    $a(isset($options[$adapter]),"adapter option $adapter","source=$code");
    try{$obj=AdapterFactory::make($adapter);$a($obj instanceof \HM5\Market\SourceAdapter,"adapter construct $adapter","source=$code");}
    catch(Throwable $e){$a(false,"adapter construct $adapter",$e->getMessage()." source=$code");}
}

// Every explicit source code used by first-price bootstrap must exist in schema.
preg_match_all("/'([a-z0-9_]+)'/",$collector,$codes);
$bootstrapRefs=[];
foreach($codes[1] as $code){
    if(preg_match('/^(?:isagha|zahabprice|liveprice|edahab|masarif|igold|goldpricesaudi|kitco|gold_api_com|xaus_global|open_er)_/',$code))$bootstrapRefs[$code]=true;
}
foreach(array_keys($bootstrapRefs) as $code)$a(isset($sources[$code]),"bootstrap source exists $code");

// Critical fallback chain must remain enabled in source seed definitions.
foreach(['gold_api_com_gold','gold_api_com_silver','open_er_usd_egp','open_er_usd_aed','open_er_usd_sar'] as $code)$a(isset($sources[$code]),"critical fallback seeded $code");

$fail=0;
foreach($tests as [$ok,$name,$detail]){echo ($ok?'PASS':'FAIL')."  $name".($detail!==''?" :: $detail":'').PHP_EOL;if(!$ok)$fail++;}
echo "\n".(count($tests)-$fail).'/'.count($tests)." passed\n";
exit($fail?1:0);
