# معمارية تتبع (Tatabu) — ملخص للتوثيق

> المرجع المعتمد للبنية وآلية التتبع هو [`docs/ARCHITECTURE.md`](docs/ARCHITECTURE.md). هذا الملف ملخص أقدم، وصيغ المؤشرات الحالية موثّقة في [`docs/METRICS.md`](docs/METRICS.md).

## 1) نظرة عامة

```
┌─────────────────┐     App Snippet      ┌──────────────────┐
│  متجر سلة       │ ──────────────────►  │  tracker.js      │
│  (Storefront)   │                      │  (Client-side)   │
└────────┬────────┘                      └────────┬─────────┘
         │                                          │ POST /api/collect
         │ Webhooks (orders, install, auth)         ▼
         └──────────────────────────────►  ┌──────────────────┐
                                           │  Laravel Backend │
                                           │ dashboard.tatabu │
                                           └────────┬─────────┘
                                                    │
         ┌──────────────────────────────────────────┘
         ▼
┌─────────────────┐         Sanctum API         ┌─────────────────┐
│  MySQL DB       │ ◄────────────────────────── │  React Dashboard│
│  (multi-tenant) │                             │  tatabu.io      │
└─────────────────┘                             └─────────────────┘
```

**الفكرة:** تتبع من جهاز العميل (Device Mode) + ربط الطلبات من Webhooks سلة.

| الطبقة | التقنية | الدومين |
|--------|---------|---------|
| Frontend | React + Vite + shadcn (RTL) | `tatabu.io` |
| Backend | Laravel + Sanctum + Queues | `dashboard.tatabu.io` |
| Tracker | JS snippet على المتجر | `dashboard.tatabu.io/tracker.js` |
| DB | MySQL | multi-tenant per store |

---

## 2) التعرف على الزائر (Visitor)

**لا يوجد Fingerprint.** المتصفح يأخذ UUID، وعند Customer ID مؤكد تُوحَّد الأجهزة عبر Identity ID. المرجع الحالي في [`docs/ARCHITECTURE.md`](docs/ARCHITECTURE.md).

| العنصر | الآلية |
|--------|--------|
| `visitor_id` | UUID v4 يُنشأ مرة واحدة في `localStorage` + cookie (`_tatabu_vid`) |
| `customer_id` | معرّف عميل المنصة عند تسجيل الدخول في سلة أو زد |
| Identity ID | هوية موحدة داخل المتجر تربط Visitor ID وCustomer ID |
| مدة الحياة | ~365 يوم (cookie) — نفس الجهاز/المتصفح يبقى على نفس Visitor ID |
| النطاق | لكل **متجر** (`store_id`) — نفس الحساب في متجر آخر هوية أخرى |
| المصدر | يُرسل من `tracker.js` مع كل طلب إلى `/api/collect` |

**Backend:** `firstOrCreate` على `(visitor_id, store_id)` ثم `IdentityResolver`. العدّ يعتمد على `identity_id`.

---

## 3) الجلسات (Sessions) والزيارات

| المفهوم | التعريف |
|---------|---------|
| **Session** | فترة نشاط بحد أقصى **30 دقيقة** صمت |
| `session_id` | UUID جديد لكل جلسة — يُحفظ في `localStorage` (`_tatabu_sid`) |
| **entry_url** | أول URL في الجلسة = **مصدر/حملة الدخول** (UTM، رابط إعلان، إلخ) |
| **Page View** | كل تحميل صفحة → سجل في `page_views` + تحديث `duration` للصفحة السابقة |

**تدفق:**

```
زيارة صفحة → resolve visitor + session → record page_view
انتهاء/إخفاء الصفحة → session_end → finalizeSession
```

**SessionResolver** يقرر: جلسة جديدة أم تمديد جلسة قائمة حسب `last_activity_at`.

---

## 4) الأحداث والتفاعلات (Events)

يُرسلها `tracker.js` عبر `/api/collect` بنوع `type: event`:

