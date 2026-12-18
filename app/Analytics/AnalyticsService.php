<?php
declare(strict_types=1);
namespace HM5\Analytics;
use HM5\Core\{Config,Db,MaintenanceService};
use HM5\Market\CountryCatalog;

final class AnalyticsService
{
    public function ping(string $visitor,string $path,string $referrer=''):array
    {
        if(!Config::bool('ANALYTICS_ENABLED',true))return ['ok'=>true,'enabled'=>false];
        $visitor=preg_replace('/[^A-Za-z0-9_-]/','',substr($visitor,0,120))?:'';if(strlen($visitor)<12)return ['ok'=>false,'error'=>'invalid_visitor'];
        $map=\HM5\Admin\SeoIntelligenceService::routeFromPath(substr($path,0,2048));
        if(!$map)return ['ok'=>true,'ignored'=>true];
        [$route,$lang]=$map;$canonical=\HM5\Admin\SeoRoutes::path($route,$lang);
        if(!$canonical)return ['ok'=>true,'ignored'=>true];
        if(str_starts_with($route,'current-price:'))$canonical='/'.$lang.'/markets/current-price/'.CountryCatalog::get(substr($route,14))['slug'];
        $path=Config::basePath().$canonical;$host=$referrer!==''?(string)(parse_url($referrer,PHP_URL_HOST)?:''):'';$host=substr(strtolower($host),0,190);$hash=hash_hmac('sha256',$visitor,Config::appKey());
        [$locale,$country,$asset]=$this->routeContext($path);$ua=(string)($_SERVER['HTTP_USER_AGENT']??'');if(preg_match('/bot|crawler|spider|headless|preview/i',$ua))return ['ok'=>true,'ignored'=>true];$device=$this->device($ua);$browser=$this->browser($ua);$os=$this->os($ua);$traffic=$this->traffic($host);
        $pdo=Db::pdo();$st=$pdo->prepare('SELECT id FROM hm5_analytics_events WHERE visitor_hash=? AND path=? AND created_at>=DATE_SUB(NOW(),INTERVAL 30 SECOND) LIMIT 1');$st->execute([$hash,$path]);
        if(!$st->fetchColumn()){$in=$pdo->prepare('INSERT INTO hm5_analytics_events(visitor_hash,path,referrer_host,traffic_source,locale,country_code,asset,device_type,browser,os,created_at) VALUES(?,?,?,?,?,?,?,?,?,?,NOW())');$in->execute([$hash,$path,$host!==''?$host:null,$traffic,$locale,$country,$asset,$device,$browser,$os]);if(random_int(1,20)===1)MaintenanceService::pruneTable('hm5_analytics_events');}
        $this->pruneMaybe();return ['ok'=>true,'enabled'=>true];
    }
    public function dashboard():array
    {
        if(!Config::bool('ANALYTICS_ENABLED',true))return ['enabled'=>false,'today'=>0,'active'=>0,'unique_today'=>0];$pdo=Db::pdo();return ['enabled'=>true,'today'=>(int)$pdo->query('SELECT COUNT(*) FROM hm5_analytics_events WHERE created_at>=CURDATE()')->fetchColumn(),'unique_today'=>(int)$pdo->query('SELECT COUNT(DISTINCT visitor_hash) FROM hm5_analytics_events WHERE created_at>=CURDATE()')->fetchColumn(),'active'=>(int)$pdo->query('SELECT COUNT(DISTINCT visitor_hash) FROM hm5_analytics_events WHERE created_at>=DATE_SUB(NOW(),INTERVAL 5 MINUTE)')->fetchColumn()];
    }
    public function summary(int $days=30):array
    {
        $days=max(1,min(365,$days));if(!Config::bool('ANALYTICS_ENABLED',true))return ['enabled'=>false,'days'=>$days,'totals'=>[],'daily'=>[],'pages'=>[],'referrers'=>[],'traffic_sources'=>[],'devices'=>[],'browsers'=>[],'operating_systems'=>[],'country_interest'=>[]];$pdo=Db::pdo();$tot=$pdo->query("SELECT COUNT(*) visits,COUNT(DISTINCT visitor_hash) visitors FROM hm5_analytics_events WHERE created_at>=DATE_SUB(NOW(),INTERVAL {$days} DAY)")->fetch()?:[];$daily=$pdo->query("SELECT DATE(created_at) day,COUNT(*) visits,COUNT(DISTINCT visitor_hash) visitors FROM hm5_analytics_events WHERE created_at>=DATE_SUB(CURDATE(),INTERVAL {$days} DAY) GROUP BY DATE(created_at) ORDER BY day")->fetchAll();$pages=$pdo->query("SELECT path,COUNT(*) visits,COUNT(DISTINCT visitor_hash) visitors FROM hm5_analytics_events WHERE created_at>=DATE_SUB(NOW(),INTERVAL {$days} DAY) GROUP BY path ORDER BY visits DESC LIMIT 25")->fetchAll();$refs=$pdo->query("SELECT COALESCE(NULLIF(referrer_host,''),'direct') referrer,COUNT(*) visits FROM hm5_analytics_events WHERE created_at>=DATE_SUB(NOW(),INTERVAL {$days} DAY) GROUP BY COALESCE(NULLIF(referrer_host,''),'direct') ORDER BY visits DESC LIMIT 20")->fetchAll();
        return ['enabled'=>true,'days'=>$days,'totals'=>['visits'=>(int)($tot['visits']??0),'visitors'=>(int)($tot['visitors']??0),'active'=>(int)$pdo->query('SELECT COUNT(DISTINCT visitor_hash) FROM hm5_analytics_events WHERE created_at>=DATE_SUB(NOW(),INTERVAL 5 MINUTE)')->fetchColumn()],'daily'=>$daily,'pages'=>$pages,'referrers'=>$refs,'traffic_sources'=>$this->group('traffic_source',$days),'devices'=>$this->group('device_type',$days),'browsers'=>$this->group('browser',$days),'operating_systems'=>$this->group('os',$days),'country_interest'=>$this->group('country_code',$days)];
    }
    private function group(string $column,int $days):array{if(!in_array($column,['traffic_source','device_type','browser','os','country_code'],true))return [];$sql="SELECT COALESCE(NULLIF({$column},''),'unknown') label,COUNT(*) total FROM hm5_analytics_events WHERE created_at>=DATE_SUB(NOW(),INTERVAL {$days} DAY) GROUP BY {$column} ORDER BY total DESC LIMIT 20";return Db::pdo()->query($sql)->fetchAll();}
    private function routeContext(string $path):array{
        $map=\HM5\Admin\SeoIntelligenceService::routeFromPath($path);
        if(!$map)return ['ar',null,null];
        [$route,$locale]=$map;$country=null;$asset=null;
        if(preg_match('/^(?:current-price|market|country):([A-Z]{2})(?::(gold|silver))?$/',$route,$m)){$country=$m[1];$asset=$m[2]??null;}
        return [$locale,$country,$asset];
    }
    private function traffic(string $host):string{if($host==='')return 'direct';foreach(['google'=>'google','bing'=>'bing','facebook'=>'facebook','instagram'=>'instagram','youtube'=>'youtube','t.co'=>'x','twitter'=>'x','linkedin'=>'linkedin','whatsapp'=>'whatsapp'] as $needle=>$label)if(str_contains($host,$needle))return $label;$own=strtolower((string)(parse_url(Config::get('APP_URL',''),PHP_URL_HOST)?:''));if($own!==''&&($host===$own||str_ends_with($host,'.'.$own)))return 'internal';return 'referral';}
    private function device(string $ua):string{if(preg_match('/ipad|tablet|kindle|silk/i',$ua))return 'tablet';if(preg_match('/mobile|iphone|ipod|android/i',$ua))return 'mobile';return 'desktop';}
    private function browser(string $ua):string{foreach(['Edge'=>'/Edg\//','Chrome'=>'/Chrome\//','Firefox'=>'/Firefox\//','Opera'=>'/OPR\//','Safari'=>'/Safari\//'] as $n=>$r)if(preg_match($r,$ua))return $n;return 'Other';}
    private function os(string $ua):string{if(preg_match('/Windows NT/i',$ua))return 'Windows';if(preg_match('/Android/i',$ua))return 'Android';if(preg_match('/iPhone|iPad|iPod/i',$ua))return 'iOS';if(preg_match('/Mac OS X|Macintosh/i',$ua))return 'macOS';if(preg_match('/Linux/i',$ua))return 'Linux';return 'Other';}
    private function pruneMaybe():void{$ret=max(30,min(3650,Config::int('ANALYTICS_RETENTION_DAYS',365)));if(random_int(1,100)!==1)return;try{Db::pdo()->exec("DELETE FROM hm5_analytics_events WHERE created_at<DATE_SUB(NOW(),INTERVAL {$ret} DAY)");}catch(\Throwable){}}
}
