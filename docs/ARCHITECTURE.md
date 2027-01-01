# البنية البرمجية وآلية التتبع

هذه الوثيقة تصف النظام كما هو في الكود. صيغ الأرقام في [METRICS.md](METRICS.md).

## الطبقات

| الطبقة | التقنية | المكان |
|---|---|---|
| الموقع واللوحة | React 19 + Vite + Tailwind + React Router | `tatabu-frontend/` على `tatabu.io` |
| واجهة البرمجة والطوابير | Laravel 13 + Sanctum | `tatabu-backend/` على `dashboard.tatabu.io` |
| سكربت المتجر | `public/tracker.js` | يُحمَّل من الداشبورد |
| قاعدة البيانات | MySQL، عزل لكل متجر | جداول `stores` وما يتبعها |

```
متجر سلة أو زد
    │  سكربت المتجر
    ▼
tracker.js ── POST /api/collect ──► Laravel
    ▲                                    │
    │                                    ├─ visitors / sessions / page_views / event_logs
webhook طلبات ومنتجات                    ├─ orders + ربط الجلسة
    │                                    └─ تصنيف المصدر عند إنشاء الجلسة
    └────────────────────────────────────►
                                         │
                              Sanctum + X-Store-Id
                                         ▼
                                   لوحة React
```

## الحساب والمتجر

الحساب يُنشأ من تتبع بالبريد وكلمة المرور. تثبيت تطبيق سلة أو زد لا ينشئ حساباً.

- سلة: التثبيت يحفظ المتجر ورمزاً للربط. التاجر يدخل الرمز من `/settings/salla`.
- زد: ربط مباشر من اللوحة عبر OAuth، أو تثبيت من السوق ثم رمز يصل لبريد التاجر.
- TikTok Ads: التفويض على حساب المستخدم (`tiktok_connections.user_id`)، واختيار الحساب الإعلاني لكل متجر في `tiktok_store_bindings`.
- الطلبات المحمية تستخدم توكن Sanctum. المتجر النشط يأتي من `store_id` أو الترويسة `X-Store-Id`.
- المدير (`TATABU_ADMIN_EMAILS`) يرى المتاجر النشطة الحقيقية: سلة بمعرّف أكبر من صفر، أو أي متجر زد.

## الزائر

لا توجد بصمة جهاز. المعرفات الأصلية تبقى محفوظة، والعدّ يعتمد على هوية موحدة.

| العنصر | الآلية |
|---|---|
| `visitor_id` | UUID يُنشأ مرة في `localStorage` ويُنسخ إلى كوكي `_tatabu_vid` لنحو 365 يوماً |
| `customer_id` | معرّف عميل المنصة عند تسجيل الدخول: زد `window.customer.id` ثم `customerAsync` ثم `GET /api/v1/account`، وسلة `salla.config.get('user.id')` |
| Identity ID | صف في `identities` داخل المتجر. `identity_links` يربط `visitor` أو `customer` أو نوعاً لاحقاً |
| النطاق | الهوية داخل `store_id`. نفس الحساب في متجر آخر هوية أخرى |
| الإنشاء | `Visitor::firstOrCreate` ثم `IdentityResolver` داخل `SessionResolver` |

بلا دخول تُنشأ هوية للمتصفح. عند دخول مؤكد تُدمج هوية المتصفح مع هوية الحساب، وتُلحق زيارات ذلك المتصفح السابقة غير المربوطة بحساب آخر. جهازان لنفس الحساب هوية واحدة. بعد الخروج تبقى الجلسات الجديدة على آخر حساب مؤكد لهذا المتصفح. دخول حساب مختلف ينقل الجلسات الجديدة إلى الحساب الجديد دون دمج الهويتين.

## الجلسة

الجلسة فترة نشاط. حد الصمت **30 دقيقة** في المتصفح وفي الخادم (`SessionResolver::SESSION_TIMEOUT_MINUTES`).

