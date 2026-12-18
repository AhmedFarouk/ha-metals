<?php
declare(strict_types=1);
namespace HM5\Integration;

use HM5\Core\{Config,Db,Logger,UpdateAuditService};
use HM5\Market\CollectorService;

/** Shared, bounded demand-driven tick. Uses existing collector leases, due dates and backoff. */
final class ExportRefresh
{
    public static function tick(bool $worker=false):array
    {
        if(!Config::bool('EXPORT_AUTO_REFRESH_ENABLED',true)||!Config::bool('COLLECTOR_ENABLED',true))return ['state'=>'disabled'];
        $locked=false;$pdo=null;$lock='';$run=null;$summary=[];
        try{
            $pdo=Db::pdo();
            // MySQL advisory lock is connection-scoped, released even on process failure.
            $lock='hm5_export_'.substr(hash('sha256',Config::get('DB_DATABASE',Config::get('DB_NAME',''))),0,32);
            $stmt=$pdo->prepare('SELECT GET_LOCK(?,0)');$stmt->execute([$lock]);$locked=(int)$stmt->fetchColumn()===1;$stmt->closeCursor();
            if(!$locked)return ['state'=>'busy'];
            $collector=new CollectorService();
            if(!$collector->dueCount())return ['state'=>'idle'];
            $cooldown=max(15,min(120,Config::int('EXPORT_REFRESH_COOLDOWN_SECONDS',25)));
            $pdo->exec("INSERT IGNORE INTO hm5_meta(meta_key,meta_value,updated_at) VALUES('export_refresh_tick','0',NOW())");
            $gate=$pdo->prepare("UPDATE hm5_meta SET meta_value=CAST(UNIX_TIMESTAMP() AS CHAR),updated_at=NOW() WHERE meta_key='export_refresh_tick' AND CAST(meta_value AS UNSIGNED)<=UNIX_TIMESTAMP()-{$cooldown}");
            $gate->execute();if($gate->rowCount()!==1)return ['state'=>'cooldown'];
            $limit=$worker?60:max(1,min(8,Config::int('EXPORT_REFRESH_DRAIN_LIMIT',4)));
            $budget=$worker?45:max(3,min(14,Config::int('EXPORT_REFRESH_BUDGET_SECONDS',8)));
            $origin=$worker?'export_worker':'export_api';
            $run=UpdateAuditService::startRun('export_auto',$origin);
            $summary=$collector->drainDue($limit,$origin,$budget);
            // Never expose source error details, credentials or internal lease information.
            $result=['state'=>'completed','attempted'=>(int)$summary['attempted'],'succeeded'=>(int)$summary['success'],'failed'=>(int)$summary['failed'],'remaining_due'=>(int)$summary['remaining_due']];
            UpdateAuditService::finishRun($run,$result['failed']?'warning':'success',$result+['success'=>$result['succeeded']],'Export refresh completed');
            return $result;
        }catch(\Throwable $e){
            if($run!==null)UpdateAuditService::finishRun($run,'error',$summary,'Export refresh failed');
            Logger::error('export_refresh_failed',['type'=>get_class($e)]);
            return ['state'=>'error'];
        }finally{
            if($locked&&$pdo!==null){try{$stmt=$pdo->prepare('SELECT RELEASE_LOCK(?)');$stmt->execute([$lock]);$stmt->closeCursor();}catch(\Throwable){}}
        }
    }
}
