<?php
declare(strict_types=1);
namespace HM5\Market;

final class ComparisonSvgRenderer
{
    /** @param array<string,array<string,mixed>> $countries */
    public static function render(array $countries,string $lang='ar'):string
    {
        $series=[];
        foreach($countries as $code=>$row){
            $pts=[];
            foreach(($row['points']??[]) as $p){
                $v=isset($p['v'])&&is_numeric($p['v'])?(float)$p['v']:null;
                $t=(string)($p['t']??'');
                $ts=$t!==''?strtotime($t):false;
                if($v===null||$ts===false)continue;
                $pts[]=['t'=>$t,'ts'=>(int)$ts,'v'=>$v];
            }
            if(count($pts)>1){
                $country=$row['country']??[];
                $series[]=['code'=>(string)$code,'name'=>$lang==='ar'?($country['name_ar']??$code):($country['name_en']??$code),'points'=>$pts];
            }
        }
        if(!$series)return '';
        $w=1000.0;$h=390.0;$p=['l'=>72.0,'r'=>24.0,'t'=>24.0,'b'=>42.0];$iw=$w-$p['l']-$p['r'];$ih=$h-$p['t']-$p['b'];
        $values=[];$times=[];
        foreach($series as $s)foreach($s['points'] as $pt){$values[]=$pt['v'];$times[]=$pt['ts'];}
        if(!$values||!$times)return '';
        $min=min(min($values),0.0);$max=max(max($values),0.0);$span=max(.2,$max-$min);$lo=$min-$span*.12;$hi=$max+$span*.12;$t0=min($times);$t1=max($times);$ts=max(1,$t1-$t0);
        $x=static fn(int $t):float=>$p['l']+(($t-$t0)/$ts)*$iw;
        $y=static fn(float $v):float=>$p['t']+(($hi-$v)/($hi-$lo))*$ih;
        $e=static fn($v):string=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_XML1,'UTF-8');
        $svg='<svg viewBox="0 0 1000 390" preserveAspectRatio="none" role="img" aria-label="'.($lang==='ar'?'الحركة النسبية للأسعار':'Relative price movement').'">';
        for($i=0;$i<=4;$i++){
            $yy=$p['t']+$i*$ih/4;$v=$hi-$i*($hi-$lo)/4;
            $svg.='<line class="cmp-grid" x1="'.$p['l'].'" y1="'.round($yy,2).'" x2="'.($w-$p['r']).'" y2="'.round($yy,2).'"/>';
            $svg.='<text class="cmp-axis" x="'.($p['l']-10).'" y="'.round($yy+4,2).'" text-anchor="end">'.$e(number_format($v,2,'.','').'%').'</text>';
        }
        $zero=$y(0.0);$svg.='<line class="cmp-zero" x1="'.$p['l'].'" y1="'.round($zero,2).'" x2="'.($w-$p['r']).'" y2="'.round($zero,2).'"/>';
        $tickSeries=$series[0]['points'];$ticks=min(5,max(2,count($tickSeries)));
        for($i=0;$i<$ticks;$i++){
            $idx=(int)round((count($tickSeries)-1)*($i/max(1,$ticks-1)));$pt=$tickSeries[$idx];$xx=$x($pt['ts']);$label=$lang==='ar'?date('d/m H:i',$pt['ts']):date('M d H:i',$pt['ts']);
            $svg.='<text class="cmp-axis" x="'.round($xx,2).'" y="'.($h-14).'" text-anchor="middle">'.$e($label).'</text>';
        }
        foreach($series as $i=>$s){
            $d='';$started=false;
            foreach($s['points'] as $pt){$xx=$x($pt['ts']);$yy=$y($pt['v']);$d.=($started?'L':'M').round($xx,2).' '.round($yy,2).' ';$started=true;}
            if($started)$svg.='<path class="cmp-series cmp-series-'.($i%4).'" d="'.$e(trim($d)).'"/>';
        }
        $svg.='</svg>';
        return $svg;
    }
}