- `session_id` رقم UUID يُحفظ في `localStorage` تحت `_tatabu_sid`.
- `entry_url` هو أول عنوان في الجلسة بعد تطبيع الرابط. إذا سبق حدث أول مشاهدة صفحة، تعتمد المشاهدة الأولى رابط الدخول وتصنيفه. صفحة الزيارات وتقرير الرابط يجمّعان عبر `EntryUrlNormalizer` بعد حذف معلمات التتبع. رابط دخول الجلسة الأول لا يُستبدل. دخول رابط إعلان مختلف أثناء الجلسة يسجّل صفاً في `external_touches` دون زيادة الزيارات. حملات TikTok تستخدم التفاعل الأوسع والارتداد المتمم (D10). صفحة الزيارات تستبدل على صف الرابط الأساسي الزوار الفريدين والمشترين والتفاعل الأوسع، وقمع التحليل يعد الزوار الفريدين (D24). فترة الزيارات وروابط التتبع بتوقيت الرياض عبر `VisitReportPeriod`. رابط التتبع النشط (`tt`) يُربط بـ `tracking_link_id` عند الإنشاء ويسبق قواعد المصدر (D25). إسناد المبيعات لأول مصدر معروف بلا حد زمني (D9).
- عند تجاوز 30 دقيقة يُغلق السجل القائم بـ `ended_at = last_activity_at` وتُفتح جلسة جديدة عند مشاهدة صفحة أو حدث.
- `session_end` من المتصفح يسجّل توقف النشاط ومدة الصفحة المفتوحة. لا يُنهي الجلسة وحده، ولا يفتح جلسة إن لم توجد جلسة سارية.
- `identity` يربط Customer ID على الزائر والجلسة المفتوحة. لا يفتح جلسة مستقلة، إلا عند تبديل حساب مؤكد حتى تستمر الزيارة على الهوية الجديدة.
- طلبات الجمع لنفس الزائر داخل المتجر تُسلسل بقفل، حتى لا يُنشئ طلبان متزامنان جلستين.

انتقالات المتجر الداخلي (SPA) تُسجَّل كمشاهدات صفحة دون إعادة تحميل كاملة، عبر اعتراض `pushState` و`replaceState` و`popstate` وفحص العنوان كل ثانية.

## ما يُجمع من المتصفح

`POST /api/collect` محدود بـ 120 طلباً في الدقيقة. الحمولة تحمل `visitor_id` وقد تحمل `customer_id` عند تسجيل الدخول. الأنواع:

| النوع | متى |
|---|---|
| `page_view` | تحميل أو انتقال صفحة. قد يحمل `lcp_ms` لأول عرض، و`title` من `document.title` ويُحفظ في `page_views.title` |
| `scroll_50` | تمرير 50٪ من الصفحة. مرة واحدة لكل رابط صفحة، مع `meta.url` |
| `whatsapp_click` | نقرة رابط واتساب. مرة واحدة لكل رابط صفحة، مع `meta.url` |
| `add_to_cart` | نقرة إضافة للسلة، أو حدث سلة `item.added`، أو حدث زد `addToCart`. مرة واحدة لكل منتج |
| `checkout_reached` | مسار checkout أو payment، أو حدث زد `startCheckout`. صفحة السلة لا ترسل هذا الحدث. الحدث قد يحمل `product_ids` لمنتجات السلة عند الدفع |
| `purchase` | صفحة شكر أو حدث زد `purchase`، مع معرّف الطلب أو رمزه إن وُجد |
| `product_view` | صفحة منتج سلة أو زد، أو حدث سلة `product::viewed`، أو حدث زد `productView` |
| `session_end` | إخفاء التبويب أو مغادرته |
| `identity` | تغيّر حالة الدخول، لربط Customer ID دون إنشاء مشاهدة جديدة ودون فتح جلسة إن لم تكن هناك جلسة سارية |

`checkout_reached` لا يتكرر داخل الجلسة. حدث دفع لاحق أغنى يدمج `product_ids` على الحدث الأول دون زيادة العدّ. `add_to_cart` لا يتكرر لنفس المنتج. `scroll_50` و`whatsapp_click` لا يتكرران لنفس رابط الصفحة. `purchase` يمكن أن يُسجَّل أكثر من مرة لأن الربط يختار جلسة التصفح الأغنى. تحديث حالة الطلب بلا بنود لا يحذف `order_items`. أول حدث جمع يثبّت `stores.tracking_started_at` إن كان فارغاً.

