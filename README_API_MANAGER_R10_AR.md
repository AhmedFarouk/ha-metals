# HA Metals v5.8.0 — r10 | إدارة API

## التثبيت
- **الترقية من r9:** فك ضغط حزمة PATCH داخل مجلد المشروع `/metals` مع الاستبدال لملفات الكود المحددة. خذ نسخة احتياطية أولًا. لا تحذف ملفات السيرفر.
- **النسخة FULL:** تشمل جميع ملفات المشروع من r9 والتعديلات الجديدة، باستثناء ملف `.env` الفعلي لحماية إعدادات الاتصال والأسرار. احتفظ بملف `.env` ومحتويات `public/uploads` و`storage` الحالية. للتثبيت الجديد استخدم `.env.example` واضبطه ثم اتبع دليل 5.8.
- لا يلزم تعديل قاعدة البيانات أو تشغيل Migration جديد في ترقية r9 → r10؛ تُحفظ تعريفات الروابط داخل جدول `hm5_settings` الحالي. إصدار Schema يبقى 5.8.0.
- تأكد من ضبط `APP_URL="https://example.com/metals"` في البيئة الفعلية. إذا غيّرت الخدمة، أدخل الرابط الأساسي الجديد.
- افتح https://example.com/metals/admin/api بعد تسجيل الدخول.

## طريقة الاستخدام
1. اختر الدولة ولغة JSON.
2. اختر عيار الذهب ونقاء الفضة والحقول المطلوبة لكل معدن. يمكن استبعاد معدن تمامًا بإلغاء تحديد حقوله.
3. اختر واحدًا أو أكثر من متوسط سعر الدولار الرسمي وسعر شرائه وبيعه. يمكن تصدير الدولار فقط.
4. اضغط اختبار الاستجابة الحية للتحقق من HTTP ومدة الطلب والقيم والمصدر والحداثة.
5. انسخ رابط JSON لتطبيق أو بوت، أو كود HTML للموقع.
6. لحفظ رابط قابل لإدارة إعداداته لاحقًا، أدخل الاسم، اترك التفعيل محددًا ثم احفظ. يظهر رابط ثابت بصيغة `?profile=<id>`.
7. لتغيير الدولة والعيار والحقول لرابط محفوظ، اضغط تعديل / إيقاف. احفظ دون تغيير الرابط. لإيقافه ألغِ علامة التفعيل ثم احفظ. الحذف نهائي للرابط المُدار.
8. الروابط المباشرة التي لا تعتمد على `profile` مستقلة ولا تتوقف بحذف أو تعطيل رابط محفوظ.

## Direct API — المعاملات
جميع المعاملات القديمة تبقى متوافقة: `country, assets, metrics, gold_purity, silver_purity, fx, lang`.
- `gold_metrics`, `silver_metrics`: اختيار مستقل من `average_buy,average_sell,highest_sell`؛ عند عدم تحديدهما يستخدم المعدن `metrics` المعتاد.
- `assets=none&fx=1`: الدولار فقط. `assets=none&fx=0` طلب غير صالح (400).
- `fx_fields=mid,buy,sell`: الحقول الرسمية التي تريدها؛ الافتراضي جميعها. قيم أسعار FX غير المختارة تُحذف من كائن official_fx. يبقى official_fx = null عند عدم وجود قراءة صالحة أو إيقافه.
- `profile=<id>`: الرابط الثابت العام، لا يُجمع مع معاملات أخرى. 404 عند التعطيل أو الحذف. قيمة profile ليست مفتاحًا سريًا ولا تمنح حق الوصول لبيانات الإدارة.
- يتم إبقاء البيانات التعريفية اللازمة (العملة، العيار، وقت التحديث، المصدر، freshness، revisions). الحقول الرقمية غير المختارة لا تُصدَّر.

### أمثلة
ذهب مصر عيار 21 — متوسط البيع، وفضة 999 — أعلى بيع، دون الدولار:
```
https://example.com/metals/api/v5/export/prices?country=EG&assets=gold,silver&gold_purity=21&silver_purity=999&gold_metrics=average_sell&silver_metrics=highest_sell&fx=0&lang=ar
```
الدولار الرسمي في مصر — متوسط فقط:
```
https://example.com/metals/api/v5/export/prices?country=EG&assets=none&fx=1&fx_fields=mid&lang=ar
```
ذهب الإمارات 24 — متوسط شراء وبيع:
```
https://example.com/metals/api/v5/export/prices?country=AE&assets=gold&gold_purity=24&gold_metrics=average_buy,average_sell&fx=0&lang=en
```
نموذج تضمين (يتولد تلقائيًا في اللوحة):
```html
<script async src="https://example.com/metals/public/assets/js/price-widget.js" data-country="EG" data-lang="ar" data-assets="gold" data-gold-purity="21" data-gold-metrics="average_sell" data-fx="0"></script>
```

## التحديث الحي
- تستخدم كل الروابط (المباشرة والمُدارة) نفس نظام r9: قفل MySQL مشترك، تحديث المصادر المستحقة فقط، ثم قراءة الأسعار.
- تعرض اللوحة ما إذا كان تحديث API مفعّلًا وفق إعدادات `EXPORT_AUTO_REFRESH_ENABLED` و`COLLECTOR_ENABLED`. لم تُغيّر هذه الإعدادات.
- يحدّث Widget البيانات كل 60 ثانية أثناء ظهور الصفحة. على برامج البوت طلب JSON كل دقيقة، ومقارنة `price_revision` قبل الإرسال. `data_revision` تتغير أيضًا مع القراءات.
- لا نحول القيم المفقودة إلى صفر؛ لا يوجد أعلى سعر بيع مختلق. يجب مراجعة freshness قبل النشر. API لا يرسل الرسائل بنفسه.
- استمرار التحديث دون أي طلبات يتطلب تشغيل Cron كما في دليل r9؛ لا يتغير الجدول الزمني الحالي.

## الأمان والاختبارات
- إدارة الروابط داخل حماية Admin الحالية مع CSRF وPOST للحفظ والحذف وAudit Log.
- معرّف عشوائي مستقل لكل رابط، تحقق من المعاملات على الخادم، واستعلامات SQL مهيأة، ولا يتم حفظ مفاتيح أو كلمات مرور. الروابط بيانات عامة للقراءة.
- اختبار PHP المخصص: `php tools/api-manager-r10-audit.php`. اختبارات JavaScript: `node tools/api-manager-r10-js.cjs` و`node tools/api-manager-r10-dom.cjs`. لتشغيل الاختبارات الشاملة استخدم `bash tools/qa.sh`، وكذلك `php tools/price-export-audit.php` و`php tools/export-refresh-r9-audit.php`.
- في بيئة العمل المتاحة تم تشغيل اختبارات JS ومراجعة الملفات، أما اختبارات PHP/MySQL الفعلية وواجهة السيرفر الحي فتحتاج إلى بيئة PHP الخاصة بالمشروع.
- تحقق بعد الرفع: إنشاء رابط، فتحه في نافذة غير مسجلة، تعديل الحقول مع ثبات URL، تعطيله والتحقق من HTTP 404، ثم إعادة تفعيله والتأكد من استمرار الروابط المباشرة القديمة وعمل شاشة السعر الحالي.

## English quick reference
Open `/admin/api`, choose each desired gold/silver metric and official FX field, inspect the actual JSON response, then copy the direct URL, embed code, or save a persistent managed URL. The managed URL can be edited, disabled or deleted without changing the public direct API. No schema migration or new environment keys are needed for r9 upgrades. Keep the existing server `.env` and runtime data. Existing polling and r9 refresh logic remain intact.
