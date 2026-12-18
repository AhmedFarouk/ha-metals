#!/usr/bin/env bash
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"
echo '[1/24] PHP syntax'
find . -type f -name '*.php' -print0 | xargs -0 -n1 php -l >/dev/null
echo 'PASS'
echo '[2/24] JavaScript syntax'
for f in public/assets/js/*.js; do node --check "$f"; done
echo 'PASS'
echo '[3/24] Parser smoke'
php tools/parser-smoke.php
echo '[4/24] Indicator smoke'
php tools/indicator-smoke.php
echo '[5/24] Metals.dev policy smoke'
php tools/metals-dev-smoke.php
echo '[6/24] Production configuration audit'
php tools/production-audit.php
echo '[7/24] Full platform audit'
php tools/full-platform-audit.php
echo '[8/24] Public view rendering smoke (warnings are failures)'
for LANG_TEST in ar en; do for THEME_TEST in light dark; do HM5_TEST_LANG="$LANG_TEST" HM5_TEST_THEME="$THEME_TEST" php tools/view-smoke.php; done; done
echo '[9/24] Admin view rendering smoke (warnings are failures)'
php tools/admin-view-smoke.php
echo '[10/24] Source catalog audit'
php tools/source-catalog-audit.php
echo '[11/24] Legacy feature parity audit'
php tools/legacy-parity-audit.php
echo '[12/24] Realtime recovery audit'
php tools/realtime-recovery-audit.php
echo '[13/24] UI/V4 restoration audit'
php tools/ui-v4-audit.php
echo '[14/24] Admin completeness audit'
php tools/admin-complete-audit.php
echo '[15/24] All-source scheduler audit'
php tools/scheduler-all-sources-audit.php
echo '[16/24] Input safety audit'
php tools/input-safety-audit.php
echo '[17/24] Data integrity + chart recovery audit'
php tools/data-integrity-chart-audit.php
echo '[18/24] Production stability audit'
php tools/production-stability-audit.php
echo '[19/24] Market detail + FX classification audit'
php tools/market-detail-fx-audit.php
echo '[20/24] CBE official FX reliability audit'
php tools/cbe-official-fx-audit.php
echo '[21/24] Time-series recovery audit'
php tools/timeseries-recovery-audit.php
echo '[22/24] Chart generalization audit'
php tools/chart-generalization-audit.php
echo '[23/24] Update audit + operations 5.7.0'
php tools/update-audit-560-audit.php
echo '[24/24] Legacy architecture guard'
if grep -RInE 'BackgroundRefresh|market_chart_points|<iframe|worker\.php|MAX\(id\)' --include='*.php' --include='*.js' --include='*.html' app public index.php cron.php health.php >/tmp/hm5_legacy_guard.txt; then
  cat /tmp/hm5_legacy_guard.txt
  echo 'FAIL: legacy signatures detected'
  exit 1
fi
echo 'PASS'
echo '[PWA] Branded install & permissions regression'
php tools/pwa-branding-safety-audit.php
node tools/pwa-install-behavior-audit.cjs
echo 'ALL QA PASSED'
echo '[PWA] v5.8 native installation regression recovery'
node tools/pwa-install-regression-r6.cjs

echo "[PWA] r7 welcome invitation, durable opt-out and mobile brand actions"
node tools/pwa-entry-invite-r7.cjs
php tools/pwa-mobile-brand-r7.php
echo '[API] R10 admin URL generator and profiles'
php tools/api-manager-r10-audit.php
node tools/api-manager-r10-js.cjs
node tools/api-manager-r10-dom.cjs
echo '[TV] Current price R11 settings, PHP refresh and rendering'
php tools/price-export-audit.php
php tools/current-price-r11-audit.php
echo '[THEME] R11 server preference, safe return and bilingual render'
php tools/theme-r11-audit.php
echo '[SEO] R12 public homepage, canonical routes, intent decisions and safe defaults'
php tools/seo-r12-audit.php
python3 tools/seo-r12-static.py
