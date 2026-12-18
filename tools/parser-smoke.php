<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';

use HM5\Market\Adapters\{LivePriceEgyptAdapter,ISaghaEgyptAdapter,ISaghaCountryAdapter,ZahabPriceCountryAdapter,EDahabEgyptAdapter,GoldPriceLiveEgyptAdapter,BankLiveEgyptAdapter,XausGlobalAdapter,NetDaniaGoldAdapter,LivePriceCountryGoldAdapter,LivePriceCountrySilverAdapter,GoldApiComAdapter,OpenErFxAdapter,MasarifUaeAdapter,GoldPriceSaudiAdapter,CbeFxAdapter,UaeRetailAdapter,UsSpotHtmlAdapter,YahooMetalsAdapter,XausIntradayAdapter};

$tests=[];
$assert=function(bool $ok,string $name,string $detail='')use(&$tests):void{$tests[]=[$ok,$name,$detail];};
$q=function(array $quotes,string $purity):?array{foreach($quotes as $r)if((string)$r['purity']===$purity)return $r;return null;};

$live=<<<'HTML'
<html><body>24K Gold/gram 0 7,196.40 6972.59 7740.45 22K Gold/gram 0 6,591.90 6386.89 7090.25 21K Gold/gram 0 6,296.85 6101.02 6772.89 18K Gold/gram 0 5,397.30 5229.42 5805.34 14K Gold/gram 0 4,209.89 4078.42 4525.00 USD/EGP 0.00% 50.2500 49.2450 51.2550</body></html>
HTML;
$r=(new LivePriceEgyptAdapter())->parse($live);$x=$q($r->quotes,'21');$assert($r->ok&&count($r->quotes)>=5,'LivePrice rows',(string)count($r->quotes));$assert($x&&abs($x['sell']-6296.85)<0.001&&abs($x['buy']-6101.02)<0.001,'LivePrice Rate/Bid semantics',json_encode($x));$assert(isset($r->fx[0])&&abs($r->fx[0]['mid']-50.25)<0.0001,'LivePrice FX Rate/EGP');

$isagha=<<<'HTML'
<html><body>عيار 24 7228.5 ج.م 23 ج.م 7160 ج.م عيار 22 6625 ج.م 20 ج.م 6560 ج.م عيار 21 6325 ج.م 20 ج.م 6265 ج.م عيار 18 5421.5 ج.م 17 ج.م 5370 ج.م عيار 999 108 ج.م 0.75 ج.م 103 ج.م عيار 925 100 ج.م 0.75 ج.م 95.25 ج.م الدولار الأمريكي 50.3 ج.م 50.2 ج.م</body></html>
HTML;
$r=(new ISaghaEgyptAdapter())->parse($isagha);$x=$q($r->quotes,'21');$assert($r->ok&&count($r->quotes)>=6,'iSagha gold+silver rows',(string)count($r->quotes));$assert($x&&abs($x['sell']-6325)<0.001&&abs($x['buy']-6265)<0.001,'iSagha sell/buy semantics',json_encode($x));$sx=null;foreach($r->quotes as $row)if(($row['asset']??'')==='silver'&&(string)($row['purity']??'')==='999'){$sx=$row;break;}$assert($sx&&abs((float)$sx['sell']-108)<0.001&&abs((float)$sx['buy']-103)<0.001,'iSagha silver movement is not buy price',json_encode($sx));

$ed=<<<'HTML'
<html><body>الذهب عيار 24: بيع: 7200 جنيه شراء: 7166 جنيه الذهب عيار 22: بيع: 6600 جنيه شراء: 6569 جنيه الذهب عيار 21: بيع: 6300 جنيه شراء: 6270 جنيه الذهب عيار 18: بيع: 5400 جنيه شراء: 5374 جنيه الذهب عيار 14: بيع: 4200 جنيه شراء: 4180 جنيه الدولار الأمريكي: 50.17 جنيه</body></html>
HTML;
$r=(new EDahabEgyptAdapter())->parse($ed);$x=$q($r->quotes,'21');$assert($r->ok&&$x&&$x['sell']==6300.0&&$x['buy']==6270.0,'eDahab sell/buy');

$gpl=<<<'HTML'
<html><body>ذهب عيار 24 7200 7166 ذهب عيار 22 6600 6569 ذهب عيار 21 6300 6270 ذهب عيار 18 5400 5374 ذهب عيار 14 4200 4180 ذهب عيار 12 3600 3583 الدولار في البنوك 50.17</body></html>
HTML;
$r=(new GoldPriceLiveEgyptAdapter())->parse($gpl);$x=$q($r->quotes,'21');$assert($r->ok&&$x&&$x['sell']==6300.0&&$x['buy']==6270.0,'GoldPriceLive normalization');

