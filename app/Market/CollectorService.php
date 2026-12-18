<?php
declare(strict_types=1);
namespace HM5\Market;

use HM5\Core\{Config,Db,Logger,UpdateAuditService};
use PDO;

final class CollectorService
{
    public function claimDue(int $limit=2,string $origin='browser',?string $country=null,?string $asset=null):array
    {
        if(!Config::bool('COLLECTOR_ENABLED',true))return [];
        $limit=max(1,min(4,$limit));$leaseSeconds=max(15,min(60,Config::int('COLLECTOR_LEASE_SECONDS',25)));
        return Db::tx(function(PDO $pdo)use($limit,$origin,$leaseSeconds,$country,$asset){
            // Serialize claims with one tiny InnoDB row lock, then enforce a site-wide concurrency ceiling.
            // This prevents many open tabs from exhausting a shared-hosting account with outbound requests.
            $gate=$pdo->prepare("SELECT meta_value FROM hm5_meta WHERE meta_key='collector_gate' FOR UPDATE");$gate->execute();$gate->fetchColumn();
            $globalCap=max(1,min(6,Config::int('COLLECTOR_GLOBAL_CONCURRENCY',Config::int('PUBLIC_SCHEDULER_CONCURRENCY',3))));
            $active=(int)$pdo->query("SELECT COUNT(*) FROM hm5_sources WHERE lease_until IS NOT NULL AND lease_until>=NOW()")->fetchColumn();
            $slots=max(0,min($limit,$globalCap-$active));if($slots===0)return [];
            // One global fair queue for every enabled source. The page being viewed never filters or
            // promotes a country/asset. First-price page bootstrap is handled separately; steady-state
            // scheduling is strictly oldest-due first so all providers receive their configured turn.
            $order="COALESCE(next_due_at,'1970-01-01 00:00:00') ASC, COALESCE(last_attempt_at,'1970-01-01 00:00:00') ASC, priority ASC, id ASC";
            $sql="SELECT * FROM hm5_sources WHERE is_deleted=0 AND is_enabled=1 AND (next_due_at IS NULL OR next_due_at<=NOW()) AND (lease_until IS NULL OR lease_until<NOW()) ORDER BY {$order} LIMIT {$slots} FOR UPDATE";
            $rows=$pdo->query($sql)->fetchAll();$out=[];
            $up=$pdo->prepare("UPDATE hm5_sources SET lease_token=?,lease_until=DATE_ADD(NOW(),INTERVAL {$leaseSeconds} SECOND),last_attempt_at=NOW(),updated_at=NOW() WHERE id=?");
            foreach($rows as $row){$token=bin2hex(random_bytes(32));$up->execute([$token,(int)$row['id']]);$out[]=['code'=>$row['code'],'name_ar'=>$row['name_ar'],'name_en'=>$row['name_en'],'lease_token'=>$token,'timeout_seconds'=>(int)$row['timeout_seconds']];}
            return $out;
        });
    }


    public function runNextDue(string $origin='browser',?string $country=null,?string $asset=null):array
    {
        $tasks=$this->claimDue(1,$origin,$country,$asset);if(!$tasks)return ['ok'=>true,'idle'=>true,'due'=>$this->dueCount(),'time'=>date(DATE_ATOM)];$t=$tasks[0];$r=$this->runClaim((string)$t['code'],(string)$t['lease_token'],$origin);$r['due']=$this->dueCount();return $r;
    }

