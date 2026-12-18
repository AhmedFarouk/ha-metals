<?php
declare(strict_types=1);
namespace HM5\Core;

use PDO;
use PDOException;

final class Db
{
    private static ?PDO $pdo=null;
    public static function pdo():PDO
    {
        if(self::$pdo) return self::$pdo;
        $host=Config::get('DB_HOST','localhost');
        $port=Config::int('DB_PORT',3306);
        $db=Config::get('DB_DATABASE',Config::get('DB_NAME',''));
        $user=Config::get('DB_USERNAME',Config::get('DB_USER',''));
        $pass=Config::get('DB_PASSWORD',Config::get('DB_PASS',''));
        if($db===''||$user==='') throw new \RuntimeException('Database configuration missing in .env');
        $charset=Config::get('DB_CHARSET','utf8mb4');
        $dsn="mysql:host={$host};port={$port};dbname={$db};charset={$charset}";
        self::$pdo=new PDO($dsn,$user,$pass,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
        $offset=(new \DateTimeImmutable('now',new \DateTimeZone(Config::get('APP_TIMEZONE','Africa/Cairo'))))->format('P');self::$pdo->exec("SET time_zone = ".self::$pdo->quote($offset));
        return self::$pdo;
    }
    public static function tx(callable $fn):mixed
    {
        $pdo=self::pdo();
        for($attempt=0;$attempt<3;$attempt++){
            $pdo->beginTransaction();
            try{$r=$fn($pdo);$pdo->commit();return $r;}
            catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();$code=$e instanceof \PDOException ? (int)($e->errorInfo[1]??0):0;
                if(!in_array($code,[1213,1205],true)||$attempt===2)throw $e;
                usleep((50000+random_int(0,50000))*($attempt+1));
            }
        }
        throw new \RuntimeException('Transaction retry exhausted');
    }
}
