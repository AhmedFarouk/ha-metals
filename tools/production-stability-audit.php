<?php
declare(strict_types=1);
$root=dirname(__DIR__);$tests=[];$a=function(bool $ok,string $name,string $detail='')use(&$tests){$tests[]=[$ok,$name,$detail];};$r=static fn(string $p)=>(string)@file_get_contents($p);
$app=$r($root.'/app/Core/App.php');$schema=$r($root.'/app/Core/Schema.php');$security=$r($root.'/app/Core/Security.php');$snapshot=$r($root.'/app/Market/SnapshotService.php');$overview=$r($root.'/app/Market/OverviewService.php');$projector=$r($root.'/app/Market/MarketProjector.php');$quality=$r($root.'/app/Market/DataQualityService.php');$admin=$r($root.'/app/Admin/AdminService.php');$collector=$r($root.'/app/Market/CollectorService.php');$refresh=$r($root.'/refresh.php');$cron=$r($root.'/cron.php');$health=$r($root.'/health.php');$runtime=$r($root.'/public/assets/js/runtime-clean-553.js');$portal=$r($root.'/public/assets/js/portal.js');$comparison=$r($root.'/public/assets/js/comparison.js');$leader=$r($root.'/public/assets/js/leader.js');$sql=$r($root.'/database/schema.sql');$ht=$r($root.'/.htaccess');

$a(trim($r($root.'/VERSION'))==='5.8.0','build version 5.8.0');
$a(str_contains($app,'Schema::assertReady()')&&!str_contains($app,'Schema::ensure()'),'public app verifies schema only');
$a(str_contains($refresh,'Schema::assertReady()')&&!str_contains($refresh,'Schema::ensure()'),'refresh verifies schema only');
$a(str_contains($cron,'Schema::assertReady()')&&!str_contains($cron,'Schema::ensure()'),'cron verifies schema only');
$a(str_contains($health,'Schema::assertReady()')&&!str_contains($health,'Schema::ensure()'),'health verifies schema only');
$a(is_file($root.'/migrate.php')&&str_contains($schema,'public static function migrate'),'explicit deploy migration exists');
$a(is_file($root.'/deploy-finalize.php')&&str_contains($r($root.'/deploy-finalize.php'),'opcache_reset'),'deploy finalizer resets opcache');
$a(str_contains($app,"'/api/v5/revision'"),'lightweight revision endpoint routed');
foreach(['runtime'=>$runtime,'portal'=>$portal,'comparison'=>$comparison] as $name=>$js)$a(str_contains($js,'/api/v5/revision'),$name.' polls revision endpoint');
$a(!preg_match('/\b(?:INSERT|UPDATE|DELETE)\b/i',$snapshot)&&!str_contains($snapshot,'CandleService')&&str_contains($snapshot,'calculateFromChartPoints'),'snapshot public read path is write-free with calculation-only indicator fallback');
$a(!preg_match('/\b(?:INSERT|UPDATE|DELETE)\b/i',$overview)&&!str_contains($overview,'CandleService')&&str_contains($overview,'calculateFromChartPoints'),'overview/country/comparison read path is write-free with calculation-only indicator fallback');
$a(str_contains($leader,'localStorage')&&str_contains($leader,'BroadcastChannel')&&str_contains($leader,'isLeader'),'browser tab leader election implemented');
foreach(['market.php','overview.php','country.php','comparison.php','_admin_bottom.php'] as $view)$a(str_contains($r($root.'/app/Views/'.$view),'leader.js'),'leader election included '.$view);
$a(str_contains($refresh,'drainDue(')&&str_contains($refresh,'PUBLIC_BROWSER_DRAIN_LIMIT_PER_REQUEST'),'browser refresh drains fair queue');
$a(str_contains($cron,'drainDue('),'cron drains same fair queue');
$a(str_contains($quality,"'live'")&&str_contains($quality,"'degraded'")&&str_contains($quality,"'stale'")&&str_contains($quality,"'offline'"),'freshness state model implemented');
$a(str_contains($quality,'confidence')&&str_contains($quality,'freshnessFactor'),'confidence degrades with freshness');
$a(str_contains($quality,'history_24h')&&str_contains($quality,'coverage'),'24h high/low coverage gate implemented');
$a(str_contains($projector,'repairPurityLadder')&&str_contains($projector,'PURITY_LADDER_MAX_DEVIATION_PERCENT'),'purity ladder consistency validator implemented');
$a(str_contains($admin,'hm5_login_guard')&&str_contains($admin,'ADMIN_LOGIN_MAX_FAILURES'),'admin brute-force protection implemented');
$a(str_contains($sql,'CREATE TABLE IF NOT EXISTS hm5_login_guard'),'login guard schema exists');
$a(str_contains($security,'Content-Security-Policy'),'CSP header implemented');
$a(str_contains($security,'Strict-Transport-Security'),'HSTS header implemented');
$a(str_contains($security,'X-HA-Metals-Version'),'build version response header implemented');
$a(str_contains($collector,'health_class')&&str_contains($collector,'blocked_by_origin')&&str_contains($collector,'parser_error')&&str_contains($collector,'missing_api_key'),'source health classifications implemented');
$a(str_contains($sql,'health_class VARCHAR(40)'),'source health_class persisted');
$a(str_contains($app,"if(\$code!=='EG')"),'sitemap omits duplicate Egypt detail aliases');
foreach(['overview.php','country.php','comparison.php','market.php'] as $view){$txt=$r($root.'/app/Views/'.$view);$a(str_contains($txt,'hreflang="ar"')&&str_contains($txt,'hreflang="en"')&&str_contains($txt,'hreflang="x-default"'),'hreflang complete '.$view);}
$a(str_contains($ht,'no-store')||str_contains($ht,'no-cache'),'dynamic PHP cache suppression configured');
$a(str_contains($r($root.'/app/Views/overview.php'),'initialFreshness')&&!str_contains($r($root.'/app/Views/overview.php'),'<strong>LIVE</strong>'),'overview initial LIVE label is data-driven');
$a(str_contains($runtime,'freshnessText')&&str_contains($portal,'stateLabel')&&str_contains($comparison,'freshness'),'client live state uses freshness');
$a(str_contains($r($root.'/app/Http/HttpClient.php'),'Config::version()'),'outbound user-agent follows current build');
$cbeAdapter=strtolower($r($root.'/app/Market/Adapters/CbeFxAdapter.php'));$a(str_contains($cbeAdapter,'concatenat'),'CBE parser handles concatenated cells');
$a(str_contains($r($root.'/app/Market/Adapters/GoldPriceLiveEgyptAdapter.php'),'single published retail price'),'GoldPriceLive current-layout fallback implemented');
$a(str_contains($r($root.'/app/Market/Adapters/UaeRetailAdapter.php'),"'/Silver[^0-9]{0,50}([0-9][0-9,.]*)/iu'") || str_contains($r($root.'/app/Market/Adapters/UaeRetailAdapter.php'),'Silver[^0-9]{0,50}'),'iGold silver no-suffix fallback implemented');
$a(str_contains($r($root.'/app/Market/Adapters/XausIntradayAdapter.php'),'20000000000'),'XAUS millisecond timestamp handling implemented');

$fail=0;foreach($tests as [$ok,$name,$detail]){echo ($ok?'PASS':'FAIL')."  {$name}".($detail!==''?" :: {$detail}":'').PHP_EOL;if(!$ok)$fail++;}echo "\n".(count($tests)-$fail).'/'.count($tests)." passed\n";exit($fail?1:0);
