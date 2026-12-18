> **تحديث r9:** هذا الدليل يوثق r8 تاريخيًا. قواعد الاسترجاع والتحديث التلقائي الجديدة في `README_LIVE_API_R9_AR.md` هي المعتمدة عند التعارض.

# HA Metals v5.8.0 r8 — شاشة السعر الحالي وتكامل الأسعار

إضافة مستقلة فوق حزمة r7، دون تغيير إصدار قاعدة البيانات أو ملف .env أو محرك تحديث المصادر أو ملفات PWA أو الصفحات الأصلية. التغييرات المحدودة في الملفات القائمة هي تسجيل المسارات الجديدة وإضافتها إلى Sitemap والقائمة، وإتاحة قراءة إحصائيات المصادر وسعر الصرف الرسمي من الخدمة القائمة دون تغيير الاستدعاءات السابقة. لا توجد Migration جديدة.

## التثبيت

1. لتحديث تثبيت قائم، خذ نسخة احتياطية خاصة وحافظ على إعدادات البيئة ومجلدات بياناتك المحلية. راجع دليل التثبيت العام.
2. يمكن رفع الملفات الجديدة والثلاثة المعدلة فقط من قائمة الملفات أدناه إذا لم يكن المشروع على r7 المطابق.
3. افتح `/metals/ar/markets/current-price` أو `/metals/en/markets/current-price`، ثم تحقق من صحة القيم والعيارات والدولة والإعلانات. الصفحة تقرأ أسعارًا حقيقية؛ لا يتم ملء القيم المفقودة بصفر أو سعر نظري.
4. افتح `/metals/ar/markets/price-api` أو النسخة الإنجليزية لنسخ الأمثلة. جرّب الطلبات من نطاق خارجي، وتحقق من CORS. لا تحتاج إلى تهيئة قاعدة البيانات أو مفاتيح API لهذه البيانات العامة.

## شاشة العرض

القائمة الرئيسية الأصلية، إعلان المساحة Header فقط (يختفي إذا لا توجد إعلانات فعالة)، أربع دول في صف واحد قابل للتمرير على الموبايل، ثلاثة مربعات ذهب وثلاثة فضة، سعر الدولار الرسمي. اختيار الدولة يبدّل بيانات الصفحة نفسها دون التنقل إلى صفحة دولة أخرى؛ اختيار العيار من القائمة. الافتراضي ذهب 21 في مصر والسعودية و24 في الإمارات وأمريكا وفضة 999. كل الأسعار للجرام بالعملة المحلية، وتستخدم متوسطات المصادر الموزونة بعد استبعاد القيم الشاذة وفق منطق الموقع الأصلي، لا متوسطًا بين الأعيرة. أعلى بيع يعني أعلى قراءة بيع مقبولة حالياً، لا أعلى سعر خلال 24 ساعة. في r9 تستخدم القراءات المحفوظة مع بيان نوعها وحداثتها؛ — فقط عند عدم وجود قيمة صالحة. الدولار الرسمي يعرض mid وفق الخدمة القائمة ولا يستبدله بسعر السوق، وفي الولايات المتحدة تكون النسبة 1 (نفس العملة). التحديث التلقائي للمصادر كما في r7، مع طلب قراءة جديد كل 15 ثانية وإعادة تحميل الصفحة كل 60 ثانية وحفظ اختيار الدولة والعيار في URL. زر ملء الشاشة يعتمد على دعم المتصفح وقد يخرج من وضع ملء الشاشة عند إعادة التحميل؛ للشاشات الثابتة استخدم وضع kiosk/fullscreen الخاص بالمتصفح.

## API

`GET https://example.com/metals/api/v5/export/prices`

| Parameter | Values | Default |
|---|---|---|
| country | EG, AE, SA, US أو slug | EG |
| assets | gold,silver أو معدن واحد | gold,silver |
| metrics | average_buy,average_sell,highest_sell أو مجموعة منها | الثلاثة |
| gold_purity | 24,22,21,18,14,12,10,9 | حسب الدولة |
| silver_purity | 999,925,900,800,600 | 999 |
| fx | 0 / 1 | 1 |
| lang | ar / en | ar |

لا يوجد إدخال أو تعديل للبيانات عبر API؛ GET وOPTIONS فقط. CORS عام دون credentials. لا يرسل مفاتيح التطبيق أو توكن التحديث أو إعدادات المصادر الداخلية. يوصى بطلب كل 60 ثانية، وبمراقبة معدل الاستهلاك عبر الاستضافة إذا زاد الاستخدام. الاستجابة 200 أو 400 للمعاملات الخاطئة أو 405 لطريقة غير مدعومة أو 503 لتعذر البيانات. الاستجابة تعطي `metals.gold.prices.average_sell` مثلا، مع `currency`, `unit`, `purity`, `contributors`, `basis`, `updated_at`, `freshness_state`, و`official_fx`. القيم غير المتاحة null. `price_revision` يتغير عند اختلاف القيم المختارة، و`data_revision` يتغير عند تغير القيم أو أوقات القراءات أو أعداد المصادر. كل منهما مستقل عن وقت الطلب ولغة العرض. القراءة المتكررة لا تضمن التقاط كل حدث بين الطلبات.

### أمثلة روابط

