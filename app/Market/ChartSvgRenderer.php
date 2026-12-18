<?php
declare(strict_types=1);
namespace HM5\Market;

final class ChartSvgRenderer
{
    public static function render(array $chart, string $lang='ar', string $mode='line'):string
    {
        $mode=$mode==='candle'?'candle':'line';
        $points=[];
        foreach(($chart['points']??[]) as $p){
            if(!is_array($p))continue;
            $c=self::num($p['c']??null);if($c===null)continue;
            $points[]=[
                't'=>(string)($p['t']??''),
                'o'=>self::num($p['o']??null),
                'h'=>self::num($p['h']??null),
                'l'=>self::num($p['l']??null),
                'c'=>$c,
                'ema20'=>self::num($p['ema20']??null),
                'ema50'=>self::num($p['ema50']??null),
            ];
        }
        if(!$points)return '';
        $w=900;$h=340;$padL=72;$padR=18;$padT=18;$padB=42;$iw=$w-$padL-$padR;$ih=$h-$padT-$padB;
        $values=[];
        foreach($points as $p){
            $keys=$mode==='candle'?['o','h','l','c','ema20','ema50']:['c','ema20','ema50'];
            foreach($keys as $k)if($p[$k]!==null)$values[]=$p[$k];
        }
        if(!$values)return '';
        $lo=min($values);$hi=max($values);$gap=$hi-$lo;if(!($gap>0))$gap=max(1,abs($hi)*.004);$lo-=$gap*.12;$hi+=$gap*.12;
        $xy=static function(int $i,float $v)use($points,$padL,$padT,$iw,$ih,$lo,$hi):array{$x=$padL+(count($points)<=1?$iw/2:($i/(count($points)-1))*$iw);$y=$padT+(($hi-$v)/($hi-$lo))*$ih;return[$x,$y];};
        $path=static function(string $key)use($points,$xy):string{$d='';$started=false;foreach($points as $i=>$p){$v=$p[$key];if($v===null)continue;[$x,$y]=$xy($i,$v);$d.=($started?'L':'M').number_format($x,2,'.','').' '.number_format($y,2,'.','').' ';$started=true;}return trim($d);};
        $price=$path('c');$ema20=$path('ema20');$ema50=$path('ema50');
        $label=$lang==='ar'?($mode==='candle'?'رسم شموع سعر السوق':'الرسم البياني لسعر السوق'):($mode==='candle'?'Market candlestick chart':'Market price chart');
        $out='<svg class="mc-svg mc-ssr" viewBox="0 0 '.$w.' '.$h.'" role="img" aria-label="'.self::e($label).'">';
        $out.='<defs><linearGradient id="mc-ssr-area" x1="0" y1="0" x2="0" y2="1"><stop offset="0%" stop-color="#efb83f" stop-opacity=".24"/><stop offset="100%" stop-color="#efb83f" stop-opacity="0"/></linearGradient></defs>';
        for($i=0;$i<=5;$i++){$y=$padT+$ih*$i/5;$val=$hi-($hi-$lo)*$i/5;$out.='<line x1="'.$padL.'" y1="'.self::f($y).'" x2="'.($w-$padR).'" y2="'.self::f($y).'" class="mc-grid"/><text x="'.($padL-8).'" y="'.self::f($y+4).'" class="mc-axis" text-anchor="end">'.self::e(number_format($val,2,'.',',')).'</text>';}
        $ticks=min(5,max(2,count($points)));for($i=0;$i<$ticks;$i++){$idx=(int)round((count($points)-1)*($i/($ticks-1)));[$x]=$xy($idx,$points[$idx]['c']);$label=self::timeLabel($points[$idx]['t'],$lang);$out.='<text x="'.self::f($x).'" y="'.($h-12).'" class="mc-axis" text-anchor="middle">'.self::e($label).'</text>';}
        if($mode==='candle'){
            $step=count($points)>1?$iw/(count($points)-1):12;$cw=max(2,min(10,$step*.58));
            foreach($points as $i=>$p){
                if($p['o']===null||$p['h']===null||$p['l']===null||$p['c']===null)continue;
                [$x,$yh]=$xy($i,$p['h']);[, $yl]=$xy($i,$p['l']);[, $yo]=$xy($i,$p['o']);[, $yc]=$xy($i,$p['c']);$cls=$p['c']>=$p['o']?'mc-candle-up':'mc-candle-down';
                $out.='<line x1="'.self::f($x).'" y1="'.self::f($yh).'" x2="'.self::f($x).'" y2="'.self::f($yl).'" class="'.$cls.'"/>';
                $out.='<rect x="'.self::f($x-$cw/2).'" y="'.self::f(min($yo,$yc)).'" width="'.self::f($cw).'" height="'.self::f(max(1,abs($yc-$yo))).'" rx=".5" class="'.$cls.'"/>';
            }
        }elseif($price!==''){
            $first=$xy(0,$points[0]['c']);$last=$xy(count($points)-1,$points[count($points)-1]['c']);$area=$price.' L'.self::f($last[0]).' '.($h-$padB).' L'.self::f($first[0]).' '.($h-$padB).' Z';$out.='<path d="'.self::e($area).'" class="mc-area" fill="url(#mc-ssr-area)"/><path d="'.self::e($price).'" class="mc-line"/>';
        }
        if($ema20!=='')$out.='<path d="'.self::e($ema20).'" class="mc-ema20"/>';if($ema50!=='')$out.='<path d="'.self::e($ema50).'" class="mc-ema50"/>';
        return $out.'</svg>';
    }
    private static function num(mixed $v):?float{$n=is_numeric($v)?(float)$v:NAN;return is_finite($n)?$n:null;}
    private static function f(float $v):string{return number_format($v,2,'.','');}
    private static function e(string $v):string{return htmlspecialchars($v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
    private static function timeLabel(string $t,string $lang):string{try{$d=new \DateTimeImmutable(str_replace('T',' ',$t));return $d->format('H:i');}catch(\Throwable){return substr($t,11,5);}}
}
