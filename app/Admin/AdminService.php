<?php
declare(strict_types=1);
namespace HM5\Admin;

use HM5\Core\{Config,Db,Security,UpdateAuditService};
use HM5\Analytics\AnalyticsService;
use HM5\Market\{AdapterFactory,CollectorService,CountryCatalog,DataQualityService,TimeSeriesService};

final class AdminService
{
    public function login(string $identifier,string $password):bool
    {
        $identifier=trim($identifier);$pdo=Db::pdo();$guardHash=hash('sha256',strtolower($identifier).'|'.Security::clientIp().'|'.Config::appKey());
        $g=$pdo->prepare('SELECT failures,locked_until FROM hm5_login_guard WHERE guard_hash=? LIMIT 1');$g->execute([$guardHash]);$guard=$g->fetch();if($guard&&!empty($guard['locked_until'])&&strtotime((string)$guard['locked_until'])>time())return false;
        $st=$pdo->prepare('SELECT * FROM hm5_admins WHERE (email=? OR username=?) AND is_active=1 LIMIT 1');$st->execute([$identifier,$identifier]);$u=$st->fetch();
        if(!$u||!password_verify($password,(string)$u['password_hash'])){$this->recordLoginFailure($guardHash);return false;}
        $pdo->prepare('DELETE FROM hm5_login_guard WHERE guard_hash=?')->execute([$guardHash]);Security::startSession();session_regenerate_id(true);$_SESSION['admin']=true;$_SESSION['admin_id']=(int)$u['id'];$_SESSION['csrf']=bin2hex(random_bytes(24));$pdo->prepare('UPDATE hm5_admins SET last_login_at=NOW(),updated_at=NOW() WHERE id=?')->execute([(int)$u['id']]);return true;
    }
    private function recordLoginFailure(string $guardHash):void
    {
        $max=max(3,min(12,Config::int('ADMIN_LOGIN_MAX_FAILURES',5)));$lock=max(60,min(3600,Config::int('ADMIN_LOGIN_LOCK_SECONDS',900)));$pdo=Db::pdo();
        $st=$pdo->prepare("INSERT INTO hm5_login_guard(guard_hash,failures,first_fail_at,last_fail_at,locked_until,updated_at) VALUES(?,1,NOW(),NOW(),NULL,NOW()) ON DUPLICATE KEY UPDATE failures=IF(first_fail_at<DATE_SUB(NOW(),INTERVAL 30 MINUTE),1,failures+1),first_fail_at=IF(first_fail_at<DATE_SUB(NOW(),INTERVAL 30 MINUTE),NOW(),first_fail_at),last_fail_at=NOW(),updated_at=NOW()");$st->execute([$guardHash]);
        $q=$pdo->prepare('SELECT failures FROM hm5_login_guard WHERE guard_hash=?');$q->execute([$guardHash]);if((int)$q->fetchColumn()>=$max)$pdo->prepare("UPDATE hm5_login_guard SET locked_until=DATE_ADD(NOW(),INTERVAL {$lock} SECOND),updated_at=NOW() WHERE guard_hash=?")->execute([$guardHash]);
    }
    public function dashboard():array
    {
        $pdo=Db::pdo();$analytics=(new AnalyticsService())->dashboard();
        $avgMs=(float)($pdo->query("SELECT AVG(last_duration_ms) FROM hm5_sources WHERE is_deleted=0 AND is_enabled=1 AND last_duration_ms IS NOT NULL")->fetchColumn()?:0);
        $sourceRows=$pdo->query("SELECT id,code,name_ar,name_en,country_code,asset,market_scope,price_category,status,health_class,is_enabled,refresh_seconds,last_success_at,last_attempt_at,last_http_code,last_duration_ms,last_message,consecutive_failures FROM hm5_sources WHERE is_deleted=0 ORDER BY CASE WHEN is_enabled=1 THEN 0 ELSE 1 END, CASE status WHEN 'error' THEN 0 WHEN 'blocked' THEN 1 WHEN 'new' THEN 2 ELSE 3 END, priority,id LIMIT 18")->fetchAll();$dq=new DataQualityService();$sourceRows=array_map(fn($r)=>$dq->sourceHealth($r),$sourceRows);
        $marketRows=$pdo->query("SELECT country_code,asset,purity,currency,sell,buy,change_percent,confidence,basis,updated_at FROM hm5_market_current WHERE country_code<>'GL' ORDER BY country_code,asset,CAST(purity AS UNSIGNED) DESC LIMIT 80")->fetchAll();
        $countryMarkets=[];foreach($marketRows as $r){$cc=(string)$r['country_code'];$a=(string)$r['asset'];if(!isset($countryMarkets[$cc][$a])||in_array((string)$r['purity'],['24','21','999'],true))$countryMarkets[$cc][$a]=$r;}
        $health=$this->systemHealth();$schedule=(new CollectorService())->scheduleStats();
        return [
            'sources'=>(int)$pdo->query('SELECT COUNT(*) FROM hm5_sources WHERE is_deleted=0')->fetchColumn(),
            'enabled'=>(int)$pdo->query('SELECT COUNT(*) FROM hm5_sources WHERE is_deleted=0 AND is_enabled=1')->fetchColumn(),
            'ok'=>(int)$pdo->query("SELECT COUNT(*) FROM hm5_sources WHERE is_deleted=0 AND status='ok'")->fetchColumn(),
            'errors'=>(int)$pdo->query("SELECT COUNT(*) FROM hm5_sources WHERE is_deleted=0 AND status IN ('error','blocked')")->fetchColumn(),
            'new'=>(int)$pdo->query("SELECT COUNT(*) FROM hm5_sources WHERE is_deleted=0 AND status='new'")->fetchColumn(),
            'last_success'=>$pdo->query('SELECT MAX(last_success_at) FROM hm5_sources')->fetchColumn(),
            'candles'=>(int)$pdo->query('SELECT COUNT(*) FROM hm5_candles')->fetchColumn(),
            'markets'=>(int)$pdo->query("SELECT COUNT(*) FROM hm5_market_current WHERE country_code<>'GL'")->fetchColumn(),
            'countries'=>(int)$pdo->query("SELECT COUNT(DISTINCT country_code) FROM hm5_market_current WHERE country_code<>'GL'")->fetchColumn(),
            'avg_response_ms'=>$avgMs,
            'revision'=>(int)$pdo->query("SELECT meta_value FROM hm5_meta WHERE meta_key='market_revision'")->fetchColumn(),
            'analytics'=>$analytics,
            'source_rows'=>$sourceRows,
            'country_markets'=>$countryMarkets,
            'health'=>$health,
            'schedule'=>$schedule,
            'recent_runs'=>$pdo->query('SELECT r.*,s.code,s.name_ar FROM hm5_source_runs r JOIN hm5_sources s ON s.id=r.source_id ORDER BY r.id DESC LIMIT 12')->fetchAll()
        ];
    }
    public function sources():array{$rows=Db::pdo()->query('SELECT * FROM hm5_sources WHERE is_deleted=0 ORDER BY CASE WHEN country_code IS NULL THEN 1 ELSE 0 END,country_code,asset,priority,id')->fetchAll();$dq=new DataQualityService();return array_map(fn($r)=>$dq->sourceHealth($r),$rows);}
    public function sourceOptions():array{return ['adapters'=>AdapterFactory::options(),'countries'=>CountryCatalog::all(),'scopes'=>['local','global','fx','mixed'],'price_categories'=>['metal_local'=>'سعر معدن محلي','metal_global'=>'سعر معدن عالمي','currency_official'=>'سعر عملة رسمي','currency_market'=>'سعر عملة سوقي','mixed'=>'مختلط'],'assets'=>['gold','silver']];}
    public function saveSource(array $in):int
    {
        $id=(int)($in['id']??0);$code=substr(preg_replace('/[^a-z0-9_\-]/','',strtolower((string)($in['code']??'')))?:'',0,80);$nameAr=trim((string)($in['name_ar']??''));$nameEn=trim((string)($in['name_en']??''));$adapter=(string)($in['adapter']??'');$url=trim((string)($in['source_url']??''));$scope=in_array(($in['market_scope']??''),['local','global','fx','mixed'],true)?(string)$in['market_scope']:'local';$priceCategory=in_array(($in['price_category']??''),['metal_local','metal_global','currency_official','currency_market','mixed'],true)?(string)$in['price_category']:($scope==='fx'?'currency_market':($scope==='global'?'metal_global':($scope==='mixed'?'mixed':'metal_local')));$country=strtoupper(trim((string)($in['country_code']??'')));$country=CountryCatalog::valid($country)?$country:null;$asset=in_array(($in['asset']??''),['gold','silver'],true)?(string)$in['asset']:null;$enabled=isset($in['is_enabled'])?1:0;$refresh=max(30,min(86400,(int)($in['refresh_seconds']??60)));$timeout=max(3,min(30,(int)($in['timeout_seconds']??Config::int('REQUEST_TIMEOUT_SECONDS',12))));$weight=max(0,min(10,(float)($in['weight']??1)));$priority=max(1,min(999,(int)($in['priority']??100)));
        $configJson=trim((string)($in['config_json']??''));if($configJson!==''){json_decode($configJson,true);if(json_last_error()!==JSON_ERROR_NONE)throw new \InvalidArgumentException('config_json غير صالح');}
        if($code===''||$nameAr===''||$nameEn===''||$url===''||!filter_var($url,FILTER_VALIDATE_URL))throw new \InvalidArgumentException('بيانات المصدر غير مكتملة أو الرابط غير صالح');AdapterFactory::make($adapter);
        if($adapter==='generic'&&$configJson==='')throw new \InvalidArgumentException('المصدر Generic يحتاج config_json يحدد طريقة استخراج السعر');
        $pdo=Db::pdo();$cfg=$configJson!==''?$configJson:null;
        if($id>0){$st=$pdo->prepare("UPDATE hm5_sources SET code=?,name_ar=?,name_en=?,adapter=?,source_url=?,config_json=?,market_scope=?,price_category=?,country_code=?,asset=?,refresh_seconds=?,timeout_seconds=?,weight=?,priority=?,is_enabled=?,status=IF(?=1,IF(status='disabled','new',status),'disabled'),health_class=IF(?=1,IF(health_class='disabled','new',health_class),'disabled'),next_due_at=IF(?=1,NOW(),next_due_at),updated_at=NOW() WHERE id=?");$st->execute([$code,$nameAr,$nameEn,$adapter,$url,$cfg,$scope,$priceCategory,$country,$asset,$refresh,$timeout,$weight,$priority,$enabled,$enabled,$enabled,$enabled,$id]);return $id;}
        $status=$enabled?'new':'disabled';$find=$pdo->prepare('SELECT id FROM hm5_sources WHERE code=? AND is_deleted=1 LIMIT 1');$find->execute([$code]);$deletedId=(int)($find->fetchColumn()?:0);if($deletedId>0){$st=$pdo->prepare("UPDATE hm5_sources SET name_ar=?,name_en=?,adapter=?,source_url=?,config_json=?,market_scope=?,price_category=?,country_code=?,asset=?,weight=?,priority=?,refresh_seconds=?,timeout_seconds=?,is_enabled=?,is_deleted=0,status=?,health_class=?,next_due_at=NOW(),updated_at=NOW() WHERE id=?");$st->execute([$nameAr,$nameEn,$adapter,$url,$cfg,$scope,$priceCategory,$country,$asset,$weight,$priority,$refresh,$timeout,$enabled,$status,$status,$deletedId]);return $deletedId;}
        $st=$pdo->prepare("INSERT INTO hm5_sources(code,name_ar,name_en,adapter,source_url,config_json,market_scope,price_category,country_code,asset,weight,priority,refresh_seconds,timeout_seconds,is_enabled,status,health_class,next_due_at,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,NOW(),NOW(),NOW())");$st->execute([$code,$nameAr,$nameEn,$adapter,$url,$cfg,$scope,$priceCategory,$country,$asset,$weight,$priority,$refresh,$timeout,$enabled,$status,$status]);return (int)$pdo->lastInsertId();
    }
    public function toggleSource(int $id):void{if($id<=0)return;Db::pdo()->prepare("UPDATE hm5_sources SET is_enabled=1-is_enabled,status=IF(is_enabled=1,'new','disabled'),health_class=IF(is_enabled=1,'new','disabled'),next_due_at=IF(is_enabled=1,NOW(),next_due_at),lease_token=NULL,lease_until=NULL,updated_at=NOW() WHERE id=?")->execute([$id]);}
    public function deleteSource(int $id):void{if($id<=0)return;Db::pdo()->prepare("UPDATE hm5_sources SET is_deleted=1,is_enabled=0,status='disabled',health_class='disabled',lease_token=NULL,lease_until=NULL,updated_at=NOW() WHERE id=?")->execute([$id]);}
    public function testSource(string $code):array{return (new CollectorService())->force($code,'admin_test');}
    public function bootstrapMarkets():array{return (new CollectorService())->bootstrapOverview(Config::int('PUBLIC_BOOTSTRAP_OVERVIEW_BUDGET_SECONDS',12));}
    public function recoverTimeSeries():array{return (new TimeSeriesService())->recoverAll();}
    public function settings():array{$rows=Db::pdo()->query('SELECT setting_key,setting_value FROM hm5_settings ORDER BY setting_key')->fetchAll();$out=[];foreach($rows as $r)$out[$r['setting_key']]=$r['setting_value'];return $out;}
    public function saveSettings(array $in):void
    {
        $allowed=['media_image_quality','seo_intelligence_enabled','seo_gsc_auto_sync','seo_auto_enabled','seo_organization_name','seo_site_name_ar','seo_site_name_en','company_trade_name','company_email','company_phone','company_whatsapp','company_website','company_address_ar','company_address_en','company_city','company_country','company_tax_id','company_registration','company_facebook','company_linkedin','maintenance_sessions_limit','maintenance_analytics_limit','maintenance_source_runs_limit','maintenance_update_runs_limit','maintenance_update_steps_limit','maintenance_page_refresh_limit','maintenance_admin_logs_limit'];
        $values=[];
        foreach($allowed as $key){
            if(!array_key_exists($key,$in))continue;
            if(!is_scalar($in[$key]))throw new \InvalidArgumentException('صيغة الإعداد غير صحيحة');
            $value=trim((string)$in[$key]);
            if($key==='media_image_quality'){
                if(!preg_match('/^[0-9]+$/',$value)||(int)$value<55||(int)$value>90)throw new \InvalidArgumentException('مستوى جودة الصور يجب أن يكون بين 55 و90');
            }
            if(str_starts_with($key,'maintenance_')){
                if(!preg_match('/^[0-9]+$/',$value))throw new \InvalidArgumentException('حد السجلات يجب أن يكون رقمًا موجبًا');
                $value=(string)max(100,min(1000000,(int)$value));
            }
            if(in_array($key,['company_website','company_facebook','company_linkedin'],true)&&$value!==''&&(!filter_var($value,FILTER_VALIDATE_URL)||strtolower((string)parse_url($value,PHP_URL_SCHEME))!=='https'))throw new \InvalidArgumentException('روابط المؤسسة يجب أن تبدأ بـ HTTPS');
            if($key==='company_email'&&$value!==''&&!filter_var($value,FILTER_VALIDATE_EMAIL))throw new \InvalidArgumentException('عنوان البريد غير صحيح');
            $values[$key]=substr($value,0,500);
        }
        // Validate the image before committing settings to avoid a partially updated form.
        if(!empty($_FILES['brand_logo']['name'])){
            $values['brand_logo_path']=(new BrandService())->upload($_FILES['brand_logo']);
            $values['brand_logo_revision']=bin2hex(random_bytes(8));
        }
        $pdo=Db::pdo();$pdo->beginTransaction();
        try{
            $st=$pdo->prepare("INSERT INTO hm5_settings(setting_key,setting_value,updated_at) VALUES(?,?,NOW()) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_at=NOW()");
            foreach($values as $key=>$value)$st->execute([$key,$value]);
            $pdo->commit();
        }catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
        \HM5\Core\SiteSettings::invalidate();
    }
    public function account():array{Security::startSession();$id=(int)($_SESSION['admin_id']??0);$st=Db::pdo()->prepare('SELECT id,username,email,last_login_at,created_at FROM hm5_admins WHERE id=? LIMIT 1');$st->execute([$id]);return $st->fetch()?:[];}
    public function updateAccount(array $in):void
    {
        Security::startSession();$id=(int)($_SESSION['admin_id']??0);$username=trim((string)($in['username']??''));$email=trim((string)($in['email']??''));if($id<=0||$username===''||!filter_var($email,FILTER_VALIDATE_EMAIL))throw new \InvalidArgumentException('بيانات الحساب غير صالحة');$pdo=Db::pdo();$pdo->prepare('UPDATE hm5_admins SET username=?,email=?,updated_at=NOW() WHERE id=?')->execute([$username,$email,$id]);$new=(string)($in['new_password']??'');if($new!==''){if(strlen($new)<8)throw new \InvalidArgumentException('كلمة المرور الجديدة يجب ألا تقل عن 8 أحرف');$pdo->prepare('UPDATE hm5_admins SET password_hash=?,updated_at=NOW() WHERE id=?')->execute([password_hash($new,PASSWORD_DEFAULT),$id]);}}
    public function systemHealth():array
    {
        $pdo=Db::pdo();$collector=new CollectorService();$schedule=$collector->scheduleStats();$dbSize=null;try{$db=Config::get('DB_DATABASE','');$st=$pdo->prepare('SELECT ROUND(SUM(data_length+index_length)/1024/1024,2) FROM information_schema.TABLES WHERE table_schema=?');$st->execute([$db]);$dbSize=$st->fetchColumn();}catch(\Throwable){}
        $meta=[];foreach($pdo->query("SELECT meta_key,meta_value FROM hm5_meta WHERE meta_key IN ('schema_version','build_version')")->fetchAll() as $m)$meta[$m['meta_key']]=$m['meta_value'];$fileVersion=trim((string)@file_get_contents(Config::root().'/VERSION'));$deployMarker=is_file(Config::root().'/storage/cache/build-'.Config::version().'.ready');$classes=[];foreach($pdo->query("SELECT CASE WHEN status='ok' AND last_success_at IS NOT NULL AND TIMESTAMPDIFF(SECOND,last_success_at,NOW())>refresh_seconds*3 THEN 'stale' ELSE health_class END health_class,COUNT(*) c FROM hm5_sources WHERE is_deleted=0 AND is_enabled=1 GROUP BY CASE WHEN status='ok' AND last_success_at IS NOT NULL AND TIMESTAMPDIFF(SECOND,last_success_at,NOW())>refresh_seconds*3 THEN 'stale' ELSE health_class END")->fetchAll() as $r)$classes[(string)$r['health_class']]=(int)$r['c'];
        return ['version'=>Config::version(),'php'=>PHP_VERSION,'timezone'=>date_default_timezone_get(),'extensions'=>['http_transport'=>function_exists('curl_init')||(bool)ini_get('allow_url_fopen'),'curl'=>extension_loaded('curl'),'pdo_mysql'=>extension_loaded('pdo_mysql'),'json'=>extension_loaded('json'),'openssl'=>extension_loaded('openssl')],'build'=>['file'=>$fileVersion,'schema'=>$meta['schema_version']??null,'db_build'=>$meta['build_version']??null,'consistent'=>$fileVersion===Config::version()&&($meta['schema_version']??'')===Config::version()&&($meta['build_version']??$meta['schema_version']??'')===Config::version(),'deploy_finalized'=>$deployMarker],'db_size_mb'=>$dbSize,'database_time'=>$pdo->query('SELECT NOW()')->fetchColumn(),'sources'=>(int)$pdo->query('SELECT COUNT(*) FROM hm5_sources WHERE is_deleted=0')->fetchColumn(),'enabled_sources'=>(int)($schedule['total_enabled']??0),'source_health_classes'=>$classes,'last_success'=>$schedule['last_success_at']??null,'due'=>(int)($schedule['due']??0),'schedule'=>$schedule,'market_rows'=>(int)$pdo->query('SELECT COUNT(*) FROM hm5_market_current')->fetchColumn(),'local_rows'=>(int)$pdo->query("SELECT COUNT(*) FROM hm5_market_current WHERE country_code<>'GL' AND basis='local_consensus'")->fetchColumn(),'fallback_rows'=>(int)$pdo->query("SELECT COUNT(*) FROM hm5_market_current WHERE country_code<>'GL' AND basis='global_theoretical_fallback'")->fetchColumn(),'fx_rows'=>(int)$pdo->query('SELECT COUNT(*) FROM hm5_fx_current')->fetchColumn(),'candle_rows'=>(int)$pdo->query('SELECT COUNT(*) FROM hm5_candles')->fetchColumn(),'timeseries'=>(new TimeSeriesService())->stats(),'external_cron'=>['recommended_seconds'=>Config::int('EXTERNAL_CRON_RECOMMENDED_SECONDS',60),'parallel_lanes'=>max(1,min(3,Config::int('PUBLIC_SCHEDULER_CONCURRENCY',3)))],'update_log_counts'=>UpdateAuditService::counts(),'last_data_update_at'=>UpdateAuditService::latestDataUpdateAt(),'logs_writable'=>is_writable(Config::root().'/storage/logs'),'cache_writable'=>is_writable(Config::root().'/storage/cache')];
    }
    public function source(int $id):?array
    {
        $st=Db::pdo()->prepare('SELECT * FROM hm5_sources WHERE id=? AND is_deleted=0 LIMIT 1');$st->execute([$id]);$r=$st->fetch();return $r?:null;
    }
    public function optimize():array
    {
        $pdo=Db::pdo();$tables=$pdo->query("SHOW TABLES LIKE 'hm5_%'")->fetchAll(\PDO::FETCH_COLUMN);$done=[];foreach($tables as $t){if(!preg_match('/^hm5_[a-z0-9_]+$/',$t))continue;try{$pdo->exec('OPTIMIZE TABLE `'.$t.'`');$done[]=$t;}catch(\Throwable){}}return $done;
    }
    public function clearCache():int
    {
        $dir=Config::root().'/storage/cache';$n=0;foreach(glob($dir.'/*')?:[] as $f){if(is_file($f)&&!in_array(basename($f),['.gitkeep','.keep'],true)&&!str_starts_with(basename($f),'build-')&&@unlink($f))$n++;}return $n;
    }

