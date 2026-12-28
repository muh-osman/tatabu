# إعداد تطبيق زد — تتبع (Tatabu)

اتبع هذه الخطوات في [لوحة شركاء زد](https://partner.zid.sa) قبل تشغيل الربط.

التاجر يستطيع الربط بطريقتين:

1. من لوحة تتبع: زر «ربط من اللوحة» يفتح موافقة زد ويربط المتجر بالحساب الحالي.
2. من سوق زد: بعد التثبيت يصله رمز على إيميل التاجر، ويدخله في `/settings/zid`.

## 1. إنشاء التطبيق

1. سجّل الدخول → **Apps** → **Create app**
2. الاسم: **تتبع** / **Tatabu**
3. App URL: `https://tatabu.io/settings/zid`
4. Redirect / Callback URL: `https://dashboard.tatabu.io/oauth/zid/callback`
5. من **API Keys** انسخ المعرّف والسر إلى `ZID_CLIENT_ID` و `ZID_CLIENT_SECRET`
6. انسخ رابط التثبيت من السوق إلى `ZID_INSTALL_URL` إن وُجد

## 2. الصلاحيات (Scopes)

فعّل على الأقل:

- `account.read` — ملف المتجر
- قراءة الطلبات
- `products.read` — المنتجات
- `third_webhook_write` — إنشاء webhooks

## 3. Webhooks

| الحقل | القيمة |
|---|---|
| URL | `https://dashboard.tatabu.io/api/webhooks/zid` |
| Basic user | قيمة `ZID_WEBHOOK_USER` |
| Basic password | قيمة `ZID_WEBHOOK_PASSWORD` |

زد تقسّم الأحداث إلى نوعين:

| النوع | أين يُضبط | ماذا يفعل تتبع |
|---|---|---|
| **أحداث التطبيق** | لوحة الشركاء → Webhooks | التثبيت والإزالة |
| **أحداث المتجر** | تُنشأ تلقائياً عبر API بعد الربط | الطلبات والمنتجات |

### أحداث التطبيق (من لوحة الشركاء)

- `app.market.application.install`
- `app.market.application.uninstall`

هذه الأحداث تعرّف المتجر عبر `store_uuid`. تتبع يحدّث متجراً موجوداً فقط، ولا ينشئ توكنات منها. وثائق الأحداث: [Events](https://docs.zid.sa/events-878234m0).

### أحداث المتجر (تُسجَّل تلقائياً بعد OAuth)

- `order.create`
- `order.status.update`
- `product.create`
- `product.update`
- `product.publish`
- `product.delete`

زد يرسلها مع Basic Auth باستخدام اليوزر وكلمة المرور أعلاه. طلب طلب أو منتج بدون هذه البيانات يُرفض.

## 4. Snippet

من إعدادات التطبيق: **General Settings** → **Add Snippet**.

- **Placement:** Head (`Before </head>`). القيمة `body` لا تُحقن في واجهة متاجر زد الحالية.
- **Name:** tracker snippet

```javascript
(function () {
  if (document.getElementById('tatabu-tracker')) return;

  function readStoreId() {
    try {
      if (window.zid && window.zid.store) {
        return window.zid.store.uuid || window.zid.store.id || null;
      }
    } catch (e) {}
    try {
      if (window.store) return window.store.uuid || window.store.id || null;
    } catch (e) {}
    var meta = document.querySelector('meta[name="store-id"], meta[name="zid-store-id"]');
    return meta ? meta.getAttribute('content') : null;
  }

  function load(storeId) {
    if (document.getElementById('tatabu-tracker')) return;
    var s = document.createElement('script');
    s.id = 'tatabu-tracker';
    s.src = 'https://dashboard.tatabu.io/tracker.js';
    s.async = true;
    s.setAttribute('data-platform', 'zid');
    if (storeId) s.setAttribute('data-store-id', String(storeId));
    (document.body || document.documentElement).appendChild(s);
  }

  function boot() {
    load(readStoreId());
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }
})();
```

السكربت يحمّل `tracker.js` حتى لو لم يجد معرّف المتجر. في هذه الحالة يطابق الخادم دومين الصفحة مع `stores.domain`.

أحداث الواجهة الموثّقة (مشاهدة منتج، إضافة للسلة، بدء الدفع، إتمام الشراء) تُترجم إلى أحداث تتبع. شكل الحمولة من [App Scripts](https://help-partner.zid.sa/en/articles/11311085-understanding-the-zid-app-scripts-and-event-layer): `productViewd`، `productCart`، ومعرّف الطلب في حدث الشراء. المستمع يجرّب `zid.events` / `zid.analytics` وأحداث `document` بنفس الأسماء، لأن اسم المستمع الرسمي غير مذكور في المقالة.

### التحقق

1. افتح واجهة المتجر التجريبي (غالباً `https://xxxx.zid.store`)
2. DevTools → Network:
   - `tracker.js` من `dashboard.tatabu.io` → **200**
   - `collect` → **200** و `{"ok":true}`
3. أنشئ طلباً تجريبياً بعد الربط. الطلب يصل من webhook وليس من الزيارة وحدها.

## 5. متجر تجريبي

1. أنشئ متجراً تجريبياً من لوحة الشركاء
2. ثبّت التطبيق، أو اربطه من `https://tatabu.io/settings/zid`
3. تحقق من صف في `stores` بقيمة `platform=zid` و `external_store_id` يساوي `store.uuid` من ملف المدير

## 6. متغيرات `.env`

```env
ZID_CLIENT_ID=
ZID_CLIENT_SECRET=
ZID_REDIRECT_URI="${APP_URL}/oauth/zid/callback"
ZID_WEBHOOK_USER=
ZID_WEBHOOK_PASSWORD=
ZID_INSTALL_URL=
APP_URL=https://dashboard.tatabu.io
FRONTEND_URL=https://tatabu.io
```

`ZID_WEBHOOK_USER` و `ZID_WEBHOOK_PASSWORD` قيم تختارها أنت. تتبع يرسلها لزد عند تسجيل webhooks المتجر، ويتحقق منها عند الاستقبال.

## 7. Cron

نفس أمر سلة في [DEPLOY.md](DEPLOY.md). يجدد توكن زد يومياً عندما تبقى أقل من 30 يوماً على انتهائه (صلاحية التوكن حوالي سنة). الجدولة نفسها تشغّل `zid:sync-orders` كل خمس دقائق و`stores:sync-catalogs` يومياً.
