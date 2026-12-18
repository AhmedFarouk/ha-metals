<?php
declare(strict_types=1);
namespace HM5\Market\Adapters;

use HM5\Core\{Config,Db};
use HM5\Http\HttpClient;
use HM5\Market\{AdapterResult,Parsing,SourceAdapter};
use DateTimeImmutable;
use DateTimeZone;

final class MetalsDevAdapter implements SourceAdapter
{
    public function fetch(array $source):AdapterResult
    {
        $key=Config::get('METALS_DEV_API_KEY','');
        if($key==='') return new AdapterResult(true,[],[],[],'skipped: METALS_DEV_API_KEY is empty',0,0,86400,false);
        [$allowed,$next,$reason]=$this->scheduleGate();
        if(!$allowed) return new AdapterResult(true,[],[],[],'skipped: '.$reason,0,0,$next,false);
        $max=max(1,Config::int('METALS_DEV_MAX_REQUESTS_PER_MONTH',25));
        $month=(new DateTimeImmutable('now',new DateTimeZone('UTC')))->format('Ym');
        $used=$this->usage($month);
        if($used >= $max){
            return new AdapterResult(true,[],[],[],'quota exhausted '.$used.'/'.$max,0,0,$this->secondsUntilNextMonthWindow(),false);
        }
        $this->incrementUsage($month);
        $url='https://api.metals.dev/v1/latest?api_key='.rawurlencode($key).'&currency=USD&unit=toz';
        $r=(new HttpClient())->get($url,(int)($source['timeout_seconds']??12),['Accept: application/json']);
        if(!$r['ok']) return new AdapterResult(false,[],[],[],'Metals.dev HTTP '.$r['code'].' '.$r['error'],$r['code'],$r['duration_ms'],$this->secondsUntilNextWindow());
        $j=json_decode($r['body'],true);
        if(!is_array($j)||($j['status']??'')!=='success') return new AdapterResult(false,[],[],[],'Metals.dev invalid response',$r['code'],$r['duration_ms'],$this->secondsUntilNextWindow());
        $ts=Parsing::isoDate((string)($j['timestamp']??''));
        $quotes=[];
        foreach(['gold','silver'] as $asset){
            $v=Parsing::num($j['metals'][$asset]??null);
            if($v&&$v>0)$quotes[]=Parsing::globalQuote($asset,$v,$ts,['source'=>'metals.dev','quota_used'=>$used+1,'quota_max'=>$max]);
        }
        if(!$quotes) return new AdapterResult(false,[],[],[],'Metals.dev metals missing',$r['code'],$r['duration_ms'],$this->secondsUntilNextWindow());
        return new AdapterResult(true,$quotes,[],[],'ok · quota '.($used+1).'/'.$max,$r['code'],$r['duration_ms'],$this->secondsUntilNextWindow());
    }

    public function parse(string $body,int $httpCode=200,int $durationMs=0):AdapterResult
    {
        $j=json_decode($body,true);$quotes=[];$ts=is_array($j)?Parsing::isoDate((string)($j['timestamp']??'')):null;
        if(is_array($j))foreach(['gold','silver'] as $asset){$v=Parsing::num($j['metals'][$asset]??null);if($v&&$v>0)$quotes[]=Parsing::globalQuote($asset,$v,$ts,['source'=>'metals.dev']);}
        return new AdapterResult((bool)$quotes,$quotes,[],[],$quotes?'ok':'invalid metals.dev json',$httpCode,$durationMs);
    }

