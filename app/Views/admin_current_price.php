<?php
declare(strict_types=1);
use HM5\Core\Security;
use HM5\Integration\{CurrentPriceSettings,PriceExport};
use HM5\Market\CountryCatalog;
$adminTitle='إعدادات شاشة السعر الحالي';$message=$_GET['message']??null;$error=$_GET['error']??null;
require __DIR__.'/_admin_top.php';
$labels=PriceExport::labels('ar');
$fxLabels=['mid'=>'سعر الدولار الرسمي (المتوسط)','buy'=>'سعر شراء الدولار الرسمي','sell'=>'سعر بيع الدولار الرسمي'];
$toggle=static function(string $key,string $label)use($settings,$esc):void{?>
    <label><?=$esc($label)?><select name="<?=$esc($key)?>"><option value="1" <?=$settings[$key]==='1'?'selected':''?>>نعم</option><option value="0" <?=$settings[$key]==='0'?'selected':''?>>لا</option></select></label>
<?php };
?>
<section class="card admin-section">
  <div class="admin-section-head"><div><h2>عرض شاشة الأسعار</h2><p>إعدادات مستقلة لشاشة المحلات والتلفزيون، لا تغيّر الأسعار أو خصائص API.</p></div><div><a class="primary-admin-btn" href="<?=$esc($base)?>/ar/markets/current-price" target="_blank" rel="noopener">فتح الشاشة</a></div></div>
  <form class="admin-form" method="post" action="<?=$esc($base)?>/admin/current-price">
    <input type="hidden" name="_csrf" value="<?=$esc(Security::csrf())?>">
    <h3>إعادة التحميل التلقائي</h3>
    <div class="form-grid">
      <?php $toggle('auto_refresh','تفعيل إعادة تحميل الصفحة'); ?>
      <label>المدة بالثواني <input type="number" name="refresh_seconds" min="<?=CurrentPriceSettings::MIN_REFRESH?>" max="<?=CurrentPriceSettings::MAX_REFRESH?>" step="1" required value="<?=$esc($settings['refresh_seconds'])?>"></label>
    </div>
    <p>إعادة التحميل الكاملة تتم بواسطة تعليمات المتصفح الصادرة من PHP، دون JavaScript. مدة الصفحة مستقلة عن دورة تحديث المصادر.</p>
    <h3>الخيارات الافتراضية</h3>
    <div class="form-grid">
      <label>الدولة الافتراضية<select name="default_country"><?php foreach(CountryCatalog::all() as $code=>$c):?><option value="<?=$esc($code)?>" <?=$settings['default_country']===$code?'selected':''?>><?=$esc($c['name_ar'])?></option><?php endforeach;?></select></label>
      <?php foreach(['gold','silver'] as $asset):$key=$asset.'_purity';?><label><?=$esc($labels[$asset])?> — <?=$asset==='gold'?'العيار':'النقاء'?><select name="<?=$esc($key)?>"><option value="auto" <?=$settings[$key]==='auto'?'selected':''?>>افتراضي حسب الدولة</option><?php foreach(CountryCatalog::purities($asset) as $purity):?><option value="<?=$esc($purity)?>" <?=$settings[$key]===$purity?'selected':''?>><?=$esc($purity)?></option><?php endforeach;?></select></label><?php endforeach;?>
    </div>
    <h3>الخانات وترتيبها</h3>
    <p>اختر نوع السعر في كل موضع حسب ترتيب القراءة. اختر «إخفاء» لإزالة الخانة. إخفاء جميع خانات المجموعة يخفي الصف كاملًا. يجب إبقاء خانة واحدة على الأقل.</p>
    <?php foreach(['gold','silver','fx'] as $group):$groupLabel=$group==='fx'?'سعر الدولار الرسمي':$labels[$group];$metricLabels=$group==='fx'?$fxLabels:array_intersect_key($labels,array_flip(PriceExport::METRICS));?>
      <fieldset class="card" style="padding:16px;margin:8px 0">
        <legend><strong><?=$esc($groupLabel)?></strong></legend>
        <div class="form-grid">
        <?php for($i=0;$i<3;$i++):$selected=$settings[$group][$i]??'';?>
          <label>الخانة <?=$i+1?><select name="<?=$esc($group)?>[]"><option value="" <?=$selected===''?'selected':''?>>إخفاء</option><?php foreach($metricLabels as $metric=>$title):?><option value="<?=$esc($metric)?>" <?=$selected===$metric?'selected':''?>><?=$esc($title)?></option><?php endforeach;?></select></label>
        <?php endfor;?>
        </div>
      </fieldset>
    <?php endforeach;?>
    <h3>عناصر الشاشة</h3>
    <div class="form-grid">
      <?php foreach(['show_countries'=>'عرض أزرار الدول','show_purities'=>'عرض اختيار العيار والنقاء','show_header'=>'عرض هيدر الموقع والتنقل','show_ad'=>'عرض إعلان الهيدر','show_meta'=>'عرض عدد المصادر ووقت تحديثها','show_details'=>'عرض نوع القراءة وحداثتها أسفل القيمة'] as $key=>$label)$toggle($key,$label);?>
    </div>
    <p>الإعلان يُدار من <a href="<?=$esc($base)?>/admin/ads">قسم الإعلانات</a>. عند عدم عرض أداة تحديد العيار، يظل العيار أو النقاء ظاهرًا بجوار اسم المعدن. تحذيرات القراءة القديمة أو غير المتاحة أو النظرية تظل ظاهرة عند إخفاء التفاصيل.</p>
    <button class="primary-admin-btn" type="submit">حفظ إعدادات الشاشة</button>
  </form>
</section>
<?php require __DIR__.'/_admin_bottom.php';?>