- الكل: `https://example.com/metals/api/v5/export/prices?country=EG&assets=gold,silver&lang=ar`
- متوسط بيع ذهب 21: `https://example.com/metals/api/v5/export/prices?country=EG&assets=gold&gold_purity=21&metrics=average_sell&fx=0`
- شراء وأعلى بيع الفضة في الإمارات: `https://example.com/metals/api/v5/export/prices?country=AE&assets=silver&silver_purity=999&metrics=average_buy,highest_sell&fx=0`
- السعودية بالإنجليزية: `https://example.com/metals/api/v5/export/prices?country=SA&assets=gold,silver&lang=en`

### تضمين في موقع خارجي

```html
<script async src="https://example.com/metals/public/assets/js/price-widget.js"
 data-country="EG" data-lang="ar" data-assets="gold,silver"
 data-gold-purity="21" data-silver-purity="999" data-fx="1"></script>
```

```html
<script async src="https://example.com/metals/public/assets/js/price-widget.js"
 data-country="AE" data-lang="en" data-assets="gold" data-gold-purity="24"
 data-metrics="average_sell" data-fx="0"></script>
```

يمكن تكرار الكود عدة مرات. يعرض كل عنصر بياناته ويتحدث كل دقيقة عند ظهور الصفحة. إذا كانت CSP مفعلة على موقع المستهلك، اسمح لنطاق example.com في script-src وconnect-src، وانتبه إلى أن التصميم يستخدم inline styles. يمكن بدل ذلك استخدام API وتصميم واجهة خاصة بك. في r9 يشغّل طلب API تحديث المصادر المستحقة وفق القفل والمهلة المشتركة، بالإضافة إلى نظام التصفح الأساسي.

### JavaScript / تطبيقات الموبايل

```js
const url = 'https://example.com/metals/api/v5/export/prices?country=EG&assets=gold&gold_purity=21&metrics=average_sell&fx=0';
const response = await fetch(url, {credentials:'omit'});
if (!response.ok) throw new Error('HTTP ' + response.status);
const data = await response.json();
console.log(data.metals.gold.prices.average_sell);
```

نفس GET متاح في Flutter وKotlin وSwift وReact Native. صفحة API داخل الموقع تعرض مثال PHP أيضًا.

### Chatbot / WhatsApp

يتضمن `tools/examples/price_poll.py` مثال عامل خارجي Python 3 دون مكتبات إضافية. يقرأ API كل دقيقة، ويولّد رسالة بلغة الطلب، ويحفظ آخر بصمة بعد نجاح الإرسال، ويعيد المحاولة عند الفشل. افتراضيًا يطبع الرسالة فقط. عند ربطه بمزود مراسلة معتمد، يمكن تحديد HTTPS webhook خارجي من إعدادات البيئة:

```bash
export PRICE_API_URL='https://example.com/metals/api/v5/export/prices?country=EG&assets=gold,silver&lang=ar'
export PRICE_REVISION_FIELD='data_revision'
export PRICE_STATE_FILE='./ha-metals-price-state.json'
python3 tools/examples/price_poll.py
```

اختياريًا: `PRICE_WEBHOOK_URL` و`PRICE_WEBHOOK_TOKEN` من نظام التكامل الخارجي. POST يحتوي على `event`, `revision`, `message`, `data` مع Idempotency-Key. يجب أن يدعم المستقبل منع التكرار والتحقق من نجاح التسليم. لا توجد خدمة إرسال WhatsApp فعلية أو مفتاح WhatsApp في هذه النسخة، ولا تأكيد لدعم نشر القناة من مزود خارجي؛ يلزم ربط خدمة مناسبة ومصرح بها. استخدم `price_revision` للإرسال عند تغير السعر فقط. شغّل عاملًا واحدًا لكل ملف حالة في خدمة خارجية؛ لا حاجة إلى Cron جديد داخل HA Metals.

## الملفات الموجودة المعدلة فقط

- `app/Core/App.php`: تسجيل مسارات الإضافة وإدراج الصفحتين في Sitemap.
- `app/Core/SiteEnhancements.php`: تفعيل التصميم المشترك للصفحتين وإضافة رابطين للقائمة؛ لا تعديل على سلوك PWA أو Cookies أو الإعلانات للصفحات القديمة.
- `app/Market/SnapshotService.php`: إضافة واجهتي قراءة للإحصائيات والصرف الرسمي مع فلتر العملة والوحدة للقراءة الجديدة فقط؛ الاستدعاءات القديمة تستخدم منطقها نفسه.

باقي الملفات الجديدة مستقلة (Integration, Views, CSS, JS, مثال Python، الاختبار والتوثيق). لا توجد تغييرات على .env أو database أو VERSION أو service-worker.js.

## QA والحدود

`bash tools/qa.sh` ثم `php tools/price-export-audit.php`. الفحوص المحلية لا تتصل بالسيرفر الحقيقي ولا تُرسل رسائل WhatsApp. يلزم بعد النشر اختبار MariaDB بالبيانات الحية وعرض التلفزيون وتضمين السكربت من نطاق خارجي. لم يتوفر PDO MySQL في بيئة الاختبار المحلية، لذلك اختبارات البيانات الجديدة تستخدم fixtures والتحقق من الكود وعرض HTML. لا توجد بيانات تجريبية داخل الصفحات المنشورة.
