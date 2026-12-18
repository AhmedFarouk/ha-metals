<?php
declare(strict_types=1);
use HM5\Core\{Config,Security};
$adminTitle=$adminTitle??'لوحة التحكم';$version=Config::version();$appName=Config::get('APP_NAME','Precious Metals Intelligence Center');$current=parse_url((string)($_SERVER['REQUEST_URI']??''),PHP_URL_PATH)?:'';$esc=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');
$nav=[
 ['href'=>'/admin','label'=>'لوحة التحكم','icon'=>'⌂','match'=>'exact'],
 ['href'=>'/admin/markets','label'=>'الأسواق','icon'=>'▥'],
 ['href'=>'/admin/countries','label'=>'الدول','icon'=>'◎'],
 ['href'=>'/admin/gold','label'=>'الذهب','icon'=>'Au'],
 ['href'=>'/admin/silver','label'=>'الفضة','icon'=>'Ag'],
 ['href'=>'/admin/comparison','label'=>'المقارنة','icon'=>'▤'],
 ['href'=>'/admin/sources','label'=>'المصادر','icon'=>'◫'],
 ['href'=>'/admin/source-tests','label'=>'اختبار المصادر','icon'=>'⌕'],
 ['href'=>'/admin/updates','label'=>'التحديثات والجدولة','icon'=>'↻'],
 ['href'=>'/admin/api','label'=>'إدارة API','icon'=>'↔'],
 ['href'=>'/admin/current-price','label'=>'شاشة السعر الحالي','icon'=>'▤'],
 ['href'=>'/admin/analytics','label'=>'التحليلات','icon'=>'⌁'],
 ['href'=>'/admin/seo','label'=>'SEO','icon'=>'Q'],
 ['href'=>'/admin/ads','label'=>'الإعلانات والحجوزات','icon'=>'▣'],
 ['href'=>'/admin/users','label'=>'المستخدمون','icon'=>'♙'],
 ['href'=>'/admin/settings','label'=>'الإعدادات','icon'=>'⚙'],
 ['href'=>'/admin/system','label'=>'صحة النظام','icon'=>'▣'],
 ['href'=>'/admin/logs','label'=>'السجلات','icon'=>'≡'],
 ['href'=>'/admin/account','label'=>'الحساب','icon'=>'○'],
];
?>
<!doctype html><html lang="ar" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><meta name="ha-metals-version" content="<?=$esc($version)?>"><title><?=$esc($adminTitle)?> | <?=$esc($appName)?></title><link rel="stylesheet" href="<?=$esc($base)?>/public/assets/css/app.css?v=<?=$esc(Config::assetVersion('public/assets/css/app.css'))?>"><link rel="stylesheet" href="<?=$esc($base)?>/public/assets/css/enhancements.css?v=<?=$esc(Config::assetVersion('public/assets/css/enhancements.css'))?>"><script>window.HM5Admin={basePath:<?=json_encode($base,JSON_UNESCAPED_SLASHES)?>,refreshToken:<?=json_encode(Security::publicRefreshToken())?>,autoRefreshEnabled:<?=Config::bool('PUBLIC_AUTO_REFRESH_ENABLED',true)?'true':'false'?>,schedulerConcurrency:<?=Config::int('PUBLIC_SCHEDULER_CONCURRENCY',3)?>,schedulerTickSeconds:<?=Config::int('PUBLIC_SCHEDULER_TICK_SECONDS',15)?>};</script></head>
<body class="admin-page v4-admin-ui">
<div class="admin-app-shell">
<aside class="admin-sidebar-v4">
  <a class="admin-brand-v4" href="<?=$esc($base)?>/admin"><?php if(\HM5\Core\SiteSettings::logo()!==''):?><img class="hm-brand-image" src="<?=$esc($base.\HM5\Core\SiteSettings::logo())?>?v=<?=urlencode(\HM5\Core\SiteSettings::logoRevision())?>" alt="شعار المشروع" width="42" height="42"><?php else:?><span class="pmic-logo">PMIC</span><?php endif;?><small>PRECIOUS METALS<br>INTELLIGENCE CENTER</small></a>
  <nav class="admin-menu-v4">
  <?php foreach($nav as $item):$href=$base.$item['href'];$pathOnly=strtok($item['href'],'#');$active=($item['match']??'')==='exact'?$current===($base.$pathOnly):str_starts_with($current,$base.$pathOnly)&&!isset($item['external']);?>
    <a class="<?=$active?'active':''?>" href="<?=$esc($href)?>"><span class="menu-icon"><?=$esc($item['icon'])?></span><span><?=$esc($item['label'])?></span></a>
  <?php endforeach;?>
  </nav>
  <div class="admin-version-v4"><span class="status-dot ok"></span><b>الإصدار <?=$esc($version)?></b><small>HM5 Realtime Core</small></div>
</aside>
<div class="admin-workspace-v4">
<header class="admin-top-v4">
  <div class="admin-user-v4"><span class="user-avatar">A</span><span><b>مدير النظام</b><small>Administrator</small></span></div>
  <div class="admin-top-actions-v4"><a href="<?=$esc($base)?>/ar/markets" class="admin-icon-btn" title="الموقع العام">◎</a><a href="<?=$esc($base)?>/admin/analytics" class="admin-icon-btn" title="التحليلات">⌁</a><a href="<?=$esc($base)?>/admin/logout" class="admin-icon-btn danger-soft" title="تسجيل الخروج">↪</a></div>
  <form class="admin-search-v4" method="get" action="<?=$esc($base)?>/admin/search"><span>⌕</span><input type="search" name="q" value="<?=$esc($_GET['q']??'')?>" placeholder="ابحث في المصادر والأسواق والمستخدمين..." aria-label="بحث"></form>
  <a class="admin-quick-v4" href="<?=$esc($base)?>/admin/updates">+ مركز التحديثات</a>
</header>
<main class="admin-content-v4">
<section class="admin-heading-v4"><div><span class="eyebrow">PRECIOUS METALS INTELLIGENCE CENTER</span><h1><?=$esc($adminTitle)?></h1></div><div class="admin-live-badge"><i></i><span id="adminSchedulerState">النظام متصل</span><small><b id="adminSchedulerDue">—</b> مستحق · <?=date('H:i:s')?></small></div></section>
<?php if(!empty($message)):?><div class="admin-alert success"><?=$esc($message)?></div><?php endif;?><?php if(!empty($error)):?><div class="admin-alert error"><?=$esc($error)?></div><?php endif;?>