مشاهدة الصفحة تُرسل فوراً حتى يُحفظ رابط الدخول قبل السلة أو الدفع. إن وصلت LCP خلال 15 ثانية تُحدَّث المشاهدة المفتوحة لنفس الرابط.

## تصنيف الزيارة

يحدث عند **إنشاء الجلسة فقط**، عبر `TrafficClassifier` وقواعد جدول `traffic_rules`.

الإشارات المستخرجة من رابط الدخول ومن المُحيل:

- معرّفات النقر (`gclid`, `ttclid`, …)
- `utm_source` و`utm_medium`
- نطاق المُحيل إذا كان خارج المتجر

ترتيب مصدر الزيارة: رابط تتبع نشط يطابق `tt` أو `ttid`، ثم معرّف النقر، ثم `utm_source`، ثم المُحيل. عند مطابقة الرابط يُحفظ ناتج القواعد في `original_source_*` والمصدر الظاهر يصبح «رابط تتبع».

ترتيب نوع الزيارة: معرّف النقر، ثم `utm_medium`. الناتج `ad` أو `organic` أو `unspecified`. معامل `tt`/`ttid` لا يغيّر النوع.

القواعد الابتدائية في `TrafficCatalog`: Google وTikTok وSnapchat وMeta وغيرها. المدير يضيف مصادر وقواعد من `/admin/rules` دون نشر كود. الشعارات تُعرض في لوحة الإدارة.

روابط الإدارة تُخفي قيم معرّفات النقر والمعاملات الحساسة (بريد، هاتف، توكن، كلمة مرور) قبل العرض.

الجلسات الأقدم تُصنَّف لاحقاً بالأمر الذي تستدعيه الهجرة `classifyUnclassified`. إعادة التصنيف لا تعمل تلقائياً عند تغيير قاعدة على الجلسات المصنّفة مسبقاً.

## من الزيارة إلى الطلب

```
Visitor → TrackingSession → PageViews + EventLogs
                │
                │  webhook order.created / order.create
                ▼
              Order
                │
         OrderSessionLinker
```

يحفظ الطلب `platform_customer_id` إن وصل معرّف عميل المنصة. `OrderSessionLinker` يربط الطلب بجلسة بهذا الترتيب فقط:

1. حدث `purchase` يطابق معرّف الطلب أو رمزه أو مسار صفحة الإتمام.
2. إن وُجدت عدة أحداث شراء، تُفضَّل الجلسة التي تصفّحت المتجر على جلسة صفحة الشكر وحدها.
3. إن لم يوجد حدث شراء: `visitor_id` داخل بيانات الـ webhook، ثم آخر جلسة لذلك الزائر بدأت عند وقت الطلب أو قبله.

إذا فشل الربطان يبقى الطلب محفوظاً وغير منسوب. لا يُستخدم الوصول للدفع كتخمين.

بعد الربط يحسب `JourneyAttribution` جلسات الهوية الموحدة التي بدأت قبل الطلب، بما فيها أجهزة الحساب نفسه، ويحفظ:

- `visitor_id` و`identity_id` و`tracking_session_id`
- `first_entry_url` و`last_entry_url`
- `sessions_count`

مدة الرحلة المحفوظة على الطلب هي الفرق بين أول زيارة في هذه الجلسات ووقت الطلب. قائمة رحلة العميل تجمّع الطلبات على `identity_id`، أو على `visitor_id` إن لم توجد هوية، فتعرض بطاقة واحدة للعميل. التفاصيل تعرض جلسات الهوية بالتسلسل الزمني بما فيها الزيارات بعد آخر شراء، مع `source_name` و`visit_type` المحفوظين. اسم رابط التتبع يظهر فقط عندما المصدر رابط تتبع، وشارة الإعلان تظهر فقط عندما `visit_type = ad`. رابط الزيارة هو `entry_url` الأول لتلك الجلسة.

## المنصات

### سلة

