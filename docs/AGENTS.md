# تعليمات العمل للذكاء الاصطناعي البرمجي

اقرأ هذا الملف قبل تعديل تتبع. الوثائق في `docs/` هي عقد المنتج. الكود هو التحقق الأخير إذا اختلفا، ثم تُصحَّح الوثيقة في نفس التغيير.

## شكل المستودع

| المسار | الدور |
|---|---|
| `tatabu-backend/` | Laravel 13: جمع الأحداث، webhooks، المؤشرات، OAuth |
| `tatabu-frontend/` | React 19 + Vite: الموقع واللوحة، RTL، عربي/إنجليزي |
| `docs/` | مرجع المنتج. لا تُنشئ وثيقة موازية في الجذر لنفس الموضوع |
| `SALLA_SETUP.md` و`ZID_SETUP.md` و`DEPLOY.md` | إعداد المنصات والنشر فقط |

جذر `ARCHITECTURE.md` ملخص قديم. البنية الحالية في `docs/ARCHITECTURE.md`.

## قبل أي تعديل سلوكي

1. حدّد أي قرار في `docs/DECISIONS.md` يمسّه التغيير. لا تعكس قراراً صامتاً.
2. إذا تغيّر رقم أو نسبة، عدّل `MetricsCalculator` أو `ZidProductPerformance` أو `VisitAccounting` و`docs/METRICS.md` معاً، وأضف اختباراً يغطي الصيغة.
3. أضف سطراً في `docs/CHANGELOG.md`. انقل الطلب من `docs/REQUIREMENTS.md` إذا كان مسجلاً هناك.
4. الإبقاء على العربية والإنجليزية: النصوص في `tatabu-frontend/src/lib/i18n/`، لا جمل ثابتة جديدة داخل الصفحات.

## حدود لا تُكسر إلا بطلب صريح

- لا بصمة جهاز، ولا دمج زائرين بالتخمين. Customer ID المؤكد يُربط عبر `IdentityResolver` فقط.
- لا تنسب طلباً من `checkout_reached` وحده. الربط في `OrderSessionLinker` فقط.
- لا تعِد كتابة `source_name` للجلسات القديمة عند حفظ قاعدة. التصنيف عند الإنشاء.
- لا تغيّر `isQualifiedVisit` عند تعديل صفحة الزيارات. تفاعل الزيارات وارتدادها وحقول `unique_visitors` و`buyers` خاصة بصف الرابط الأساسي (D24). إسناد المبيعات في `FirstKnownSourceAttribution` (D9).
- لا تضف إنفاق Google أو Meta أو Snapchat كأرقام حقيقية. صفحاتها «قريباً».
- لا تشغّل `migrate:fresh` أو `db:seed` على قاعدة فيها متاجر حقيقية.
- لا تضع أسراراً في Git: `.env`، مفاتيح سلة، زد، TikTok، `APP_KEY`، كلمات قواعد البيانات. `.env.example` أسماء فارغة.
- لا ترفع `node_modules` ولا `vendor` ولا `dist`. سكربت `deploy-hostinger.sh` محلي ومتجاهل (بيانات السيرفر).

## أين يُوضع المنطق

| التغيير | المكان |
|---|---|
| حدث جديد من المتصفح | `public/tracker.js` ثم `CollectController` و`SessionResolver` |
| مدة الجلسة أو مشاهدة الصفحة | `SessionResolver` والحد المقابل في `tracker.js` (30 دقيقة) |
| مصدر الزيارة أو نوعها | قاعدة في `traffic_rules` إن كفت، وإلا `TrafficClassifier`؛ رابط التتبع عبر `TrackingLinkMatcher` قبل القواعد |
| ربط طلب | `OrderSessionLinker` ثم `JourneyAttribution` |
| رقم في جدول الروابط | `MetricsCalculator` و`FirstKnownSourceAttribution`، ثم `docs/METRICS.md` |
| رقم حملات TikTok | `TikTokCampaignReport` و`TikTokInsightsService` |
| أداء منتج (سلة أو زد) | `ZidProductPerformance` و`ProductInsightRules` و`ProductDataCoverage` و`OrderEligibility`؛ مزامنة سلة عبر `SallaCatalogSync` و`SallaOrderSync` و`SallaPerformanceBootstrap`؛ مزامنة زد عبر `ZidCatalogSync` و`ZidOrderSync`؛ التصنيفات عبر `ProductCategorySync` بمفتاح Category ID |
| فوترة المدير | `AdminBillingController` والجداول `plans` / `subscriptions` / `payments` |
| دمج إعلان TikTok بزيارة | `TikTokAdIdResolver` و`ExternalTouchRecorder` |
| صفحة لوحة | `src/pages` ومسار في `src/App.tsx` ودالة في `src/lib/api.ts` |
| عزل المتجر | `ResolvesDashboardStore`. لا استعلام لوحة بلا `store_id` |

اختبارات السلوك في `tatabu-backend/tests`. شغّل اختبار الملف الذي لمسته قبل اعتبار العمل مكتملاً:

```bash
cd tatabu-backend && php artisan test --filter=NameOfTest
```

واجهة المستخدم تُراجع في المتصفح على المسار الذي تغيّر، لا بلقطة واحدة.

## أسلوب التغيير

- غيّر أقل قدر يحقق الطلب. لا إعادة تنسيق ملفات لم تلمسها.
- ابحث عن الاسم الموجود (`entry_url`, `orders_30_days`, `visit_type`) قبل اختراع حقل موازٍ.
- webhook سلة وزد يبقى خفيفاً: تحقق ثم طابور. لا نداءات خارجية بطيئة داخل الطلب نفسه.
- فشل TikTok أو زد لا يُسقط لوحة التتبع. أظهر التحذير وأبقِ البيانات المحلية.
- التعليقات تشرح قيداً غير ظاهر (مثل تفضيل جلسة التصفح على صفحة الشكر)، لا تشرح السطر.

## أسرار وبيانات شخصية

الجلسات قد تحمل روابط فيها بريد أو هاتف أو معرّف نقرة. العرض الإداري يمر عبر `TrafficClassifier::redactUrl`. لا تطبع `.env` ولا `laravel.log` في الرد، ولا تضف أوامر تسريب توكنات OAuth.

## تعريف الانتهاء

- السلوك المطلوب يعمل على مسار سلة أو زد الذي يمسّه.
- المؤشر أو القرار أو سجل التغيير محدّث إن تغيّر العقد.
- لا ملف بيئة ولا مفتاح داخل الفرق الذي سيُرفع.
