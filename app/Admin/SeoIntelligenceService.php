<?php
declare(strict_types=1);
namespace HM5\Admin;

use HM5\Core\{Config,Db,SiteSettings};
use HM5\Market\CountryCatalog;

/** First-party analytics + verified Search Console query data. No invented trending keywords. */
final class SeoIntelligenceService
{
    public static function routeFromPath(string $path):?array
    {
        $uri=parse_url($path,PHP_URL_PATH);if(!is_string($uri))return null;
        $host=parse_url($path,PHP_URL_HOST);$own=parse_url(Config::get('APP_URL',''),PHP_URL_HOST);
        if($host!==null&&($own===null||strcasecmp((string)$host,(string)$own)!==0))return null;
        $base=Config::basePath();if($base!==''&&($uri===$base||str_starts_with($uri,$base.'/')))$uri=substr($uri,strlen($base))?:'/';
        if(!preg_match('#^/(ar|en)/markets(?:/|$)#',$uri,$m))return null;
        $lang=$m[1];$end=rtrim(substr($uri,strlen('/'.$lang.'/markets')),'/');
        if($end==='')return ['markets',$lang];
        if($end==='/comparison')return ['comparison',$lang];
        if($end==='/calculator')return ['calculator',$lang];
        if($end==='/price-api')return ['price-api',$lang];
        if(preg_match('#^/current-price(?:/([a-z-]+))?$#D',$end,$tv)){
            if(isset($tv[1]))$code=CountryCatalog::slugToCode($tv[1]);
            else{
                parse_str((string)parse_url($path,PHP_URL_QUERY),$params);
                $code=is_string($params['country']??null)?CountryCatalog::slugToCode($params['country']):null;
                $code=$code??\HM5\Integration\CurrentPriceSettings::get()['default_country'];
            }
            return $code?['current-price:'.$code,$lang]:null;
        }
        if(in_array($end,['/gold','/silver'],true))return ['market:EG:'.substr($end,1),$lang];
        if(!preg_match('#^/([a-z-]+)(?:/(gold|silver))?$#',$end,$parts))return null;
        $code=CountryCatalog::slugToCode($parts[1]);if(!$code)return null;
        return [isset($parts[2])?'market:'.$code.':'.$parts[2]:'country:'.$code,$lang];
    }

    public function traffic():array
    {
        $rows=Db::pdo()->query("SELECT path,COUNT(*) views,COUNT(DISTINCT visitor_hash) visitors,MAX(created_at) latest FROM hm5_analytics_events WHERE created_at>=DATE_SUB(NOW(),INTERVAL 30 DAY) GROUP BY path ORDER BY views DESC LIMIT 300")->fetchAll();
        $out=[];
        foreach($rows as $row){$parsed=self::routeFromPath((string)$row['path']);if(!$parsed)continue;[$route,$lang]=$parsed;$key=$route.'|'.$lang;
            if(!isset($out[$key]))$out[$key]=['route_key'=>$route,'locale'=>$lang,'views'=>0,'visitors_estimate'=>0,'latest'=>null];
            $out[$key]['views']+=(int)$row['views'];$out[$key]['visitors_estimate']+=(int)$row['visitors'];
            if($row['latest']>$out[$key]['latest'])$out[$key]['latest']=$row['latest'];
        }
        usort($out,static fn($a,$b)=>$b['views']<=>$a['views']);return array_slice($out,0,25);
    }

    public function keywords(int $limit=60):array
    {
        $limit=max(1,min(200,$limit));
        return Db::pdo()->query("SELECT route_key,locale,phrase,SUM(impressions) impressions,SUM(clicks) clicks,ROUND(SUM(clicks)*100/NULLIF(SUM(impressions),0),2) ctr_pct,ROUND(SUM(position_sum)/NULLIF(SUM(impressions),0),1) average_position,MAX(metric_date) last_seen FROM hm5_search_keywords WHERE metric_date>=DATE_SUB(CURDATE(),INTERVAL 90 DAY) GROUP BY route_key,locale,phrase HAVING SUM(impressions)>0 ORDER BY (SUM(impressions)-SUM(clicks)) DESC LIMIT {$limit}")->fetchAll();
    }

