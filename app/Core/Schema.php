<?php
declare(strict_types=1);
namespace HM5\Core;

final class Schema
{
    private static bool $checked=false;

    /** Production GET may perform a locked, idempotent 5.6-to-5.7 upgrade when AUTO_MIGRATE=1; never resets price/history tables. */
    public static function assertReady():void
    {
        if(self::$checked)return;$pdo=Db::pdo();
        try{$v=$pdo->query("SELECT meta_value FROM hm5_meta WHERE meta_key='schema_version'")->fetchColumn();}
        catch(\Throwable $e){throw new \RuntimeException('Database migration required. Run migrate.php before serving traffic.',0,$e);}
        if(in_array((string)$v,['5.6.0','5.7.0'],true) && Config::bool('AUTO_MIGRATE',true)){
            $lock=$pdo->query("SELECT GET_LOCK('hm5_schema_upgrade_580', 10)")->fetchColumn();
            if((int)$lock!==1)throw new \RuntimeException('Migration is locked by another request. Retry.');
            try{$now=(string)$pdo->query("SELECT meta_value FROM hm5_meta WHERE meta_key='schema_version'")->fetchColumn();if(in_array($now,['5.6.0','5.7.0'],true))self::migrate();$v=$pdo->query("SELECT meta_value FROM hm5_meta WHERE meta_key='schema_version'")->fetchColumn();}
            finally{$pdo->query("SELECT RELEASE_LOCK('hm5_schema_upgrade_580')");}
        }
        if((string)$v!==Config::version())throw new \RuntimeException('Database schema version '.(string)$v.' does not match application '.Config::version().'. Run migrate.php.');
        self::$checked=true;
    }

    /** Explicit deploy-time migration entrypoint. */
    public static function migrate():array
    {
        $version=Config::version();$pdo=Db::pdo();$before=null;
        try{$before=$pdo->query("SELECT meta_value FROM hm5_meta WHERE meta_key='schema_version'")->fetchColumn();}catch(\Throwable){}
        $sql=file_get_contents(Config::root().'/database/schema.sql');if($sql===false)throw new \RuntimeException('schema.sql missing');
        if(in_array((string)$before,['5.6.0','5.7.0'],true)){
            $files=(string)$before==='5.6.0'?['upgrade_570.sql','upgrade_580.sql']:['upgrade_580.sql'];
            foreach($files as $file){
                $upgrade=file_get_contents(Config::root().'/database/'.$file);
                if($upgrade===false)throw new \RuntimeException('Upgrade migration missing: '.$file);
                foreach(self::splitSql(preg_replace('/^\s*--[^\n]*$/m','',$upgrade)) as $statement){if(trim($statement)!=='')$pdo->exec($statement);}
            }
        }else{
            foreach(self::splitSql($sql) as $statement){if(trim($statement)!=='')$pdo->exec($statement);}
        }
        self::ensureCompatibility($pdo);self::seedAdmin($pdo);self::applyEnvironmentDefaults($pdo);
        $st=$pdo->prepare("INSERT INTO hm5_meta(meta_key,meta_value,updated_at) VALUES('schema_version',?,NOW()) ON DUPLICATE KEY UPDATE meta_value=VALUES(meta_value),updated_at=NOW()");$st->execute([$version]);
        $b=$pdo->prepare("INSERT INTO hm5_meta(meta_key,meta_value,updated_at) VALUES('build_version',?,NOW()) ON DUPLICATE KEY UPDATE meta_value=VALUES(meta_value),updated_at=NOW()");$b->execute([$version]);
        self::$checked=true;
        return ['ok'=>true,'from'=>$before===false?null:$before,'to'=>$version,'time'=>date(DATE_ATOM)];
    }

    /** Backward-compatible name for CLI tools from older builds. */
    public static function ensure():void{self::migrate();}