| الحدث | متى يُسجَّل |
|-------|-------------|
| `scroll_50` | تمرير 50% من الصفحة |
| `whatsapp_click` | نقرة على رابط واتساب |
| `add_to_cart` | نقرة إضافة للسلة |
| `checkout_reached` | مسار checkout أو payment، مع `product_ids` عند توفر سلة الدفع. صفحة السلة لا ترسل هذا الحدث |
| `purchase` | صفحة thank-you + `salla_order_id` إن وُجد |
| `session_end` | إغلاق/إخفاء التبويب |

**التخزين:** `event_logs` مربوط بـ `tracking_session_id` + `meta` (JSON).

**ملاحظة:** لا تتبع سلة مباشرة من API سلة — يُستنتج من DOM/URL والنقرات.

---

## 5) ربط الزائر → السلة → الطلب → العميل

```
Visitor ──► TrackingSession(s) ──► PageViews + EventLogs
                                        │
                    order.created webhook (سلة)
                                        ▼
                              Order (ProcessOrderWebhookJob)
                                        │
                              OrderSessionLinker
```

**OrderSessionLinker** يربط الطلب بالجلسة بهذا الترتيب فقط:

1. حدث `purchase` بنفس `salla_order_id`
2. `visitor_id` في بيانات الـ webhook (إن وُجد)

إذا تعذّر الربط، يبقى الطلب **غير منسوب** — لا ربط احتمالي عبر `checkout_reached`.

**بعد الربط يُحفظ في `orders`:**

- `visitor_id`, `identity_id`, `tracking_session_id`
- `first_entry_url` / `last_entry_url` (من جلسات الهوية الموحدة، بما فيها أجهزة الحساب نفسه)
- `sessions_count`, `customer_name`, `phone`, `total`

**صفحة "رحلة شراء العميل":** تعرض **الطلبات** + timeline الجلسات — فارغة بدون طلبات فعلية.

---

## 6) سلة: OAuth + Webhooks + Snippet

### تثبيت التطبيق (Easy Mode)

الحساب يُنشأ من tatabu.io (إيميل وكلمة مرور). تثبيت سلة يحفظ المتجر فقط حتى يربطه المستخدم من اللوحة:

```
تسجيل حساب تتبع
  → تثبيت تطبيق سلة
  → app.store.authorize → StoreAuthorize
      → stores (salla_store_id, tokens, merchant_email, claim code)
  → المستخدم يدخل رمز الربط من /settings/salla
      → store_user
```

### Webhooks

| النوع | الأحداث | الغرض |
|-------|---------|--------|
| App Events | `app.store.authorize`, `app.installed`, `app.uninstalled` | OAuth + حالة المتجر |
| Store Events | `order.created`, `order.updated`, `product.created`, `product.updated`, `product.deleted`, `product.available`, `product.quantity.low` | حفظ/تحديث الطلبات والمنتجات + الربط |

**Endpoint:** `POST /api/webhooks/salla` — تحقق من التوقيع + Queue للمعالجة.

### App Snippet (على واجهة المتجر)

```
salla.onReady → salla.config.get('store.id') → تحميل tracker.js
```

---

## 7) أهم الجداول والعلاقات

```
stores (1) ──┬── (N) visitors
             ├── (N) identities
             ├── (N) tracking_sessions
             ├── (N) orders
             └── (N) users  [store_user]

identities (1) ── (N) identity_links
identities (1) ── (N) visitors
visitors (1) ── (N) tracking_sessions
tracking_sessions (1) ── (N) page_views
tracking_sessions (1) ── (N) event_logs

orders ──► tracking_sessions (nullable)
orders ──► visitors (nullable)
orders ──► identities (nullable)
```

| الجدول | الدور |
|--------|------|
| `stores` | tenant — متجر سلة + tokens |
| `visitors` | متصفح الزائر (UUID) |
| `identities` / `identity_links` | الهوية الموحدة وربط Visitor ID وCustomer ID |
| `tracking_sessions` | جلسة + entry_url + لقطة الهوية |
| `page_views` | صفحات داخل الجلسة |
| `event_logs` | تفاعلات |
| `orders` | طلبات من webhook + ربط attribution |
| `users` / `store_user` | دخول لوحة التحكم |
| `oauth_tokens` | tokens سلة (starter kit) |

---

## 8) لوحة التحكم (Dashboard API)

