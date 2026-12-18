<?php
declare(strict_types=1);
use HM5\Core\{Config,Security};
use HM5\Integration\PriceExport;
use HM5\Market\CountryCatalog;
$ar=$ui!=='en';$t=static fn(string $a,string $b):string=>$ar?$a:$b;
$adminTitle=$t('إدارة واجهة API','API management');
require __DIR__.'/_admin_top.php';
$home=$base.'/admin/api';$endpoint=rtrim($origin,'/').'/api/v5/export/prices';
$widget=rtrim($origin,'/').'/public/assets/js/price-widget.js?v='.rawurlencode(Config::assetVersion('public/assets/js/price-widget.js'));
$local=$base.'/api/v5/export/prices';
$o=PriceExport::options($edit['query']??[]);
$labels=PriceExport::labels($ui);
$fxLabels=['mid'=>$t('السعر المتوسط الرسمي','Official mid rate'),'buy'=>$t('سعر شراء الدولار','USD buy rate'),'sell'=>$t('سعر بيع الدولار','USD sell rate')];
$notices=['saved'=>$t('تم حفظ إعدادات الرابط.','Link configuration saved.'),'deleted'=>$t('تم حذف الرابط المُدار وإيقافه.','Managed link deleted.'),'invalid'=>$t('تحقق من الاسم والحقول المختارة. يجب اختيار سعر واحد على الأقل.','Check the name and selected fields. Select at least one price.'),'missing'=>$t('الرابط المطلوب غير موجود.','Managed link not found.'),'error'=>$t('تعذر الحفظ. حاول مرة أخرى.','Could not save. Try again.')];
$csrf=Security::csrf();
?>
<link rel="stylesheet" href="<?=$esc($base)?>/public/assets/css/admin-api.css?v=<?=$esc(Config::assetVersion('public/assets/css/admin-api.css'))?>">
<div class="hm-api-admin" lang="<?=$esc($ui)?>" dir="<?=$ar?'rtl':'ltr'?>" id="api-manager" data-endpoint="<?=$esc($endpoint)?>" data-local="<?=$esc($local)?>" data-widget="<?=$esc($widget)?>" data-ui="<?=$esc($ui)?>">
  <div class="api-toolbar"><p><?=$t('أنشئ رابطًا مخصصًا لتطبيق أو موقع أو بوت، من البيانات الفعلية للمشروع.','Create a custom integration URL using the project’s actual market data.')?></p><a href="<?=$esc($home.'?'.http_build_query(['ui'=>$ar?'en':'ar']+($edit?['edit'=>$edit['id']]:[])))?>"><?=$ar?'English':'العربية'?></a><a href="<?=$esc($base.'/'.$ui.'/markets/price-api')?>" target="_blank" rel="noopener noreferrer"><?=$t('دليل API','API documentation')?></a></div>
  <?php if(is_string($notice)&&isset($notices[$notice])):?><div role="status" class="admin-alert <?=in_array($notice,['saved','deleted'],true)?'success':'error'?>"><?=$esc($notices[$notice])?></div><?php endif;?>
  <?php if($failure):?><div role="alert" class="admin-alert error"><?=$t('تعذر قراءة الروابط المحفوظة. يمكنك توليد رابط مباشر، لكن الحفظ غير متاح حاليًا.','Saved links could not be loaded. Direct generation is available; saving is currently unavailable.')?></div><?php endif;?>
  <div class="api-stats"><div><small><?=$t('الروابط المحفوظة','Saved links')?></small><strong><?=count($profiles)?></strong></div><div><small><?=$t('الروابط المفعّلة','Enabled links')?></small><strong><?=count(array_filter($profiles,static fn($p)=>$p['enabled']))?></strong></div><div><small><?=$t('التحديث عند طلب API','Refresh on API request')?></small><strong><?=$refreshEnabled?$t('مفعّل','Enabled'):$t('معطّل بالإعدادات','Disabled by configuration')?></strong></div></div>
  <section class="card admin-section api-builder">
    <div class="admin-section-head"><div><h2><?=$edit?$t('تعديل رابط مُدار','Edit managed link'):$t('مولّد روابط الأسعار','Price URL builder')?></h2><p><?=$t('حدّد الدولة والعيار ثم اختر كل قيمة تريد تصديرها. ترك مجموعة دون تحديد يستبعدها من الطلب.','Select the market and purity, then choose the exact price fields. Unchecked groups are excluded.')?></p></div><?php if($edit):?><a href="<?=$esc($home.'?ui='.$ui)?>"><?=$t('رابط جديد','New link')?></a><?php endif;?></div>
    <form method="post" action="<?=$esc($home.'/save')?>" id="api-form" class="admin-form">
      <input type="hidden" name="_csrf" value="<?=$esc($csrf)?>"><input type="hidden" name="ui" value="<?=$esc($ui)?>"><input type="hidden" name="id" value="<?=$esc($edit['id']??'')?>">
      <div class="api-selects">
        <label><?=$t('الدولة / السوق','Country / market')?><select name="country"><?php foreach(CountryCatalog::all() as $code=>$c):?><option value="<?=$esc($code)?>" data-gold="<?=$esc($c['gold_default'])?>" data-silver="<?=$esc($c['silver_default'])?>" <?=$o['country']===$code?'selected':''?>><?=$esc($c['name_'.$ui].' · '.$c['currency'])?></option><?php endforeach;?></select></label>
        <label><?=$t('لغة الاستجابة','Response language')?><select name="lang"><option value="ar" <?=$o['lang']==='ar'?'selected':''?>>العربية</option><option value="en" <?=$o['lang']==='en'?'selected':''?>>English</option></select></label>
      </div>
      <div class="api-groups">
      <?php foreach(['gold','silver'] as $asset):?>
        <fieldset><legend><?=$esc($labels[$asset])?></legend><label class="api-purity"><?=$t('العيار / النقاء','Purity')?><select name="<?=$asset?>_purity"><?php foreach(CountryCatalog::purities($asset) as $p):?><option value="<?=$esc($p)?>" <?=$o['purities'][$asset]===$p?'selected':''?>><?=$esc($p)?></option><?php endforeach;?></select></label>
        <?php foreach(PriceExport::METRICS as $metric):?><label class="api-check"><input type="checkbox" name="<?=$asset?>_fields[]" value="<?=$esc($metric)?>" <?=in_array($asset,$o['assets'],true)&&in_array($metric,$o['metrics_by_asset'][$asset],true)?'checked':''?>><span><?=$esc($labels[$metric])?><small><?=$esc($metric)?></small></span></label><?php endforeach;?>
        </fieldset>
      <?php endforeach;?>
        <fieldset><legend><?=$esc($labels['official_fx'])?></legend><p class="api-hint">USD / <?=$t('العملة المحلية','Local currency')?></p><?php foreach($fxLabels as $k=>$label):?><label class="api-check"><input type="checkbox" name="fx_fields[]" value="<?=$esc($k)?>" <?=$o['fx']==='1'&&in_array($k,$o['fx_fields'],true)?'checked':''?>><span><?=$esc($label)?><small><?=$esc($k)?></small></span></label><?php endforeach;?></fieldset>
      </div>
      <div class="api-actions"><button type="button" class="api-secondary" data-fields="all"><?=$t('تحديد الكل','Select all')?></button><button type="button" class="api-secondary" data-fields="none"><?=$t('إلغاء التحديد','Clear selection')?></button><span id="api-selection" role="status"></span></div>
      <div class="api-output">
        <label for="api-url"><?=$t('رابط مباشر — JSON','Direct URL — JSON')?></label><textarea id="api-url" dir="ltr" readonly rows="3"></textarea>
        <div class="api-actions"><button type="button" data-copy="api-url" class="api-secondary" disabled><?=$t('نسخ الرابط','Copy URL')?></button><a id="api-open" target="_blank" rel="noopener noreferrer" hidden><?=$t('فتح الرابط','Open URL')?></a><button type="button" id="api-test" class="primary-admin-btn" disabled><?=$t('اختبار الاستجابة الحية','Test live response')?></button></div>
        <label for="api-embed"><?=$t('كود عرض الأسعار في موقع HTML','Website HTML widget code')?></label><textarea id="api-embed" dir="ltr" readonly rows="4"></textarea><div class="api-actions"><button type="button" data-copy="api-embed" class="api-secondary" disabled><?=$t('نسخ كود التضمين','Copy embed code')?></button></div>
        <p class="api-hint"><?=$t('للتطبيقات والبوتات استخدم رابط JSON كل 60 ثانية. كود التضمين يتحدث تلقائيًا. الرابط المباشر مستقل عن الروابط المحفوظة.','For apps and bots, poll the JSON URL every 60 seconds. The widget refreshes automatically. Direct URLs are independent of saved links.')?></p>
      </div>
      <div class="api-save"><h3><?=$t('حفظ رابط مُدار دائم','Save a persistent managed link')?></h3><p class="api-hint"><?=$t('يمكن تغيير الحقول أو الدولة لاحقًا دون تغيير الرابط المُدار. تعطيله أو حذفه يوقف هذا الرابط فقط.','Change fields or country later without changing the managed URL. Disable or delete to stop that managed URL only.')?></p>
      <div class="api-selects"><label><?=$t('اسم الرابط (للاستخدام الإداري فقط)','Link name (admin only)')?><input name="name" maxlength="100" required value="<?=$esc($edit['name']??'')?>" placeholder="<?=$esc($t('مثال: بوت أسعار مصر','Example: Egypt prices bot'))?>"></label><label class="api-check api-enabled"><input type="checkbox" name="enabled" value="1" <?=($edit['enabled']??true)?'checked':''?>><?=$t('الرابط المُدار مفعّل','Managed link enabled')?></label></div>
      <button type="submit" class="primary-admin-btn" id="api-save" <?=$failure?'disabled':''?> data-unavailable="<?=$failure?'1':'0'?>"><?=$edit?$t('حفظ التعديلات','Save changes'):$t('حفظ وإنشاء الرابط المُدار','Save and create managed link')?></button></div>
    </form>
    <section class="api-preview" aria-labelledby="api-preview-title"><h3 id="api-preview-title"><?=$t('معاينة الاستجابة','Response preview')?></h3><p id="api-test-status" role="status"><?=$t('اضغط اختبار الاستجابة الحية لمراجعة الأسعار وصلاحيتها ووقت تحديثها.','Test the live response to inspect prices, freshness and timestamps.')?></p><pre id="api-json" dir="ltr" hidden></pre></section>
  </section>
  <section class="card admin-section"><div class="admin-section-head"><div><h2><?=$t('الروابط المُدارة','Managed links')?></h2><p><?=$t('هذه روابط عامة للقراءة فقط وليست مفاتيح سرية. لا تعرض بيانات الإدارة.','These are public read-only links, not secret keys. No admin data is exposed.')?></p></div></div>
  <?php if(!$profiles):?><p class="api-hint"><?=$t('لا توجد روابط محفوظة بعد.','No saved links yet.')?></p><?php endif;?>
  <div class="api-saved-list"><?php foreach($profiles as $p):$id=$p['id'];$managed=$endpoint.'?profile='.$id;$q=$p['query'];?>
    <article class="api-saved"><div class="api-saved-head"><strong><?=$esc($p['name'])?></strong><span class="api-state <?=$p['enabled']?'on':'off'?>"><?=$p['enabled']?$t('مفعّل','Enabled'):$t('متوقف','Disabled')?></span></div>
      <p><?=$esc(CountryCatalog::get($q['country'])['name_'.$ui].' · '.$q['lang'].' · '.$p['updated_at'])?></p>
      <ul class="api-saved-fields"><?php foreach(['gold','silver'] as $a):if(!isset($q[$a.'_metrics']))continue;?><li><?=$esc($labels[$a].' '.$q[$a.'_purity'].': '.implode(' · ',array_map(static fn($m)=>$labels[$m],explode(',',$q[$a.'_metrics']))))?></li><?php endforeach;?><?php if(isset($q['fx_fields'])):?><li><?=$esc($labels['official_fx'].': '.implode(' · ',array_map(static fn($m)=>$fxLabels[$m],explode(',',$q['fx_fields']))))?></li><?php endif;?></ul>
      <label for="managed-<?=$esc($id)?>"><?=$t('الرابط الثابت','Persistent URL')?></label><input id="managed-<?=$esc($id)?>" dir="ltr" type="text" readonly value="<?=$esc($managed)?>">
      <div class="api-actions"><button type="button" class="api-secondary" data-copy="managed-<?=$esc($id)?>"><?=$t('نسخ','Copy')?></button><?php if($p['enabled']):?><a href="<?=$esc($managed)?>" target="_blank" rel="noopener noreferrer"><?=$t('فتح','Open')?></a><?php endif;?><a href="<?=$esc($home.'?'.http_build_query(['ui'=>$ui,'edit'=>$id]))?>"><?=$t('تعديل / إيقاف','Edit / disable')?></a><form method="post" action="<?=$esc($home.'/delete')?>" data-delete><input type="hidden" name="_csrf" value="<?=$esc($csrf)?>"><input type="hidden" name="id" value="<?=$esc($id)?>"><input type="hidden" name="ui" value="<?=$esc($ui)?>"><button class="api-danger" type="submit"><?=$t('حذف','Delete')?></button></form></div>
    </article>
  <?php endforeach;?></div>
  </section>
  <noscript><p class="admin-alert error"><?=$t('يلزم JavaScript لتوليد الرابط ومعاينة الاستجابة.','JavaScript is required for link generation and live preview.')?></p></noscript>
</div>
<script src="<?=$esc($base)?>/public/assets/js/admin-api.js?v=<?=$esc(Config::assetVersion('public/assets/js/admin-api.js'))?>"></script>
<?php require __DIR__.'/_admin_bottom.php';?>
