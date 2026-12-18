<?php
declare(strict_types=1);
namespace HM5\Ads;
use HM5\Core\{Db,Config,ImageOptimizer};

final class AdService {
    public const SLOTS=['header'=>'أسفل الهيدر','content'=>'وسط المحتوى','footer'=>'قبل الفوتر'];
    public const RECOMMENDED=['header'=>[1600,480],'content'=>[1200,600],'footer'=>[1600,420]];
    public function all():array{return Db::pdo()->query('SELECT * FROM hm5_ads ORDER BY id DESC')->fetchAll();}
    public function bookings():array{return Db::pdo()->query('SELECT * FROM hm5_ad_bookings ORDER BY id DESC')->fetchAll();}
    /** Management KPIs are aggregates only: no visitor identifiers or tracking pixels. */
    public function summary():array {
        $pdo=Db::pdo();
        $ads=$pdo->query("SELECT COUNT(*) total,SUM(a.status='active' AND a.deleted_at IS NULL AND (a.starts_at IS NULL OR a.starts_at<=NOW()) AND (a.ends_at IS NULL OR a.ends_at>NOW()) AND (a.booking_id IS NULL OR (b.status='confirmed' AND b.starts_at<=NOW() AND b.ends_at>NOW()))) active,SUM(a.status='active' AND a.deleted_at IS NULL AND a.starts_at>NOW()) upcoming,SUM(a.deleted_at IS NULL AND a.ends_at<=NOW()) expired FROM hm5_ads a LEFT JOIN hm5_ad_bookings b ON a.booking_id=b.id")->fetch()?:[];
        $books=$pdo->query("SELECT COUNT(*) total,SUM(status='confirmed' AND starts_at<=NOW() AND ends_at>NOW()) current_bookings,COALESCE(SUM(CASE WHEN status='confirmed' THEN amount ELSE 0 END),0) confirmed_value FROM hm5_ad_bookings")->fetch()?:[];
        return ['total'=>(int)($ads['total']??0),'active'=>(int)($ads['active']??0),'upcoming'=>(int)($ads['upcoming']??0),'expired'=>(int)($ads['expired']??0),'bookings'=>(int)($books['total']??0),'current_bookings'=>(int)($books['current_bookings']??0),'confirmed_value'=>(float)($books['confirmed_value']??0)];
    }
    private static function date(mixed $v):?string{$v=trim((string)$v);if($v==='')return null;$v=str_replace('T',' ',$v);$date=\DateTimeImmutable::createFromFormat('!Y-m-d H:i',substr($v,0,16));return $date&&$date->format('Y-m-d H:i')===substr($v,0,16)?$date->format('Y-m-d H:i:s'):null;}
    private static function storeImage(array $file):string {
        return ImageOptimizer::uploaded($file,'ads',1600,1200,8*1024*1024,500*1024);
    }
    public function bookingSave(array $v):void {
        $id=(int)($v['id']??0);$slot=(string)($v['slot']??'header');$status=(string)($v['status']??'pending');$start=self::date($v['starts_at']??'');$end=self::date($v['ends_at']??'');$name=trim((string)($v['advertiser_name']??''));
        if(!$name||!isset(self::SLOTS[$slot])||!in_array($status,['pending','confirmed','cancelled'],true)||!$start||!$end||$end<=$start)throw new \InvalidArgumentException('بيانات الحجز أو التواريخ غير صحيحة');
        $currency=strtoupper((string)($v['currency']??'EGP'));if(!preg_match('/^[A-Z]{3}$/',$currency))$currency='EGP';
        $args=[substr($name,0,190),substr((string)($v['advertiser_email']??''),0,190),substr((string)($v['advertiser_phone']??''),0,50),$slot,$start,$end,$status,max(0,(float)($v['amount']??0)),$currency,substr((string)($v['notes']??''),0,2000)];$pdo=Db::pdo();
        if($id>0)$pdo->prepare('UPDATE hm5_ad_bookings SET advertiser_name=?,advertiser_email=?,advertiser_phone=?,slot=?,starts_at=?,ends_at=?,status=?,amount=?,currency=?,notes=?,updated_at=NOW() WHERE id=?')->execute([...$args,$id]);
        else $pdo->prepare('INSERT INTO hm5_ad_bookings(advertiser_name,advertiser_email,advertiser_phone,slot,starts_at,ends_at,status,amount,currency,notes,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,NOW(),NOW())')->execute($args);
    }
    public function save(array $v):void {
        $id=(int)($v['id']??0);$slot=(string)($v['slot']??'header');$type=(string)($v['type']??'image_text');$transition=(string)($v['transition_type']??'slide');$status=(string)($v['status']??'draft');$start=self::date($v['starts_at']??'');$end=self::date($v['ends_at']??'');$url=trim((string)($v['link_url']??''));
        if(!isset(self::SLOTS[$slot])||!in_array($type,['image','image_text','text'],true)||!in_array($transition,['slide','fade'],true)||!in_array($status,['draft','active','paused'],true)||((trim((string)($v['starts_at']??''))!==''&&!$start)||(trim((string)($v['ends_at']??''))!==''&&!$end))||($start&&$end&&$end<=$start))throw new \InvalidArgumentException('إعدادات الإعلان أو صيغة التاريخ غير صحيحة');
        if($url!==''&&(!filter_var($url,FILTER_VALIDATE_URL)||!in_array(strtolower((string)parse_url($url,PHP_URL_SCHEME)),['https','http'],true)))throw new \InvalidArgumentException('عنوان الرابط غير مسموح');
        $pdo=Db::pdo();$booking=(int)($v['booking_id']??0);
        if($booking>0){$q=$pdo->prepare("SELECT COUNT(*) FROM hm5_ad_bookings WHERE id=? AND slot=? AND status='confirmed'");$q->execute([$booking,$slot]);if(!(int)$q->fetchColumn())throw new \InvalidArgumentException('الحجز غير مؤكد أو لا يطابق المساحة');}
        $image=$id>0?(string)($pdo->query('SELECT image_path FROM hm5_ads WHERE id='.$id)->fetchColumn()?:''):'';
        if(!empty($_FILES['ad_image']['name']))$image=self::storeImage($_FILES['ad_image']);
        if($type!=='text'&&$image==='')throw new \InvalidArgumentException('صورة الإعلان مطلوبة');
        $args=[$booking?:null,$slot,$type,substr((string)($v['title_ar']??''),0,240),substr((string)($v['title_en']??''),0,240),substr((string)($v['body_ar']??''),0,1200),substr((string)($v['body_en']??''),0,1200),$image,$url,$transition,$status,$start,$end,max(0,min(99999,(int)($v['sort_order']??100)))];
        if($id>0)$pdo->prepare('UPDATE hm5_ads SET booking_id=?,slot=?,type=?,title_ar=?,title_en=?,body_ar=?,body_en=?,image_path=?,link_url=?,transition_type=?,status=?,starts_at=?,ends_at=?,sort_order=?,updated_at=NOW() WHERE id=? AND deleted_at IS NULL')->execute([...$args,$id]);
        else $pdo->prepare('INSERT INTO hm5_ads(booking_id,slot,type,title_ar,title_en,body_ar,body_en,image_path,link_url,transition_type,status,starts_at,ends_at,sort_order,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,NOW(),NOW())')->execute($args);
    }
    public function status(int $id,string $action):void {
        if($id<1||!in_array($action,['active','paused','delete'],true))throw new \InvalidArgumentException('حالة الإعلان غير صحيحة');
        if($action==='delete')Db::pdo()->prepare("UPDATE hm5_ads SET status='paused',deleted_at=NOW(),updated_at=NOW() WHERE id=?")->execute([$id]);
        else Db::pdo()->prepare('UPDATE hm5_ads SET status=?,updated_at=NOW() WHERE id=? AND deleted_at IS NULL')->execute([$action,$id]);
    }
    /** Preserve intrinsic dimensions in HTML to prevent layout shifts while images load. */
    public static function imageInfo(string $path):array {
        if(!preg_match('#^/public/uploads/ads/[a-f0-9]{32}\.(?:webp|png|jpg|jpeg)$#D',$path))return [0,0,0];
        $file=Config::root().$path;
        if(!is_file($file))return [0,0,0];
        $info=@getimagesize($file);
        return [(int)($info[0]??0),(int)($info[1]??0),(int)(filesize($file)?:0)];
    }
    public function html(string $slot,string $lang):string {
        if(!isset(self::SLOTS[$slot]))return '';
        try{$st=Db::pdo()->prepare("SELECT a.* FROM hm5_ads a LEFT JOIN hm5_ad_bookings b ON a.booking_id=b.id WHERE a.slot=? AND a.status='active' AND a.deleted_at IS NULL AND (a.starts_at IS NULL OR a.starts_at<=NOW()) AND (a.ends_at IS NULL OR a.ends_at>NOW()) AND (a.booking_id IS NULL OR (b.status='confirmed' AND b.starts_at<=NOW() AND b.ends_at>NOW())) ORDER BY a.sort_order,a.id DESC LIMIT 20");$st->execute([$slot]);$items=$st->fetchAll();}catch(\Throwable){return '';}if(!$items)return '';
        $e=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');
        $pureImages=true;$naturalWidth=0;
        foreach($items as $a){
            if($a['type']!=='image'||empty($a['image_path']))$pureImages=false;
            [$iw]=self::imageInfo((string)($a['image_path']??''));
            $naturalWidth=max($naturalWidth,$iw);
        }
        $layout=$pureImages?' data-hm-ad-pure-image="1"':'';
        $widthStyle=$pureImages&&$naturalWidth>0?' style="--hm-ad-natural-width:'.min(1480,$naturalWidth).'px"':'';
        $html='<section class="hm-ad-zone hm-ad-'.$slot.'" data-ad-slider="'.$e($items[0]['transition_type']).'"'.$layout.$widthStyle.' aria-label="'.($lang==='ar'?'إعلانات':'Sponsored messages').'"><div class="hm-ad-stack">';
        foreach($items as $i=>$a){
            $title=(string)($a['title_'.$lang]?:$a['title_ar']);$body=(string)($a['body_'.$lang]?:$a['body_ar']);
            $type=(string)$a['type'];
            $inner='<div class="hm-ad-card hm-ad-card--'.$e($type).'">';
            if($type!=='text'&&!empty($a['image_path'])){
                [$iw,$ih]=self::imageInfo((string)$a['image_path']);
                $dimensions=$iw>0&&$ih>0?' width="'.$iw.'" height="'.$ih.'"':'';
                $loading=$i===0&&$slot==='header'?'eager':'lazy';
                $inner.='<img loading="'.$loading.'" decoding="async"'.$dimensions.' src="'.$e(Config::basePath().$a['image_path']).'" alt="'.$e($title).'">';
            }
            if($type!=='image')$inner.='<div class="hm-ad-copy">'.($title?'<h3>'.$e($title).'</h3>':'').($body?'<p>'.$e($body).'</p>':'').'</div>';
            $inner.='</div>';
            if($a['link_url']!=='')$inner='<a href="'.$e($a['link_url']).'" target="_blank" rel="noopener noreferrer sponsored nofollow">'.$inner.'</a>';
            $html.='<div class="hm-ad-slide'.(!$i?' active':'').'"'.($i?' hidden':'').' data-transition-type="'.$e($a['transition_type']).'" data-id="'.(int)$a['id'].'">'.$inner.'</div>';
        }
        $html.='</div>';
        if(count($items)>1)$html.='<div class="hm-ad-controls"><button type="button" data-ad-prev aria-label="'.($lang==='ar'?'الإعلان السابق':'Previous ad').'">‹</button><span class="hm-ad-position" aria-live="off">1 / '.count($items).'</span><button type="button" data-ad-next aria-label="'.($lang==='ar'?'الإعلان التالي':'Next ad').'">›</button></div>';
        return $html.'</section>';

    }
}