- OAuth Easy Mode وwebhooks على `POST /api/webhooks/salla` مع التحقق من التوقيع.
- أحداث التطبيق: التفويض والتثبيت والإزالة.
- أحداث المتجر: `order.created` و`order.updated`، و`product.created` و`product.updated` و`product.deleted` و`product.available` و`product.quantity.low`، وتُعالج في الطابور. منتجات سلة تُحفظ عبر webhooks المنتجات وخدمات `Salla/*`.
- سكربت المتجر يقرأ معرّف المتجر من SDK سلة ثم يحمّل `tracker.js`.
- تجديد التوكن عبر `RefreshSallaTokenJob`.
- أداء المنتجات على `/products`. فتح الصفحة لا يشغّل استيراداً ثقيلاً؛ النقص يُجدول في الخلفية عبر `SallaPerformanceBootstrap`. مزامنة الكتالوج تجلب كل صفحات المنتجات والتصنيفات، وتُجدول يومياً عبر `stores:sync-catalogs`. النجاح الكامل فقط يحدّث `catalog_synced_at`. طلبات سلة تُجدول عبر `salla:sync-orders`. التصنيفات تُحفظ في `store_categories` بمفتاح Category ID ويُربط المنتج بأكثر من تصنيف.

### زد

- `stores.platform = zid` و`external_store_id` لمعرّف زد. أعمدة سلة تبقى كما هي لطلبات سلة (`salla_order_id`).
- `POST /api/webhooks/zid` بـ Basic Auth.
- الطلبات والمنتجات تُزامَن، وبنود الطلب في `order_items`. تحديث المنتج الجزئي لا يمسح المخزون أو السعر أو التصنيفات المؤكدة بقيمة فارغة. مزامنة الكتالوج تجلب كل صفحات المنتجات والتصنيفات. اكتمال المنتجات يحدّث `catalog_synced_at`. اكتمال التصنيفات أيضاً يجعل الحالة `complete`. إذا تعذر جلب قائمة التصنيفات بعد اكتمال المنتجات تبقى الحالة `partial` مع آخر منتجات وتصنيفات مؤكدة. طلبات زد تُجدول عبر `zid:sync-orders` مع تغطية `orders_coverage_from/to` بحدود يوم المتجر.
- `tracker.js` نفسه مع `data-platform="zid"`.
- أداء المنتجات على `/zid/products` عبر نفس `ZidProductPerformance`. غياب حالة النشر يُحفظ `unknown` ولا يُعامل نشراً.
- `stores.logo_url` يُملأ من المنصة أو من شعار واجهة المتجر عند الحاجة.

### TikTok Ads

- التفويض على حساب المستخدم، واختيار الحساب الإعلاني لكل متجر في `tiktok_store_bindings`.
- صفوف الحملة والمجموعة والإعلان تُبنى من الكتالوج المحفوظ، ثم تُدمج مؤشرات الفترة وبيانات التتبع. غياب مؤشر الفترة يظهر شرطة، والتتبع يظهر حتى لو فشلت مزامنة TikTok.
- الإنفاق ونتائج الإعلانات تُسحب في الخلفية للفترة مع حالات الحملة والمجموعة والإعلان. زيارات صفحة الهبوط من `total_landing_page_view`. جلب الإعلانات وSmart+ يستخدم حقول كل مسار، ويحفظ كل مجموعة وإعلان بمعرّفه.
- الربط يتم عبر `TikTokAdIdResolver` من معرفات الرابط المستبدلة بعد مطابقة كتالوج الحساب المربوط بالمتجر، ومن لمسات `external_touches`. غياب صف في كتالوج ناقص يبقى معلقاً أو جزئياً، والتعارض الحقيقي بين علاقات موجودة يُرفض. اللمسات المعلقة تُعاد مطابقتها بعد اكتمال الكتالوج.
- فشل واجهة TikTok ينهي حالة الانتظار ولا يُسقط الصفحة؛ تُعرض آخر بيانات مؤكدة مع تحذير. الصفحة تعيد التحقق أثناء الانتظار ثم تتوقف.

## الجداول الأساسية