    /**
     * Initial platform bootstrap for an empty database.
     * The work is deliberately small and cooldown-protected because public page
     * requests must stay bounded on shared hosting. One keyless FX response
     * supplies EGP/AED/SAR, then the projector creates explicitly-labelled
     * theoretical rows for every supported country until local sources replace them.
     */
    public function bootstrapOverview(int $budgetSeconds=12):array
    {
        $pdo=Db::pdo();$existing=(int)$pdo->query("SELECT COUNT(*) FROM hm5_market_current WHERE country_code<>'GL' AND sell>0")->fetchColumn();
        if($existing>0)return ['ok'=>true,'existing'=>$existing,'runs'=>[],'elapsed_ms'=>0];
        $cooldown=max(10,min(180,Config::int('PUBLIC_BOOTSTRAP_OVERVIEW_COOLDOWN_SECONDS',30)));
        if(!$this->acquireBootstrapCooldown('bootstrap_overview_attempt',$cooldown))return ['ok'=>false,'market_rows'=>0,'runs'=>[],'elapsed_ms'=>0,'cooldown'=>true];

        $budgetSeconds=max(9,min(20,Config::int('PUBLIC_BOOTSTRAP_OVERVIEW_BUDGET_SECONDS',$budgetSeconds)));
        $timeout=max(3,min(5,Config::int('PUBLIC_BOOTSTRAP_SOURCE_TIMEOUT_SECONDS',3)));
        $start=microtime(true);$runs=[];

        // Missing references only. Gold-API.com is the primary keyless spot feed.
        if(!$this->globalExists('gold'))$runs[]=$this->force('gold_api_com_gold','bootstrap_overview',$timeout,true);
        if(!$this->globalExists('silver'))$runs[]=$this->force('gold_api_com_silver','bootstrap_overview',$timeout,true);
        if(!$this->fxExists('USD','EGP')||!$this->fxExists('USD','AED')||!$this->fxExists('USD','SAR'))$runs[]=$this->force('open_er_usd_egp','bootstrap_overview',$timeout,true);

        // One bounded alternative for the global reference if the keyless feed was unavailable.
        if((!$this->globalExists('gold')||!$this->globalExists('silver')) && (microtime(true)-$start)<$budgetSeconds){
            $runs[]=$this->force('xaus_global','bootstrap_overview_fallback',$timeout,true);
        }
        try{(new MarketProjector())->rebuildAll();}catch(\Throwable $e){Logger::error('bootstrap_overview_projector',['error'=>$e->getMessage()]);}
        $markets=(int)$pdo->query("SELECT COUNT(*) FROM hm5_market_current WHERE country_code<>'GL' AND sell>0")->fetchColumn();
        return ['ok'=>$markets>0,'market_rows'=>$markets,'runs'=>$runs,'elapsed_ms'=>(int)round((microtime(true)-$start)*1000)];
    }

