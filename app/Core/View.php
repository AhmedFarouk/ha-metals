<?php
declare(strict_types=1);
namespace HM5\Core;

final class View
{
    public static function render(string $name,array $vars=[]):string
    {
        $file=Config::root().'/app/Views/'.$name.'.php';if(!is_file($file))throw new \RuntimeException('View not found: '.$name);
        extract($vars,EXTR_SKIP);ob_start();require $file;$html=(string)ob_get_clean();return Theme::apply($name,SiteEnhancements::apply($name,$html,$vars),$vars);
    }
}