| الصفحة | API | مصدر البيانات |
|--------|-----|---------------|
| رحلة شراء العميل | `/orders`, `/orders/{id}/journey` | `orders` + جلسات الهوية الموحدة |
| الزيارات | `/entry-links` | تجميع على الرابط الأساسي: زوار فريدون، مشترين، تفاعل أوسع |
| تقرير الرابط | `/campaigns?exact=1` | نفس صف الزيارات، بعرض السلوك أو المصادر |
| حملات TikTok | `/tiktok/campaigns` | مستويات الحملة والمجموعة والإعلان، وربط بالمعرفات الموثقة، وإسناد لأول مصدر معروف |

صيغ الأرقام الحالية في [`docs/METRICS.md`](docs/METRICS.md)، والقرارات في [`docs/DECISIONS.md`](docs/DECISIONS.md). لا تُستخدم صيغة الارتداد القديمة في جذر هذا الملف.

- **session_end:** يسجل توقف النشاط ومدة الصفحة فقط — لا يُنهي الجلسة (تنتهي بعد 30 دقيقة صمت)
- **SPA:** `tracker.js` يسجل `page_view` عند كل انتقال داخلي بدون reload

**Multi-tenant:** header `X-Store-Id` + Sanctum token. Admin يرى كل المتاجر الحقيقية (`salla_store_id > 0`).

---

## 9) زد وقابلية التوسع

زد موصول كمنصة متجر ثانية دون إعادة تسمية أعمدة سلة:

- `stores.platform` = `salla` أو `zid`، و`external_store_id` لمعرّف زد (UUID).
- `orders.external_order_id` لطلبات زد. طلبات سلة تبقى على `salla_order_id`.
- OAuth في `ZidOAuthService`: ربط من اللوحة عبر `state`، أو تثبيت السوق ثم رمز ربط.
- `POST /api/webhooks/zid` للطلبات والمنتجات وأحداث إزالة التطبيق.
- كتالوج المنتجات في `products`، وبنود الطلب في `order_items`. صفحة أداء المنتجات لسلة وزد.
- `tracker.js` مشترك. سكربت زد يمرّر `data-platform="zid"`.

WooCommerce ما زال غير موصول. نقل كل استعلامات سلة إلى معرّف خارجي واحد مؤجّل.

---

## 10) نقاط مهمة للتطوير القادم

1. **لا Fingerprint** — بلا Customer ID مؤكد يبقى الجهاز زائراً مستقلاً؛ incognito = زائر جديد. بعد ربط الحساب تُحسب أجهزة الحساب نفسه زائراً فريداً واحداً.
2. **إسناد المبيعات** لأول مصدر معروف بلا حد زمني. حملات TikTok تُربط بمعرفات الإعلان الموثقة أو برابط تتبع مربوط، لا بمسار الصفحة وحده.
3. **الطلبات** لا تأتي من الزيارات — فقط من webhooks.
4. **Cron:** `schedule:run` كل دقيقة: تجديد التوكن، `queue:work`، مزامنة طلبات سلة وزد كل خمس دقائق، ومزامنة الكتالوج يومياً.
5. **متجر seed** (`salla_store_id=0`) للتطوير فقط — لا يظهر في production dashboard.

---

## 11) ملفات مرجعية في المشروع

| الملف | الغرض |
|-------|--------|
| `tatabu-backend/public/tracker.js` | تتبع client-side |
| `tatabu-backend/app/Http/Controllers/Api/CollectController.php` | استقبال الأحداث |
| `tatabu-backend/app/Services/Tracking/SessionResolver.php` | visitor + session + page views |
| `tatabu-backend/app/Services/Tracking/OrderSessionLinker.php` | ربط الطلب بالجلسة |
| `tatabu-backend/app/Services/Tracking/MetricsCalculator.php` | metrics للوحة التحكم |
| `tatabu-backend/app/Http/Controllers/Webhooks/SallaWebhookController.php` | webhooks سلة |
| `tatabu-frontend/src/pages/*` | صفحات Dashboard |
| `SALLA_SETUP.md` | إعداد تطبيق سلة |
| `DEPLOY.md` | نشر Hostinger |