    /**
     * Deterministic first-price recovery for shared hosting.
     *
     * The old failure mode was budget starvation: two slow local providers could
     * consume the whole first-request budget before global spot + FX were tried.
     * This implementation spends at most ONE short local attempt first and then
     * RESERVES the fallback chain. The fallback chain is always attempted when
     * the requested market is still empty, so a reachable spot+FX pair can never
     * be skipped merely because an earlier local source timed out.
     */
    public function bootstrapMarket(string $country,string $asset,string $purity,int $maxAttempts=4,int $budgetSeconds=12):array
    {
        $country=strtoupper($country);$asset=in_array($asset,['gold','silver'],true)?$asset:'gold';
        if(!CountryCatalog::valid($country))$country='EG';
        $maxAttempts=max(1,min(6,$maxAttempts));$budgetSeconds=max(6,min(20,$budgetSeconds));$start=microtime(true);$runs=[];
        if($this->marketExists($country,$asset,$purity))return ['ok'=>true,'runs'=>[],'elapsed_ms'=>0,'basis'=>'existing'];

        $cooldown=max(5,min(120,Config::int('PUBLIC_BOOTSTRAP_COOLDOWN_SECONDS',15)));
        $metaKey='bootstrap_attempt_'.strtolower($country).'_'.$asset.'_'.$purity;
        if(!$this->acquireBootstrapCooldown($metaKey,$cooldown))return ['ok'=>false,'runs'=>[],'elapsed_ms'=>0,'basis'=>null,'cooldown'=>true];

        $timeout=max(3,min(5,Config::int('PUBLIC_BOOTSTRAP_SOURCE_TIMEOUT_SECONDS',3)));
        $localAttempts=max(0,min($maxAttempts,Config::int('PUBLIC_BOOTSTRAP_LOCAL_ATTEMPTS',1)));
        $local=$this->bootstrapCandidates($country,$asset);

        // One local attempt gives a true local price a chance without consuming the fallback budget.
        foreach(array_slice($local,0,$localAttempts) as $code){
            if($this->marketExists($country,$asset,$purity))break;
            $runs[]=$this->force($code,'bootstrap_local',$timeout,true);
        }

        if(!$this->marketExists($country,$asset,$purity)){
            // Fallback reservation: these checks are intentionally NOT gated by elapsed time.
            // With one 3s local + one 3s spot + one 3s FX request the nominal worst case is 9s.
            if(!$this->globalExists($asset)){
                $globalCode=$asset==='silver'?'gold_api_com_silver':'gold_api_com_gold';
                $runs[]=$this->force($globalCode,'bootstrap_global',$timeout,true);
                if(!$this->globalExists($asset) && $asset==='gold')$runs[]=$this->force('xaus_global','bootstrap_global_fallback',$timeout,true);
            }
            $currency=CountryCatalog::currency($country);
            if($currency!=='USD' && !$this->fxExists('USD',$currency)){
                // OpenER persists EGP/AED/SAR from one keyless response, so any country can seed the bundle.
                $fxCode=match($country){'AE'=>'open_er_usd_aed','SA'=>'open_er_usd_sar',default=>'open_er_usd_egp'};
                $runs[]=$this->force($fxCode,'bootstrap_fx',$timeout,true);
            }
            try{(new MarketProjector())->rebuildAll();}catch(\Throwable $e){Logger::error('bootstrap_projector',['country'=>$country,'asset'=>$asset,'error'=>$e->getMessage()]);}
        }
        return ['ok'=>$this->marketExists($country,$asset,$purity),'runs'=>$runs,'elapsed_ms'=>(int)round((microtime(true)-$start)*1000),'basis'=>$this->marketBasis($country,$asset,$purity)];
    }

    /** Atomic cooldown gate so concurrent first visitors do not all run bootstrap HTTP calls. */
    private function acquireBootstrapCooldown(string $key,int $cooldown):bool
    {
        return Db::tx(function(PDO $pdo)use($key,$cooldown){
            $pdo->prepare("INSERT IGNORE INTO hm5_meta(meta_key,meta_value,updated_at) VALUES(?, '0', NOW())")->execute([$key]);
            $st=$pdo->prepare('SELECT meta_value FROM hm5_meta WHERE meta_key=? FOR UPDATE');$st->execute([$key]);$last=(int)($st->fetchColumn()?:0);
            if($last>0&&(time()-$last)<$cooldown)return false;
            $up=$pdo->prepare('UPDATE hm5_meta SET meta_value=?,updated_at=NOW() WHERE meta_key=?');$up->execute([(string)time(),$key]);return true;
        });
    }

    private function bootstrapCandidates(string $country,string $asset):array
    {
        $map=[
            'EG'=>['gold'=>['isagha_eg','zahabprice_eg_gold','liveprice_eg','edahab_eg'],'silver'=>['isagha_eg','zahabprice_eg_silver','liveprice_eg_silver']],
            'AE'=>['gold'=>['isagha_ae','zahabprice_ae_gold','masarif_ae_gold','igold_ae_gold'],'silver'=>['isagha_ae','zahabprice_ae_silver','liveprice_ae_silver']],
            'SA'=>['gold'=>['isagha_sa','zahabprice_sa_gold','goldpricesaudi_gold'],'silver'=>['isagha_sa','zahabprice_sa_silver','goldpricesaudi_silver']],
            'US'=>['gold'=>['zahabprice_us_gold','kitco_us_gold','liveprice_us_gold'],'silver'=>['zahabprice_us_silver','kitco_us_silver','liveprice_us_silver']],
        ];
        return $map[$country][$asset]??[];
    }