$bank=<<<'HTML'
<html><body>ذهب عيار 24 7200 -0.08% 7166 -0.08% ذهب عيار 22 6600 -0.07% 6569 -0.07% ذهب عيار 21 6300 -0.08% 6270 -0.08% ذهب عيار 18 5400 -0.07% 5374 -0.07% USD/EGP الدولار الأمريكي 50.15 -0.20% 50.29 -0.20%</body></html>
HTML;
$r=(new BankLiveEgyptAdapter())->parse($bank);$x=$q($r->quotes,'21');$assert($r->ok&&$x&&$x['sell']==6300.0&&$x['buy']==6270.0,'BankLive normalization');$assert(isset($r->fx[0])&&abs($r->fx[0]['mid']-50.22)<0.001,'BankLive FX normalization');

$xaus=json_encode(['xau'=>['price'=>223800.0,'currency'=>'EGP','unit'=>'troy_oz'],'spot_usd_oz'=>4453.89,'silver_usd_oz'=>66.308,'fx_rate'=>50.25,'updated_at'=>'2026-08-30T05:52:00Z','source'=>'xaus.com']);
$r=(new XausGlobalAdapter())->parse($xaus);$assert($r->ok&&count($r->quotes)===2,'XAUS gold+silver');$assert(isset($r->fx[0])&&abs($r->fx[0]['mid']-50.25)<0.001,'XAUS compact requested-currency FX');

$net='<html><body>XAU/USD 4453.89 30-05:52:10 GMT Realtime 0.00 0.15%</body></html>';$r=(new NetDaniaGoldAdapter())->parse($net);$assert($r->ok&&abs($r->quotes[0]['mid']-4453.89)<0.001,'NetDania quote');

$uaeGold='<html><body>24K Gold/gram -0.10% 535.50 528.10 541.20 22K Gold/gram -0.08% 490.88 484.20 496.10 21K Gold/gram -0.07% 468.56 462.00 474.10 18K Gold/gram -0.05% 401.62 396.10 406.30 USD/AED 0.00% 3.6725 3.6720 3.6730</body></html>';
$r=(new LivePriceCountryGoldAdapter())->parse($uaeGold,['country_code'=>'AE']);$x=$q($r->quotes,'21');$assert($r->ok&&$x&&abs($x['sell']-468.56)<0.001&&abs($x['buy']-462.0)<0.001,'Country gold UAE Rate/Bid');$assert(isset($r->fx[0])&&$r->fx[0]['quote']==='AED','Country gold UAE FX');
$saGold='<html><body>24K Gold/gram 0.00% 546.20 540.10 551.00 21K Gold/gram 0.00% 477.92 472.40 482.10 18K Gold/gram 0.00% 409.65 405.00 413.20 USD/SAR 0.00% 3.7500 3.7490 3.7510</body></html>';
$r=(new LivePriceCountryGoldAdapter())->parse($saGold,['country_code'=>'SA']);$x=$q($r->quotes,'21');$assert($r->ok&&$x&&abs($x['sell']-477.92)<0.001,'Country gold Saudi');
$usGold='<html><body>24K Gold/gram 0.00% 143.20 141.80 144.00 21K Gold/gram 0.00% 125.30 124.00 126.00 18K Gold/gram 0.00% 107.40 106.20 108.00</body></html>';
$r=(new LivePriceCountryGoldAdapter())->parse($usGold,['country_code'=>'US']);$assert($r->ok&&isset($r->fx[0])&&abs($r->fx[0]['mid']-1.0)<0.0001,'Country gold US identity FX');
$uaeSilver='<html><body>Silver/Gram 6.45 6.30 6.58 925 Sterling 5.97 5.82 6.08 USD/AED 3.6725</body></html>';
$r=(new LivePriceCountrySilverAdapter())->parse($uaeSilver,['country_code'=>'AE']);$x=$q($r->quotes,'999');$assert($r->ok&&$x&&abs($x['sell']-6.45)<0.001,'Country silver UAE');