    public function marketRows(?string $country=null,?string $asset=null):array
    {
        $sql="SELECT m.*,i.sma20,i.ema20,i.ema50,i.rsi14,i.atr14,i.momentum_15m,i.momentum_60m,i.direction,i.confidence AS indicator_confidence,i.updated_at AS indicators_updated_at FROM hm5_market_current m LEFT JOIN hm5_indicators_current i ON i.country_code=m.country_code AND i.asset=m.asset AND i.purity=m.purity WHERE m.country_code<>'GL'";$args=[];
        if($country!==null&&CountryCatalog::valid($country)){$sql.=' AND m.country_code=?';$args[]=strtoupper($country);}if($asset!==null&&in_array($asset,['gold','silver'],true)){$sql.=' AND m.asset=?';$args[]=$asset;}$sql.=' ORDER BY m.country_code,m.asset,CAST(m.purity AS UNSIGNED) DESC';$st=Db::pdo()->prepare($sql);$st->execute($args);return $st->fetchAll();
    }
    public function marketsPage(array $filters=[]):array
    {
        $country=strtoupper((string)($filters['country']??''));$country=CountryCatalog::valid($country)?$country:null;$asset=(string)($filters['asset']??'');$asset=in_array($asset,['gold','silver'],true)?$asset:null;$rows=$this->marketRows($country,$asset);$pdo=Db::pdo();return ['rows'=>$rows,'filters'=>['country'=>$country,'asset'=>$asset],'countries'=>CountryCatalog::all(),'summary'=>['rows'=>count($rows),'local'=>(int)$pdo->query("SELECT COUNT(*) FROM hm5_market_current WHERE country_code<>'GL' AND basis='local_consensus'")->fetchColumn(),'fallback'=>(int)$pdo->query("SELECT COUNT(*) FROM hm5_market_current WHERE country_code<>'GL' AND basis='global_theoretical_fallback'")->fetchColumn(),'last_update'=>$pdo->query("SELECT MAX(updated_at) FROM hm5_market_current WHERE country_code<>'GL'")->fetchColumn()]];
    }
    public function countriesPage():array
    {
        $pdo=Db::pdo();$out=[];foreach(CountryCatalog::all() as $code=>$c){$st=$pdo->prepare("SELECT COUNT(*) rows_count,SUM(basis='local_consensus') local_rows,SUM(basis='global_theoretical_fallback') fallback_rows,ROUND(AVG(confidence),1) avg_confidence,MAX(updated_at) last_update FROM hm5_market_current WHERE country_code=?");$st->execute([$code]);$m=$st->fetch()?:[];$st=$pdo->prepare("SELECT COUNT(*) total,SUM(is_enabled=1) enabled,SUM(status='ok') ok,SUM(status IN ('error','blocked')) errors,MAX(last_success_at) last_success FROM hm5_sources WHERE is_deleted=0 AND country_code=?");$st->execute([$code]);$src=$st->fetch()?:[];$out[$code]=['country'=>$c,'market'=>$m,'sources'=>$src];}return $out;
    }
    public function assetPage(string $asset):array
    {
        if(!in_array($asset,['gold','silver'],true))$asset='gold';$rows=$this->marketRows(null,$asset);$group=[];foreach($rows as $r)$group[$r['country_code']][]=$r;return ['asset'=>$asset,'rows'=>$rows,'grouped'=>$group,'countries'=>CountryCatalog::all()];
    }
    public function comparisonPage():array
    {
        $pdo=Db::pdo();$fx=[];$q=$pdo->query("SELECT base_currency,quote_currency,mid,fetched_at FROM hm5_fx_current ORDER BY fetched_at DESC")->fetchAll();foreach($q as $r){$key=$r['base_currency'].'/'.$r['quote_currency'];if(!isset($fx[$key]))$fx[$key]=$r;}$rows=[];foreach(CountryCatalog::all() as $code=>$c){foreach(['gold','silver'] as $asset){$purity=CountryCatalog::defaultPurity($code,$asset);$st=$pdo->prepare('SELECT * FROM hm5_market_current WHERE country_code=? AND asset=? AND purity=? LIMIT 1');$st->execute([$code,$asset,$purity]);$m=$st->fetch();if(!$m)continue;$rate=1.0;if($c['currency']!=='USD'){$pair='USD/'.$c['currency'];$rate=(float)($fx[$pair]['mid']??0);}$usdGram=$rate>0?(float)$m['sell']/$rate:null;$rows[]=['country'=>$c,'asset'=>$asset,'purity'=>$purity,'market'=>$m,'fx'=>$rate,'usd_g'=>$usdGram];}}return ['rows'=>$rows,'fx'=>$fx];
    }
    public function sourceTestsPage():array
    {
        $pdo=Db::pdo();$sources=$this->sources();$runs=$pdo->query('SELECT r.*,s.code,s.name_ar,s.country_code,s.asset FROM hm5_source_runs r JOIN hm5_sources s ON s.id=r.source_id ORDER BY r.id DESC LIMIT 250')->fetchAll();$latest=[];foreach($runs as $r)if(!isset($latest[$r['source_id']]))$latest[$r['source_id']]=$r;return ['sources'=>$sources,'latest'=>$latest,'runs'=>array_slice($runs,0,80)];
    }
    public function updatesPage():array
    {
        $pdo=Db::pdo();$due=$pdo->query("SELECT id,code,name_ar,country_code,asset,status,health_class,is_enabled,next_due_at,last_attempt_at,last_success_at,refresh_seconds,consecutive_failures,last_duration_ms,last_http_code,last_message,CASE WHEN next_due_at IS NULL THEN NULL ELSE GREATEST(0,TIMESTAMPDIFF(SECOND,next_due_at,NOW())) END AS lag_seconds FROM hm5_sources WHERE is_deleted=0 AND is_enabled=1 ORDER BY COALESCE(next_due_at,'1970-01-01'),COALESCE(last_attempt_at,'1970-01-01'),priority,id LIMIT 160")->fetchAll();$dq=new DataQualityService();$due=array_map(fn($r)=>$dq->sourceHealth($r),$due);$runs=$pdo->query('SELECT r.*,s.code,s.name_ar FROM hm5_source_runs r JOIN hm5_sources s ON s.id=r.source_id ORDER BY r.id DESC LIMIT 150')->fetchAll();$meta=[];foreach($pdo->query("SELECT meta_key,meta_value,updated_at FROM hm5_meta WHERE meta_key IN ('market_revision','chart_revision','collector_gate','schema_version')")->fetchAll() as $r)$meta[$r['meta_key']]=$r;$collector=new CollectorService();return ['due'=>$due,'runs'=>$runs,'meta'=>$meta,'health'=>$this->systemHealth(),'schedule'=>$collector->scheduleStats()];
    }
    public function runDueBatch(int $limit=3):array
    {
        $limit=max(1,min(12,$limit));$collector=new CollectorService();$out=[];for($i=0;$i<$limit;$i++){$r=$collector->runNextDue('admin_batch');if(($r['idle']??false)===true)break;$out[]=$r;}return $out;
    }
    public function runAllDue():array{return (new CollectorService())->drainDue(60,'admin_drain',40);}
    public function queueAllSourcesNow():array
    {
        $pdo=Db::pdo();$marked=$pdo->exec("UPDATE hm5_sources SET next_due_at=NOW(),updated_at=NOW() WHERE is_deleted=0 AND is_enabled=1 AND (lease_until IS NULL OR lease_until<NOW())");$collector=new CollectorService();$drain=$collector->drainDue(60,'admin_force_all',40);$drain['marked_due']=(int)$marked;$drain['schedule']=$collector->scheduleStats();return $drain;
    }
    public function users():array{return Db::pdo()->query('SELECT id,username,email,is_active,last_login_at,created_at,updated_at FROM hm5_admins ORDER BY is_active DESC,id')->fetchAll();}
    public function saveUser(array $in):int
    {
        $pdo=Db::pdo();$id=(int)($in['id']??0);$username=trim((string)($in['username']??''));$email=trim((string)($in['email']??''));$password=(string)($in['password']??'');$active=isset($in['is_active'])?1:0;if($username===''||!filter_var($email,FILTER_VALIDATE_EMAIL))throw new \InvalidArgumentException('اسم المستخدم أو البريد غير صالح');if($id>0){if($password!==''&&strlen($password)<8)throw new \InvalidArgumentException('كلمة المرور يجب ألا تقل عن 8 أحرف');if($password!==''){$st=$pdo->prepare('UPDATE hm5_admins SET username=?,email=?,is_active=?,password_hash=?,updated_at=NOW() WHERE id=?');$st->execute([$username,$email,$active,password_hash($password,PASSWORD_DEFAULT),$id]);}else{$st=$pdo->prepare('UPDATE hm5_admins SET username=?,email=?,is_active=?,updated_at=NOW() WHERE id=?');$st->execute([$username,$email,$active,$id]);}return $id;}if(strlen($password)<8)throw new \InvalidArgumentException('كلمة المرور مطلوبة ويجب ألا تقل عن 8 أحرف');$st=$pdo->prepare('INSERT INTO hm5_admins(username,email,password_hash,is_active,created_at,updated_at) VALUES(?,?,?,?,NOW(),NOW())');$st->execute([$username,$email,password_hash($password,PASSWORD_DEFAULT),$active]);return (int)$pdo->lastInsertId();
    }
    public function toggleUser(int $id):void
    {
        Security::startSession();$self=(int)($_SESSION['admin_id']??0);if($id<=0||$id===$self)throw new \RuntimeException('لا يمكن تعطيل الحساب الحالي');Db::pdo()->prepare('UPDATE hm5_admins SET is_active=1-is_active,updated_at=NOW() WHERE id=?')->execute([$id]);
    }
    public function deleteUser(int $id):void
    {
        Security::startSession();$self=(int)($_SESSION['admin_id']??0);if($id<=0||$id===$self)throw new \RuntimeException('لا يمكن حذف الحساب الحالي');$active=(int)Db::pdo()->query('SELECT COUNT(*) FROM hm5_admins WHERE is_active=1')->fetchColumn();if($active<=1)throw new \RuntimeException('يجب الاحتفاظ بمدير نشط واحد على الأقل');Db::pdo()->prepare('DELETE FROM hm5_admins WHERE id=?')->execute([$id]);
    }
    public function logsPage(int $limit=250):array
    {
        $limit=max(20,min(500,$limit));$pdo=Db::pdo();
        $admin=$pdo->query('SELECT l.*,a.username,a.email FROM hm5_admin_logs l LEFT JOIN hm5_admins a ON a.id=l.admin_id ORDER BY l.id DESC LIMIT '.$limit)->fetchAll();
        $runs=$pdo->query('SELECT r.*,s.code,s.name_ar FROM hm5_source_runs r JOIN hm5_sources s ON s.id=r.source_id ORDER BY r.id DESC LIMIT '.$limit)->fetchAll();
        $updateRuns=$pdo->query('SELECT * FROM hm5_update_runs ORDER BY id DESC LIMIT '.$limit)->fetchAll();
        $steps=$pdo->query('SELECT * FROM hm5_update_steps ORDER BY id DESC LIMIT '.$limit)->fetchAll();
        $pageRefresh=$pdo->query('SELECT * FROM hm5_page_refresh_logs ORDER BY id DESC LIMIT '.$limit)->fetchAll();
        return ['admin'=>$admin,'runs'=>$runs,'update_runs'=>$updateRuns,'update_steps'=>$steps,'page_refresh'=>$pageRefresh,'counts'=>UpdateAuditService::counts()];
    }
    public function clearAllSystemLogs():array{return UpdateAuditService::clearAllLogs();}
    public function search(string $query):array
    {
        $query=trim($query);if($query==='')return ['query'=>'','sources'=>[],'markets'=>[],'users'=>[]];$like='%'.$query.'%';$pdo=Db::pdo();$st=$pdo->prepare('SELECT id,code,name_ar,name_en,status,country_code,asset,last_success_at FROM hm5_sources WHERE is_deleted=0 AND (code LIKE ? OR name_ar LIKE ? OR name_en LIKE ?) ORDER BY priority,id LIMIT 30');$st->execute([$like,$like,$like]);$sources=$st->fetchAll();$st=$pdo->prepare("SELECT * FROM hm5_market_current WHERE country_code<>'GL' AND (country_code LIKE ? OR asset LIKE ? OR purity LIKE ? OR currency LIKE ?) ORDER BY updated_at DESC LIMIT 30");$st->execute([$like,$like,$like,$like]);$markets=$st->fetchAll();$st=$pdo->prepare('SELECT id,username,email,is_active,last_login_at FROM hm5_admins WHERE username LIKE ? OR email LIKE ? LIMIT 20');$st->execute([$like,$like]);return ['query'=>$query,'sources'=>$sources,'markets'=>$markets,'users'=>$st->fetchAll()];
    }
    public function logAction(string $action,string $entityType='',?int $entityId=null,array $context=[]):void
    {
        try{UpdateAuditService::beforeInsert('hm5_admin_logs');Security::startSession();$id=(int)($_SESSION['admin_id']??0);$ip=substr((string)($_SERVER['REMOTE_ADDR']??''),0,64);$json=$context?json_encode($context,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES):null;$st=Db::pdo()->prepare('INSERT INTO hm5_admin_logs(admin_id,action,entity_type,entity_id,ip_address,context_json,created_at) VALUES(?,?,?,?,?,?,NOW())');$st->execute([$id?:null,substr($action,0,120),$entityType!==''?substr($entityType,0,80):null,$entityId,$ip,$json]);UpdateAuditService::afterInsert('hm5_admin_logs');}catch(\Throwable){}
    }

}
