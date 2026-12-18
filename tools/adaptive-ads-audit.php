<?php
declare(strict_types=1);
ob_start();
require dirname(__DIR__).'/app/bootstrap.php';
use HM5\Ads\AdService;
use HM5\Core\{Config,ImageOptimizer,View};
$checks=0;$fails=0;
$assert=static function(bool $condition,string $label)use(&$checks,&$fails):void{
    $checks++;if(!$condition)$fails++;
    echo ($condition?'PASS ':'FAIL ').$label.PHP_EOL;
};
$root=Config::root();
$ads=(string)file_get_contents($root.'/app/Ads/AdService.php');
$img=(string)file_get_contents($root.'/app/Core/ImageOptimizer.php');
$css=(string)file_get_contents($root.'/public/assets/css/enhancements.css');
$js=(string)file_get_contents($root.'/public/assets/js/admin-ads.js');
$assert(count(AdService::RECOMMENDED)===count(AdService::SLOTS),'all ad locations have recommended sizes');
$assert(AdService::RECOMMENDED['header']===[1600,480],'header: 1600 × 480');
$assert(AdService::RECOMMENDED['content']===[1200,600],'content: 1200 × 600');
$assert(AdService::RECOMMENDED['footer']===[1600,420],'footer: 1600 × 420');
$assert(str_contains($ads,'500*1024'),'advertiser images use a 500KB target');
$assert(str_contains($img,'imagecopyresampled')&&str_contains($img,'imagewebp'),'server image resizing and WebP support');
$assert(str_contains($img,'imagealphablending($dst,false)')&&str_contains($img,'imagesavealpha($dst,true)'),'transparent images preserve alpha');
$assert(str_contains($img,'$maxWidth/$w,$maxHeight/$h'),'upload preserves aspect ratio');
$assert(str_contains($img,'$passes=$sizeBudget>0?4:1'),'encoder retries downsample large images');
$assert(str_contains($img,'if(is_file($tmp))@unlink($tmp)'),'temporary files cleaned after processing');
$assert(str_contains($ads,'data-hm-ad-pure-image')&&str_contains($ads,'hm-ad-card--'),'image-only and image-with-copy have separate layouts');
$assert(str_contains($ads,'$dimensions=$iw>0&&$ih>0'),'source image dimensions included to avoid layout shifts');
$assert(str_contains($css,'--hm-ad-natural-width')&&str_contains($css,'height:auto'),'ad zone dynamically adapts to image dimensions');
$assert(str_contains($css,'.hm-ad-card--image-text img')&&str_contains($css,'object-fit:contain'),'image and text responsive with no crop');
$assert(str_contains($js,'selectedOptions[0]')&&str_contains($js,'naturalWidth')&&str_contains($js,'createObjectURL'),'recommended size updates and new image preview');
$assert(str_contains($js,'revokeObjectURL'),'preview blob URL is freed');
$assert(str_contains((string)file_get_contents($root.'/public/uploads/.htaccess'),'max-age=31536000'),'uploaded assets are cached with immutable path');
$_SERVER['REQUEST_URI']=Config::basePath().'/admin/ads';
$render='';
try{$render=View::render('admin_ads',['base'=>'/metals','ads'=>[],'bookings'=>[],'adSummary'=>[]]);}catch(Throwable $e){echo 'Render exception: '.$e->getMessage().PHP_EOL;}
$assert(str_contains($render,'id="hmAdRecommended"')&&str_contains($render,'id="hmAdImageInput"'),'admin ad upload fields render');
$assert(str_contains($render,'data-width="1600"')&&str_contains($render,'data-width="1200"'),'ad-size hints populated from PHP definitions');
$assert(str_contains($render,'public/assets/js/admin-ads.js'),'ad-only JavaScript is linked');
$assert(str_contains($render,'تتكيّف تلقائيًا')&&str_contains($render,'WebP'),'sizing and compression instructions appear below input');
$assert(AdService::imageInfo('/../../.env')===[0,0,0],'local path traversal cannot be inspected');
$assert(AdService::imageInfo('/public/uploads/ads/bad-name.php')===[0,0,0],'non-media paths are ignored');
$asset=$root.'/public/assets/icons/icon-192.png';
$directory=$root.'/public/uploads/ads';
$created=is_dir($directory)||@mkdir($directory,0755,true);
$fixture=$directory.'/'.str_repeat('a',32).'.png';
if($created&&is_file($asset)){
    copy($asset,$fixture);
    try{
        $dims=AdService::imageInfo('/public/uploads/ads/'.str_repeat('a',32).'.png');
        $assert($dims[0]===192&&$dims[1]===192&&$dims[2]>0,'real image metadata read for layout');
    }finally{unlink($fixture);}
}else $assert(false,'image fixture available');
$assert(trim((string)file_get_contents($root.'/VERSION'))==='5.8.0','patch does not require schema version change');
$invalid=false;try{ImageOptimizer::optimize(__FILE__,'../escape',1600,1200,80,500*1024);}catch(InvalidArgumentException){$invalid=true;}
$assert($invalid,'invalid upload folders cannot escape uploads');
$hasGd=extension_loaded('gd');
echo "GD available for real conversion: ".($hasGd?'yes':'no (server deployment test needed)').PHP_EOL;
echo ($checks-$fails)."/$checks passed".PHP_EOL;
ob_end_flush();
exit($fails?1:0);