    private function globalExists(string $asset):bool
    {
        $st=Db::pdo()->prepare("SELECT 1 FROM hm5_market_current WHERE country_code='GL' AND asset=? AND purity='spot' AND mid>0 LIMIT 1");$st->execute([$asset]);return (bool)$st->fetchColumn();
    }
    private function fxExists(string $base,string $quote):bool
    {
        if($base===$quote)return true;$st=Db::pdo()->prepare('SELECT 1 FROM hm5_fx_current WHERE base_currency=? AND quote_currency=? AND mid>0 LIMIT 1');$st->execute([$base,$quote]);return (bool)$st->fetchColumn();
    }
    private function marketBasis(string $country,string $asset,string $purity):?string
    {
        $st=Db::pdo()->prepare('SELECT basis FROM hm5_market_current WHERE country_code=? AND asset=? AND purity=? LIMIT 1');$st->execute([$country,$asset,$purity]);$v=$st->fetchColumn();return $v===false?null:(string)$v;
    }

    private function marketExists(string $country,string $asset,string $purity):bool
    {
        $st=Db::pdo()->prepare('SELECT 1 FROM hm5_market_current WHERE country_code=? AND asset=? AND purity=? AND sell>0 LIMIT 1');
        $st->execute([$country,$asset,$purity]);return (bool)$st->fetchColumn();
    }

    public function runClaim(string $code,string $leaseToken,string $origin='browser'):array
    {
        $pdo=Db::pdo();$st=$pdo->prepare('SELECT * FROM hm5_sources WHERE code=? AND is_deleted=0 AND is_enabled=1 AND lease_token=? AND lease_until>=NOW() LIMIT 1');$st->execute([$code,$leaseToken]);$source=$st->fetch();
        if(!$source)return ['ok'=>false,'code'=>$code,'error'=>'lease_invalid_or_expired'];
        return $this->executeSource($source,$origin,$leaseToken,false);
    }

    public function force(string $code,string $origin='admin',?int $timeoutOverride=null,bool $enabledOnly=false):array
    {
        $claim=Db::tx(function(PDO $pdo)use($code,$origin,$enabledOnly){
            $gate=$pdo->prepare("SELECT meta_value FROM hm5_meta WHERE meta_key='collector_gate' FOR UPDATE");$gate->execute();$gate->fetchColumn();
            $sql='SELECT * FROM hm5_sources WHERE code=? AND is_deleted=0'.($enabledOnly?' AND is_enabled=1':'').' LIMIT 1 FOR UPDATE';
            $st=$pdo->prepare($sql);$st->execute([$code]);$source=$st->fetch();
            if(!$source)return ['error'=>$enabledOnly?'source_not_enabled_or_missing':'source_not_found'];
            if(!empty($source['lease_until'])&&strtotime((string)$source['lease_until'])>=time())return ['busy'=>true,'error'=>'source_busy'];
            $globalCap=max(1,min(6,Config::int('COLLECTOR_GLOBAL_CONCURRENCY',Config::int('PUBLIC_SCHEDULER_CONCURRENCY',3))));
            $active=(int)$pdo->query("SELECT COUNT(*) FROM hm5_sources WHERE lease_until IS NOT NULL AND lease_until>=NOW()")->fetchColumn();
            if($active>=$globalCap)return ['busy'=>true,'error'=>'collector_capacity'];
            $leaseSeconds=max(20,min(60,Config::int('COLLECTOR_LEASE_SECONDS',25)));$token=bin2hex(random_bytes(32));
            $u=$pdo->prepare("UPDATE hm5_sources SET lease_token=?,lease_until=DATE_ADD(NOW(),INTERVAL {$leaseSeconds} SECOND),last_attempt_at=NOW(),updated_at=NOW() WHERE id=?");$u->execute([$token,(int)$source['id']]);
            $source['lease_token']=$token;return ['source'=>$source,'token'=>$token];
        });
        if(!isset($claim['source']))return ['ok'=>false,'code'=>$code,'busy'=>(bool)($claim['busy']??false),'error'=>(string)($claim['error']??'source_unavailable')];
        $source=$claim['source'];$token=(string)$claim['token'];
        if($timeoutOverride!==null)$source['timeout_seconds']=max(3,min(12,$timeoutOverride));
        return $this->executeSource($source,$origin,$token,true);
    }

