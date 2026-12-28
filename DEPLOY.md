# نشر Tatabu على Hostinger (hPanel)

## dashboard.tatabu.io — Laravel

```
/home/USER/domains/dashboard.tatabu.io/          ← كود Laravel
/home/USER/domains/dashboard.tatabu.io/public_html/  ← محتويات public/
```

1. ارفع المشروع عبر SFTP أو Git
2. انسخ محتويات `public/` إلى `public_html/`
3. عدّل `public_html/index.php`:
   - `require __DIR__.'/../vendor/autoload.php';`
   - `require_once __DIR__.'/../bootstrap/app.php';`
4. أنشئ `.env` على السيرفر (لا ترفعه لـ Git) — استخدم **MySQL** من hPanel:

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=u123456789_tatabu
DB_USERNAME=u123456789_tatabu
DB_PASSWORD=your_mysql_password

TATABU_ADMIN_EMAILS=admin@tatabu.io
```

> أنشئ قاعدة البيانات من hPanel → **Databases → MySQL Databases** قبل تشغيل migrate.

5. نفّذ:
   ```bash
   php artisan migrate --force
   # الهجرة `2026_12_28_000001_product_sync_coverage` تضيف حقول اكتمال الكتالوج والتتبع والطلبات
   php artisan tatabu:create-user admin@tatabu.io password
   php artisan storage:link
   php artisan config:cache
   ```

> لا تشغّل `db:seed` على الإنتاج. التجار ينشئون حساباتهم من tatabu.io. عند إعادة البناء الكاملة استخدم `php artisan migrate:fresh --force` ثم أعد تثبيت تطبيق سلة على المتاجر وربطها من اللوحة.

### Cron (كل دقيقة)

```bash
/bin/bash -c "cd /home/USER/domains/dashboard.tatabu.io && /opt/alt/php82/usr/bin/php artisan schedule:run >> storage/logs/cron.log 2>&1"
```

## tatabu.io — React

1. في `tatabu-frontend`: `npm run build`
2. ارفع **كل** محتويات `dist/` إلى `public_html/` لموقع tatabu.io (يشمل `.htaccess`)
3. `.env.production`: `VITE_API_URL=https://dashboard.tatabu.io/api`

> **SPA routing:** ملف `public/.htaccess` يُنسخ تلقائياً إلى `dist/` عند البناء. بدونه، مسارات مثل `/login` تعطي 404 عند التحديث المباشر (refresh).
