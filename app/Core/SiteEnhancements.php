<?php
declare(strict_types=1);
namespace HM5\Core;
use HM5\Ads\AdService;
use HM5\Admin\SeoRoutes;
use HM5\Market\CountryCatalog;

/** Non-invasive public layout enhancements. Original routes and pricing templates stay intact. */
final class SiteEnhancements
{
    public static function apply(string $view,string $html,array $vars):string
    {
        if(!in_array($view,['overview','country','market','comparison','calculator','current_price','price_api'],true))return $html;
        $base=Config::basePath();$lang=($vars['lang']??'ar')==='en'?'en':'ar';$ar=$lang==='ar';$esc=static fn($s)=>htmlspecialchars((string)$s,ENT_QUOTES,'UTF-8');$logo=SiteSettings::logo();
        if($logo!==''){
            $brand='<img class="hm-brand-image" src="'.$esc($base.$logo).'?v='.rawurlencode(SiteSettings::logoRevision()).'" width="48" height="48" alt="'.$esc(SiteSettings::companyName($lang)).'">';
            $html=str_replace('<span class="pmic-logo">PMIC</span>',$brand,$html);
        }
        $name=SiteSettings::companyName($lang);$seo=$vars['seo']??[];$title=(string)($seo['title']??$name);$desc=(string)($seo['description']??'');$url=(string)($seo['canonical_url']??SiteSettings::publicUrl().'/'.$lang.'/markets');$icon=SiteSettings::publicUrl().$logo;$route=(string)($seo['route_key']??'');$robots=SeoRoutes::robots((string)($seo['robots']??'index,follow'));
        $about=[['@type'=>'Thing','name'=>'Gold'],['@type'=>'Thing','name'=>'Silver']];
        if(preg_match('/^(?:current-price|country|market):([A-Z]{2})(?::(gold|silver))?$/',$route,$market)){
            $c=CountryCatalog::get($market[1]);$about=[['@type'=>'Country','name'=>$c['name_'.$lang]]];
            if($view==='current_price'){foreach(['gold','silver','fx'] as $asset)if(!empty($vars['tvSettings'][$asset]))$about[]=['@type'=>'Thing','name'=>['gold'=>'Gold','silver'=>'Silver','fx'=>'Official USD exchange rate'][$asset]];}
            elseif(isset($market[2]))$about[]=['@type'=>'Thing','name'=>ucfirst($market[2])];
            else{ $about[]=['@type'=>'Thing','name'=>'Gold'];$about[]=['@type'=>'Thing','name'=>'Silver'];}
        }
        $fallbackIcon=SiteSettings::publicUrl().'/public/assets/icons/icon-512.png';if($logo==='')$icon=$fallbackIcon;
        $website=['@context'=>'https://schema.org','@graph'=>[
            ['@type'=>'Organization','@id'=>SiteSettings::publicUrl().'#organization','name'=>SiteSettings::get('seo_organization_name',$name),'url'=>SiteSettings::publicUrl(),'logo'=>['@type'=>'ImageObject','url'=>$icon],'email'=>SiteSettings::get('company_email')?:null,'telephone'=>SiteSettings::get('company_phone')?:null,
                'address'=>['@type'=>'PostalAddress','streetAddress'=>SiteSettings::get('company_address_'.$lang)?:null,'addressLocality'=>SiteSettings::get('company_city')?:null,'addressCountry'=>SiteSettings::get('company_country')?:null],
                'contactPoint'=>['@type'=>'ContactPoint','contactType'=>'customer support','email'=>SiteSettings::get('company_email')?:null,'telephone'=>SiteSettings::get('company_phone')?:null],
                'sameAs'=>array_values(array_filter([SiteSettings::get('company_website'),SiteSettings::get('company_facebook'),SiteSettings::get('company_linkedin')]))],
            ['@type'=>'WebSite','@id'=>SiteSettings::publicUrl().'#website','name'=>$name,'url'=>SiteSettings::publicUrl(),'inLanguage'=>['ar','en'],'publisher'=>['@id'=>SiteSettings::publicUrl().'#organization']],
            ['@type'=>'WebPage','@id'=>$url.'#webpage','name'=>$title,'description'=>$desc,'url'=>$url,'inLanguage'=>$lang,'isPartOf'=>['@id'=>SiteSettings::publicUrl().'#website'],'about'=>$about],
        ]];
        $json=json_encode($website,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT);
        $alts='';$eligible=['ar'=>true,'en'=>true];
        if($route!==''){
            try{$st=Db::pdo()->prepare('SELECT locale,robots FROM hm5_seo_pages WHERE route_key=?');$st->execute([$route]);foreach($st->fetchAll() as $row)$eligible[$row['locale']]=SeoRoutes::indexable((string)($row['robots']??'index,follow'));}catch(\Throwable){}
        }
        if(SeoRoutes::indexable($robots))foreach(['ar','en','x-default'] as $alt){
            $target=$alt==='x-default'?'ar':$alt;if(empty($eligible[$target]))continue;
            $translated=SeoRoutes::url($route,$target)??preg_replace('#/(ar|en)/markets(?=/|$)#','/'.$target.'/markets',$url,1);
            $alts.='<link rel="alternate" hreflang="'.$alt.'" href="'.$esc($translated).'">';
        }
        // Replace template metadata once, including templates that previously omitted robots.
        $html=preg_replace('#<link\s+(?=[^>]*\brel="(?:alternate|canonical)")[^>]*>#i','',$html);
        $html=preg_replace('#<meta\s+(?=[^>]*\bname="(?:description|robots)")[^>]*>#i','',$html);
        $ogTitle=(string)($seo['og_title']??$title);$ogDesc=(string)($seo['og_description']??$desc);
        $head='<link rel="canonical" href="'.$esc($url).'"><meta name="description" content="'.$esc($desc).'"><meta name="robots" content="'.$esc($robots).'">'.$alts.'<meta property="og:type" content="website"><meta property="og:locale" content="'.($ar?'ar':'en').'"><meta property="og:title" content="'.$esc($ogTitle).'"><meta property="og:description" content="'.$esc($ogDesc).'"><meta property="og:url" content="'.$esc($url).'"><meta property="og:image" content="'.$esc($icon).'"><meta name="twitter:card" content="summary_large_image"><meta name="twitter:title" content="'.$esc($ogTitle).'"><meta name="twitter:description" content="'.$esc($ogDesc).'">';
        // All installation/shortcut name surfaces derive from the dashboard; never from static templates.
        $head.='<meta name="theme-color" content="#071a30"><meta name="application-name" content="'.$esc($name).'">';
        $head.='<meta name="apple-mobile-web-app-title" content="'.$esc($name).'">';
        $head.='<meta property="og:site_name" content="'.$esc($name).'">';
        $logoVersion=$logo!==''?SiteSettings::logoRevision():Config::version();$favicon=$esc($base).'/public/'.($logo!==''?'uploads/branding/icon-192.png':'assets/icons/icon-192.png').'?v='.$esc($logoVersion);
        $manifestHref=$base.'/manifest.webmanifest?lang='.$lang.'&v='.SiteSettings::appIdentityRevision($lang);
        $head.='<link rel="manifest" href="'.$esc($manifestHref).'"><link rel="icon" href="'.$favicon.'"><link rel="apple-touch-icon" href="'.$favicon.'">';
        // Capture the install offer in <head>, before the deferred enhancements.js initializes.
        // The prompt itself is invoked only from an explicit user click.
        $head.='<script>window.addEventListener("beforeinstallprompt",function(event){event.preventDefault();window.__hm5InstallEvent=event;},{capture:true});</script>';
        // Browser-created shortcuts may use the document title when they do not use the manifest.
        $headTitle=trim($title)!==''?$title:$name;
        $pageTitle=$headTitle;
        if(stripos($pageTitle,$name)===false)$pageTitle.=' | '.$name;
        $html=preg_replace_callback('#<title\b[^>]*>.*?</title>#is',static fn()=>'<title>'.$esc($pageTitle).'</title>',$html,1);
        $head.='<link rel="stylesheet" href="'.$esc($base).'/public/assets/css/enhancements.css?v='.$esc(Config::assetVersion('public/assets/css/enhancements.css')).'">';
        $head.='<script>window.HM5Privacy={analyticsAllowed:()=>{try{return JSON.parse(localStorage.getItem("hm5_cookie_choice")||"null")?.analytics===true}catch(e){return false}}};</script>';
        $head.='<script type="application/ld+json">'.$json.'</script>';
        $html=str_replace('</head>',$head.'</head>',$html);
        $label=$ar?'تثبيت التطبيق':'Install app';$button='<button type="button" class="hm-install-shortcut" data-hm-install aria-label="'.$esc($label).'">'.$esc($label).'</button>';
        $calculator=$ar?'حاسبة الأسعار':'Value calculator';
        $links='<a href="'.$esc($base.'/'.$lang.'/markets/calculator').'">'.$calculator.'</a>';
        $currentNav=$view==='current_price'&&$route!==''?($base.(SeoRoutes::path($route,$lang)??('/'.$lang.'/markets/current-price'))):$base.'/'.$lang.'/markets/current-price';
        $links.='<a '.($view==='current_price'?'class="active" aria-current="page" ':'').'href="'.$esc($currentNav).'">'.($ar?'السعر الحالي':'Current prices').'</a><a href="'.$esc($base.'/'.$lang.'/markets/price-api').'">'.($ar?'API الأسعار':'Price API').'</a>';
        if($view==='calculator')$links.='<a href="'.$esc($base.'/'.($ar?'en':'ar').'/markets/calculator').'">'.($ar?'EN':'AR').'</a>';
        // Desktop navigation keeps its own action; a separate CTA lives directly below the logo on mobile.
        $html=preg_replace('#</nav>#',$links.$button.'</nav>',$html,1);
        $mobileButton='<button type="button" class="hm-install-shortcut hm-install-mobile" data-hm-install aria-label="'.$esc($label).'">'.$esc($label).'</button>';
        $html=preg_replace_callback('#(<a\b(?=[^>]*\bclass="pmic-brand")[^>]*>.*?</a>)#is',
            static fn($match)=>'<div class="hm-mobile-brand-stack">'.$match[1].$mobileButton.'</div>', $html, 1);
        $ads=new AdService();
        if($view==='current_price'){
            $tvSettings=$vars['tvSettings']??\HM5\Integration\CurrentPriceSettings::defaults();
            $header=$tvSettings['show_ad']==='1'?$ads->html('header',$lang):'';
            $content=$footer=''; // TV uses only its configurable header advertising slot.
        }else{$header=$ads->html('header',$lang);$content=$ads->html('content',$lang);$footer=$ads->html('footer',$lang);}
        if($header!=='')$html=preg_replace('#</header>#','</header>'.$header,$html,1);
        if($content!==''){
            $main=strpos($html,'<main');$end=$main!==false?strpos($html,'</main>',$main):false;$i=$main===false?false:strpos($html,'</section>',$main);
            if($i!==false&&$end!==false&&$i<$end){$second=strpos($html,'</section>',$i+10);$at=($second!==false&&$second<$end)?$second+10:$i+10;$html=substr_replace($html,$content,$at,0);}
            else $html=str_replace('</main>',$content.'</main>',$html);
        }
        if($footer!=='')$html=preg_replace('#<footer\b#',$footer.'<footer',$html,1);
        if(!in_array($view,['calculator','current_price','price_api'],true)){
            $q1=$ar?'متى يتم تحديث الأسعار؟':'When do prices update?';$a1=$ar?'تُحدّث المصادر بحسب جدولها، وتعرض الصفحات آخر وقت محفوظ لكل سوق.':'Sources are refreshed according to their schedules; pages display each market’s latest recorded time.';
            $q2=$ar?'ما معنى السعر النظري؟':'What is a theoretical price?';$a2=$ar?'هو تقدير مشتق من السعر العالمي وسعر الصرف، ويختلف عن أسعار المصادر المحلية المباشرة.':'An estimate derived from global prices and currency rates rather than local direct quotes.';
            $q3=$view==='comparison'?($ar?'كيف تُقارن الأسعار بين الدول؟':'How are countries compared?'):($ar?'هل التوقعات توصية استثمارية؟':'Are forecasts investment advice?');
            $a3=$view==='comparison'?($ar?'اختر المعدن والعيار والفترة؛ تعرض المقارنة القيم وفق البيانات المتاحة.':'Choose the metal, purity and period; the comparison uses available market data.'):($ar?'لا. المؤشرات والتوقعات إحصائية وليست توصية أو ضمانًا لحركة السعر.':'No. Statistical indicators are not investment recommendations or price guarantees.');
            $faq='<section class="hm-faq shell" aria-label="FAQ"><h2>'.($ar?'أسئلة شائعة عن الأسعار':'Frequently asked questions').'</h2>';
            foreach([[$q1,$a1],[$q2,$a2],[$q3,$a3]] as [$question,$answer])$faq.='<details><summary>'.$esc($question).'</summary><p>'.$esc($answer).'</p></details>';
            $faq.='</section>';
            $html=str_replace('</main>',$faq.'</main>',$html);
        }
        $privacyText=$ar?'ملفات Cookies الضرورية لازمة لتشغيل الموقع. تحليل الزيارات وإشعارات الجهاز اختياريان ومستقلان. لن نطلب إذن الجهاز إلا إذا اخترت الإشعارات، ويمكنك تغيير تفضيلاتك في أي وقت.':'Essential cookies are required for the site. Visit analytics and device notifications are separate, optional choices. We only ask for device permission when you enable notifications, and you can change your choices later.';
        $installText=$ar?'يمكنك إضافة «'.$name.'» إلى الشاشة الرئيسية للوصول السريع إلى أسعار المعادن.':'Add “'.$name.'” to your home screen for fast access to metal prices.';
        $email=SiteSettings::get('company_email');$phone=SiteSettings::get('company_phone');$address=SiteSettings::get('company_address_'.$lang);
        $whatsapp=trim(SiteSettings::get('company_whatsapp'));$whatsappNumber=preg_replace('/[^0-9]/','',$whatsapp);
        $socialLinks=['company_website'=>$ar?'الموقع الرسمي':'Official website','company_facebook'=>'Facebook','company_linkedin'=>'LinkedIn'];
        if($email!==''||$phone!==''||$address!==''||$whatsappNumber!==''||array_filter(array_map([SiteSettings::class,'get'],array_keys($socialLinks)))){
            $contacts='<div class="hm-footer-contacts shell"><strong>'.$esc(SiteSettings::companyName($lang)).'</strong>';
            if($email!=='')$contacts.='<a href="mailto:'.$esc($email).'">'.$esc($email).'</a>';
            if($phone!=='')$contacts.='<a href="tel:'.$esc(preg_replace('/[^+0-9]/','',$phone)).'">'.$esc($phone).'</a>';
            if($address!=='')$contacts.='<span>'.$esc($address).'</span>';
            if($whatsappNumber!=='')$contacts.='<a href="https://wa.me/'.$esc($whatsappNumber).'" target="_blank" rel="noopener noreferrer">WhatsApp</a>';
            foreach($socialLinks as $key=>$label){$link=SiteSettings::get($key);if($link!==''&&filter_var($link,FILTER_VALIDATE_URL)&&strtolower((string)parse_url($link,PHP_URL_SCHEME))==='https')$contacts.='<a href="'.$esc($link).'" target="_blank" rel="noopener noreferrer">'.$esc($label).'</a>';}
            $html=str_replace('</footer>',$contacts.'</div></footer>',$html);
        }
        // Consent may be updated or withdrawn without clearing unrelated application data.
        $privacyButton='<button class="hm-privacy-settings" type="button" data-hm-consent-open>'.($ar?'تفضيلات الخصوصية وCookies':'Privacy & Cookie preferences').'</button>';
        $html=str_replace('</footer>',$privacyButton.'</footer>',$html);
        $ui='<div class="hm-consent hm-consent-choices" data-hm-consent hidden role="dialog" aria-modal="true" aria-labelledby="hm-consent-title" tabindex="-1">'
            .'<h3 id="hm-consent-title">'.($ar?'الخصوصية وملفات Cookies':'Privacy and cookies').'</h3><p>'.$privacyText.'</p>'
            .'<div class="hm-consent-required"><strong>'.($ar?'الضرورية':'Essential').'</strong><span>'.($ar?'مفعّلة دائمًا لتشغيل الموقع':'Always on for core functionality').'</span></div>'
            .'<label class="hm-consent-option"><input type="checkbox" data-hm-analytics-opt><span><strong>'.($ar?'تحليل سلوك الزيارات':'Visit behavior analytics').'</strong><small>'.($ar?'الصفحات المزارة ومصدر الزيارة ونوع الجهاز؛ لتحسين الأداء والمحتوى':'Visited pages, traffic source and device type, to improve the site').'</small></span></label>'
            .'<label class="hm-consent-option"><input type="checkbox" data-hm-notification-opt><span><strong>'.($ar?'إشعارات الجهاز':'Device notifications').'</strong><small>'.($ar?'تتطلب إذنًا مستقلًا من المتصفح؛ ويمكن إيقافها لاحقًا':'Requires separate browser permission; you can turn them off later').'</small></span></label>'
            .'<p class="hm-permission-status" data-hm-notification-status aria-live="polite"></p>'
            .'<div class="hm-dialog-actions"><button type="button" data-hm-consent-necessary>'.($ar?'الضرورية فقط':'Essential only').'</button><button type="button" class="hm-action" data-hm-consent-save>'.($ar?'حفظ التفضيلات':'Save preferences').'</button></div></div>';
        $installHeading=$ar?'تثبيت التطبيق: '.$name:'Install app: '.$name;
        $androidHelp=$ar?'على Android افتح قائمة المتصفح (⋮) واختر «إضافة إلى الشاشة الرئيسية» ثم «إنشاء اختصار» إن توفر. إذا ظهر تحذير Google Play Protect، ألغِ تثبيت الحزمة ولا تضغط «التثبيت على أي حال». يمكنك استخدام الموقع مباشرة من المتصفح.':'On Android open the browser menu (⋮) and select “Add to Home screen”, then “Create shortcut” if offered. If Google Play Protect warns about an app package, cancel installation; do not bypass the warning. The website remains usable in your browser.';
        $ui.='<div class="hm-consent hm-install-modal" data-hm-install-modal hidden role="dialog" aria-modal="true" aria-label="'.$esc($installHeading).'" tabindex="-1"><h3>'.$esc($installHeading).'</h3><p data-hm-install-intro>'.$esc($installText).'</p><div class="hm-dialog-actions hm-install-invite-actions" data-hm-install-intro-actions><button type="button" class="hm-action hm-install-start" data-hm-install-start>'.($ar?'تثبيت التطبيق':'Install app').'</button></div><p data-hm-ios-help hidden>'.($ar?'في iPhone: اضغط مشاركة ثم «إضافة إلى الشاشة الرئيسية».':'On iPhone, use Share then Add to Home Screen.').'</p><p class="hm-install-safety-help" data-hm-android-help hidden tabindex="-1">'.$esc($androidHelp).'</p><p data-hm-desktop-help hidden>'.($ar?'إذا لم يعرض المتصفح نافذة التثبيت، افتح قائمته واختر «تثبيت التطبيق» عند توفره.':'If the browser does not offer an install dialog, open its menu and select “Install app” when available.').'</p><p data-hm-install-ready hidden role="status">'.($ar?'أصبح تثبيت التطبيق متاحًا. اضغط «تثبيت الآن» للمتابعة.':'App installation is ready. Select “Install now” to continue.').'</p><div class="hm-dialog-actions"><button type="button" data-hm-install-close>'.($ar?'لاحقًا':'Not now').'</button><button type="button" class="hm-action" data-hm-install-retry hidden>'.($ar?'تثبيت الآن':'Install now').'</button></div><label class="hm-install-optout"><input type="checkbox" data-hm-install-never><span>'.($ar?'عدم إظهار هذه الرسالة مرة أخرى':'Do not show this message again').'</span></label></div>';
        $ui.='<script src="'.$esc($base).'/public/assets/js/enhancements.js?v='.$esc(Config::assetVersion('public/assets/js/enhancements.js')).'" defer></script>';
        return str_replace('</body>',$ui.'</body>',$html);
    }
    public static function manifest(string $locale='ar'):array
    {
        $locale=$locale==='en'?'en':'ar';
        $base=Config::basePath();$custom=SiteSettings::logo()!=='';
        $folder=$base.($custom?'/public/uploads/branding/':'/public/assets/icons/');
        $version=$custom?SiteSettings::logoRevision():Config::version();
        $name=SiteSettings::companyName($locale);
        return [
            'id'=>$base.'/', // Stable across rebranding and both locales: no duplicate installs.
            'name'=>$name,'short_name'=>$name,
            'description'=>$locale==='ar'?'أسعار الذهب والفضة في الأسواق':'Gold and silver prices across markets',
            'lang'=>$locale,'dir'=>$locale==='ar'?'rtl':'ltr',
            'start_url'=>$base.'/'.$locale.'/markets/current-price','scope'=>$base.'/','display'=>'standalone',
            'prefer_related_applications'=>false,'background_color'=>Theme::current()==='light'?'#f3f6fa':'#071a30','theme_color'=>Theme::current()==='light'?'#f3f6fa':'#071a30',
            'icons'=>[
                ['src'=>$folder.'icon-192.png?v='.rawurlencode($version),'sizes'=>'192x192','type'=>'image/png','purpose'=>'any'],
                ['src'=>$folder.'icon-512.png?v='.rawurlencode($version),'sizes'=>'512x512','type'=>'image/png','purpose'=>'any']
            ]
        ];
    }
    public static function llms():string
    {
        $url=SiteSettings::publicUrl();return '# '.SiteSettings::companyName('en')."\n\nPublic precious metals market reference. Prices are collected from providers and updated when site visitors open the site; they are informational and not financial advice. Observations may be theoretical or derived, as identified on market pages.\n\n## Current prices (main entry)\n- [أسعار الذهب والفضة اليوم]({$url}/ar/markets/current-price)\n- [Current metal prices]({$url}/en/markets/current-price)\n\n## Main pages\n- [Arabic market overview]({$url}/ar/markets)\n- [English market overview]({$url}/en/markets)\n- [Country comparison]({$url}/en/markets/comparison)\n- [Gold in Egypt]({$url}/en/markets/gold)\n- [Silver in Egypt]({$url}/en/markets/silver)\n\n## Data access\n- [Sitemap]({$url}/sitemap.xml)\n- Prices include confidence/source metadata and timestamps. Prefer timestamped values; do not describe expired observations as live.\n";
    }
}