    private function executeSource(array $source,string $origin,string $leaseToken,bool $forced):array
    {
        $started=microtime(true);$startedAt=date('Y-m-d H:i:s');
        try{
            $adapter=AdapterFactory::make((string)$source['adapter']);$result=$adapter->fetch($source);
            if($result->ok&&$result->dataFetched){$this->persistResult((int)$source['id'],(string)$source['code'],$result);$this->markSuccess($source,$result,$leaseToken);(new MarketProjector())->rebuildFromResult($result);}
            elseif($result->ok){$this->markSkipped($source,$result,$leaseToken);}
            else{$this->markFailure($source,$result,$leaseToken);}
            $duration=(int)round((microtime(true)-$started)*1000);$this->logRun((int)$source['id'],$origin,$startedAt,$duration,$result->httpCode,$result->ok,count($result->quotes)+count($result->fx)+count($result->globalSeries),$result->message);
            try{$ts=new TimeSeriesService();$ts->heartbeat();if(count($result->globalSeries)>=20)$ts->recoverIfSparse();}catch(\Throwable $te){Logger::error('timeseries_after_source',['code'=>$source['code'],'error'=>$te->getMessage()]);}
            return ['ok'=>$result->ok,'code'=>$source['code'],'message'=>$result->message,'quotes'=>count($result->quotes),'fx'=>count($result->fx),'series'=>count($result->globalSeries),'duration_ms'=>$duration,'time'=>date(DATE_ATOM)];
        }catch(\Throwable $e){
            $duration=(int)round((microtime(true)-$started)*1000);$result=new AdapterResult(false,[],[],[],$e->getMessage(),0,$duration);$this->markFailure($source,$result,$leaseToken);$this->logRun((int)$source['id'],$origin,$startedAt,$duration,0,false,0,$e->getMessage());Logger::error('collector_source',['code'=>$source['code'],'error'=>$e->getMessage()]);try{(new TimeSeriesService())->heartbeat();}catch(\Throwable){}return ['ok'=>false,'code'=>$source['code'],'message'=>$e->getMessage(),'duration_ms'=>$duration,'time'=>date(DATE_ATOM)];
        }
    }

    private function persistResult(int $sourceId,string $sourceCode,AdapterResult $r):void
    {
        $pdo=Db::pdo();
        $q=$pdo->prepare("INSERT INTO hm5_quotes_current(source_id,country_code,asset,purity,currency,unit,sell,buy,mid,change_value,change_percent,source_timestamp,fetched_at,meta_json) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,NOW(),?) ON DUPLICATE KEY UPDATE currency=VALUES(currency),unit=VALUES(unit),sell=VALUES(sell),buy=VALUES(buy),mid=VALUES(mid),change_value=VALUES(change_value),change_percent=VALUES(change_percent),source_timestamp=VALUES(source_timestamp),fetched_at=NOW(),meta_json=VALUES(meta_json)");
        foreach($r->quotes as $row){$q->execute([$sourceId,$row['country_code'],$row['asset'],$row['purity'],$row['currency'],$row['unit']??'gram',$row['sell'],$row['buy'],$row['mid'],$row['change_value'],$row['change_percent'],$row['source_timestamp'],json_encode($row['meta']??[],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)]);}
        $fx=$pdo->prepare("INSERT INTO hm5_fx_current(source_id,base_currency,quote_currency,buy,sell,mid,source_timestamp,fetched_at,meta_json) VALUES(?,?,?,?,?,?,?,NOW(),?) ON DUPLICATE KEY UPDATE buy=VALUES(buy),sell=VALUES(sell),mid=VALUES(mid),source_timestamp=VALUES(source_timestamp),fetched_at=NOW(),meta_json=VALUES(meta_json)");
        foreach($r->fx as $row){$fx->execute([$sourceId,$row['base'],$row['quote'],$row['buy'],$row['sell'],$row['mid'],$row['source_timestamp'],json_encode($row['meta']??[],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)]);}
        if($r->globalSeries){$s=$pdo->prepare("INSERT INTO hm5_global_series(asset,period_start,price_usd_oz,source_code) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE price_usd_oz=VALUES(price_usd_oz),source_code=VALUES(source_code)");foreach($r->globalSeries as $row)$s->execute([$row['asset'],$row['period_start'],$row['price_usd_oz'],$sourceCode]);}
    }

