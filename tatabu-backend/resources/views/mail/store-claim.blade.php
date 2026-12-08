<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تتبع — رمز ربط المتجر</title>
</head>
<body style="font-family: 'IBM Plex Sans Arabic', Tahoma, Arial, sans-serif; background:#f5f7fb; margin:0; padding:24px; color:#0f172a;">
    <div style="max-width:560px; margin:0 auto; background:#ffffff; border-radius:12px; padding:32px; border:1px solid #e2e8f0;">
        <h1 style="margin:0 0 16px; font-size:22px;">ربط متجر {{ $store->name ?: $store->platformName() }}</h1>
        <p style="margin:0 0 16px; line-height:1.7;">
            ثُبّت تطبيق <strong>تتبع</strong> على متجرك في {{ $store->platformName() }}. لإظهار البيانات في لوحة التحكم، ادخل إلى رابط التسجيل ثم أدخل رمز الربط التالي من صفحة ربط المتجر.
        </p>
        <p style="margin:0 0 24px; text-align:center;">
            <a href="https://tatabu.io/register" style="display:inline-block; background:#0f172a; color:#ffffff; text-decoration:none; padding:12px 24px; border-radius:8px; font-weight:600;">
                إنشاء حساب / تسجيل الدخول
            </a>
        </p>
        <p style="margin:0 0 8px; font-size:13px; color:#64748b; text-align:center; direction:ltr;">
            <a href="https://tatabu.io/register" style="color:#2563eb;">https://tatabu.io/register</a>
        </p>
        <p style="margin:0 0 24px; font-size:28px; font-weight:700; letter-spacing:0.2em; direction:ltr; text-align:center;">
            {{ $code }}
        </p>
        <p style="margin:0; font-size:13px; color:#64748b; line-height:1.7;">
            ينتهي هذا الرمز خلال 24 ساعة. إذا لم تطلب هذا البريد، يمكنك تجاهله.
        </p>
    </div>
</body>
</html>