    /** Recent vs previous 14 complete days. Missing Search Console data yields no fabricated trends. */
    public function risingQueries(int $limit=18):array
    {
        $pdo=Db::pdo();
        $stmt=$pdo->query("SELECT route_key,locale,phrase,
            SUM(CASE WHEN metric_date>=DATE_SUB(CURDATE(),INTERVAL 17 DAY) AND metric_date<DATE_SUB(CURDATE(),INTERVAL 3 DAY) THEN impressions ELSE 0 END) recent_impressions,
            SUM(CASE WHEN metric_date>=DATE_SUB(CURDATE(),INTERVAL 31 DAY) AND metric_date<DATE_SUB(CURDATE(),INTERVAL 17 DAY) THEN impressions ELSE 0 END) previous_impressions,
            SUM(CASE WHEN metric_date>=DATE_SUB(CURDATE(),INTERVAL 17 DAY) AND metric_date<DATE_SUB(CURDATE(),INTERVAL 3 DAY) THEN clicks ELSE 0 END) recent_clicks
            FROM hm5_search_keywords WHERE metric_date>=DATE_SUB(CURDATE(),INTERVAL 31 DAY)
            GROUP BY route_key,locale,phrase
            HAVING recent_impressions>=10
            ORDER BY recent_impressions DESC LIMIT 400");
        $out=[];
        foreach($stmt->fetchAll() as $row){
            if(!self::relevant((string)$row['route_key'],(string)$row['locale'],(string)$row['phrase']))continue;
            $recent=(int)$row['recent_impressions'];$previous=(int)$row['previous_impressions'];
            if($previous>0&&$recent<$previous*1.5)continue;
            $row['growth_pct']=$previous===0?null:round(($recent-$previous)*100/$previous);
            $row['is_new']=$previous===0;
            $out[]=$row;
        }
        usort($out,static fn($a,$b)=>($b['recent_impressions']-$b['previous_impressions'])<=>($a['recent_impressions']-$a['previous_impressions']));
        return array_slice($out,0,max(1,min(50,$limit)));
    }

    /** Actionable AR/EN suggestions; queries are measured, traffic is first-party and consent-gated.
      * Suggestions are read-only, with no fabricated keyword volume or ranking guarantees. */
    public function recommendations(int $limit=18):array
    {
        $traffic=[];
        foreach($this->traffic() as $t)$traffic[$t['route_key'].'|'.$t['locale']]=$t;
        $result=[];$covered=[];
        foreach($this->keywords(180) as $row){
            $route=(string)$row['route_key'];$lang=(string)$row['locale'];$phrase=(string)$row['phrase'];
            if(!self::relevant($route,$lang,$phrase))continue;
            $key=$route.'|'.$lang;
            if(isset($covered[$key]))continue; // One primary opportunity per page and language.
            $impressions=(int)$row['impressions'];$clicks=(int)$row['clicks'];
            $ctr=$impressions>0?$clicks*100/$impressions:0;
            $position=(float)$row['average_position'];
            $views=(int)($traffic[$key]['views']??0);
            $lowCtr=$impressions>=30&&$ctr<3.5;
            $nearTop=$impressions>=20&&$position>=4&&$position<=20;
            if(!$lowCtr&&!$nearTop)continue;
            $reason=$lowCtr?($lang==='ar'?'مرات الظهور جيدة لكن معدل النقر منخفض؛ حسّن وضوح العنوان ووصف الإجابة الفورية.':'Good impressions but low CTR: clarify the title and answer-first summary.')
                :($lang==='ar'?'الصفحة قريبة من نتائج البحث المتقدمة؛ حسّن الأسئلة والأجوبة والمحتوى المرجعي.':'Search position suggests an opportunity: improve concise answers and source context.');
            $result[]=['route_key'=>$route,'locale'=>$lang,'phrase'=>$phrase,'impressions'=>$impressions,'clicks'=>$clicks,'ctr_pct'=>round($ctr,2),'position'=>round($position,1),'views'=>$views,'reason'=>$reason,'priority'=>($lowCtr?2:1)*min($impressions,10000)+min($views,300)];
            $covered[$key]=true;
        }
        foreach($traffic as $key=>$t){
            if(isset($covered[$key])||$t['views']<10)continue;
            $lang=$t['locale'];$result[]=['route_key'=>$t['route_key'],'locale'=>$lang,'phrase'=>'','impressions'=>0,'clicks'=>0,'ctr_pct'=>null,'position'=>null,'views'=>(int)$t['views'],'reason'=>$lang==='ar'?'لدى الصفحة زيارات، لكن لا توجد لها عبارة بحث موثقة ضمن البيانات المستوردة؛ راجع الربط مع Search Console وعناوين الصفحة.':'This page has visits but no verified query in the imported data; check Search Console coverage and page metadata.','priority'=>min(300,(int)$t['views'])];
        }
        usort($result,static fn(array $a,array $b)=>$b['priority']<=>$a['priority']);
        return array_slice($result,0,max(1,min(50,$limit)));
    }

    /** Only a related, externally measured, same-language query may enhance auto descriptions. */
    public function enhanceDescription(string $route,string $locale,string $description):string
    {
        return SeoOptimizer::copy($route,$locale,$description);
    }
    private static function length(string $s):int{return preg_match_all('/./us',$s,$matches)?:0;}
    public static function relevant(string $route,string $locale,string $phrase):bool
    {
        if(preg_match('/[<>\{\}\[\]"\\\\]|https?:\/\/|\n|\r/u',$phrase))return false;
        if($locale==='ar'&&!preg_match('/[\x{0600}-\x{06FF}]/u',$phrase))return false;
        if($locale==='en'&&preg_match('/[\x{0600}-\x{06FF}]/u',$phrase))return false;
        if(!preg_match($locale==='ar'?'/ذهب|الذهب|فضة|الفضة|عيار|معادن|سعر|أسعار/u':'/gold|silver|metal|price|rates|karat|bullion/i',$phrase))return false;
        // Avoid optimizing an Egyptian page with queries about UAE or Saudi markets, etc.
        if(preg_match('/^(?:market|country|current-price):([A-Z]{2})(?::|$)/',$route,$countryRoute)){
            $countries=[
                'EG'=>'/(?:\bEgypt(?:ian)?\b|مصر|مصرى|مصري|المصري)/iu',
                'AE'=>'/(?:\bUAE\b|\bEmirates\b|\bDubai\b|\bEmirati\b|\bAbu Dhabi\b|الإمارات|الامارات|دبي|أبوظبي|ابوظبي)/iu',
                'SA'=>'/(?:\bSaudi\b|\bKSA\b|\bRiyadh\b|السعودية|السعوديه|الرياض)/iu',
                'US'=>'/(?:\bUSA\b|\bUS\b|\bAmerican\b|\bUnited States\b|الولايات المتحدة|أمريكا|امريكا)/iu',
            ];
            foreach($countries as $code=>$pattern){
                if($code!==$countryRoute[1]&&preg_match($pattern,$phrase))return false;
            }
        }
        if(preg_match('/^market:[A-Z]{2}:(gold|silver)$/',$route,$m)){
            if(!preg_match($m[1]==='gold'?'/ذهب|الذهب|عيار|gold|karat/ui':'/فضة|الفضة|silver/ui',$phrase))return false;
        }
        return true;
    }

    /** CSV from Search Console performance (query/page/clicks/impressions/position/date). */
    public function importCsv(array $file):array
    {
        if(($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK||!is_uploaded_file((string)($file['tmp_name']??'')))throw new \InvalidArgumentException('اختر ملف CSV صالحًا');
        if((int)($file['size']??0)>3*1024*1024)throw new \InvalidArgumentException('ملف CSV أكبر من 3MB');
        return $this->importFile((string)$file['tmp_name']);
    }
    public function importFile(string $path):array
    {
        $handle=@fopen($path,'rb');if(!$handle)throw new \RuntimeException('تعذر فتح CSV');
        $inserted=0;$skipped=0;$errors=0;
        try{
            $head=fgetcsv($handle);if(!$head)throw new \InvalidArgumentException('CSV فارغ');
            $names=[];foreach($head as $i=>$key){$key=strtolower(trim((string)$key," \t\n\r\0\x0B\xEF\xBB\xBF"));$names[$key]=$i;}
            $get=function(array $row,array $options)use($names):string{foreach($options as $key)if(isset($names[$key]))return trim((string)($row[$names[$key]]??''));return '';};
            if(!array_intersect(['query','top queries','search query','queries','keyword'],array_keys($names))||!isset($names['impressions'],$names['date'],$names['clicks'],$names['position'])||!array_intersect(['page','top pages','url'],array_keys($names)))throw new \InvalidArgumentException('الأعمدة المطلوبة: query, page, impressions, clicks, position, date');
            $pdo=Db::pdo();$sql="INSERT INTO hm5_search_keywords(metric_date,route_key,locale,phrase,impressions,clicks,position_sum,source,updated_at) VALUES(?,?,?,?,?,?,?,'gsc',NOW()) ON DUPLICATE KEY UPDATE impressions=VALUES(impressions),clicks=VALUES(clicks),position_sum=VALUES(position_sum),updated_at=NOW()";$st=$pdo->prepare($sql);
            $processed=0;
            while(($row=fgetcsv($handle))!==false){if(++$processed>10000)break;$inserted++;
                $phrase=$get($row,['query','top queries','search query','queries','keyword']);$page=$get($row,['page','top pages','url']);$locale=$get($row,['locale','language']);$date=$get($row,['date']);if(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$date)||!checkdate((int)substr($date,5,2),(int)substr($date,8,2),(int)substr($date,0,4))){$skipped++;$inserted--;continue;}
                $rawImpr=str_replace([',',' '],'',$get($row,['impressions']));$rawClicks=str_replace([',',' '],'',$get($row,['clicks']));$rawPos=$get($row,['position']);
                if(!ctype_digit($rawImpr)||!ctype_digit($rawClicks)||!is_numeric($rawPos)||(float)$rawPos<1){$skipped++;$inserted--;continue;}
                $impressions=(int)$rawImpr;$clicks=(int)$rawClicks;$position=(float)$rawPos;
                if($page!==''){ $mapping=self::routeFromPath($page);if(!$mapping){$skipped++;$inserted--;continue;}[$route,$lang]=$mapping;}
                else{$skipped++;$inserted--;continue;}
                if($impressions<1||$phrase===''||self::length($phrase)>180||!self::relevant($route,$lang,$phrase)){$skipped++;$inserted--;continue;}
                try{$st->execute([$date,$route,$lang,$phrase,$impressions,min($clicks,$impressions),round($position*$impressions,3)]);}catch(\Throwable){$errors++;$inserted--;}
            }
        }finally{fclose($handle);}
        return ['imported'=>$inserted,'skipped'=>$skipped,'errors'=>$errors];
    }

    /** Optional Google Search Console OAuth access; secrets are read only from .env. */
    public function syncGsc():array
    {
        $client=Config::get('GSC_CLIENT_ID');$secret=Config::get('GSC_CLIENT_SECRET');$refresh=Config::get('GSC_REFRESH_TOKEN');$site=Config::get('GSC_SITE_URL');
        if(!$client||!$secret||!$refresh||!$site)throw new \RuntimeException('لم تُضبط بيانات ربط Google Search Console في .env؛ استخدم استيراد CSV');
        if(!function_exists('curl_init'))throw new \RuntimeException('امتداد cURL مطلوب لمزامنة GSC');
        $token=$this->postJsonOrForm('https://oauth2.googleapis.com/token',['client_id'=>$client,'client_secret'=>$secret,'refresh_token'=>$refresh,'grant_type'=>'refresh_token'],true);
        $access=(string)($token['access_token']??'');if($access==='')throw new \RuntimeException('لم يتم الحصول على صلاحية GSC');
        $end=gmdate('Y-m-d',time()-3*86400);$start=gmdate('Y-m-d',time()-30*86400);
        $api='https://www.googleapis.com/webmasters/v3/sites/'.rawurlencode($site).'/searchAnalytics/query';
        $data=$this->postJsonOrForm($api,['startDate'=>$start,'endDate'=>$end,'dimensions'=>['date','query','page'],'rowLimit'=>5000],false,$access);
        $count=0;$ignored=0;$aggregate=[];$st=Db::pdo()->prepare("INSERT INTO hm5_search_keywords(metric_date,route_key,locale,phrase,impressions,clicks,position_sum,source,updated_at) VALUES(?,?,?,?,?,?,?,'gsc',NOW()) ON DUPLICATE KEY UPDATE impressions=VALUES(impressions),clicks=VALUES(clicks),position_sum=VALUES(position_sum),updated_at=NOW()");
        foreach($data['rows']??[] as $row){$keys=$row['keys']??[];if(count($keys)<3){$ignored++;continue;}$map=self::routeFromPath((string)$keys[2]);$phrase=trim((string)$keys[1]);$date=(string)$keys[0];$impr=(int)($row['impressions']??0);
            if(!$map||!preg_match('/^\d{4}-\d{2}-\d{2}$/',$date)||!self::relevant($map[0],$map[1],$phrase)||$impr<1||self::length($phrase)>180){$ignored++;continue;}
            $key=json_encode([$date,$map[0],$map[1],$phrase],JSON_THROW_ON_ERROR);
            if(!isset($aggregate[$key]))$aggregate[$key]=[$date,$map[0],$map[1],$phrase,0,0,0.0];
            $aggregate[$key][4]+=$impr;$aggregate[$key][5]+=min($impr,max(0,(int)($row['clicks']??0)));
            $aggregate[$key][6]+=round(max(0,(float)($row['position']??0))*$impr,3);$count++;
        }
        foreach($aggregate as $metric)$st->execute($metric);
        $save=Db::pdo()->prepare("INSERT INTO hm5_settings(setting_key,setting_value,updated_at) VALUES('seo_gsc_last_sync',?,NOW()) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_at=NOW()");$save->execute([gmdate('c')]);SiteSettings::invalidate();
        return ['imported'=>$count,'skipped'=>$ignored,'period'=>$start.' – '.$end];
    }
    public function syncIfDue():void
    {
        if(SiteSettings::get('seo_gsc_auto_sync','0')!=='1'||Config::get('GSC_REFRESH_TOKEN')==='')return;
        try{$pdo=Db::pdo();$lock='hm5_gsc_'.substr(hash('sha256',Config::get('APP_URL','')),0,32);
            $st=$pdo->prepare('SELECT GET_LOCK(?,0)');$st->execute([$lock]);if((int)$st->fetchColumn()!==1)return;
        }catch(\Throwable $e){\HM5\Core\Logger::error('seo_gsc_lock_failed',['type'=>get_class($e)]);return;}
        try{
            SiteSettings::invalidate();
            if(SiteSettings::get('seo_gsc_auto_sync','0')!=='1')return;
            $last=SiteSettings::get('seo_gsc_last_sync');if($last!==''&&strtotime($last)>time()-86400)return;
            $lastAttempt=SiteSettings::get('seo_gsc_last_attempt');if($lastAttempt!==''&&strtotime($lastAttempt)>time()-3600)return;
            $pdo->prepare("INSERT INTO hm5_settings(setting_key,setting_value,updated_at) VALUES('seo_gsc_last_attempt',?,NOW()) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value),updated_at=NOW()")->execute([gmdate('c')]);
            SiteSettings::invalidate();
            try{$this->syncGsc();}catch(\Throwable $e){\HM5\Core\Logger::error('seo_search_console_sync',['error'=>$e->getMessage()]);}
        }finally{try{$pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]);}catch(\Throwable){}}
    }
    private function postJsonOrForm(string $url,array $data,bool $form,string $token=''):array
    {
        $ch=curl_init($url);if(!$ch)throw new \RuntimeException('HTTP initialize failed');$body=$form?http_build_query($data):json_encode($data,JSON_THROW_ON_ERROR);
        curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$body,CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>15,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_HTTPHEADER=>[$form?'Content-Type: application/x-www-form-urlencoded':'Content-Type: application/json',...($token!==''?['Authorization: Bearer '.$token]:[])]]);
        try{$response=curl_exec($ch);$code=(int)curl_getinfo($ch,CURLINFO_HTTP_CODE);}finally{curl_close($ch);}
        if(!is_string($response)||$code<200||$code>=300)throw new \RuntimeException('GSC HTTP status '.($code??0));$json=json_decode($response,true);if(!is_array($json))throw new \RuntimeException('استجابة GSC ليست JSON صالحًا');return $json;
    }
}
