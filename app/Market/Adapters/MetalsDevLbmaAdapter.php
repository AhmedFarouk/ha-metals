<?php
declare(strict_types=1);
namespace HM5\Market\Adapters;

use HM5\Core\{Config,Db};
use HM5\Http\HttpClient;
use HM5\Market\{AdapterResult,Parsing,SourceAdapter};

/** LBMA authority reference. Uses the same monthly Metals.dev quota ledger as the daily reference. */
final class MetalsDevLbmaAdapter implements SourceAdapter
{
    public function fetch(array $source):AdapterResult
    {
        $key=Config::get('METALS_DEV_API_KEY','');if($key==='')return new AdapterResult(true,[],[],[],'skipped: METALS_DEV_API_KEY is empty',0,0,86400,false);
        $month=date('Ym');$max=max(1,Config::int('METALS_DEV_MAX_REQUESTS_PER_MONTH',25));$meta='metals_dev_usage_'.$month;$st=Db::pdo()->prepare('SELECT meta_value FROM hm5_meta WHERE meta_key=?');$st->execute([$meta]);$used=(int)($st->fetchColumn()?:0);if($used>=$max)return new AdapterResult(true,[],[],[],'quota exhausted '.$used.'/'.$max,0,0,86400,false);
        Db::pdo()->prepare("INSERT INTO hm5_meta(meta_key,meta_value,updated_at) VALUES(?,'1',NOW()) ON DUPLICATE KEY UPDATE meta_value=CAST(meta_value AS UNSIGNED)+1,updated_at=NOW()")->execute([$meta]);
        $url='https://api.metals.dev/v1/metal/authority?api_key='.rawurlencode($key).'&authority=lbma&currency=USD&unit=toz';$r=(new HttpClient())->get($url,(int)($source['timeout_seconds']??12),['Accept: application/json']);if(!$r['ok'])return new AdapterResult(false,[],[],[],'LBMA HTTP '.$r['code'].' '.$r['error'],$r['code'],$r['duration_ms'],86400);
        $j=json_decode($r['body'],true);if(!is_array($j)||($j['status']??'')!=='success')return new AdapterResult(false,[],[],[],'Invalid LBMA response',$r['code'],$r['duration_ms'],86400);$quotes=[];$ts=Parsing::isoDate((string)($j['timestamp']??''));
        foreach([['lbma_gold_pm','gold'],['lbma_gold_am','gold'],['lbma_silver','silver']] as [$keyName,$asset]){if(!isset($j['rates'][$keyName]))continue;$v=Parsing::num($j['rates'][$keyName]);if($v&&$v>0)$quotes[]=Parsing::globalQuote($asset,$v,$ts,['provider'=>'Metals.dev','authority'=>'LBMA','benchmark'=>$keyName]);}
        return new AdapterResult((bool)$quotes,$quotes,[],[],$quotes?'ok':'No LBMA rates',$r['code'],$r['duration_ms'],86400);
    }
}
