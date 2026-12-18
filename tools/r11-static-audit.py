#!/usr/bin/env python3
"""Static verification; PHP and a browser still need their own runtime testing."""
from pathlib import Path
import subprocess, hashlib, re
ROOT=Path(__file__).resolve().parents[1]
def read(p):return (ROOT/p).read_text()
n=0
def check(ok,name):
    global n
    assert ok, name
    n+=1;print('PASS',n,name)
js=read('public/assets/js/current-price.js')
check(not re.search(r'location\.reload|setInterval|setTimeout|fetch\(',js),'TV script has no reload timer or fetch')
route=read('app/Integration/PriceExport.php')
check("header('Refresh: '" in route and 'ExportRefresh::tick()' in route,'server refresh and existing bounded collector')
header=read('app/Views/_price_export_header.php')
check('http-equiv="refresh"' in header and "['refresh_seconds']" in header,'HTML legacy fallback reads configured duration')
tv=read('app/Views/current_price.php')
check('method="get"' in tv and 'CurrentPriceSettings::path' in tv,'native GET form and market links')
settings=read('app/Integration/CurrentPriceSettings.php')
check('hm5_settings' in settings and 'ON DUPLICATE KEY UPDATE' in settings and 'MIN_REFRESH=15' in settings,'existing DB settings with validation')
app=read('app/Core/App.php')
check("if($path==='/admin/current-price')" in app and "self::csrf();" in app and "current_price_settings_update" in app,'admin route with CSRF and audit')
check("'/ar/markets/current-price'" in app and 'Theme::route' in app,'Arabic default route and theme switch')
check('Theme::apply' in read('app/Core/View.php'),'shared render path across HTML views')
theme=read('app/Core/Theme.php')
check("?'dark':'light'" in theme and 'setcookie' in theme and "'httponly'=>true" in theme and "'samesite'=>'Lax'" in theme,'server light default and protected preference cookie')
css=read('public/assets/css/price-export.css')
check('max-width:1800px' not in css and 'max-width:none' in css,'no maximum TV width')
check('@media(min-width:900px)' in css and '@media(max-width:899px)' in css and 'display:table' in css and 'display:block;width:100%' in css,'wide row, narrow stack and table fallback')
path=ROOT/'public/assets/css/themes.css'
before=hashlib.sha256(path.read_bytes()).hexdigest()
subprocess.run(['python3',str(ROOT/'tools/build-light-theme.py')],check=True)
check(hashlib.sha256(path.read_bytes()).hexdigest()==before,'theme CSS build reproducible')
styles=path.read_text()
check(styles.count('{')==styles.count('}'),'balanced generated CSS blocks')
check(all('/* '+f+' */' in styles for f in ['app.css','price-export.css','enhancements.css','market-chart-clean-553.css','admin-api.css']),'all five original stylesheet families covered')
def lum(h):
    rgb=[int(h[i:i+2],16)/255 for i in (1,3,5)]
    return sum(w*(v/12.92 if v<=.04045 else ((v+.055)/1.055)**2.4) for w,v in zip([.2126,.7152,.0722],rgb))
def ratio(a,b):
    lo,hi=sorted([lum(a),lum(b)])
    return (hi+.05)/(lo+.05)
for fg,bg,name in [('#1b2b40','#ffffff','body'),('#506179','#ffffff','muted'),('#825410','#ffffff','gold'),('#435a73','#ffffff','silver'),('#08764a','#ffffff','FX positive'),('#a91f36','#fbe9ed','error'),('#ffffff','#8b5e1b','primary control')]:
    r=ratio(fg,bg);check(r>=4.5,f'light {name} palette contrast {r:.2f}:1')
print(f'ALL {n} STATIC CHECKS PASSED (not a browser or PHP execution)')
