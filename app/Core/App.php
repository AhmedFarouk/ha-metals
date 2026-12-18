<?php
declare(strict_types=1);
namespace HM5\Core;

use HM5\Market\{ChartService,ChartSvgRenderer,CollectorService,CountryCatalog,MarketProjector,OverviewService,SnapshotService};
use HM5\Admin\{AdminService,SeoService,SeoIntelligenceService};
use HM5\Analytics\AnalyticsService;
use HM5\Ads\AdService;

final class App
{
    public static function run():void
    {
        Security::sendHeaders();Security::noStore();
        try{Schema::assertReady();}catch(\Throwable $e){self::setupError($e);}
        $base=Config::basePath();$uri=parse_url((string)($_SERVER['REQUEST_URI']??'/'),PHP_URL_PATH)?:'/';if($base!==''&&str_starts_with($uri,$base))$uri=substr($uri,strlen($base))?:'/';$path='/'.trim($uri,'/');if($path==='//')$path='/';$method=strtoupper((string)($_SERVER['REQUEST_METHOD']??'GET'));

        Theme::route($path,$method,$base);
        if($path==='/'||$path==='/index.php'){Response::redirect($base.'/ar/markets/current-price',301);}
        if(in_array($path,['/ar','/en'],true)){Response::redirect($base.$path.'/markets/current-price',301);}
        // Backward-compatible public paths from 4.x.
        if($path==='/markets'||str_starts_with($path,'/markets/')){Response::redirect(($base?:'').'/ar'.$path);}
        if($path==='/health'){$pdo=Db::pdo();$row=$pdo->query("SELECT COUNT(*) sources,SUM(is_enabled=1) enabled,MAX(last_success_at) last_success FROM hm5_sources WHERE is_deleted=0")->fetch();Response::json(['ok'=>true,'version'=>Config::version(),'php'=>PHP_VERSION,'db'=>true,'sources'=>$row,'time'=>date(DATE_ATOM)]);}
        if($path==='/manifest.webmanifest'){header('Content-Type: application/manifest+json; charset=utf-8');header('Cache-Control: no-store, max-age=0');echo json_encode(SiteEnhancements::manifest((string)($_GET['lang']??'ar')),JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);exit;}
        if($path==='/llms.txt'){header('Content-Type: text/plain; charset=utf-8');echo SiteEnhancements::llms();exit;}
        if($path==='/robots.txt'){header('Content-Type: text/plain; charset=utf-8');$url=rtrim(Config::get('APP_URL','https://example.com/metals'),'/');$scope=Config::basePath();echo "User-agent: *\nAllow: {$scope}/ar/markets\nAllow: {$scope}/en/markets\nDisallow: {$scope}/admin/\nDisallow: {$scope}/api/\nDisallow: {$scope}/storage/\nDisallow: {$scope}/database/\nDisallow: {$scope}/seo-cron.php\nDisallow: {$scope}/cron.php\nDisallow: {$scope}/refresh.php\nSitemap: {$url}/sitemap.xml\n";exit;}
        if($path==='/sitemap.xml'){self::sitemap();}

        // Additive TV display and external read-only price integration.
        \HM5\Integration\PriceExport::route($path,$method,$base);

        // Public read APIs: MySQL only, never fetch an external source here.
        if($path==='/api/v5/snapshot'&&$method==='GET'){Response::json((new SnapshotService())->get((string)($_GET['country']??'EG'),(string)($_GET['asset']??'gold'),(string)($_GET['purity']??'21')));}
        if($path==='/api/v5/revision'&&$method==='GET'){Response::json((new SnapshotService())->revisionPayload());}
        if($path==='/api/v5/chart'&&$method==='GET'){Response::json((new ChartService())->get((string)($_GET['country']??'EG'),(string)($_GET['asset']??'gold'),(string)($_GET['purity']??'21'),(string)($_GET['range']??'24h')));}
        if($path==='/api/v5/overview'&&$method==='GET'){$d=(new OverviewService())->overview();$d['ok']=true;$d['refresh_token']=Security::publicRefreshToken();Response::json($d);}
        if($path==='/api/v5/country'&&$method==='GET'){$d=(new OverviewService())->country((string)($_GET['country']??'EG'));$d['ok']=true;$d['refresh_token']=Security::publicRefreshToken();Response::json($d);}
        if($path==='/api/v5/comparison'&&$method==='GET'){$cmpAsset=in_array((string)($_GET['asset']??'gold'),['gold','silver'],true)?(string)($_GET['asset']??'gold'):'gold';$cmpPurity=CountryCatalog::normalizePurity($cmpAsset,(string)($_GET['purity']??($cmpAsset==='silver'?'999':'24')),'EG',true);$d=(new OverviewService())->comparison($cmpAsset,$cmpPurity,(int)($_GET['hours']??24));$d['ok']=true;$d['refresh_token']=Security::publicRefreshToken();Response::json($d);}
        if($path==='/api/v5/analytics/ping'&&$method==='POST'){self::releaseSession();$body=self::input();$r=(new AnalyticsService())->ping((string)($body['visitor']??''),(string)($body['path']??'/'),(string)($body['referrer']??''));Response::json($r,(($r['ok']??false)===true)?200:422);}
        if($path==='/api/v5/page-refresh-log'&&$method==='POST'){self::releaseSession();$body=self::input();if(Config::bool('PUBLIC_REFRESH_TOKEN_REQUIRED',true)&&!Security::checkPublicRefreshToken((string)($body['refresh_token']??'')))Response::json(['ok'=>false,'error'=>'refresh_token_invalid'],403);unset($body['refresh_token']);Response::json(UpdateAuditService::logPageRefresh($body));}

        // Read-only API compatibility for cached links/integrations from the full 4.x project.
        if(in_array($path,['/api/v4/dashboard','/api/v3/dashboard','/api/v2/dashboard','/api/v1/dashboard'],true)&&$method==='GET'){Response::json((new SnapshotService())->get((string)($_GET['country']??'EG'),(string)($_GET['asset']??'gold'),(string)($_GET['purity']??CountryCatalog::defaultPurity((string)($_GET['country']??'EG'),(string)($_GET['asset']??'gold')))));}
        if(in_array($path,['/api/v4/history','/api/v3/history','/api/v2/history','/api/v1/history'],true)&&$method==='GET'){Response::json((new ChartService())->get((string)($_GET['country']??'EG'),(string)($_GET['asset']??'gold'),(string)($_GET['purity']??'21'),(string)($_GET['range']??'24h')));}
        if(in_array($path,['/api/v4/overview','/api/v3/overview','/api/v2/overview','/api/v1/overview'],true)&&$method==='GET'){Response::json(array_merge(['ok'=>true],(new OverviewService())->overview()));}
        if(in_array($path,['/api/v4/overview-history','/api/v3/overview-history'],true)&&$method==='GET'){Response::json(array_merge(['ok'=>true],(new OverviewService())->comparison((string)($_GET['asset']??'gold'),(string)($_GET['purity']??'24'),(int)($_GET['hours']??24))));}
        if(in_array($path,['/api/v4/country-forecasts','/api/v4/analysis'],true)&&$method==='GET'){Response::json(array_merge(['ok'=>true],(new OverviewService())->country((string)($_GET['country']??'EG'))));}
        if($path==='/api/v4/sources'&&$method==='GET'){Response::json((new SnapshotService())->get((string)($_GET['country']??'EG'),(string)($_GET['asset']??'gold'),(string)($_GET['purity']??'21')));}

        // Operational compatibility from 4.x, implemented on top of the new HM5 collector.
        if(in_array($path,['/api/v3/data/revision','/api/v4/data/revision'],true)&&$method==='GET'){Response::json(array_merge((new SnapshotService())->revisionPayload(),['revision'=>(new SnapshotService())->revisionPayload()['market_revision']]));}
        if(in_array($path,['/api/v3/background-refresh/status','/api/v4/refresh/status','/api/v2/live/status','/api/v2/live/pulse','/api/v1/scheduler','/api/v1/live/pulse'],true)&&$method==='GET'){Response::json(self::liveStatusPayload());}
        if(in_array($path,['/api/v2/live/source','/api/v1/scheduler/source','/api/v1/live/source'],true)&&$method==='GET'){$code=(string)($_GET['code']??'');$st=Db::pdo()->prepare('SELECT code,name_ar,name_en,status,last_attempt_at,last_success_at,next_due_at,last_http_code,last_duration_ms,last_message FROM hm5_sources WHERE code=? AND is_deleted=0 LIMIT 1');$st->execute([$code]);Response::json(['ok'=>true,'source'=>$st->fetch()?:null,'time'=>date(DATE_ATOM)]);}
        if(in_array($path,['/api/v3/background-refresh/run','/api/v4/refresh/run','/api/v2/live/tick'],true)&&$method==='POST'){self::releaseSession();if(Config::bool('PUBLIC_REFRESH_TOKEN_REQUIRED',true)&&!Security::checkPublicRefreshToken())Response::json(['ok'=>false,'error'=>'refresh_token_invalid'],403);$country=strtoupper((string)($_POST['country']??'EG'));$asset=(string)($_POST['asset']??'gold');Response::json((new CollectorService())->runNextDue('compat_api',$country,$asset));}
        if($path==='/api/v1/analytics/heartbeat'&&$method==='POST'){self::releaseSession();$body=self::input();Response::json((new AnalyticsService())->ping((string)($body['visitor']??$body['visitor_id']??''),(string)($body['path']??'/'),(string)($body['referrer']??'')));}
        if($path==='/cron/update'&&$method==='GET'){$given=(string)($_GET['token']??'');$expected=Config::get('CRON_TOKEN','');if($expected===''||$given===''||!hash_equals($expected,$given))Response::json(['ok'=>false,'error'=>'forbidden'],403);Response::json((new CollectorService())->runNextDue('cron_compat'));}

        // Compatibility collector APIs remain admin/diagnostic capable, but public JS uses physical refresh.php.
        if($path==='/api/v5/collector/claim'&&$method==='POST'){self::releaseSession();if(!Security::checkCollectorToken())Response::json(['ok'=>false,'error'=>'collector_token_invalid'],403);$limit=max(1,min(2,(int)($_POST['limit']??2)));$collector=new CollectorService();$tasks=$collector->claimDue($limit,'api');Response::json(['ok'=>true,'tasks'=>$tasks,'due'=>$collector->dueCount(),'time'=>date(DATE_ATOM)]);}
        if($path==='/api/v5/collector/run'&&$method==='POST'){self::releaseSession();if(!Security::checkCollectorToken())Response::json(['ok'=>false,'error'=>'collector_token_invalid'],403);$body=self::input();Response::json((new CollectorService())->runClaim((string)($body['code']??''),(string)($body['lease_token']??''),'api'));}

        // Public pages.
        // Read-only calculator uses current country market price through the existing API.
        if(preg_match('#^/(ar|en)/markets/calculator$#',$path,$m)){$lang=$m[1];$url=rtrim(Config::get('APP_URL',''),'/').'/'.$lang.'/markets/calculator';$seo=(new SeoService())->get('calculator',$lang,['title'=>$lang==='ar'?'حاسبة أسعار الذهب والفضة':'Gold & Silver Value Calculator','description'=>$lang==='ar'?'حساب قيمة الذهب والفضة وفق الوزن والعيار وسعر الدولة والمصنعية والضريبة.':'Calculate gold and silver values using local prices, purity, weight, fees and tax.','canonical_url'=>$url]);Response::html(View::render('calculator',['lang'=>$lang,'base'=>$base,'seo'=>$seo]));}
        if(preg_match('#^/(ar|en)/markets$#',$path,$m)){$lang=$m[1];$svc=new OverviewService();$data=$svc->overview();$seo=(new SeoService())->get('markets',$lang,['title'=>$lang==='ar'?'أسعار الذهب والفضة في الدول — تحديث مباشر':'Gold & Silver Prices by Country — Live','description'=>$lang==='ar'?'متابعة أسواق الذهب والفضة في مصر والإمارات والسعودية والولايات المتحدة.':'Live precious metals markets across Egypt, UAE, Saudi Arabia and the United States.','canonical_url'=>rtrim(Config::get('APP_URL',''),'/').'/'.$lang.'/markets']);Response::html(View::render('overview',['lang'=>$lang,'data'=>$data,'base'=>$base,'seo'=>$seo,'refreshToken'=>Security::publicRefreshToken()]));}
        if(preg_match('#^/(ar|en)/markets/comparison$#',$path,$m)){$lang=$m[1];$assetInput=(string)($_GET['asset']??'gold');$asset=in_array($assetInput,['gold','silver'],true)?$assetInput:'gold';$purity=CountryCatalog::normalizePurity($asset,(string)($_GET['purity']??($asset==='silver'?'999':'24')),'EG',true);$hours=max(1,min(720,(int)($_GET['hours']??24)));$data=(new OverviewService())->comparison($asset,$purity,$hours);$seo=(new SeoService())->get('comparison',$lang,['title'=>$lang==='ar'?'مقارنة أسعار المعادن بين الدول':'Precious Metals Country Comparison','description'=>$lang==='ar'?'مقارنة حركة أسعار الذهب والفضة بين الدول ونسب التغير.':'Compare gold and silver performance across countries.','canonical_url'=>rtrim(Config::get('APP_URL',''),'/').'/'.$lang.'/markets/comparison']);Response::html(View::render('comparison',['lang'=>$lang,'data'=>$data,'base'=>$base,'seo'=>$seo,'refreshToken'=>Security::publicRefreshToken()]));}
        if(preg_match('#^/(ar|en)/markets/(gold|silver)$#',$path,$m)){self::marketPage($m[1],'EG',$m[2],$base);}
        if(preg_match('#^/(ar|en)/markets/([a-zA-Z-]+)$#',$path,$m)){$code=CountryCatalog::slugToCode($m[2]);if($code){$lang=$m[1];$data=(new OverviewService())->country($code);$c=$data['country'];$seo=(new SeoService())->get('country:'.$code,$lang,['title'=>($lang==='ar'?'أسعار الذهب والفضة في '.$c['name_ar']:'Gold & Silver Prices in '.$c['name_en']),'description'=>($lang==='ar'?'أسعار المعادن الحالية في '.$c['name_ar'].' مع تحديث مباشر.':'Live precious metals prices in '.$c['name_en'].'.'),'canonical_url'=>rtrim(Config::get('APP_URL',''),'/').'/'.$lang.'/markets/'.$c['slug']]);Response::html(View::render('country',['lang'=>$lang,'data'=>$data,'base'=>$base,'seo'=>$seo,'refreshToken'=>Security::publicRefreshToken()]));}}
        if(preg_match('#^/(ar|en)/markets/([a-zA-Z-]+)/(gold|silver)$#',$path,$m)){$code=CountryCatalog::slugToCode($m[2]);if($code)self::marketPage($m[1],$code,$m[3],$base);}

        // Admin authentication.
        if($path==='/admin/login'){if($method==='POST'){if(!Security::checkCsrf())Response::html(View::render('admin_login',['error'=>'CSRF validation failed','base'=>$base]),419);$ok=(new AdminService())->login((string)($_POST['identifier']??$_POST['email']??''),(string)($_POST['password']??''));if($ok)Response::redirect(($base?:'').'/admin');Response::html(View::render('admin_login',['error'=>'بيانات الدخول غير صحيحة','base'=>$base]),401);}Response::html(View::render('admin_login',['error'=>null,'base'=>$base]));}
        if($path==='/admin/logout'){Security::startSession();session_destroy();Response::redirect(($base?:'').'/admin/login');}
        if(str_starts_with($path,'/admin')){self::admin($path,$method,$base);}
        Response::html('<h1>404</h1>',404);
    }

