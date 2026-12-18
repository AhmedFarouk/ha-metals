<?php
declare(strict_types=1);
$root=dirname(__DIR__);
$app=(string)file_get_contents($root.'/app/Core/App.php');
$checks=[];
$checks['comparison_has_safe_asset_input']=str_contains($app, '$assetInput=(string)($_GET[\'asset\']??\'gold\')');
$checks['comparison_validates_asset_input']=str_contains($app, 'in_array($assetInput,[\'gold\',\'silver\'],true)?$assetInput:\'gold\'');
$checks['no_direct_comparison_asset_read']=!str_contains($app, '?(string)$_GET[\'asset\']:\'gold\'');
$checks['comparison_defaults_purity_safely']=str_contains($app, 'CountryCatalog::normalizePurity($asset,(string)($_GET[\'purity\']??($asset===\'silver\'?\'999\':\'24\'))');
$checks['comparison_defaults_hours_safely']=str_contains($app, '$_GET[\'hours\']??24');
$failed=[];
foreach($checks as $name=>$ok){echo ($ok?'PASS':'FAIL')." {$name}\n";if(!$ok)$failed[]=$name;}
echo count($checks).'/'.count($checks).' assertions evaluated; failures='.count($failed)."\n";
if($failed){exit(1);} 
