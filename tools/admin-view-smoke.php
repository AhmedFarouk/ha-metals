<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
set_error_handler(static function(int $severity,string $message,string $file,int $line):bool{if(!(error_reporting()&$severity))return false;throw new ErrorException($message,0,$severity,$file,$line);});
use HM5\Core\View;use HM5\Market\{CountryCatalog,AdapterFactory};
$base='/metals';$tests=[];$a=function(bool $ok,string $name,string $detail='')use(&$tests){$tests[]=[$ok,$name,$detail];};
$render=function(string $view,array $vars=[])use($base,$a){$_SERVER['REQUEST_URI']=$base.'/admin';try{foreach(['light','dark'] as $theme){$_COOKIE[\HM5\Core\Theme::COOKIE]=$theme;$h=View::render($view,array_merge(['base'=>$base],$vars));$a((str_contains($h,'admin-workspace-v4')||$view==='admin_login')&&str_contains($h,'data-theme="'.$theme.'"')&&str_contains($h,'themes.css')&&str_contains($h,'hm-theme-switch'),$view.' '.$theme.' render');}}catch(Throwable $e){$a(false,$view.' render',$e->getMessage());}};
$countries=CountryCatalog::all();
$render('admin_dashboard',['data'=>['sources'=>55,'enabled'=>55,'ok'=>40,'errors'=>5,'new'=>10,'countries'=>4,'avg_response_ms'=>850,'analytics'=>['active'=>2],'source_rows'=>[],'country_markets'=>[],'health'=>['market_rows'=>0,'fx_rows'=>0,'candle_rows'=>0,'due'=>55],'schedule'=>['total_enabled'=>55,'due'=>55,'seriously_overdue'=>0,'max_lag_seconds'=>0],'recent_runs'=>[]]]);
$render('admin_markets',['data'=>['rows'=>[],'filters'=>['country'=>null,'asset'=>null],'countries'=>$countries,'summary'=>['rows'=>0,'local'=>0,'fallback'=>0,'last_update'=>null]]]);
$countryRows=[];foreach($countries as $code=>$c)$countryRows[$code]=['country'=>$c,'market'=>['rows_count'=>0,'local_rows'=>0,'fallback_rows'=>0,'avg_confidence'=>0,'last_update'=>null],'sources'=>['total'=>0,'enabled'=>0,'errors'=>0]];$render('admin_countries',['data'=>$countryRows]);
foreach(['gold','silver'] as $asset)$render('admin_asset',['asset'=>$asset,'data'=>['rows'=>[],'grouped'=>[],'countries'=>$countries]]);
$render('admin_comparison',['data'=>['rows'=>[],'fx'=>[]]]);
$render('admin_sources',['sources'=>[],'options'=>['adapters'=>AdapterFactory::options(),'countries'=>$countries,'scopes'=>['local','global','fx','mixed'],'assets'=>['gold','silver']],'edit'=>null]);
$render('admin_source_tests',['data'=>['sources'=>[],'latest'=>[],'runs'=>[]]]);
$render('admin_updates',['data'=>['health'=>[],'meta'=>[],'schedule'=>['total_enabled'=>55,'due'=>0,'seriously_overdue'=>0,'never_attempted'=>0,'max_lag_seconds'=>0,'last_success_at'=>null],'due'=>[],'runs'=>[]]]);
$render('admin_analytics',['data'=>['days'=>30,'totals'=>['visits'=>0,'visitors'=>0,'active'=>0],'pages'=>[],'referrers'=>[],'traffic_sources'=>[],'country_interest'=>[],'devices'=>[],'browsers'=>[],'operating_systems'=>[],'daily'=>[]]]);
$render('admin_seo',['rows'=>[],'routes'=>['overview'=>'Markets overview']]);
$render('admin_users',['users'=>[]]);
$render('admin_settings',['settings'=>[]]);
$render('admin_current_price',['settings'=>\HM5\Integration\CurrentPriceSettings::defaults()]);
$render('admin_system',['health'=>['version'=>'5.5.0','php'=>PHP_VERSION,'schedule'=>['total_enabled'=>55,'due'=>0,'seriously_overdue'=>0,'max_lag_seconds'=>0,'never_attempted'=>0,'last_success_at'=>null,'oldest_due_at'=>null],'extensions'=>['http_transport'=>true,'pdo_mysql'=>true],'logs_writable'=>true,'cache_writable'=>true,'db_size_mb'=>1,'database_time'=>'2026-08-30 10:00:00','timezone'=>'Africa/Cairo','local_rows'=>0,'fallback_rows'=>0,'fx_rows'=>0,'candle_rows'=>0]]);
$render('admin_logs',['data'=>['admin'=>[],'runs'=>[]]]);
$render('admin_search',['data'=>['query'=>'','sources'=>[],'markets'=>[],'users'=>[]]]);
$render('admin_account',['account'=>['username'=>'admin','email'=>'admin@example.com','last_login_at'=>null,'created_at'=>'2026-08-30 10:00:00']]);
try{$h=View::render('admin_login',['error'=>null,'base'=>$base]);$a(str_contains($h,'admin-login-v4'),'admin_login render');}catch(Throwable $e){$a(false,'admin_login render',$e->getMessage());}
$fail=0;foreach($tests as [$ok,$name,$detail]){echo ($ok?'PASS':'FAIL')."  $name".($detail?" :: $detail":'').PHP_EOL;if(!$ok)$fail++;}echo "\n".(count($tests)-$fail).'/'.count($tests)." passed\n";restore_error_handler();exit($fail?1:0);