    private static function marketPage(string $lang,string $country,string $asset,string $base):void
    {
        $c=CountryCatalog::get($country);
        $purity=(string)($_GET['purity']??CountryCatalog::defaultPurity($country,$asset));
        $allowedRanges=['1h','6h','24h','7d','30d'];
        $chartRange=strtolower((string)($_GET['range']??'24h'));
        if(!in_array($chartRange,$allowedRanges,true))$chartRange='24h';
        $chartMode=strtolower((string)($_GET['mode']??'line'));
        if(!in_array($chartMode,['line','candle'],true))$chartMode='line';
        $snapshot=(new SnapshotService())->get($country,$asset,$purity);
        $chartInitial=(new ChartService())->get($country,$asset,$purity,$chartRange);
        $route='market:'.$country.':'.$asset;$name=$lang==='ar'?$c['name_ar']:$c['name_en'];$metal=$asset==='gold'?($lang==='ar'?'الذهب':'Gold'):($lang==='ar'?'الفضة':'Silver');$canonical=$country==='EG'?rtrim(Config::get('APP_URL',''),'/').'/'.$lang.'/markets/'.$asset:rtrim(Config::get('APP_URL',''),'/').'/'.$lang.'/markets/'.$c['slug'].'/'.$asset;$seo=(new SeoService())->get($route,$lang,['title'=>$lang==='ar'?'سعر '.$metal.' اليوم في '.$name:$metal.' Price Today in '.$name,'description'=>$lang==='ar'?'السعر الحالي والرسم والمؤشرات والتوقعات ومصادر السوق.':'Current price, chart, indicators, outlook and market sources.','canonical_url'=>$canonical]);
        Response::html(View::render('market',['lang'=>$lang,'asset'=>$asset,'country'=>$country,'purity'=>$purity,'snapshot'=>$snapshot,'chartInitial'=>$chartInitial,'chartRange'=>$chartRange,'chartMode'=>$chartMode,'base'=>$base,'seo'=>$seo]));
    }

