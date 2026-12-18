<?php
declare(strict_types=1);
$root=dirname(__DIR__);$tests=[];$a=function(bool $ok,string $name,string $detail='')use(&$tests){$tests[]=[$ok,$name,$detail];};
$app=(string)file_get_contents($root.'/app/Core/App.php');$schema=(string)file_get_contents($root.'/database/schema.sql');$runtime=(string)file_get_contents($root.'/public/assets/js/runtime-clean-553.js');$portal=(string)file_get_contents($root.'/public/assets/js/portal.js');
foreach(['overview.php','country.php','comparison.php','market.php','admin_dashboard.php','admin_sources.php','admin_analytics.php','admin_seo.php','admin_settings.php','admin_system.php','admin_account.php'] as $f)$a(is_file($root.'/app/Views/'.$f),'view '.$f);
foreach(['/api/v5/overview','/api/v5/country','/api/v5/comparison','/markets/comparison','/admin/analytics','/admin/seo','/admin/settings','/admin/system','/admin/account'] as $r)$a(str_contains($app,$r),'route '.$r);
foreach(['liveprice_ae_gold','liveprice_sa_gold','liveprice_us_gold','liveprice_ae_silver','liveprice_sa_silver','liveprice_us_silver','yahoo_usd_aed','yahoo_usd_sar'] as $code)$a(str_contains($schema,"('$code'"),'seed source '.$code);
$a(str_contains($runtime,'/refresh.php'),'detail uses shared-host refresh.php');$a(str_contains($portal,'/refresh.php'),'portal uses shared-host refresh.php');$a(!str_contains($runtime,'X-HM5-Collector'),'detail does not depend on custom collector header');$a(!str_contains($portal,'X-HM5-Collector'),'portal does not depend on custom collector header');$refresh=(string)file_get_contents($root.'/refresh.php');$comparison=(string)file_get_contents($root.'/public/assets/js/comparison.js');$collector=(string)file_get_contents($root.'/app/Market/CollectorService.php');
$a(str_contains($refresh,'checkPublicRefreshToken'),'refresh endpoint rotating token protected');
$a(str_contains($refresh,"REQUEST_METHOD")&&str_contains($refresh,"!=='POST'"),'refresh endpoint POST only');
foreach(['runtime'=>$runtime,'portal'=>$portal,'comparison'=>$comparison] as $n=>$js){$a(str_contains($js,"method:'POST'")&&str_contains($js,'refresh_token'),"$n sends POST refresh token");}
$a(str_contains($collector,'PUBLIC_BOOTSTRAP_LOCAL_ATTEMPTS')&&str_contains($collector,'gold_api_com_gold')&&str_contains($collector,'open_er_usd_egp'),'deterministic first-price fallback chain');
$a(str_contains($app,'/admin/system/bootstrap'),'admin manual bootstrap route');
$a(str_contains($schema,'is_deleted'),'source soft-delete persists across schema reseed');
$fail=0;foreach($tests as [$ok,$name,$detail]){echo ($ok?'PASS':'FAIL')."  $name".($detail?" :: $detail":'').PHP_EOL;if(!$ok)$fail++;}echo "\n".(count($tests)-$fail).'/'.count($tests)." passed\n";exit($fail?1:0);
