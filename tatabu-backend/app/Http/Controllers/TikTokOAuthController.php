<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\TikTok\TikTokApiException;
use App\Services\TikTok\TikTokOAuthService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class TikTokOAuthController extends Controller
{
    public function __construct(
        private readonly TikTokOAuthService $oauth,
    ) {}

    public function callback(Request $request): RedirectResponse
    {
        $authCode = (string) ($request->query('auth_code') ?: $request->query('code') ?: '');
        $state = (string) $request->query('state', '');

        if ($authCode === '' || $state === '') {
            return redirect()->away($this->oauth->frontendRedirect('error', 'استجابة TikTok غير مكتملة.'));
        }

        $payload = $this->oauth->pullState($state);
        if (! $payload) {
            return redirect()->away($this->oauth->frontendRedirect('error', 'انتهت صلاحية جلسة الربط. أعد المحاولة.'));
        }

        $user = User::query()->find($payload['user_id'] ?? 0);

        if (! $user) {
            return redirect()->away($this->oauth->frontendRedirect('error', 'تعذّر تحديد الحساب بعد التفويض.'));
        }

        try {
            $this->oauth->exchangeAndStore($user, $authCode);
        } catch (TikTokApiException $e) {
            return redirect()->away($this->oauth->frontendRedirect('error', $e->getMessage()));
        }

        return redirect()->away($this->oauth->frontendRedirect('connected'));
    }
}