    private static function admin(string $path,string $method,string $base):void
    {
        Security::requireAdmin();$admin=new AdminService();$seo=new SeoService();
        \HM5\Admin\ApiManager::route($path,$method,$base,$admin);
        if($path==='/admin/current-price'){
            if($method==='POST'){
                self::csrf();
                try{
                    $saved=\HM5\Integration\CurrentPriceSettings::save($_POST);
                    $admin->logAction('current_price_settings_update','settings',null,$saved);
                    self::adminRedirect($base,'/admin/current-price','تم حفظ إعدادات شاشة السعر الحالي');
                }catch(\InvalidArgumentException $e){self::adminRedirect($base,'/admin/current-price','',$e->getMessage());}
                catch(\Throwable $e){Logger::error('current_price_settings_failed',['type'=>get_class($e)]);self::adminRedirect($base,'/admin/current-price','','تعذر حفظ إعدادات الشاشة؛ حاول مرة أخرى');}
            }
            if($method==='GET')Response::html(View::render('admin_current_price',['settings'=>\HM5\Integration\CurrentPriceSettings::get(),'base'=>$base]));
            header('Allow: GET, POST');Response::html('<h1>405</h1>',405);
        }
        if($path==='/admin'&&$method==='GET')Response::html(View::render('admin_dashboard',['data'=>$admin->dashboard(),'base'=>$base]));
        if($path==='/admin/markets'&&$method==='GET')Response::html(View::render('admin_markets',['data'=>$admin->marketsPage($_GET),'base'=>$base]));
        if($path==='/admin/countries'&&$method==='GET')Response::html(View::render('admin_countries',['data'=>$admin->countriesPage(),'base'=>$base]));
        if($path==='/admin/gold'&&$method==='GET')Response::html(View::render('admin_asset',['data'=>$admin->assetPage('gold'),'asset'=>'gold','base'=>$base]));
        if($path==='/admin/silver'&&$method==='GET')Response::html(View::render('admin_asset',['data'=>$admin->assetPage('silver'),'asset'=>'silver','base'=>$base]));
        if($path==='/admin/comparison'&&$method==='GET')Response::html(View::render('admin_comparison',['data'=>$admin->comparisonPage(),'base'=>$base]));
        if($path==='/admin/source-tests'&&$method==='GET')Response::html(View::render('admin_source_tests',['data'=>$admin->sourceTestsPage(),'base'=>$base]));
        if($path==='/admin/source-tests/run'&&$method==='POST'){self::csrf();$code=(string)($_POST['code']??'');$r=$admin->testSource($code);$admin->logAction('source_test','source',null,['code'=>$code,'ok'=>$r['ok']??false,'message'=>$r['message']??null]);self::adminRedirect($base,'/admin/source-tests',($r['ok']??false)?'اختبار المصدر نجح: '.($r['message']??'ok'):'',($r['ok']??false)?'':'اختبار المصدر فشل: '.($r['message']??'error'));}
        if($path==='/admin/updates'&&$method==='GET')Response::html(View::render('admin_updates',['data'=>$admin->updatesPage(),'base'=>$base]));
        if($path==='/admin/updates/run'&&$method==='POST'){self::csrf();$runs=$admin->runDueBatch((int)($_POST['limit']??3));$ok=count(array_filter($runs,fn($r)=>(bool)($r['ok']??false)));$admin->logAction('updates_run','collector',null,['count'=>count($runs),'ok'=>$ok]);self::adminRedirect($base,'/admin/updates','تم تنفيذ '.count($runs).' مهمة، الناجح '.$ok);}
        if($path==='/admin/updates/run-all'&&$method==='POST'){self::csrf();$r=$admin->runAllDue();$admin->logAction('updates_drain','collector',null,['attempted'=>$r['attempted']??0,'success'=>$r['success']??0,'failed'=>$r['failed']??0,'remaining_due'=>$r['remaining_due']??0]);self::adminRedirect($base,'/admin/updates','تمت معالجة '.(int)($r['attempted']??0).' مصدر؛ ناجح '.(int)($r['success']??0).'، فشل '.(int)($r['failed']??0).'، المتبقي '.(int)($r['remaining_due']??0));}
        if($path==='/admin/updates/force-all'&&$method==='POST'){self::csrf();$r=$admin->queueAllSourcesNow();$admin->logAction('updates_force_all','collector',null,['marked_due'=>$r['marked_due']??0,'attempted'=>$r['attempted']??0,'remaining_due'=>$r['remaining_due']??0]);self::adminRedirect($base,'/admin/updates','تم إدخال '.(int)($r['marked_due']??0).' مصدر مفعّل إلى طابور التحديث الآن؛ نُفذ '.(int)($r['attempted']??0).' والمتبقي '.(int)($r['remaining_due']??0).' ويكمل المجدول تلقائيًا.');}
        if($path==='/admin/updates/bootstrap'&&$method==='POST'){self::csrf();$r=$admin->bootstrapMarkets();$admin->logAction('markets_bootstrap','market',null,$r);self::adminRedirect($base,'/admin/updates',($r['ok']??false)?'تمت تهيئة الأسعار الأساسية':'','لم تكتمل التهيئة');}
        if($path==='/admin/updates/rebuild'&&$method==='POST'){self::csrf();(new MarketProjector())->rebuildAll();$admin->logAction('markets_rebuild','market');self::adminRedirect($base,'/admin/updates','تمت إعادة بناء أسعار السوق');}
        if($path==='/admin/users'&&$method==='GET'){Response::html(View::render('admin_users',['users'=>$admin->users(),'base'=>$base]));}
        if($path==='/admin/users/save'&&$method==='POST'){self::csrf();try{$id=$admin->saveUser($_POST);$admin->logAction('user_save','admin',$id,['username'=>$_POST['username']??'']);self::adminRedirect($base,'/admin/users','تم حفظ المستخدم');}catch(\Throwable $e){self::adminRedirect($base,'/admin/users','',$e->getMessage());}}
        if($path==='/admin/users/toggle'&&$method==='POST'){self::csrf();try{$id=(int)($_POST['id']??0);$admin->toggleUser($id);$admin->logAction('user_toggle','admin',$id);self::adminRedirect($base,'/admin/users','تم تغيير حالة المستخدم');}catch(\Throwable $e){self::adminRedirect($base,'/admin/users','',$e->getMessage());}}
        if($path==='/admin/users/delete'&&$method==='POST'){self::csrf();try{$id=(int)($_POST['id']??0);$admin->deleteUser($id);$admin->logAction('user_delete','admin',$id);self::adminRedirect($base,'/admin/users','تم حذف المستخدم');}catch(\Throwable $e){self::adminRedirect($base,'/admin/users','',$e->getMessage());}}
        if($path==='/admin/logs'&&$method==='GET')Response::html(View::render('admin_logs',['data'=>$admin->logsPage((int)($_GET['limit']??250)),'base'=>$base]));
        if($path==='/admin/search'&&$method==='GET')Response::html(View::render('admin_search',['data'=>$admin->search((string)($_GET['q']??'')),'base'=>$base]));
        if($path==='/admin/sources'&&$method==='GET'){$edit=(int)($_GET['edit']??0);Response::html(View::render('admin_sources',['sources'=>$admin->sources(),'options'=>$admin->sourceOptions(),'edit'=>$edit?$admin->source($edit):null,'base'=>$base]));}
        if(in_array($path,['/admin/sources','/admin/sources/create','/admin/sources/update'],true)&&$method==='POST'){self::csrf();try{$admin->saveSource($_POST);self::adminRedirect($base,'/admin/sources','تم حفظ المصدر');}catch(\Throwable $e){self::adminRedirect($base,'/admin/sources','',$e->getMessage());}}
        if($path==='/admin/sources/save'&&$method==='POST'){self::csrf();try{$admin->saveSource($_POST);self::adminRedirect($base,'/admin/sources','تم حفظ المصدر');}catch(\Throwable $e){self::adminRedirect($base,'/admin/sources','', $e->getMessage());}}
        if($path==='/admin/sources/test'&&$method==='POST'){self::csrf();$code=(string)($_POST['code']??'');$r=$admin->testSource($code);$admin->logAction('source_test','source',null,['code'=>$code,'ok'=>$r['ok']??false]);self::adminRedirect($base,'/admin/sources',($r['ok']??false)?'اختبار المصدر نجح: '.($r['message']??'ok'):'اختبار المصدر فشل: '.($r['message']??'error'));}
        if($path==='/admin/sources/toggle'&&$method==='POST'){self::csrf();$admin->toggleSource((int)($_POST['id']??0));self::adminRedirect($base,'/admin/sources','تم تغيير حالة المصدر');}
        if($path==='/admin/sources/delete'&&$method==='POST'){self::csrf();$admin->deleteSource((int)($_POST['id']??0));self::adminRedirect($base,'/admin/sources','تم حذف المصدر');}
        if($path==='/admin/analytics'&&$method==='GET'){Response::html(View::render('admin_analytics',['data'=>(new AnalyticsService())->summary((int)($_GET['days']??30)),'base'=>$base]));}
        if($path==='/admin/analytics/live'&&$method==='GET'){Response::json(array_merge(['ok'=>true],(new AnalyticsService())->summary(1)));}
        if($path==='/admin/seo'&&$method==='GET'){$intelligence=new SeoIntelligenceService();$intelligence->syncIfDue();\HM5\Admin\SeoOptimizer::runIfDue();Response::html(View::render('admin_seo',['optimizer'=>\HM5\Admin\SeoOptimizer::snapshot(),'rows'=>$seo->all(),'routes'=>$seo->routeOptions(),'keywordInsights'=>$intelligence->keywords(),'trafficInsights'=>$intelligence->traffic(),'recommendations'=>$intelligence->recommendations(),'risingQueries'=>$intelligence->risingQueries(),'base'=>$base]));}
        if($path==='/admin/seo/optimize'&&$method==='POST'){self::csrf();$result=\HM5\Admin\SeoOptimizer::runIfDue(true);$admin->logAction('seo_optimize','seo',null,$result);self::adminRedirect($base,'/admin/seo',($result['status']??'')==='ok'?'اكتمل التحسين: '.$result['changed'].' تغيير':'',($result['status']??'')==='ok'?'':'المحرك متوقف أو مشغول أو تعذر التشغيل');}
        if($path==='/admin/seo/keywords/import'&&$method==='POST'){self::csrf();try{$summary=(new SeoIntelligenceService())->importCsv($_FILES['keywords_csv']??[]);\HM5\Admin\SeoOptimizer::runIfDue(true);$admin->logAction('seo_keywords_import','seo',null,$summary);self::adminRedirect($base,'/admin/seo','تم الاستيراد: '.$summary['imported'].' عبارة بحث');}catch(\Throwable $e){self::adminRedirect($base,'/admin/seo','',$e->getMessage());}}
        if($path==='/admin/seo/keywords/sync'&&$method==='POST'){self::csrf();try{$summary=(new SeoIntelligenceService())->syncGsc();\HM5\Admin\SeoOptimizer::runIfDue(true);$admin->logAction('seo_keywords_sync','seo',null,$summary);self::adminRedirect($base,'/admin/seo','اكتملت المزامنة: '.$summary['imported'].' نتيجة بحث');}catch(\Throwable $e){self::adminRedirect($base,'/admin/seo','',$e->getMessage());}}
        if($path==='/admin/seo/save'&&$method==='POST'){self::csrf();try{$seo->save($_POST);self::adminRedirect($base,'/admin/seo','تم حفظ SEO');}catch(\Throwable $e){self::adminRedirect($base,'/admin/seo','',$e->getMessage());}}
        if($path==='/admin/seo/page'&&$method==='POST'){self::csrf();try{$seo->save($_POST);self::adminRedirect($base,'/admin/seo','تم حفظ SEO');}catch(\Throwable $e){self::adminRedirect($base,'/admin/seo','',$e->getMessage());}}
        if($path==='/admin/seo/settings'&&$method==='POST'){self::csrf();$admin->saveSettings($_POST);self::adminRedirect($base,'/admin/seo','تم حفظ إعدادات SEO');}
        if($path==='/admin/ads'&&$method==='GET'){$ads=new AdService();Response::html(View::render('admin_ads',['ads'=>$ads->all(),'bookings'=>$ads->bookings(),'adSummary'=>$ads->summary(),'base'=>$base]));}
        if($path==='/admin/ads/save'&&$method==='POST'){self::csrf();try{(new AdService())->save($_POST);$admin->logAction('ad_save','ad',(int)($_POST['id']??0));self::adminRedirect($base,'/admin/ads','تم حفظ الإعلان');}catch(\Throwable $e){self::adminRedirect($base,'/admin/ads','',$e->getMessage());}}
        if($path==='/admin/ads/status'&&$method==='POST'){self::csrf();try{(new AdService())->status((int)($_POST['id']??0),(string)($_POST['action']??''));$admin->logAction('ad_status','ad',(int)($_POST['id']??0),['action'=>$_POST['action']??'']);self::adminRedirect($base,'/admin/ads','تم تحديث الإعلان');}catch(\Throwable $e){self::adminRedirect($base,'/admin/ads','',$e->getMessage());}}
        if($path==='/admin/ads/bookings/save'&&$method==='POST'){self::csrf();try{(new AdService())->bookingSave($_POST);$admin->logAction('ad_booking_save','ad_booking',(int)($_POST['id']??0));self::adminRedirect($base,'/admin/ads','تم حفظ الحجز');}catch(\Throwable $e){self::adminRedirect($base,'/admin/ads','',$e->getMessage());}}
        if($path==='/admin/settings'){if($method==='POST'){self::csrf();try{$admin->saveSettings($_POST);$admin->logAction('settings_update','settings');self::adminRedirect($base,'/admin/settings','تم حفظ الإعدادات');}catch(\Throwable $e){self::adminRedirect($base,'/admin/settings','',$e->getMessage());}}Response::html(View::render('admin_settings',['settings'=>$admin->settings(),'base'=>$base]));}
        if($path==='/admin/system'&&$method==='GET')Response::html(View::render('admin_system',['health'=>$admin->systemHealth(),'base'=>$base]));
        if($path==='/admin/refresh'&&$method==='POST'){self::csrf();$r=(new CollectorService())->runNextDue('admin_compat');self::adminRedirect($base,'/admin',($r['idle']??false)?'لا توجد مصادر مستحقة الآن':(($r['ok']??false)?'تم تحديث '.$r['code']:'فشل '.$r['code'].': '.($r['message']??'')));}
        if($path==='/admin/system/refresh'&&$method==='POST'){self::csrf();$r=(new CollectorService())->runNextDue('admin');self::adminRedirect($base,'/admin/system',($r['idle']??false)?'لا توجد مصادر مستحقة الآن':(($r['ok']??false)?'تم تحديث '.$r['code']:'فشل '.$r['code'].': '.($r['message']??'')));}
        if($path==='/admin/system/bootstrap'&&$method==='POST'){self::csrf();$r=$admin->bootstrapMarkets();self::adminRedirect($base,'/admin/system',($r['ok']??false)?'تمت تهيئة الأسعار الأساسية: '.(string)($r['market_rows']??0).' صف سوق':'لم تكتمل التهيئة. اختبر Gold-API.com وOpenER من صفحة المصادر.');}
        if($path==='/admin/system/rebuild'&&$method==='POST'){self::csrf();(new MarketProjector())->rebuildAll();self::adminRedirect($base,'/admin/system','تمت إعادة بناء أسعار السوق من القراءات الحالية');}
        if($path==='/admin/system/timeseries'&&$method==='POST'){self::csrf();$r=$admin->recoverTimeSeries();self::adminRedirect($base,'/admin/system',($r['ok']??false)?'تمت استعادة الرسم والمؤشرات: '.(string)($r['written']??0).' نقطة تاريخية / '.(string)($r['recalculated']??0).' مؤشر':'تعذر الاسترجاع: تأكد من وجود Yahoo global history ثم أعد المحاولة');}
        if($path==='/admin/system/optimize'&&$method==='POST'){self::csrf();$n=count($admin->optimize());self::adminRedirect($base,'/admin/system','تم تحسين '.$n.' جدول');}
        if($path==='/admin/system/cache'&&$method==='POST'){self::csrf();$n=$admin->clearCache();self::adminRedirect($base,'/admin/system','تم حذف '.$n.' ملف Cache');}
        if($path==='/admin/system/logs/clear'&&$method==='POST'){self::csrf();$r=[];foreach(['hm5_source_runs','hm5_update_runs','hm5_update_steps','hm5_page_refresh_logs','hm5_analytics_events','hm5_admin_logs'] as $table)$r[$table]=MaintenanceService::pruneTable($table,true);$admin->logAction('maintenance_logs_clean','system',null,$r);self::adminRedirect($base,'/admin/system','تم تنظيف أقدم السجلات مع الاحتفاظ بالسجلات الحديثة');}
        if($path==='/admin/system/sessions/clean'&&$method==='POST'){self::csrf();$r=MaintenanceService::cleanSessions(true);$admin->logAction('maintenance_sessions_clean','system',null,$r);self::adminRedirect($base,'/admin/system','تم تنظيف جلسات الإدارة المنتهية والأقدم');}
        if($path==='/admin/account/password'&&$method==='POST'){self::csrf();try{$account=$admin->account();$payload=['username'=>$account['username']??'admin','email'=>$account['email']??Config::get('ADMIN_EMAIL','admin@example.com'),'new_password'=>(string)($_POST['new_password']??$_POST['password']??'')];$admin->updateAccount($payload);self::adminRedirect($base,'/admin/account','تم تغيير كلمة المرور');}catch(\Throwable $e){self::adminRedirect($base,'/admin/account','',$e->getMessage());}}
        if($path==='/admin/account'){if($method==='POST'){self::csrf();try{$admin->updateAccount($_POST);self::adminRedirect($base,'/admin/account','تم تحديث الحساب');}catch(\Throwable $e){self::adminRedirect($base,'/admin/account','',$e->getMessage());}}Response::html(View::render('admin_account',['account'=>$admin->account(),'base'=>$base]));}
        Response::html('<h1>404 Admin</h1>',404);
    }

