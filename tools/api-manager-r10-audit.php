<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
use HM5\Integration\{PriceExport as E,ExportProfiles as P};
use HM5\Core\View;
ob_start();
set_error_handler(static function(int $severity,string $message,string $file,int $line):bool{if(!(error_reporting()&$severity))return false;throw new ErrorException($message,0,$severity,$file,$line);});
$n=0;function check(bool $ok,string $name):void{global $n;if(!$ok){echo "FAIL $name\n";exit(1);}echo 'PASS '.(++$n).' '.$name."\n";}
$now=date('Y-m-d H:i:s');
$stats=['gold'=>['average_buy'=>100,'average_sell'=>102,'highest_sell'=>108,'contributors'=>3,'updated_at'=>$now],'silver'=>['average_buy'=>10,'average_sell'=>11,'highest_sell'=>12,'contributors'=>2,'updated_at'=>$now]];
$fx=['mid'=>50.1,'buy'=>50,'sell'=>50.2,'updated_at'=>$now,'freshness_state'=>'live'];
$o=E::options(['country'=>'AE','gold_metrics'=>'average_sell','silver_metrics'=>'highest_sell,average_buy','fx_fields'=>'sell']);
$d=E::format($o,$stats,$fx);
check(array_keys($d['metals']['gold']['prices'])===['average_sell'],'gold fields independently selected');
check(array_keys($d['metals']['silver']['prices'])===['average_buy','highest_sell'],'silver fields independently selected in canonical order');
check(!isset($d['official_fx']['mid'],$d['official_fx']['buy'])&&$d['official_fx']['sell']===50.2,'only selected FX number returned');
check(!isset($d['metals']['gold']['highest_source'])&&array_keys($d['metals']['gold']['metric_details'])===['average_sell'],'metadata scoped to selected metrics');
$changed=$stats;$changed['gold']['average_buy']=99;
check(E::format($o,$changed,$fx)['price_revision']===$d['price_revision'],'unselected price changes do not trigger revision');
$fx2=$fx;$fx2['mid']=51;
check(E::format($o,$stats,$fx2)['price_revision']===$d['price_revision'],'unselected FX changes do not trigger revision');
$fx2['sell']=52;
check(E::format($o,$stats,$fx2)['price_revision']!==$d['price_revision'],'selected FX changes trigger revision');
$d=E::format(E::options(['assets'=>'none','fx'=>'1','fx_fields'=>'buy']),$stats,$fx);
check($d['metals']===[]&&$d['official_fx']['buy']===50.0,'FX-only export');
$legacy=E::format(E::options(['assets'=>'gold','metrics'=>'average_sell','fx'=>'0']),$stats,$fx);
check(array_keys($legacy['metals']['gold']['prices'])===['average_sell']&&$legacy['official_fx']===null,'legacy URL unchanged');
$legacy=E::format(E::options([]),$stats,$fx);
check(array_keys($legacy['metals']['gold']['prices'])===E::METRICS&&isset($legacy['official_fx']['mid'],$legacy['official_fx']['buy'],$legacy['official_fx']['sell']),'default full response unchanged');
foreach([['assets'=>'none','fx'=>'0'],['gold_metrics'=>'bad'],['silver_metrics'=>['average_buy']],['fx_fields'=>''],['fx_fields'=>'token'],['assets'=>'none,gold']] as $bad){try{E::options($bad);$ok=false;}catch(InvalidArgumentException){$ok=true;}check($ok,'reject '.json_encode($bad));}
$form=['country'=>'EG','lang'=>'en','gold_purity'=>'21','silver_purity'=>'999','gold_fields'=>['average_sell'],'fx_fields'=>['buy']];
$q=P::fromForm($form);
check($q===['country'=>'EG','assets'=>'gold','lang'=>'en','fx'=>'1','gold_purity'=>'21','gold_metrics'=>'average_sell','fx_fields'=>'buy'],'server canonical form query');
check(P::query($q)===$q,'canonical query round trip');
foreach([['gold_fields'=>['unknown']]+$form,['gold_fields'=>'average_buy']+$form,['gold_fields'=>[],'fx_fields'=>[]]+$form] as $bad){try{P::fromForm($bad);$ok=false;}catch(InvalidArgumentException){$ok=true;}check($ok,'invalid form rejected');}
try{P::id('../settings');$ok=false;}catch(InvalidArgumentException){$ok=true;}check($ok,'profile key isolation');
check(P::id(str_repeat('a',24))===str_repeat('a',24),'valid identifier');
$base='/metals';$_SERVER['REQUEST_URI']=$base.'/admin/api';$origin='https://example.test/metals';$notice='';$failure=false;$refreshEnabled=true;
$edit=['name'=>'<script>guard</script>','id'=>str_repeat('a',24),'enabled'=>true,'query'=>$q,'updated_at'=>$now];$profiles=[$edit];
foreach(['ar','en'] as $ui){$h=View::render('admin_api',compact('base','origin','notice','failure','refreshEnabled','edit','profiles','ui'));check(str_contains($h,'admin-api.js')&&str_contains($h,'name="_csrf"')&&str_contains($h,'?profile='),'admin view '.$ui);check(!str_contains($h,'<script>guard</script>')&&str_contains($h,'&lt;script&gt;guard&lt;/script&gt;'),'escaping '.$ui);}
echo "ALL $n R10 CHECKS PASSED\n";
