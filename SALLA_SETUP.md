# إعداد تطبيق سلة — تتبع (Tatabu)

اتبع هذه الخطوات في [بوابة شركاء سلة](https://salla.partners) قبل تشغيل الـ backend.

## 1. إنشاء Private App

1. سجّل الدخول → **تطبيقاتي** → **إنشاء تطبيق جديد**
2. النوع: **تطبيق خاص (Private App)**
3. الاسم: **تتبع** / **Tatabu**
4. النوع: مجاني
5. OAuth Mode: **Easy Mode**
6. عنوان التطبيق / App URL: `https://tatabu.io/settings/salla`
7. انسخ **رابط التثبيت** إلى `SALLA_INSTALL_URL` في `.env`

التجار ينشئون حساب تتبع من tatabu.io أولاً، ثم يثبّتون التطبيق، ثم يربطون المتجر من لوحة التحكم. تثبيت سلة لا ينشئ حساب تتبع.

## 2. الصلاحيات (Scopes)

فعّل على الأقل:

- Orders (قراءة)
- Products (قراءة)
- Webhooks
- Snippets
- Store info / Settings

## 3. Webhooks

| الحقل | القيمة |
|---|---|
| URL | `https://dashboard.tatabu.io/api/webhooks/salla` |
| Secret | انسخه إلى `SALLA_WEBHOOK_SECRET` في `.env` |

سلة تقسّم Webhooks إلى **نوعين** — لا تخلط بينهما:

| النوع | أين تجده في Partners Portal | التوثيق |
|---|---|---|
| **App Events** | تبويب/قسم **App Events** (أحداث التطبيق) | [App Events](https://docs.salla.dev/421413m0) |
| **Store Events** | تبويب/قسم **Store Events** (أحداث المتجر) | [Store Events](https://docs.salla.dev/421119m0) |

> الصفحة التي أرسلتها ([421119m0](https://docs.salla.dev/421119m0)) تعرض **Store Events** فقط (orders, products, …).  
> أحداث `app.*` **موجودة** لكن في صفحة منفصلة: [App Events](https://docs.salla.dev/421413m0).

### App Events (مطلوبة — من تبويب App Events)

- `app.store.authorize` — **الأهم** في Easy Mode: يرسل `access_token` و `refresh_token` عند تثبيت/تفويض التطبيق
- `app.installed` — عند تثبيت التطبيق على المتجر
- `app.uninstalled` — عند إزالة التطبيق

### Store Events (مطلوبة — من تبويب Store Events)

- `order.created`
- `order.updated`
- `product.created`
- `product.updated`
- `product.deleted`
- `product.available`
- `product.quantity.low`

**كيف تضيفها في Partners Portal:**
1. Webhooks/Notifications → أضف URL
2. **Add Events** → اختر **App Events** وأضف الثلاثة أعلاه
3. **Add Events** مرة أخرى → اختر **Store Events** → Order → `order.created` + `order.updated`، ثم Products → `product.created` و`product.updated` و`product.deleted` و`product.available` و`product.quantity.low`

> عند **Install App** على المتجر التجريبي، يجب أن يصل webhook `app.store.authorize` تلقائياً (حتى بدون اختيار Store Events).

## 4. App Snippet

حقل Snippet في سلة يقبل **JavaScript فقط** — لا تضع `<script>` HTML.

**الإعدادات:**
- **Placement:** Body
- **Snippet name:** tracker snippet

**الكود (انسخه كما هو — ينتظر تحميل Salla SDK):**

```javascript
(function () {
  if (document.getElementById('tatabu-tracker')) return;

  function loadTracker(storeId) {
    if (!storeId || document.getElementById('tatabu-tracker')) return;
    var s = document.createElement('script');
    s.id = 'tatabu-tracker';
    s.src = 'https://dashboard.tatabu.io/tracker.js';
    s.async = true;
    s.setAttribute('data-store-id', String(storeId));
    (document.body || document.documentElement).appendChild(s);
  }

  function getStoreId() {
    try {
      if (window.salla && salla.config && typeof salla.config.get === 'function') {
        return salla.config.get('store.id');
      }
    } catch (e) {}
    return null;
  }

  function boot() {
    var storeId = getStoreId();
    if (storeId) {
      loadTracker(storeId);
      return true;
    }
    return false;
  }

  if (boot()) return;

  if (window.salla && typeof salla.onReady === 'function') {
    salla.onReady(function () { boot(); });
    return;
  }

  var attempts = 0;
  var timer = setInterval(function () {
    attempts++;
    if (boot() || attempts >= 60) clearInterval(timer);
  }, 500);
})();
```

> **مهم:** Snippet يُحقَن في **واجهة المتجر** (demostore.salla.sa) — ليس في لوحة التحكم. بدون Snippet لا يُحمَّل `tracker.js` ولا تُسجَّل الزيارات.

> **ملاحظة:** `salla.config.get('store.id')` يجب أن يطابق `salla_store_id` في جدول `stores` (مثلاً `819005164` للمتجر `dev-2dgsh3ftc19bctoz`).

### التحقق من عمل التتبع

1. افتح [المتجر التجريبي](https://demostore.salla.sa/dev-2dgsh3ftc19bctoz)
2. DevTools → **Network** → ابحث عن:
   - `tracker.js` من `dashboard.tatabu.io` → يجب **200**
   - `collect` POST إلى `dashboard.tatabu.io/api/collect` → يجب **200** و `{"ok":true,...}`
3. إذا لم يظهر `tracker.js` → Snippet غير مضاف أو التطبيق غير منشور في Partners Portal
4. إذا ظهر خطأ CORS (`Access-Control-Allow-Credentials`) → ارفع `tracker.js` المحدّث (يتخطى `sendBeacon` cross-origin) ثم `php artisan config:cache` بعد تحديث `config/cors.php`

### جدول `orders` فارغ؟

الطلبات **لا تُسجَّل من الزيارات** — تأتي فقط من webhooks:
- `order.created` / `order.updated` (Store Events)
- أنشئ طلباً تجريبياً في المتجر بعد تفعيل webhooks

## 5. متجر تجريبي

1. أنشئ **Demo Store** من بوابة الشركاء
2. ثبّت التطبيق على المتجر
3. تحقق من استقبال webhook `app.store.authorize` وحفظ المتجر في قاعدة البيانات (بدون إنشاء مستخدم). ثم من tatabu.io اربط المتجر بالحساب.

## 6. متغيرات `.env`

```env
SALLA_OAUTH_CLIENT_ID=your_client_id
SALLA_OAUTH_CLIENT_SECRET=your_client_secret
SALLA_WEBHOOK_SECRET=your_webhook_secret
SALLA_AUTHORIZATION_MODE=easy
SALLA_INSTALL_URL=
APP_URL=https://dashboard.tatabu.io
FRONTEND_URL=https://tatabu.io
```

## 7. Cron في Hostinger hPanel

```bash
/bin/bash -c "cd /home/USER/domains/dashboard.tatabu.io && /opt/alt/php82/usr/bin/php artisan schedule:run >> /dev/null 2>&1"
```

الأمر نفسه يشغّل `salla:sync-orders` كل خمس دقائق و`stores:sync-catalogs` يومياً.
