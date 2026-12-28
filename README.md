# تتبع (Tatabu) — MVP

أداة تحليل رحلة العميل ومصادر الزيارات لمتاجر **سلة** و**زد**.

## المستودعات

| المجلد | الوصف | النطاق |
|---|---|---|
| [`tatabu-backend/`](tatabu-backend/) | Laravel API + Webhooks + tracker.js | dashboard.tatabu.io |
| [`tatabu-frontend/`](tatabu-frontend/) | React + shadcn (RTL) | tatabu.io |

## البدء السريع (محلي)

### Backend

1. أنشئ قاعدة MySQL باسم `tatabu` (محلياً أو من Hostinger hPanel).
2. عدّل `DB_*` في `.env`.

```bash
cd tatabu-backend
cp .env.example .env
composer install
php artisan key:generate
php artisan migrate --seed
php artisan serve
```

### Frontend

```bash
cd tatabu-frontend
cp .env.example .env
npm install
npm run dev
```

افتح `http://localhost:5173` — أنشئ حساباً من صفحة التسجيل، أو بعد `db:seed`: `admin@tatabu.io` / `password` (بدون متجر حتى تربطه).

## الوثائق

مرجع المنتج المعتمد داخل [`docs/`](docs/):

| الملف | الوظيفة |
|---|---|
| [PROJECT.md](docs/PROJECT.md) | تعريف المشروع وأهدافه |
| [ARCHITECTURE.md](docs/ARCHITECTURE.md) | البنية البرمجية وآلية التتبع |
| [FEATURES.md](docs/FEATURES.md) | الخصائص الموجودة حالياً |
| [REQUIREMENTS.md](docs/REQUIREMENTS.md) | المتطلبات والتعديلات الجديدة |
| [METRICS.md](docs/METRICS.md) | آلية احتساب الأرقام والمؤشرات |
| [DECISIONS.md](docs/DECISIONS.md) | القرارات المعتمدة |
| [CHANGELOG.md](docs/CHANGELOG.md) | التعديلات المنفذة |
| [AGENTS.md](docs/AGENTS.md) | تعليمات العمل للذكاء الاصطناعي البرمجي |

إعداد التشغيل والنشر:

- [SALLA_SETUP.md](SALLA_SETUP.md) — إعداد Private App على سلة
- [ZID_SETUP.md](ZID_SETUP.md) — إعداد تطبيق زد
- [DEPLOY.md](DEPLOY.md) — النشر على Hostinger hPanel

## المراحل المُنجزة (MVP)

- OAuth Easy Mode + تجديد التوكن + ربط المتجر من اللوحة بعد التسجيل
- tracker.js + جمع Page Views / Events، وربط Customer ID بهوية الزائر الموحدة عند تسجيل الدخول
- Webhooks الطلبات + ربط الجلسة
- لوحة تحكم: رحلة العميل، الزيارات، روابط التتبع، أداء المنتجات بـ 15 بطاقة و16 عموداً مع جاهزية البطاقات وقمع الزوار الفريدين، وروابط الدخول
- أداء حملات TikTok على مستويات الحملة والمجموعة والإعلان، مع إسناد المبيعات لأول مصدر معروف
- زد وسلة: OAuth أو رمز ربط، webhooks للطلبات والمنتجات، وأداء المنتجات لكلا المنصتين
- إدارة: فوترة المشتركين، تصنيف الزيارات، وقواعد المصادر

## المرحلة 5 (مؤجّلة)

WordPress، Click Fraud، Offline Conversions، تكاملات إعلانات أخرى، Public App
