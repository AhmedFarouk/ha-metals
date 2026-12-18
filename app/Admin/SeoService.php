<?php
declare(strict_types=1);
namespace HM5\Admin;

use HM5\Core\{Config,Db};
use HM5\Market\CountryCatalog;

final class SeoService
{
    public function get(string $routeKey,string $locale,array $defaults=[]):array
    {
        $locale=$locale==='en'?'en':'ar';$st=Db::pdo()->prepare('SELECT * FROM hm5_seo_pages WHERE route_key=? AND locale=? LIMIT 1');$st->execute([$routeKey,$locale]);$row=$st->fetch()?:[];
        $manual=($row['mode']??'auto')==='manual';
        $title=$manual&&trim((string)($row['title']??''))!==''?$row['title']:($defaults['title']??Config::get('APP_NAME','Precious Metals Intelligence Center'));
        $description=$manual&&trim((string)($row['description']??''))!==''?$row['description']:($defaults['description']??'');
        if(!$manual)$description=SeoOptimizer::copy($routeKey,$locale,(string)$description);
        // Canonical destinations are registry-controlled; stale manual aliases are never emitted.
        $canonical=SeoRoutes::url($routeKey,$locale)??($defaults['canonical_url']??'');
        return [
            'route_key'=>$routeKey,'locale'=>$locale,'mode'=>$row['mode']??'auto',
            'title'=>$title,'description'=>$description,'canonical_url'=>$canonical,
            'robots'=>SeoRoutes::robots((string)($row['robots']??$defaults['robots']??'index,follow')),
            'og_title'=>$manual&&trim((string)($row['og_title']??''))!==''?$row['og_title']:$title,
            'og_description'=>$manual&&trim((string)($row['og_description']??''))!==''?$row['og_description']:$description,
        ];
    }
    public function all():array
    {
        return Db::pdo()->query('SELECT * FROM hm5_seo_pages ORDER BY route_key,locale')->fetchAll();
    }
    public function routeOptions():array
    {
        $out=[];
        foreach(CountryCatalog::all() as $code=>$c)$out['current-price:'.$code]='السعر الحالي / Current Prices — '.$c['name_en'];
        $out+=['markets'=>'Markets Overview','comparison'=>'Country Comparison','calculator'=>'Price Calculator','price-api'=>'Price API'];
        foreach(CountryCatalog::all() as $code=>$c){$out['country:'.$code]='Country: '.$c['name_en'];foreach(['gold','silver'] as $a)$out['market:'.$code.':'.$a]=$c['name_en'].' '.ucfirst($a);}
        return $out;
    }
    public function save(array $in):void
    {
        $route=(string)($in['route_key']??'');$locale=(string)($in['locale']??'ar');if(!isset($this->routeOptions()[$route])||!in_array($locale,['ar','en'],true))throw new \InvalidArgumentException('مسار الصفحة أو اللغة غير صالح');
        $mode=($in['mode']??'auto')==='manual'?'manual':'auto';
        $clean=static function($v,$n):string{$v=trim((string)$v);if(!preg_match('//u',$v))throw new \InvalidArgumentException('نص غير صالح');preg_match_all('/./us',$v,$chars);return implode('',array_slice($chars[0],0,$n));};
        $canonical=trim((string)($in['canonical_url']??''));
        if($canonical!==''&&$canonical!==SeoRoutes::url($route,$locale))throw new \InvalidArgumentException('Canonical يجب أن يطابق رابط الصفحة واللغة المسجل في Sitemap؛ اتركه فارغًا للاختيار التلقائي.');
        $st=Db::pdo()->prepare("INSERT INTO hm5_seo_pages(route_key,locale,mode,title,description,canonical_url,robots,og_title,og_description,updated_at) VALUES(?,?,?,?,?,?,?,?,?,NOW()) ON DUPLICATE KEY UPDATE mode=VALUES(mode),title=VALUES(title),description=VALUES(description),canonical_url=VALUES(canonical_url),robots=VALUES(robots),og_title=VALUES(og_title),og_description=VALUES(og_description),updated_at=NOW()");
        $st->execute([$route,$locale,$mode,$clean($in['title']??'',255),$clean($in['description']??'',700),$canonical,SeoRoutes::robots((string)($in['robots']??'index,follow')),$clean($in['og_title']??'',255),$clean($in['og_description']??'',700)]);
    }
}