    private function usage(string $month):int
    {
        $st=Db::pdo()->prepare('SELECT meta_value FROM hm5_meta WHERE meta_key=?');$st->execute(['metals_dev_usage_'.$month]);return (int)($st->fetchColumn()?:0);
    }
    private function incrementUsage(string $month):void
    {
        $key='metals_dev_usage_'.$month;$pdo=Db::pdo();$st=$pdo->prepare("INSERT INTO hm5_meta(meta_key,meta_value,updated_at) VALUES(?,'1',NOW()) ON DUPLICATE KEY UPDATE meta_value=CAST(meta_value AS UNSIGNED)+1,updated_at=NOW()");$st->execute([$key]);
    }
    private function scheduleGate():array
    {
        $tz=new DateTimeZone(Config::get('METALS_DEV_MARKET_TIMEZONE','Europe/London'));$now=new DateTimeImmutable('now',$tz);
        [$h,$m]=array_map('intval',array_pad(explode(':',Config::get('METALS_DEV_DAILY_AFTER','16:15'),2),2,'0'));
        $today=$now->setTime(max(0,min(23,$h)),max(0,min(59,$m)));
        if($this->businessDay($now)&&$now>=$today)return [true,0,'allowed'];
        $target=$this->nextWindow($now,false);
        return [false,max(60,$target->getTimestamp()-$now->getTimestamp()),'waiting for daily window'];
    }
    private function secondsUntilNextWindow():int
    {
        $tz=new DateTimeZone(Config::get('METALS_DEV_MARKET_TIMEZONE','Europe/London'));$now=new DateTimeImmutable('now',$tz);$n=$this->nextWindow($now,true);return max(3600,$n->getTimestamp()-$now->getTimestamp());
    }
    private function secondsUntilNextMonthWindow():int
    {
        $tz=new DateTimeZone(Config::get('METALS_DEV_MARKET_TIMEZONE','Europe/London'));$now=new DateTimeImmutable('now',$tz);$first=$now->modify('first day of next month')->setTime(0,0);$n=$this->nextWindow($first,false);return max(3600,$n->getTimestamp()-$now->getTimestamp());
    }
    private function nextWindow(DateTimeImmutable $from,bool $strictNext):DateTimeImmutable
    {
        [$h,$m]=array_map('intval',array_pad(explode(':',Config::get('METALS_DEV_DAILY_AFTER','16:15'),2),2,'0'));
        $d=$from->setTime(max(0,min(23,$h)),max(0,min(59,$m)));
        if($strictNext||$from>$d)$d=$d->modify('+1 day');
        for($i=0;$i<370&&!$this->businessDay($d);$i++)$d=$d->modify('+1 day');
        return $d;
    }
    private function businessDay(DateTimeImmutable $d):bool
    {
        $n=(int)$d->format('N');if($n>=6)return false;
        $closed=array_filter(array_map('trim',explode(',',Config::get('METALS_DEV_CLOSED_DATES',''))));if(in_array($d->format('Y-m-d'),$closed,true))return false;
        if(!Config::bool('METALS_DEV_SKIP_UK_BANK_HOLIDAYS',true))return true;
        return !in_array($d->format('Y-m-d'),$this->ukBankHolidays((int)$d->format('Y')),true);
    }
    private function ukBankHolidays(int $y):array
    {
        $tz=new DateTimeZone(Config::get('METALS_DEV_MARKET_TIMEZONE','Europe/London'));$out=[];
        $observe=function(DateTimeImmutable $d)use(&$out){$n=(int)$d->format('N');if($n===6)$d=$d->modify('+2 days');elseif($n===7)$d=$d->modify('+1 day');$out[]=$d->format('Y-m-d');};
        $observe(new DateTimeImmutable("$y-01-01",$tz));
        $e=$this->easterSunday($y,$tz);$out[]=$e->modify('-2 days')->format('Y-m-d');$out[]=$e->modify('+1 day')->format('Y-m-d');
        $out[]=(new DateTimeImmutable("first monday of May $y",$tz))->format('Y-m-d');
        $out[]=(new DateTimeImmutable("last monday of May $y",$tz))->format('Y-m-d');
        $out[]=(new DateTimeImmutable("last monday of August $y",$tz))->format('Y-m-d');
        $xmas=new DateTimeImmutable("$y-12-25",$tz);$boxing=new DateTimeImmutable("$y-12-26",$tz);$out[]=$xmas->format('Y-m-d');$out[]=$boxing->format('Y-m-d');
        $occupied=$out;
        foreach([$xmas,$boxing] as $d){if((int)$d->format('N')>=6){$obs=$d->modify('next monday');while(in_array($obs->format('Y-m-d'),$occupied,true))$obs=$obs->modify('+1 day');$out[]=$obs->format('Y-m-d');$occupied[]=$obs->format('Y-m-d');}}
        return array_values(array_unique($out));
    }
    private function easterSunday(int $y,DateTimeZone $tz):DateTimeImmutable
    {
        $a=$y%19;$b=intdiv($y,100);$c=$y%100;$d=intdiv($b,4);$e=$b%4;$f=intdiv($b+8,25);$g=intdiv($b-$f+1,3);$h=(19*$a+$b-$d-$g+15)%30;$i=intdiv($c,4);$k=$c%4;$l=(32+2*$e+2*$i-$h-$k)%7;$m=intdiv($a+11*$h+22*$l,451);$month=intdiv($h+$l-7*$m+114,31);$day=(($h+$l-7*$m+114)%31)+1;return new DateTimeImmutable(sprintf('%04d-%02d-%02d',$y,$month,$day),$tz);
    }
}