```
stores 1──N visitors
stores 1──N identities
identities 1──N identity_links
stores 1──N tracking_sessions
stores 1──N tracking_links
stores 1──N external_touches
stores 1──N orders
stores 1──N products
stores 1──N store_categories
store_categories N──N products عبر category_product
stores N──N users عبر store_user

visitors 1──N tracking_sessions
identities 1──N visitors
identities 1──N tracking_sessions
tracking_sessions 1──N page_views
tracking_sessions 1──N event_logs
tracking_sessions N──1 tracking_links (اختياري)
tracking_sessions 1──N external_touches
orders N──1 tracking_sessions (اختياري)
orders N──1 visitors (اختياري)

traffic_sources
traffic_rules
products 1── عبر external id ── order_items
order_items.returned_quantity / returned_total للمرتجع الجزئي
tiktok_connections على users
tiktok_store_bindings على المتجر والحساب الإعلاني
tiktok_catalog_items على اتصال TikTok

users 1──1 subscriptions
plans 1──N subscriptions
users 1──N payments
admin_audit_logs
```

## ملفات يرجع إليها عند التعديل

| الملف | الدور |
|---|---|
| `tatabu-backend/public/tracker.js` | ما يُقاس في المتصفح |
| `app/Http/Controllers/Api/CollectController.php` | استقبال الجمع |
| `app/Services/Tracking/SessionResolver.php` | زائر وجلسة ومشاهدات وأحداث |
| `app/Services/Tracking/IdentityResolver.php` | ربط Visitor ID وCustomer ID بالهوية الموحدة |
| `app/Services/Tracking/TrafficClassifier.php` | مصدر الزيارة ونوعها |
| `app/Services/Tracking/TrackingLinkMatcher.php` | مطابقة معامل `tt` بروابط التتبع |
| `app/Services/Tracking/OrderSessionLinker.php` | ربط الطلب |
| `app/Services/Tracking/JourneyAttribution.php` | ملخص الرحلة |
| `app/Services/Tracking/JourneyVisitPresenter.php` | صور الزيارات في رحلة الشراء |
| `app/Services/Tracking/EntryUrlNormalizer.php` | الرابط الأساسي بعد حذف معلمات التتبع |
| `app/Services/Tracking/FirstKnownSourceAttribution.php` | أول مصدر معروف بلا حد زمني للزيارات وروابط التتبع والحملات |
| `app/Services/Tracking/MetricsCalculator.php` | أرقام الروابط. صف الزيارات يضيف الزوار والمشترين |
| `app/Services/TikTok/TikTokCampaignReport.php` | جداول الحملات والتحليل والإجمالي |
| `app/Services/TikTok/TikTokStoreBindingService.php` | ربط الحساب الإعلاني بالمتجر وعزل التقارير |
| `app/Services/Tracking/VisitAccounting.php` | تفاعل وارتداد وزوار فريدون المشتركة بين الزيارات والمنتجات |
| `app/Services/Zid/ZidProductPerformance.php` | أرقام أداء المنتجات لسلة وزد |
| `app/Services/Zid/ProductDataCoverage.php` | جاهزية بطاقات المنتجات حسب التتبع والطلبات والكتالوج |
| `app/Services/Zid/ProductInsightRules.php` | قواعد بطاقات المنتجات الـ 15 |
| `app/Services/Tracking/OrderEligibility.php` | أهلية الطلب وصافي الكمية والقيمة بعد الملغى والمرتجع |
| `app/Services/Catalog/ProductCategorySync.php` | حفظ تصنيفات المتجر بـ Category ID وربط المنتج |
| `app/Services/Salla/SallaCatalogSync.php` | مزامنة كل صفحات كتالوج سلة |
| `app/Services/Salla/SallaPerformanceBootstrap.php` | جدولة مزامنة كتالوج وطلبات سلة عند النقص دون استيراد داخل طلب الصفحة |
| `app/Console/Commands/SyncStoreCatalogsCommand.php` | مزامنة يومية لكتالوج سلة وزد |
| `app/Console/Commands/SyncSallaOrdersCommand.php` | مزامنة طلبات سلة لنوافذ المقارنة |
| `app/Console/Commands/SyncZidOrdersCommand.php` | مزامنة طلبات زد لنوافذ المقارنة |
| `app/Http/Controllers/Api/AdminBillingController.php` | مشتركون وخطط ومدفوعات وسجل تدقيق |
| `tatabu-frontend/src/App.tsx` | مسارات اللوحة |
| `tatabu-frontend/src/lib/api.ts` | عميل الواجهة |
