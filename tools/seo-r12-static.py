#!/usr/bin/env python3
"""R12 source contract checks; not a substitute for executing PHP or database tests."""
from pathlib import Path
import re, subprocess
root=Path(__file__).resolve().parents[1]
def read(path):return (root/path).read_text()
n=0
def check(cond, desc):
    global n
    assert cond,desc
    n+=1
    print('PASS',n,desc)
app=read('app/Core/App.php')
route=read('app/Integration/PriceExport.php')
seo=read('app/Admin/SeoService.php')
reg=read('app/Admin/SeoRoutes.php')
enh=read('app/Core/SiteEnhancements.php')
opt=read('app/Admin/SeoOptimizer.php')
intel=read('app/Admin/SeoIntelligenceService.php')
analytics=read('app/Analytics/AnalyticsService.php')
tv=read('app/Views/current_price.php')
check("Response::redirect($base.'/ar/markets/current-price',301)" in app,'default Arabic homepage permanent redirect')
check("if($path==='/markets'||" in app,'legacy overview remains')
check("'current-price:'.$options['country']" in route and 'SeoService())->get' in route,'current-price and API use shared SEO service')
check('CurrentPriceSettings::path' in reg,'canonical country path registry')
check("'current-price:'" in seo and "'price-api'=>'Price API'" in seo,'admin registers all current price countries and API docs')
check('SeoRoutes::url($route,$lang)' in app and 'SeoRoutes::indexable' in app,'sitemap registry and noindex filter')
check('rel="canonical" href=' in enh and 'name="robots" content=' in enh and 'og_title' in enh,'central head metadata and OG')
check("'@type'=>'Country'" in enh and "'inLanguage'=>$lang" in enh and 'x-default' in enh,'regional and language structured markup')
check('hm-tv-methodology' in tv and 'SeoOptimizer::focus' in tv,'native expandable answers with stable intent order')
check("'start_url'=>$base.'/'.$locale.'/markets/current-price'" in enh,'PWA homepage updated')
check('COUNT(DISTINCT visitor_hash)' in opt and 'INTERVAL 28 DAY' in opt,'aggregate distinct session behavior')
check('MIN_VISITORS=30' in opt and 'MIN_IMPRESSIONS=100' in opt and 'HOLD_SECONDS=604800' in opt,'bounded optimization thresholds')
check("if(isset($manual[$key]))continue" in opt and "if(!$manual)$description=" in seo,'manual SEO retained')
check('GET_LOCK(?,0)' in opt and 'RELEASE_LOCK' in opt,'concurrency protection')
check('SeoOptimizer::runIfDue()' in read('cron.php') and 'syncIfDue()' in read('seo-cron.php'),'background operation and dedicated sync')
check('hash_equals($expected,$given)' in read('seo-cron.php') and 'self::csrf();$result=' in app,'auth and CSRF')
check('SeoIntelligenceService::relevant' in opt and 'query' in intel and 'aggregate[$key]' in intel,'related queries and alias merge')
check('performance' in opt and 'SUM(position_sum)' in opt and 'recent' in opt,'comparison of measured search performance')
check('SeoRoutes::path' in analytics and 'visitor_hash' in analytics and 'bot|crawler' in analytics,'normalized public analytics and bot filter')
check('analyticsAllowed()' in read('public/assets/js/portal.js') and 'analyticsPath()' in read('public/assets/js/portal.js'),'existing analytics consent and selected country')
check("header('Refresh: '" in route and 'http-equiv="refresh"' in read('app/Views/_price_export_header.php'),'native refresh preserved')
check('CREATE TABLE' not in opt and 'hm5_settings' in opt,'no new database structure')
check('seo-auto' in read('app/Views/admin_seo.php') and 'seo/optimize' in app,'dashboard control and audit action')
check('GSC_CLIENT_SECRET' in intel and not (root/'.env').exists(),'no packaged .env or injected GSC secrets')
print(f'ALL {n} R12 STATIC CHECKS PASSED')
