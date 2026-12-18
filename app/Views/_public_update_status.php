<?php
declare(strict_types=1);
use HM5\Core\{Security,UpdateAuditService};
$publicStatusId=$publicStatusId??'portalLiveState';
$publicStatusLabel=$publicStatusLabel??($ar?'السوق تحت المراقبة':'Watching market');
$publicStatusText=$publicStatusText??($ar?'بدء المزامنة':'syncing');
$lastDataUpdate=$lastDataUpdate??UpdateAuditService::latestDataUpdateAt();
$lastDataDisplay=$lastDataUpdate?date('d/m/Y H:i:s',strtotime((string)$lastDataUpdate)):($ar?'لا توجد بيانات':'No data');
$returnTo=(string)($_SERVER['REQUEST_URI']??(($base?:'').'/'.($lang??'ar').'/markets'));
?>
<div class="v4-market-status v560-update-status">
  <div class="v560-status-main"><i></i><div><b><?=htmlspecialchars((string)$publicStatusLabel,ENT_QUOTES,'UTF-8')?></b><span id="<?=htmlspecialchars((string)$publicStatusId,ENT_QUOTES,'UTF-8')?>"><?=htmlspecialchars((string)$publicStatusText,ENT_QUOTES,'UTF-8')?></span></div></div>
  <div class="v560-update-meta"><span class="v560-last-update"><small><?=$ar?'آخر تحديث للبيانات':'Last data update'?></small><time id="globalLastUpdated" datetime="<?=htmlspecialchars((string)($lastDataUpdate??''),ENT_QUOTES,'UTF-8')?>"><?=htmlspecialchars($lastDataDisplay,ENT_QUOTES,'UTF-8')?></time></span>
  <form id="manualRefreshForm" method="post" action="<?=htmlspecialchars((string)$base,ENT_QUOTES,'UTF-8')?>/refresh.php"><input type="hidden" name="refresh_token" value="<?=htmlspecialchars(Security::publicRefreshToken(),ENT_QUOTES,'UTF-8')?>"><input type="hidden" name="refresh_mode" value="manual"><input type="hidden" name="path" value="<?=htmlspecialchars($returnTo,ENT_QUOTES,'UTF-8')?>"><input type="hidden" name="redirect_to" value="<?=htmlspecialchars($returnTo,ENT_QUOTES,'UTF-8')?>"><button type="submit" id="manualRefreshButton" class="v560-manual-refresh" title="<?=$ar?'تحديث بيانات السوق الآن':'Refresh market data now'?>"><span aria-hidden="true">↻</span><b><?=$ar?'تحديث الآن':'Refresh now'?></b></button></form></div>
</div>
