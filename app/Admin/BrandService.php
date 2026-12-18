<?php
declare(strict_types=1);
namespace HM5\Admin;
use HM5\Core\{Config,SiteSettings,ImageOptimizer};

final class BrandService
{
    public function upload(array $file):string
    {
        if(($file['error']??UPLOAD_ERR_NO_FILE)===UPLOAD_ERR_NO_FILE)return SiteSettings::logo();
        if(($file['error']??UPLOAD_ERR_OK)!==UPLOAD_ERR_OK||!is_uploaded_file((string)($file['tmp_name']??'')))throw new \RuntimeException('فشل رفع الشعار');
        if((int)($file['size']??0)>3*1024*1024)throw new \RuntimeException('أقصى حجم للشعار 3MB');
        $src=(string)$file['tmp_name'];$meta=@getimagesize($src);$mime=(string)($meta['mime']??'');
        if(!in_array($mime,['image/png','image/jpeg','image/webp'],true)||($meta[0]??0)>4096||($meta[1]??0)>4096||($meta[0]??0)<24||($meta[1]??0)<24)throw new \RuntimeException('ارفع صورة PNG أو JPG أو WebP بأبعاد 24–4096 بكسل');
        if(!extension_loaded('gd'))throw new \RuntimeException('يلزم تفعيل PHP GD لمعالجة شعارات التطبيقات');
        $make=match($mime){'image/png'=>@imagecreatefrompng($src),'image/jpeg'=>@imagecreatefromjpeg($src),default=>@imagecreatefromwebp($src)};
        if(!$make)throw new \RuntimeException('تعذر قراءة الشعار');
        $path=ImageOptimizer::optimize($src,'branding',1024,1024,max(55,min(90,(int)SiteSettings::get('media_image_quality','80'))));
        $dir=Config::root().'/public/uploads/branding';
        try{
            foreach([['icon-192',192],['icon-512',512]] as [$name,$size]){
                $target=imagecreatetruecolor($size,$size);imagealphablending($target,false);imagesavealpha($target,true);$transparent=imagecolorallocatealpha($target,0,0,0,127);imagefilledrectangle($target,0,0,$size,$size,$transparent);
                $ratio=min($size/(int)$meta[0],$size/(int)$meta[1]);$w=max(1,(int)round($meta[0]*$ratio));$h=max(1,(int)round($meta[1]*$ratio));imagecopyresampled($target,$make,intdiv($size-$w,2),intdiv($size-$h,2),0,0,$w,$h,$meta[0],$meta[1]);
                $tmp=tempnam($dir,'hm5_');if(!$tmp||!imagepng($target,$tmp,8)){imagedestroy($target);throw new \RuntimeException('فشل حفظ أيقونة التثبيت');}imagedestroy($target);chmod($tmp,0644);rename($tmp,$dir.'/'.$name.'.png');
            }
        }finally{imagedestroy($make);}
        return $path;
    }
}