    private static function liveStatusPayload():array
    {
        $pdo=Db::pdo();$collector=new CollectorService();$schedule=$collector->scheduleStats();return ['ok'=>true,'version'=>Config::version(),'revision'=>(int)($pdo->query("SELECT meta_value FROM hm5_meta WHERE meta_key='market_revision'")->fetchColumn()?:1),'chart_revision'=>(int)($pdo->query("SELECT meta_value FROM hm5_meta WHERE meta_key='chart_revision'")->fetchColumn()?:1),'due'=>$schedule['due'],'schedule'=>$schedule,'last_success_at'=>$schedule['last_success_at']??null,'time'=>date(DATE_ATOM)];
    }

    private static function csrf():void{if(!Security::checkCsrf())Response::html('<h1>419 CSRF</h1>',419);}
    private static function adminRedirect(string $base,string $path,string $message='',string $error=''):void{$q=[];if($message!=='')$q['message']=$message;if($error!=='')$q['error']=$error;Response::redirect(($base?:'').$path.($q?'?'.http_build_query($q):''));}
    private static function input():array{$raw=file_get_contents('php://input')?:'';$j=json_decode($raw,true);return is_array($j)?$j:$_POST;}
    private static function releaseSession():void{if(session_status()===PHP_SESSION_ACTIVE)session_write_close();}
    private static function sitemap():void
    {
        header('Content-Type: application/xml; charset=utf-8');
        $seo=new SeoService();$overrides=[];
        foreach($seo->all() as $row)$overrides[$row['route_key'].'|'.$row['locale']]=\HM5\Admin\SeoRoutes::indexable((string)($row['robots']??'index,follow'));
        $esc=static fn(string $v)=>htmlspecialchars($v,ENT_XML1|ENT_QUOTES,'UTF-8');
        echo '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">'."\n";
        foreach($seo->routeOptions() as $route=>$label){
            $urls=[];
            foreach(['ar','en'] as $lang)if($overrides[$route.'|'.$lang]??true)$urls[$lang]=\HM5\Admin\SeoRoutes::url($route,$lang);
            foreach($urls as $canonical){
                if(!$canonical)continue;echo '<url><loc>'.$esc($canonical).'</loc>';
                foreach($urls as $lang=>$alt)if($alt)echo '<xhtml:link rel="alternate" hreflang="'.$lang.'" href="'.$esc($alt).'" />';
                if(isset($urls['ar']))echo '<xhtml:link rel="alternate" hreflang="x-default" href="'.$esc($urls['ar']).'" />';
                echo '</url>'."\n";
            }
        }
        echo '</urlset>';exit;
    }
    private static function setupError(\Throwable $e):void
    {
        Logger::error('schema_setup',['message'=>$e->getMessage()]);$debug=Config::bool('APP_DEBUG',false);$name=htmlspecialchars(Config::get('APP_NAME','Precious Metals Intelligence Center'),ENT_QUOTES,'UTF-8');$msg=$debug?htmlspecialchars($e->getMessage(),ENT_QUOTES,'UTF-8'):'قاعدة البيانات تحتاج ترقية للإصدار الحالي. شغّل migrate.php مرة واحدة ثم افتح health.php للتحقق.';$html='<!doctype html><html lang="ar" dir="rtl"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.$name.'</title><style>body{font-family:system-ui;background:#f5f6f8;padding:40px;color:#17202a}.box{max-width:760px;margin:auto;background:#fff;padding:32px;border-radius:18px;box-shadow:0 10px 40px #0001}code{direction:ltr;display:block;background:#111827;color:#f9fafb;padding:16px;border-radius:10px}</style><div class="box"><h1>'.$name.'</h1><p>'.$msg.'</p><p>النسخة تستخدم جداول <b>hm5_</b> مستقلة عن الإصدارات القديمة.</p><code>/metals/migrate.php?token=CRON_TOKEN</code><br><code>/metals/health.php</code></div></html>';Response::html($html,503);
    }
}