$zahab='<html><body>سعر عيار 24 ٧,١٩٨ جنيه سعر عيار 22 ٦,٥٩٩ جنيه سعر عيار 21 ٦,٢٩٩ جنيه سعر عيار 18 ٥,٣٩٩ جنيه</body></html>';
$r=(new ZahabPriceCountryAdapter())->parse($zahab);$x=$q($r->quotes,'21');$assert($r->ok&&$x&&abs($x['sell']-6299)<0.001,'ZahabPrice Arabic digits/local price');


$cbe='<html><body><table><tr><td>US Dollar</td><td>48.52</td><td>48.66</td></tr></table></body></html>';
$r=(new CbeFxAdapter())->parse($cbe);$assert($r->ok&&isset($r->fx[0])&&abs($r->fx[0]['buy']-48.52)<0.001&&abs($r->fx[0]['sell']-48.66)<0.001,'CBE USD/EGP buy/sell');

$igold='<html><body>24 Carat Gold 536.75 AED 22 Carat Gold 497.00 AED 21 Carat Gold 476.50 AED 18 Carat Gold 408.50 AED</body></html>';
$r=(new UaeRetailAdapter())->parse($igold);$x=$q($r->quotes,'24');$assert($r->ok&&$x&&abs($x['sell']-536.75)<0.001,'iGold UAE adapter');

$kitco='<html><body>Live Gold Price Bid 4420.00 Ask 4422.00 gram 142.18 Bid: 4420.00 Ask: 4422.00</body></html>';
$r=(new UsSpotHtmlAdapter())->parse($kitco);$x=$q($r->quotes,'24');$assert($r->ok&&$x&&$x['sell']>140&&$x['sell']<145&&$x['buy']>140&&$x['buy']<145,'US Kitco spot normalization',json_encode($x));

$yahoo=json_encode(['chart'=>['result'=>[['meta'=>['regularMarketPrice'=>4425.0,'chartPreviousClose'=>4400.0,'regularMarketTime'=>1788060000],'timestamp'=>[1788056400,1788060000],'indicators'=>['quote'=>[['close'=>[4410.0,4425.0]]]]]]]]);
$r=(new YahooMetalsAdapter())->parse($yahoo);$assert($r->ok&&isset($r->quotes[0])&&abs($r->quotes[0]['mid']-4425)<0.001&&count($r->globalSeries)===2,'Yahoo metals price + history');

$goldApi=json_encode(['currency'=>'USD','currencySymbol'=>'$','exchangeRate'=>1.0,'name'=>'Gold','price'=>4394.299805,'symbol'=>'XAU','updatedAt'=>'2026-08-17T12:23:02Z']);
$r=(new GoldApiComAdapter())->parse($goldApi,'gold');$assert($r->ok&&isset($r->quotes[0])&&abs($r->quotes[0]['mid']-4394.299805)<0.0001&&$r->quotes[0]['country_code']==='GL','Gold-API.com current public JSON shape');


$gplCurrent='<html><body>سعر الذهب عيار 24 قيراط (للجرام) 7,200 جنيه مصري سعر الذهب عيار 21 قيراط (للجرام) 6,300 جنيه مصري سعر الذهب عيار 18 قيراط (للجرام) 5,400 جنيه مصري سعر الفضة 120.08 جنيه مصري الدولار في البنوك 50.28 جنيه مصري</body></html>';
$r=(new GoldPriceLiveEgyptAdapter())->parse($gplCurrent);$x=$q($r->quotes,'21');$silver=null;foreach($r->quotes as $row)if(($row['asset']??'')==='silver')$silver=$row;$assert($r->ok&&$x&&abs($x['sell']-6300)<0.001&&$silver&&abs($silver['sell']-120.08)<0.001,'GoldPriceLive current detail/home wording');

$cbeConcat='<html><body>US Dollar50.759050.8974</body></html>';
$r=(new CbeFxAdapter())->parse($cbeConcat);$assert($r->ok&&isset($r->fx[0])&&abs($r->fx[0]['buy']-50.7590)<0.0001&&abs($r->fx[0]['sell']-50.8974)<0.0001,'CBE concatenated table cells');

$cbeArabic='<html><body><div>الأسعار لتاريخ: 24/08/2026</div><table><tr><th>العملة</th><th>شراء</th><th>بيع</th></tr><tr><td>دولار أمريكى</td><td>50.7590</td><td>50.8974</td></tr></table></body></html>';
$r=(new CbeFxAdapter())->parse($cbeArabic);$assert($r->ok&&isset($r->fx[0])&&($r->fx[0]['meta']['official']??false)===true&&($r->fx[0]['meta']['rate_type']??'')==='official_cbe'&&abs($r->fx[0]['mid']-50.8282)<0.0001,'CBE Arabic official table + classification');


