<?php
declare(strict_types=1);
namespace HM5\Core;

final class MaintenanceService
{
    private const TABLE_KEYS=[
        'hm5_source_runs'=>'maintenance_source_runs_limit',
        'hm5_analytics_events'=>'maintenance_analytics_limit',
        'hm5_update_runs'=>'maintenance_update_runs_limit',
        'hm5_update_steps'=>'maintenance_update_steps_limit',
        'hm5_page_refresh_logs'=>'maintenance_page_refresh_limit',
        'hm5_admin_logs'=>'maintenance_admin_logs_limit',
    ];
    public static function limit(string $table):int
    {
        if(!isset(self::TABLE_KEYS[$table]))throw new \InvalidArgumentException('Table not allowed');
        $default=$table==='hm5_admin_logs'?10000:3000;
        return max(100,min(1000000,(int)SiteSettings::get(self::TABLE_KEYS[$table],(string)$default)));
    }
    /** Delete the oldest records only, retaining recent history and avoiding full-table wipes. */
    public static function pruneTable(string $table,bool $manual=false):int
    {
        if(!isset(self::TABLE_KEYS[$table]))throw new \InvalidArgumentException('Table not allowed');
        $pdo=Db::pdo();$limit=self::limit($table);$lock='hm5_prune_'.$table;
        try{
            $st=$pdo->prepare('SELECT GET_LOCK(?,0)');$st->execute([$lock]);if((int)$st->fetchColumn()!==1)return 0;
            $count=(int)$pdo->query("SELECT COUNT(*) FROM {$table}")->fetchColumn();
            if($count<$limit&&!$manual)return 0;
            $retain=max(0,(int)floor($limit*.8));$toDelete=max(0,$count-$retain);$deleted=0;
            while($toDelete>0){$batch=min(500,$toDelete);$n=$pdo->exec("DELETE FROM {$table} ORDER BY id ASC LIMIT {$batch}");$deleted+=(int)$n;if(!$n)break;$toDelete-=(int)$n;}
            $key='log_count_'.$table;$s=$pdo->prepare("INSERT INTO hm5_meta(meta_key,meta_value,updated_at) VALUES(?,?,NOW()) ON DUPLICATE KEY UPDATE meta_value=VALUES(meta_value),updated_at=NOW()");$s->execute([$key,(string)max(0,$count-$deleted)]);
            return $deleted;
        }finally{try{$st=$pdo->prepare('SELECT RELEASE_LOCK(?)');$st->execute([$lock]);}catch(\Throwable){}}
    }
    /** Dedicated admin sessions only; never touch unrelated PHP applications' session files. */
    public static function sessionDirectory():string{return Config::root().'/storage/sessions';}
    public static function cleanSessions(bool $manual=false):array
    {
        $dir=self::sessionDirectory();if(!is_dir($dir)&&!@mkdir($dir,0700,true)&&!is_dir($dir))return ['deleted'=>0,'remaining'=>0,'error'=>'sessions_dir_unwritable'];
        $limit=max(100,min(100000,(int)SiteSettings::get('maintenance_sessions_limit','3000')));
        $lock=@fopen($dir.'/.cleanup.lock','c+');if(!$lock||!flock($lock,LOCK_EX|LOCK_NB))return ['deleted'=>0,'remaining'=>null];
        try{
            $files=[];$ttl=max(1440,(int)ini_get('session.gc_maxlifetime'));$now=time();$current=session_status()===PHP_SESSION_ACTIVE?session_id():'';
            // During session startup, an existing admin cookie must be protected before session_start().
            if($current==='' && isset($_COOKIE['hm5_admin']) && is_string($_COOKIE['hm5_admin']) && preg_match('/^[A-Za-z0-9,-]{16,128}$/D',$_COOKIE['hm5_admin']))$current=$_COOKIE['hm5_admin'];
            foreach(new \DirectoryIterator($dir) as $entry){if(!$entry->isFile()||!str_starts_with($entry->getFilename(),'sess_'))continue;$files[$entry->getPathname()]=$entry->getMTime();}
            $deleted=0;foreach($files as $path=>$ts){if($current!==''&&basename($path)==='sess_'.$current)continue;if($ts<$now-$ttl&&!is_link($path)&&@unlink($path)){$deleted++;unset($files[$path]);}}
            if(count($files)>=$limit||$manual){asort($files,SORT_NUMERIC);$target=(int)floor($limit*.8);$remove=max(0,count($files)-$target);foreach($files as $path=>$ts){if($remove<=0)break;if($current!==''&&basename($path)==='sess_'.$current)continue;if(!is_link($path)&&@unlink($path)){$deleted++;$remove--;unset($files[$path]);}}}
            return ['deleted'=>$deleted,'remaining'=>count($files),'limit'=>$limit];
        }finally{flock($lock,LOCK_UN);fclose($lock);}
    }
    public static function all(bool $manual=true):array
    {
        $out=['sessions'=>self::cleanSessions($manual),'logs'=>[]];foreach(array_keys(self::TABLE_KEYS) as $t)$out['logs'][$t]=self::pruneTable($t,$manual);return $out;
    }
}