    private static function splitSql(string $sql):array
    {
        $out=[];$buf='';$inString=false;$quote='';$len=strlen($sql);
        for($i=0;$i<$len;$i++){$c=$sql[$i];if(!$inString&&($c==="'"||$c==='"')){$inString=true;$quote=$c;$buf.=$c;continue;}if($inString&&$c===$quote&&($i===0||$sql[$i-1]!=='\\')){$inString=false;$buf.=$c;continue;}if(!$inString&&$c===';'){$out[]=$buf;$buf='';continue;}$buf.=$c;}if(trim($buf)!=='')$out[]=$buf;return $out;
    }

    private static function columnExists(\PDO $pdo,string $table,string $column):bool
    {
        $st=$pdo->query('SHOW COLUMNS FROM `'.str_replace('`','',$table).'`');foreach($st->fetchAll() as $columnRow)if($columnRow['Field']===$column)return true;return false;
    }

    private static function ensureCompatibility(\PDO $pdo):void
    {
        $db=Config::get('DB_DATABASE',Config::get('DB_NAME',''));
        if(!self::columnExists($pdo,'hm5_admins','username'))$pdo->exec("ALTER TABLE hm5_admins ADD COLUMN username VARCHAR(80) NULL AFTER id");
        $st=$pdo->query('SHOW INDEX FROM hm5_admins');$hasUsernameIndex=false;foreach($st->fetchAll() as $indexRow){if(($indexRow['Column_name']??'')==='username'&&(int)($indexRow['Non_unique']??1)===0)$hasUsernameIndex=true;}if(!$hasUsernameIndex)$pdo->exec('CREATE UNIQUE INDEX uq_hm5_admin_username ON hm5_admins(username)');
        if(!self::columnExists($pdo,'hm5_sources','is_deleted'))$pdo->exec("ALTER TABLE hm5_sources ADD COLUMN is_deleted TINYINT(1) NOT NULL DEFAULT 0 AFTER is_enabled");
        if(!self::columnExists($pdo,'hm5_sources','config_json'))$pdo->exec('ALTER TABLE hm5_sources ADD COLUMN config_json JSON NULL AFTER source_url');
        if(!self::columnExists($pdo,'hm5_sources','health_class'))$pdo->exec("ALTER TABLE hm5_sources ADD COLUMN health_class VARCHAR(40) NOT NULL DEFAULT 'new' AFTER status");
        if(!self::columnExists($pdo,'hm5_sources','price_category'))$pdo->exec("ALTER TABLE hm5_sources ADD COLUMN price_category VARCHAR(40) NOT NULL DEFAULT 'metal_local' AFTER market_scope");
        $pdo->exec("UPDATE hm5_sources SET price_category=CASE WHEN code='cbe_usd_egp' THEN 'currency_official' WHEN market_scope='fx' THEN 'currency_market' WHEN market_scope='global' THEN 'metal_global' WHEN market_scope='local' THEN 'metal_local' ELSE 'mixed' END WHERE price_category IS NULL OR price_category='' OR price_category='metal_local'");
        $pdo->exec("UPDATE hm5_sources SET price_category='currency_official' WHERE code='cbe_usd_egp'");
        $pdo->exec("UPDATE hm5_sources SET price_category='currency_market' WHERE market_scope='fx' AND code<>'cbe_usd_egp'");
        try{$pdo->exec("ALTER TABLE hm5_market_current MODIFY basis ENUM('local_consensus','global_reference','theoretical','global_theoretical_fallback') NOT NULL DEFAULT 'local_consensus'");}catch(\Throwable){}
        foreach(['traffic_source VARCHAR(80) NULL','locale CHAR(2) NULL','country_code CHAR(2) NULL','asset VARCHAR(20) NULL','device_type VARCHAR(30) NULL','browser VARCHAR(60) NULL','os VARCHAR(60) NULL'] as $def){[$col]=explode(' ',$def,2);if(!self::columnExists($pdo,'hm5_analytics_events',$col))$pdo->exec("ALTER TABLE hm5_analytics_events ADD COLUMN {$def} AFTER referrer_host");}

        if(!self::columnExists($pdo,'hm5_candles','basis'))$pdo->exec("ALTER TABLE hm5_candles ADD COLUMN basis VARCHAR(40) NOT NULL DEFAULT 'live_market' AFTER samples");
        if(!self::columnExists($pdo,'hm5_candles','is_derived'))$pdo->exec("ALTER TABLE hm5_candles ADD COLUMN is_derived TINYINT(1) NOT NULL DEFAULT 0 AFTER basis");
        $pdo->exec("CREATE TABLE IF NOT EXISTS hm5_login_guard (guard_hash CHAR(64) PRIMARY KEY,failures INT NOT NULL DEFAULT 0,first_fail_at DATETIME NULL,last_fail_at DATETIME NULL,locked_until DATETIME NULL,updated_at DATETIME NOT NULL,INDEX idx_hm5_login_locked(locked_until)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    private static function seedAdmin(\PDO $pdo):void
    {
        $username=Config::get('ADMIN_USERNAME','admin');$email=Config::get('ADMIN_EMAIL','admin@example.com');$password=Config::get('ADMIN_PASSWORD');$st=$pdo->prepare('SELECT id,username FROM hm5_admins WHERE email=? OR username=? LIMIT 1');$st->execute([$email,$username]);$row=$st->fetch();if($row){if(empty($row['username']))$pdo->prepare('UPDATE hm5_admins SET username=?,updated_at=NOW() WHERE id=?')->execute([$username,(int)$row['id']]);return;}if(strlen($password)<16||preg_match('/change[_ -]?me|^password/i',$password))throw new \RuntimeException('Set a unique ADMIN_PASSWORD of at least 16 characters before provisioning the administrator.');$pdo->prepare('INSERT INTO hm5_admins(username,email,password_hash,is_active,created_at,updated_at) VALUES(?,?,?,1,NOW(),NOW())')->execute([$username,$email,password_hash($password,PASSWORD_DEFAULT)]);
    }

    private static function applyEnvironmentDefaults(\PDO $pdo):void
    {
        $market=max(45,Config::int('MARKET_REFRESH_SECONDS',60));$local=max(45,Config::int('LOCAL_REFRESH_SECONDS',90));$fx=max(60,Config::int('FX_REFRESH_SECONDS',300));$timeout=max(3,min(30,Config::int('REQUEST_TIMEOUT_SECONDS',12)));
        $pdo->prepare("UPDATE hm5_sources SET refresh_seconds=?,timeout_seconds=?,updated_at=NOW() WHERE last_attempt_at IS NULL AND status='new' AND market_scope='global' AND code<>'xaus_intraday' AND code<>'metals_dev_daily'")->execute([$market,$timeout]);
        $pdo->prepare("UPDATE hm5_sources SET refresh_seconds=?,timeout_seconds=?,updated_at=NOW() WHERE last_attempt_at IS NULL AND status='new' AND country_code IS NOT NULL AND market_scope IN ('local','mixed')")->execute([$local,$timeout]);
        $pdo->prepare("UPDATE hm5_sources SET refresh_seconds=?,timeout_seconds=?,updated_at=NOW() WHERE last_attempt_at IS NULL AND status='new' AND market_scope='fx'")->execute([$fx,$timeout]);
        $pdo->prepare("UPDATE hm5_sources SET refresh_seconds=86400,timeout_seconds=?,updated_at=NOW() WHERE code='metals_dev_daily' AND last_attempt_at IS NULL")->execute([$timeout]);
        if(trim(Config::get('METALS_DEV_API_KEY',''))!=='')$pdo->prepare("UPDATE hm5_sources SET is_enabled=1,status=IF(last_attempt_at IS NULL,'new',status),health_class=IF(last_attempt_at IS NULL,'new',health_class),next_due_at=COALESCE(next_due_at,NOW()),updated_at=NOW() WHERE code='metals_dev_lbma' AND is_deleted=0 AND last_attempt_at IS NULL")->execute();
    }
}