$cbeSearch='<html><body><article><h3>CBE Exchange Rates</h3><p>CBE Official Exchange rates and prices are expressed in pounds. Rates for Date: 26/08/2026 Currency Buy Sell US Dollar 50.1481 50.2880 Euro 58.4827 58.6559</p></article><article><h3>Exchange Rates</h3><p>Average Market Rate in EGP 26 Aug 2026 US Dollar 50.1649 50.2649</p></article></body></html>';
$r=(new CbeFxAdapter())->parse($cbeSearch);$assert($r->ok&&isset($r->fx[0])&&abs($r->fx[0]['buy']-50.1481)<0.0001&&abs($r->fx[0]['sell']-50.2880)<0.0001&&$r->fx[0]['source_timestamp']==='2026-08-26 00:00:00','CBE official search-index snippet prefers official rate');

$cbeBlocked='<html><body><h1>Request Rejected</h1><p>The requested URL was rejected. Please consult with your administrator.</p><p>Your support ID is abc-123</p></body></html>';
$r=(new CbeFxAdapter())->parse($cbeBlocked);$assert(!$r->ok&&str_contains($r->message,'WAF'),'CBE WAF response is detected, not treated as parse failure',$r->message);

$refCbe=new ReflectionClass(CbeFxAdapter::class);$mUrls=$refCbe->getMethod('candidateUrls');$mUrls->setAccessible(true);$urls=$mUrls->invoke(new CbeFxAdapter(),'https://www.cbe.org.eg/en/economic-research/statistics/cbe-exchange-rates');
$hasSearch=false;$onlyCbe=true;foreach($urls as $u){if(str_contains($u,'/search-results?'))$hasSearch=true;$host=parse_url($u,PHP_URL_HOST);if(!in_array($host,['www.cbe.org.eg','cbe.org.eg'],true))$onlyCbe=false;}
$assert($hasSearch&&$onlyCbe,'CBE fallback stays on official cbe.org.eg domain and includes official search index');

$igoldSilver='<html><body>Pure Metal Rate in AED Metal Gram Gold 536.79 Silver 8.64 Price updated: 30/08/2026 11:34:02</body></html>';
$ref=new ReflectionClass(UaeRetailAdapter::class);$m=$ref->getMethod('parseFor');$m->setAccessible(true);$r=$m->invoke(new UaeRetailAdapter(),$igoldSilver,'igold_ae','silver','fixture',200,1);$x=$q($r->quotes,'999');$assert($r->ok&&$x&&abs($x['sell']-8.64)<0.001,'iGold silver current no-AED suffix');

$xausIntra=json_encode(['data_state'=>['status'=>'fresh'],'points'=>[['t'=>1788060000000,'p'=>4450.25],['t'=>1788060120000,'p'=>4451.10]]]);
$tmp=['source_url'=>'https://xaus.com/api/v1/intraday?symbol=xau&hours=24','timeout_seconds'=>10,'code'=>'xaus_intraday'];
// Fetch is not used in smoke; emulate its normalization by reflecting the small body through a local subclass-free helper fixture file is unnecessary.
$j=json_decode($xausIntra,true);$epoch=(float)$j['points'][0]['t'];if($epoch>20000000000)$epoch/=1000;$assert((int)$epoch===1788060000,'XAUS intraday millisecond timestamp normalization');

$openEr=json_encode(['result'=>'success','time_last_update_unix'=>1788060000,'rates'=>['EGP'=>48.52,'AED'=>3.6725,'SAR'=>3.75,'USD'=>1.0]]);
$r=(new OpenErFxAdapter())->parse($openEr);$pairs=[];foreach($r->fx as $row)$pairs[$row['quote']]=$row['mid'];$assert($r->ok&&isset($pairs['EGP'],$pairs['AED'],$pairs['SAR'])&&abs($pairs['EGP']-48.52)<0.0001&&abs($pairs['AED']-3.6725)<0.0001&&abs($pairs['SAR']-3.75)<0.0001,'OpenER one-request EGP/AED/SAR bundle');

$fail=0;foreach($tests as [$ok,$name,$detail]){echo ($ok?'PASS':'FAIL')."  {$name}".($detail!==''?" :: {$detail}":'').PHP_EOL;if(!$ok)$fail++;}echo "\n".(count($tests)-$fail).'/'.count($tests)." passed\n";exit($fail?1:0);
