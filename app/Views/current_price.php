<?php
declare(strict_types=1);
use HM5\Integration\{CurrentPriceSettings,PriceExport};
use HM5\Market\CountryCatalog;
$tv=true;$tvSettings=$tvSettings??CurrentPriceSettings::defaults();
require __DIR__.'/_price_export_header.php';
$labels=PriceExport::labels($lang);
$num=static fn($v,$digits=2)=>$v===null?'—':number_format((float)$v,$digits,'.',',');
$time=static function($v):string{if(!$v||($at=strtotime((string)$v))===false)return '—';return date('d/m/Y H:i:s',$at);};
$page=$base.CurrentPriceSettings::path($lang,$options['country'],$tvSettings['default_country']);
$currentUrl=CurrentPriceSettings::url($base,$lang,$options,$tvSettings['default_country']);
$fxNames=$ar?['mid'=>'سعر الدولار الرسمي','buy'=>'سعر شراء الدولار الرسمي','sell'=>'سعر بيع الدولار الرسمي']:['mid'=>'Official USD rate','buy'=>'Official USD buy rate','sell'=>'Official USD sell rate'];
?>
<main class="shell v4-public-shell hm-tv<?=$tvSettings['gold']||$tvSettings['silver']?'':' hm-tv-fx-only'?>" id="hm-current-price" data-country="<?=$e($options['country'])?>" data-lang="<?=$e($lang)?>">
<section class="hm-tv-toolbar" aria-label="<?=$ar?'أدوات شاشة الأسعار':'Price display controls'?>">
  <?php if($tvSettings['show_countries']==='1'):?>
  <nav class="hm-tv-countries" aria-label="<?=$ar?'الدول':'Countries'?>">
    <?php foreach(CountryCatalog::all() as $code=>$c):?>
      <a class="hm-tv-control" href="<?=$e($base.CurrentPriceSettings::path($lang,$code,$tvSettings['default_country']))?>" data-tv-country="<?=$e($code)?>" <?=$code===$options['country']?'aria-current="page"':''?>><span><?=$e($code)?></span> <?=$e($c['name_'.$lang])?></a>
    <?php endforeach;?>
  </nav>
  <?php endif;?>
  <div class="hm-tv-tools">
    <a class="hm-tv-control" href="<?=$e($currentUrl)?>"><?=$ar?'إعادة تحميل':'Reload'?></a>
    <button type="button" data-tv-fullscreen hidden><?=$ar?'ملء الشاشة':'Full screen'?></button>
    <span class="hm-tv-refresh-info"><?=$tvSettings['auto_refresh']==='1'?($ar?'إعادة تحميل كل ':'Reload every ').(int)$tvSettings['refresh_seconds'].($ar?' ث':'s'):($ar?'التحميل التلقائي متوقف':'Auto reload off')?></span>
    <span data-tv-status role="status"></span>
  </div>
</section>
<?php
$headingMetals=array_filter([$tvSettings['gold']?($ar?'الذهب':'Gold'):'',$tvSettings['silver']?($ar?'الفضة':'Silver'):'']);
$heading=$headingMetals?($ar?'أسعار '.implode(' و',$headingMetals).' اليوم في':implode(' & ',$headingMetals).' Prices Today in'):($ar?'سعر الدولار الرسمي في':'Official USD Rate in');
?>
<div class="hm-tv-title"><h1><?=$e($heading)?> <span><?=$e($data['country']['name'])?></span></h1></div>
<?php foreach(['gold','silver'] as $a):if(!$tvSettings[$a])continue;$m=$data['metals'][$a];$otherAsset=$a==='gold'?'silver':'gold';$purityLabel=$ar?($a==='gold'?'العيار':'النقاء'):($a==='gold'?'Karat':'Fineness');?>
<section class="hm-tv-metal hm-tv-<?=$e($a)?>" data-tv-metal="<?=$e($a)?>">
  <div class="hm-tv-metal-title">
    <h2><?=$e($labels[$a])?></h2>
    <?php if($tvSettings['show_purities']==='1'):?>
      <form class="hm-tv-purity" method="get" action="<?=$e($page)?>">
        <input type="hidden" name="country" value="<?=$e($options['country'])?>">
        <input type="hidden" name="<?=$e($otherAsset)?>_purity" value="<?=$e($options['purities'][$otherAsset])?>">
        <label><?=$e($purityLabel)?> <select name="<?=$e($a)?>_purity" data-tv-purity="<?=$e($a)?>"><?php foreach(CountryCatalog::purities($a) as $p):?><option value="<?=$e($p)?>" <?=$p===$m['purity']?'selected':''?>><?=$e($p)?></option><?php endforeach;?></select></label>
        <button type="submit" class="hm-tv-control"><?=$ar?'عرض':'Apply'?></button>
      </form>
    <?php else:?><span class="hm-tv-purity-label"><?=$e($purityLabel.' '.$m['purity'])?></span><?php endif;?>
    <?php if($tvSettings['show_meta']==='1'):?><span class="hm-tv-meta" data-tv-meta><?=$e($labels[$m['freshness_state']]??$m['freshness_state'])?> · <?=$e($labels['sources'])?>: <?=$e($m['contributors'])?> · <?=$e($labels['updated'])?>: <bdi><?=$e($time($m['updated_at']))?></bdi></span><?php endif;?>
  </div>
  <div class="hm-tv-grid" data-columns="<?=count($tvSettings[$a])?>">
    <?php foreach($tvSettings[$a] as $metric):$detail=$m['metric_details'][$metric]??[];?>
    <article class="hm-tv-tile">
      <h3><?=$e($labels[$metric])?></h3>
      <strong data-tv-metric="<?=$e($metric)?>" dir="ltr"><?=$num($m['prices'][$metric]??null)?></strong>
      <small><?=$e($m['currency'])?> / <?=$ar?'جرام':'g'?></small>
      <?php if($tvSettings['show_details']==='1'||($detail['basis']??'unavailable')!=='filtered_weighted_source_quotes'||($detail['freshness_state']??'offline')!=='live'):?><small><?=$e($labels[$detail['basis']??'unavailable']??($ar?'نوع قراءة غير مصنف':'Unclassified observation'))?> · <?=$e($labels[$detail['freshness_state']??'offline']??'—')?></small><?php endif;?>
    </article>
    <?php endforeach;?>
  </div>
