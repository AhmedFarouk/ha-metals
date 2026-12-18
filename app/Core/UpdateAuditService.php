<?php
declare(strict_types=1);
namespace HM5\Core;

final class UpdateAuditService
{
    private const LOG_TABLES=['hm5_update_runs','hm5_update_steps','hm5_page_refresh_logs','hm5_source_runs','hm5_admin_logs'];

    public static function latestDataUpdateAt():?string
    {
        try{$v=Db::pdo()->query("SELECT MAX(updated_at) FROM hm5_market_current WHERE country_code<>'GL'")->fetchColumn();return $v===false||$v===null||$v===''?null:(string)$v;}catch(\Throwable){return null;}
    }

    public static function startRun(string $trigger,string $origin,?int $lane=null,array $context=[]):string
    {
        $uuid=self::uuid();
        try{
            self::rotateIfNeeded('hm5_update_runs');
            $due=(int)Db::pdo()->query("SELECT COUNT(*) FROM hm5_sources WHERE is_deleted=0 AND is_enabled=1 AND (next_due_at IS NULL OR next_due_at<=NOW())")->fetchColumn();
            $st=Db::pdo()->prepare('INSERT INTO hm5_update_runs(run_uuid,trigger_type,origin,lane,status,started_at,sources_due_before,last_data_update_at,context_json,created_at) VALUES(?,?,?,?,?,NOW(),?,?,?,NOW())');
            $st->execute([$uuid,substr($trigger,0,30),substr($origin,0,80),$lane,'running',$due,self::latestDataUpdateAt(),self::json($context)]);
            self::incrementCounter('hm5_update_runs');
        }catch(\Throwable $e){Logger::error('update_audit_start',['error'=>$e->getMessage(),'trigger'=>$trigger,'origin'=>$origin]);}
        return $uuid;
    }

    public static function step(string $runUuid,int $stepNo,string $code,string $name,string $status,int $durationMs=0,string $message='',array $context=[]):void
    {
        try{
            self::rotateIfNeeded('hm5_update_steps');
            $st=Db::pdo()->prepare('INSERT INTO hm5_update_steps(run_uuid,step_no,step_code,step_name,status,duration_ms,message,context_json,created_at) VALUES(?,?,?,?,?,?,?,?,NOW())');
            $st->execute([$runUuid,$stepNo,substr($code,0,64),substr($name,0,140),substr($status,0,20),max(0,$durationMs),substr($message,0,1000),self::json($context)]);
            self::incrementCounter('hm5_update_steps');
        }catch(\Throwable $e){Logger::error('update_audit_step',['error'=>$e->getMessage(),'run'=>$runUuid,'step'=>$code]);}
    }

    public static function finishRun(string $runUuid,string $status,array $summary=[],string $message=''):void
    {
        try{
            $st=Db::pdo()->prepare("UPDATE hm5_update_runs SET status=?,finished_at=NOW(),duration_ms=GREATEST(0,TIMESTAMPDIFF(MICROSECOND,started_at,NOW()) DIV 1000),sources_attempted=?,sources_succeeded=?,sources_failed=?,sources_due_after=?,last_data_update_at=?,message=?,summary_json=? WHERE run_uuid=?");
            $st->execute([
                substr($status,0,20),(int)($summary['attempted']??0),(int)($summary['success']??0),(int)($summary['failed']??0),(int)($summary['remaining_due']??$summary['due']??0),self::latestDataUpdateAt(),substr($message,0,1000),self::json($summary),$runUuid
            ]);
        }catch(\Throwable $e){Logger::error('update_audit_finish',['error'=>$e->getMessage(),'run'=>$runUuid]);}
    }

