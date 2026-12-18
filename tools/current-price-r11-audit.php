<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
use HM5\Integration\{CurrentPriceSettings as TV,PriceExport};
use HM5\Core\{Config,View};

set_error_handler(static function(int $severity,string $message,string $file,int $line):bool{if(!(error_reporting()&$severity))return false;throw new ErrorException($message,0,$severity,$file,$line);});
$n=0;
function check(bool $ok,string $name):void{global $n;if(!$ok)throw new RuntimeException('FAIL '.$name);echo 'PASS '.(++$n).' '.$name.PHP_EOL;}
$default=TV::defaults();
check(TV::validate($default)['refresh_seconds']===60,'default automatic reload 60 seconds');
check($default['gold']===PriceExport::METRICS&&$default['silver']===PriceExport::METRICS&&$default['fx']===['mid'],'retains all original TV cards');
foreach([
    ['refresh_seconds'=>'0'],['refresh_seconds'=>'3601'],['refresh_seconds'=>'30;url=//evil.test'],
    ['auto_refresh'=>['1']],['show_ad'=>'yes'],['default_country'=>'XX'],['gold_purity'=>'25'],
    ['gold'=>['average_sell','average_sell']],['silver'=>['buy']],['fx'=>['average_buy']],
    ['gold'=>['0'=>'average_buy','2'=>'highest_sell']],['gold'=>[],'silver'=>[],'fx'=>[]]
] as $bad){
    try{TV::validate(array_replace($default,$bad));$ok=false;}catch(InvalidArgumentException){$ok=true;}
    check($ok,'reject bad '.implode(',',array_keys($bad)));
}
$settings=TV::validate(array_replace($default,['gold'=>['highest_sell','','average_buy'],'silver'=>[''],'fx'=>['sell','buy'],'refresh_seconds'=>'90','default_country'=>'AE','gold_purity'=>'21','show_meta'=>'0','show_details'=>'0','show_purities'=>'0','show_countries'=>'0','show_header'=>'0','show_ad'=>'0']));
check($settings['gold']===['highest_sell','average_buy']&&!$settings['silver'],'empty slots compact without losing selected order');
$o=TV::options($settings,[],'ar');
check($o['country']==='AE'&&$o['purities']['gold']==='21'&&$o['assets']===['gold'],'settings choose selected sources/market/purity');
check($o['metrics_by_asset']['gold']===['average_buy','highest_sell']&&$o['fx_fields']===['buy','sell'],'API reads selected fields only');
$o=TV::options($settings,['country'=>'SA','gold_purity'=>'18','silver_purity'=>['999'],'assets'=>'silver','fx'=>'0','refresh_seconds'=>'1','gold_metrics'=>'average_sell'],'en');
check($o['country']==='SA'&&$o['purities']['gold']==='18'&&$o['purities']['silver']==='999'&&$o['assets']===['gold']&&$o['fx']==='1','valid GET selectors; display settings cannot be overridden');
check(TV::options($settings,['country'=>['EG'],'gold_purity'=>'bad'],'ar')['country']==='AE','malformed selectors fall back individually');
$fxOnly=TV::validate(array_replace($default,['gold'=>[],'silver'=>[],'fx'=>['mid']]));
check(TV::options($fxOnly,[],'ar')['assets']===[],'FX only is supported');
$metalOnly=TV::validate(array_replace($default,['fx'=>[]]));
check(TV::options($metalOnly,[],'ar')['fx']==='0','metal only is supported');
$stats=['gold'=>['highest_sell'=>5835,'average_buy'=>5597.36,'average_sell'=>5742.83,'contributors'=>4,'updated_at'=>date('Y-m-d H:i:s')],'silver'=>['average_buy'=>75.64,'average_sell'=>77.06,'highest_sell'=>81,'contributors'=>3,'updated_at'=>date('Y-m-d H:i:s')]];
$fx=['mid'=>54.1531,'buy'=>54.1,'sell'=>54.2,'updated_at'=>date('Y-m-d H:i:s'),'freshness_state'=>'live'];
$base='/metals';$seo=['title'=>'TV','description'=>'Prices','canonical_url'=>'https://example.test/metals/ar/markets/current-price','robots'=>'index,follow'];
foreach(['ar','en'] as $lang){
    $_SERVER['REQUEST_URI']=$base.'/'.$lang.'/markets/current-price';
    $options=TV::options($default,[],$lang);$data=PriceExport::format($options,$stats,$fx);$tvSettings=$default;
    $html=View::render('current_price',compact('base','seo','lang','options','data','tvSettings'));
    check(str_contains($html,'http-equiv="refresh" content="60"')&&substr_count($html,'data-tv-metric=')===6&&substr_count($html,'data-tv-fx=')===1,'server-generated default HTML '.$lang);
    check(substr_count($html,'data-tv-country=')===4&&str_contains($html,'method="get"')&&str_contains($html,'name="gold_purity"'),'no-JS link and form controls '.$lang);
    check(str_contains($html,'dir="'.($lang==='ar'?'rtl':'ltr').'"')&&!str_contains($html,'topbar-refresh-560.js'),'RTL/LTR and native refresh form '.$lang);
    $options=TV::options($settings,[],$lang);$data=PriceExport::format($options,$stats,$fx);$tvSettings=$settings;
    $html=View::render('current_price',compact('base','seo','lang','options','data','tvSettings'));
    check(str_contains($html,'http-equiv="refresh" content="90"')&&substr_count($html,'data-tv-metric=')===2&&!str_contains($html,'data-tv-metal="silver"')&&substr_count($html,'data-tv-fx=')===2,'dynamic card count and interval '.$lang);
    check(strpos($html,'data-tv-metric="highest_sell"')<strpos($html,'data-tv-metric="average_buy"'),'saved card order '.$lang);
    check(strpos($html,'data-tv-fx="sell"')<strpos($html,'data-tv-fx="buy"'),'saved FX order '.$lang);
    check(str_contains($html,'hm-tv-no-header')&&!str_contains($html,'data-tv-country=')&&!str_contains($html,'data-tv-purity=')&&!str_contains($html,'hm-ad-header'),'display options applied '.$lang);
    $tvSettings['auto_refresh']='0';$html=View::render('current_price',compact('base','seo','lang','options','data','tvSettings'));
    check(!str_contains($html,'http-equiv="refresh"'),'disabled reload omits directive '.$lang);
}
$js=file_get_contents(Config::root().'/public/assets/js/current-price.js');
check(!preg_match('/location\.reload|setInterval|setTimeout|fetch\(/',$js),'TV script contains no price fetching or timed reload');
$src=file_get_contents(Config::root().'/app/Integration/PriceExport.php');
check(str_contains($src,"header('Refresh: '")&&str_contains($src,'ExportRefresh::tick()'),'PHP sends refresh header and existing bounded scheduler runs on page requests');
echo "ALL $n CURRENT PRICE R11 CHECKS PASSED\n";