</section>
<?php endforeach;?>
<?php if($tvSettings['fx']):$fx=$data['official_fx'];$showFxMeta=$tvSettings['show_meta']==='1'||($fx['kind']??'')==='identity'||($fx['freshness_state']??'offline')!=='live';$fxMeta=($fx['kind']??'')==='identity'?($ar?'نفس العملة — لا تحويل':'Same currency — no conversion'):($fx?($labels[$fx['freshness_state']]??'—').' · '.$time($fx['updated_at']??null):$labels['unavailable']);?>
<section class="hm-tv-fx-row" aria-label="<?=$e($labels['official_fx'])?>">
  <?php if(count($tvSettings['fx'])===1):$field=$tvSettings['fx'][0];?>
    <article class="hm-tv-fx">
      <div><h2><?=$e($fxNames[$field])?></h2><?php if($showFxMeta):?><small><?=$e($fxMeta)?></small><?php endif;?></div>
      <strong data-tv-fx="<?=$e($field)?>" dir="ltr"><?=$num($fx[$field]??null,4)?></strong>
      <span dir="ltr"><?=$e($data['country']['currency'])?> / USD</span>
    </article>
  <?php else:?>
    <div class="hm-tv-metal-title"><h2><?=$e($labels['official_fx'])?></h2><?php if($showFxMeta):?><span class="hm-tv-meta"><?=$e($fxMeta)?></span><?php endif;?></div>
    <div class="hm-tv-grid" data-columns="<?=count($tvSettings['fx'])?>">
      <?php foreach($tvSettings['fx'] as $field):?><article class="hm-tv-tile"><h3><?=$e($fxNames[$field])?></h3><strong dir="ltr" data-tv-fx="<?=$e($field)?>"><?=$num($fx[$field]??null,4)?></strong><small dir="ltr"><?=$e($data['country']['currency'])?> / USD</small></article><?php endforeach;?>
    </div>
  <?php endif;?>
</section>
<?php endif;?>
<p class="hm-tv-note"><?=$ar?'الأسعار من المصادر أو آخر قراءة محفوظة أو سعر نظري مميز بنوعه. أعلى بيع من قراءات المصادر، وليس أعلى سعر خلال 24 ساعة. — تعني عدم توفر قراءة صالحة.':'Prices from sources, stored observations or a labeled theoretical price. Highest sell is from source observations, not the 24-hour high. — means no valid observation.'?></p>
<?php
$focus=($seo['mode']??'auto')==='manual'?'balanced':\HM5\Admin\SeoOptimizer::focus('current-price:'.$options['country'],$lang);
$questions=[];
foreach(['gold','silver'] as $a){
    if(!$tvSettings[$a])continue;
    $m=$data['metals'][$a];$label=$labels[$a];$countryName=$data['country']['name'];
    $question=$ar?'كيف أقرأ سعر '.$label.' في '.$countryName.'؟':'How do I read '.$label.' prices in '.$countryName.'?';
    $answer=$ar?'القيم المعروضة لكل جرام بعملة '.$m['currency'].' لل'.($a==='gold'?'عيار ':'نقاء ').$m['purity'].'. تختلف القيم حسب نوع القراءة ووقت توفر المصدر.':'Displayed values are per gram in '.$m['currency'].' for '.($a==='gold'?'karat ':'fineness ').$m['purity'].'. Values depend on observation type and source availability.';
    $link=$base.\HM5\Admin\SeoRoutes::path('market:'.$options['country'].':'.$a,$lang);
    $questions[$a]=[$question,$answer,$link];
}
$questions['sources']=[$ar?'ما الفرق بين الأسعار الحالية وآخر قراءة؟':'What is the difference between current prices and the last reading?',$ar?'توضح حالة البيانات ما إذا كانت القراءة حديثة أو محفوظة أو غير متاحة، وقد يكون السعر نظريًا. لا تعني علامة — أن السعر صفر.':'Data status distinguishes recent, stored and unavailable observations; a price may be theoretical. A dash does not mean zero.',null];
if(isset($questions[$focus])){$first=$questions[$focus];unset($questions[$focus]);$questions=[$focus=>$first]+$questions;}
?>
<details class="hm-tv-methodology"><summary><?=$ar?'كيفية قراءة الأسعار ومصادر البيانات':'How to read prices and data sources'?></summary>
<?php foreach($questions as [$question,$answer,$link]):?><h2><?=$e($question)?></h2><p><?=$e($answer)?><?php if($link):?> <a href="<?=$e($link)?>"><?=$ar?'تفاصيل السوق':'Market details'?></a><?php endif;?></p><?php endforeach;?>
</details>
<?php require __DIR__.'/_price_export_footer.php';?>