    private function sourceInterval(array $source,AdapterResult $r):int
    {
        // The configured per-source cadence is authoritative. A provider-specific nextDueSeconds
        // may lengthen the interval only when the adapter explicitly represents a quota/market policy
        // (e.g. Metals.dev daily schedule). Ordinary failures/skips never silently remove a source
        // from its configured schedule.
        $configured=max(30,(int)($source['refresh_seconds']??60));
        if($r->nextDueSeconds!==null)return max(30,(int)$r->nextDueSeconds);
        return $configured;
    }
    private function markSuccess(array $source,AdapterResult $r,string $leaseToken):void
    {
        $interval=$this->sourceInterval($source,$r);$pdo=Db::pdo();$st=$pdo->prepare("UPDATE hm5_sources SET status='ok',health_class='healthy',consecutive_failures=0,last_success_at=NOW(),next_due_at=DATE_ADD(NOW(),INTERVAL {$interval} SECOND),last_http_code=?,last_duration_ms=?,last_message=?,lease_token=NULL,lease_until=NULL,updated_at=NOW() WHERE id=? AND lease_token=?");$st->execute([$r->httpCode,$r->durationMs,substr($r->message,0,500),(int)$source['id'],$leaseToken]);
    }
    private function markSkipped(array $source,AdapterResult $r,string $leaseToken):void
    {
        $interval=$this->sourceInterval($source,$r);$pdo=Db::pdo();$class=$this->classifyResult($r,true);$st=$pdo->prepare("UPDATE hm5_sources SET status=IF(last_success_at IS NULL,'new',status),health_class=?,next_due_at=DATE_ADD(NOW(),INTERVAL {$interval} SECOND),last_duration_ms=?,last_message=?,lease_token=NULL,lease_until=NULL,updated_at=NOW() WHERE id=? AND lease_token=?");$st->execute([$class,$r->durationMs,substr($r->message,0,500),(int)$source['id'],$leaseToken]);
    }
    private function markFailure(array $source,AdapterResult $r,string $leaseToken):void
    {
        $fail=(int)$source['consecutive_failures']+1;$interval=$this->sourceInterval($source,$r);$class=$this->classifyResult($r,false);$status=in_array($class,['blocked_by_origin','quota_paused'],true)?'blocked':'error';$pdo=Db::pdo();$st=$pdo->prepare("UPDATE hm5_sources SET status=?,health_class=?,consecutive_failures=?,next_due_at=DATE_ADD(NOW(),INTERVAL {$interval} SECOND),last_http_code=?,last_duration_ms=?,last_message=?,lease_token=NULL,lease_until=NULL,updated_at=NOW() WHERE id=? AND lease_token=?");$st->execute([$status,$class,$fail,$r->httpCode,$r->durationMs,substr($r->message,0,500),(int)$source['id'],$leaseToken]);
    }
    private function classifyResult(AdapterResult $r,bool $skipped=false):string
    {
        $m=strtolower($r->message);if($r->ok&&$r->dataFetched)return 'healthy';
        if(str_contains($m,'api key')||str_contains($m,'key is empty')||str_contains($m,'missing key'))return 'missing_api_key';
        if($r->httpCode===429||str_contains($m,'quota')||str_contains($m,'rate limit'))return 'quota_paused';
        if($r->httpCode===403||str_contains($m,'blocked'))return 'blocked_by_origin';
        if(str_contains($m,'market closed')||str_contains($m,'weekend')||str_contains($m,'holiday'))return 'market_closed';
        if(str_contains($m,'timeout')||str_contains($m,'timed out'))return 'timeout';
        if(str_contains($m,'parse')||str_contains($m,'no supported rows')||str_contains($m,'unavailable'))return 'parser_error';
        if($skipped)return 'provider_policy';
        return $r->httpCode>=400?'http_error':'provider_error';
    }
    private function logRun(int $sourceId,string $origin,string $startedAt,int $duration,int $http,bool $ok,int $count,string $message):void
    {
        UpdateAuditService::beforeInsert('hm5_source_runs');
        $pdo=Db::pdo();$st=$pdo->prepare('INSERT INTO hm5_source_runs(source_id,origin,started_at,finished_at,duration_ms,http_code,ok,quote_count,message,created_at) VALUES(?,?,?,NOW(),?,?,?,?,?,NOW())');$st->execute([$sourceId,$origin,$startedAt,$duration,$http?:null,$ok?1:0,$count,substr($message,0,500)]);
        UpdateAuditService::afterInsert('hm5_source_runs');
    }

