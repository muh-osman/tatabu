<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>تتبع — تعيين كلمة المرور</title>
</head>
<body style="font-family: 'IBM Plex Sans Arabic', Tahoma, Arial, sans-serif; background:#f5f7fb; margin:0; padding:24px; color:#0f172a;">
    <div style="max-width:560px; margin:0 auto; background:#ffffff; border-radius:12px; padding:32px; border:1px solid #e2e8f0;">
        <h1 style="margin:0 0 16px; font-size:22px;">مرحباً {{ $user->name }}</h1>
        <p style="margin:0 0 16px; line-height:1.7;">
            تم طلب تعيين أو إعادة تعيين كلمة مرور لحسابك في تطبيق <strong>تتبع</strong>.
        </p>
        <p style="margin:0 0 24px;">
            <a href="{{ $setupUrl }}" style="display:inline-block; background:#001639; color:#ffffff; text-decoration:none; padding:12px 20px; border-radius:8px; font-weight:600;">
                تعيين كلمة المرور
            </a>
        </p>
        <p style="margin:0 0 8px; font-size:14px; color:#64748b; line-height:1.7;">
            إذا لم يعمل الزر، انسخ الرابط التالي إلى المتصفح:
        </p>
        <p style="margin:0 0 24px; font-size:13px; word-break:break-all; direction:ltr; text-align:left; color:#334155;">
            {{ $setupUrl }}
        </p>
        <p style="margin:0; font-size:13px; color:#64748b; line-height:1.7;">
            ينتهي هذا الرابط خلال 60 دقيقة. إذا لم تطلب هذا البريد، يمكنك تجاهله.
        </p>
    </div>
</body>
</html>
