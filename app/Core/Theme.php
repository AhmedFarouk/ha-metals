<?php
declare(strict_types=1);
namespace HM5\Core;

/** Server-rendered appearance preference: works in both languages and without JavaScript. */
final class Theme
{
    public const COOKIE='hm5_theme';
    public static function current():string
    {
        return ($_COOKIE[self::COOKIE]??null)==='dark'?'dark':'light';
    }
    public static function returnPath(mixed $value,string $base):string
    {
        $fallback=$base.'/ar/markets/current-price';
        if(!is_string($value)||strlen($value)>3072||preg_match('/[\x00-\x20\x7f\\\\]/',$value)||preg_match('/%(?:0[ad])/i',$value))return $fallback;
        if(!str_starts_with($value,'/')||str_starts_with($value,'//'))return $fallback;
        $path=parse_url($value,PHP_URL_PATH);
        if(!is_string($path)||preg_match('/%(?:5c|2f)/i',$path)||!str_starts_with($path,$base.'/'))return $fallback;
        $local=substr($path,strlen($base));
        if(!preg_match('#^/(?:ar|en)/markets(?:/[-a-zA-Z0-9]+)*/?$|^/admin(?:/[-a-zA-Z0-9]+)*/?$#D',$local))return $fallback;
        return $value;
    }

    public static function route(string $path,string $method,string $base):void
    {
        if($path!=='/theme')return;
        if($method!=='GET'){header('Allow: GET');Response::html('<h1>405</h1>',405);}
        $mode=$_GET['mode']??null;
        if(!in_array($mode,['light','dark'],true))Response::html('<h1>400</h1>',400);
        setcookie(self::COOKIE,$mode,[
            'expires'=>time()+31536000,'path'=>$base?:'/',
            'secure'=>(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off')||strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO']??''))==='https',
            'httponly'=>true,'samesite'=>'Lax',
        ]);
        Response::redirect(self::returnPath($_GET['return']??null,$base),303);
    }

    public static function apply(string $view,string $html,array $vars):string
    {
        if(!str_contains($html,'</head>'))return $html;
        $theme=self::current();$next=$theme==='light'?'dark':'light';
        $lang=($vars['lang']??$vars['ui']??'ar')==='en'?'en':'ar';$ar=$lang==='ar';
        $base=(string)($vars['base']??Config::basePath());
        $e=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');
        $html=preg_replace('/<html\b/i','<html data-theme="'.$theme.'"',$html,1);
        $color=$theme==='light'?'#f3f6fa':'#071a30';
        $html=preg_replace('/<meta\s+name="theme-color"[^>]*>/i','',$html);
        $html=str_replace('</head>','<meta name="theme-color" content="'.$color.'"><link rel="stylesheet" href="'.$e($base.'/public/assets/css/themes.css?v='.Config::assetVersion('public/assets/css/themes.css')).'"></head>',$html);
        $url=$base.'/theme?'.http_build_query(['mode'=>$next,'return'=>self::returnPath($_SERVER['REQUEST_URI']??null,$base)]);
        $label=$next==='dark'?($ar?'النمط الداكن':'Dark mode'):($ar?'النمط الفاتح':'Light mode');
        $link='<a class="hm-theme-switch" href="'.$e($url).'" title="'.$e($label).'"><span aria-hidden="true">'.($next==='dark'?'☾':'☀').'</span> '.$e($label).'</a>';
        if($view==='admin_login')return str_replace('<main class="admin-login-wrap">','<div class="hm-login-theme">'.$link.'</div><main class="admin-login-wrap">',$html);
        if(str_starts_with($view,'admin_')){
            return str_replace('<div class="admin-top-actions-v4">','<div class="admin-top-actions-v4">'.$link,$html);
        }
        if($view==='current_price'&&(($vars['tvSettings']['show_header']??'1')==='0'))return str_replace('<div class="hm-tv-tools">','<div class="hm-tv-tools">'.$link,$html);
        return preg_replace_callback('#</nav>#',static fn()=> $link.'</nav>',$html,1)??$html;
    }
}
