<?php
declare(strict_types=1);
namespace HM5\Market;

final class Parsing
{
    public static function text(string $html):string
    {
        $html=preg_replace('/<script\b[^>]*>.*?<\/script>/isu',' ',$html)??$html;
        $html=preg_replace('/<style\b[^>]*>.*?<\/style>/isu',' ',$html)??$html;
        // Preserve structural boundaries before removing HTML tags. PHP strip_tags() can
        // concatenate adjacent table cells (e.g. "US Dollar48.5248.66"), which makes
        // numeric market/FX parsing ambiguous. Replacing tags with a single space keeps
        // provider rows readable while the whitespace normalization below stays cheap.
        $html=preg_replace('/<[^>]+>/u',' ',$html)??$html;
        $text=html_entity_decode($html,ENT_QUOTES|ENT_HTML5,'UTF-8');
        $text=str_replace(["\xc2\xa0","\xe2\x80\x8f","\xe2\x80\x8e",'٬','،'],[' ','','','',','],$text);
        $text=self::arabicDigits($text);
        return trim((string)preg_replace('/\s+/u',' ',$text));
    }
    public static function arabicDigits(string $text):string
    {
        return strtr($text,['٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9','٫'=>'.']);
    }
    public static function num(string|int|float|null $v):?float
    {
        if($v===null)return null;if(is_int($v)||is_float($v))return is_finite((float)$v)?(float)$v:null;
        $s=self::arabicDigits(trim($v));$s=str_replace(['%','ج.م','جنيه','EGP','$','USD','AED','SAR',' '],'',$s);
        if(substr_count($s,',')>0&&substr_count($s,'.')===0){
            $parts=explode(',',$s);$last=end($parts);if(strlen((string)$last)<=2&&count($parts)===2)$s=str_replace(',','.',$s);else$s=str_replace(',','',$s);
        }else$s=str_replace(',','',$s);
        $s=preg_replace('/[^0-9+\-.]/','',$s)??'';if($s===''||$s==='-'||$s==='+')return null;$n=(float)$s;return is_finite($n)?$n:null;
    }
    public static function quote(string $country,string $asset,string $purity,string $currency,?float $sell,?float $buy=null,?float $change=null,?float $changePct=null,?string $sourceTime=null,array $meta=[]):array
    {
        $sell=($sell!==null&&is_finite($sell)&&$sell>0)?$sell:null;
        $buy=($buy!==null&&is_finite($buy)&&$buy>0)?$buy:null;
        // Data-integrity guard: a local buy price must be economically comparable to
        // the sell price in the same currency/unit. This rejects parser mistakes such
        // as a movement value (e.g. 0.75) being mistaken for a silver buy price (~107).
        if($sell!==null&&$buy!==null){
            $validated=self::validLocalBuy($sell,$buy);
            if($validated===null){$meta['rejected_buy']=$buy;$meta['rejected_buy_ratio']=$buy/$sell;$buy=null;}else{$buy=$validated;}
        }
        $mid=$sell!==null&&$buy!==null?($sell+$buy)/2:($sell??$buy);
        return ['country_code'=>$country,'asset'=>$asset,'purity'=>$purity,'currency'=>$currency,'unit'=>'gram','sell'=>$sell,'buy'=>$buy,'mid'=>$mid,'change_value'=>$change,'change_percent'=>$changePct,'source_timestamp'=>$sourceTime,'meta'=>$meta];
    }
    public static function validLocalBuy(?float $sell,?float $buy):?float
    {
        if($sell===null||$buy===null||!is_finite($sell)||!is_finite($buy)||$sell<=0||$buy<=0)return null;
        $ratio=$buy/$sell;
        $min=max(0.10,min(0.95,(float)\HM5\Core\Config::get('LOCAL_BUY_MIN_RATIO','0.55')));
        $max=max(1.00,min(1.50,(float)\HM5\Core\Config::get('LOCAL_BUY_MAX_RATIO','1.05')));
        return ($ratio>=$min&&$ratio<=$max)?$buy:null;
    }

    public static function globalQuote(string $asset,float $price,?string $sourceTime=null,array $meta=[]):array
    {
        return ['country_code'=>'GL','asset'=>$asset,'purity'=>'spot','currency'=>'USD','unit'=>'toz','sell'=>$price,'buy'=>$price,'mid'=>$price,'change_value'=>null,'change_percent'=>null,'source_timestamp'=>$sourceTime,'meta'=>$meta];
    }
    public static function isoDate(?string $value):?string
    {
        if(!$value)return null;try{return (new \DateTimeImmutable($value))->format('Y-m-d H:i:s');}catch(\Throwable){return null;}
    }
}
