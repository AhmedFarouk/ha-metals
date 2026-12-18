<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
use HM5\Core\Config;

$root=dirname(__DIR__);$tests=[];$a=function(bool $ok,string $name,string $detail='')use(&$tests):void{$tests[]=[$ok,$name,$detail];};
$collector=(string)file_get_contents($root.'/app/Market/CollectorService.php');
$refresh=(string)file_get_contents($root.'/refresh.php');
$runtime=(string)file_get_contents($root.'/public/assets/js/runtime-clean-553.js');
$portal=(string)file_get_contents($root.'/public/assets/js/portal.js');
$comparison=(string)file_get_contents($root.'/public/assets/js/comparison.js');
$http=(string)file_get_contents($root.'/app/Http/HttpClient.php');
$goldApi=(string)file_get_contents($root.'/app/Market/Adapters/GoldApiComAdapter.php');
$openEr=(string)file_get_contents($root.'/app/Market/Adapters/OpenErFxAdapter.php');

$a(Config::bool('PUBLIC_REFRESH_TOKEN_REQUIRED',false),'public refresh token required');
$a(Config::int('PUBLIC_BOOTSTRAP_LOCAL_ATTEMPTS',99)===1,'one local bootstrap attempt before fallback');
$a(Config::int('PUBLIC_BOOTSTRAP_SOURCE_TIMEOUT_SECONDS',99)===3,'bootstrap source timeout 3s');
$a(Config::int('PUBLIC_BOOTSTRAP_OVERVIEW_COOLDOWN_SECONDS',0)>=20,'overview bootstrap cooldown enabled');
$a(Config::int('PUBLIC_SNAPSHOT_POLL_SECONDS',99)<=5,'DB snapshot polling <=5s');
$a(str_contains($refresh,'REQUEST_METHOD')&&str_contains($refresh,"!=='POST'"),'refresh.php POST only');
$a(str_contains($refresh,'checkPublicRefreshToken'),'refresh.php validates rotating public token');
foreach(['runtime'=>$runtime,'portal'=>$portal,'comparison'=>$comparison] as $name=>$js){
    $a(str_contains($js,"method:'POST'"),"$name refresh uses POST");
    $a(str_contains($js,'refresh_token'),"$name sends refresh token");
    $a(str_contains($js,'URLSearchParams'),"$name uses standard form body");
    $a(!str_contains($js,'refresh.php?'),"$name has no GET refresh URL");
    $a(!str_contains($js,'X-HM5-Collector'),"$name has no custom collector header");
}
$a(str_contains($collector,"PUBLIC_BOOTSTRAP_LOCAL_ATTEMPTS",),'bootstrap local-attempt budget configurable');
$a(str_contains($collector,"gold_api_com_silver")&&str_contains($collector,"gold_api_com_gold"),'bootstrap keyless global fallback present');
$a(str_contains($collector,"open_er_usd_egp")&&str_contains($collector,"open_er_usd_aed")&&str_contains($collector,"open_er_usd_sar"),'bootstrap country FX fallbacks present');
$a(str_contains($collector,'acquireBootstrapCooldown'),'atomic bootstrap cooldown present');
$a(str_contains($collector,"origin='bootstrap")||str_contains($collector,"'bootstrap_"),'bootstrap origins are explicit');
$a(str_contains($collector,'collector_capacity')&&str_contains($collector,'source_busy'),'forced/bootstrap calls respect lease + global capacity');
$a(str_contains($goldApi,'public function parse('),'Gold-API.com parser independently testable');
$a(str_contains($openEr,'public function parse('),'OpenER parser independently testable');
$a(str_contains($openEr,"['EGP','AED','SAR']"),'OpenER one-request supported currency bundle');
$a(str_contains($http,'HAMetals/')&&str_contains($http,'Config::version()'),'HTTP user-agent follows build version');

$fail=0;foreach($tests as [$ok,$name,$detail]){echo ($ok?'PASS':'FAIL')."  $name".($detail!==''?" :: $detail":'').PHP_EOL;if(!$ok)$fail++;}
echo "\n".(count($tests)-$fail).'/'.count($tests)." passed\n";exit($fail?1:0);