    public static function logPageRefresh(array $in):array
    {
        $uuid=self::uuid();
        try{
            self::rotateIfNeeded('hm5_page_refresh_logs');
            $st=Db::pdo()->prepare('INSERT INTO hm5_page_refresh_logs(request_uuid,path,page_type,country_code,asset,purity,refresh_reason,status,revision_before,revision_after,chart_revision_before,chart_revision_after,duration_ms,data_updated_at,message,context_json,created_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,NOW())');
            $st->execute([
                $uuid,substr((string)($in['path']??'/'),0,255),substr((string)($in['page_type']??'public'),0,40),self::nullableUpper($in['country_code']??null,2),self::nullable($in['asset']??null,20),self::nullable($in['purity']??null,20),substr((string)($in['refresh_reason']??'ajax'),0,40),substr((string)($in['status']??'success'),0,20),self::nullable($in['revision_before']??null,64),self::nullable($in['revision_after']??null,64),self::nullable($in['chart_revision_before']??null,64),self::nullable($in['chart_revision_after']??null,64),max(0,(int)($in['duration_ms']??0)),self::dateTime($in['data_updated_at']??self::latestDataUpdateAt()),substr((string)($in['message']??''),0,1000),self::json(is_array($in['context']??null)?$in['context']:[])
            ]);
            self::incrementCounter('hm5_page_refresh_logs');
            return ['ok'=>true,'request_uuid'=>$uuid,'last_data_update_at'=>self::latestDataUpdateAt()];
        }catch(\Throwable $e){Logger::error('page_refresh_log',['error'=>$e->getMessage()]);return ['ok'=>false,'error'=>'log_failed'];}
    }

    public static function counts():array
    {
        $out=[];
        foreach(self::LOG_TABLES as $t){try{$out[$t]=(int)Db::pdo()->query("SELECT COUNT(*) FROM {$t}")->fetchColumn();}catch(\Throwable){$out[$t]=0;}}
        return $out;
    }

    public static function clearAllLogs():array
    {
        $out=[];$pdo=Db::pdo();
        foreach(self::LOG_TABLES as $t){try{$out[$t]=MaintenanceService::pruneTable($t,true);}catch(\Throwable $e){$out[$t]='error: '.$e->getMessage();}}
        return $out;
    }

    public static function beforeInsert(string $table):void{self::rotateIfNeeded($table);}
    public static function afterInsert(string $table):void{self::incrementCounter($table);}
    public static function syncCounter(string $table):void{if(!in_array($table,self::LOG_TABLES,true))return;try{self::setCounter($table,(int)Db::pdo()->query("SELECT COUNT(*) FROM {$table}")->fetchColumn());}catch(\Throwable){}}

    private static function rotateIfNeeded(string $table):void
    {
        if(!in_array($table,self::LOG_TABLES,true))return;
        $limit=MaintenanceService::limit($table);$key='log_count_'.$table;
        $st=Db::pdo()->prepare('SELECT meta_value FROM hm5_meta WHERE meta_key=? LIMIT 1');$st->execute([$key]);$v=$st->fetchColumn();
        if($v===false){self::syncCounter($table);$v=Db::pdo()->query("SELECT COUNT(*) FROM {$table}")->fetchColumn();}
        if((int)$v >= $limit-1)MaintenanceService::pruneTable($table);
    }

    private static function incrementCounter(string $table):void
    {
        $key='log_count_'.$table;$st=Db::pdo()->prepare("INSERT INTO hm5_meta(meta_key,meta_value,updated_at) VALUES(?, '1', NOW()) ON DUPLICATE KEY UPDATE meta_value=CAST(meta_value AS UNSIGNED)+1,updated_at=NOW()");$st->execute([$key]);
    }
    private static function setCounter(string $table,int $count):void
    {
        $key='log_count_'.$table;$st=Db::pdo()->prepare("INSERT INTO hm5_meta(meta_key,meta_value,updated_at) VALUES(?,?,NOW()) ON DUPLICATE KEY UPDATE meta_value=VALUES(meta_value),updated_at=NOW()");$st->execute([$key,(string)max(0,$count)]);
    }
    private static function json(array $v):?string{return $v?json_encode($v,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES):null;}
    private static function nullable(mixed $v,int $max):?string{$s=trim((string)($v??''));return $s===''?null:substr($s,0,$max);}
    private static function nullableUpper(mixed $v,int $max):?string{$s=self::nullable($v,$max);return $s===null?null:strtoupper($s);}
    private static function dateTime(mixed $v):?string{$s=trim((string)($v??''));if($s==='')return null;$ts=strtotime($s);return $ts===false?null:date('Y-m-d H:i:s',$ts);}
    private static function uuid():string
    {
        $d=random_bytes(16);$d[6]=chr((ord($d[6])&0x0f)|0x40);$d[8]=chr((ord($d[8])&0x3f)|0x80);$h=bin2hex($d);return substr($h,0,8).'-'.substr($h,8,4).'-'.substr($h,12,4).'-'.substr($h,16,4).'-'.substr($h,20,12);
    }
}
