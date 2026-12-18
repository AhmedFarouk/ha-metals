<?php
declare(strict_types=1);
namespace HM5\Core;

/** Bounded server-side image conversion: validates pixels, strips EXIF, downsizes before saving. */
final class ImageOptimizer
{
    public static function uploaded(array $file,string $folder,int $maxWidth=1600,int $maxHeight=1200,int $maxBytes=8388608,int $targetBytes=0):string
    {
        if(($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK || !is_uploaded_file((string)($file['tmp_name']??'')))throw new \InvalidArgumentException('فشل رفع الصورة، أو أن ملف الرفع غير صحيح');
        if((int)($file['size']??0)>$maxBytes)throw new \InvalidArgumentException('الصورة تتجاوز الحجم المسموح');
        $quality=max(55,min(90,(int)SiteSettings::get('media_image_quality','80')));
        return self::optimize((string)$file['tmp_name'],$folder,$maxWidth,$maxHeight,$quality,$targetBytes);
    }
    /** A path returned here is always relative to project root. Used by validated uploads and local tests. */
    public static function optimize(string $source,string $folder,int $maxWidth=1600,int $maxHeight=1200,int $quality=80,int $targetBytes=0):string
    {
        if(!preg_match('#^[a-z][a-z0-9_-]*$#',$folder))throw new \InvalidArgumentException('مسار غير صالح');
        if(!is_file($source)||!extension_loaded('gd'))throw new \RuntimeException('تتطلب معالجة الصور تفعيل PHP GD');
        $info=@getimagesize($source);$w=(int)($info[0]??0);$h=(int)($info[1]??0);$mime=(string)($info['mime']??'');
        if($w<24||$h<24||$w>8000||$h>8000||$w*$h>24000000||!in_array($mime,['image/jpeg','image/png','image/webp'],true))throw new \InvalidArgumentException('صيغة الصورة أو أبعادها غير مدعومة (JPG / PNG / WebP)');
        $src=match($mime){'image/jpeg'=>@imagecreatefromjpeg($source),'image/png'=>@imagecreatefrompng($source),default=>@imagecreatefromwebp($source)};
        if(!$src)throw new \InvalidArgumentException('تعذرت قراءة محتوى الصورة');
        try{
            if($mime==='image/jpeg'&&function_exists('exif_read_data')){
                $exif=@exif_read_data($source);$orientation=(int)($exif['Orientation']??1);
                if($orientation===3){$rot=imagerotate($src,180,0);if($rot){imagedestroy($src);$src=$rot;}}
                elseif($orientation===6||$orientation===8){$rot=imagerotate($src,$orientation===6?270:90,0);if($rot){imagedestroy($src);$src=$rot;$temp=$w;$w=$h;$h=$temp;}}
            }
            $scale=min(1,$maxWidth/$w,$maxHeight/$h);
            $nw=max(1,(int)floor($w*$scale));$nh=max(1,(int)floor($h*$scale));
            $webp=function_exists('imagewebp');
            $extension=$webp?'webp':($mime==='image/jpeg'?'jpg':'png');
            $dir=Config::root().'/public/uploads/'.$folder;
            if(!is_dir($dir)&&!mkdir($dir,0755,true)&&!is_dir($dir))throw new \RuntimeException('فشل إنشاء مجلد الصور');
            $name=bin2hex(random_bytes(16)).'.'.$extension;
            $tmp=$dir.'/.'.bin2hex(random_bytes(12)).'.tmp';
            try{
                // The original aspect ratio is maintained at every pass: no fixed-size banners or crops.
                // Only advertisement uploads request a size budget; other users of this service keep previous behavior.
                $sizeBudget=max(0,$targetBytes);
                $passes=$sizeBudget>0?4:1;
                for($pass=0;$pass<$passes;$pass++){
                    $dst=imagecreatetruecolor($nw,$nh);
                    if(!$dst)throw new \RuntimeException('تعذر تخصيص ذاكرة للصورة');
                    try{
                        imagealphablending($dst,false);imagesavealpha($dst,true);
                        $clear=imagecolorallocatealpha($dst,0,0,0,127);
                        imagefilledrectangle($dst,0,0,$nw,$nh,$clear);
                        if(!imagecopyresampled($dst,$src,0,0,0,0,$nw,$nh,$w,$h))throw new \RuntimeException('فشل تصغير الصورة');
                        $firstQuality=max(55,min(90,$quality));
                        for($q=$firstQuality;;$q=max(55,$q-10)){
                            $ok=$webp?imagewebp($dst,$tmp,$q):($extension==='jpg'?imagejpeg($dst,$tmp,$q):imagepng($dst,$tmp,9));
                            clearstatcache(true,$tmp);
                            if(!$ok||!is_file($tmp)||filesize($tmp)===0)throw new \RuntimeException('فشل ضغط الصورة');
                            if($sizeBudget===0||filesize($tmp)<=$sizeBudget||$q<=55||$extension==='png')break;
                        }
                    }finally{imagedestroy($dst);}
                    clearstatcache(true,$tmp);
                    if($sizeBudget===0||filesize($tmp)<=$sizeBudget||$pass===$passes-1||($nw<=420&&$nh<=420))break;
                    // Resize progressively only when encoding alone cannot meet the desired payload budget.
                    $nw=max(1,(int)floor($nw*0.82));$nh=max(1,(int)floor($nh*0.82));
                }
                chmod($tmp,0644);
                if(!rename($tmp,$dir.'/'.$name))throw new \RuntimeException('فشل حفظ الصورة');
                return '/public/uploads/'.$folder.'/'.$name;
            }finally{if(is_file($tmp))@unlink($tmp);}

        }finally{imagedestroy($src);}
    }
}