    public function dueCount():int
    {
        return (int)Db::pdo()->query("SELECT COUNT(*) FROM hm5_sources WHERE is_deleted=0 AND is_enabled=1 AND (next_due_at IS NULL OR next_due_at<=NOW()) AND (lease_until IS NULL OR lease_until<NOW())")->fetchColumn();
    }

    public function scheduleStats():array
    {
        $pdo=Db::pdo();
        $row=$pdo->query("SELECT COUNT(*) total_enabled, SUM(next_due_at IS NULL OR next_due_at<=NOW()) due, SUM(last_attempt_at IS NULL) never_attempted, SUM(next_due_at IS NOT NULL AND next_due_at<=DATE_SUB(NOW(),INTERVAL refresh_seconds SECOND)) seriously_overdue, MAX(CASE WHEN next_due_at IS NULL THEN NULL ELSE GREATEST(0,TIMESTAMPDIFF(SECOND,next_due_at,NOW())) END) max_lag_seconds, MIN(next_due_at) oldest_due_at, MAX(last_success_at) last_success_at FROM hm5_sources WHERE is_deleted=0 AND is_enabled=1")->fetch()?:[];
        $row['total_enabled']=(int)($row['total_enabled']??0);$row['due']=(int)($row['due']??0);$row['never_attempted']=(int)($row['never_attempted']??0);$row['seriously_overdue']=(int)($row['seriously_overdue']??0);$row['max_lag_seconds']=(int)($row['max_lag_seconds']??0);
        return $row;
    }

    /** Drain several due sources for manual/cron use while preserving the same fair global queue. */
    public function drainDue(int $limit=12,string $origin='manual_drain',int $budgetSeconds=40):array
    {
        $limit=max(1,min(60,$limit));$budgetSeconds=max(3,min(50,$budgetSeconds));$start=microtime(true);$runs=[];
        while(count($runs)<$limit && (microtime(true)-$start)<$budgetSeconds){$r=$this->runNextDue($origin);if(($r['idle']??false)===true)break;$runs[]=$r;}
        return ['ok'=>true,'attempted'=>count($runs),'success'=>count(array_filter($runs,static fn($r)=>(bool)($r['ok']??false))),'failed'=>count(array_filter($runs,static fn($r)=>!(bool)($r['ok']??false))),'remaining_due'=>$this->dueCount(),'runs'=>$runs,'elapsed_ms'=>(int)round((microtime(true)-$start)*1000),'schedule'=>$this->scheduleStats()];
    }
}
